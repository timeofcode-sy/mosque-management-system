<?php

namespace App\Actions;

use App\Enums\CustomFieldType;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Institute;
use Illuminate\Database\Eloquent\Model;

/**
 * 🔄 1.1.0 — يكتب قيمَ الواصفات المخصّصة لصاحبها (أستاذٌ أو حلقة) — كانت في SaveTeacher وحده، والحلقةُ تُعرَّف
 * واصفاتُها في «الواصفات والصفات» ولا تُكتب لها قيمةٌ في أيّ مكان.
 *
 * واصفاتُ المعهد لهذا الكيان وحدها تُكتب: معرّفٌ لواصفة كيانٍ آخر أو لمعهدٍ آخر يُتجاهل. ومفتاحُ القيمة معرّفُ
 * الواصفة الرقمي (اللوحة) أو uuid (الـAPI). والقيمةُ الفارغة تمحو المحفوظة، فمن أفرغ الحقلَ لا يجده ممتلئاً.
 */
class SyncCustomFieldValues
{
    /**
     * @param  string  $entity  `teacher` · `circle` — مفتاحُ SaveCustomField::ENTITIES
     * @param  array<int|string, mixed>  $values
     */
    public function handle(Institute $institute, Model $owner, string $entity, array $values): void
    {
        if ($values === []) {
            return;
        }

        $fields = CustomField::query()
            ->where('institute_id', $institute->id)
            ->where('entity', $entity)
            ->get(['id', 'uuid', 'type']);

        $byKey = $fields->keyBy('uuid')->union($fields->keyBy('id'));

        foreach ($values as $key => $value) {
            $field = $byKey->get($key);

            if ($field === null) {
                continue;
            }

            $id = $field->id;
            $value = self::normalize($field, $value);

            $where = ['custom_field_id' => $id, 'entity_type' => $owner->getMorphClass(), 'entity_id' => $owner->getKey()];

            if ($value === '' || $value === null || $value === []) {
                // واحدةً واحدة لا حذفاً جماعياً — فيصل الحذفُ الأجهزةَ عبر سجلّ التغييرات.
                CustomFieldValue::query()->where($where)->get()->each->delete();

                continue;
            }

            CustomFieldValue::updateOrCreate($where, ['value' => $value]);
        }
    }

    /**
     * القيمةُ بشكل نوعها أيّاً كان مصدرُها: المنطقيّةُ `true`/`false` (التطبيقُ يبعثها نصّاً)، والمتعدّدةُ قائمةً (التطبيقُ
     * يبعثها نصّاً مفصولاً بفواصل)، والفارغةُ `null` فتُمحى.
     */
    public static function normalize(CustomField $field, mixed $value): mixed
    {
        return match ($field->type) {
            CustomFieldType::Boolean => $value === null || $value === '' ? null : in_array($value, [true, 1, '1', 'true'], true),
            CustomFieldType::MultiSelect => is_array($value)
                ? array_values(array_filter(array_map(fn ($item) => trim((string) $item), $value), fn ($item) => $item !== ''))
                : array_values(array_filter(array_map('trim', preg_split('/[،,\n]+/u', (string) $value) ?: []), fn ($item) => $item !== '')),
            default => $value,
        };
    }

    /**
     * القيمُ المحفوظة لصاحبها: مفتاحُها uuid الواصفة — كما تُرسَل في الحفظ.
     *
     * @return array<string, mixed>
     */
    public static function valuesOf(Model $owner): array
    {
        return CustomFieldValue::query()
            ->where('entity_type', $owner->getMorphClass())
            ->where('entity_id', $owner->getKey())
            ->with('customField:id,uuid')
            ->get()
            ->filter(fn (CustomFieldValue $value) => $value->customField !== null)
            ->mapWithKeys(fn (CustomFieldValue $value) => [$value->customField->uuid => $value->value])
            ->all();
    }
}
