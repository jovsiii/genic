<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ConsumerOrderController;
use App\Http\Controllers\ProductImageController;
use App\Http\Controllers\SellerItemController;
use App\Http\Controllers\SellerOrderController;
use App\Http\Controllers\StorefrontController;
use Illuminate\Support\Facades\Route;

Route::get('/', [StorefrontController::class, 'index'])->name('home');
Route::get('/cart', [ConsumerOrderController::class, 'cart'])->name('cart');
Route::post('/cart/items', [ConsumerOrderController::class, 'add'])->name('cart.items.store');
Route::patch('/cart/items/{item}', [ConsumerOrderController::class, 'update'])
    ->where('item', '[A-Za-z0-9_-]+')->name('cart.items.update');
Route::delete('/cart/items/{item}', [ConsumerOrderController::class, 'remove'])
    ->where('item', '[A-Za-z0-9_-]+')->name('cart.items.destroy');
Route::get('/checkout', [ConsumerOrderController::class, 'checkout'])->name('checkout');
Route::post('/checkout', [ConsumerOrderController::class, 'store'])->middleware('throttle:10,1')->name('checkout.store');
Route::get('/checkout/complete', [ConsumerOrderController::class, 'complete'])->name('checkout.complete');
Route::get('/product-images/{image}', [ProductImageController::class, 'show'])
    ->where('image', '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}')
    ->name('product-images.show');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1')->name('register.store');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'can:manage-seller-orders'])->prefix('seller')->name('seller.')->group(function () {
    Route::get('/items', [SellerItemController::class, 'index'])->name('items.index');
    Route::post('/items', [SellerItemController::class, 'store'])->name('items.store');
    Route::get('/items/{item}/edit', [SellerItemController::class, 'edit'])
        ->where('item', '[A-Za-z0-9_-]+')->name('items.edit');
    Route::put('/items/{item}', [SellerItemController::class, 'update'])
        ->where('item', '[A-Za-z0-9_-]+')->name('items.update');
    Route::get('/orders', [SellerOrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/revision', [SellerOrderController::class, 'revision'])->name('orders.revision');
    Route::post('/orders/{order}', [SellerOrderController::class, 'update'])
        ->where('order', '[A-Za-z0-9_-]+')->name('orders.update');
});
