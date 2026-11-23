<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/**
 * ✅ م.11.2 — مخطّطا التخطيط `per_institute`: ما في القاعدة المركزية وما في ملف كل معهد.
 *
 * الترحيلاتُ التاريخية (حتى LAST_UNSCOPED_MIGRATION) كُتبت لقاعدةٍ واحدة فيها كلُّ شيء، فلا تُشغَّل على
 * ملفٍّ مركزيٍّ ولا ملفِّ معهد. بدلاً منها خطّا أساس يولّدهما `institutes:schema` من ترحيلٍ كامل في ملفٍّ
 * مؤقّت ثم يقسمه:
 *
 *   database/schema/central.sql    — CENTRAL_TABLES وما بذرته الترحيلاتُ فيها (الصلاحيات والأدوار)
 *   database/schema/institute.sql  — كلُّ ما سواها، بلا مفاتيح أجنبية إلى جداول المركزية
 *
 * وكلاهما يحمل صفوفَ `migrations` للتاريخ كلّه، فلا يُعاد منها شيء. وما بعد خطّ الأساس ترحيلاتٌ
 * تعلن هدفَها (CentralMigration أو InstituteMigration) فيشغّلها `migrate` على المركزية و`institutes:migrate`
 * على كل ملف.
 *
 * لماذا تُنزع المفاتيحُ الأجنبية إلى المركزية: SQLite لا تقبل مفتاحاً أجنبياً إلى جدولٍ في قاعدةٍ ملحقة،
 * فـ`students.user_id → users` يُسقط كلَّ إدراجٍ بـ«no such table: main.users». والسلامةُ هنا عُهدتُها
 * على الكود كما هي اليوم في كل علاقةٍ بلا قيد.
 */
class InstituteSchema
{
    /**
     * جداولُ القاعدة المركزية: الهويّة والدخول والصلاحيات وسجلُّ المعاهد وما لا يخصّ معهداً.
     * كلُّ جدولٍ غيرها في ملف المعهد — فجدولٌ جديد يذهب إلى المعهد ما لم يُضف هنا.
     *
     * @var list<string>
     */
    public const array CENTRAL_TABLES = [
        'app_installs',
        'app_releases',
        'backup_uploads',
        'cache',
        'cache_locks',
        'contact_messages',
        'devices',
        'failed_jobs',
        'institute_events',
        'institutes',
        'job_batches',
        'jobs',
        'model_has_permissions',
        'model_has_roles',
        'mosque_registrations',
        'passkeys',
        'password_reset_tokens',
        'permissions',
        'personal_access_tokens',
        'role_has_permissions',
        'roles',
        'sessions',
        'users',
    ];

    /** في الملفّين معاً: لكلٍّ سجلُّ ترحيلاته. */
    public const string MIGRATIONS_TABLE = 'migrations';

    /** آخرُ ترحيلٍ بلا هدف. ما بعده يمدّ CentralMigration أو InstituteMigration (InstituteSchemaTest). */
    public const string LAST_UNSCOPED_MIGRATION = '2026_11_11_100200_add_access_token_to_devices';

    /** وقتٌ ثابت للبناء: ما تبذره الترحيلاتُ بـ now() يخرج نفسَه في كل توليد، فلا يتغيّر الملفُّ بلا سبب. */
    private const string BUILT_AT = '2026-11-23 00:00:00';

    public const string CENTRAL = 'central';

    public const string INSTITUTE = 'institute';

    public static function isCentral(string $table): bool
    {
        return in_array($table, self::CENTRAL_TABLES, true) || $table === self::MIGRATIONS_TABLE;
    }

    public static function path(string $which): string
    {
        return database_path('schema'.DIRECTORY_SEPARATOR.self::assertKnown($which).'.sql');
    }

