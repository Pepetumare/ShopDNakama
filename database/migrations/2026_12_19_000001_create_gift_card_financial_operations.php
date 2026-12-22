<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_card_sales', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('gift_card_id')->unique()->constrained('gift_cards')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('payment_method', 24);
            $table->string('atom_reference', 100)->index();
            $table->timestamp('sold_at');
            $table->foreignId('operator_id')->constrained('users')->restrictOnDelete();
            $table->uuid('idempotency_key')->unique();
            $table->text('observation')->nullable();
            $table->string('reconciliation_status', 40)->default('operator_verified');
            $table->timestamps();
            $table->index(['reconciliation_status', 'sold_at']);
        });

        Schema::create('gift_card_redemptions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('gift_card_id')->constrained('gift_cards')->restrictOnDelete();
            $table->uuid('idempotency_key')->unique();
            $table->unsignedBigInteger('sale_total');
            $table->unsignedBigInteger('amount_reserved');
            $table->unsignedBigInteger('complementary_amount')->default(0);
            $table->string('complementary_payment_method', 24)->nullable();
            $table->string('atom_reference', 100)->nullable()->index();
            $table->string('status', 24)->default('reserved');
            $table->string('reconciliation_status', 40)->default('pending_atom');
            $table->foreignId('reserved_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reserved_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->text('release_reason')->nullable();
            $table->timestamps();
            $table->index(['gift_card_id', 'status']);
            $table->index(['reconciliation_status', 'created_at']);
        });

        Schema::create('gift_card_movements', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('gift_card_id')->constrained('gift_cards')->restrictOnDelete();
            $table->foreignId('gift_card_sale_id')->nullable()->constrained('gift_card_sales')->restrictOnDelete();
            $table->foreignId('gift_card_redemption_id')->nullable()->constrained('gift_card_redemptions')->restrictOnDelete();
            $table->string('type', 32);
            $table->bigInteger('amount_delta');
            $table->unsignedBigInteger('balance_after');
            $table->string('reference', 100)->nullable();
            $table->string('payment_method', 24)->nullable();
            $table->string('reconciliation_status', 40)->default('not_applicable');
            $table->string('idempotency_key', 100)->unique();
            $table->foreignId('operator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['gift_card_id', 'created_at']);
            $table->index(['type', 'created_at']);
            $table->index(['reconciliation_status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_card_movements');
        Schema::dropIfExists('gift_card_redemptions');
        Schema::dropIfExists('gift_card_sales');
    }
};
