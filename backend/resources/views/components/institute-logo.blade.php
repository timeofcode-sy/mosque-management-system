@props([
    'path',
    'alt' => '',
    'imgClass' => '',
    'imgStyle' => null,
    'plate' => 'dark:rounded-md dark:bg-white dark:p-1',
])

@php
    $url = Storage::url($path);
    // القناعُ يُجلب بـ CORS: مسارٌ نسبيٌّ يبقى من أصل الصفحة وإن اختلف APP_URL عن النطاق المزور (www مثلاً).
    $maskUrl = parse_url($url, PHP_URL_PATH) ?: $url;
    $silhouette = App\Support\LogoSilhouette::fits($path);
@endphp

{{--
    شعارُ المعهد بسمتَيه. حروفُه الملوّنة لأرضيةٍ فاتحة لا تُرى على الداكنة، فالشعارُ الشفّاف يُرسم ليلاً ظِلّاً برونزيّاً
    (LogoSilhouette · `[data-logo-silhouette]` في app.css): الصورةُ تبقى شفّافةً تحفظ المقاس والنصَّ البديل، والقناعُ على
    غلافها يلوّن شكلَها — وعلى المستدعي أن يعطي الغلافَ عرضَه (flex/block) ليأخذ مقاسَ الصورة. والمصمتُ الخلفية
    قناعُه مستطيلٌ أصمّ، فيبقى على لوحته البيضاء (`plate`).
--}}
<span
    {{ $attributes }}
    @if ($silhouette) style="--logo-mask: url('{{ $maskUrl }}')" data-logo-silhouette @endif
>
    <img
        src="{{ $url }}"
        alt="{{ $alt }}"
        @class([$imgClass, $plate => ! $silhouette])
        @if ($imgStyle) style="{{ $imgStyle }}" @endif
    />
</span>
