<?php

namespace App\Actions;

use App\Enums\CourseStatus;
use App\Enums\SyncOperation;
use App\Models\Course;
use App\Models\Institute;
use App\Support\InstituteDatabase;
use App\Support\SyncRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * إنشاء معهد جديد ومعه ما لا تعمل اللوحة بدونه.
 *
 * الدورة الأولى ليست ترفاً: كل الشاشات التشغيلية مشتقّة من currentCourse، والمعهد
 * الفارغ يستقبل صاحبه بست شاشات تقول «لا توجد دورة جارية». تُنشأ مسودّةً لا جاريةً
 * فالتواريخ والدوامات قرار صاحب المعهد.
 *
 * المناهج العامة (institute_id IS NULL) والصفات الافتراضية متاحة تلقائياً بحكم
 * استعلاماتها — لا بذر مطلوب لها.
 *
 * ✅ م.11.2 — وفي `per_institute` على ثلاث خطوات لا معاملةٍ واحدة: سجلُّ المعهد في المركزية، ثم ملفُّه
 * (InstituteDatabase::create)، ثم ما يُزرع فيه داخل ملفّه. لا يُبدَّل الملفُّ داخل معاملة، فإن فشلت خطوةٌ
 * مُحي الملفُّ والسجلُّ معاً ولا يبقى معهدٌ بلا ملفّ.
 */
class CreateInstitute
{
    public function __construct(
        private readonly InstituteDatabase $databases,
        private readonly SyncRecorder $recorder,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(array $attributes): Institute
    {
        if (! InstituteDatabase::isPerInstitute()) {
            return DB::transaction(function () use ($attributes): Institute {
                $institute = Institute::create($attributes);
                $this->createFirstCourse($institute);

                return $institute;
            });
        }

        // تيّارُ المعهد في ملفّه، والملفُّ لم يُخلق بعد — فيُسجَّل إنشاؤه من داخله أدناه.
        $institute = $this->recorder->without(fn (): Institute => Institute::create($attributes));

        try {
            $this->databases->create($institute);

            $this->databases->run($institute, fn () => DB::transaction(function () use ($institute): void {
                $this->recorder->record($institute, SyncOperation::Create);
                $this->recorder->recordSharedCatalogFor($institute);
                $this->createFirstCourse($institute);
            }));
        } catch (Throwable $exception) {
            // بلا تسجيل: لا ملفَّ يُكتب فيه حذفُه، ولا جهازَ رأى إنشاءَه.
            $this->databases->forget($institute);
            $this->recorder->without(fn () => $institute->forceDelete());

            throw $exception;
        }

        return $institute;
    }

    private function createFirstCourse(Institute $institute): void
    {
        Course::create([
            'institute_id' => $institute->id,
            'name' => 'دورة '.Carbon::today()->year,
            'starts_on' => Carbon::today()->toDateString(),
            'ends_on' => Carbon::today()->addMonths(3)->toDateString(),
            'status' => CourseStatus::Draft,
            'is_current' => false,
        ]);
    }
}
