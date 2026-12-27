<?php

namespace App\Support;

use App\Enums\AttendanceStatus;
use App\Enums\ExcuseStatus;
use App\Enums\PointReason;
use App\Enums\RecitationGrade;
use App\Enums\Weekday;
use App\Models\AttendanceSession;
use App\Models\ChangeLog;
use App\Models\Circle;
use App\Models\CourseCircle;
use App\Models\CurriculumItem;
use App\Models\CustomField;
use App\Models\Guardian;
use App\Models\Institute;
use App\Models\PersonalTrait;
use App\Models\Shift;
use App\Models\Student;
use App\Models\SyncDevice;
use App\Models\Teacher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * سجلُّ التغييرات بلغة من يقرؤه: «تفقّد طالب · محمد سكر · متأخّر» بدل `attendances` ومعرّفٍ لاتيني.
 *
 * الحمولةُ تحمل معرّفاتٍ رقمية (student_id، course_circle_id…)، فتُجمع لصفحةٍ كاملة وتُحلّ
 * أسماؤها باستعلامٍ واحد لكل جدول — لا استعلامَ لكل صفّ.
 */
class ChangeLogPresenter
{
    /**
     * اسمُ ما تغيّر لكل جدولٍ يُزامَن.
     */
    public const TABLES = [
        'absence_excuses' => 'عذر غياب',
        'announcements' => 'إعلان',
        'badges' => 'وسام',
        'attendance_sessions' => 'جلسة تفقّد',
        'attendances' => 'تفقّد طالب',
        'circles' => 'حلقة',
        'course_circle_teachers' => 'إسناد أستاذ',
        'course_circles' => 'تشغيل حلقة',
        'courses' => 'دورة',
        'curricula' => 'منهج',
        'curriculum_items' => 'بند منهج',
        'custom_field_values' => 'قيمة واصفة',
        'custom_fields' => 'واصفة مخصّصة',
        'enrollments' => 'تسجيل طالب في حلقة',
        'evaluations' => 'تقييم دوري',
        'guardian_student' => 'ربط ولي أمر بطالب',
        'guardians' => 'ولي أمر',
        'institutes' => 'معهد',
        'lesson_attendances' => 'حضور درس جماعي',
        'lesson_categories' => 'تصنيف دروس',
        'lesson_circles' => 'حلقة في جمهور درس',
        'lesson_sessions' => 'موعد درس جماعي',
        'lessons' => 'درس جماعي',
        'library_books' => 'كتاب في المكتبة',
        'library_challenges' => 'تحدّي قراءة',
        'library_loans' => 'إعارة كتاب',
        'library_shelves' => 'تصنيف في المكتبة',
        'memorization_logs' => 'تسميع',
        'shift_days' => 'يوم دوام',
        'shifts' => 'وقت دوام',
        'student_badges' => 'وسام طالب',
        'student_curriculum_progress' => 'محفوظات طالب',
        'student_points' => 'نقاط طالب',
        'student_trait' => 'صفة طالب',
        'student_transfers' => 'نقل طالب',
        'students' => 'طالب',
        'tags' => 'وسم',
        'teacher_attendances' => 'تفقّد أستاذ',
        'teachers' => 'أستاذ',
        'traits' => 'صفة شخصية',
    ];

