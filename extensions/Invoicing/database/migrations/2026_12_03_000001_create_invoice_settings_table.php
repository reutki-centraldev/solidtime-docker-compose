<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('invoice_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id')->unique();
            $table->foreign('organization_id')
                ->references('id')
                ->on('organizations')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->string('seller_name', 255)->nullable();
            $table->string('seller_vatin', 255)->nullable();
            $table->string('seller_address_line_1', 255)->nullable();
            $table->string('seller_address_line_2', 255)->nullable();
            $table->string('seller_address_line_3', 255)->nullable();
            $table->string('seller_address_post_code', 255)->nullable();
            $table->string('seller_address_city', 255)->nullable();
            $table->char('seller_address_country', 2)->nullable();
            $table->string('seller_phone', 255)->nullable();
            $table->string('seller_email', 255)->nullable();
            $table->text('footer_default')->nullable();
            $table->text('notes_default')->nullable();
            $table->integer('tax_rate_default')->nullable();
            $table->boolean('e_invoicing_enabled')->default(false);
            $table->string('logo_path', 255)->nullable();
            $table->string('payment_iban_default', 255)->nullable();
            $table->text('payment_terms_default')->nullable();
            $table->smallInteger('due_days_default')->nullable();
            $table->string('reference_format', 255)->default('{YYYY}-{SEQ:4}');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoice_settings');
    }
};
