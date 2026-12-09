<?php

use App\Models\Payment;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/', fn () => view('home'));

// API documentation (OpenAPI spec rendered with Redoc).
Route::get('/docs/api', fn () => view('api-docs'))->name('api.docs');
Route::get('/docs/openapi.yaml', fn () => response(file_get_contents(base_path('docs/openapi.yaml')), 200, ['Content-Type' => 'application/yaml']));

// Payment receipts are stored privately; only admins can view them.
Route::get('/admin/receipts/{payment}', function (Payment $payment) {
    abort_unless(auth()->user()?->isAdmin(), 403);
    abort_unless($payment->receipt_path && Storage::disk('local')->exists($payment->receipt_path), 404);

    return Storage::disk('local')->response($payment->receipt_path);
})->middleware(['web', 'auth'])->name('admin.receipts.show');
