<?php

namespace App\Console\Commands;

use App\Models\Institute;
use App\Support\InstituteDatabase;
use App\Support\InstituteRows;
use App\Support\InstituteSchema;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * ✅ م.11.3 — يقسم القاعدةَ الواحدة (MySQL في الإنتاج، أو SQLite) إلى قاعدةٍ مركزية وملفِّ SQLite لكل معهد.
 *
 * 🔑 **لا يكتب في المصدر أبداً**: يقرأ الاتصالَ الافتراضي ويكتب في مجلدٍ آخر. فالموقعُ يبقى على قاعدته حتى
 * يُبدَّل `.env` بيدِ المالك (docs/per-institute-db/CUTOVER.md)، والرجوعُ قبل الفتح سطرٌ في `.env`.
 *
 * 🔑 **المعرّفاتُ تُنقل كما هي**، ومعها `change_log` و`scope_seq` و`sync_sequences`: مؤشّراتُ الأجهزة تبقى صالحة فلا
 * يعيد جهازٌ سحبَ معهده، والتوكناتُ في المركزية فلا يخرج أحد.
 *
 *   php artisan institutes:split --to=/path/databases            ← ينقل ثم يتحقّق
 *   php artisan institutes:split --to=/path/databases --verify   ← يتحقّق وحده
 */
class InstitutesSplitCommand extends Command
{
    protected $signature = 'institutes:split
        {--to= : مجلدُ الوجهة: فيه central.sqlite ومجلد institutes/}
        {--verify : يطابق المصدرَ بالوجهة ولا ينقل شيئاً}
        {--force : يمحو وجهةً غيرَ فارغة وينقل فوقها}';

    protected $description = 'يقسم القاعدة الواحدة إلى قاعدةٍ مركزية وملفِّ SQLite لكل معهد (المرحلة 11)';

    private const int CHUNK = 500;

    /** ما يُبنى من جديد ولا قيمةَ لنقله — و`migrations` من خطّ الأساس. */
    private const array SKIPPED = ['migrations', 'cache', 'cache_locks', 'sessions'];

    private const string TARGET = 'split_target';

    public function handle(): int
    {
        if (InstituteDatabase::isPerInstitute()) {
            $this->error('المصدرُ قاعدةٌ واحدة: شغّل الأمر والتخطيطُ single (قبل تعديل DB_LAYOUT في .env).');

            return self::FAILURE;
        }

        $directory = rtrim((string) $this->option('to'), '/\\');

        if ($directory === '') {
            $this->error('حدّد مجلدَ الوجهة: --to=/path/databases');

            return self::FAILURE;
        }

        $source = DB::connection();

        try {
            $this->assertBaselineMatches($source);
            $institutes = Institute::withTrashed()->orderBy('id')->get();

            if (! $this->option('verify')) {
                $this->prepare($directory);
                $this->copyCentral($source, $directory);

                foreach ($institutes as $institute) {
                    $this->copyInstitute($source, $directory, $institute);
                }

                $this->reportOrphans($source, $institutes);
            }

            return $this->verify($source, $directory, $institutes);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            DB::purge(self::TARGET);
        }
    }

    /**
     * المصدرُ وخطّا الأساس على تاريخ ترحيلٍ واحد — وإلا خرجت ملفّاتٌ بمخطّطٍ غير مخطّط المصدر.
     */
    private function assertBaselineMatches(Connection $source): void
    {
        preg_match_all("/INSERT INTO \"migrations\" \([^)]*\) VALUES \(\d+, '([^']+)'/", (string) file_get_contents(InstituteSchema::path(InstituteSchema::INSTITUTE)), $matches);

        $baseline = collect($matches[1])->sort()->values()->all();
        $applied = $source->table('migrations')->pluck('migration')->sort()->values()->all();

        if ($baseline !== $applied) {
            $diff = array_merge(array_diff($applied, $baseline), array_diff($baseline, $applied));

            throw new RuntimeException('ترحيلاتُ المصدر غيرُ خطّ الأساس — شغّل migrate على المصدر أو حدّث database/schema: '.implode('، ', array_slice($diff, 0, 5)));
        }
    }

