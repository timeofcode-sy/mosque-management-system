<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'device_uuid', 'user_id', 'app', 'last_pulled_seq', 'last_pushed_at', 'last_pulled_at', 'app_version', 'platform',
    'app_build', 'device_type', 'manufacturer', 'brand', 'model', 'os_version', 'sdk_int', 'screen', 'locale',
    'memory_mb', 'is_physical', 'pending_ops', 'failed_ops',
])]
class SyncDevice extends Model
{
    /**
     * اسمُ التطبيق كما يُعرض: الأجهزةُ تبعث معرّفاً لاتينياً (`teacher`، `admin_mobile`…) في
     * `devices/register`، وشاشةُ الأجهزة تقرؤه بالعربية.
     */
    public const APP_LABELS = [
        'teacher' => 'نزلاً · الأستاذ',
        'guardian' => 'نزلاً · ولي الأمر',
        'student' => 'نزلاً · الطالب',
        // 🔄 1.3.0 — صفةُ الإدارة في التطبيق الواحد، بقيمتَي تطبيق الإدارة القديم.
        'admin_mobile' => 'نزلاً · الإدارة (أندرويد)',
        'admin_desktop' => 'نزلاً · الإدارة (ويندوز)',
    ];

    public static function appLabel(?string $app): string
    {
        return self::APP_LABELS[$app] ?? (string) $app;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_pulled_seq' => 'integer',
            'last_pushed_at' => 'datetime',
            'last_pulled_at' => 'datetime',
            'app_build' => 'integer',
            'sdk_int' => 'integer',
            'memory_mb' => 'integer',
            'is_physical' => 'boolean',
            'pending_ops' => 'integer',
            'failed_ops' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
