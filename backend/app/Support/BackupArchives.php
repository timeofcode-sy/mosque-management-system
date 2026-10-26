<?php

namespace App\Support;

use App\Actions\CreateBackup;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;

/**
 * الأرشيفاتُ في مجلَّد النسخ (`config('backup.path')`) — ما كتبته النسخةُ الليلية وزرُّ التصدير.
 *
 * تقرؤها شاشةُ «النسخ الاحتياطية» في اللوحة وبابُها في برنامج الإدارة (`/api/v1/admin/backups`)،
 * ولا يُسلَّم منها إلا ما طابق اسمُه نمطَ CreateBackup: الاسمُ يأتي من الطلب، ونمطٌ صارم يمنع
 * أن يُطلب به ملفٌّ آخر من الخادم.
 */
class BackupArchives
{
    public function __construct(private string $directory) {}

    public static function make(): self
    {
        return new self(rtrim((string) config('backup.path'), '/\\'));
    }

    public function directory(): string
    {
        return $this->directory;
    }

    /**
     * الأحدثُ أوّلاً.
     *
     * @return Collection<int, array{name: string, bytes: int, created_at: CarbonInterface}>
     */
    public function all(): Collection
    {
        return collect(glob($this->directory.DIRECTORY_SEPARATOR.'mousqe-*.zip') ?: [])
            ->filter(fn (string $path) => self::isArchiveName(basename($path)))
            ->map(fn (string $path) => $this->describe($path))
            ->sortByDesc('name')
            ->values();
    }

    /**
     * مسارُ الأرشيف بهذا الاسم، أو null إن لم يطابق النمطَ أو لم يوجد.
     */
    public function path(string $name): ?string
    {
        if (! self::isArchiveName($name)) {
            return null;
        }

        $path = $this->directory.DIRECTORY_SEPARATOR.$name;

        return is_file($path) ? $path : null;
    }

    /**
     * @return array{name: string, bytes: int, created_at: CarbonInterface}
     */
    public function describe(string $path): array
    {
        return [
            'name' => basename($path),
            'bytes' => (int) filesize($path),
            'created_at' => Date::createFromTimestamp((int) filemtime($path), config('app.timezone')),
        ];
    }

    public static function isArchiveName(string $name): bool
    {
        return preg_match(CreateBackup::PATTERN, $name) === 1;
    }
}