    /**
     * أسماءُ الحقول الشائعة في نافذة التفاصيل؛ وما لم يُذكر يبقى باسمه.
     */
    public const FIELDS = [
        'name' => 'الاسم', 'full_name' => 'الاسم الكامل', 'first_name' => 'الاسم', 'father_name' => 'اسم الأب',
        'family_name' => 'الكنية', 'last_name' => 'الكنية', 'display_name' => 'الاسم', 'title' => 'العنوان',
        'body' => 'النص', 'label' => 'العنوان', 'status' => 'الحالة', 'note' => 'الملاحظة', 'notes' => 'ملاحظات',
        'phone' => 'الهاتف', 'session_date' => 'تاريخ الجلسة', 'date' => 'التاريخ', 'late_minutes' => 'دقائق التأخر',
        'points' => 'النقاط', 'reason' => 'السبب', 'grade' => 'التقدير', 'juz' => 'الجزء', 'lines' => 'الأسطر',
        'from_surah' => 'من سورة', 'from_ayah' => 'من آية', 'to_surah' => 'إلى سورة', 'to_ayah' => 'إلى آية',
        'room' => 'القاعة', 'capacity' => 'الطاقة الاستيعابية', 'level' => 'المستوى', 'sort_order' => 'الترتيب',
        'is_active' => 'فعّال', 'starts_at' => 'يبدأ', 'ends_at' => 'ينتهي', 'starts_on' => 'يبدأ في', 'ends_on' => 'ينتهي في',
        'from_date' => 'من تاريخ', 'to_date' => 'إلى تاريخ', 'percent' => 'النسبة', 'value' => 'القيمة',
        'polarity' => 'الاتجاه', 'note_polarity' => 'نوع الملاحظة', 'recorded_by' => 'سجّله', 'recorded_at' => 'سُجّل في', 'role' => 'الدور', 'joined_on' => 'منذ', 'left_on' => 'حتى', 'weekday' => 'اليوم',
        'student_id' => 'الطالب', 'teacher_id' => 'الأستاذ', 'course_circle_id' => 'الحلقة', 'circle_id' => 'الحلقة',
        'attendance_session_id' => 'الجلسة', 'shift_id' => 'الدوام', 'guardian_id' => 'ولي الأمر', 'trait_id' => 'الصفة',
        'created_at' => 'أُنشئ', 'updated_at' => 'عُدِّل', 'deleted_at' => 'حُذف', 'uuid' => 'المعرّف', 'id' => 'الرقم',
    ];

    /** @var array<string, Collection<int, mixed>> */
    private array $names = [];

    /**
     * @param  Collection<int, ChangeLog>  $entries
     * @return array<int, array{what: string, subject: string, institute: ?string, origin: string}>
     */
    public function describe(Collection $entries): array
    {
        $this->load($entries);

        $institutes = Institute::query()->pluck('name', 'uuid');
        $devices = SyncDevice::query()
            ->whereIn('device_uuid', $entries->pluck('device_uuid')->filter()->unique())
            ->pluck('app', 'device_uuid');

        return $entries->mapWithKeys(fn (ChangeLog $entry): array => [$entry->id => [
            'what' => self::TABLES[$entry->table_name] ?? $entry->table_name,
            'subject' => $this->subject($entry->table_name, (array) $entry->payload) ?: '—',
            'institute' => str_starts_with((string) $entry->scope_key, 'institute:')
                ? $institutes[substr($entry->scope_key, 10)] ?? null
                : null,
            'origin' => $entry->device_uuid === null
                // بلا جهازٍ مزامِن: كتابةٌ مباشرة — من اللوحة، أو من تطبيقٍ بطلبٍ مباشر لا بالطابور.
                ? 'اتصال مباشر'
                : (SyncDevice::appLabel($devices[$entry->device_uuid] ?? null) ?: 'جهاز'),
        ]])->all();
    }

    public static function field(string $key): string
    {
        return self::FIELDS[$key] ?? $key;
    }

    /**
     * @param  array<string, mixed>  $p
     */
    private function subject(string $table, array $p): string
    {
        $student = $this->name('students', $p['student_id'] ?? null);
        $teacher = $this->name('teachers', $p['teacher_id'] ?? null);
        $circle = $this->name('course_circles', $p['course_circle_id'] ?? null);

        return match ($table) {
            'students', 'guardians' => $p['full_name'] ?? trim(($p['first_name'] ?? '').' '.($p['family_name'] ?? '')),
            'teachers' => (string) ($p['display_name'] ?? ''),
            'announcements' => (string) ($p['title'] ?? ''),
            'custom_fields' => (string) ($p['label'] ?? ''),
            'attendance_sessions' => $this->join($circle, self::date($p['session_date'] ?? null)),
            'attendances' => $this->join($student, self::status($p['status'] ?? null), $this->name('sessions', $p['attendance_session_id'] ?? null)),
            'teacher_attendances' => $this->join($teacher, self::status($p['status'] ?? null), $this->name('sessions', $p['attendance_session_id'] ?? null)),
            'library_books' => 'كتاب في المكتبة',
            'library_challenges' => 'تحدّي قراءة',
            'library_loans' => 'إعارة كتاب',
            'library_shelves' => 'تصنيف في المكتبة',
            'memorization_logs' => $this->join(
                $student,
                // تسميعُ الحديث والمتون بلا سورة: بندُه ورقماه (CurriculumRecitation).
                isset($p['from_surah'])
                    ? Quran::name((int) $p['from_surah']).' ← '.Quran::name((int) ($p['to_surah'] ?? $p['from_surah']))
                    : $this->join($this->name('curriculum_items', $p['curriculum_item_id'] ?? null), isset($p['from_ayah']) ? $p['from_ayah'].'–'.($p['to_ayah'] ?? '') : null),
                RecitationGrade::tryFrom((string) ($p['grade'] ?? ''))?->label(),
            ),
            'student_points' => $this->join($student, isset($p['points']) ? (float) $p['points'].' نقطة' : null, PointReason::tryFrom((string) ($p['reason'] ?? ''))?->label()),
            'enrollments' => $this->join($student, $circle),
            'course_circles' => $this->join($this->name('circles', $p['circle_id'] ?? null), $this->name('shifts', $p['shift_id'] ?? null)),
            'course_circle_teachers' => $this->join($teacher, $circle),
            'student_curriculum_progress', 'student_trait' => $this->join($student, $this->name('traits', $p['trait_id'] ?? null)),
            'guardian_student' => $this->join($this->name('guardians', $p['guardian_id'] ?? null), $student),
            'absence_excuses' => $this->join($student, self::date($p['from_date'] ?? null).' → '.self::date($p['to_date'] ?? null), ExcuseStatus::tryFrom((string) ($p['status'] ?? ''))?->label()),
            'custom_field_values' => $this->join($this->name('fields', $p['custom_field_id'] ?? null), is_scalar($p['value'] ?? null) ? (string) $p['value'] : null),
            'shift_days' => $this->join($this->name('shifts', $p['shift_id'] ?? null), isset($p['weekday']) ? Weekday::tryFrom((int) $p['weekday'])?->label() : null),
            default => (string) ($p['name'] ?? $p['title'] ?? $p['label'] ?? ''),
        };
    }

