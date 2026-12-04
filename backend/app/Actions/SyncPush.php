<?php

namespace App\Actions;

use App\Enums\ExcuseStatus;
use App\Enums\GuardianRelation;
use App\Enums\StudentStatus;
use App\Enums\SyncOperation;
use App\Exceptions\CrossInstituteWrite;
use App\Models\AbsenceExcuse;
use App\Models\AttendanceSession;
use App\Models\Badge;
use App\Models\ChangeLog;
use App\Models\CourseCircle;
use App\Models\CurriculumItem;
use App\Models\CustomField;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Institute;
use App\Models\Lesson;
use App\Models\LessonSession;
use App\Models\MemorizationLog;
use App\Models\PersonalTrait;
use App\Models\Student;
use App\Models\StudentBadge;
use App\Models\StudentPoint;
use App\Models\SyncConflict;
use App\Models\SyncDevice;
use App\Models\Teacher;
use App\Models\User;
use App\Support\ApiScope;
use App\Support\InstituteGuard;
use App\Support\SyncRecorder;
use App\Support\SyncScope;
use App\Support\TransientDatabaseError;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\UnauthorizedException;
use Illuminate\Validation\ValidationException;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * يطبّق دفعة عمليات أُنشئت أوف-لاين (تفقّد الأستاذ غالباً)، معتمداً على أفعال اللوحة
 * نفسها (OpenAttendanceSession/TakeAttendance/...) بدل إعادة كتابة منطقها.
 *
 * كل عملية تحمل op_uuid فريداً يولّده العميل؛ عمليةٌ سبق تطبيقها (نفس op_uuid موجود في
 * change_log) تُتجاهل بصمت فتصير إعادة الإرسال بعد انقطاع الشبكة آمنة (idempotent).
 *
 * 🔄 م.6.1 — **العملية المسمومة لم تعد توقف الطابور كلَّه.** كانت الدفعة كتلةً واحدة:
 * عمليةٌ ترفع استثناءً تُنهي الطلب كلَّه، فتبقى العشرُ اللاحقة معلّقةً في الجهاز إلى
 * الأبد لأن الأولى لن تنجح أبداً — وهو خطرٌ ازداد بالديسكتوب: جهازٌ ثانٍ يكتب بالتوازي
 * فيَكثُر ما يُرفض. صارت كلُّ عملية في معاملتها، والمرفوضةُ تُردّ في failed[] برسالتها
 * ويمضي الباقي. والحكمُ فيها لصاحب الجهاز: العميل يعزلها ويعرضها ولا يحذفها
 * ([SYNC-PROTOCOL.md §3]).
 *
 * 🔄 تسجيلُ التغيير لم يعد من مسؤولية هذا الصنف: مراقب App\Concerns\RecordsSyncChanges
 * يسجّل **كلّ صفٍّ تغيّر فعلاً** لا صفَّ الجلسة وحده — وكان الأوّلُ ينقص العميلَ صفوفَ
 * الحضور نفسها. ما بقي هنا ضبطُ السياق (المستخدم والجهاز وop_uuid) وصفٌّ دالٌّ للعملية
 * التي لم تغيّر شيئاً، حفظاً لمنع التكرار.
 *
 * 🔄 1.2.4 — **العابرُ ليس رفضاً.** قفلٌ أو جمودٌ أو اتصالٌ انقطع يزول بالتكرار، وكان يعود في failed[]
 * فيعزل الجهازُ عمليةً سليمة وما بُني عليها. صار يعود في deferred[] وتتوقف الدفعة عنده حفظاً للترتيب،
 * فيعيد الجهازُ إرسالها في الدورة التالية. وكلُّ فشلٍ يُكتب في sync_failures، وغيرُ المتوقَّع يُبلَّغ.
 */
class SyncPush
{
    /** فرقُ ساعة الجهاز الذي يُصحَّح — ما دونه ضجيجٌ في زمن الشبكة. */
    private const int CLOCK_TOLERANCE_SECONDS = 120;

    /** تكرارُ المعاملة عند الجمود قبل تأجيل العملية إلى الدورة التالية. */
    private const int TRANSACTION_ATTEMPTS = 3;

    /** ما يُضاف إلى أزمنة الجهاز في هذه الدفعة ليقاربها بساعة الخادم. */
    private int $clockSkew = 0;

    public function __construct(
        private readonly OpenAttendanceSession $openSession,
        private readonly TakeAttendance $takeAttendance,
        private readonly TakeTeacherAttendance $takeTeacherAttendance,
        private readonly CompleteAttendanceSession $completeSession,
        private readonly LockAttendanceSession $lockSession,
        private readonly SubmitAbsenceExcuse $submitExcuse,
        private readonly SaveRecitation $saveRecitation,
        private readonly DeleteRecitation $deleteRecitation,
        private readonly AwardStudentPoints $awardPoints,
        private readonly DeleteStudentPoints $deletePoints,
        private readonly SaveStudentRegistration $saveStudent,
        private readonly EnrollStudent $enrollStudent,
        private readonly TransferStudent $transferStudent,
        private readonly ReviewAbsenceExcuse $reviewExcuse,
        private readonly RecordChange $recordChange,
        private readonly ResolveAttendanceConflicts $resolveConflicts,
        private readonly SyncRecorder $recorder,
        private readonly AwardStudentBadge $awardBadge,
        private readonly RevokeStudentBadge $revokeBadge,
        private readonly OpenLessonSession $openLessonSession,
        private readonly TakeLessonAttendance $takeLessonAttendance,
        private readonly CompleteLessonSession $completeLessonSession,
        private readonly LockLessonSession $lockLessonSession,
    ) {}

    /**
     * أعمدةُ استمارة الطالب التي يقبلها `student.save` — نفسُ ما ترسله شاشةُ
     * الاستمارة، مكتوبةً هنا لأن الحمولة تصل من جهازٍ لا من نموذجٍ مُتحقَّق منه:
     * ما ليس في هذه القائمة لا يُسنَد. والمعرّفُ والتاريخُ الهجري خارجها: يضبطهما الخادم (رقمُ اسم المستخدم،
     * والهجريُّ من الميلادي — Student)، ونسخةٌ قديمة من التطبيق ما زالت ترسلهما.
     *
     * @var array<int, string>
     */
    private const STUDENT_ATTRIBUTES = [
        'registration_date', 'status',
        'first_name', 'father_name', 'family_name', 'birth_date', 'birth_place', 'gender',
        'national_id', 'grade_level', 'student_job', 'phone',
        'permanent_address', 'current_address', 'family_members_count',
        'student_health_status', 'family_health_status', 'notes',
    ];

