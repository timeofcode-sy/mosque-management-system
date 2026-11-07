<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * ينقل البيانات من ملف SQLite إلى قاعدة MySQL، ثم يتحقّق أن كلَّ جدولٍ وصل كما هو.
 *
 * 🔑 **المعرّفاتُ تُنقل كما هي:** الأجهزةُ تخزّن المعرّفات الرقمية مفاتيحَ أساسية، و`scope_seq` مؤشّرُها،
 * و`personal_access_tokens` جلساتُها. فتغييرُ شيءٍ منها يعني إعادةَ بناء كل جهاز أو إخراجَ مستخدميه.
 *
 * يعمل والموقعُ في وضع الصيانة، على قاعدةٍ رُحّلت (`migrate --force`) ولم تُستعمل بعد.
 * والخطوات في docs/mysql-migration/.
 */
class MoveDatabaseCommand extends Command
{
    protected $signature = 'mousqe:move-database
        {--sqlite= : مسارُ ملف SQLite المصدر}
        {--verify : يقارن المصدر بالهدف ولا ينقل شيئاً}
        {--force : ينفّذ والهدفُ غيرُ فارغ، فيمحو ما فيه}';

    protected $description = 'ينقل بيانات SQLite إلى MySQL بمعرّفاتها ويتحقّق من كل جدول';

    private const int CHUNK = 500;

    /** ما يُبنى من جديد ولا قيمةَ لنقله: الكاش، والجلساتُ مخزنُها ملفات في الإنتاج. */
    private const array SKIPPED = ['migrations', 'cache', 'cache_locks', 'sessions'];