    /**
     * @param  Collection<int, ChangeLog>  $entries
     */
    private function load(Collection $entries): void
    {
        $ids = fn (string $key): array => $entries->map(fn (ChangeLog $entry) => ((array) $entry->payload)[$key] ?? null)
            ->filter(fn ($id) => is_int($id) || ctype_digit((string) $id))->unique()->values()->all();

        $sessions = AttendanceSession::query()->with('courseCircle.circle')->whereIn('id', $ids('attendance_session_id'))->get();

        $this->names = [
            'students' => Student::withTrashed()->whereIn('id', $ids('student_id'))->get()->mapWithKeys(fn (Student $s) => [$s->id => $s->full_name]),
            'teachers' => Teacher::withTrashed()->whereIn('id', $ids('teacher_id'))->pluck('display_name', 'id'),
            'guardians' => Guardian::withTrashed()->whereIn('id', $ids('guardian_id'))->get()->mapWithKeys(fn (Guardian $g) => [$g->id => $g->full_name]),
            'course_circles' => CourseCircle::withTrashed()->with('circle')->whereIn('id', $ids('course_circle_id'))->get()->mapWithKeys(fn (CourseCircle $c) => [$c->id => $c->circle?->name]),
            'circles' => Circle::withTrashed()->whereIn('id', $ids('circle_id'))->pluck('name', 'id'),
            'shifts' => Shift::withTrashed()->whereIn('id', $ids('shift_id'))->pluck('name', 'id'),
            'traits' => PersonalTrait::query()->whereIn('id', $ids('trait_id'))->pluck('name', 'id'),
            'fields' => CustomField::withTrashed()->whereIn('id', $ids('custom_field_id'))->pluck('label', 'id'),
            'curriculum_items' => CurriculumItem::query()->whereIn('id', $ids('curriculum_item_id'))->pluck('name', 'id'),
            'sessions' => $sessions->mapWithKeys(fn (AttendanceSession $s) => [$s->id => $this->join($s->courseCircle?->circle?->name, $s->session_date?->toDateString())]),
        ];
    }

    private function name(string $kind, mixed $id): ?string
    {
        return $id === null ? null : ($this->names[$kind][(int) $id] ?? null);
    }

    private function join(?string ...$parts): string
    {
        return collect($parts)->filter(fn ($part) => filled($part))->join(' · ');
    }

    private static function status(?string $status): ?string
    {
        return $status === null ? null : AttendanceStatus::tryFrom($status)?->label();
    }

    /** التاريخُ يُخزَّن في الحمولة لحظةً بتوقيتٍ عالمي؛ يُقرأ يوماً بتوقيت المعهد. */
    private static function date(mixed $value): ?string
    {
        return blank($value) ? null : Carbon::parse((string) $value)->timezone(config('app.timezone'))->toDateString();
    }
}
