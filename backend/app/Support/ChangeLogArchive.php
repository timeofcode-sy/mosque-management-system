<?php

namespace App\Support;

use App\Models\ChangeLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * أرشيفُ سجلّ التغييرات: ملفٌّ مضغوطٌ لكل يوم، قيدٌ في كل سطر (JSON Lines)، خارج القاعدة.
 *
 *   <المجلد>/2026/10/change-log-2026-10-21.jsonl.gz
 *
 * 🔑 **change_log مصدرُ المزامنة لا سجلُّ مراجعةٍ فحسب.** الجهازُ الجديد يبني بياناته من أوّله، والجهازُ
 * الغائب يسحب ما فاته منه. فلا يخرج من القاعدة كلُّه: يُحفظ تاريخُه كاملاً في الأرشيف، وتُحذف منه
 * النسخُ التي حلّت محلَّها نسخةٌ أحدث للصفّ نفسه — والحمولةُ صورةٌ كاملة للصفّ، فمن فاتته الوسطى
 * تكفيه الأخيرة. ويبقى في القاعدة آخرُ حالٍ لكل صفّ وما جدّ في آخر `keep_days` يوماً.
 */
class ChangeLogArchive
{
    public function __construct(private readonly string $root, private readonly int $keepDays) {}

    public static function make(): self
    {
        $root = (string) config('nuzuln.change_log.archive_path');

        // ✅ م.11.2c — في `per_institute` لكل ملفٍّ أرشيفُه: يومٌ واحد في معهدين كان سيُكتب في ملفٍّ واحد فيمحو أحدُهما الآخر.
        $institute = app(InstituteDatabase::class)->current();

        if ($institute !== null) {
            $root = rtrim($root, '/\\').DIRECTORY_SEPARATOR.$institute->uuid;
        }

        return new self($root, (int) config('nuzuln.change_log.keep_days'));
    }

    public function path(string $date): string
    {
        return sprintf('%s/%s/%s/change-log-%s.jsonl.gz', rtrim($this->root, '/\\'), substr($date, 0, 4), substr($date, 5, 2), $date);
    }

    public function has(string $date): bool
    {
        return is_file($this->path($date));
    }

    /**
     * يكتب قيودَ يومٍ واحد (بتوقيت التطبيق) في ملفّه، ويعيد عددها. اليومُ المؤرشف لا يُعاد.
     */
    public function archiveDay(string $date): int
    {
        if ($this->has($date)) {
            return 0;
        }

        $from = CarbonImmutable::parse($date, config('app.timezone'))->startOfDay();
        $query = ChangeLog::query()
            ->with('actor:id,username,first_name,last_name')
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $from->addDay())
            ->orderBy('id');

        if (! $query->exists()) {
            return 0;
        }

        $path = $this->path($date);
        $temporary = $path.'.part';

        if (! is_dir(dirname($path)) && ! mkdir(dirname($path), 0775, true) && ! is_dir(dirname($path))) {
            throw new RuntimeException('تعذّر إنشاء مجلّد الأرشيف: '.dirname($path));
        }

        $file = gzopen($temporary, 'wb9');
        $count = 0;

