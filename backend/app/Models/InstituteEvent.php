<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ✅ م.11.5 — سجلُّ تدقيقٍ لما يقرّره الفريقُ في معهد: إيقافُه وتفعيلُه وأرشفتُه، وتعديلُ حدوده وميزاته (institute_events).
 * مركزيٌّ: عن المعهد لا فيه، ويبقى ولو أُرشف ملفُّه أو استُعيد.
 */
#[Fillable(['institute_id', 'actor_user_id', 'event', 'data'])]
class InstituteEvent extends Model
{
    public const string STATUS_CHANGED = 'status_changed';

    public const string LIMITS_CHANGED = 'limits_changed';

    public const string FEATURES_CHANGED = 'features_changed';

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

    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class)->withTrashed();
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
