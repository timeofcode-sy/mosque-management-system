<?php

use App\Enums\SyncOperation;
use App\Models\Institute;
use App\Models\MemorizationLog;
use App\Support\PointsSettings;
use App\Support\SyncRecorder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * توحيدُ أنواع التسميع على اثنين (حفظ وتلاوة) وفصلُ نقاط القرآن بينهما.
 *
 * - المراجعةُ المسجَّلة تصير تلاوة. التحديثُ جماعيٌّ لأن النموذج لم يعد يقرأ `murajaa` (الحالة حُذفت
 *   من التعداد)، ثم يُكتب كلُّ صفٍّ في change_log بعد التحديث فتصل التطبيقاتِ قيمتُه الجديدة. نقاطُه
 *   مجمَّدة كما سُجّلت فلا يُعاد حسابُها.
 * - `quran_per_15_lines` (نقاط الصفحة الواحدة للقرآن كلّه) يصير نقاطَ صفحة الحفظ، وتُضاف نقاطُ صفحة
 *   التلاوة بقيمتها الافتراضية.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('memorization_logs')->where('type', 'murajaa')->pluck('id');

        DB::table('memorization_logs')->whereIn('id', $ids)->update(['type' => 'tilawah']);

        MemorizationLog::withTrashed()->whereIn('id', $ids)->lazyById()->each(
            fn (MemorizationLog $log) => app(SyncRecorder::class)->record($log, SyncOperation::Update),
        );

        Institute::query()->lazyById()->each(function (Institute $institute): void {
            $points = (array) data_get($institute->settings, 'points', []);

            if ($points === []) {
                return;
            }

            $points['quran_hifz_per_page'] ??= $points['quran_per_15_lines'] ?? PointsSettings::DEFAULTS['quran_hifz_per_page'];
            $points['quran_tilawah_per_page'] ??= PointsSettings::DEFAULTS['quran_tilawah_per_page'];
            unset($points['quran_per_15_lines']);

            $institute->update(['settings' => [...(array) $institute->settings, 'points' => $points]]);
        });
    }

    public function down(): void
    {
        // لا رجعة: لا يُعرف أيُّ التلاوات كانت مراجعةً قبل الدمج.
    }
};
