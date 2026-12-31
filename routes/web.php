<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\BankController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\TransactionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('active')->group(function () {
    Route::get('/', [ShopController::class, 'home'])->name('home');
    Route::get('/san-pham', [ShopController::class, 'catalog'])->name('catalog');
    Route::get('/san-pham/{slug}', [ShopController::class, 'product'])->name('product');
    Route::get('/anh/{image}/{version}', [ShopController::class, 'image'])->name('image')->whereNumber('version');
    Route::get('/khuyen-mai', [ShopController::class, 'promotions'])->name('promotions');
    Route::get('/tin-tuc', [ShopController::class, 'news'])->name('news');
    Route::get('/tin-tuc/{slug}', [ShopController::class, 'article'])->name('article');
    Route::get('/trang/{slug}', [ShopController::class, 'page'])->name('page');
    Route::get('/gio-hang', [ShopController::class, 'cart'])->name('cart');
    Route::post('/gio-hang/dong', [ShopController::class, 'cartItem'])->name('cart.item')->block(10, 10);
    Route::post('/gio-hang/voucher', [ShopController::class, 'voucher'])->name('cart.voucher')->block(10, 10);
    Route::post('/tro-ly', [ShopController::class, 'chat'])->middleware('throttle:shop-chat')->name('chat');
    Route::middleware('guest')->group(function () {
        Route::view('/dang-nhap', 'account', ['mode' => 'login'])->name('login');
        Route::post('/dang-nhap', [AccountController::class, 'login'])->middleware('throttle:shop-login')->block(10, 10);
        Route::view('/dang-ky', 'account', ['mode' => 'register'])->name('register');
        Route::post('/dang-ky', [AccountController::class, 'register'])->middleware('throttle:shop-register')->block(10, 10);
        Route::view('/quen-mat-khau', 'account', ['mode' => 'forgot'])->name('password.request');
        Route::post('/quen-mat-khau', [AccountController::class, 'forgot'])->middleware('throttle:shop-password')->name('password.email');
        Route::get('/dat-lai-mat-khau/{token}', fn (Request $r, string $token) => view('account', ['mode' => 'reset', 'token' => $token, 'email' => $r->query('email')]))->name('password.reset');
        Route::post('/dat-lai-mat-khau', [AccountController::class, 'reset'])->middleware('throttle:shop-password')->name('password.update');
    });
    Route::middleware('auth')->group(function () {
        Route::post('/dang-xuat', [AccountController::class, 'logout'])->name('logout');
        Route::view('/tai-khoan', 'account', ['mode' => 'profile'])->name('profile');
        Route::post('/tai-khoan', [AccountController::class, 'profile']);
        Route::get('/dat-hang', [ShopController::class, 'checkout'])->name('checkout')->middleware('can:purchase')->block(10, 10);
        Route::post('/dat-hang', [ShopController::class, 'place'])->middleware('can:purchase')->block(10, 10);
        Route::get('/don-hang', [ShopController::class, 'orders'])->name('orders');
        Route::get('/don-hang/{order}', [ShopController::class, 'order'])->name('orders.show');
        Route::get('/don-hang/{order}/trang-thai', [ShopController::class, 'orderStatus'])
            ->middleware('throttle:30,1')->name('orders.status');
        Route::prefix('admin')->name('admin.')->middleware('can:operate-store')->group(function () {
            Route::get('/', [AdminController::class, 'dashboard'])->name('home');
            Route::middleware('can:finance')->group(function () {
                Route::get('/finance', [BankController::class, 'history'])->name('finance');
                Route::post('/refund/{order}', [BankController::class, 'refund'])->name('refund');
                Route::post('/bank/{id}/undo', [BankController::class, 'undo'])->whereNumber('id')->name('bank.undo');
                Route::get('/transactions', TransactionController::class)->name('transactions');
                Route::get('/bank', [BankController::class, 'index'])->name('bank');
                Route::post('/bank/{id}', [BankController::class, 'link'])->whereNumber('id')->name('bank.link');
                Route::get('/stats', [AdminController::class, 'stats'])->name('stats');
                Route::get('/orders', [AdminController::class, 'orders'])->name('orders');
                Route::get('/orders/{order}', [AdminController::class, 'order'])->name('order');
                Route::post('/orders/{order}', [AdminController::class, 'updateOrder'])->name('update-order');
                Route::post('/orders/{order}/payment', [AdminController::class, 'reconcile'])->name('reconcile');
            });
            Route::get('/system', [AdminController::class, 'system'])->middleware('can:administer')->name('system');
            Route::get('/settings', [AdminController::class, 'settings'])->middleware('can:administer')->name('settings');
            Route::post('/settings', [AdminController::class, 'saveSettings'])->middleware('can:administer')->name('save-settings');
            Route::get('/manage/{section}', [AdminController::class, 'index'])->name('index');
            Route::get('/manage/{section}/{id}', [AdminController::class, 'edit'])->name('edit')->where('id', 'new|[0-9]+');
            Route::post('/manage/{section}/{id}', [AdminController::class, 'save'])->where('id', 'new|[0-9]+')->name('save');
            Route::delete('/manage/{section}/{id}', [AdminController::class, 'destroy'])->whereNumber('id')->name('destroy');
        });
    });
});
