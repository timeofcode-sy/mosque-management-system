<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🔄 1.1.0 — صورةُ الإعلان: تُعرض في بطاقته بنسبة 16:9 وكاملةً في صفحته. مسارٌ على قرص `public` كصورة الطالب.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table): void {
            $table->string('image_path')->nullable()->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $table): void {
            $table->dropColumn('image_path');
        });
    }
};
