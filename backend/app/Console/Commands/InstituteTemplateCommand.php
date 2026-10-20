<?php

namespace App\Console\Commands;

use App\Support\InstituteWorkbookLayout;
use Illuminate\Console\Command;

/**
 * نموذجٌ فارغ لمصنّف المعهد يُرسل إلى المعاهد لتملأه، ثم يُستورد بـ institute:import أو من صفحة المعاهد.
 */
class InstituteTemplateCommand extends Command
{
    protected $signature = 'institute:template {file : مسار النموذج الناتج (xlsx)}';

    protected $description = 'يكتب نموذجاً فارغاً لمصنّف المعهد (تعليمات، المعهد ودواماته، الأساتذة، ورقةٌ لكل حلقة)';

    public function handle(): int
    {
        InstituteWorkbookLayout::write((string) $this->argument('file'), InstituteWorkbookLayout::template(), pad: 40);

        $this->info("كُتب: {$this->argument('file')}");

        return self::SUCCESS;
    }
}
