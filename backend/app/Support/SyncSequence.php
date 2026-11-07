<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * العدّادُ الذي يرتّب `change_log` داخل النطاق — وهو ما يراه الجهازُ `server_seq`.
 *
 * 🔑 **الضمانةُ في القفل لا في الرقم:** `UPDATE` يقفل صفَّ النطاق حتى نهاية المعاملة، فلا يأخذ كاتبٌ
 * ثانٍ الرقمَ التالي قبل أن يلتزم الأول. فترتيبُ الأرقام هو ترتيبُ الالتزام، وقارئٌ رأى رقماً رأى كلَّ
 * ما قبله. والتراجعُ يُعيد الرقمَ معه فلا تنشأ فجوة. ويجب أن يقع الاستدعاءُ والإدراجُ في معاملةٍ واحدة.
 */
class SyncSequence
{
    public static function next(string $scopeKey): int
    {
        if (self::advance($scopeKey) === 0) {
            DB::table('sync_sequences')->insertOrIgnore(['scope_key' => $scopeKey, 'last_seq' => 0]);
            self::advance($scopeKey);
        }

        return self::current($scopeKey);
    }

    public static function current(string $scopeKey): int
    {
        return (int) DB::table('sync_sequences')->where('scope_key', $scopeKey)->value('last_seq');
    }

    private static function advance(string $scopeKey): int
    {
        return DB::table('sync_sequences')
            ->where('scope_key', $scopeKey)
            ->update(['last_seq' => DB::raw('last_seq + 1')]);
    }
}
