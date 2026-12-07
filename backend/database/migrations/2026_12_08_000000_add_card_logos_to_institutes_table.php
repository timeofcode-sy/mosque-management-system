<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutes', function (Blueprint $table) {
            $table->string('card_logo_png_path')->nullable()->after('logo_path');
            $table->string('card_logo_jpg_path')->nullable()->after('card_logo_png_path');
        });
    }

    public function down(): void
    {
        Schema::table('institutes', function (Blueprint $table) {
            $table->dropColumn(['card_logo_png_path', 'card_logo_jpg_path']);
        });
    }
};
