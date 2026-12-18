<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Invoices\Presentation\Http\Controllers\CreateInvoiceController;
use Modules\Invoices\Presentation\Http\Controllers\SendInvoiceController;
use Modules\Invoices\Presentation\Http\Controllers\ViewInvoiceController;

Route::middleware('throttle:invoices')->group(static function(): void {
    Route::post('/invoices', CreateInvoiceController::class)->name('invoices.create');
    Route::get('/invoices/{invoice}', ViewInvoiceController::class)->whereUuid('invoice')->name('invoices.view');
    Route::post('/invoices/{invoice}/send', SendInvoiceController::class)->whereUuid('invoice')->name('invoices.send');
});
