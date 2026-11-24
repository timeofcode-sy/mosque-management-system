<?php

namespace App\Actions;

use App\Models\BackupUpload;
use App\Models\Institute;
use App\Models\InstituteEvent;
use App\Models\User;
use App\Support\InstituteDatabase;
use App\Support\TelegramBackupChannel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
use RuntimeException;
use Throwable;

/**
 * ✅ م.11.9b — الحذفُ النهائيّ لمعهدٍ مؤرشفٍ حانت مهلتُه: أغلقه مديرُه (11.8c) أو أُرشف خاملاً.
 *
 * **لا حذفَ بلا نسخةٍ أخيرة وصلت Telegram:** القناةُ غيرُ مضبوطة، أو الإرسالُ فشل ⇒ استثناءٌ ولا يُمسّ شيء.
 * ثم بالترتيب:
 * 1. صورُ المعهد ومرفقاتُه على القرص العام (ما يشير إليه ملفُّه، وشعارُه).
 * 2. ملفُّ المعهد وملحقاتُه.
 * 3. أدوارُ أهله في المركزية وصلاحياتُهم المباشرة فيه. ومن لم يبقَ له دورٌ في معهدٍ آخر يُحذف حسابُه ورموزُه:
 *    أسماءُ الطلاب وأولياء الأمور وهواتفُهم لا تبقى بعد معهدهم.
 * 4. صفُّ المعهد يُحذف حذفاً ليّناً (يبقى اسمُه وسجلُّ أحداثه للتدقيق)، وحدثُ `purged`.
 *
 * في `per_institute` وحده: في `single` بياناتُ المعاهد في قاعدةٍ واحدة، وحذفُ معهدٍ منها جدولاً جدولاً ليس هنا.
 */
class PurgeInstitute
{
    public function __construct(
        private readonly InstituteDatabase $databases,
        private readonly BackUpInstituteFiles $files,
        private readonly TelegramBackupChannel $telegram,
    ) {}

    public function handle(Institute $institute, string $reason): void
    {
        if (! InstituteDatabase::isPerInstitute()) {
            throw new RuntimeException('الحذفُ النهائيّ في تخطيط per_institute وحده.');
        }

        if (! $this->telegram->configured()) {
            throw new RuntimeException('لا حذفَ بلا نسخةٍ أخيرة: قناةُ Telegram غيرُ مضبوطة (BACKUP_TELEGRAM_*).');
        }

        $uploads = [];

        if (is_file($this->databases->path($institute))) {
            $this->lastBackup($institute);
            $uploads = $this->databases->run($institute, fn (): array => $this->files->uploadsOf($institute));
        }

        Storage::disk('public')->delete(array_values(array_filter([...$uploads, $institute->logo_path])));
        $this->databases->forget($institute);

        $removed = $this->removeMembers($institute);

        Institute::query()->whereKey($institute->id)->toBase()->update(['deleted_at' => now(), 'updated_at' => now()]);

        InstituteEvent::create([
            'institute_id' => $institute->id,
            'actor_user_id' => null,
            'event' => InstituteEvent::PURGED,
            'data' => ['reason' => $reason, 'accounts_removed' => $removed],
        ]);
    }

    private function lastBackup(Institute $institute): void
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'nuzuln-purge-'.$institute->uuid;
        ['path' => $path, 'marker' => $marker] = $this->files->institute($institute, $directory);

        try {
            $messageIds = $this->telegram->send($path, "نزلاً · نسخةٌ أخيرة قبل حذف «{$institute->name}» · ".now()->format('Y-m-d H:i'));

            BackupUpload::create([
                'institute_id' => $institute->id,
                'archive' => basename($path),
                'sha256' => (string) hash_file('sha256', $path),
                'bytes' => (int) filesize($path),
                'marker' => $marker,
                'status' => BackupUpload::SENT,
                'message_ids' => $messageIds,
                'parts' => count($messageIds),
            ]);
        } catch (Throwable $exception) {
            throw new RuntimeException("لم تصل النسخةُ الأخيرة Telegram، فلم يُحذف «{$institute->name}»: {$exception->getMessage()}", previous: $exception);
        } finally {
            @unlink($path);
            @rmdir($directory);
        }
    }

    /**
     * @return int كم حساباً حُذف
     */
    private function removeMembers(Institute $institute): int
    {
        $team = (string) config('permission.column_names.team_foreign_key', 'institute_id');
        $userType = (new User)->getMorphClass();

        $members = DB::table('model_has_roles')
            ->where($team, $institute->id)
            ->where('model_type', $userType)
            ->pluck('model_id')
            ->unique()
            ->values();

        DB::table('model_has_roles')->where($team, $institute->id)->delete();
        DB::table('model_has_permissions')->where($team, $institute->id)->delete();

        $orphans = $members->reject(fn ($id): bool => DB::table('model_has_roles')->where('model_type', $userType)->where('model_id', $id)->exists())->all();

        PersonalAccessToken::query()->where('tokenable_type', $userType)->whereIn('tokenable_id', $orphans)->delete();
        User::query()->whereIn('id', $orphans)->get()->each(fn (User $user) => $user->delete());

        return count($orphans);
    }
}
