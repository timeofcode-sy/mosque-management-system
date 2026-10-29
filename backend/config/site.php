<?php

/**
 * صفحاتُ الموقع العام (nuzuln.com) — مصدرٌ واحد يُبنى منه الشريطُ العلوي والتذييلُ وخريطةُ الموقع
 * (/sitemap.xml). صفحةٌ جديدة تُضاف هنا فتظهر في الثلاثة معاً.
 *
 * `nav`: ما يظهر في الشريط العلوي، بترتيبه. `pages`: كلُّ صفحةٍ تُفهرس — قالبُها (لتاريخ آخر تعديل
 * في خريطة الموقع) وأولويّتُها وتواترُ تغيّرها.
 */
return [
    'nav' => [
        'home' => 'الرئيسية',
        'about' => 'حول التطبيق',
        'contact' => 'تواصل معنا',
        'mosque-registration.create' => 'سجّل مسجدك',
        'developer' => 'حول المطوِّر',
    ],

    /**
     * الصفحاتُ نفسها في التذييل بنصوصٍ غير نصوص الشريط: محرّكُ البحث يحسب الرابطَ المكرّرَ بنصّه مرّتين.
     */
    'footer' => [
        'home' => 'الصفحة الرئيسية',
        'about' => 'عن تطبيق نزلاً',
        'contact' => 'راسل فريق نزلاً',
        'mosque-registration.create' => 'طلب تسجيل مسجد',
        'developer' => 'الشركة المطوِّرة',
    ],

    'pages' => [
        'home' => ['view' => 'welcome', 'priority' => '1.0', 'changefreq' => 'weekly'],
        'about' => ['view' => 'site.about', 'priority' => '0.9', 'changefreq' => 'monthly'],
        'mosque-registration.create' => ['view' => 'site.register-mosque', 'priority' => '0.9', 'changefreq' => 'monthly'],
        'contact' => ['view' => 'site.contact', 'priority' => '0.8', 'changefreq' => 'monthly'],
        'developer' => ['view' => 'site.developer', 'priority' => '0.6', 'changefreq' => 'yearly'],
        'privacy' => ['view' => 'site.legal', 'priority' => '0.3', 'changefreq' => 'yearly'],
        'terms' => ['view' => 'site.legal', 'priority' => '0.3', 'changefreq' => 'yearly'],
        'account-deletion' => ['view' => 'site.delete-account', 'priority' => '0.2', 'changefreq' => 'yearly'],
    ],

    /** صورةُ المشاركة (Open Graph) لكل صفحةٍ لا تحدّد غيرها: 1200×630. */
    'og_image' => '/brand/og/nuzuln-og.png',

    /** اسمُ الموقع في نتائج البحث وبطاقات المشاركة. */
    'name' => 'نزلاً',
    'tagline' => 'نظام إدارة حلقات تحفيظ القرآن في المساجد والمعاهد',

    /** «كيف تبدأ»: في الرئيسية وفوق استمارة «سجّل مسجدك». */
    'steps' => [
        ['title' => 'أرسل طلب التسجيل', 'text' => 'املأ استمارة «سجّل مسجدك» في دقيقة: اسم المسجد والمدير ورقم الواتساب والمحافظة.'],
        ['title' => 'نتواصل معك ونعرّفك بالنظام', 'text' => 'نتصل بك على واتساب، ونعرض عليك النظام في نسخةٍ تجريبيّة، ونجيب عن أسئلتك.'],
        ['title' => 'نجهّز معهدك', 'text' => 'ندخل الحلقات والأساتذة والطلاب أو نستوردهم من ملف Excel، وتُولَّد حسابات الجميع.'],
        ['title' => 'ابدأ أول تفقّد', 'text' => 'يثبّت الأساتذة التطبيق ويبدؤون التفقّد والتسميع، ويتابع المشرف كلّ شيءٍ من لوحته.'],
    ],
];