    private function prepare(string $directory): void
    {
        $institutesDirectory = $directory.DIRECTORY_SEPARATOR.'institutes';
        $existing = array_merge(
            glob($directory.DIRECTORY_SEPARATOR.'central.sqlite*') ?: [],
            glob($institutesDirectory.DIRECTORY_SEPARATOR.'*.sqlite*') ?: [],
        );

        if ($existing !== [] && ! $this->option('force')) {
            throw new RuntimeException("الوجهةُ غيرُ فارغة ({$directory}). أعد الأمر بـ --force لمحوها والنقل فوقها.");
        }

        foreach ($existing as $file) {
            unlink($file);
        }

        if (! is_dir($institutesDirectory) && ! mkdir($institutesDirectory, 0755, true) && ! is_dir($institutesDirectory)) {
            throw new RuntimeException("تعذّر إنشاء {$institutesDirectory}");
        }
    }

    private function copyCentral(Connection $source, string $directory): void
    {
        $target = $this->openTarget($directory.DIRECTORY_SEPARATOR.'central.sqlite', InstituteSchema::CENTRAL);

        foreach (InstituteSchema::CENTRAL_TABLES as $table) {
            if (in_array($table, self::SKIPPED, true)) {
                continue;
            }

            // ما بذرته الترحيلاتُ في خطّ الأساس (الصلاحياتُ والأدوار) يُستبدل بصفوف المصدر بمعرّفاتها.
            $target->table($table)->delete();
            $moved = $this->copyTable($source->table($table), $target, $table);
            $this->line("المركزية · {$table}: {$moved}");
        }
    }

    private function copyInstitute(Connection $source, string $directory, Institute $institute): void
    {
        $path = $directory.DIRECTORY_SEPARATOR.'institutes'.DIRECTORY_SEPARATOR.$institute->uuid.'.sqlite';
        $target = $this->openTarget($path, InstituteSchema::INSTITUTE);
        $total = 0;

        foreach (InstituteRows::conditions($institute) as $table => $condition) {
            $total += $this->copyTable($source->table($table)->whereRaw($condition), $target, $table);
        }

        $this->line("«{$institute->name}»: {$total} صفّاً ← {$path}");
    }

    /**
     * ملفٌّ جديد بخطّ أساسه، مفتوحٌ باتصالٍ خامٍ بلا قيود: الجداولُ تُنسخ بالاسم لا بالتبعية، وسلامتُها
     * في المصدر. ولا Eloquent هنا: النسخُ نسخٌ، لا يمرّ بمراقبي التغييرات فلا يُكتب في التيّار صفٌّ لم يكن.
     */
    private function openTarget(string $path, string $schema): Connection
    {
        DB::purge(self::TARGET);
        touch($path);
        (new InstituteSchema)->load($schema, $path);

        config(['database.connections.'.self::TARGET => [
            'driver' => 'sqlite',
            'database' => $path,
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]]);

        return DB::connection(self::TARGET);
    }

    private function copyTable(Builder $rows, Connection $target, string $table): int
    {
        $moved = 0;

        $target->transaction(function () use ($rows, $target, $table, &$moved): void {
            $insert = function (array $batch) use ($target, $table, &$moved): void {
                if ($batch !== []) {
                    $target->table($table)->insert($batch);
                    $moved += count($batch);
                }
            };

            if (Schema::connection($rows->getConnection()->getName())->hasColumn($table, 'id')) {
                $rows->orderBy('id')->chunkById(self::CHUNK, fn ($chunk) => $insert($chunk->map(fn ($row): array => (array) $row)->all()));

                return;
            }

            $batch = [];

            foreach ($rows->cursor() as $row) {
                $batch[] = (array) $row;

                if (count($batch) === self::CHUNK) {
                    $insert($batch);
                    $batch = [];
                }
            }

            $insert($batch);
        });

        return $moved;
    }

    /**
     * صفوفٌ في جدول معهدٍ لا يطابقها شرطُ أيِّ معهد — يتيمةٌ في المصدر (أبٌ محذوفٌ حذفاً صلباً) لا تُنقل. تُعرض
     * ولا توقف النقل: لم يكن يراها أحدٌ قبله.
     *
     * @param  iterable<int, Institute>  $institutes
     */
    private function reportOrphans(Connection $source, iterable $institutes): void
    {
        $conditions = collect($institutes)->map(fn (Institute $institute): array => InstituteRows::conditions($institute));

        foreach (InstituteRows::tables() as $table) {
            if (in_array($table, InstituteRows::COPIED_TO_EVERY_FILE, true)) {
                continue;
            }

            $matched = $conditions->map(fn (array $each): string => '('.$each[$table].')')->implode(' OR ');
            $orphans = $source->table($table)->when($matched !== '', fn ($query) => $query->whereRaw("NOT ({$matched})"))->count();

            if ($orphans > 0) {
                $this->warn("{$table}: {$orphans} صفّاً لا ينتمي إلى معهد — لم يُنقل.");
            }
        }
    }

