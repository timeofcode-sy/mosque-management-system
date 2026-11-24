<?php

namespace App\Models;

use App\Enums\InstituteStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ✅ م.11.5 — سجلُّ تدقيقٍ لما يقرّره الفريقُ في معهد: إيقافُه وتفعيلُه وأرشفتُه، وتعديلُ حدوده وميزاته (institute_events) —
 * ومنذ م.11.8 ما يفعله المديرُ بمعهده كلِّه: استيرادٌ من Excel وطلبُ إغلاق.
 * مركزيٌّ: عن المعهد لا فيه، ويبقى ولو أُرشف ملفُّه أو استُعيد.
 */
#[Fillable(['institute_id', 'actor_user_id', 'event', 'data'])]
class InstituteEvent extends Model
{
    public const string STATUS_CHANGED = 'status_changed';

    public const string LIMITS_CHANGED = 'limits_changed';

    public const string FEATURES_CHANGED = 'features_changed';

    /** ✅ م.11.8b — المديرُ أضاف إلى معهده من Excel. */
    public const string WORKBOOK_IMPORTED = 'workbook_imported';

    /** ✅ م.11.8c — المديرُ أغلق معهدَه: أُرشف، ويُحذف ملفُّه بعد المهلة (`purge_after`) ما لم يعده الفريق. */
    public const string CLOSE_REQUESTED = 'close_requested';

    /** ✅ م.11.9b — مضى على المعهد `warn_days` بلا كتابة: نُبّه الفريق مرّةً لكل فترة خمول. */
    public const string INACTIVITY_WARNED = 'inactivity_warned';

    /** ✅ م.11.9b — أُرشف آلياً معهدٌ سجّل نفسَه ولم يبدأ قط، ويُحذف بعد `purge_after` ما لم يُفعَّل. */
    public const string INACTIVE_ARCHIVED = 'inactive_archived';

    /** ✅ م.11.9b — حُذف ملفُّ المعهد وحساباتُ أهله بعد نسخةٍ أخيرة إلى Telegram. */
    public const string PURGED = 'purged';

    /** الأحداثُ التي تضرب موعداً للحذف (`purge_after`). */
    public const array SCHEDULES_PURGE = [self::CLOSE_REQUESTED, self::INACTIVE_ARCHIVED];

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
        ];
    }

    /**
     * سطرُ الحدث كما يقرؤه الفريق في «آخر القرارات»، في اللوحة والتطبيق.
     */
    public function label(): string
    {
        $data = $this->data ?? [];

        return match ($this->event) {
            self::STATUS_CHANGED => 'الحالة: '.(InstituteStatus::tryFrom($data['to'] ?? '')?->label() ?? '').(($data['reason'] ?? null) ? ' — '.$data['reason'] : ''),
            self::LIMITS_CHANGED => 'عُدّلت الحدود',
            self::FEATURES_CHANGED => 'عُدّلت الميزات',
            self::WORKBOOK_IMPORTED => 'استورد المديرُ من Excel: '.collect($data['counts'] ?? [])->map(fn ($count, $label) => "{$label} {$count}")->implode('، '),
            self::CLOSE_REQUESTED => 'أغلق المديرُ المعهد'.(($data['reason'] ?? null) ? ' — '.$data['reason'] : '')
                .(($data['purge_after'] ?? null) ? " (يُحذف ملفُّه بعد {$data['purge_after']} ما لم يُفعَّل)" : ''),
            self::INACTIVITY_WARNED => "خاملٌ منذ {$data['days']} يوماً",
            self::INACTIVE_ARCHIVED => "أُرشف آلياً: خاملٌ منذ {$data['days']} يوماً ولم يبدأ (يُحذف بعد {$data['purge_after']} ما لم يُفعَّل)",
            self::PURGED => 'حُذف نهائياً'.(($data['reason'] ?? null) ? ' — '.$data['reason'] : '')
                .' ('.($data['accounts_removed'] ?? 0).' حساباً)',
            default => $this->event,
        };
    }

    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class)->withTrashed();
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
