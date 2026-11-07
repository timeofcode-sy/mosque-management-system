<?php

namespace App\Actions;

use App\Models\Institute;

/**
 * استيرادُ ملفٍّ إلى المكتبة — 1.2.3: نسخةُ ملف المكتبة القديم (JSON) أو فهرسٌ CSV، بحسب ما في الملف.
 * مصدرٌ واحد للّوحة و`/admin/library/import`.
 */
class ImportLibraryFile
{
    public function __construct(
        private readonly ImportLegacyLibrary $legacy,
        private readonly ImportLibraryCsv $csv,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Institute $institute, string $contents): array
    {
        $json = json_decode($contents, true);

        return is_array($json)
            ? ['type' => 'json', ...$this->legacy->handle($institute, $json)]
            : ['type' => 'csv', ...$this->csv->handle($institute, $contents)];
    }
}
