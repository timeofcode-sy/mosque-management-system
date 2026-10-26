<?php

namespace App\Models;

use App\Concerns\HasUuid;
use App\Concerns\RecordsSyncChanges;
use App\Contracts\SharedAcrossInstitutes;
use App\Contracts\Syncable;
use App\Enums\CurriculumType;
use App\Support\SyncScope;
use Database\Factories\CurriculumItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * بند ضمن منهج: جزء من الثلاثين، أو متن كالبيقونية، أو الأربعون النبوية.
 */
#[Fillable(['curriculum_id', 'name', 'code', 'sort_order', 'meta', 'is_active'])]
class CurriculumItem extends Model implements SharedAcrossInstitutes, Syncable
{
    /** @use HasFactory<CurriculumItemFactory> */
    use HasFactory, HasUuid, RecordsSyncChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class);
    }

    public function progress(): HasMany
    {
        return $this->hasMany(StudentCurriculumProgress::class);
    }

    /**
     * رقم الجزء إن كان البند جزءاً قرآنياً — ومنه حدوده بالآية في Quran::juzBounds.
     */
    public function juz(): ?int
    {
        $juz = (int) ($this->meta['juz'] ?? 0);

        return $juz >= 1 && $juz <= 30 && $this->curriculum?->type === CurriculumType::Quran ? $juz : null;
    }

    /**
     * قسمُ التسميع إن كان البند حديثاً أو متناً — و`null` لجزءٍ قرآني أو بندٍ مخصّص،
     * فهذان لا يُسمَّعان بمدى من أرقام.
     */
    public function recitationType(): ?CurriculumType
    {
        $type = $this->curriculum?->type;

        return $type === CurriculumType::Hadith || $type === CurriculumType::Mutun ? $type : null;
    }

    /**
     * عدد أحاديث البند أو أبياته — حدُّ «إلى» في المدى. والبند بلا عدّاد وحدةٌ واحدة.
     */
    public function unitCount(): int
    {
        $key = $this->recitationType()?->unitMetaKey();

        return max(1, (int) ($key === null ? 1 : ($this->meta[$key] ?? 1)));
    }

    /**
     * @see Syncable
     */
    public function syncInstituteId(): ?int
    {
        return SyncScope::via(Curriculum::class, $this->curriculum_id);
    }

    /**
     * بندُ منهجٍ عامّ — والمنهجُ المحذوف يُحسب: حذفُ بنده يصل الأجهزةَ كما وصلها إنشاؤه.
     *
     * @see SharedAcrossInstitutes
     */
    public function isShared(): bool
    {
        return Curriculum::withTrashed()->whereKey($this->curriculum_id)->whereNull('institute_id')->exists();
    }
}
