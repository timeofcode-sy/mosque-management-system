<?php

namespace App\Support;

use App\Contracts\Syncable;
use App\Exceptions\CrossInstituteWrite;
use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * حاجزُ كتابةٍ بنيويّ: داخل طلبٍ يعمل في معهدٍ بعينه لا يُحفظ صفٌّ يخصّ معهداً آخر.
 *
 * كان العزلُ شرطاً يكتبه المبرمجُ في كل استعلام، فنسيانُه يمرّ بلا أثر (a01c914: معرّفٌ من جهاز كتب
 * فوق طالبٍ في معهدٍ آخر). والحاجزُ يقع في مراقب النماذج المتزامنة، فيشمل الجداولَ التي تعرف معهدها
 * عبر أبيها أيضاً، ولا يغيّر شيئاً في القراءة. والصفُّ العامّ (بلا معهد) خارج الحكم.
 */
class InstituteGuard
{
    private static ?int $instituteId = null;

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function within(?int $instituteId, Closure $callback): mixed
    {
        $previous = self::$instituteId;
        self::$instituteId = $instituteId;

        try {
            return $callback();
        } finally {
            self::$instituteId = $previous;
        }
    }

    public static function assertWritable(Model&Syncable $model): void
    {
        if (self::$instituteId === null) {
            return;
        }

        $owner = $model->syncInstituteId();

        if ($owner !== null && $owner !== self::$instituteId) {
            throw new CrossInstituteWrite($model->getTable(), self::$instituteId, $owner);
        }
    }
}
