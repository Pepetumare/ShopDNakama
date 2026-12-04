<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('checkout_attempts', function (Blueprint $table) {
            $table->char('guest_session_hash', 64)->nullable()->after('user_id');
            $table->index(['guest_session_hash', 'id'], 'checkout_guest_session_idx');
        });

        Schema::create('checkout_guest_locks', function (Blueprint $table) {
            $table->char('session_hash', 64)->primary();
            $table->timestamps();
        });

        Schema::create('guest_order_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at')->index();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->index(['order_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_order_access_tokens');
        Schema::dropIfExists('checkout_guest_locks');
        Schema::table('checkout_attempts', function (Blueprint $table) {
            $table->dropIndex('checkout_guest_session_idx');
            $table->dropColumn('guest_session_hash');
        });
    }
};
