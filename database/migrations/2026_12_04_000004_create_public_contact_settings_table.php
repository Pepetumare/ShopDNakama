<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_contact_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('address', 500);
            $table->string('map_embed_url', 2048);
            $table->string('directions_url', 2048);
            $table->string('instagram_url', 2048)->nullable();
            $table->boolean('instagram_enabled')->default(false);
            $table->string('facebook_url', 2048)->nullable();
            $table->boolean('facebook_enabled')->default(false);
            $table->string('tiktok_url', 2048)->nullable();
            $table->boolean('tiktok_enabled')->default(false);
            $table->string('whatsapp_number', 15)->nullable();
            $table->boolean('whatsapp_enabled')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_contact_settings');
    }
};
