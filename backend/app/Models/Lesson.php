<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Concerns\HasUuid;
use App\Concerns\RecordsSyncChanges;
use App\Contracts\Syncable;
use App\Enums\LessonAudience;
use App\Enums\LessonSchedule;
use Carbon\CarbonInterface;
use Database\Factories\LessonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * ✅ م.12.1 — درسٌ جماعي: لمرة واحدة أو أسبوعيّ، لحلقاتٍ بعينها أو للمعهد كلّه.
 *
 * 🔄 1.5.1 — `include_unassigned`: درسُ المعهد كلِّه يضمّ الطلابَ بلا حلقةٍ أيضاً (LessonAudienceQuery).
 *
 * `weekdays` أيامُ الأسبوع بترقيم Carbon::dayOfWeek (0 = الأحد)، كأيام الدوام. و`points` نقاطُ حالات الحضور
 * إن خالف الدرسُ إعدادَ المعهد (LessonSettings).
 */
#[Fillable([
    'institute_id', 'lesson_category_id', 'title', 'presenter_name', 'presenter_teacher_id', 'location',
    'description', 'audience', 'include_unassigned', 'schedule', 'starts_on', 'ends_on', 'weekdays', 'start_time', 'end_time',
    'points', 'is_active', 'created_by',
])]
class Lesson extends Model implements Syncable
{
    /** @use HasFactory<LessonFactory> */
    use HasFactory, HasUuid, RecordsSyncChanges, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'audience' => LessonAudience::class,
            'include_unassigned' => 'boolean',
            'schedule' => LessonSchedule::class,
            'starts_on' => DateOnly::class,
            'ends_on' => DateOnly::class,
            'weekdays' => 'array',
            'points' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(LessonCategory::class, 'lesson_category_id');
    }

    public function presenter(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'presenter_teacher_id');
    }

    public function lessonCircles(): HasMany
    {
        return $this->hasMany(LessonCircle::class);
    }

    public function circles(): BelongsToMany
    {
        return $this->belongsToMany(Circle::class, 'lesson_circles');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(LessonSession::class);
    }

    /**
     * هل للدرس موعدٌ في ذلك اليوم؟ الدرسُ لمرة واحدة يومُه `starts_on`، والأسبوعيُّ أيامُه من `weekdays`
     * بين `starts_on` و`ends_on` (والمفتوحُ بلا نهاية).
     */
    public function occursOn(CarbonInterface|string $date): bool
    {
        $day = Carbon::parse($date)->startOfDay();
        $start = Carbon::parse($this->starts_on)->startOfDay();

        if ($this->schedule === LessonSchedule::Once) {
            return $day->equalTo($start);
        }

        if ($day->lt($start) || ($this->ends_on !== null && $day->gt(Carbon::parse($this->ends_on)->startOfDay()))) {
            return false;
        }

        return in_array($day->dayOfWeek, array_map('intval', (array) $this->weekdays), true);
    }

    /**
     * الأيامُ التي للدرس فيها موعدٌ بين تاريخين شاملَين — لتقرير الدرس الأسبوعي.
     *
     * @return list<string>
     */
    public function occurrencesBetween(string $from, string $to): array
    {
        $dates = [];
        $end = Carbon::parse($to)->startOfDay();

        for ($day = Carbon::parse($from)->startOfDay(); $day->lte($end); $day->addDay()) {
            if ($this->occursOn($day)) {
                $dates[] = $day->toDateString();
            }
        }

        return $dates;
    }

    /**
     * @see Syncable
     */
    public function syncInstituteId(): ?int
    {
        return $this->institute_id;
    }
}
