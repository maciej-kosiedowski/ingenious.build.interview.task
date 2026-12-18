<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('invoice_notification_outbox', static function(Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('invoice_id')->index();
            $table->string('status', 16);
            $table->unsignedInteger('attempts')->default(0);
            $table->dateTime('available_at', 6);
            $table->dateTime('reserved_until', 6)->nullable();
            $table->text('last_error')->nullable();
            $table->dateTime('dispatched_at', 6)->nullable();
            $table->dateTime('failed_at', 6)->nullable();
            $table->dateTime('created_at', 6);

            $table->index(['status', 'available_at']);
            $table->foreign('invoice_id')->references('id')->on('invoices')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_notification_outbox');
    }
};
