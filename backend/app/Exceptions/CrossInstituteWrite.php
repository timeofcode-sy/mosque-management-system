<?php

namespace App\Exceptions;

use RuntimeException;

/** محاولةُ كتابةٍ عبر حاجز المعهد: تُرفض وتُبلَّغ، فهي خللٌ أو عبث لا خطأُ إدخال. */
class CrossInstituteWrite extends RuntimeException
{
    public function __construct(string $table, int $working, int $owner)
    {
        parent::__construct("كتابةٌ مرفوضة عبر حاجز المعهد: {$table} يخصّ المعهد {$owner} والطلبُ في المعهد {$working}.");
    }
}
