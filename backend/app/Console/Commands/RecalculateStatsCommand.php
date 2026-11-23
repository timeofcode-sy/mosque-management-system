<?php

namespace App\Console\Commands;

use App\Actions\RecalculateCircleStats;
use App\Concerns\RunsInInstituteFiles;
use App\Models\Course;
use App\Models\Institute;
use App\Support\InstituteDatabase;
use Illuminate\Console\Command;

/**
 * إعادة بناء إحصاء الحلقات وترتيبها من سجل التفقّد.
 *
 * الحساب يجري عادةً لحظة إغلاق كل جلسة؛ هذا الأمر للحالات التي يتخلّف فيها الإحصاء:
 * بيانات مستوردة، أو تعديل رجعي واسع، أو بذر قاعدة تطوير.
 */
class RecalculateStatsCommand extends Command
{
    use RunsInInstituteFiles;

    protected $signature = 'mousqe:recalculate-stats
        {--course= : معرّف الدورة، وإلا فكل الدورات الجارية}
        {--institute= : uuid المعهد (يلزم مع --course في per_institute)}';

    protected $description = 'إعادة حساب إحصاء الحلقات اليومي والتراكمي وترتيبها في الدوام';

    /**
     * ✅ م.11.2c — في `per_institute` معرّفاتُ الدورات تتكرّر بين الملفّات، فـ`--course` يحتاج `--institute` معه.
     */
    public function handle(RecalculateCircleStats $recalculate): int
    {
        $institute = $this->option('institute')
            ? Institute::query()->where('uuid', $this->option('institute'))->firstOrFail()
            : null;

        if ($this->option('course') && $institute === null && InstituteDatabase::isPerInstitute()) {
            $this->components->error('في تخطيط per_institute حدّد المعهدَ مع الدورة: --institute=<uuid>.');

            return self::FAILURE;
        }

        return $this->inEachInstituteFile(fn (): int => $this->recalculate($recalculate), $institute === null ? null : collect([$institute]));
    }

    private function recalculate(RecalculateCircleStats $recalculate): int
    {
        $courses = $this->option('course')
            ? Course::query()->whereKey($this->option('course'))->get()
            : Course::query()->where('is_current', true)->get();

        if ($courses->isEmpty()) {
            $this->components->warn('لا توجد دورة مطابقة.');

            return self::FAILURE;
        }

        foreach ($courses as $course) {
            $this->components->task(
                "إعادة حساب {$course->name}",
                fn () => $recalculate->forCourse($course->id) ?? true,
            );
        }

        return self::SUCCESS;
    }
}
