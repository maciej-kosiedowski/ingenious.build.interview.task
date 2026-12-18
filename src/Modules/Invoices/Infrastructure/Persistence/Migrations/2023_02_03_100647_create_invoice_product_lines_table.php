<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('invoice_product_lines', static function(Blueprint $table): void {
            $table->uuid('invoice_id');
            $table->unsignedSmallInteger('position');
            $table->string('product_name', 255);
            $table->unsignedBigInteger('quantity');
            $table->unsignedBigInteger('unit_price');

            $table->primary(['invoice_id', 'position']);
            $table->foreign('invoice_id')->references('id')->on('invoices')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_product_lines');
    }
};
