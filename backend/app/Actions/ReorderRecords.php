<?php

namespace App\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ترتيبُ العرض بالسحب والإفلات بدل حقلٍ رقميٍّ يكتبه المستخدم.
 *
 * تُنقل الحلقةُ (أو الدوامُ أو الصفة…) إلى موضعها الجديد، ثم يُعاد ترقيمُ القائمة كلِّها 0..n
 * فلا تبقى أرقامٌ مكرَّرة أو فجوات. ويُحفظ ما تغيّر رقمُه وحده، فتصل الأجهزةَ صفوفٌ قليلة
 * في sync/pull لا القائمةُ كلُّها.
 */
class ReorderRecords
{
    /**
     * @param  Collection<int, Model>  $ordered  القائمةُ بترتيبها الحالي كما تُعرض
     * @param  int|string  $key  معرّفُ العنصر المسحوب (id أو uuid)
     * @param  int  $position  موضعُه الجديد بدءاً من صفر
     */
    public function handle(Collection $ordered, int|string $key, int $position, string $column = 'sort_order'): void
    {
        $moved = $ordered->first(fn (Model $model): bool => (string) $model->getKey() === (string) $key
            || (string) $model->getAttribute('uuid') === (string) $key);

        if ($moved === null) {
            return;
        }

        $rest = $ordered->reject(fn (Model $model): bool => $model->is($moved))->values();
        $position = max(0, min($position, $rest->count()));
        $rest->splice($position, 0, [$moved]);

        DB::transaction(function () use ($rest, $column): void {
            foreach ($rest->values() as $index => $model) {
                if ((int) $model->getAttribute($column) !== $index) {
                    $model->forceFill([$column => $index])->save();
                }
            }
        });
    }
}
