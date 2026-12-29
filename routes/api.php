<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\OtpController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Mengecek user yang sedang login
Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Public: bisa diakses tanpa login
Route::post('/login', [AuthController::class, 'login']);
Route::post('/register', [AuthController::class, 'register']);
Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
Route::post('auth/google', [AuthController::class, 'googleLogin']);

Route::get('/categories', [CategoryController::class, 'index']);

Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/{product}', [ProductController::class, 'show']);

Route::get('/orders/invoice/{invoiceCode}', [OrderController::class, 'checkByInvoice']);

// Publik: menampilkan daftar ulasan pelanggan di landing page
Route::get('/reviews', [ReviewController::class, 'index']);

// Membutuhkan login, tetapi tidak harus admin
Route::middleware('auth:sanctum', UpdateLastSeen::class)->group(function () {

    // Logout & Profil
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::put('/profile', [AuthController::class, 'updateProfile']);

    // Verifikasi Nomor WhatsApp
    Route::post('/otp/send', [OtpController::class, 'send']);
    Route::post('/otp/verify', [OtpController::class, 'verify']);
    // Pelanggan yang login dapat membuat pesanan, membatalkan pesanan (status menunggu), & mengirim ulasan
    Route::post('/orders', [OrderController::class, 'store']);
    Route::patch('/orders/{order}/cancel', [OrderController::class, 'cancelByCustomer']);
    Route::post('/orders/{order}/review', [ReviewController::class, 'store']);

    // Pelanggan yang login dapat melihat pesanan mereka
    Route::get('/my-orders', [OrderController::class, 'myOrders']);

    Route::post('/orders/{order}/settlement', [OrderController::class, 'submitSettlement']);
});

// Hanya admin yang boleh mengakses
Route::middleware(['auth:sanctum', 'admin'])->group(function () {

    // Kelola Kategori
    Route::post('/categories', [CategoryController::class, 'store']);
    Route::put('/categories/{category}', [CategoryController::class, 'update']);
    Route::delete('/categories/{category}', [CategoryController::class, 'destroy']);

    // Kelola Produk
    Route::post('/products', [ProductController::class, 'store']);
    Route::post('/products/{product}', [ProductController::class, 'update']);
    Route::delete('/products/{product}', [ProductController::class, 'destroy']);

    // Kelola Pesanan
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{order}', [OrderController::class, 'show']);
    Route::patch('/orders/{order}/status', [OrderController::class, 'updateStatus']);

    // Kelola pelanggan
    Route::get('/users', [UserController::class, 'index']);
    Route::patch('/users/{user}/block', [UserController::class, 'toggleBlock']);

    // payment dp
    Route::patch('/orders/{order}/payment-status', [OrderController::class, 'updatePaymentStatus']);
});