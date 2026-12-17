<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogueController;
use App\Http\Controllers\FakePaymentController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\PrivacyController;
use App\Http\Controllers\ProgressController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\WatchController;
use App\Livewire\AskLoopcasts;
use App\Livewire\Checkout;
use Illuminate\Support\Facades\Route;

// Public website, generated from the catalogue
Route::get('/', [CatalogueController::class, 'home'])->name('home');
Route::get('/courses', [CatalogueController::class, 'index'])->name('courses.index');
Route::get('/courses/{course:slug}', [CatalogueController::class, 'show'])->name('courses.show');
Route::get('/pricing', [CatalogueController::class, 'pricing'])->name('pricing');
Route::get('/search', [CatalogueController::class, 'search'])->name('search');

// Newsletter: sign up (double opt-in), confirm, unsubscribe. The token in the link is the key: 40 random characters.
Route::post('/newsletter', [NewsletterController::class, 'signup'])->middleware('throttle:5,1')->name('newsletter.signup');
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/newsletter/confirm/{token}', [NewsletterController::class, 'showConfirm'])->name('newsletter.confirm');
    Route::post('/newsletter/confirm/{token}', [NewsletterController::class, 'confirm'])->name('newsletter.confirm.store');
    Route::get('/newsletter/unsubscribe/{token}', [NewsletterController::class, 'showUnsubscribe'])->name('newsletter.unsubscribe');
    // no CSRF token on this one (bootstrap/app.php): the mail client's one-click button posts here
    Route::post('/newsletter/unsubscribe/{token}', [NewsletterController::class, 'unsubscribe'])->name('newsletter.unsubscribe.store');
});

// Checkout: the form, then the payment provider (fake: signed demo pages)
Route::get('/checkout/{product:code}', Checkout::class)->name('checkout');
Route::middleware('signed')->group(function () {
    Route::get('/checkout/orders/{order}/pay', [FakePaymentController::class, 'show'])->name('checkout.pay');
    Route::post('/checkout/orders/{order}/pay', [FakePaymentController::class, 'pay'])->name('checkout.pay.confirm');
    Route::get('/checkout/orders/{order}/done', [FakePaymentController::class, 'done'])->name('checkout.done');
});
// PAYMENT_DRIVER=stripe: Stripe reports paid Checkout Sessions here (signed, no CSRF token: bootstrap/app.php)
Route::post('/stripe/webhook', StripeWebhookController::class)->middleware('throttle:120,1')->name('stripe.webhook');

// Customer login. The login page itself also opens when someone is logged in: it then says who,
// with a log-out button, instead of silently sending them on (staff and customers share one browser).
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::middleware('guest')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
    Route::get('/forgot-password', [AuthController::class, 'showForgot'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/account', [AccountController::class, 'show'])->name('account');
    Route::get('/account/invoices/{invoice}/pdf', [AccountController::class, 'invoicePdf'])->name('account.invoice');
    Route::post('/account/invoices/{invoice}/pay', [AccountController::class, 'payInvoice'])->middleware('throttle:10,1')->name('account.invoice.pay');
    Route::post('/account/subscriptions/{subscription}/renewal', [AccountController::class, 'renewal'])->middleware('throttle:10,1')->name('account.renewal');
    Route::post('/account/newsletter', [NewsletterController::class, 'account'])->middleware('throttle:10,1')->name('account.newsletter');
    Route::get('/watch/{course:slug}/{position}', [WatchController::class, 'show'])->whereNumber('position')->name('watch');
    Route::post('/watch/progress', [ProgressController::class, 'store'])->middleware('throttle:120,1')->name('progress.store');

    // Ask LoopCasts: the help assistant (rate limits per customer in the component)
    Route::get('/ask', AskLoopcasts::class)->name('ask');

    // GDPR: download my data, ask to delete my account
    Route::get('/account/export', [PrivacyController::class, 'export'])->middleware('throttle:5,1')->name('account.export');
    Route::post('/account/delete-request', [PrivacyController::class, 'requestErasure'])->middleware('throttle:5,1')->name('account.delete-request');
});
