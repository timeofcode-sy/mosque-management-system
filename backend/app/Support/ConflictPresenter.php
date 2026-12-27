<?php

namespace App\Support;

use App\Enums\AttendanceStatus;
use App\Enums\NotePolarity;
use App\Models\ChangeLog;
use App\Models\Student;
use App\Models\SyncConflict;
use App\Models\SyncDevice;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * التعارضُ بلغة من يحكم فيه: «تفقّد طالب · محمد سكر» وما اختلف بين القيمتين بأسمائه العربية،
 * بدل `attendances` ومعرّفٍ وحمولةٍ خام. للّوحة وتطبيق الإدارة معاً.
 */
class ConflictPresenter
{
    /**
     * أسماءُ العمليات التي يرفضها الخادم فتصير تعارضاً (SyncPush::REJECTED).
     */
    public const OPERATIONS = [
        'attendance.session.open' => 'فتح جلسة تفقّد',
        'attendance.take' => 'حفظ التفقّد',
        'attendance.teacher.take' => 'تفقّد أستاذ',
        'attendance.session.complete' => 'إكمال جلسة تفقّد',
        'attendance.session.lock' => 'قفل جلسة تفقّد',
        'excuse.submit' => 'تقديم عذر غياب',
        'excuse.review' => 'مراجعة عذر غياب',
        'recitation.save' => 'حفظ تسميع',
        'recitation.delete' => 'حذف تسميع',
        'points.award' => 'منح نقاط',
        'points.delete' => 'حذف نقاط',
        'badge.award' => 'منح وسام',
        'badge.revoke' => 'سحب وسام',
        'student.save' => 'حفظ بيانات طالب',
        'enrollment.save' => 'تسجيل طالب في حلقة',
        'student.transfer' => 'نقل طالب',
        'lesson.session.open' => 'فتح موعد درس جماعي',
        'lesson.attendance.take' => 'حضور درس جماعي',
        'lesson.session.complete' => 'إنهاء موعد درس جماعي',
        'lesson.session.lock' => 'قفل موعد درس جماعي',
    ];

    /** ما لا يعني من يحكم: معرّفاتٌ داخلية وطوابعُ زمن. */
    private const INTERNAL = ['id', 'uuid', 'created_at', 'updated_at', 'deleted_at', 'attendance_session_id', 'enrollment_id'];

    public function __construct(private readonly ChangeLogPresenter $changes) {}

    /**
     * @param  Collection<int, SyncConflict>  $conflicts
     * @return array<int, array{title: string, subject: string, device: ?string, differences: list<array{label: string, server: string, client: string}>}>
     */
    public function describe(Collection $conflicts): array
    {
        $rows = $conflicts->map(fn (SyncConflict $conflict): ChangeLog => (new ChangeLog)->forceFill([
            'id' => $conflict->id,
            'table_name' => $conflict->table_name,
            'payload' => $this->isRejected($conflict) ? [] : (array) $conflict->server_payload,
        ]));

        $described = $this->changes->describe($rows);
        $students = $this->studentsOf($conflicts);
        $users = $this->recorders($conflicts);
        $devices = SyncDevice::query()
            ->whereIn('device_uuid', $conflicts->pluck('device_uuid')->filter()->unique())
            ->get()
            ->keyBy('device_uuid');

        return $conflicts->mapWithKeys(function (SyncConflict $conflict) use ($described, $students, $users, $devices): array {
            $client = (array) $conflict->client_payload;
            $device = $devices->get($conflict->device_uuid);

            return [$conflict->id => [
                'title' => $this->isRejected($conflict)
                    ? self::OPERATIONS[$client['type'] ?? ''] ?? 'عملية من جهاز'
                    : $described[$conflict->id]['what'],
                'subject' => $this->isRejected($conflict)
                    ? ($students[$client['student_uuid'] ?? ''] ?? '—')
                    : $described[$conflict->id]['subject'],
                'device' => $device === null ? null : (SyncDevice::appLabel($device->app) ?: 'جهاز'),
                'differences' => $this->isRejected($conflict) ? [] : $this->differences($conflict, $users),
            ]];
        })->all();
    }

    /**
     * ما اختلف وحده: حمولةُ صفّ التفقّد عشرون حقلاً يتطابق أكثرُها.
     *
     * @param  Collection<int, string>  $users
     * @return list<array{label: string, server: string, client: string}>
     */
    private function differences(SyncConflict $conflict, Collection $users): array
    {
        $server = (array) $conflict->server_payload;
        $client = (array) $conflict->client_payload;

        return collect(array_keys([...$server, ...$client]))
            ->reject(fn (string $key): bool => in_array($key, self::INTERNAL, true))
            ->map(fn (string $key): array => [
                'label' => ChangeLogPresenter::field($key),
                'server' => $this->value($key, $server[$key] ?? null, $users),
                'client' => $this->value($key, $client[$key] ?? null, $users),
            ])
            ->filter(fn (array $row): bool => $row['server'] !== $row['client'])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, string>  $users
     */
    private function value(string $key, mixed $value, Collection $users): string
    {
        if (blank($value)) {
            return '—';
        }

        return match (true) {
            is_bool($value) => $value ? 'نعم' : 'لا',
            is_array($value) => (string) json_encode($value, JSON_UNESCAPED_UNICODE),
            $key === 'status' => AttendanceStatus::tryFrom((string) $value)?->label() ?? (string) $value,
            $key === 'note_polarity' => NotePolarity::tryFrom((string) $value)?->label() ?? (string) $value,
            $key === 'recorded_by' => $users[(int) $value] ?? (string) $value,
            str_ends_with($key, '_at') => Carbon::parse((string) $value)->timezone(config('app.timezone'))->format('Y-m-d H:i'),
            default => (string) $value,
        };
    }

    /**
     * @param  Collection<int, SyncConflict>  $conflicts
     * @return Collection<string, string>
     */
    private function studentsOf(Collection $conflicts): Collection
    {
        $uuids = $conflicts->map(fn (SyncConflict $conflict) => ((array) $conflict->client_payload)['student_uuid'] ?? null)->filter()->unique();

        return Student::withTrashed()->whereIn('uuid', $uuids)->get()
            ->mapWithKeys(fn (Student $student): array => [$student->uuid => $student->full_name]);
    }

    /**
     * @param  Collection<int, SyncConflict>  $conflicts
     * @return Collection<int, string>
     */
    private function recorders(Collection $conflicts): Collection
    {
        $ids = $conflicts
            ->flatMap(fn (SyncConflict $conflict): array => [
                ((array) $conflict->server_payload)['recorded_by'] ?? null,
                ((array) $conflict->client_payload)['recorded_by'] ?? null,
            ])
            ->filter()
            ->unique();

        return User::query()->whereIn('id', $ids)->get()->mapWithKeys(fn (User $user): array => [$user->id => $user->name]);
    }

    private function isRejected(SyncConflict $conflict): bool
    {
        return $conflict->resolution === 'rejected';
    }
}
