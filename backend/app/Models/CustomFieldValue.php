<?php

namespace App\Models;

use App\Concerns\HasUuid;
use App\Concerns\RecordsSyncChanges;
use App\Contracts\Syncable;
use App\Enums\CustomFieldType;
use App\Support\SyncScope;
use Database\Factories\CustomFieldValueFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['custom_field_id', 'entity_type', 'entity_id', 'value'])]
class CustomFieldValue extends Model implements Syncable
{
    /** @use HasFactory<CustomFieldValueFactory> */
    use HasFactory, HasUuid, RecordsSyncChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }

    public function customField(): BelongsTo
    {
        return $this->belongsTo(CustomField::class);
    }

    public function entity(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * 🔄 1.1.0 — القيمةُ كما تُقرأ: «نعم»/«لا» للمنطقيّة (من اللوحة `true` ومن التطبيق `"true"`)، والمتعدّدةُ بفواصل،
     * والفارغةُ شرطة — في صفحات الطالب والأستاذ والحلقة جميعاً.
     */
    public function displayValue(): string
    {
        $value = $this->value;

        if ($this->customField?->type === CustomFieldType::Boolean) {
            return in_array($value, [true, 1, '1', 'true'], true) ? 'نعم' : 'لا';
        }

        if (is_array($value)) {
            return $value === [] ? '—' : implode('، ', array_map('strval', $value));
        }

        $text = trim((string) $value);

        return $text === '' ? '—' : $text;
    }

    /**
     * @see Syncable
     */
    public function syncInstituteId(): ?int
    {
        return SyncScope::via(CustomField::class, $this->custom_field_id);
    }
}