    /**
     * يرحّل قاعدةً مؤقّتة بالترحيلات كلّها (`single`) ثم يقسمها — ويعيد نصَّي الملفّين.
     *
     * @return array{central: string, institute: string}
     */
    public function build(): array
    {
        $file = tempnam(sys_get_temp_dir(), 'nuzuln-schema-');

        if ($file === false) {
            throw new RuntimeException('تعذّر إنشاء ملفٍّ مؤقّت لبناء المخطّط.');
        }

        $previous = [
            'layout' => config('database.layout'),
            'connection' => config('database.connections.schema_build'),
            'cache' => config('cache.default'),
        ];

        // ترحيلاتُ الأدوار تمسح ذاكرةَ Spatie، وذاكرةُ `database` تكتب في القاعدة الافتراضية لا في قاعدة البناء.
        config([
            'cache.default' => 'array',
            'database.layout' => InstituteDatabase::LAYOUT_SINGLE,
            'database.connections.schema_build' => [
                'driver' => 'sqlite',
                'database' => $file,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        Carbon::setTestNow(self::BUILT_AT);

        try {
            $exitCode = Artisan::call('migrate', ['--database' => 'schema_build', '--force' => true]);

            if ($exitCode !== 0) {
                throw new RuntimeException('فشل ترحيلُ قاعدة البناء: '.Artisan::output());
            }

            return $this->split(DB::connection('schema_build')->getPdo());
        } finally {
            DB::purge('schema_build');
            Carbon::setTestNow();
            config([
                'cache.default' => $previous['cache'],
                'database.layout' => $previous['layout'],
                'database.connections.schema_build' => $previous['connection'],
            ]);
            @unlink($file);
        }
    }

    /**
     * يكتب خطَّ أساسٍ في ملفٍّ فارغ — قاعدةً مركزيةً جديدة، أو ملفَّ معهدٍ جديد.
     */
    public function load(string $which, string $databasePath): void
    {
        $sql = file_get_contents(self::path($which));

        if ($sql === false) {
            throw new RuntimeException("لا يوجد خطُّ الأساس «{$which}» — شغّل php artisan institutes:schema.");
        }

        $pdo = new PDO('sqlite:'.$databasePath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        if ((int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE name NOT LIKE 'sqlite_%'")->fetchColumn() > 0) {
            throw new RuntimeException('لا يُكتب خطُّ الأساس إلا في قاعدةٍ فارغة.');
        }

        // البذورُ مرتّبةٌ بالاسم لا بالتبعية (role_has_permissions قبل roles)، فالقيود بعد التحميل لا أثناءه.
        $pdo->exec('PRAGMA foreign_keys = OFF');
        $pdo->exec('BEGIN');
        $pdo->exec($sql);
        $pdo->exec('COMMIT');
        $pdo->exec('PRAGMA foreign_keys = ON');
    }

    /**
     * @return array{central: string, institute: string}
     */
    private function split(PDO $pdo): array
    {
        $objects = $pdo->query(
            "SELECT type, name, tbl_name, sql FROM sqlite_master
             WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%'
             ORDER BY CASE type WHEN 'table' THEN 0 WHEN 'index' THEN 1 ELSE 2 END, name"
        )->fetchAll(PDO::FETCH_ASSOC);

        $parts = [self::CENTRAL => [], self::INSTITUTE => []];
        $centralTables = array_merge(self::CENTRAL_TABLES, [self::MIGRATIONS_TABLE]);

        foreach ($objects as $object) {
            $table = (string) $object['tbl_name'];
            $sql = (string) $object['sql'];

            if ($table === self::MIGRATIONS_TABLE) {
                $parts[self::CENTRAL][] = $sql.';';
                $parts[self::INSTITUTE][] = $sql.';';

                continue;
            }

            if (self::isCentral($table)) {
                $parts[self::CENTRAL][] = self::withoutReferencesTo($sql, array_diff($this->tableNames($objects), $centralTables), $table).';';

                continue;
            }

            $parts[self::INSTITUTE][] = self::withoutReferencesTo($sql, $centralTables, $table).';';
        }

        foreach ($this->tableNames($objects) as $table) {
            $rows = $this->insertsFor($pdo, $table);

            if ($table === self::MIGRATIONS_TABLE) {
                array_push($parts[self::CENTRAL], ...$rows);
                array_push($parts[self::INSTITUTE], ...$rows);

                continue;
            }

            if ($rows !== [] && ! self::isCentral($table)) {
                throw new RuntimeException("الترحيلاتُ تبذر صفوفاً في جدول المعهد «{$table}» — لا مكان لها في خطّ أساسٍ مشترك.");
            }

            array_push($parts[self::CENTRAL], ...$rows);
        }

        return [
            self::CENTRAL => $this->document(self::CENTRAL, $parts[self::CENTRAL]),
            self::INSTITUTE => $this->document(self::INSTITUTE, $parts[self::INSTITUTE]),
        ];
    }

    /**
     * ينزع من `CREATE TABLE` قيودَ المفتاح الأجنبي إلى الجداول المذكورة، ويرفض ما بقي منها مكتوباً في عمود.
     *
     * @param  array<int, string>  $tables
     */
    public static function withoutReferencesTo(string $sql, array $tables, string $owner = ''): string
    {
        if (! preg_match('/^\s*CREATE\s+TABLE/i', $sql) || $tables === []) {
            return $sql;
        }

        $open = strpos($sql, '(');
        $close = strrpos($sql, ')');

        if ($open === false || $close === false) {
            return $sql;
        }

        $names = implode('|', array_map(fn (string $table): string => preg_quote($table, '/'), $tables));
        $pattern = '/\breferences\s+["`\[]?('.$names.')["`\]]?\s*\(/i';

        $kept = [];

        foreach (self::topLevelParts(substr($sql, $open + 1, $close - $open - 1)) as $part) {
            if (preg_match('/^\s*(constraint\s+\S+\s+)?foreign\s+key\b/i', $part) && preg_match($pattern, $part)) {
                continue;
            }

            if (preg_match($pattern, $part)) {
                throw new RuntimeException("في الجدول «{$owner}» مرجعٌ إلى جدولٍ في القاعدة الأخرى داخل تعريف عمود: {$part}");
            }

            $kept[] = $part;
        }

        return substr($sql, 0, $open + 1).implode(',', $kept).substr($sql, $close);
    }

    /**
     * يقسم جسمَ `CREATE TABLE` على الفواصل التي في المستوى الأعلى — لا داخل قوسٍ ولا نصٍّ مقتبس.
     *
     * @return list<string>
     */
    private static function topLevelParts(string $body): array
    {
        $parts = [];
        $depth = 0;
        $quote = null;
        $current = '';

        foreach (str_split($body) as $character) {
            if ($quote !== null) {
                $quote = $character === $quote ? null : $quote;
            } elseif (in_array($character, ['"', "'", '`'], true)) {
                $quote = $character;
            } elseif ($character === '(') {
                $depth++;
            } elseif ($character === ')') {
                $depth--;
            } elseif ($character === ',' && $depth === 0) {
                $parts[] = $current;
                $current = '';

                continue;
            }

            $current .= $character;
        }

        $parts[] = $current;

        return $parts;
    }

    /**
     * @param  array<int, array<string, mixed>>  $objects
     * @return list<string>
     */
    private function tableNames(array $objects): array
    {
        return array_values(array_unique(array_map(
            fn (array $object): string => (string) $object['tbl_name'],
            array_filter($objects, fn (array $object): bool => $object['type'] === 'table'),
        )));
    }

    /**
     * @return list<string>
     */
    private function insertsFor(PDO $pdo, string $table): array
    {
        $order = $table === self::MIGRATIONS_TABLE ? 'migration' : 'rowid';
        $statements = [];

        foreach ($pdo->query("SELECT * FROM \"{$table}\" ORDER BY {$order}", PDO::FETCH_ASSOC) as $row) {
            if ($table === self::MIGRATIONS_TABLE) {
                $row['batch'] = 1;
            }

            $columns = implode(', ', array_map(fn (string $column): string => '"'.$column.'"', array_keys($row)));
            $values = implode(', ', array_map(fn (mixed $value): string => match (true) {
                $value === null => 'NULL',
                is_int($value), is_float($value) => (string) $value,
                default => $pdo->quote((string) $value),
            }, $row));

            $statements[] = "INSERT INTO \"{$table}\" ({$columns}) VALUES ({$values});";
        }

        return $statements;
    }

    /**
     * @param  list<string>  $statements
     */
    private function document(string $which, array $statements): string
    {
        $header = [
            '-- خطُّ أساس '.($which === self::CENTRAL ? 'القاعدة المركزية' : 'ملف المعهد').' للتخطيط per_institute.',
            '-- مولَّد: php artisan institutes:schema — لا يُحرَّر باليد (App\Support\InstituteSchema).',
            '',
        ];

        return implode("\n", [...$header, ...$statements])."\n";
    }

    private static function assertKnown(string $which): string
    {
        if (! in_array($which, [self::CENTRAL, self::INSTITUTE], true)) {
            throw new RuntimeException("خطُّ أساسٍ مجهول: {$which}");
        }

        return $which;
    }
}
