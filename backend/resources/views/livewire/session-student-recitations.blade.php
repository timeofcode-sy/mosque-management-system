<?php

use App\Actions\AwardStudentPoints;
use App\Actions\BuildStudentCoverageMap;
use App\Actions\DeleteRecitation;
use App\Actions\DeleteStudentPoints;
use App\Actions\SaveRecitation;
use App\Enums\CurriculumType;
use App\Enums\MemorizationType;
use App\Enums\PointReason;
use App\Enums\RecitationGrade;
use App\Models\AttendanceSession;
use App\Models\CurriculumItem;
use App\Models\MemorizationLog;
use App\Models\Student;
use App\Models\StudentPoint;
use App\Support\CurriculumRecitation;
use App\Support\PointsSettings;
use App\Support\Quran;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Reactive;
use Livewire\Component;

/**
 * تسميعات الطالب ونقاطه التقديرية داخل جلسة واحدة.
 *
 * مكوّن متداخل لا جزءٌ من صفحة الجلسة: حالة نموذج التسميع (الجزء، السورة، المدى،
 * التقدير) حالةٌ لكل طالب على حدة، ولو عاشت في الصفحة الأم لتضاعفت بعدد الطلاب.
 * أما التفقّد ونسبته فيبقيان في الأم، فهما رقم واحد للحلقة كلها.
 */
