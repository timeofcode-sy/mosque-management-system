<?php

namespace App\Concerns;

use App\Models\Institute;
use App\Support\InstituteDatabase;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Throwable;

/**
 * ✅ م.11.2c — أمرٌ من الطرفية يعمل في ملف كل معهد (`per_institute`)، أو مرّةً كما كان (`single`).
 *
 * الأمرُ المجدول يبدأ على المركزية ولا يرى جدولَ معهد. فما كان يقرأ «كلَّ المعاهد» في قاعدةٍ واحدة صار يمرّ
 * عليها ملفّاً ملفّاً. وفشلُ ملفٍّ لا يوقف غيرَه: يُسجَّل ويُكمَل، ويخرج الأمرُ بفشلٍ في آخره.
 *
 * @mixin Command
 */
trait RunsInInstituteFiles
{
    /**
     * @param  Closure(?Institute): int  $callback  يتلقّى معهدَ الملف (أو null في `single`) ويعيد رمزَ الخروج
     * @param  Collection<int, Institute>|null  $institutes  الافتراضُ كلُّ المعاهد غير المحذوفة
     */
    protected function inEachInstituteFile(Closure $callback, ?Collection $institutes = null): int
    {
        $databases = app(InstituteDatabase::class);

        if (! InstituteDatabase::isPerInstitute() || $databases->current() !== null) {
            return $callback($databases->current());
        }

        $failed = 0;

        foreach ($institutes ?? Institute::query()->orderBy('id')->get() as $institute) {
            if (! is_file($databases->path($institute))) {
                $this->error("«{$institute->name}»: لا ملفَّ لقاعدته.");
                $failed++;

                continue;
            }

            try {
                if ($databases->run($institute, fn (): int => $callback($institute)) !== self::SUCCESS) {
                    $failed++;
                }
            } catch (Throwable $exception) {
                report($exception);
                $this->error("«{$institute->name}»: {$exception->getMessage()}");
                $failed++;
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * ينفّذ في ملف معهدٍ بعينه — أو مباشرةً في `single`.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    protected function inInstituteFile(Institute $institute, Closure $callback): mixed
    {
        return InstituteDatabase::isPerInstitute()
            ? app(InstituteDatabase::class)->run($institute, $callback)
            : $callback();
    }
}
