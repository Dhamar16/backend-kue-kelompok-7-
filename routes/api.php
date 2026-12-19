<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\OrderController;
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

Route::get('/categories', [CategoryController::class, 'index']);

Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/{product}', [ProductController::class, 'show']);

Route::get('/orders/invoice/{invoiceCode}', [OrderController::class, 'checkByInvoice']);
Route::post('/orders/invoice/{invoiceCode}/simulate-pay', [OrderController::class, 'simulateQrisPay']);

// Publik: menampilkan daftar ulasan pelanggan di landing page
Route::get('/reviews', [ReviewController::class, 'index']);

// Membutuhkan login, tetapi tidak harus admin
Route::middleware('auth:sanctum')->group(function () {

    // Logout & Profil
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::put('/profile', [AuthController::class, 'updateProfile']);

    // Pelanggan yang login dapat membuat pesanan, membatalkan pesanan (status menunggu), & mengirim ulasan
    Route::post('/orders', [OrderController::class, 'store']);
    Route::patch('/orders/{order}/cancel', [OrderController::class, 'cancelByCustomer']);
    Route::post('/orders/{order}/review', [ReviewController::class, 'store']);

    // Pelanggan yang login dapat melihat pesanan mereka
    Route::get('/my-orders', [OrderController::class, 'myOrders']);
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
});