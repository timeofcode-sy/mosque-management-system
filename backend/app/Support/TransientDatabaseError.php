<?php

namespace App\Support;

use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Database\DetectsLostConnections;
use Throwable;

/** خطأٌ تزول علّتُه بالتكرار: قفلٌ أو جمودٌ أو اتصالٌ انقطع. يؤجَّل ولا يُعدّ رفضاً. */
class TransientDatabaseError
{
    use DetectsConcurrencyErrors, DetectsLostConnections;

    public static function matches(Throwable $exception): bool
    {
        $detector = new self;

        return $detector->causedByConcurrencyError($exception) || $detector->causedByLostConnection($exception);
    }
}
