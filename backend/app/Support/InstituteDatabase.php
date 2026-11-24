<?php

namespace App\Support;

use App\Models\Institute;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;
use Throwable;

/**
 * ✅ م.11.1 — قاعدةُ المعهد العامل: ملفُّ SQLite لكل معهد، والقاعدةُ المركزية ملحقةٌ به.
 *
 * في التخطيط `per_institute` يبدأ كلُّ طلبٍ على القاعدة المركزية وحدها (الحسابات والتوكنات والأدوار
 * وسجلُّ المعاهد). فإذا حُسم المعهدُ العامل (ApiScope::institute و PanelScope::activate) صار ملفُّه
 * القاعدةَ الرئيسة للاتصال الافتراضي، وأُلحقت المركزيةُ به باسم `central`.
 *
 * لماذا ATTACH لا اتصالان: SQLite تبحث عن الاسم غير المؤهَّل في الرئيسة ثم في الملحقة، والجداول في
 * الملفّين لا تتكرّر — فيبقى `users` و`model_has_roles` و`unique:users` وعلاقاتُ Eloquent بين الطرفين
 * تعمل كما هي، بلا اتصالٍ لكل نموذج ولا قاعدةٍ تُكتب في كل موضع.
 *
 * وما لم يُحسم معهدُه لا يرى جدولَ معهدٍ أصلاً: الاستعلامُ يفشل صراحةً بـ«no such table» بدل أن يقرأ
 * معهداً آخر — العزلُ هنا من بنية الملفّات لا من انتباه المبرمج.
 *
 * وفي التخطيط `single` (الافتراضي) لا أثر لشيءٍ من هذا: كل المعاهد في القاعدة الواحدة كما كانت.
 */
class InstituteDatabase
{
    public const string LAYOUT_SINGLE = 'single';

    public const string LAYOUT_PER_INSTITUTE = 'per_institute';

    /** اسمُ القاعدة المركزية حين تُلحق بملف المعهد. */
    public const string CENTRAL_SCHEMA = 'central';

    private ?Institute $current = null;

    /** مسارُ القاعدة المركزية كما ضُبط عند الإقلاع — قبل أن يحلّ ملفُّ معهدٍ محلَّها. */
    private readonly ?string $centralPath;

    public function __construct(private readonly DatabaseManager $database)
    {
        $this->centralPath = self::isPerInstitute()
            ? (string) config('database.connections.'.$this->connectionName().'.database')
            : null;
    }

    public static function layout(): string
    {
        return (string) config('database.layout', self::LAYOUT_SINGLE);
    }

    public static function isPerInstitute(): bool
    {
        return self::layout() === self::LAYOUT_PER_INSTITUTE;
    }

    /**
     * ملفُّ المعهد: `{institutes_path}/{uuid}.sqlite`. بالـ uuid لا بالرقم: الرقمُ يتكرّر بين خادمين،
     * والـ uuid هو ما تعرفه الأجهزة وما يُنقل به المعهد (11.10).
     */
    public function path(Institute $institute): string
    {
        if (blank($institute->uuid)) {
            throw new RuntimeException('المعهد بلا uuid، فلا ملفَّ له.');
        }

        return rtrim((string) config('database.institutes_path'), '/\\').DIRECTORY_SEPARATOR.$institute->uuid.'.sqlite';
    }

    public function centralPath(): ?string
    {
        return $this->centralPath;
    }

    /**
     * المعهدُ الذي يعمل عليه الاتصالُ الآن — `null` على المركزية وحدها، ودائماً في `single`.
     */
    public function current(): ?Institute
    {
        return $this->current;
    }

    /**
     * يجعل ملفَّ المعهد القاعدةَ الرئيسة، أو يعيد الاتصالَ إلى المركزية وحدها (`null`).
     *
     * لا يُبدَّل داخل معاملة: إعادةُ الاتصال تُسقطها بلا أثر، فيُكتب نصفُ العمل في ملفٍّ ونصفُه في آخر.
     */
    public function use(?Institute $institute): void
    {
        if (! self::isPerInstitute() || $this->current?->id === $institute?->id) {
            return;
        }

        $name = $this->connectionName();

        if ($this->database->connection($name)->transactionLevel() > 0) {
            throw new RuntimeException('لا يُبدَّل المعهدُ داخل معاملة.');
        }

        $path = $institute === null ? $this->centralPath : $this->path($institute);

        // SQLite تُنشئ الملفَّ الغائب فارغاً بلا شكوى — فمعهدٌ بلا ملفّه يُرفض هنا لا يُخلق له ملفٌّ فارغ.
        if ($institute !== null && ! is_file($path)) {
            throw new RuntimeException("لا يوجد ملفُّ قاعدة المعهد «{$institute->name}».");
        }

        config(["database.connections.{$name}.database" => $path]);
        $this->current = $institute;

        $this->database->purge($name);
    }

    /**
     * ✅ م.11.2 — بعد كل طلب: الطلبُ التالي في العملية نفسها يبدأ على المركزية كأوّل طلب، لا على ملف معهدِ
     * من سبقه. لا يُبدَّل إن بقيت معاملةٌ مفتوحة (اختبارٌ يغلّف الطلبَ بمعاملته).
     */
    public function reset(): void
    {
        if ($this->current === null || $this->database->connection($this->connectionName())->transactionLevel() > 0) {
            return;
        }

        $this->use(null);
    }

