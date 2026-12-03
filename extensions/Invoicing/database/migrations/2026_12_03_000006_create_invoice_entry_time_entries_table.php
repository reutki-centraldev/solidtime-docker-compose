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
        Schema::create('invoice_entry_time_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('invoice_entry_id');
            $table->foreign('invoice_entry_id')
                ->references('id')
                ->on('invoice_entries')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->uuid('time_entry_id')->unique();
            $table->foreign('time_entry_id')
                ->references('id')
                ->on('time_entries')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->uuid('invoice_id')->index();
            $table->foreign('invoice_id')
                ->references('id')
                ->on('invoices')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            // Snapshots of the time entry at the time it was invoiced
            $table->integer('seconds');
            $table->integer('billable_rate')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoice_entry_time_entries');
    }
};
