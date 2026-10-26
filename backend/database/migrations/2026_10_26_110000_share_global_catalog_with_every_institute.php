<?php

use App\Models\Institute;
use App\Support\SyncRecorder;
use Illuminate\Database\Migrations\Migration;

/**
 * الصفاتُ العامّة والمناهجُ العامّة (الأجزاء الثلاثون والأربعون النبوية والمتون) لم تصل جهازاً قطّ: لا معهدَ لها،
 * فكان المسجّلُ يتخطّاها. صارت تُكتب في نطاق كل معهد (SharedAcrossInstitutes)، وهذا يردم ما سبق ذلك في كل معهد
 * قائم — فتظهر الصفاتُ والمحفوظات في استمارة الطالب في تطبيق الإدارة بعد المزامنة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Institute::query()->orderBy('id')->each(
            fn (Institute $institute) => app(SyncRecorder::class)->recordSharedCatalogFor($institute),
        );
    }

    public function down(): void
    {
        // لا رجعة: ما وصل الأجهزةَ لا يُسحب منها.
    }
};
