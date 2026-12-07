<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('icon_key', 64)->nullable();
            $table->string('image_source', 20)->default('custom');
        });

        DB::table('categories')->whereNull('image')->update(['image_source' => 'none']);
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn(['icon_key', 'image_source']);
        });
    }
};
