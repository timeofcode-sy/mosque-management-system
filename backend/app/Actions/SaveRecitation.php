<?php

namespace App\Actions;

use App\Enums\CurriculumType;
use App\Enums\MemorizationType;
use App\Enums\RecitationGrade;
use App\Enums\SessionStatus;
use App\Models\AttendanceSession;
use App\Models\CurriculumItem;
use App\Models\Institute;
use App\Models\MemorizationLog;
use App\Models\Student;
use App\Models\User;
use App\Support\CurriculumRecitation;
use App\Support\PointsSettings;
use App\Support\Quran;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * تسجيل تسميع طالب داخل جلسة — قرآناً، أو حديثاً، أو متناً.
 *
 * الأسطر والنقاط تُحسب هنا وتُجمَّد في السجلّ: النقاط للأسطر الجديدة وحدها دون المكرّر
 * (قرار المستخدم) — والمكرّرُ داخل النوع نفسه، فلكلٍّ من الحفظ والتلاوة نقاطُ صفحته — ومعامل
 * التقدير يضربها. تغيير إعدادات النقاط لاحقاً لا يمسّ ما مضى.
 *
 * والحديثُ والمتون مدى من أرقامٍ داخل بندٍ واحد (CurriculumRecitation): نقاطُه للأحاديث أو
 * الأبيات الجديدة × نقاط الوحدة × معامل التقدير. ولا يسجّله إلا من يملك صلاحية قسمه.
 */
class SaveRecitation
{
    public function __construct(
        private readonly BuildStudentCoverageMap $coverageMap,
        private readonly RefreshJuzProgress $juzProgress,
    ) {}

    /**
     * @param  array{uuid?: string|null, from_surah?: int|string|null, from_ayah: int|string, to_surah?: int|string|null, to_ayah: int|string, grade?: string|null, juz?: int|string|null, type?: string|null, curriculum_item_id?: int|null, curriculum_item_uuid?: string|null, notes?: string|null}  $data
     * @param  string|null  $recordedAt  زمن الحدث كما وقع على الجهاز — يمرّره الدفع أوف-لاين
     * @param  int|null  $editingId  سجلّ تُصحّحه اللوحة بمفتاحه الأساسي
     */
    public function handle(
        AttendanceSession $session,
        Student $student,
        array $data,
        ?User $actor = null,
        ?string $recordedAt = null,
        ?int $editingId = null,
    ): MemorizationLog {
        $this->guardSession($session);

        if ($session->isAbsent($student)) {
            throw new RuntimeException('الطالب غائب في هذه الجلسة — لا يُسجَّل له تسميع.');
        }

        // 🔄 العميل أوف-لاين يولّد `uuid` التسميع ويصفّ به التسجيل والتصحيح معاً:
        // لا يملك مفتاحاً أساسياً يشير به إلى سجلٍّ لم يُنشأ على الخادم بعد. فإن
        // وصل معرّفٌ يطابق سجلاً قائماً كان الدفعُ تصحيحاً، وإلا كان تسجيلاً بمعرّفه.
        $log = $this->resolve($student, $data['uuid'] ?? null, $editingId);
        $editingId = $log->exists ? $log->getKey() : null;

        $institute = $session->courseCircle->circle->institute;
        $item = $this->curriculumItem($data, $institute);

        // تصحيحُ تسميع حديثٍ أو متنٍ تعديلٌ عليه — فيُحرس بصلاحية قسمه كالتسجيل نفسه.
        $this->guardCategory($actor, $item?->recitationType());

        if ($editingId !== null && $log->curriculum_item_id !== null) {
            $this->guardCategory($actor, $log->curriculumItem?->recitationType());
        }

        $grade = RecitationGrade::tryFrom((string) ($data['grade'] ?? ''));

        $attributes = $item?->recitationType() !== null
            ? $this->curriculumAttributes($student, $item, $data, $grade, $institute, $editingId)
            : $this->quranAttributes($student, $data, $grade, $institute, $editingId);

        return DB::transaction(function () use ($log, $student, $session, $data, $recordedAt, $grade, $attributes, $actor): MemorizationLog {
            $log->fill([
                'student_id' => $student->id,
                'course_circle_id' => $session->course_circle_id,
                'attendance_session_id' => $session->id,
                'date' => $recordedAt ?? $session->session_date,
                'grade' => $grade,
                ...$attributes,
                'teacher_id' => $actor?->teacher?->id,
                'notes' => blank($data['notes'] ?? null) ? null : $data['notes'],
            ])->save();

            // نسبة الجزء تتبع آياته المسمَّعة، فكل تسميع يعيد حسابها.
            $this->juzProgress->handle($student, $actor);

            return $log;
        });
    }