new class extends Component
{
    public Student $student;

    public AttendanceSession $session;

    #[Reactive]
    public bool $editable = true;

    public ?int $juz = null;

    /**
     * المدى مقيَّدٌ بالجزء: «من سورة» لا تعرض إلا سور الجزء المختار، و«إلى سورة» لا
     * تعرض إلا ما بعدها منه. وهو ما يطابق ما يفعله الأستاذ فعلاً — يسمّع داخل جزء —
     * ويُسقط من القائمة مئةً وأربع عشرة سورة إلى أقلّها.
     */
    public ?int $fromSurah = null;

    public ?int $toSurah = null;

    public ?int $fromAyah = null;

    public ?int $toAyah = null;

    public string $grade = '';

    /** نوعُ التسميع: حفظ أو تلاوة — ولكلٍّ نقاطُ صفحته، والمكرّرُ يُحسب داخله. */
    public string $type = 'hifz';

    /**
     * قسمُ التسميع: القرآن (مختارٌ دائماً عند الفتح)، أو الحديث، أو المتون لمن أُذن له.
     *
     * والحديثُ والمتون مدى من أرقامٍ داخل بند (CurriculumRecitation): البندُ في
     * curriculumItemId، والرقمان في fromAyah/toAyah نفسيهما.
     */
    public string $category = 'quran';

    public ?int $curriculumItemId = null;

    public string $pointReason = '';

    /** القيمةُ موجبةً دائماً، و`$pointKind` يقول أمنحٌ هي (`award`) أم خصم (`deduct`). */
    public string $pointValue = '';

    public string $pointKind = 'award';

    public string $pointNote = '';

    /** التسميع المفتوح للتصحيح — فارغٌ يعني تسميعاً جديداً. */
    public ?int $editingRecitationId = null;

    /** المنحة المفتوحة للتصحيح — فارغةٌ تعني منحة جديدة. */
    public ?int $editingAwardId = null;

    /**
     * @return Collection<int, MemorizationLog>
     */
    #[Computed]
    public function recitations(): Collection
    {
        return MemorizationLog::query()
            ->where('student_id', $this->student->id)
            ->where('attendance_session_id', $this->session->id)
            ->with('curriculumItem.curriculum')
            ->orderBy('id')
            ->get();
    }

    /**
     * أقسامُ التسميع التي يملكها الحساب — القرآن لكل أحد، والحديثُ والمتون بصلاحيتهما.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function allowedCategories(): array
    {
        return collect(CurriculumType::recitable())
            ->filter(fn (CurriculumType $type) => (bool) auth()->user()?->mayRecite($type))
            ->map(fn (CurriculumType $type) => $type->value)
            ->values()
            ->all();
    }

    /**
     * بنود القسم المختار — مدخل قائمة «البند» في الحديث والمتون.
     *
     * @return EloquentCollection<int, CurriculumItem>
     */
    #[Computed]
    public function curriculumItems(): EloquentCollection
    {
        $type = $this->categoryType();

        return $type === CurriculumType::Quran
            ? new EloquentCollection
            : CurriculumRecitation::items($this->session->courseCircle->circle->institute, $type);
    }

    #[Computed]
    public function currentItem(): ?CurriculumItem
    {
        return $this->curriculumItems->firstWhere('id', $this->curriculumItemId);
    }

    /**
     * @return Collection<int, StudentPoint>
     */
    #[Computed]
    public function awards(): Collection
    {
        return StudentPoint::query()
            ->where('student_id', $this->student->id)
            ->where('attendance_session_id', $this->session->id)
            ->orderBy('id')
            ->get();
    }

    /**
     * ما سمّعه الطالب سابقاً **بالنوع المختار** — منه يُقترح المقطع غير المكتمل، وبه تُطرح الآيات المكرّرة.
     *
     * السجلّ قيد التصحيح يُستثنى منها، وإلا حُسب مكرّراً لنفسه فصارت نقاطه صفراً.
     *
     * @return array<int, array<int, array{int, int}>>
     */
    #[Computed]
    public function coverage(): array
    {
        return app(BuildStudentCoverageMap::class)->handle($this->student, $this->editingRecitationId, MemorizationType::fromInput($this->type));
    }

    /**
     * سور الجزء — مدخل قائمة «من سورة».
     *
     * @return array<int, int>
     */
    #[Computed]
    public function surahsOfJuz(): array
    {
        return Quran::surahsOfJuz($this->juz ?? 30);
    }

    /**
     * سور الجزء ابتداءً من السورة المختارة — مدخل قائمة «إلى سورة»، فالمدى لا يرجع
     * إلى الوراء ولا يتجاوز نهاية الجزء.
     *
     * @return array<int, int>
     */
    #[Computed]
    public function toSurahsOfJuz(): array
    {
        return Quran::surahsOfJuzFrom($this->juz ?? 30, (int) $this->fromSurah);
    }

    /**
     * الأسطر والنقاط المتوقّعة قبل الحفظ — يراها الأستاذ وهو يختار المدى والتقدير.
     *
     * @return array{lines: float, new_lines: float, points: float}
     */
    #[Computed]
    public function preview(): array
    {
        if ($this->categoryType() !== CurriculumType::Quran) {
            return $this->curriculumPreview();
        }

        if (! $this->hasValidRange()) {
            return ['lines' => 0.0, 'new_lines' => 0.0, 'points' => 0.0];
        }

        $lines = Quran::linesForRange($this->fromSurah, $this->fromAyah, $this->toSurah, $this->toAyah);

        $newLines = 0.0;

        foreach (BuildStudentCoverageMap::newAyahsIn($this->coverage, $this->fromSurah, $this->fromAyah, $this->toSurah, $this->toAyah) as $surah => $ayahs) {
            $newLines += Quran::linesOfAyahs($surah, $ayahs);
        }

        $settings = PointsSettings::for($this->session->courseCircle->circle->institute);

        return [
            'lines' => $lines,
            'new_lines' => round($newLines, 2),
            'points' => $settings->quranPoints(round($newLines, 2), RecitationGrade::tryFrom($this->grade), MemorizationType::fromInput($this->type)),
        ];
    }

    /**
     * الحديث والمتون: المدى بأرقام البند، والجديدُ ما لم يُسمَّع منه، والنقاطُ لوحدته.
     *
     * @return array{lines: float, new_lines: float, points: float}
     */
    private function curriculumPreview(): array
    {
        $item = $this->currentItem;
        $from = (int) $this->fromAyah;
        $to = (int) $this->toAyah;

        if ($item === null || $from < 1 || $to > $item->unitCount() || $from > $to) {
            return ['lines' => 0.0, 'new_lines' => 0.0, 'points' => 0.0];
        }

        $new = CurriculumRecitation::newUnits(CurriculumRecitation::coverage($this->student, $item->id, $this->editingRecitationId), $from, $to);
        $settings = PointsSettings::for($this->session->courseCircle->circle->institute);

        return [
            'lines' => (float) ($to - $from + 1),
            'new_lines' => (float) $new,
            'points' => CurriculumRecitation::points($settings, $this->categoryType(), $new, RecitationGrade::tryFrom($this->grade)),
        ];
    }

    public function openRecitation(): void
    {
        $this->editingRecitationId = null;
        unset($this->coverage);

        $this->grade = RecitationGrade::Excellent->value;
        $this->type = MemorizationType::Hifz->value;
        // القرآن مختارٌ دائماً عند الفتح، أيّاً كان القسمُ الذي سُمِّع آخرَ مرّة.
        $this->category = CurriculumType::Quran->value;
        $this->curriculumItemId = null;
        $this->resetValidation();

        $this->resumeFromLastRecitation();

        Flux::modal($this->recitationModal())->show();
    }

    /**
     * تبديلُ القسم يفتحه حيث وقف الطالب فيه — والقسمُ الذي لا يملكه الحساب لا يُختار.
     */
    public function updatedCategory(): void
    {
        if (! in_array($this->category, $this->allowedCategories, true)) {
            $this->category = CurriculumType::Quran->value;
        }

        unset($this->curriculumItems, $this->currentItem, $this->coverage);
        $this->resetValidation();

        if ($this->categoryType() === CurriculumType::Quran) {
            $this->type = MemorizationType::Hifz->value;
            $this->curriculumItemId = null;
            $this->resumeFromLastRecitation();

            return;
        }

        $resume = CurriculumRecitation::resume($this->curriculumItems, CurriculumRecitation::lastOf($this->student, $this->categoryType()));

        $this->curriculumItemId = $resume['item'];
        $this->fromAyah = $resume['from'];
        $this->toAyah = $resume['to'];
    }

    /**
     * بندٌ آخر يُفتح من أوّل رقمٍ لم يُسمَّع منه إلى آخره.
     */
    public function updatedCurriculumItemId(): void
    {
        unset($this->currentItem);

        $item = $this->currentItem;

        if ($item === null) {
            return;
        }

        $count = $item->unitCount();
        $from = 1;

        foreach (CurriculumRecitation::coverage($this->student, $item->id, $this->editingRecitationId) as [$start, $end]) {
            if ($start > $from) {
                break;
            }

            $from = max($from, $end + 1);
        }

        $this->fromAyah = $from > $count ? 1 : $from;
        $this->toAyah = $count;
    }

    /**
     * فتح تسميع مسجَّل على نموذجه لتصحيحه — بمداه كما سُجّل، ولو عبر سورتين.
     */
    public function editRecitation(MemorizationLog $log): void
    {
        if (! $this->editable || ! $this->owns($log)) {
            return;
        }

        $category = $log->curriculumItem?->recitationType();

        if ($category !== null) {
            $this->editCurriculumRecitation($log, $category);

            return;
        }

        $this->editingRecitationId = $log->id;
        $this->category = CurriculumType::Quran->value;
        $this->curriculumItemId = null;
        unset($this->coverage, $this->surahsOfJuz, $this->toSurahsOfJuz);

        $from = (int) $log->from_surah;
        $to = (int) $log->to_surah;
        $recorded = Quran::surahsOfJuz((int) $log->juz);

        // الجزء المسجَّل يُحترم ما دام يسع طرفَي المدى؛ وإلا فُتح على جزء يسعهما —
        // فالنموذج يقيّد القائمة بالجزء، ولا يجوز أن يُسقط نصفَ مدى سُجّل قبل القيد.
        $this->juz = in_array($from, $recorded, true) && in_array($to, $recorded, true)
            ? (int) $log->juz
            : Quran::juzSpanning($from, $to);

        $this->fromSurah = $from;
        $this->toSurah = $to;
        $this->fromAyah = $log->from_ayah;
        $this->toAyah = $log->to_ayah;
        $this->grade = $log->grade?->value ?? RecitationGrade::Excellent->value;
        $this->type = $log->type->value;
        unset($this->coverage);
        $this->resetValidation();

        Flux::modal($this->recitationModal())->show();
    }

    /**
     * تبديلُ النوع يبدّل ما يُعدّ مكرّراً — فيُعاد اقتراحُ المقطع في التسميع الجديد، ويُترك المدى كما هو في التصحيح.
     */
    public function updatedType(): void
    {
        unset($this->coverage);

        if ($this->editingRecitationId === null) {
            $this->suggestRange();
        }
    }

    public function updatedJuz(): void
    {
        unset($this->surahsOfJuz, $this->toSurahsOfJuz);

        $this->selectFirstSurahOfJuz();
    }

    public function updatedFromSurah(): void
    {
        unset($this->toSurahsOfJuz);

        // «إلى سورة» لا تسبق «من سورة»: تغييرُ الأولى يجرّ الثانية معها.
        if (! in_array((int) $this->toSurah, $this->toSurahsOfJuz, true)) {
            $this->toSurah = $this->fromSurah;
        }

        $this->suggestRange();
    }

    public function updatedToSurah(): void
    {
        $this->suggestRange();
    }

    public function saveRecitation(): void
    {
        if (! $this->editable) {
            return;
        }

        if ($this->categoryType() !== CurriculumType::Quran) {
            $this->saveCurriculumRecitation();

            return;
        }

        $this->validate([
            'juz' => ['required', 'integer', 'between:1,30'],
            'fromSurah' => ['required', 'integer', Illuminate\Validation\Rule::in($this->surahsOfJuz)],
            'toSurah' => ['required', 'integer', Illuminate\Validation\Rule::in($this->toSurahsOfJuz)],
            'fromAyah' => ['required', 'integer', 'min:1', 'max:'.Quran::ayahs((int) $this->fromSurah)],
            // القيد المركّب: داخل السورة الواحدة لا تسبق «إلى آية» «من آية». وعبر
            // سورتين لا معنى للمقارنة — الترتيب تحسمه السورتان لا رقما الآيتين.
            'toAyah' => array_filter([
                'required', 'integer', 'min:1', 'max:'.Quran::ayahs((int) $this->toSurah),
                $this->fromSurah === $this->toSurah ? 'gte:fromAyah' : null,
            ]),
            'grade' => ['required', Illuminate\Validation\Rule::enum(RecitationGrade::class)],
            'type' => ['required', Illuminate\Validation\Rule::enum(MemorizationType::class)],
        ], attributes: [
            'fromSurah' => 'من سورة', 'toSurah' => 'إلى سورة',
            'fromAyah' => 'من آية', 'toAyah' => 'إلى آية', 'grade' => 'التقدير', 'type' => 'نوع التسميع',
        ]);

        try {
            app(SaveRecitation::class)->handle(
                $this->session,
                $this->student,
                [
                    'from_surah' => $this->fromSurah,
                    'from_ayah' => $this->fromAyah,
                    'to_surah' => $this->toSurah,
                    'to_ayah' => $this->toAyah,
                    'grade' => $this->grade,
                    'type' => $this->type,
                    'juz' => $this->juz,
                ],
                auth()->user(),
                editingId: $this->editingRecitationId,
            );
        } catch (RuntimeException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        $this->recitationSaved();
    }

    /**
     * تسميعُ حديثٍ أو متن: بندٌ من القسم، ومدى بين رقمين داخله.
     */
    private function saveCurriculumRecitation(): void
    {
        $count = $this->currentItem?->unitCount() ?? 1;

        $this->validate([
            'category' => ['required', Illuminate\Validation\Rule::in($this->allowedCategories)],
            'curriculumItemId' => ['required', 'integer', Illuminate\Validation\Rule::in($this->curriculumItems->modelKeys())],
            'fromAyah' => ['required', 'integer', 'min:1', 'max:'.$count],
            'toAyah' => ['required', 'integer', 'min:1', 'max:'.$count, 'gte:fromAyah'],
            'grade' => ['required', Illuminate\Validation\Rule::enum(RecitationGrade::class)],
        ], attributes: [
            'category' => 'القسم', 'curriculumItemId' => 'البند',
            'fromAyah' => 'من', 'toAyah' => 'إلى', 'grade' => 'التقدير',
        ]);

        try {
            app(SaveRecitation::class)->handle(
                $this->session,
                $this->student,
                [
                    'curriculum_item_id' => $this->curriculumItemId,
                    'from_ayah' => $this->fromAyah,
                    'to_ayah' => $this->toAyah,
                    'grade' => $this->grade,
                ],
                auth()->user(),
                editingId: $this->editingRecitationId,
            );
        } catch (RuntimeException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        $this->recitationSaved();
    }

    private function recitationSaved(): void
    {
        $edited = $this->editingRecitationId !== null;

        $this->editingRecitationId = null;

        unset($this->recitations, $this->coverage);
        Flux::modal($this->recitationModal())->close();
        Flux::toast(variant: 'success', text: $edited ? 'عُدّل التسميع.' : 'سُجّل التسميع.');
    }

    /**
     * فتح تسميع حديثٍ أو متنٍ لتصحيحه — ولا يصحّحه إلا من يملك صلاحية قسمه.
     */
    private function editCurriculumRecitation(MemorizationLog $log, CurriculumType $category): void
    {
        if (! in_array($category->value, $this->allowedCategories, true)) {
            Flux::toast(variant: 'danger', text: 'لا تملك صلاحية تسميع '.$category->recitationLabel().'.');

            return;
        }

        $this->editingRecitationId = $log->id;
        $this->category = $category->value;
        unset($this->curriculumItems, $this->currentItem);
        $this->curriculumItemId = $log->curriculum_item_id;
        $this->fromAyah = $log->from_ayah;
        $this->toAyah = $log->to_ayah;
        $this->grade = $log->grade?->value ?? RecitationGrade::Excellent->value;
        $this->type = MemorizationType::Hifz->value;
        $this->resetValidation();

        Flux::modal($this->recitationModal())->show();
    }

    /**
     * هل يحرّر الحسابُ هذا التسميع؟ تسميعُ الحديث والمتون لمن يملك صلاحية قسمه وحده.
     */
    public function canEdit(MemorizationLog $log): bool
    {
        $category = $log->curriculumItem?->recitationType();

        return $category === null || in_array($category->value, $this->allowedCategories, true);
    }

    private function categoryType(): CurriculumType
    {
        return CurriculumType::tryFrom($this->category) ?? CurriculumType::Quran;
    }

    public function deleteRecitation(MemorizationLog $log): void
    {
        if (! $this->editable || ! $this->owns($log)) {
            return;
        }

        try {
            app(DeleteRecitation::class)->handle($log, auth()->user());
        } catch (RuntimeException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        unset($this->recitations, $this->coverage);
        Flux::toast(variant: 'success', text: 'حُذف التسميع.');
    }

    public function openPoints(): void
    {
        $this->editingAwardId = null;
        $this->pointReason = PointReason::Participation->value;
        $this->pointValue = '';
        $this->pointKind = 'award';
        $this->pointNote = '';
        $this->resetValidation();

        Flux::modal($this->pointsModal())->show();
    }

    /**
     * فتح منحة مسجَّلة على نموذجها لتصحيح قيمتها أو سببها.
     */
    public function editAward(StudentPoint $studentPoint): void
    {
        if (! $this->editable || ! $this->owns($studentPoint)) {
            return;
        }

        $this->editingAwardId = $studentPoint->id;
        $this->pointReason = $studentPoint->reason->value;
        $this->pointValue = (string) abs((float) $studentPoint->points);
        $this->pointKind = (float) $studentPoint->points < 0 ? 'deduct' : 'award';
        $this->pointNote = (string) $studentPoint->note;
        $this->resetValidation();

        Flux::modal($this->pointsModal())->show();
    }

    public function savePoints(): void
    {
        if (! $this->editable) {
            return;
        }

        $this->validate([
            'pointReason' => ['required', Illuminate\Validation\Rule::enum(PointReason::class)],
            'pointValue' => ['required', 'numeric', 'gt:0'],
            'pointKind' => ['required', 'in:award,deduct'],
            'pointNote' => ['nullable', 'string', 'max:500'],
        ], attributes: ['pointReason' => 'السبب', 'pointValue' => 'النقاط', 'pointNote' => 'الملاحظة']);

        try {
            app(AwardStudentPoints::class)->handle(
                $this->student,
                [
                    'points' => $this->pointKind === 'deduct' ? -(float) $this->pointValue : (float) $this->pointValue,
                    'reason' => $this->pointReason,
                    'note' => $this->pointNote,
                ],
                auth()->user(),
                $this->session,
                editingId: $this->editingAwardId,
            );
        } catch (RuntimeException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        $edited = $this->editingAwardId !== null;

        $this->editingAwardId = null;

        unset($this->awards);
        Flux::modal($this->pointsModal())->close();
        Flux::toast(variant: 'success', text: $edited ? 'عُدّلت النقاط.' : 'مُنحت النقاط.');
    }

    public function deleteAward(StudentPoint $studentPoint): void
    {
        if (! $this->editable || ! $this->owns($studentPoint)) {
            return;
        }

        try {
            app(DeleteStudentPoints::class)->handle($studentPoint);
        } catch (RuntimeException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        unset($this->awards);
        Flux::toast(variant: 'success', text: 'حُذفت النقاط.');
    }

    public function recitationModal(): string
    {
        return "recitation-{$this->student->id}";
    }

    /**
     * القيم المعروضة — ومعها قيمةُ منحةٍ قديمة تُصحَّح إن لم تكن منها، كي تبقى مختارة.
     *
     * @return list<float>
     */
    #[Computed]
    public function pointChoices(): array
    {
        $values = array_map('floatval', PointsSettings::AWARD_VALUES);
        $current = (float) $this->pointValue;

        if ($this->editingAwardId !== null && $current > 0 && ! in_array($current, $values, true)) {
            $values[] = $current;
            sort($values);
        }

        return $values;
    }

    /** ما بقي للأستاذ اليوم — و`null` لمن لا حدَّ عليه. */
    #[Computed]
    public function pointsLeft(): ?float
    {
        return app(AwardStudentPoints::class)->remaining(
            $this->student->institute,
            auth()->user(),
            $this->session->session_date->toDateString(),
            $this->editingAwardId,
        );
    }

    public function pointsModal(): string
    {
        return "points-{$this->student->id}";
    }

    /**
     * السجلّ لهذا الطالب في هذه الجلسة — المعرّف يأتي من المتصفّح فلا يُؤتمن وحده.
     */
    private function owns(MemorizationLog|StudentPoint $record): bool
    {
        return $record->student_id === $this->student->id
            && $record->attendance_session_id === $this->session->id;
    }

    /**
     * يفتح النموذج حيث وقف الطالب: جزءُ آخر تسميع له وسورتُه، أو السورة التي بعدها إن ختمها.
     * ولا تسميع سابقاً ⇒ الجزء الثلاثون وأولُ سوره.
     */
    private function resumeFromLastRecitation(): void
    {
        $last = MemorizationLog::query()
            ->where('student_id', $this->student->id)
            ->whereNotNull('to_surah')
            ->whereNotNull('to_ayah')
            ->latest('id')
            ->first(['juz', 'to_surah', 'to_ayah']);

        if ($last === null) {
            $this->juz = 30;
            $this->selectFirstSurahOfJuz();

            return;
        }

        $resume = Quran::resumeAfter($last->juz, (int) $last->to_surah, (int) $last->to_ayah);

        $this->juz = $resume['juz'];
        $this->fromSurah = $resume['surah'];
        $this->toSurah = $resume['surah'];

        unset($this->surahsOfJuz, $this->toSurahsOfJuz);

        $this->suggestRange();
    }

    private function selectFirstSurahOfJuz(): void
    {
        $this->fromSurah = Quran::surahsOfJuz($this->juz ?? 30)[0] ?? 1;
        $this->toSurah = $this->fromSurah;

        unset($this->toSurahsOfJuz);

        $this->suggestRange();
    }

    /**
     * الافتراض: أوّل مقطع غير مغطّى في سورة البداية — الملك 1–12 مسجّلة ⇒ يُقترح 13–30.
     *
     * وحين يمتدّ المدى إلى سورةٍ أخرى فآخرُها هو النهاية المفترَضة: المقاطع غير المغطّاة
     * تُحسب داخل سورةٍ واحدة، ولا معنى لها على الطرف البعيد من مدى عابر.
     */
    private function suggestRange(): void
    {
        [$from, $to] = BuildStudentCoverageMap::firstGapIn($this->coverage, (int) $this->fromSurah);

        $this->fromAyah = $from;
        $this->toAyah = $this->fromSurah === $this->toSurah ? $to : Quran::ayahs((int) $this->toSurah);
    }

    private function hasValidRange(): bool
    {
        return $this->fromSurah !== null
            && $this->toSurah !== null
            && $this->fromAyah !== null
            && $this->toAyah !== null
            && $this->fromAyah >= 1
            && $this->fromAyah <= Quran::ayahs($this->fromSurah)
            && $this->toAyah >= 1
            && $this->toAyah <= Quran::ayahs($this->toSurah)
            && [$this->fromSurah, $this->fromAyah] <= [$this->toSurah, $this->toAyah];
    }
}; ?>

<div class="flex w-full flex-wrap items-center gap-2">
    <flux:button
        size="sm"
        variant="subtle"
        icon="book-open"
        :disabled="! $editable"
        wire:click="openRecitation"
        :data-test="'open-recitation-'.$student->id"
    >تسميع</flux:button>

    <flux:button
        size="sm"
        variant="subtle"
        icon="star"
        :disabled="! $editable"
        wire:click="openPoints"
        :data-test="'open-points-'.$student->id"
    >نقاط</flux:button>

    {{-- القلم يفتح المسجَّل على نموذجه، فالخطأ في التقدير أو المدى يُصحَّح ولا يُمحى ويُعاد --}}
    @foreach ($this->recitations as $log)
        <flux:badge wire:key="recitation-{{ $log->id }}" size="sm" :color="$log->grade?->color() ?? 'zinc'" class="latin-numerals">
            {{ $log->curriculumItem?->recitationType()?->recitationLabel() ?? $log->type->label() }}:
            {{ $log->rangeLabel() }}
            @if ($log->grade) · {{ $log->grade->label() }} @endif
            · {{ rtrim(rtrim(number_format((float) $log->points, 2, '.', ''), '0'), '.') }} نقطة
            @if ($editable && $this->canEdit($log))
                <x-badge-edit
                    wire:click="editRecitation('{{ $log->uuid }}')"
                    :data-test="'edit-recitation-'.$log->id"
                />
                <flux:badge.close wire:click="deleteRecitation('{{ $log->uuid }}')" />
            @endif
        </flux:badge>
    @endforeach

    @foreach ($this->awards as $award)
        <flux:badge wire:key="award-{{ $award->id }}" size="sm" :color="$award->points < 0 ? 'red' : 'green'" class="latin-numerals">
            {{ $award->points > 0 ? '+' : '' }}{{ rtrim(rtrim(number_format((float) $award->points, 2, '.', ''), '0'), '.') }}
            {{ $award->reason->label() }}
            @if ($editable)
                <x-badge-edit
                    wire:click="editAward('{{ $award->uuid }}')"
                    :data-test="'edit-award-'.$award->id"
                />
                <flux:badge.close wire:click="deleteAward('{{ $award->uuid }}')" />
            @endif
        </flux:badge>
    @endforeach

    <flux:modal :name="$this->recitationModal()" class="w-full max-w-lg">
        <form wire:submit="saveRecitation" class="space-y-6">
            <flux:heading size="lg">{{ $editingRecitationId ? 'تعديل تسميع' : 'تسميع' }} {{ $student->full_name }}</flux:heading>

            {{-- القسمُ أولاً، والقرآن مختارٌ عند كل فتح. والقسمُ الذي لم يُؤذن به للحساب يظهر معطَّلاً --}}
            <flux:field>
                <flux:label>القسم</flux:label>

                <div class="flex w-full rounded-lg shadow-xs" role="radiogroup">
                    @foreach (CurriculumType::recitable() as $case)
                        @php($allowed = in_array($case->value, $this->allowedCategories, true))
                        <button
                            type="button"
                            role="radio"
                            aria-checked="{{ $category === $case->value ? 'true' : 'false' }}"
                            @if ($allowed) wire:click="$set('category', '{{ $case->value }}')" @else disabled title="لا تملك صلاحية تسميع {{ $case->recitationLabel() }}" @endif
                            data-test="recitation-category-{{ $student->id }}-{{ $case->value }}"
                            @class([
                                'flex-1 border px-3 py-2 text-center text-sm font-medium transition first:rounded-s-lg last:rounded-e-lg -me-px last:me-0',
                                'bg-primary text-white border-primary' => $category === $case->value,
                                'border-line text-ink hover:bg-sunken' => $category !== $case->value && $allowed,
                                'border-line text-muted cursor-not-allowed opacity-50' => ! $allowed,
                            ])
                        >{{ $case->recitationLabel() }}</button>
                    @endforeach
                </div>
            </flux:field>

            @if ($category === CurriculumType::Quran->value)
            {{-- النوعُ أولاً: نقاطُ صفحته من إعدادات المعهد، وما يُعدّ مكرّراً يُحسب داخله --}}
            <flux:field>
                <flux:label>نوع التسميع</flux:label>

                <div class="flex w-full rounded-lg shadow-xs" role="radiogroup">
                    @foreach (MemorizationType::cases() as $case)
                        <button
                            type="button"
                            role="radio"
                            aria-checked="{{ $type === $case->value ? 'true' : 'false' }}"
                            wire:click="$set('type', '{{ $case->value }}')"
                            data-test="recitation-type-{{ $student->id }}-{{ $case->value }}"
                            @class([
                                'flex-1 border px-3 py-2 text-center text-sm font-medium transition first:rounded-s-lg last:rounded-e-lg -me-px last:me-0',
                                'bg-primary text-white border-primary' => $type === $case->value,
                                'border-line text-ink hover:bg-sunken' => $type !== $case->value,
                            ])
                        >{{ $case->label() }}</button>
                    @endforeach
                </div>
            </flux:field>

            {{-- الجزء: هو ما يقيّد القائمتين تحته --}}
            <flux:select wire:model.live="juz" label="الجزء" class="latin-numerals" :data-test="'recitation-juz-'.$student->id">
                @for ($number = 1; $number <= 30; $number++)
                    <flux:select.option :value="$number">{{ $number }}</flux:select.option>
                @endfor
            </flux:select>

            <div class="grid gap-6 sm:grid-cols-2">
                <flux:select wire:model.live="fromSurah" label="من سورة" :data-test="'recitation-from-surah-'.$student->id">
                    @foreach ($this->surahsOfJuz as $number)
                        <flux:select.option :value="$number">{{ $number }} · {{ Quran::name($number) }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:input
                    wire:model.live="fromAyah"
                    type="number" min="1" :max="Quran::ayahs((int) $fromSurah)"
                    label="من آية"
                    class="latin-numerals"
                    :data-test="'recitation-from-'.$student->id"
                />
            </div>

            <div class="grid gap-6 sm:grid-cols-2">
                <flux:select wire:model.live="toSurah" label="إلى سورة" :data-test="'recitation-to-surah-'.$student->id">
                    @foreach ($this->toSurahsOfJuz as $number)
                        <flux:select.option :value="$number">{{ $number }} · {{ Quran::name($number) }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:input
                    wire:model.live="toAyah"
                    type="number" min="1" :max="Quran::ayahs((int) $toSurah)"
                    label="إلى آية"
                    class="latin-numerals"
                    :data-test="'recitation-to-'.$student->id"
                />
            </div>
            @else
                @php($unit = CurriculumType::from($category)->unitLabel())

                {{-- البندُ يقيّد المدى: «من» و«إلى» رقما حديثٍ أو بيتٍ داخله --}}
                <flux:select wire:model.live="curriculumItemId" label="البند" :data-test="'recitation-item-'.$student->id">
                    @foreach ($this->curriculumItems as $item)
                        <flux:select.option :value="$item->id">{{ $item->name }} ({{ $item->unitCount() }})</flux:select.option>
                    @endforeach
                </flux:select>

                @if ($this->curriculumItems->isEmpty())
                    <flux:text>لا بنودَ فعّالة في هذا القسم — تُضاف من شاشة المناهج.</flux:text>
                @endif

                <div class="grid gap-6 sm:grid-cols-2">
                    <flux:input
                        wire:model.live="fromAyah"
                        type="number" min="1" :max="$this->currentItem?->unitCount()"
                        :label="'من '.$unit"
                        class="latin-numerals"
                        :data-test="'recitation-from-'.$student->id"
                    />

                    <flux:input
                        wire:model.live="toAyah"
                        type="number" min="1" :max="$this->currentItem?->unitCount()"
                        :label="'إلى '.$unit"
                        class="latin-numerals"
                        :data-test="'recitation-to-'.$student->id"
                    />
                </div>
            @endif

            <flux:field>
                <flux:label>التقدير</flux:label>

                <div class="flex w-full rounded-lg shadow-xs" role="radiogroup">
                    @foreach (RecitationGrade::cases() as $case)
                        <button
                            type="button"
                            role="radio"
                            aria-checked="{{ $grade === $case->value ? 'true' : 'false' }}"
                            wire:click="$set('grade', '{{ $case->value }}')"
                            data-test="recitation-grade-{{ $student->id }}-{{ $case->value }}"
                            @class([
                                'flex-1 border px-3 py-2 text-center text-sm font-medium transition first:rounded-s-lg last:rounded-e-lg -me-px last:me-0',
                                'bg-primary text-white border-primary' => $grade === $case->value,
                                'border-line text-ink hover:bg-sunken' => $grade !== $case->value,
                            ])
                        >{{ $case->label() }}</button>
                    @endforeach
                </div>
            </flux:field>

            <div class="latin-numerals rounded-lg border border-line bg-surface p-3 text-sm">
                <span class="text-muted">{{ match ($category) { 'hadith' => 'الأحاديث', 'mutun' => 'الأبيات', default => 'الأسطر' } }}</span>
                {{ $this->preview['lines'] }}
                <span class="mx-2 text-muted">·</span>
                <span class="text-muted">الجديد</span>
                {{ $this->preview['new_lines'] }}
                <span class="mx-2 text-muted">·</span>
                <span class="text-muted">النقاط</span>
                <span class="font-semibold text-primary" data-test="recitation-points-{{ $student->id }}">{{ $this->preview['points'] }}</span>
            </div>

            <div class="flex gap-2">
                <flux:button type="submit" variant="primary" :data-test="'save-recitation-'.$student->id">حفظ</flux:button>
                <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
            </div>
        </form>
    </flux:modal>

    <flux:modal :name="$this->pointsModal()" class="w-full max-w-lg">
        <form wire:submit="savePoints" class="space-y-6">
            <flux:heading size="lg">{{ $editingAwardId ? 'تعديل النقاط' : 'نقاط تقديرية' }} · {{ $student->full_name }}</flux:heading>

            <flux:select wire:model="pointReason" label="السبب" :data-test="'point-reason-'.$student->id">
                @foreach (PointReason::options() as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:radio.group wire:model.live="pointKind" variant="segmented" label="النوع" :data-test="'point-kind-'.$student->id">
                <flux:radio value="award" label="منح" />
                <flux:radio value="deduct" label="خصم" />
            </flux:radio.group>

            <flux:radio.group wire:model="pointValue" variant="segmented" label="النقاط" class="latin-numerals" :data-test="'point-value-'.$student->id">
                @foreach ($this->pointChoices as $choice)
                    <flux:radio
                        :value="(string) $choice"
                        :label="(string) $choice"
                        :disabled="$pointKind === 'award' && $this->pointsLeft !== null && $choice > $this->pointsLeft"
                    />
                @endforeach
            </flux:radio.group>

            @if ($this->pointsLeft !== null && $pointKind === 'award')
                <flux:text class="latin-numerals" :data-test="'points-left-'.$student->id">بقي لك لهذا اليوم {{ $this->pointsLeft }} نقطة.</flux:text>
            @endif

            <flux:textarea wire:model="pointNote" label="ملاحظة" rows="2" />

            <div class="flex gap-2">
                <flux:button type="submit" variant="primary" :data-test="'save-points-'.$student->id">حفظ</flux:button>
                <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
            </div>
        </form>
    </flux:modal>
</div>
