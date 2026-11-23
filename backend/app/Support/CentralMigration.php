<?php

namespace App\Support;

use Illuminate\Database\Migrations\Migration;

/**
 * ✅ م.11.2 — ترحيلٌ لجدولٍ مركزي (InstituteSchema::CENTRAL_TABLES): الحسابات والأدوار وسجلُّ المعاهد.
 *
 * في `per_institute` يعمل على القاعدة المركزية وحدها (`migrate`)، ويُتخطّى في ملفّات المعاهد
 * (`institutes:migrate`). وفي `single` يعمل كأيّ ترحيل.
 *
 *     return new class extends CentralMigration { … };
 */
abstract class CentralMigration extends Migration
{
    public function shouldRun(): bool
    {
        return ! InstituteDatabase::isPerInstitute() || app(InstituteDatabase::class)->current() === null;
    }
}