    /**
     * أعمدةُ التسميع القرآني: مدى بين آيتين، وأسطرُه الجديدة، ونقاطُها.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function quranAttributes(Student $student, array $data, ?RecitationGrade $grade, Institute $institute, ?int $editingId): array
    {
        $fromSurah = (int) ($data['from_surah'] ?? 0);
        $fromAyah = (int) $data['from_ayah'];
        $toSurah = (int) ($data['to_surah'] ?? 0);
        $toAyah = (int) $data['to_ayah'];

        $this->guardRange($fromSurah, $fromAyah, $toSurah, $toAyah);

        $type = MemorizationType::fromInput($data['type'] ?? null);

        $lines = Quran::linesForRange($fromSurah, $fromAyah, $toSurah, $toAyah);
        $newLines = $this->newLines($student, $type, $fromSurah, $fromAyah, $toSurah, $toAyah, $editingId);

        return [
            'curriculum_item_id' => $data['curriculum_item_id'] ?? null,
            'type' => $type,
            'from_surah' => $fromSurah,
            'from_ayah' => $fromAyah,
            'to_surah' => $toSurah,
            'to_ayah' => $toAyah,
            'juz' => blank($data['juz'] ?? null) ? null : (int) $data['juz'],
            'lines' => $lines,
            'new_lines' => $newLines,
            'points' => PointsSettings::for($institute)->quranPoints($newLines, $grade, $type),
        ];
    }

    /**
     * أعمدةُ تسميع الحديث والمتون: البندُ ورقما المدى في عمودَي الآيتين، والسورتان فارغتان.
     *
     * النوعُ حفظٌ دائماً: لا نقاطَ تلاوةٍ في القسمين، والمكرّرُ يُطرح من الحفظ نفسه.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function curriculumAttributes(Student $student, CurriculumItem $item, array $data, ?RecitationGrade $grade, Institute $institute, ?int $editingId): array
    {
        $type = $item->recitationType();
        $from = (int) $data['from_ayah'];
        $to = (int) $data['to_ayah'];
        $count = $item->unitCount();

        if ($from < 1 || $to > $count) {
            throw new RuntimeException($item->name.' فيه '.$count.' '.$type->unitLabel().' — الرقم خارج البند.');
        }

        if ($from > $to) {
            throw new RuntimeException('نهاية المدى قبل بدايته.');
        }

        $newUnits = CurriculumRecitation::newUnits(CurriculumRecitation::coverage($student, $item->id, $editingId), $from, $to);

        return [
            'curriculum_item_id' => $item->id,
            'type' => MemorizationType::Hifz,
            'from_surah' => null,
            'from_ayah' => $from,
            'to_surah' => null,
            'to_ayah' => $to,
            'juz' => null,
            'lines' => null,
            'new_lines' => null,
            'points' => CurriculumRecitation::points(PointsSettings::for($institute), $type, $newUnits, $grade),
        ];
    }

    /**
     * بند المنهج المقصود: بمفتاحه من اللوحة، أو بمعرّفه من الجهاز — مقيَّداً بما يراه المعهد.
     *
     * @param  array<string, mixed>  $data
     */
    private function curriculumItem(array $data, Institute $institute): ?CurriculumItem
    {
        $uuid = $data['curriculum_item_uuid'] ?? null;
        $id = $data['curriculum_item_id'] ?? null;

        if (blank($uuid) && blank($id)) {
            return null;
        }

        $item = CurriculumItem::query()
            ->with('curriculum')
            ->when(filled($uuid), fn ($query) => $query->where('uuid', $uuid), fn ($query) => $query->whereKey($id))
            ->first();

        $owner = $item?->curriculum?->institute_id;

        if ($item === null || ($owner !== null && $owner !== $institute->id)) {
            throw new RuntimeException('بند المنهج غير موجود في هذا المعهد.');
        }

        return $item;
    }

