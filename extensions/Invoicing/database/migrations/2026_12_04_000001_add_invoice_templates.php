<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invoice templates per recipient: defaults that pre-fill new invoices for the recipient, and the PDF layout.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_recipients', function (Blueprint $table): void {
            $table->char('currency_default', 3)->nullable();
            $table->smallInteger('due_days_default')->nullable();
            $table->integer('tax_rate_default')->nullable();
            $table->string('payment_iban_default', 255)->nullable();
            $table->text('payment_terms_default')->nullable();
            $table->text('notes_default')->nullable();
            $table->text('footer_default')->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->string('layout_default', 32)->nullable();
            $table->string('reference_format', 255)->nullable();
        });

        Schema::table('invoice_settings', function (Blueprint $table): void {
            $table->string('layout_default', 32)->nullable();
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->string('layout', 32)->default('classic');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropColumn('layout');
        });

        Schema::table('invoice_settings', function (Blueprint $table): void {
            $table->dropColumn('layout_default');
        });

        Schema::table('invoice_recipients', function (Blueprint $table): void {
            $table->dropColumn([
                'currency_default',
                'due_days_default',
                'tax_rate_default',
                'payment_iban_default',
                'payment_terms_default',
                'notes_default',
                'footer_default',
                'logo_path',
                'layout_default',
                'reference_format',
            ]);
        });
    }
};
