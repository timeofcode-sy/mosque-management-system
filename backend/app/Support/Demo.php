<?php

namespace App\Support;

use App\Models\User;

/**
 * نسخةُ العرض: تثبيتٌ مستقلٌّ ببياناتٍ وهمية يُعرض فيه النظامُ على المساجد والمعاهد (config/nuzuln.php).
 *
 * حساباتُ العرض بأسماءٍ ثابتة وكلمةٍ واحدة (`NUZULN_DEMO_PASSWORD`)، دورٌ لكل حساب — تبذرها
 * DemoShowcaseSeeder وتعرضها صفحةُ الدخول في نسخة العرض وحدها، فيدخل العارضُ بنقرةٍ بأيّ دور.
 */
final class Demo
{
    /** @var array<string, string> اسمُ المستخدم => ما يراه */
    public const ACCOUNTS = [
        'dev1000' => 'المبرمج — كل الصفحات مع أدوات النظام',
        'sadmin1000' => 'المشرف الأعلى — كل المعاهد',
        'rsupervisor1000' => 'مشرف معاهد — يقارن بين معاهده',
        'admin1000' => 'مدير معهد',
        'supervisor1000' => 'مشرف في المعهد',
        'teacher1000' => 'أستاذ حلقة',
        'guardian1000' => 'ولي أمر',
        'student1000' => 'طالب',
    ];

    /**
     * ما تعرضه صفحةُ الدخول للعامّة: أدوارُ المعهد الثلاثة وحدها. وبقيّةُ ACCOUNTS (المبرمج والمشرفون فوق المعهد،
     * وولي الأمر والطالب) قائمةٌ ومحميّةٌ كما هي، لكنّ أسماءها لا تُنشر على الصفحة.
     *
     * @var array<int, string>
     */
    public const PUBLIC = ['admin1000', 'supervisor1000', 'teacher1000'];

    /**
     * @return array<string, string> اسمُ المستخدم => ما يراه
     */
    public static function publicAccounts(): array
    {
        return array_intersect_key(self::ACCOUNTS, array_flip(self::PUBLIC));
    }

    public static function enabled(): bool
    {
        return (bool) config('nuzuln.demo.enabled');
    }

    public static function password(): string
    {
        return (string) config('nuzuln.demo.password');
    }

    public const LOCKED = 'حسابات العرض ثابتة في النسخة التجريبية، كي يدخلها كلُّ من يعرض النظام.';

    /**
     * حسابُ عرضٍ لا تُبدَّل كلمتُه ولا اسمُه ولا يُقفَل ولا يُحذف في نسخة العرض: زائرٌ واحد يبدّل كلمةَ
     * «admin1000» يغلق البابَ على كل عارضٍ بعده حتى إعادة الليل.
     */
    public static function protects(?User $user): bool
    {
        return self::enabled() && $user !== null && array_key_exists((string) $user->username, self::ACCOUNTS);
    }
}
