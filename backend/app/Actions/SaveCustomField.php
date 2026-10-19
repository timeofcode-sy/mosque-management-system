<?php

namespace App\Actions;

use App\Models\CustomField;
use App\Models\Institute;
use Illuminate\Support\Str;

/**
 * يحفظ واصفةً مخصّصة — من شاشة «الواصفات المخصّصة» في اللوحة ومن برنامج الإدارة.
 *
 * والخياراتُ تأتي نصّاً بسطرٍ لكل خيار (كما تُكتب في الاستمارة) أو قائمة، والمفتاحُ البرمجيُّ
 * يُشتقّ من الاسم إن تُرك.
 */
class SaveCustomField
{
    public const ENTITIES = [
        'student' => 'الطالب',
        'teacher' => 'الأستاذ',
        'circle' => 'الحلقة',
    ];

    /**
     * @param  array{entity: string, label: string, key?: ?string, type: string, options?: string|array<int, string>|null, group?: ?string, is_required?: bool, is_active?: bool, sort_order?: int}  $attributes
     */
    public function handle(Institute $institute, array $attributes, ?CustomField $existing = null): CustomField
    {
        $options = is_array($attributes['options'] ?? null)
            ? $attributes['options']
            : explode("\n", (string) ($attributes['options'] ?? ''));

        $options = collect($options)->map(fn ($line) => trim((string) $line))->filter()->values()->all();

        $payload = [
            'institute_id' => $institute->id,
            'entity' => $attributes['entity'],
            'label' => $attributes['label'],
            // المفتاحُ يبقى عند التعديل: القيمُ المخزَّنة معلَّقةٌ عليه، وتوليدُه من
            // العنوان من جديد يقطعها عن واصفتها. والعنوانُ العربيُّ قد لا يعطي slug.
            'key' => ($attributes['key'] ?? null)
                ?: $existing?->key
                ?: $this->generatedKey($institute, $attributes['entity'], $attributes['label']),
            'type' => $attributes['type'],
            'options' => $options ?: null,
            'group' => ($attributes['group'] ?? null) ?: null,
            'is_required' => (bool) ($attributes['is_required'] ?? false),
            'is_active' => (bool) ($attributes['is_active'] ?? true),
            // الجديدةُ في آخر القائمة؛ ويُعاد ترتيبُها بالسحب.
            'sort_order' => (int) ($attributes['sort_order'] ?? $existing?->sort_order ?? (CustomField::query()
                ->where('institute_id', $institute->id)
                ->max('sort_order') ?? -1) + 1),
        ];

        if ($existing !== null) {
            $existing->update($payload);

            return $existing->refresh();
        }

        return CustomField::create($payload);
    }

    /**
     * المفتاحُ لا يُكتب في الواجهات: يُشتقّ من اسم الواصفة، ويُزاد لاحقةً إن سبقته واصفةٌ أخرى
     * في الكيان نفسه — فلا يصطدم بقيد (institute_id, entity, key).
     */
    private function generatedKey(Institute $institute, string $entity, string $label): string
    {
        $base = Str::limit(Str::slug($label, '_'), 56, '') ?: 'field_'.Str::lower(Str::random(6));
        $key = $base;
        $suffix = 1;

        while (CustomField::withTrashed()->where('institute_id', $institute->id)->where('entity', $entity)->where('key', $key)->exists()) {
            $key = $base.'_'.(++$suffix);
        }

        return $key;
    }
}