    /**
     * @param  array<int, array{op_uuid: string, type: string, course_circle_uuid?: string, session_date?: string, attendances?: array<int, array{student_uuid: string, status: string, late_minutes?: int|null, note?: string|null}>, student_uuid?: string, from_date?: string, to_date?: string, reason?: string}>  $operations
     * @param  array{pending?: int|null, failed?: int|null}|null  $queue
     * @return array{applied: array<int, string>, skipped: array<int, string>, deferred: array<int, string>, failed: array<int, array{op_uuid: string, message: string}>, conflicts: array<int, array{op_uuid: string, message: string}>}
     */
    public function handle(User $user, array $operations, ?string $deviceUuid = null, ?string $sentAt = null, ?array $queue = null): array
    {
        $scope = ApiScope::for($user);
        $institute = $scope->institute();
        $scopeKey = $scope->scopeKey();
        $this->clockSkew = self::clockSkew($sentAt);

        $result = InstituteGuard::within(
            $institute->id,
            fn () => $this->applyAll($operations, $user, $institute, $scopeKey, $deviceUuid),
        );

        $this->touchDevice($deviceUuid, $queue);

        return $result;
    }

    /**
     * @param  array<int, array<string, mixed>>  $operations
     * @return array{applied: array<int, string>, skipped: array<int, string>, deferred: array<int, string>, failed: array<int, array{op_uuid: string, message: string}>, conflicts: array<int, array{op_uuid: string, message: string}>}
     */
    private function applyAll(array $operations, User $user, Institute $institute, string $scopeKey, ?string $deviceUuid): array
    {
        $applied = [];
        $skipped = [];
        $deferred = [];
        $failed = [];
        $conflicts = [];

        $operations = array_values($operations);

        foreach ($operations as $index => $op) {
            $opUuid = $op['op_uuid'];

            // وقيدُها القديم قد يكون خرج من change_log بالضغط، فبقي معرّفُها في sync_applied_operations.
            if (ChangeLog::query()->where('op_uuid', $opUuid)->exists()
                || DB::table('sync_applied_operations')->where('op_uuid', $opUuid)->exists()) {
                $skipped[] = $opUuid;

                continue;
            }

            try {
                $this->applyOne($op, $user, $institute, $scopeKey, $deviceUuid, $opUuid);
            } catch (Throwable $exception) {
                // طلبان متزامنان بالعملية نفسها: سبق أحدُهما، فهي مطبَّقة لا مرفوضة.
                if ($exception instanceof UniqueConstraintViolationException
                    && ChangeLog::query()->where('op_uuid', $opUuid)->exists()) {
                    $skipped[] = $opUuid;

                    continue;
                }

                $transient = TransientDatabaseError::matches($exception);
                $this->recordFailure($institute->id, $user, $deviceUuid, $op, $exception, $transient);

                if ($transient) {
                    $deferred = array_column(array_slice($operations, $index), 'op_uuid');

                    break;
                }

                // 🔄 1.6.5 — الرفضُ لا يُعاد إلى الجهاز: يُكتب تعارضاً يحسمه المشرف (يعيد تطبيقَه أو يُبقي ما في
                // الخادم)، ويُعدّ للجهاز متخطّىً فيخرج من طابوره. كان يبقى معزولاً هناك بسببٍ لا يملك صاحبُه إصلاحَه،
                // ولا تصل الإدارةَ عنه كلمة. والتطبيقُ الأقدم لا يعرف `conflicts`، فيكفيه أن يجدها في `skipped`.
                if ($this->recordRejection($institute->id, $deviceUuid, $op, $exception)) {
                    $conflicts[] = ['op_uuid' => $opUuid, 'message' => self::reason($exception)];
                    $skipped[] = $opUuid;

                    continue;
                }

                $failed[] = ['op_uuid' => $opUuid, 'message' => self::reason($exception)];

                continue;
            }

            $applied[] = $opUuid;
        }

        return ['applied' => $applied, 'skipped' => $skipped, 'deferred' => $deferred, 'failed' => $failed, 'conflicts' => $conflicts];
    }

