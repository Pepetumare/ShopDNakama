<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->unsignedTinyInteger('discount_percent');
            $table->unsignedInteger('max_uses');
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['is_active', 'starts_at', 'expires_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('coupon_id')->nullable()->after('discount_total')->constrained('coupons')->restrictOnDelete();
            $table->string('coupon_code', 64)->nullable()->after('coupon_id');
            $table->unsignedTinyInteger('coupon_percent')->nullable()->after('coupon_code');
        });

        Schema::table('checkout_attempts', function (Blueprint $table) {
            $table->foreignId('coupon_id')->nullable()->after('cart_hash')->constrained('coupons')->restrictOnDelete();
            $table->string('coupon_code', 64)->nullable()->after('coupon_id');
            $table->unsignedTinyInteger('coupon_percent')->nullable()->after('coupon_code');
            $table->unsignedBigInteger('coupon_discount_cents')->nullable()->after('coupon_percent');
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->restrictOnDelete();
            $table->char('identity_hash', 64);
            $table->foreignId('checkout_attempt_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('status', 24);
            $table->timestamp('reserved_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->unique(['coupon_id', 'identity_hash']);
            $table->index(['coupon_id', 'status']);
        });

        Schema::create('coupon_redemption_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_redemption_id')->constrained('coupon_redemptions')->restrictOnDelete();
            $table->foreignId('checkout_attempt_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 32);
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['coupon_redemption_id', 'created_at']);
        });

        Schema::create('coupon_admin_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 32);
            $table->json('snapshot')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['coupon_id', 'created_at']);
        });

        Schema::create('coupon_email_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checkout_attempt_id')->constrained()->cascadeOnDelete();
            $table->char('session_hash', 64);
            $table->char('email_hash', 64);
            $table->char('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('resend_count')->default(1);
            $table->timestamp('expires_at');
            $table->timestamp('last_sent_at');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
            $table->index(['checkout_attempt_id', 'session_hash', 'email_hash'], 'coupon_email_attempt_context_idx');
            $table->index(['expires_at', 'consumed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_email_verifications');
        Schema::dropIfExists('coupon_admin_events');
        Schema::dropIfExists('coupon_redemption_events');
        Schema::dropIfExists('coupon_redemptions');
        Schema::table('checkout_attempts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('coupon_id');
            $table->dropColumn(['coupon_code', 'coupon_percent', 'coupon_discount_cents']);
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('coupon_id');
            $table->dropColumn(['coupon_code', 'coupon_percent']);
        });
        Schema::dropIfExists('coupons');
    }
};
