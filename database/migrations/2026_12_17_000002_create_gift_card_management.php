<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $templates = [
        [3500, '007_Giftcard_3500.png'],
        [5000, 'Tarjeta regalo Shop D. Nakama de $5.000.png'],
        [10000, '008_Giftcard_10000.png'],
        [15000, '009_Giftcard_15000.png'],
        [20000, '010_Giftcard_20000.png'],
    ];

    public function up(): void
    {
        Schema::create('gift_card_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('face_value');
            $table->string('currency', 3)->default('CLP');
            $table->string('modality', 32);
            $table->string('front_image_path', 255);
            $table->unsignedSmallInteger('version')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['face_value', 'modality', 'version'], 'gift_card_template_unique');
            $table->index(['is_active', 'modality', 'face_value']);
        });

        Schema::create('gift_card_batches', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('template_id')->constrained('gift_card_templates')->restrictOnDelete();
            $table->string('modality', 32);
            $table->unsignedSmallInteger('quantity');
            $table->unsignedInteger('unit_face_value');
            $table->unsignedBigInteger('nominal_total');
            $table->string('request_key', 36)->unique();
            $table->string('batch_reference', 40)->unique();
            $table->string('description', 160)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['created_at', 'modality']);
        });

        Schema::create('gift_cards', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('batch_id')->constrained('gift_card_batches')->restrictOnDelete();
            $table->foreignId('template_id')->constrained('gift_card_templates')->restrictOnDelete();
            $table->string('modality', 32);
            $table->unsignedInteger('face_value');
            $table->string('currency', 3)->default('CLP');
            $table->text('code_ciphertext');
            $table->char('code_digest', 64)->unique();
            $table->char('code_last_four', 4);
            $table->string('status', 24)->default('generated');
            $table->foreignId('linked_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();
            $table->index(['batch_id', 'status']);
            $table->index(['modality', 'status']);
        });

        Schema::create('gift_card_admin_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gift_card_batch_id')->nullable()->constrained('gift_card_batches')->restrictOnDelete();
            $table->foreignId('gift_card_id')->nullable()->constrained('gift_cards')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 40);
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['gift_card_batch_id', 'created_at']);
            $table->index(['gift_card_id', 'created_at']);
        });

        $now = now();
        $rows = [];
        foreach ($this->templates as [$faceValue, $frontImage]) {
            foreach (['physical_single_use', 'digital_account_balance'] as $modality) {
                $rows[] = [
                    'face_value' => $faceValue,
                    'currency' => 'CLP',
                    'modality' => $modality,
                    'front_image_path' => 'giftcards/'.$frontImage,
                    'version' => 1,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        DB::table('gift_card_templates')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_card_admin_events');
        Schema::dropIfExists('gift_cards');
        Schema::dropIfExists('gift_card_batches');
        Schema::dropIfExists('gift_card_templates');
    }
};