    /**
     * عمليةٌ واحدة في جدولتها: تُطبَّق ويُسجَّل أثرُها للأجهزة، أو يُرمى سببُ رفضها.
     *
     * @param  array<string, mixed>  $op
     */
    private function applyOne(array $op, User $user, Institute $institute, string $scopeKey, ?string $deviceUuid, string $opUuid): void
    {
        DB::transaction(function () use ($op, $user, $institute, $scopeKey, $deviceUuid, $opUuid): void {
            $target = null;

            $recorded = $this->recorder->during($user, $deviceUuid, $opUuid, function () use (&$target, $op, $user, $institute, $deviceUuid): void {
                $target = $this->apply($op, $user, $institute->id, $deviceUuid);
            });

            // صفٌّ دالّ لعمليةٍ لم تغيّر شيئاً — إلا حين لا يوجد صفّ أصلاً (حذفُ
            // ما سبق حذفُه): تلك تُعدّ مطبَّقة فيُنظَّف الطابور، بلا صفٍّ تسجّله.
            if (! $recorded && $target !== null) {
                $this->recordChange->handle($target, SyncOperation::Update, $scopeKey, $user, $deviceUuid, $opUuid);
            }
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * 🔄 1.6.5 — إعادةُ تطبيق عمليةٍ رُفضت فصارت تعارضاً، بقرار المشرف بعد أن أصلح سببَها (OverturnSyncConflict).
     * بمعرّفٍ جديد: الأصليُّ عُدّ مطبَّقاً. وتُرمى علّتُها إن بقيت، فيراها المشرفُ ولا يُكتب تعارضٌ ثانٍ.
     *
     * @param  array<string, mixed>  $op
     */
    public function replay(array $op, User $user, Institute $institute): void
    {
        $op = [...$op, 'op_uuid' => (string) Str::uuid7()];

        try {
            InstituteGuard::within(
                $institute->id,
                fn () => $this->applyOne($op, $user, $institute, 'institute:'.$institute->uuid, null, $op['op_uuid']),
            );
        } catch (Throwable $exception) {
            // سببٌ مقروءٌ لمن ينتظر نتيجة قراره — نصُّ SQL لا يصله، كما لا يصل الجهاز.
            throw new RuntimeException(self::reason($exception), previous: $exception);
        }
    }

    /**
     * يكتب العمليةَ المرفوضة تعارضاً للمراجعة، ومعرّفَها مطبَّقاً: إعادةُ إرسالها من الجهاز تُتخطّى.
     * وإن تعذّرت الكتابةُ (القاعدةُ قد تكون علّتَها) بقيت مرفوضةً كما كانت.
     *
     * @param  array<string, mixed>  $op
     */
    private function recordRejection(int $instituteId, ?string $deviceUuid, array $op, Throwable $exception): bool
    {
        try {
            DB::transaction(function () use ($instituteId, $deviceUuid, $op, $exception): void {
                SyncConflict::create([
                    'institute_id' => $instituteId,
                    'table_name' => self::tableOf((string) ($op['type'] ?? '')),
                    'row_uuid' => self::rowUuidOf($op),
                    'server_payload' => ['reason' => self::reason($exception), 'operation' => (string) ($op['type'] ?? '')],
                    'client_payload' => $op,
                    'resolution' => self::REJECTED,
                    'device_uuid' => Str::isUuid((string) $deviceUuid) ? $deviceUuid : null,
                ]);

                DB::table('sync_applied_operations')->insertOrIgnore([
                    'op_uuid' => $op['op_uuid'],
                    'applied_at' => now(),
                ]);
            });
        } catch (Throwable $failure) {
            report($failure);

            return false;
        }

        return true;
    }

    /** حكمُ التعارض الذي كتبه رفضُ عملية — يقرؤه OverturnSyncConflict ليعيد تطبيقَها. */
    public const string REJECTED = 'rejected';

    /** الجدولُ الذي تقصده العملية — به يُعرض التعارضُ ويُصفّى. */
    private static function tableOf(string $type): string
    {
        return match (true) {
            str_starts_with($type, 'attendance.teacher') => 'teacher_attendances',
            str_starts_with($type, 'attendance.') => 'attendances',
            $type === 'student.save' => 'students',
            $type === 'student.transfer', $type === 'enrollment.save' => 'enrollments',
            str_starts_with($type, 'excuse.') => 'absence_excuses',
            str_starts_with($type, 'recitation.') => 'memorization_logs',
            str_starts_with($type, 'points.') => 'student_points',
            str_starts_with($type, 'badge.') => 'student_badges',
            str_starts_with($type, 'lesson.') => 'lesson_attendances',
            default => 'operations',
        };
    }

    /**
     * الصفُّ الذي تقصده: الطالبُ أو الصفُّ نفسُه إن عُرف، وإلا معرّفُ العملية.
     *
     * @param  array<string, mixed>  $op
     */
    private static function rowUuidOf(array $op): string
    {
        foreach (['student_uuid', 'uuid', 'excuse_uuid', 'course_circle_uuid', 'to_course_circle_uuid'] as $key) {
            if (is_string($op[$key] ?? null) && Str::isUuid($op[$key])) {
                return $op[$key];
            }
        }

        return (string) $op['op_uuid'];
    }

    /**
     * يكتب الفشلَ على الخادم — ولا يُسقط الدفعةَ إن تعذّرت كتابتُه: القاعدةُ قد تكون علّتَه أصلاً.
     *
     * @param  array<string, mixed>  $op
     */
    private function recordFailure(int $instituteId, User $user, ?string $deviceUuid, array $op, Throwable $exception, bool $transient): void
    {
        if ($transient || ! self::isExpected($exception)) {
            report($exception);
        }

        try {
            DB::table('sync_failures')->insert([
                'institute_id' => $instituteId,
                'user_id' => $user->id,
                'device_uuid' => $deviceUuid,
                'op_uuid' => $op['op_uuid'],
                'op_type' => Str::limit((string) ($op['type'] ?? ''), 60, ''),
                'transient' => $transient,
                'reason' => Str::limit($exception->getMessage(), 1000),
                'created_at' => now(),
            ]);
        } catch (Throwable $failure) {
            report($failure);
        }
    }

    /** رفضٌ كتبته أفعالُنا للقراءة — لا خللٌ يستحق تبليغ المبرمج. */
    private static function isExpected(Throwable $exception): bool
    {
        if ($exception instanceof PDOException || $exception instanceof CrossInstituteWrite) {
            return false;
        }

        return $exception instanceof RuntimeException
            || $exception instanceof ValidationException
            || $exception instanceof AuthorizationException;
    }

    /** ثوانٍ تُضاف إلى أزمنة الجهاز، من `sent_at` الذي كتبه لحظةَ الإرسال. */
    private static function clockSkew(?string $sentAt): int
    {
        if (blank($sentAt)) {
            return 0;
        }

        $skew = (int) CarbonImmutable::parse($sentAt)->diffInSeconds(now());

        return abs($skew) > self::CLOCK_TOLERANCE_SECONDS ? $skew : 0;
    }

    /** زمنُ حدثٍ على الجهاز بساعة الخادم. */
    private function serverTime(?string $recordedAt): ?string
    {
        if (blank($recordedAt) || $this->clockSkew === 0) {
            return $recordedAt;
        }

        return CarbonImmutable::parse($recordedAt)->addSeconds($this->clockSkew)->format('Y-m-d\TH:i:s.vP');
    }

    /**
     * سببُ الرفض بالعربية — يعرضه العميل لصاحب الجهاز.
     *
     * رسالةُ ModelNotFoundException اسمُ صنفٍ ومعرّف، وهي لغةُ سجلٍّ لا لغةُ مستخدم؛ وما عداها من
     * رسائل أفعالنا («الجلسة مقفلة…») مكتوبٌ للقراءة أصلاً. وغيرُ المتوقَّع لا تصل رسالتُه الجهاز:
     * نصُّ SQL فيها يكشف بنيةَ القاعدة وقيمَها، ومكانُها sync_failures.
     */
    private static function reason(Throwable $exception): string
    {
        if ($exception instanceof ModelNotFoundException) {
            return 'صفٌّ تقصده العملية غير موجود في هذا المعهد.';
        }

        if ($exception instanceof ValidationException) {
            return collect($exception->errors())->flatten()->first() ?? $exception->getMessage();
        }

        return self::isExpected($exception)
            ? $exception->getMessage()
            : 'تعذّر تطبيق هذه العملية على الخادم، وقد سُجّل السبب. أعد المحاولة لاحقاً.';
    }

    /**
     * الصفّ الذي مسّته العملية — يُستعمل صفّاً دالاً حين لا تغيّر العملية شيئاً،
     * و`null` حين لا صفَّ لها أصلاً (حذفُ ما سبق حذفُه).
     *
     * @param  array<string, mixed>  $op
     */
    private function apply(array $op, User $user, int $instituteId, ?string $deviceUuid): ?Model
    {
        $this->assertPermitted($op, $user);
        $this->assertWithinTeacherCircles($op, $user, $instituteId);

        return match ($op['type'] ?? null) {
            'attendance.session.open' => $this->applyOpenSession($op, $user, $instituteId),
            'attendance.take' => $this->applyTakeAttendance($op, $user, $instituteId, $deviceUuid),
            'attendance.teacher.take' => $this->applyTakeTeacherAttendance($op, $user, $instituteId),
            'attendance.session.complete' => $this->applyCompleteSession($op, $user, $instituteId),
            'attendance.session.lock' => $this->applyLockSession($op, $instituteId),
            'excuse.submit' => $this->applySubmitExcuse($op, $user, $instituteId),
            'excuse.review' => $this->applyReviewExcuse($op, $user, $instituteId),
            'recitation.save' => $this->applySaveRecitation($op, $user, $instituteId),
            'recitation.delete' => $this->applyDeleteRecitation($op, $user, $instituteId),
            'points.award' => $this->applyAwardPoints($op, $user, $instituteId),
            'points.delete' => $this->applyDeletePoints($op, $instituteId),
            'badge.award' => $this->applyAwardBadge($op, $user, $instituteId),
            'badge.revoke' => $this->applyRevokeBadge($op, $user, $instituteId),
            'student.save' => $this->applySaveStudent($op, $instituteId, $deviceUuid),
            'enrollment.save' => $this->applyEnrollStudent($op, $instituteId),
            'student.transfer' => $this->applyTransferStudent($op, $user, $instituteId),
            'lesson.session.open' => $this->applyOpenLessonSession($op, $user, $instituteId),
            'lesson.attendance.take' => $this->applyTakeLessonAttendance($op, $user, $instituteId),
            'lesson.session.complete' => $this->completeLessonSession->handle($this->lessonSession($op, $user, $instituteId), $user),
            'lesson.session.lock' => $this->lockLessonSession->handle($this->lessonSession($op, $user, $instituteId)),
            default => throw new RuntimeException("نوع عملية غير معروف: {$op['type']}"),
        };
    }

    /**
     * الصلاحية التي يتطلّبها نوعُ العملية — ✅ م.6.2.
     *
     * كان الطابور مفتوحاً لكل حاملِ `sync.push`: الأستاذ يملكها ليتفقّد، فكان
     * يملك بها — نظرياً — أن يصفّ تسجيلَ طالب لو عرف اسم النوع. وحراسةُ اللوحة
     * على الشاشات وحدها لا تُغني: الطلبُ يصل الخادم كيفما بُنيت الواجهة (نفسُ
     * حجّة AssignUserRole).
     *
     * والرفضُ يقع في `failed[]` لا 403 على الدفعة: عمليةٌ واحدة لا يحقّها صاحبُ
     * الجهاز لا تُسقط تفقُّدَ يومٍ معها (§3 البند 4 في [SYNC-PROTOCOL.md]).
     *
     * @param  array<string, mixed>  $op
     */
    private function assertPermitted(array $op, User $user): void
    {
        $required = match ($op['type'] ?? null) {
            // التصحيحُ الرجعي فعلٌ مقصود لا سهو، وهو ما يميّز الديسكتوب من تطبيق
            // الأستاذ ([APPS-FEATURES.md §4.2] البند 1) — فيُحرَس على الخادم أيضاً.
            'attendance.take' => ($op['amend'] ?? false) ? 'attendance.amend' : null,

            // القفلُ نهائيّ: بعده لا تعديلَ ولا إعادةَ فتح. وهو نظيرُ الإكمال في
            // الشكل ونقيضُه في الحكم — فالإكمالُ يفعله الأستاذُ كلَّ يوم بلا
            // صلاحيةٍ زائدة، وهذا لا يفعله إلا حاملُ attendance.lock.
            'attendance.session.lock' => 'attendance.lock',

            // من يتفقّد الأساتذة لا بدّ أن يراهم أوّلاً — و`teachers.view` هي
            // بالضبط ما يفصل جمهورَ هذه العملية عن غيره: المسارُ يشترط
            // `sync.push` أصلاً، ولا يحملها إلا الأستاذُ والمشرفُ ومن فوقه،
            // والأستاذُ وحده منهم لا يملك `teachers.view`. فلا يتفقّد الأستاذُ
            // نفسَه ولا زملاءه من تطبيقه.
            'attendance.teacher.take' => 'teachers.view',

            'student.save' => 'students.manage',
            'enrollment.save' => 'enrollments.manage',
            'student.transfer' => 'transfers.manage',
            'excuse.review' => 'excuses.review',

            // م.10.1: والتقييدُ بحلقات الأستاذ وبما أذن به المعهد في AwardStudentBadge نفسه.
            'badge.award', 'badge.revoke' => 'badges.award',

            // ✅ م.12.1 — الدروسُ الجماعية لا تتقيّد بحلقات الأستاذ (assertWithinTeacherCircles يتركها): المأذونُ
            // له يسجّل لأي طالبٍ في معهده. والقفلُ لمن يدير الدروس.
            'lesson.session.open', 'lesson.attendance.take', 'lesson.session.complete' => 'lessons.attendance',
            'lesson.session.lock' => 'lessons.manage',
            default => null,
        };

        if ($required !== null && ! $user->can($required)) {
            throw new UnauthorizedException("لا تملك صلاحية «{$required}» التي تتطلّبها هذه العملية.");
        }
    }

    /**
     * 🔄 1.3.0 — الأستاذُ يكتب في حلقاته وحدها.
     *
     * كان `sync.push` يكفيه ليتفقّد ويسمّع ويمنح لأي حلقةٍ في معهده، ويحذف نقاطاً منحها غيرُه. والحكمُ هنا على
     * «الأستاذ وحده» (AwardStudentBadge::isTeacherOnly): من يحمل `students.manage` (المشرفُ ومن فوقه) يكتب في
     * أي حلقة، وإن كان أستاذاً أيضاً. والحلقاتُ حلقاتُه القائمة (`left_on` فارغ) — ما ترك حلقةً لا يكتب فيها.
     *
     * وما لا يُعثر عليه (جلسةٌ أو صفٌّ لم يعد) يُترك لمعالِجه، فيبقى ردُّه كما كان.
     *
     * @param  array<string, mixed>  $op
     */
    private function assertWithinTeacherCircles(array $op, User $user, int $instituteId): void
    {
        if (! AwardStudentBadge::isTeacherOnly($user)) {
            return;
        }

        try {
            $allowed = match ($op['type'] ?? null) {
                'attendance.session.open' => $this->teachesCircle($user, $this->courseCircle($op['course_circle_uuid'] ?? '', $instituteId)->id),
                'attendance.take', 'attendance.session.complete' => $this->teachesCircle($user, $this->attendanceSession($op, $instituteId)->course_circle_id),
                'recitation.save' => $this->teachesCircle($user, $this->attendanceSession($op, $instituteId)->course_circle_id)
                    && AwardStudentBadge::teaches($user, $this->student($op['student_uuid'] ?? '', $instituteId)),
                'points.award', 'excuse.submit' => AwardStudentBadge::teaches($user, $this->student($op['student_uuid'] ?? '', $instituteId)),
                'recitation.delete' => $this->teachesRowStudent($user, MemorizationLog::query(), $op['recitation_uuid'] ?? ''),
                // نقاطٌ منحها هو وحده — لا ما منحه المشرفُ أو أستاذٌ آخر لطالبه.
                'points.delete' => $this->ownsAward($user, $op['point_uuid'] ?? ''),
                default => true,
            };
        } catch (ModelNotFoundException) {
            return;
        }

        if (! $allowed) {
            throw new UnauthorizedException('هذه الحلقةُ أو هذا الطالبُ ليس في حلقاتك.');
        }
    }

    private function teachesCircle(User $user, int $courseCircleId): bool
    {
        return $user->teacher?->courseCircles()->wherePivotNull('left_on')->whereKey($courseCircleId)->exists() ?? false;
    }

    /**
     * @param  Builder<MemorizationLog>  $query
     */
    private function teachesRowStudent(User $user, $query, string $uuid): bool
    {
        $row = $query->where('uuid', $uuid)->first();

        return $row === null || AwardStudentBadge::teaches($user, Student::withTrashed()->findOrFail($row->student_id));
    }

    private function ownsAward(User $user, string $uuid): bool
    {
        $award = StudentPoint::query()->where('uuid', $uuid)->first();

        return $award === null || $award->awarded_by === $user->id;
    }

    /**
     * @param  array<string, mixed>  $op
     */
    private function applyOpenSession(array $op, User $user, int $instituteId): AttendanceSession
    {
        $courseCircle = $this->courseCircle($op['course_circle_uuid'], $instituteId);

        return $this->openSession->handle($courseCircle, $op['session_date'] ?? null, $user, $op['uuid'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $op
     */
    private function applyTakeAttendance(array $op, User $user, int $instituteId, ?string $deviceUuid): AttendanceSession
    {
        $session = $this->attendanceSession($op, $instituteId);

        $rows = [];

        foreach ($op['attendances'] ?? [] as $row) {
            $student = Student::withTrashed()->where('uuid', $row['student_uuid'])->where('institute_id', $instituteId)->first();

            // طالبٌ مجهول يعني أن تسجيلَه لم يُقبل، وكان حضورُه يسقط والعمليةُ تعود «مطبَّقة» فيحذفها الجهاز.
            if ($student === null) {
                throw new RuntimeException('في هذا التفقّد طالبٌ غير موجود على الخادم، لعلّ تسجيله لم يُقبل بعد.');
            }

            // والمحذوفُ قرارٌ سابق للتفقّد: لا يُكتب له حضور، ولا يحجب حضورَ زملائه.
            if ($student->trashed()) {
                continue;
            }

            $rows[$student->id] = [
                'status' => $row['status'] ?? null,
                'late_minutes' => $row['late_minutes'] ?? null,
                'note' => $row['note'] ?? null,
                'note_polarity' => $row['note_polarity'] ?? null,
                'recorded_at' => $this->serverTime($row['recorded_at'] ?? null),
            ];
        }

        $rows = $this->resolveConflicts->handle($session, $rows, $deviceUuid);

        return $this->takeAttendance->handle($session, $rows, $user, (bool) ($op['amend'] ?? false));
    }

    /**
     * @param  array<string, mixed>  $op
     */
    private function applyTakeTeacherAttendance(array $op, User $user, int $instituteId): AttendanceSession
    {
        $session = $this->attendanceSession($op, $instituteId);

        $rows = [];

        foreach ($op['teacher_attendances'] ?? [] as $row) {
            $teacher = Teacher::withTrashed()->where('uuid', $row['teacher_uuid'])->where('institute_id', $instituteId)->first();

            if ($teacher === null) {
                throw new RuntimeException('في هذا التفقّد أستاذٌ غير موجود على الخادم.');
            }

            if ($teacher->trashed()) {
                continue;
            }

            $rows[$teacher->id] = [
                'status' => $row['status'] ?? null,
                'late_minutes' => $row['late_minutes'] ?? null,
                'note' => $row['note'] ?? null,
            ];
        }

        return $this->takeTeacherAttendance->handle($session, $rows, $user);
    }

    /**
     * @param  array<string, mixed>  $op
     */
    private function applyCompleteSession(array $op, User $user, int $instituteId): AttendanceSession
    {
        return $this->completeSession->handle($this->attendanceSession($op, $instituteId), $user);
    }

    /**
     * القفل النهائي — نوعٌ فُتح في م.6.4 لأن `LockAttendanceSession` كان بلا طريق
     * إلى الطابور: يُستدعى من اللوحة وحدها، فكان الديسكتوبُ يقفل بفتح المتصفّح.
     *
     * ولا يقفل إلا المكتملة (حكمُ الفعل نفسِه)، والجلسةُ المسودّة تصل مكتملةً لأن
     * العميل يصفّ `attendance.session.complete` قبله في الدفعة نفسها.
     *
     * @param  array<string, mixed>  $op
     */
    private function applyLockSession(array $op, int $instituteId): AttendanceSession
    {
        return $this->lockSession->handle($this->attendanceSession($op, $instituteId));
    }

    /**
     * @param  array<string, mixed>  $op
     */
    private function applySubmitExcuse(array $op, User $user, int $instituteId): Model
    {
        $student = $this->student($op['student_uuid'], $instituteId);

        return $this->submitExcuse->handle($student, [
            'from_date' => $op['from_date'],
            'to_date' => $op['to_date'],
            'reason' => $op['reason'],
            'attachment_path' => $op['attachment_path'] ?? null,
        ], $user);
    }

    /**
     * @param  array<string, mixed>  $op
     */
    private function applySaveRecitation(array $op, User $user, int $instituteId): Model
    {
        $session = $this->attendanceSession($op, $instituteId);
        $student = $this->student($op['student_uuid'], $instituteId);

        return $this->saveRecitation->handle($session, $student, $op['recitation'] ?? [], $user, $this->serverTime($op['recorded_at'] ?? null));
    }

    /**
     * @param  array<string, mixed>  $op
     */
    private function applyDeleteRecitation(array $op, User $user, int $instituteId): ?MemorizationLog
    {
        $log = $this->deletable(MemorizationLog::query(), $op['recitation_uuid'], $instituteId);

        if ($log === null) {
            return null;
        }

        $this->deleteRecitation->handle($log, $user);

        return $log;
    }

    /**
     * @param  array<string, mixed>  $op
     */
    private function applyDeletePoints(array $op, int $instituteId): ?StudentPoint
    {
        $award = $this->deletable(StudentPoint::query(), $op['point_uuid'], $instituteId);

        if ($award === null) {
            return null;
        }

        $this->deletePoints->handle($award);

        return $award;
    }

    /**
     * الصفّ المقصود بالحذف، أو `null` إن لم يعد له وجود — و404 إن كان لمعهد آخر.
     *
     * 🔄 م.5.4: الحالتان تبدوان واحدة («لم يُعثر عليه») وهما نقيضان. حذفُ ما لا وجود
     * له **نتيجةٌ محقَّقة**: العميلُ قد يصفّ الحذف مرّتين، أو يحذف ما حذفه غيرُه، ولو
     * رُدّ بـ404 لَعلق الطابورُ كلُّه خلف عمليةٍ لن تنجح أبداً. أمّا معرّفٌ من معهدٍ آخر
     * فمحاولةُ عبور حاجز المعهد، وردُّها 404 كما كان.
     *
     * @param  Builder<TModel>  $query
     * @return TModel|null
     *
     * @template TModel of Model
     */
    private function deletable($query, string $uuid, int $instituteId): ?Model
    {
        $row = $query->where('uuid', $uuid)->first();

        if ($row === null) {
            return null;
        }

        if (SyncScope::via(Student::class, $row->student_id) !== $instituteId) {
            throw (new ModelNotFoundException)->setModel($row::class, [$uuid]);
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $op
     */
    private function applyAwardPoints(array $op, User $user, int $instituteId): Model
    {
        $student = $this->student($op['student_uuid'], $instituteId);

        $session = blank($op['session_uuid'] ?? null) && blank($op['course_circle_uuid'] ?? null)
            ? null
            : $this->attendanceSession($op, $instituteId);

        return $this->awardPoints->handle($student, [
            'uuid' => $op['uuid'] ?? null,
            'points' => $op['points'],
            'reason' => $op['reason'],
            'note' => $op['note'] ?? null,
            'awarded_on' => $op['awarded_on'] ?? null,
            // 🔄 1.2.2: منحةٌ بلا جلسة تُنسب إلى حلقتها، وإلا اختفت من كشف يومها فور مزامنتها.
            'course_circle_id' => blank($op['award_circle_uuid'] ?? null)
                ? null
                : $this->courseCircle($op['award_circle_uuid'], $instituteId)->id,
        ], $user, $session);
    }

    /**
     * منحُ وسامٍ يدويّ من جهازٍ أوف-لاين — م.10.1. المعرّفُ يولّده الجهاز فإعادةُ الإرسال تصحيح.
     *
     * @param  array<string, mixed>  $op
     */
    private function applyAwardBadge(array $op, User $user, int $instituteId): StudentBadge
    {
        $badge = Badge::where('uuid', $op['badge_uuid'] ?? '')->where('institute_id', $instituteId)->firstOrFail();

        return $this->awardBadge->handle($this->student($op['student_uuid'] ?? '', $instituteId), $badge, $user, [
            'uuid' => $op['uuid'] ?? null,
            'note' => $op['note'] ?? null,
            'awarded_on' => $op['awarded_on'] ?? null,
        ]);
    }

    /**
     * سحبُ وسامٍ — وسحبُ ما سُحب نتيجةٌ محقَّقة لا خطأ (نظيرُ `points.delete`).
     *
     * @param  array<string, mixed>  $op
     */
    private function applyRevokeBadge(array $op, User $user, int $instituteId): ?StudentBadge
    {
        $award = $this->deletable(StudentBadge::query(), (string) ($op['award_uuid'] ?? ''), $instituteId);

        if ($award === null) {
            return null;
        }

        $this->revokeBadge->handle($award, $user);

        return $award;
    }

    /**
     * تسجيلُ طالبٍ أو تحريرُ استمارته من جهازٍ أوف-لاين — ✅ م.6.2.
     *
     * المعرّفُ مفتاحُ الحسم كما في م.5.4: `uuid` يولّده العميل، فصفٌّ قائم في
     * المعهد ⇒ تحريرٌ في مكانه، ولا صفَّ ⇒ إنشاءٌ **يحمل معرّفَ العميل**. وبهذا
     * يصفّ الجهازُ تسجيلَ الطالب ثم تسجيلَه في حلقةٍ في **نفس الدفعة**، بلا انتظار
     * معرّفٍ من الخادم.
     *
     * والمراجعُ كلُّها بالـ`uuid` لا بالمفتاح الأساسي: الصفاتُ وبنودُ المناهج
     * والواصفاتُ تصل الجهازَ في `sync/pull` بمعرّفاتها العالمية وحدها، ولا يعرف
     * أرقامَها الداخلية أصلاً.
     *
     * @param  array<string, mixed>  $op
     */
    private function applySaveStudent(array $op, int $instituteId, ?string $deviceUuid): Student
    {
        $institute = Institute::findOrFail($instituteId);
        $uuid = $op['uuid'] ?? null;
        $existing = $this->studentByUuid($uuid, $instituteId);

        if ($existing !== null && $this->newerElsewhere($existing, $op, $deviceUuid)) {
            SyncConflict::create([
                'institute_id' => $instituteId,
                'table_name' => 'students',
                'row_uuid' => $existing->uuid,
                'server_payload' => $existing->toArray(),
                'client_payload' => $op,
                'resolution' => 'server_wins',
                'device_uuid' => $deviceUuid,
            ]);

            return $existing;
        }

        $student = $existing ?? (blank($uuid) ? null : (new Student)->forceFill(['uuid' => $uuid]));

        $attributes = array_intersect_key(
            (array) ($op['student'] ?? []),
            array_flip(self::STUDENT_ATTRIBUTES),
        );

        // الحالةُ نصٌّ من جهاز: السابقةُ (من نسخةٍ قديمة) بمقابلها، والمجهولةُ تُسقَط فتبقى حالتُه كما هي —
        // كانت تُكتب كما وصلت فيُسقط الطالبُ كلَّ صفحةٍ تقرؤه.
        if (array_key_exists('status', $attributes)) {
            $status = StudentStatus::fromInput($attributes['status']);

            if ($status === null) {
                unset($attributes['status']);
            } else {
                $attributes['status'] = $status->value;
            }
        }

        return $this->saveStudent->handle(
            institute: $institute,
            attributes: $attributes,
            student: $student,
            guardians: (array) ($op['guardians'] ?? []),
            traitIds: $this->traitIds((array) ($op['trait_uuids'] ?? []), $instituteId),
            memorizedItemIds: $this->curriculumItemIds((array) ($op['memorized_item_uuids'] ?? []), $instituteId),
            customFieldValues: $this->customFieldValues((array) ($op['custom_fields'] ?? []), $instituteId),
            courseCircleId: blank($op['course_circle_uuid'] ?? null)
                ? null
                : $this->courseCircle($op['course_circle_uuid'], $instituteId)->id,
            siblingGuardianIds: $this->siblingGuardianIds((array) ($op['sibling_guardian_uuids'] ?? []), $instituteId),
        );
    }

    /**
     * هل عُدّلت الاستمارةُ من غير هذا الجهاز بعد أن حرّرها صاحبُه؟ الاستمارةُ تُرسل كاملة، فكانت نسخةٌ
     * أوف-لاين قديمة تمحو تعديلاً أحدث. والعميلُ القديم لا يرسل `recorded_at` فيبقى على سلوكه.
     *
     * @param  array<string, mixed>  $op
     */
    private function newerElsewhere(Student $student, array $op, ?string $deviceUuid): bool
    {
        $editedAt = $this->serverTime($op['recorded_at'] ?? null);

        if (blank($editedAt)) {
            return false;
        }

        return ChangeLog::query()
            ->where('table_name', 'students')
            ->where('row_uuid', $student->uuid)
            ->where('created_at', '>', CarbonImmutable::parse($editedAt))
            ->where(fn ($query) => $query->whereNull('device_uuid')->orWhere('device_uuid', '!=', $deviceUuid))
            ->exists();
    }

    /**
     * وليّا أمر الأخ الذي أكّد المشرف الأخوّةَ معه على الجهاز، مفتاحُهما صلةُ القرابة.
     * معرّفٌ لا يطابق وليّاً في المعهد يُسقَط، فيُنشأ للطالب وليٌّ جديد كما لو أُجيب «لا».
     *
     * @param  array<string, mixed>  $uuids
     * @return array<string, int>
     */
    private function siblingGuardianIds(array $uuids, int $instituteId): array
    {
        $relations = [GuardianRelation::Father->value, GuardianRelation::Mother->value];
        $uuids = array_filter(
            array_intersect_key($uuids, array_flip($relations)),
            fn ($uuid) => is_string($uuid) && $uuid !== '',
        );

        if ($uuids === []) {
            return [];
        }

        $ids = Guardian::query()
            ->where('institute_id', $instituteId)
            ->whereIn('uuid', $uuids)
            ->pluck('id', 'uuid');

        return array_filter(array_map(fn (string $uuid) => $ids[$uuid] ?? null, $uuids));
    }

    /**
     * تسجيلُ طالبٍ في حلقةٍ ضمن الدورة — ✅ م.6.2، فوق EnrollStudent نفسِه الذي
     * تستدعيه اللوحة (تسجيلٌ واحد لكل دورة، والطاقةُ الاستيعابية تُحترم).
     *
     * @param  array<string, mixed>  $op
     */
    private function applyEnrollStudent(array $op, int $instituteId): Enrollment
    {
        return $this->enrollStudent->handle(
            $this->student($op['student_uuid'], $instituteId),
            $this->courseCircle($op['course_circle_uuid'], $instituteId),
            $op['enrolled_on'] ?? null,
        );
    }

    /**
     * نقلُ طالبٍ بين حلقتين في الدورة نفسها — ✅ م.6.2. التسجيلُ القديم يُغلق
     * «منقولاً» ولا يُحذف، فيبقى حضورُه مقروءاً (TransferStudent).
     *
     * @param  array<string, mixed>  $op
     */
    private function applyTransferStudent(array $op, User $user, int $instituteId): Enrollment
    {
        return $this->transferStudent->handle(
            $this->student($op['student_uuid'], $instituteId),
            $this->courseCircle($op['to_course_circle_uuid'], $instituteId),
            $op['reason'] ?? null,
            $user,
            $op['transferred_on'] ?? null,
        );
    }

    /**
     * البتُّ في إذن غياب — ✅ م.6.2، وهي الفجوةُ المسمّاة في
     * [APPS-FEATURES.md §4.2] البند 4: كان في الأنواع `excuse.submit` (تقديمٌ) بلا
     * مراجعة، فكان على المشرف أن يفتح المتصفّح ليقبل إذناً.
     *
     * وقبولُ الإذن يحوّل غيابَ الجلسات غيرِ المقفلة إلى «غائب بعذر» — أثرٌ في الفعل
     * نفسِه يستوي فيه السطحان.
     *
     * @param  array<string, mixed>  $op
     */
    private function applyReviewExcuse(array $op, User $user, int $instituteId): AbsenceExcuse
    {
        $excuse = AbsenceExcuse::query()
            ->where('uuid', $op['excuse_uuid'])
            ->whereHas('student', fn ($query) => $query->where('institute_id', $instituteId))
            ->firstOrFail();

        $decision = ExcuseStatus::tryFrom((string) ($op['decision'] ?? ''));

        if ($decision === null || $decision === ExcuseStatus::Pending) {
            throw new RuntimeException('قرارُ المراجعة يجب أن يكون قبولاً أو رفضاً.');
        }

        return $this->reviewExcuse->handle($excuse, $decision, $user, $op['note'] ?? null);
    }

    /**
     * الطالبُ المقصود بـ`student.save`: صفٌّ قائم، أو `null` لمعرّفٍ جديد — و404
     * لمعرّفٍ يشير إلى طالبٍ في معهدٍ آخر (محاولةُ عبور حاجز، كما في `deletable`).
     */
    private function studentByUuid(?string $uuid, int $instituteId): ?Student
    {
        if (blank($uuid)) {
            return null;
        }

        $student = Student::query()->withTrashed()->where('uuid', $uuid)->first();

        if ($student === null) {
            return null;
        }

        if ($student->institute_id !== $instituteId) {
            throw (new ModelNotFoundException)->setModel(Student::class, [$uuid]);
        }

        return $student;
    }

    /**
     * الصفاتُ الشخصية بمعرّفاتها العالمية — والصفاتُ العامة (بلا معهد) متاحةٌ
     * للجميع كما في شاشة الاستمارة.
     *
     * @param  array<int, string>  $uuids
     * @return array<int, int>
     */
    private function traitIds(array $uuids, int $instituteId): array
    {
        if ($uuids === []) {
            return [];
        }

        return PersonalTrait::query()
            ->whereIn('uuid', $uuids)
            ->where(fn ($query) => $query->whereNull('institute_id')->orWhere('institute_id', $instituteId))
            ->pluck('id')
            ->all();
    }

    /**
     * @param  array<int, string>  $uuids
     * @return array<int, int>
     */
    private function curriculumItemIds(array $uuids, int $instituteId): array
    {
        if ($uuids === []) {
            return [];
        }

        return CurriculumItem::query()
            ->whereIn('uuid', $uuids)
            ->whereHas('curriculum', fn ($query) => $query
                ->where(fn ($inner) => $inner->whereNull('institute_id')->orWhere('institute_id', $instituteId)))
            ->pluck('id')
            ->all();
    }

    /**
     * قيمُ الواصفات المخصّصة: مفتاحُها في الحمولة `uuid` الواصفة، ومفتاحُها في
     * الفعل معرّفُها الداخلي.
     *
     * @param  array<string, mixed>  $values
     * @return array<int, mixed>
     */
    private function customFieldValues(array $values, int $instituteId): array
    {
        if ($values === []) {
            return [];
        }

        $ids = CustomField::query()
            ->whereIn('uuid', array_keys($values))
            ->where('institute_id', $instituteId)
            ->pluck('id', 'uuid');

        $resolved = [];

        foreach ($values as $uuid => $value) {
            if ($ids->has($uuid)) {
                $resolved[$ids->get($uuid)] = $value;
            }
        }

        return $resolved;
    }

    /**
     * مؤشّر آخر دفعٍ للجهاز — تعرضه شاشة system/devices، وبه يُعرف الجهاز الذي توقّف
     * عن الدفع من الذي لم يُنشئ شيئاً بعد. ومعه ما ينتظر في طابوره وما عُزل فيه.
     *
     * @param  array{pending?: int|null, failed?: int|null}|null  $queue
     */
    private function touchDevice(?string $deviceUuid, ?array $queue = null): void
    {
        if ($deviceUuid === null) {
            return;
        }

        SyncDevice::query()->where('device_uuid', $deviceUuid)->update(array_filter([
            'last_pushed_at' => now(),
            'pending_ops' => $queue['pending'] ?? null,
            'failed_ops' => $queue['failed'] ?? null,
        ], fn ($value) => $value !== null));
    }

    /**
     * ✅ م.12.1
     *
     * @param  array<string, mixed>  $op
     */
    private function applyOpenLessonSession(array $op, User $user, int $instituteId): LessonSession
    {
        return $this->openLessonSession->handle(
            $this->lesson($op['lesson_uuid'] ?? '', $instituteId),
            $op['session_date'] ?? null,
            $user,
            $op['uuid'] ?? null,
        );
    }

    /**
     * ✅ م.12.1 — طالبٌ مجهولٌ يُرفض كما في `attendance.take`، والمحذوفُ يُتخطّى.
     *
     * @param  array<string, mixed>  $op
     */
    private function applyTakeLessonAttendance(array $op, User $user, int $instituteId): LessonSession
    {
        $session = $this->lessonSession($op, $user, $instituteId);
        $rows = [];

        foreach ($op['attendances'] ?? [] as $row) {
            $student = Student::withTrashed()->where('uuid', $row['student_uuid'] ?? '')->where('institute_id', $instituteId)->first();

            if ($student === null) {
                throw new RuntimeException('في هذا التسجيل طالبٌ غير موجود على الخادم، لعلّ تسجيله لم يُقبل بعد.');
            }

            if ($student->trashed()) {
                continue;
            }

            $rows[$student->id] = [
                'status' => $row['status'] ?? null,
                'late_minutes' => $row['late_minutes'] ?? null,
                'method' => $row['method'] ?? null,
                'note' => $row['note'] ?? null,
                'recorded_at' => $this->serverTime($row['recorded_at'] ?? null),
            ];
        }

        return $this->takeLessonAttendance->handle($session, $rows, $user);
    }

    private function lesson(string $uuid, int $instituteId): Lesson
    {
        return Lesson::withTrashed()->where('uuid', $uuid)->where('institute_id', $instituteId)->firstOrFail();
    }

    /**
     * موعدُ الدرس بمعرّفه، أو بمفتاحه الطبيعي (lesson_uuid, session_date) — وإن لم يوجد بعدُ فُتح: جهازٌ يسجّل
     * أوف-لاين يصفّ الفتحَ قبل التسجيل، لكنّ جهازاً آخر سبقه يحمل معرّفاً آخر (نظيرُ attendanceSession).
     *
     * @param  array<string, mixed>  $op
     */
    private function lessonSession(array $op, User $user, int $instituteId): LessonSession
    {
        if (filled($op['session_uuid'] ?? null)) {
            $session = LessonSession::query()
                ->where('uuid', $op['session_uuid'])
                ->whereHas('lesson', fn ($query) => $query->where('institute_id', $instituteId))
                ->first();

            if ($session !== null) {
                return $session;
            }
        }

        if (filled($op['lesson_uuid'] ?? null) && filled($op['session_date'] ?? null)) {
            return $this->openLessonSession->handle(
                $this->lesson($op['lesson_uuid'], $instituteId),
                $op['session_date'],
                $user,
                $op['session_uuid'] ?? null,
            );
        }

        throw (new ModelNotFoundException)->setModel(LessonSession::class, [$op['session_uuid'] ?? null]);
    }

    private function student(string $uuid, int $instituteId): Student
    {
        return Student::where('uuid', $uuid)->where('institute_id', $instituteId)->firstOrFail();
    }

    private function courseCircle(string $uuid, int $instituteId): CourseCircle
    {
        return CourseCircle::where('uuid', $uuid)
            ->whereHas('circle', fn ($q) => $q->where('institute_id', $instituteId))
            ->firstOrFail();
    }

    /**
     * الجلسة التي تقصدها العملية — بمعرّفها، أو بمفتاحها الطبيعي حين لا يُطابق المعرّف.
     *
     * 🔄 م.5.3: العميلُ الذي يفتح جلسةً أوف-لاين يولّد لها uuid ويرسله في
     * attendance.session.open، فتُنشأ به على الخادم ويطابق ما في الطابور. لكن جهازين
     * فتحا نفس الجلسة أوف-لاين — أو مشرفاً سبقهما من اللوحة — يعني أن الصفّ القائم
     * يحمل معرّفاً آخر، والمفتاح الطبيعي (course_circle_id, session_date) هو **الوحيد**
     * الذي يتفق عليه الجميع (وهو قيد unique في الهجرة). فلذلك تُرسَل
     * course_circle_uuid وsession_date مع كل عملية جلسة أُنشئت أوف-لاين، وتُستعمل
     * احتياطاً هنا — وإلا ضاع تفقّدُ يومٍ كاملٍ بـ404 لأن جهازاً آخر سبقه بثانية.
     *
     * @param  array<string, mixed>  $op
     */
    private function attendanceSession(array $op, int $instituteId): AttendanceSession
    {
        $inInstitute = fn () => AttendanceSession::query()
            ->whereHas('courseCircle.circle', fn ($q) => $q->where('institute_id', $instituteId));

        if (filled($op['session_uuid'] ?? null)) {
            $session = $inInstitute()->where('uuid', $op['session_uuid'])->first();

            if ($session !== null) {
                return $session;
            }
        }

        if (filled($op['course_circle_uuid'] ?? null) && filled($op['session_date'] ?? null)) {
            $courseCircle = $this->courseCircle($op['course_circle_uuid'], $instituteId);

            $session = $inInstitute()
                ->where('course_circle_id', $courseCircle->id)
                ->whereDate('session_date', $op['session_date'])
                ->first();

            if ($session !== null) {
                return $session;
            }
        }

        throw (new ModelNotFoundException)->setModel(AttendanceSession::class, [$op['session_uuid'] ?? null]);
    }
}
