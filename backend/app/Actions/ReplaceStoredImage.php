<?php

namespace App\Actions;

use App\Support\CardPhoto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * يضع صورةً في عمودها أو يرفعها منه — صورةُ الطالب والأستاذ وشعارُ المعهد من برنامج الإدارة
 * (`/admin/students/{uuid}/photo` · `/admin/teachers/{uuid}/photo` · `/admin/institute/logo`).
 *
 * **الرفعُ قابلٌ للتكرار بلا أثر.** الجهازُ يلتقط الصورةَ أوف-لاين ويرفعها حين تعود الشبكة، وقد
 * تضيع الاستجابةُ بعد أن التُزم الرفع فيعيده. فاسمُ الملفّ هو `upload_uuid` الذي يولّده الجهاز
 * ويثبّته في طابوره، والرفعُ الثاني بنفس المعرّف يجد العمودَ يحمل مسارَه فيعود بلا كتابة — ولا
 * صفَّ في `change_log` ولا ملفَّ ثانٍ. والحذفُ مثلُه: عمودٌ فارغٌ أصلاً نتيجةٌ محقَّقة لا 404.
 *
 * والملفُّ السابق يُحذف من القرص حين يُستبدل أو يُرفع: لا صفَّ يشير إليه بعدها، وبقاؤه يملأ
 * القرصَ بصورٍ لا يراها أحد.
 */
class ReplaceStoredImage
{
    /** نفسُ سقف استمارتَي الطالب والمعهد في اللوحة. */
    public const MAX_KILOBYTES = 2048;

    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'image' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:'.self::MAX_KILOBYTES],
            'upload_uuid' => ['nullable', 'uuid'],
        ];
    }

    /**
     * يحفظ [file] في [directory] على القرص العام ويكتب مسارَه في [column] — ويعيد المسار.
     */
    public function store(Model $model, string $column, string $directory, UploadedFile $file, ?string $uploadUuid = null): string
    {
        $extension = $file->extension() ?: 'jpg';
        $name = Str::lower($uploadUuid ?? (string) Str::uuid7()).'.'.$extension;
        $path = $directory.'/'.$name;
        $previous = $model->getAttribute($column);

        if ($previous === $path) {
            return $path;
        }

        // 🔄 1.3.0 — الاسمُ معرّفٌ يرسله الجهاز: ملفٌّ قائمٌ بهذا الاسم ليس لهذا الصفّ (صورةُ طالبٍ آخر، ولو في
        // معهدٍ آخر) لا يُكتب فوقه — يُعطى الرفعُ اسماً جديداً. والتكرارُ بلا أثر باقٍ بالشرط السابق.
        if (Storage::disk('public')->exists($path)) {
            $name = Str::lower((string) Str::uuid7()).'.'.$extension;
            $path = $directory.'/'.$name;
        }

        $file->storeAs($directory, $name, 'public');
        $model->update([$column => $path]);
        $this->forget($previous);

        return $path;
    }

    /**
     * يفرغ [column] ويحذف ملفَّه.
     */
    public function remove(Model $model, string $column): void
    {
        $previous = $model->getAttribute($column);

        if ($previous === null) {
            return;
        }

        $model->update([$column => null]);
        $this->forget($previous);
    }

    /** مسارٌ على القرص العام وحده: رابطٌ كامل (`https://…`) ليس ملفّاً عندنا. */
    private function forget(?string $path): void
    {
        if ($path === null || $path === '' || str_contains($path, '://')) {
            return;
        }

        Storage::disk('public')->delete($path);
        CardPhoto::forget($path);
    }
}