    /**
     * عددُ الصفوف وبصمتُها في كل جدول: المركزيةُ كاملةً، وكلُّ ملفٍّ بشرط معهده في المصدر.
     *
     * @param  iterable<int, Institute>  $institutes
     */
    private function verify(Connection $source, string $directory, iterable $institutes): int
    {
        $failed = [];
        $tables = 0;

        $target = $this->connect($directory.DIRECTORY_SEPARATOR.'central.sqlite');

        foreach (InstituteSchema::CENTRAL_TABLES as $table) {
            if (in_array($table, self::SKIPPED, true)) {
                continue;
            }

            $tables++;

            if (! $this->same($source->table($table), $target->table($table), $table)) {
                $failed[] = "المركزية · {$table}";
            }
        }

        foreach ($institutes as $institute) {
            $path = $directory.DIRECTORY_SEPARATOR.'institutes'.DIRECTORY_SEPARATOR.$institute->uuid.'.sqlite';

            if (! is_file($path)) {
                $failed[] = "«{$institute->name}»: لا ملف";

                continue;
            }

            $target = $this->connect($path);

            foreach (InstituteRows::conditions($institute) as $table => $condition) {
                $tables++;

                if (! $this->same($source->table($table)->whereRaw($condition), $target->table($table), $table)) {
                    $failed[] = "«{$institute->name}» · {$table}";
                }
            }
        }

        if ($failed !== []) {
            $this->error('لم يتطابق: '.implode('، ', $failed));

            return self::FAILURE;
        }

        $this->info("تطابق {$tables} جدولاً صفّاً صفّاً في المركزية و".collect($institutes)->count().' ملفَّ معهد.');

        return self::SUCCESS;
    }

    private function connect(string $path): Connection
    {
        DB::purge(self::TARGET);

        if (! is_file($path)) {
            throw new RuntimeException("لا يوجد {$path} — شغّل الأمر بلا --verify أولاً.");
        }

        config(['database.connections.'.self::TARGET => [
            'driver' => 'sqlite',
            'database' => $path,
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]]);

        return DB::connection(self::TARGET);
    }

    private function same(Builder $from, Builder $to, string $table): bool
    {
        $types = collect(Schema::connection($from->getConnection()->getName())->getColumns($table))
            ->mapWithKeys(fn (array $column): array => [$column['name'] => strtolower((string) $column['type_name'])])
            ->all();

        return $this->fingerprint($from, $types) === $this->fingerprint($to, $types);
    }

    /**
     * عددٌ وبصمةٌ لا تتأثّر بترتيب الصفوف ولا بشكل القيمة في كل محرّك.
     *
     * @param  array<string, string>  $types
     * @return array{0: int, 1: string}
     */
    private function fingerprint(Builder $rows, array $types): array
    {
        $count = 0;
        $print = str_repeat("\0", 32);

        foreach ($rows->select(array_keys($types))->cursor() as $row) {
            $print ^= hash('sha256', $this->canonical((array) $row, $types), true);
            $count++;
        }

        return [$count, bin2hex($print)];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, string>  $types
     */
    private function canonical(array $row, array $types): string
    {
        $parts = [];

        foreach ($types as $column => $type) {
            $value = $row[$column] ?? null;

            $parts[] = match (true) {
                $value === null => "\0",
                in_array($type, ['datetime', 'timestamp'], true) => $this->canonicalTime((string) $value),
                $type === 'date' => substr((string) $value, 0, 10),
                $type === 'time' => substr((string) $value, 0, 5),
                in_array($type, ['json', 'longtext', 'text'], true) && is_string($value) && json_validate($value) => (string) json_encode(self::sorted(json_decode($value, true))),
                in_array($type, ['decimal', 'double', 'float', 'real'], true) => (string) (float) $value,
                default => (string) $value,
            };
        }

        return implode("\x1f", $parts);
    }

    private function canonicalTime(string $value): string
    {
        $value = str_replace('T', ' ', rtrim($value, 'Z'));

        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    private static function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        ksort($value);

        return array_map(self::sorted(...), $value);
    }
}