        foreach ($query->lazyById(1000) as $entry) {
            gzwrite($file, json_encode([
                'seq' => $entry->id,
                'at' => $entry->created_at?->format('Y-m-d H:i:s.v'),
                'table' => $entry->table_name,
                'operation' => $entry->operation,
                'row_uuid' => $entry->row_uuid,
                'scope' => $entry->scope_key,
                'actor' => $entry->actor === null ? null : ['id' => $entry->actor->id, 'username' => $entry->actor->username, 'name' => $entry->actor->name],
                'device_uuid' => $entry->device_uuid,
                'op_uuid' => $entry->op_uuid,
                'payload' => $entry->payload,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
            $count++;
        }

        gzclose($file);

        // الاسمُ النهائي بعد اكتمال الكتابة: ملفٌّ موجودٌ أرشيفٌ كامل، فلا يُضغط يومٌ نصفُه مكتوب.
        if (! rename($temporary, $path)) {
            throw new RuntimeException("تعذّر حفظ الأرشيف: {$path}");
        }

        return $count;
    }

    /**
     * الأيامُ التي لها قيودٌ ولم تُؤرشف بعد، حتى أمس.
     *
     * @return array<int, string>
     */
    public function pendingDays(): array
    {
        // يومٌ بلا قيودٍ لا ملفَّ له ولا ينتظر شيئاً: الأيامُ من القيود نفسها لا من التقويم.
        return ChangeLog::query()
            ->where('created_at', '<', CarbonImmutable::today())
            ->selectRaw('date(created_at) as day')
            ->distinct()
            ->orderBy('day')
            ->pluck('day')
            ->map(fn ($day) => (string) $day)
            ->reject(fn (string $day) => $this->has($day))
            ->values()
            ->all();
    }

    /**
     * يحذف النسخَ القديمة: أقدمَ من `keep_days` يوماً، ومؤرشفةً، وبعدها قيدٌ أحدث للصفّ نفسه.
     *
     * والعمليةُ التي جاءت من جهاز يُحفظ معرّفُها في sync_applied_operations قبل حذف قيدها،
     * فيبقى `sync/push` يتخطّاها إن أعادها الجهاز.
     */
    public function compact(): int
    {
        $before = CarbonImmutable::today()->subDays($this->keepDays);
        $pending = $this->pendingDays();

        // لا يُحذف من يومٍ لم يُؤرشف: الحدُّ أوّلُ يومٍ ينتظر الأرشفة إن سبق حدَّ الأيام.
        if ($pending !== [] && CarbonImmutable::parse($pending[0])->lt($before)) {
            $before = CarbonImmutable::parse($pending[0]);
        }

        $deleted = 0;

        ChangeLog::query()
            ->where('created_at', '<', $before)
            ->whereExists(fn ($query) => $query->select(DB::raw(1))
                ->from('change_log as newer')
                // النطاقُ شرطٌ: الصفُّ العامّ يُكتب لكل معهد بالمعرّف نفسه، ونسخةُ معهدٍ لا تُغني عن نسخة غيره.
                ->whereColumn('newer.scope_key', 'change_log.scope_key')
                ->whereColumn('newer.table_name', 'change_log.table_name')
                ->whereColumn('newer.row_uuid', 'change_log.row_uuid')
                ->whereColumn('newer.id', '>', 'change_log.id'))
            ->select(['id', 'device_uuid', 'op_uuid'])
            ->chunkById(1000, function (EloquentCollection $rows) use (&$deleted): void {
                DB::transaction(function () use ($rows, &$deleted): void {
                    $applied = $rows->whereNotNull('device_uuid')->whereNotNull('op_uuid')
                        ->map(fn (ChangeLog $row) => ['op_uuid' => $row->op_uuid, 'applied_at' => now()])
                        ->values()->all();

                    if ($applied !== []) {
                        DB::table('sync_applied_operations')->insertOrIgnore($applied);
                    }

                    $deleted += ChangeLog::query()->whereKey($rows->modelKeys())->delete();
                });
            });

        return $deleted;
    }

    /**
     * الأيامُ المؤرشفة، الأحدثُ أولاً — لشاشة سجلّ التغييرات.
     *
     * @return Collection<int, array{date: string, bytes: int}>
     */
    public function files(int $limit = 60): Collection
    {
        $files = glob(rtrim($this->root, '/\\').'/*/*/change-log-*.jsonl.gz') ?: [];

        return collect($files)
            ->map(fn (string $file) => ['date' => substr(basename($file), 11, 10), 'bytes' => (int) filesize($file)])
            ->sortByDesc('date')
            ->take($limit)
            ->values();
    }
}
