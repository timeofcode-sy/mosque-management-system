<?php

/**
 * بيانات التواصل العامة التي يعرضها الموقع التعريفي (nuzuln.com). تُضبط من البيئة؛
 * وما لم يُضبط منها لا يُعرض أصلاً — فلا تظهر أرقامٌ تجريبية في موقعٍ منشور.
 */
return [
    'domain' => env('NUZULN_DOMAIN', 'nuzuln.com'),
    'phone' => env('NUZULN_PHONE'),
    'email' => env('NUZULN_EMAIL'),
    'place' => env('NUZULN_PLACE', 'دمشق، الجمهورية العربية السورية'),

    /*
     * نسخةُ العرض (demo.nuzuln.com): تثبيتٌ مستقلٌّ بقاعدته، تُعرض فيه اللوحةُ على المساجد والمعاهد
     * ببياناتٍ وهمية كاملة. `demo:reset` لا يعمل إلا هنا، ويُعاد كلَّ ليلة فيمحو ما عبث به الزائرون.
     * 🔴 لا تُضبط على خادم المعاهد الحقيقي: التفعيلُ يبيح مسحَ القاعدة كلِّها.
     */
    /*
     * سجلُّ التغييرات: يُؤرشف كلَّ ليلةٍ في ملفٍّ مضغوطٍ لكل يوم (mousqe:archive-change-log)، ثم تُحذف
     * من القاعدة النسخُ القديمة التي حلّت محلَّها أحدث. المجلّدُ خارج جذر الويب، ويُستحسن قرصٌ آخر
     * كمجلّد النسخ الاحتياطي.
     */
    'change_log' => [
        'archive_path' => env('CHANGE_LOG_ARCHIVE_PATH') ?: storage_path('app/private/change-log'),
        'keep_days' => (int) env('CHANGE_LOG_KEEP_DAYS', 30),
    ],

    'sync' => [
        // يُرفع بعد استعادة نسخةٍ قديمة: الأجهزةُ تعيد بناء مخزنها وتُبقي طابورها (docs/DEPLOYMENT.md §ب.11).
        'epoch' => (int) env('SYNC_EPOCH', 1),
        'failures_keep_days' => (int) env('SYNC_FAILURES_KEEP_DAYS', 90),
    ],

    'demo' => [
        'enabled' => (bool) env('NUZULN_DEMO', false),
        'password' => env('NUZULN_DEMO_PASSWORD', 'demo1234'),
    ],
];
