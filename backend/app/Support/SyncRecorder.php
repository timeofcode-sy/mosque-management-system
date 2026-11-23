<?php

namespace App\Support;

use App\Actions\RecordChange;
use App\Contracts\SharedAcrossInstitutes;
use App\Contracts\Syncable;
use App\Enums\SyncOperation;
use App\Models\ChangeLog;
use App\Models\Curriculum;
use App\Models\CurriculumItem;
use App\Models\Institute;
use App\Models\PersonalTrait;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * سياقُ تسجيل التغييرات: من يكتب الآن، ومن أي جهاز، وتحت أي op_uuid.
 *
 * كان تسجيلُ التغيير قبل هذا الصنف استدعاءً يدوياً في SyncPush وحده، فكانت كتابات
 * اللوحة لا تصل أي عميل. صار أثراً بنيوياً: مراقب RecordsSyncChanges يستدعي record()
 * عند كل إنشاء أو تعديل أو حذف على نموذج ينفّذ Syncable، فيستوي مصدر الكتابة —
 * شاشةُ Livewire أو دفعةُ مزامنة أو أمرُ artisan.
 *
 * والسياق أحادي النسخة في الحاوية لأنه حالةُ الطلب لا حالةَ نموذج: SyncPush يضبطه مرّة
 * لكل عملية، والمراقب يقرؤه من حيث لا يملك تمرير وسيط.
 */
class SyncRecorder
{
    private bool $enabled = true;

    private ?User $actor = null;

    private ?string $deviceUuid = null;

    /** op_uuid ينتظر أوّل صفٍّ يستهلكه — انظر during(). */
    private ?string $pendingOpUuid = null;

    /** @var array<int, string> معرّف المعهد إلى uuid — نفس سبب الحفظ في SyncScope. */
    private array $instituteUuids = [];

    public function __construct(private readonly RecordChange $recordChange)
    {
        SyncScope::flush();
    }

    public function record(Model $model, SyncOperation $operation): void
    {
        if (! $this->enabled || ! $model instanceof Syncable) {
            return;
        }

        if ($model instanceof Institute && $this->belongsToAnotherFile($model)) {
            $this->recordInItsOwnFile($model, $operation);

            return;
        }

        foreach ($this->scopeKeys($model) as $scopeKey) {
            $this->recordChange->handle(
                $model,
                $operation,
                $scopeKey,
                $this->actor ?? Auth::user(),
                $this->deviceUuid,
                // op_uuid فريد: يأخذه نطاقُ الصفّ العامّ الأوّل، وما بعده بمعرّفٍ جديد.
                $this->consumeOpUuid(),
            );
        }
    }

    /**
     * يزرع في نطاق [institute] كلَّ صفٍّ عامّ لم يُكتب فيه بعد — المعهدُ الجديد يرى الصفاتِ العامّة والمناهجَ
     * العامّة التي سبقته، ومعهدٌ قائمٌ يُردم بها مرّةً (ترحيلٌ و`sync:backfill-change-log`). متماثل: ما في
     * النطاق لا يُكرَّر. والترتيبُ المنهجُ قبل بنده، فالجهازُ يطبّق بترتيب server_seq.
     *
     * @return int عددُ الصفوف المكتوبة
     */
    public function recordSharedCatalogFor(Institute $institute): int
    {
        if (! $this->enabled) {
            return 0;
        }

        $scopeKey = 'institute:'.$institute->uuid;
        $written = 0;

        foreach ([PersonalTrait::class, Curriculum::class, CurriculumItem::class] as $class) {
            $table = (new $class)->getTable();
            $recorded = ChangeLog::query()->where('scope_key', $scopeKey)->where('table_name', $table)->pluck('row_uuid')->flip();

            $class::query()->orderBy('id')->each(function (Model&SharedAcrossInstitutes $row) use ($recorded, $scopeKey, &$written): void {
                if (! $row->isShared() || $recorded->has($row->getAttribute('uuid'))) {
                    return;
                }

                $this->recordChange->handle($row, SyncOperation::Create, $scopeKey);
                $written++;
            });
        }

        return $written;
    }

    /**
     * تنفيذ عملية دفعٍ واحدة تحت سياقها — ويعود true إن استهلك صفٌّ فعليٌّ op_uuid.
     *
     * منعُ التكرار في sync/push قائمٌ على وجود op_uuid في change_log؛ فلو لم تغيّر
     * العملية شيئاً (إعادةُ فتح جلسةٍ قائمة، أو تفقّدٌ بنفس القيم) لم يُكتب صفّ، ولوجب
     * على المستدعي أن يكتب صفّاً دالاً بنفسه — وإلا أُعيد تطبيقُ العملية عند كل إرسال.
     */
    public function during(?User $actor, ?string $deviceUuid, ?string $opUuid, Closure $callback): bool
    {
        $previous = [$this->actor, $this->deviceUuid, $this->pendingOpUuid];

        $this->actor = $actor;
        $this->deviceUuid = $deviceUuid;
        $this->pendingOpUuid = $opUuid;

        try {
            $callback();

            return $opUuid !== null && $this->pendingOpUuid === null;
        } finally {
            [$this->actor, $this->deviceUuid, $this->pendingOpUuid] = $previous;
        }
    }