    /**
     * الحديثُ والمتون بإذن: الدورُ يمنحه للمشرف فما فوق، وبطاقةُ الأستاذ تمنحه له.
     * والفاعلُ الفارغ (البذرة والاستيراد) لا يُسأل.
     */
    private function guardCategory(?User $actor, ?CurriculumType $type): void
    {
        if ($actor === null || $type === null || $actor->mayRecite($type)) {
            return;
        }

        throw new RuntimeException('لا تملك صلاحية تسميع '.$type->recitationLabel().'.');
    }

    /**
     * السجلّ الذي يقصده الحفظ: القائم بمعرّفه أو بمفتاحه، أو سجلٌّ جديد يحمل
     * المعرّف الذي ولّده العميل — وإلّا لَتغيّر المعرّفُ بين الجهاز والخادم فصار
     * التصحيحُ من الجهاز نفسه تسجيلاً ثانياً.
     */
    private function resolve(Student $student, ?string $uuid, ?int $editingId): MemorizationLog
    {
        if ($editingId !== null) {
            return MemorizationLog::findOrFail($editingId);
        }

        if (blank($uuid)) {
            return new MemorizationLog;
        }

        // `withTrashed`: التسميع محذوفٌ حذفاً ناعماً، وقيدُ `unique(uuid)` يشمل
        // المحذوف. فإعادةُ إرسال المعرّف نفسه تُحيي الصفَّ ولا تصطدم بالقيد.
        $log = MemorizationLog::withTrashed()->where('uuid', $uuid)->first();

        // 🔒 المعرّفُ يأتي من الجهاز: معرّفٌ لسجلّ طالبٍ آخر — ولو في معهدٍ آخر — لا يُكتب فوقه.
        if ($log !== null && $log->student_id !== $student->id) {
            throw new RuntimeException('هذا المعرّف لسجلِّ طالبٍ آخر.');
        }

        if ($log !== null) {
            $log->restore();

            return $log;
        }

        $fresh = new MemorizationLog;
        $fresh->uuid = $uuid;

        return $fresh;
    }

    private function guardSession(AttendanceSession $session): void
    {
        if ($session->status === SessionStatus::Locked) {
            throw new RuntimeException('الجلسة مقفلة ولا تقبل التعديل.');
        }
    }

    private function guardRange(int $fromSurah, int $fromAyah, int $toSurah, int $toAyah): void
    {
        foreach ([[$fromSurah, $fromAyah], [$toSurah, $toAyah]] as [$surah, $ayah]) {
            $total = Quran::ayahs($surah);

            if ($total === 0) {
                throw new RuntimeException('رقم السورة خارج المصحف.');
            }

            if ($ayah < 1 || $ayah > $total) {
                throw new RuntimeException(Quran::name($surah).' فيها '.$total.' آية — رقم الآية خارج السورة.');
            }
        }

        if ([$fromSurah, $fromAyah] > [$toSurah, $toAyah]) {
            throw new RuntimeException('نهاية المدى قبل بدايته.');
        }
    }

    /**
     * الأسطر الجديدة وحدها: ما لم يسبق للطالب تسميعه **بالنوع نفسه**، محسوباً بالآية ثم محوّلاً أسطراً.
     */
    private function newLines(Student $student, MemorizationType $type, int $fromSurah, int $fromAyah, int $toSurah, int $toAyah, ?int $editingId): float
    {
        $map = $this->coverageMap->handle($student, $editingId, $type);
        $newAyahs = BuildStudentCoverageMap::newAyahsIn($map, $fromSurah, $fromAyah, $toSurah, $toAyah);

        $lines = 0.0;

        foreach ($newAyahs as $surah => $ayahs) {
            $lines += Quran::linesOfAyahs($surah, $ayahs);
        }

        return round($lines, 2);
    }
}
