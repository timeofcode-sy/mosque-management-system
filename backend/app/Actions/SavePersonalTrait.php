<?php

namespace App\Actions;

use App\Models\Institute;
use App\Models\PersonalTrait;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * يحفظ صفةً شخصية أو يحذفها — من شاشة «الصفات» في اللوحة ومن برنامج الإدارة.
 */
class SavePersonalTrait
{
    /**
     * الصفةُ العامّة ([$global]) بلا معهد تظهر في المعاهد كلِّها؛ ونطاقُ الصفة لا يتبدّل بعد إنشائها.
     *
     * @param  array{name: string, polarity: string, sort_order?: int, is_active?: bool}  $attributes
     */
    public function handle(Institute $institute, array $attributes, ?PersonalTrait $existing = null, bool $global = false): PersonalTrait
    {
        $payload = [
            'name' => $attributes['name'],
            'polarity' => $attributes['polarity'],
            // الجديدةُ في آخر قسمها (العامّة أو صفات المعهد)؛ ويُعاد ترتيبُها بالسحب.
            'sort_order' => (int) ($attributes['sort_order'] ?? $existing?->sort_order ?? (PersonalTrait::query()
                ->where('institute_id', $global ? null : $institute->id)
                ->max('sort_order') ?? -1) + 1),
            'is_active' => (bool) ($attributes['is_active'] ?? true),
            'institute_id' => $existing !== null ? $existing->institute_id : ($global ? null : $institute->id),
            'slug' => Str::slug($attributes['name']) ?: Str::random(8),
        ];

        if ($existing !== null) {
            $existing->update($payload);

            return $existing->refresh();
        }

        return PersonalTrait::create($payload);
    }

    /**
     * صفةٌ مسنَدةٌ إلى طلابٍ لا تُحذف: حذفُها يمحو أثرها من ملفّاتهم بلا علم.
     */
    public function delete(PersonalTrait $personalTrait): void
    {
        if ($personalTrait->students()->exists()) {
            throw new RuntimeException('لا يمكن حذف صفة مسنَدة إلى طلاب.');
        }

        $personalTrait->delete();
    }
}
