<?php

namespace App\Support;

use App\Models\Curriculum;
use App\Models\CurriculumItem;
use App\Models\PersonalTrait;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\PersonalTraitSeeder;

/**
 * ✅ م.11.2c — الكتالوجُ العامّ (الصفاتُ والمناهجُ وبنودُها حيث institute_id IS NULL) في التخطيط `per_institute`.
 *
 * في القاعدة الواحدة نسخةٌ واحدة يراها كلُّ معهد. وفي ملفّ لكل معهد نسخةٌ في كل ملف: تُنسخ إلى الملف الجديد من
 * ملفّ معهدٍ قائم (فيرث ما عدّله المشرفُ الأعلى بعد البذر)، أو تُبذر إن لم يسبقه معهد. وتعديلُها بعد ذلك يقع في
 * ملفٍّ واحد، فيوزّعه `institutes:sync-catalog` على البقية.
 *
 * المطابقةُ بالمفتاح الطبيعي لا بالـ uuid — هو مفتاحُ البذور نفسها: الصفةُ والمنهجُ بـ slug، والبندُ بـ slug منهجه
 * ورمزه. والجديدُ يأخذ uuid المصدر، فيستوي المعرّفُ بين الملفّات من بعد.
 *
 * لا يُحذف شيءٌ بالتوزيع: صفٌّ عامٌّ غاب عن المصدر يبقى حيث هو — حذفُ العامّ قرارٌ يُتّخذ في كل معهدٍ بعينه.
 */
class SharedCatalog
{
    /** أعمدةٌ لا تُنسخ: هويّةُ الصفّ في ملفّه، والمعهدُ (NULL أصلاً)، والمفتاحُ الأجنبي يُترجم. */
    private const array LOCAL_COLUMNS = ['id', 'institute_id', 'curriculum_id'];

    /**
     * الكتالوجُ العامّ في الملف المفتوح.
     *
     * @return array{traits: list<array<string, mixed>>, curricula: list<array<string, mixed>>, items: list<array<string, mixed>>}
     */
    public function export(): array
    {
        $curricula = Curriculum::withTrashed()->whereNull('institute_id')->orderBy('id')->get();
        $slugs = $curricula->pluck('slug', 'id');

        return [
            'traits' => PersonalTrait::query()->whereNull('institute_id')->orderBy('id')->get()
                ->map(fn (PersonalTrait $trait): array => $trait->getAttributes())->all(),
            'curricula' => $curricula->map(fn (Curriculum $curriculum): array => $curriculum->getAttributes())->all(),
            'items' => CurriculumItem::query()->whereIn('curriculum_id', $slugs->keys())->orderBy('id')->get()
                ->map(fn (CurriculumItem $item): array => [...$item->getAttributes(), 'curriculum_slug' => $slugs[$item->curriculum_id]])
                ->all(),
        ];
    }

    /**
     * يكتب كتالوجاً في الملف المفتوح: الجديدُ يُنشأ، والقائمُ بمفتاحه يُحدَّث. وكلُّ ذلك عبر Eloquent، فيُسجَّل في
     * تيّار الملف ما لم يُكتم التسجيل — فتراه الأجهزة.
     *
     * @param  array{traits: list<array<string, mixed>>, curricula: list<array<string, mixed>>, items: list<array<string, mixed>>}  $catalog
     * @return int عددُ الصفوف التي أُنشئت أو تغيّرت
     */
    public function import(array $catalog): int
    {
        $changed = 0;

        foreach ($catalog['traits'] as $row) {
            $trait = PersonalTrait::query()->whereNull('institute_id')->where('slug', $row['slug'])->first();
            $changed += $this->write($trait ?? new PersonalTrait, $row);
        }

        $curriculumIds = [];

        foreach ($catalog['curricula'] as $row) {
            $curriculum = Curriculum::withTrashed()->whereNull('institute_id')->where('slug', $row['slug'])->first() ?? new Curriculum;
            $changed += $this->write($curriculum, $row);
            $curriculumIds[$row['slug']] = $curriculum->id;
        }

        foreach ($catalog['items'] as $row) {
            $curriculumId = $curriculumIds[$row['curriculum_slug']] ?? null;

            if ($curriculumId === null) {
                continue;
            }

            $item = CurriculumItem::query()->where('curriculum_id', $curriculumId)->where('code', $row['code'])->first();
            $changed += $this->write($item ?? new CurriculumItem, $row, ['curriculum_id' => $curriculumId]);
        }

        return $changed;
    }

    /**
     * البذورُ العامّة — للملفّ الأوّل حين لا ملفَّ قبله يُنسخ منه.
     */
    public function seed(): void
    {
        (new PersonalTraitSeeder)->run();
        (new CurriculumSeeder)->run();
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $local
     */
    private function write(PersonalTrait|Curriculum|CurriculumItem $model, array $row, array $local = []): int
    {
        $attributes = array_diff_key($row, array_flip([...self::LOCAL_COLUMNS, 'curriculum_slug']));

        // القائمُ يحتفظ بـ uuid ملفّه: الأجهزةُ تعرفه به، وتغييرُه يجعل الصفَّ في عينها صفّاً آخر.
        if ($model->exists) {
            unset($attributes['uuid'], $attributes['created_at']);
        }

        // البندُ بلا عمود معهد: عامّيّتُه من منهجه.
        $model->forceFill($model instanceof CurriculumItem
            ? [...$attributes, ...$local]
            : [...$attributes, ...$local, 'institute_id' => null]);

        if ($model->exists && ! $model->isDirty()) {
            return 0;
        }

        $model->save();

        return 1;
    }
}
