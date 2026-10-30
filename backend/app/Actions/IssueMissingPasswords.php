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
     * @return int عددُ الكلمات المُصدَرة
     */
    public function handle(User $actor, Institute $institute): int
    {
        $issued = 0;

        foreach ($this->credentials->rows($institute, $actor)->where('pending', true) as $row) {
            $this->changePassword->handle($actor, User::findOrFail($row['id']));
            $issued++;
        }

        return $issued;
    }
}
