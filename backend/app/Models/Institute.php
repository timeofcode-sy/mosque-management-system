<?php

namespace App\Models;

use App\Concerns\HasUuid;
use App\Concerns\RecordsSyncChanges;
use App\Contracts\Syncable;
use App\Enums\InstituteStatus;
use App\Support\InstituteDatabase;
use App\Support\SyncRecorder;
use Database\Factories\InstituteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'short_name', 'logo_path', 'card_logo_png_path', 'card_logo_jpg_path', 'phone', 'email', 'address', 'settings', 'is_active'])]
class Institute extends Model implements Syncable
{
    /** @use HasFactory<InstituteFactory> */
    use HasFactory, HasUuid, RecordsSyncChanges, SoftDeletes;

    /**
     * المعهدُ الجديد يرى في أجهزته الصفاتِ العامّة والمناهجَ العامّة التي سبقته (SharedAcrossInstitutes).
     *
     * ✅ م.11.2 — وفي `per_institute` يزرعها CreateInstitute داخل ملفّه: هنا لا ملفَّ له بعد.
     */
    protected static function booted(): void
    {
        static::created(function (Institute $institute): void {
            if (! InstituteDatabase::isPerInstitute()) {
                app(SyncRecorder::class)->recordSharedCatalogFor($institute);
            }
        });
    }

    /**
     * ✅ م.11.5 — أعمدةُ الفريق لا تسافر إلى الأجهزة: حمولةُ المزامنة `toArray()` (RecordChange)، وفيها عنوانُ
     * المسجِّل وسببُ الإيقاف والحدود. الأجهزةُ تعرف من الخادم ما يُسمح لها به (الصلاحيات) لا كيف حُسب.
     *
     * @var list<string>
     */
    protected $hidden = [
        'status', 'suspended_reason', 'source', 'owner_user_id', 'governorate', 'area', 'audience',
        'limits', 'features', 'signed_up_at', 'last_activity_at', 'signup_ip',
    ];

    /**
     * ✅ م.11.5 — افتراضُ العمودين في النموذج أيضاً: المعهدُ المنشأُ للتوّ لا يُعاد قراءتُه من القاعدة، فلولاهما كانت
     * حالتُه null حتى يُحدَّث.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
        'source' => 'admin',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'is_active' => 'boolean',
            'status' => InstituteStatus::class,
            'limits' => 'array',
            'features' => 'array',
            'signed_up_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    /**
     * ✅ م.11.5 — هل يدخله أهلُه؟ الموقوفُ والمؤرشفُ لا (EnsureInstituteIsOperational)، والفريقُ يدخلهما.
     */
    public function isOperational(): bool
    {
        return ($this->status ?? InstituteStatus::Active) === InstituteStatus::Active;
    }

    public function blockedMessage(): string
    {
        return ($this->status ?? InstituteStatus::Active)->blockedMessage($this->suspended_reason);
    }

    public function events(): HasMany
    {
        return $this->hasMany(InstituteEvent::class)->latest('id');
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    public function circles(): HasMany
    {
        return $this->hasMany(Circle::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function teachers(): HasMany
    {
        return $this->hasMany(Teacher::class);
    }

    /** ✅ م.12.1 */
    public function lessonCategories(): HasMany
    {
        return $this->hasMany(LessonCategory::class);
    }

    /** ✅ م.12.1 */
    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class);
    }

    public function guardians(): HasMany
    {
        return $this->hasMany(Guardian::class);
    }

    public function personalTraits(): HasMany
    {
        return $this->hasMany(PersonalTrait::class);
    }

    public function curricula(): HasMany
    {
        return $this->hasMany(Curriculum::class);
    }

    public function customFields(): HasMany
    {
        return $this->hasMany(CustomField::class);
    }

    public function tags(): HasMany
    {
        return $this->hasMany(Tag::class);
    }

    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class);
    }

    public function currentCourse(): ?Course
    {
        return $this->courses()->where('is_current', true)->first();
    }

    /**
     * @see Syncable
     */
    public function syncInstituteId(): ?int
    {
        return $this->id;
    }
}
