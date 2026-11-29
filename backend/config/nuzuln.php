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

    /*
     * ✅ م.11.5 — نموذج SaaS: حدودُ المعهد (InstituteLimits). المعهدُ الذي أنشأه الفريقُ أو استورده بلا حدود (null)،
     * والمسجَّلُ ذاتياً (11.6) يبدأ بـ`defaults` — «حدودٌ كاملة» بقرار المالك — ويعدّلها الفريقُ لكل معهد.
     */
    'tenancy' => [
        // ✅ م.11.6 — «أنشئ معهدك» مفتوحٌ للعموم. يُطفأ بسطرٍ في .env إن أُسيء استعمالُه، فتعود الصفحةُ تدعو إلى «سجّل مسجدك».
        'signup_enabled' => (bool) env('TENANCY_SIGNUP_ENABLED', true),

        'limits' => [
            'defaults' => [
                'students' => (int) env('TENANCY_MAX_STUDENTS', 1000),
                'teachers' => (int) env('TENANCY_MAX_TEACHERS', 100),
                'circles' => (int) env('TENANCY_MAX_CIRCLES', 100),
                'admins' => (int) env('TENANCY_MAX_ADMINS', 10),
            ],
        ],

        // ✅ م.11.8c — المعهدُ الذي أغلقه مديرُه يبقى مؤرشفاً هذه الأيام (يعيده الفريقُ بتفعيله) ثم يُحذف ملفُّه.
        'archive_grace_days' => (int) env('TENANCY_ARCHIVE_GRACE_DAYS', 30),

        /*
         * ✅ م.11.9a — السعة (`institutes:usage` كلَّ ليلة): حجمُ ملفّ كل معهد، والقرصُ والـinodes، وتنبيهٌ عند كل عتبة.
         * حصّةُ الاستضافة لا يراها PHP (القرصُ الذي يقيسه قرصُ الخادم كلِّه)، فتُكتب هنا من hPanel ويُقاس مجلّدُ الحساب.
         */
        'usage' => [
            'path' => env('TENANCY_USAGE_PATH', env('HOME')),
            'disk_quota_gb' => env('TENANCY_DISK_QUOTA_GB'),
            'inode_quota' => env('TENANCY_INODE_QUOTA'),
            'warn_at' => [60, 80],
        ],

        /*
         * ✅ م.11.9b — المعاهدُ الخاملة (`institutes:prune-inactive` كلَّ ليلة). الخمولُ أيامٌ بلا كتابةٍ تُزامَن.
         * التنبيهُ للفريق في كل معهد، أمّا الأرشفةُ ثم الحذفُ الآليّان فلمعهدٍ سجّل نفسَه **ولم يبدأ قط** (لا تفقّد):
         * معهدٌ له بيانات قد يكون في عطلةٍ بين دورتين، فقرارُه للفريق لا للجدول.
         */
        'inactivity' => [
            'warn_days' => (int) env('TENANCY_INACTIVE_WARN_DAYS', 30),
            'archive_days' => (int) env('TENANCY_INACTIVE_ARCHIVE_DAYS', 60),
            'purge_days' => (int) env('TENANCY_INACTIVE_PURGE_DAYS', 120),
        ],

        /*
         * ✅ م.11.5c — ميزاتُ المعهد (InstituteFeatures): الميزةُ المطفأة تحجب صلاحياتها عن أهل المعهد، فتختفي
         * شاشاتُها في اللوحة والتطبيق ويرفض الخادمُ نقاطها. كلُّها مفعّلةٌ ما لم يُطفئها الفريق.
         */
        'features' => [
            'library' => ['label' => 'المكتبة', 'permissions' => ['library.manage']],
            'badges' => ['label' => 'الشارات', 'permissions' => ['badges.manage', 'badges.award']],
            'exams' => ['label' => 'السبر', 'permissions' => ['exams.conduct']],
            'evaluations' => ['label' => 'التقييمات الدورية', 'permissions' => ['evaluations.view', 'evaluations.manage']],
            'announcements' => ['label' => 'الإعلانات', 'permissions' => ['announcements.view', 'announcements.manage']],
            'hadith_mutun' => ['label' => 'تسميع الحديث والمتون', 'permissions' => ['recitations.hadith', 'recitations.mutun']],
            'custom_fields' => ['label' => 'الحقول المخصّصة', 'permissions' => ['customfields.manage']],
            'reports_export' => ['label' => 'تصدير التقارير', 'permissions' => ['reports.export']],
            'import' => ['label' => 'الاستيراد من Excel', 'permissions' => ['institute.import']],
            'lessons' => ['label' => 'الدروس الجماعية', 'permissions' => ['lessons.manage', 'lessons.attendance']],
        ],
    ],
];
