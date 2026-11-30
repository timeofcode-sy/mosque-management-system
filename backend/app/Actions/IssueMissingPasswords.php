<?php

namespace App\Actions;

use App\Models\Institute;
use App\Models\User;
use App\Queries\CredentialQuery;

/**
 * يُصدر كلمةً (ثمانية أرقام) لكلّ حسابٍ في المعهد لم تُصدَر له كلمةٌ بعد، ولا يمسّ من صدرت له كلمةٌ أو بدّلها بنفسه.
 *
 * 🔄 1.1.0 — كان في صفحة «بيانات الدخول» في اللوحة وحدها، فصار فعلاً يقرؤه برنامجُ الإدارة أيضاً
 * (`POST /admin/credentials/issue-missing`). والحسابُ يُبلَغ بحراسة ChangeUserPassword نفسِها: الرتبةُ والمعهد.
 */
class IssueMissingPasswords
{
    public function __construct(
        private readonly CredentialQuery $credentials,
        private readonly ChangeUserPassword $changePassword,
    ) {}

    /**
     * عددُ من لم تُصدَر لهم كلمةٌ بعد، مما يراه الفاعل في «بيانات الدخول».
     */
    public function pending(User $actor, Institute $institute): int
    {
        return $this->credentials->rows($institute, $actor)->where('pending', true)->count();
    }

    /**
     * الدفعةُ في الطلب الواحد: كلُّ كلمةٍ تجزئةُ bcrypt بكلفتها الكاملة (~0.3 ثانية على الخادم)، ومعهدٌ بـ260 حساباً
     * دفعةً واحدة يتجاوز مهلةَ الطلب (504). ومن بقي تُصدره الضغطةُ التالية.
     */
    public const int BATCH = 100;

    /**
     * @return int عددُ الكلمات المُصدَرة
     */
    public function handle(User $actor, Institute $institute, ?int $limit = self::BATCH): int
    {
        $issued = 0;

        $pending = $this->credentials->rows($institute, $actor)->where('pending', true);

        foreach ($limit === null ? $pending : $pending->take($limit) as $row) {
            $this->changePassword->handle($actor, User::findOrFail($row['id']));
            $issued++;
        }

        return $issued;
    }
}