    /**
     * ينفّذ على ملف معهدٍ بعينه ثم يعيد الاتصالَ إلى ما كان عليه — للأوامر المجدولة التي تمرّ على المعاهد.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public function run(Institute $institute, Closure $callback): mixed
    {
        $previous = $this->current;
        $this->use($institute);

        try {
            return $callback();
        } finally {
            $this->use($previous);
        }
    }

    /**
     * ✅ م.11.2 — ينشئ ملفَّ معهدٍ جديد: خطُّ الأساس (InstituteSchema) ثم ترحيلاتُ InstituteMigration بعده.
     * وما يُزرع فيه بعد ذلك (الدورةُ الأولى والكتالوج) شأنُ CreateInstitute.
     *
     * يرفض ملفاً قائماً — لا يُكتب خطُّ أساسٍ فوق معهدٍ له بيانات — ويمحو ما كتبه إن فشل في منتصفه.
     */
    public function create(Institute $institute): void
    {
        if (! self::isPerInstitute()) {
            return;
        }

        $path = $this->path($institute);

        if (file_exists($path)) {
            throw new RuntimeException("لملفّ المعهد «{$institute->name}» وجودٌ سابق.");
        }

        if (! is_dir(dirname($path)) && ! mkdir(dirname($path), 0755, true) && ! is_dir(dirname($path))) {
            throw new RuntimeException('تعذّر إنشاء مجلد ملفّات المعاهد.');
        }

        try {
            $catalog = $this->catalogFromAnotherFile($institute);

            touch($path);
            app(InstituteSchema::class)->load(InstituteSchema::INSTITUTE, $path);

            $exitCode = $this->run($institute, fn (): int => Artisan::call('migrate', ['--force' => true]));

            if ($exitCode !== 0) {
                throw new RuntimeException('فشل ترحيلُ ملف المعهد: '.trim(Artisan::output()));
            }

            // ✅ م.11.2c — الكتالوجُ العامّ: نسخةٌ من ملف معهدٍ قائم، أو البذورُ للملف الأوّل. بلا تسجيل هنا — يُسجَّل
            // في تيّار المعهد مع إنشائه (CreateInstitute و sync:backfill-change-log في الاستيراد).
            $this->run($institute, fn () => app(SyncRecorder::class)->without(fn () => $catalog === null
                ? app(SharedCatalog::class)->seed()
                : app(SharedCatalog::class)->import($catalog)));
        } catch (Throwable $exception) {
            $this->forget($institute);

            throw $exception;
        }
    }

    /**
     * الكتالوجُ العامّ من ملفّ أقدمِ معهدٍ له ملف — أو null إن كان هذا الأوّل.
     *
     * @return array{traits: list<array<string, mixed>>, curricula: list<array<string, mixed>>, items: list<array<string, mixed>>}|null
     */
    private function catalogFromAnotherFile(Institute $institute): ?array
    {
        $source = Institute::query()
            ->whereKeyNot($institute->id)
            ->orderBy('id')
            ->get()
            ->first(fn (Institute $other): bool => is_file($this->path($other)));

        return $source === null ? null : $this->run($source, fn (): array => app(SharedCatalog::class)->export());
    }

    /**
     * يحذف ملفَّ المعهد وملحقاتِ WAL. لا يُستدعى إلا لمعهدٍ لم يُكتب فيه شيءٌ بعد (فشلُ الإنشاء)،
     * أو بعد نسخةٍ أخيرة (11.8 و11.9).
     */
    public function forget(Institute $institute): void
    {
        // ✅ م.11.6 — في `single` لا ملفَّ للمعهد: إغلاقُ الاتصال هنا كان يُسقط قاعدةَ الطلب كلَّها (وفي الاختبار قاعدتَه في الذاكرة).
        if (! self::isPerInstitute()) {
            return;
        }

        if ($this->current?->id === $institute->id) {
            $this->use(null);
        }

        $this->database->purge($this->connectionName());

        foreach (['', '-wal', '-shm', '-journal'] as $suffix) {
            if (is_file($this->path($institute).$suffix)) {
                @unlink($this->path($institute).$suffix);
            }
        }
    }

    /**
     * مستمعُ ConnectionEstablished: كلُّ اتصالٍ جديد بملف معهد تُلحق به المركزية — ومنه إعادةُ الاتصال
     * بعد purge أو reconnect، فلا يبقى اتصالٌ بمعهدٍ لا يرى الحسابات.
     */
    public function attachCentral(ConnectionEstablished $event): void
    {
        if ($this->current === null || $event->connectionName !== $this->connectionName()) {
            return;
        }

        $this->attachCentralTo($event->connection);
    }

    private function attachCentralTo(Connection $connection): void
    {
        $connection->statement('ATTACH DATABASE ? AS '.self::CENTRAL_SCHEMA, [$this->centralPath]);
    }

    private function connectionName(): string
    {
        $name = (string) config('database.default');

        if (self::isPerInstitute() && config("database.connections.{$name}.driver") !== 'sqlite') {
            throw new RuntimeException('التخطيط per_institute يحتاج اتصالاً افتراضياً من نوع SQLite.');
        }

        return $name;
    }
}
