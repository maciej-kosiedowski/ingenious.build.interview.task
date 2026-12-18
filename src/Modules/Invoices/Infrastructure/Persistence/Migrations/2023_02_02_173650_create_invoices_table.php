<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('invoices', static function(Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('customer_id')->nullable()->index();
            $table->string('customer_name', 255);
            $table->string('customer_email', 254);
            $table->char('currency', 3);
            $table->string('status', 32);
            $table->unsignedInteger('version');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);

            $table->index(['status', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