    /**
     * تعطيل التسجيل مؤقتاً — للبذور وحدها، **وللسرعة وحدها**.
     *
     * ⚠️ ما يُكتَم هنا لا يراه عميلٌ أبداً. `SyncPull` يقرأ change_log وحده ولا يمسّ
     * جداول الدومين، فـ`since=0` ليس «لقطةَ الحالة» بل «التيّارَ من أوّله». فمن عطّل
     * التسجيل وجب عليه أن يُتبعه بـ`sync:backfill-change-log` — وهو ما يفعله
     * `DatabaseSeeder` — وإلا خرجت قاعدةٌ عامرةٌ وتطبيقاتٌ فارغة.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function without(Closure $callback): mixed
    {
        $previous = $this->enabled;
        $this->enabled = false;

        try {
            return $callback();
        } finally {
            $this->enabled = $previous;
        }
    }

    /**
     * تنفيذُ كتابةٍ ليست ملاحظةَ جهاز — الصفوف التي تُزرع تلقائياً عند فتح جلسة مثلاً.
     *
     * تُسجَّل في change_log كاملةً (العميل يحتاجها) لكن بلا device_uuid، فيميّزها حلُّ
     * التعارض عن قيمةٍ رآها أستاذٌ بعينه على جهازه — ولا يُهدر تفقّدٌ حقيقي دفاعاً عن
     * قيمةٍ افتراضية لم يقلها أحد.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function withoutDevice(Closure $callback): mixed
    {
        $previous = $this->deviceUuid;
        $this->deviceUuid = null;

        try {
            return $callback();
        } finally {
            $this->deviceUuid = $previous;
        }
    }

    /**
     * ✅ م.11.2 — في `per_institute` سجلُّ المعهد مركزيّ وتيّارُه في ملفّه: المشرفُ الأعلى يعدّل معهداً وهو يعمل
     * في غيره، فلا يُكتب التغييرُ في change_log الملفِّ المفتوح.
     */
    private function belongsToAnotherFile(Institute $institute): bool
    {
        return InstituteDatabase::isPerInstitute()
            && app(InstituteDatabase::class)->current()?->id !== $institute->id;
    }

    /**
     * يُكتب في ملف المعهد بعد التزام المعاملة الجارية: لا يُبدَّل الملفُّ داخلها (InstituteDatabase::use).
     */
    private function recordInItsOwnFile(Institute $institute, SyncOperation $operation): void
    {
        $actor = $this->actor ?? Auth::user();
        $deviceUuid = $this->deviceUuid;
        $opUuid = $this->consumeOpUuid();

        DB::afterCommit(fn () => app(InstituteDatabase::class)->run(
            $institute,
            fn () => $this->recordChange->handle($institute, $operation, 'institute:'.$institute->uuid, $actor, $deviceUuid, $opUuid),
        ));
    }

    private function consumeOpUuid(): ?string
    {
        $opUuid = $this->pendingOpUuid;
        $this->pendingOpUuid = null;

        return $opUuid;
    }

    /**
     * نطاقُ الصفّ: معهدُه، أو كلُّ المعاهد للعامّ (SharedAcrossInstitutes)، أو لا نطاق لليتيم.
     *
     * @return list<string>
     */
    private function scopeKeys(Model&Syncable $model): array
    {
        $scopeKey = $this->scopeKey($model->syncInstituteId());

        if ($scopeKey !== null) {
            return [$scopeKey];
        }

        if (! $model instanceof SharedAcrossInstitutes || ! $model->isShared()) {
            return [];
        }

        // ✅ م.11.2 — في `per_institute` الصفُّ العامّ نسخةٌ في كل ملف، فيُسجَّل في نطاق الملفّ المفتوح وحده.
        // وتوزيعُ التعديل على بقيّة الملفّات شأنُ institutes:sync-catalog (11.2c).
        if (InstituteDatabase::isPerInstitute()) {
            $current = app(InstituteDatabase::class)->current();

            return $current === null ? [] : ['institute:'.$current->uuid];
        }

        return Institute::query()->orderBy('id')->pluck('uuid')->map(fn (string $uuid): string => 'institute:'.$uuid)->all();
    }

    private function scopeKey(?int $instituteId): ?string
    {
        if ($instituteId === null) {
            return null;
        }

        $uuid = $this->instituteUuids[$instituteId]
            ??= (string) Institute::query()->whereKey($instituteId)->value('uuid');

        return $uuid === '' ? null : 'institute:'.$uuid;
    }
}
