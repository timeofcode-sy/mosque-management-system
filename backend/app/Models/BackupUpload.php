<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ✅ م.11.4 — نسخةٌ احتياطية كُتبت، وأين ذهبت (backup_uploads في المركزية).
 */
#[Fillable(['institute_id', 'archive', 'sha256', 'bytes', 'parts', 'message_ids', 'marker', 'status', 'error'])]
class BackupUpload extends Model
{
    public const string SENT = 'sent';

    public const string LOCAL = 'local';

    public const string FAILED = 'failed';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'message_ids' => 'array',
            'bytes' => 'integer',
            'parts' => 'integer',
            'marker' => 'integer',
        ];
    }

    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class)->withTrashed();
    }
}
