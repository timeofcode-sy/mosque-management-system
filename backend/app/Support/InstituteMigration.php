<?php

namespace App\Support;

use Illuminate\Database\Migrations\Migration;

/**
 * ✅ م.11.2 — ترحيلٌ لجدول معهد: كلُّ جدولٍ ليس في InstituteSchema::CENTRAL_TABLES.
 *
 * في `per_institute` يعمل في كل ملف معهد (`institutes:migrate` يمرّ عليها)، ويُتخطّى على المركزية
 * (`migrate`). وفي `single` يعمل كأيّ ترحيل. ولا يُكتب فيه مفتاحٌ أجنبي إلى جدولٍ مركزي: SQLite لا تقبله
 * إلى قاعدةٍ ملحقة.
 *
 *     return new class extends InstituteMigration { … };
 */
abstract class InstituteMigration extends Migration
{
    public function shouldRun(): bool
    {
        return ! InstituteDatabase::isPerInstitute() || app(InstituteDatabase::class)->current() !== null;
    }
}