    public function handle(): int
    {
        $target = DB::connection();

        if (! in_array($target->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->error('الهدفُ يجب أن يكون MySQL: اضبط DB_CONNECTION=mysql قبل التشغيل.');

            return self::FAILURE;
        }

        $source = $this->openSource();

        try {
            $this->assertSameSchema($source, $target);
            $tables = $this->tables($source);

            if (! $this->option('verify')) {
                $this->assertSourceIsClean($source);
                $this->assertTargetIsEmpty($target);
                $this->copy($source, $target, $tables);
            }

            return $this->verify($source, $target, $tables);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    private function openSource(): Connection
    {
        $path = (string) $this->option('sqlite');

        if ($path === '' || ! is_file($path)) {
            throw new RuntimeException('حدّد ملف المصدر: --sqlite=/path/database.sqlite');
        }

        config(['database.connections.move_source' => [
            'driver' => 'sqlite',
            'database' => $path,
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]]);

        return DB::connection('move_source');
    }

    private function assertSameSchema(Connection $source, Connection $target): void
    {
        $from = $source->table('migrations')->pluck('migration')->sort()->values()->all();
        $to = $target->table('migrations')->pluck('migration')->sort()->values()->all();

        if ($from !== $to) {
            $diff = array_merge(array_diff($from, $to), array_diff($to, $from));

            throw new RuntimeException('الترحيلاتُ مختلفة بين القاعدتين: '.implode(', ', array_slice($diff, 0, 5)));
        }
    }

    /**
     * @return list<string>
     */
    private function tables(Connection $source): array
    {
        return collect($source->select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%'"))
            ->pluck('name')
            ->reject(fn (string $table) => in_array($table, self::SKIPPED, true))
            ->sort()
            ->values()
            ->all();
    }

    private function assertSourceIsClean(Connection $source): void
    {
        if ($source->select('pragma foreign_key_check') !== []) {
            throw new RuntimeException('في المصدر مخالفاتُ مفاتيح أجنبية: أصلحها قبل النقل.');
        }

        $integrity = $source->selectOne('pragma integrity_check');

        if (($integrity->integrity_check ?? null) !== 'ok') {
            throw new RuntimeException('ملفُّ المصدر معطوب: pragma integrity_check.');
        }
    }

    private function assertTargetIsEmpty(Connection $target): void
    {
        if ($target->table('users')->exists() && ! $this->option('force')) {
            throw new RuntimeException('الهدفُ يحوي مستخدمين. أعد الأمر بـ --force لمحوه ونقل المصدر فوقه.');
        }
    }

    /**
     * @param  list<string>  $tables
     */
    private function copy(Connection $source, Connection $target, array $tables): void
    {
        // المفاتيحُ موقوفة لأن ترتيب الجداول أبجدي، وسلامتُها مفحوصة في المصدر قبل النقل.
        $target->statement('SET FOREIGN_KEY_CHECKS = 0');
        $target->statement("SET SESSION sql_mode = CONCAT(@@sql_mode, ',NO_AUTO_VALUE_ON_ZERO')");

        try {
            foreach ($tables as $table) {
                $target->table($table)->truncate();
                $moved = $this->copyTable($source, $target, $table);
                $this->line("{$table}: {$moved}");
            }

        } finally {
            $target->statement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    private function copyTable(Connection $source, Connection $target, string $table): int
    {
        $types = $this->columnTypes($target, $table);
        $last = 0;
        $moved = 0;

        while (true) {
            $rows = $source->select("select rowid as __rowid, * from \"{$table}\" where rowid > ? order by rowid limit ".self::CHUNK, [$last]);

            if ($rows === []) {
                return $moved;
            }

            $batch = [];

            foreach ($rows as $row) {
                $values = (array) $row;
                $last = $values['__rowid'];
                unset($values['__rowid']);
                $batch[] = $this->normalize($values, $types);
            }

            $target->table($table)->insert($batch);
            $moved += count($batch);
        }
    }

    /**
     * @return array<string, string>
     */
    private function columnTypes(Connection $target, string $table): array
    {
        return collect(Schema::connection($target->getName())->getColumns($table))
            ->mapWithKeys(fn (array $column) => [$column['name'] => strtolower((string) $column['type_name'])])
            ->all();
    }

    /**
     * يوحّد شكلَ الأزمنة: SQLite يقبل أيَّ نصٍّ في عمود زمن، وMySQL الصارم لا يقبل `T` و`Z`.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, string>  $types
     * @return array<string, mixed>
     */
    private function normalize(array $values, array $types): array
    {
        foreach ($values as $column => $value) {
            if (is_string($value) && in_array($types[$column] ?? '', ['datetime', 'timestamp'], true)) {
                $values[$column] = preg_replace(
                    '/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}:\d{2}(?:\.\d+)?)Z?$/',
                    '$1 $2',
                    $value,
                );
            }
        }

        return $values;
    }

    /**
     * عددُ الصفوف وبصمةٌ لكلِّ جدول، لا تتأثّر بترتيب الصفوف: ترتيبُ النصوص يختلف بين المحرّكين.
     *
     * @param  list<string>  $tables
     */
    private function verify(Connection $source, Connection $target, array $tables): int
    {
        $failed = [];

        foreach ($tables as $table) {
            $types = $this->columnTypes($target, $table);
            [$fromCount, $fromPrint] = $this->fingerprint($source, $table, $types);
            [$toCount, $toPrint] = $this->fingerprint($target, $table, $types);

            if ($fromCount !== $toCount || $fromPrint !== $toPrint) {
                $failed[] = "{$table} ({$fromCount} مقابل {$toCount})";
            }
        }

        if ($failed !== []) {
            $this->error('لم يتطابق: '.implode('، ', $failed));

            return self::FAILURE;
        }

        $this->info('تطابق '.count($tables).' جدولاً صفّاً صفّاً.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string>  $types
     * @return array{0: int, 1: string}
     */
    private function fingerprint(Connection $connection, string $table, array $types): array
    {
        $count = 0;
        $print = str_repeat("\0", 32);

        foreach ($connection->table($table)->select(array_keys($types))->cursor() as $row) {
            $print ^= hash('sha256', $this->canonical((array) $row, $types), true);
            $count++;
        }

        return [$count, bin2hex($print)];
    }

    /**
     * صورةُ الصفّ المستقلّة عن المحرّك: الأرقامُ والأزمنةُ والـJSON تعود من كلٍّ بشكلٍ مختلف والقيمةُ واحدة.
     *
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
                in_array($type, ['json', 'longtext'], true) && is_string($value) && json_validate($value) => json_encode(self::sorted(json_decode($value, true))),
                in_array($type, ['decimal', 'double', 'float'], true) => (string) (float) $value,
                default => (string) $value,
            };
        }

        return implode("\x1f", $parts);
    }

    private function canonicalTime(string $value): string
    {
        $value = str_replace('T', ' ', rtrim($value, 'Z'));

        // الكسرُ الصفريّ لا يغيّر القيمة: 12:00:00.000 و12:00:00 زمنٌ واحد.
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
