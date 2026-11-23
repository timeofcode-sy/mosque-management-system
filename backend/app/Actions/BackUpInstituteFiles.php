<?php

namespace App\Actions;

use App\Models\AbsenceExcuse;
use App\Models\Announcement;
use App\Models\ChangeLog;
use App\Models\Institute;
use App\Models\LibraryBook;
use App\Models\Student;
use App\Models\Teacher;
use App\Support\InstituteDatabase;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;
use ZipArchive;

/**
 * ✅ م.11.4 — نسخةٌ احتياطية في تخطيط `per_institute`: أرشيفٌ للقاعدة المركزية، وأرشيفٌ لكل ملف معهد.
 *
 * أرشيفُ المعهد يحمل **ما يُستعاد به المعهدُ وحده**: لقطةَ ملفّه (`institute.sqlite`)، والصورَ والمرفقاتِ التي تشير
 * إليها صفوفُه (صورُ الطلاب والأساتذة، وأغلفةُ الكتب، وصورُ الإعلانات، ومرفقاتُ الأعذار، وشعارُه)، و`manifest.json`.
 * فيُستعاد معهدٌ واحد (institutes:restore) دون أن يرجع غيرُه إلى الوراء.
 *
 * اللقطةُ بـ`VACUUM main INTO` كما في CreateBackup: متّسقةٌ بلا إيقاف الكتابة، و`main` وحدها لا القاعدةُ الملحقة.
 */
class BackUpInstituteFiles
{
    /** @var array<class-string, string> صفوفٌ تشير إلى ملفّاتٍ على القرص العام، وعمودُ مسارها */
    private const array UPLOADS = [
        Student::class => 'photo_path',
        Teacher::class => 'photo_path',
        LibraryBook::class => 'cover_path',
        Announcement::class => 'image_path',
        AbsenceExcuse::class => 'attachment_path',
    ];

    public function __construct(private readonly InstituteDatabase $databases) {}

    /**
     * @return string مسارُ الأرشيف
     */
    public function central(string $directory): string
    {
        if ($this->databases->current() !== null) {
            throw new RuntimeException('نسخةُ المركزية تُؤخذ والاتصالُ عليها وحدها.');
        }

        return $this->archive($directory, 'nuzuln-central', 'central.sqlite', [], ['kind' => 'central']);
    }

    /**
     * @return array{path: string, marker: int}
     */
    public function institute(Institute $institute, string $directory): array
    {
        return $this->databases->run($institute, function () use ($institute, $directory): array {
            $marker = $this->marker();
            $path = $this->archive(
                $directory,
                'nuzuln-'.$institute->uuid,
                'institute.sqlite',
                $this->uploadsOf($institute),
                ['kind' => 'institute', 'institute_uuid' => $institute->uuid, 'institute_name' => $institute->name, 'marker' => $marker],
            );

            return ['path' => $path, 'marker' => $marker];
        });
    }

    /**
     * علامةُ التغيّر: أعلى معرّفٍ في change_log الملفِّ المفتوح. كلُّ كتابةٍ تُزامَن تزيده، والضغطُ لا ينقصه.
     */
    public function marker(): int
    {
        return (int) ChangeLog::query()->max('id');
    }

    /**
     * @param  list<string>  $uploads  مساراتٌ على القرص العام
     * @param  array<string, mixed>  $manifest
     */
    private function archive(string $directory, string $prefix, string $snapshotName, array $uploads, array $manifest): string
    {
        if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
            throw new RuntimeException("تعذَّر إنشاء مجلَّد النسخ: {$directory}");
        }

        $archivePath = rtrim($directory, '/\\').DIRECTORY_SEPARATOR.$prefix.'-'.now()->format('Y-m-d_His').'.zip';
        $snapshot = tempnam(sys_get_temp_dir(), 'nuzuln-snapshot-');

        try {
            $this->snapshot((string) $snapshot);

            $zip = new ZipArchive;

            if ($zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException("تعذَّر فتحُ الأرشيف للكتابة: {$archivePath}");
            }

            $zip->addFile((string) $snapshot, $snapshotName);
            $zip->addFromString('manifest.json', (string) json_encode([...$manifest, 'created_at' => now()->toIso8601String()], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            $disk = Storage::disk('public');

            foreach (array_unique($uploads) as $upload) {
                if ($disk->exists($upload)) {
                    $zip->addFile($disk->path($upload), 'uploads/'.ltrim($upload, '/'));
                }
            }

            CreateBackup::encrypt($zip);

            if (! $zip->close()) {
                throw new RuntimeException('تعذَّر إغلاقُ الأرشيف — لم تُكتب النسخة.');
            }

            $this->verify($archivePath, $snapshotName);
        } catch (RuntimeException $exception) {
            @unlink($archivePath);

            throw $exception;
        } finally {
            @unlink((string) $snapshot);
        }

        return $archivePath;
    }

    private function snapshot(string $target): void
    {
        // VACUUM INTO يرفض ملفّاً قائماً، و tempnam أنشأه فارغاً.
        @unlink($target);

        DB::statement('VACUUM main INTO ?', [$target]);

        $integrity = (new PDO('sqlite:'.$target))->query('PRAGMA integrity_check')?->fetchColumn();

        if ($integrity !== 'ok') {
            throw new RuntimeException("اللقطةُ معطوبة: {$integrity}");
        }
    }

    /**
     * @return list<string>
     */
    private function uploadsOf(Institute $institute): array
    {
        $paths = array_filter([$institute->logo_path]);

        foreach (self::UPLOADS as $model => $column) {
            // والمحذوفُ حذفاً ليّناً معه: استعادتُه تعيد صورتَه.
            $query = in_array(SoftDeletes::class, class_uses_recursive($model), true) ? $model::withTrashed() : $model::query();
            array_push($paths, ...$query->whereNotNull($column)->pluck($column)->all());
        }

        return array_values(array_map('strval', $paths));
    }

    private function verify(string $archivePath, string $snapshotName): void
    {
        $zip = new ZipArchive;

        if ($zip->open($archivePath, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('كُتب الأرشيفُ ولا يُفتَح.');
        }

        $entry = $zip->statName($snapshotName);
        $zip->close();

        if ($entry === false || $entry['size'] === 0) {
            throw new RuntimeException("الأرشيفُ بلا لقطةٍ صالحة ({$snapshotName}).");
        }
    }
}
