<?php
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\BranchController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AddressController;

// Auth
Route::middleware('guest')->group(function () {
    Route::get('/login',     [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login',    [AuthController::class, 'login']);
    Route::get('/register',  [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
    // Quên mật khẩu
    Route::get('/quen-mat-khau', [\App\Http\Controllers\Auth\PasswordResetController::class, 'showRequest'])->name('password.request');
    Route::post('/quen-mat-khau', [\App\Http\Controllers\Auth\PasswordResetController::class, 'sendCode'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/dat-lai-mat-khau', [\App\Http\Controllers\Auth\PasswordResetController::class, 'showReset'])->name('password.reset');
    Route::post('/dat-lai-mat-khau', [\App\Http\Controllers\Auth\PasswordResetController::class, 'reset'])->middleware('throttle:10,1')->name('password.update');
    Route::get('/auth/{provider}', [\App\Http\Controllers\Auth\SocialAuthController::class, 'redirect'])
        ->whereIn('provider', ['google', 'facebook'])->name('social.redirect');
    Route::get('/auth/{provider}/callback', [\App\Http\Controllers\Auth\SocialAuthController::class, 'callback'])
        ->whereIn('provider', ['google', 'facebook'])->name('social.callback');
    // Tài khoản Facebook không có email (đăng ký bằng số điện thoại): hỏi email trước khi tạo tài khoản
    Route::get('/auth/social/email', [\App\Http\Controllers\Auth\SocialAuthController::class, 'showEmailForm'])->name('social.email');
    Route::post('/auth/social/email', [\App\Http\Controllers\Auth\SocialAuthController::class, 'storeEmail'])->middleware('throttle:5,1');
    Route::get('/auth/social/verify', [\App\Http\Controllers\Auth\SocialAuthController::class, 'verifyEmail'])->middleware('signed:relative')->name('social.verify');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    // Xác thực email sau khi đăng ký bằng mật khẩu
    Route::get('/email/verify', [\App\Http\Controllers\Auth\EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::post('/email/verification-notification', [\App\Http\Controllers\Auth\EmailVerificationController::class, 'send'])
        ->middleware('throttle:3,1')->name('verification.send');
    Route::post('/email/verify', [\App\Http\Controllers\Auth\EmailVerificationController::class, 'verifyCode'])
        ->middleware('throttle:15,1')->name('verification.code');
});
// Link trong thư: không bắt đăng nhập (khách hay mở thư trên điện thoại), link đã ký và hết hạn sau 60 phút
Route::get('/email/verify/{id}/{hash}', [\App\Http\Controllers\Auth\EmailVerificationController::class, 'verify'])
    ->middleware(['signed:relative', 'throttle:6,1'])->whereNumber('id')->name('verification.verify');

Route::get('/', [HomeController::class, 'index'])->name('home');

// Link huỷ nhận email trong thư (đã ký, không cần đăng nhập)
Route::get('/unsubscribe/{user}', \App\Http\Controllers\UnsubscribeController::class)
    ->middleware('signed')->name('unsubscribe');

Route::post('/contact', [App\Http\Controllers\ContactController::class, 'store'])->middleware('throttle:5,1')->name('contact.store');
Route::get('/thuc-don', [CategoryController::class, 'all'])->name('menu.all');
Route::get('/ban-chay', [CategoryController::class, 'bestsellers'])->name('bestsellers');
Route::get('/category/{slug}', [CategoryController::class, 'show'])->name('category.show');

Route::get('/branches/select', [BranchController::class, 'select'])->name('branches.select');
Route::post('/branches/confirm', [BranchController::class, 'confirm'])->name('branches.confirm');
Route::get('/search', [App\Http\Controllers\MenuItemController::class, 'search'])->name('search');
Route::get('/menu-items/{id}/detail', [App\Http\Controllers\MenuItemController::class, 'detail'])->name('menu.detail');

// Cart — không yêu cầu auth, guest có thể thêm vào giỏ
Route::post('/cart/add', [CartController::class, 'add'])->name('cart.add');
Route::post('/cart/update', [CartController::class, 'update'])->name('cart.update');
Route::post('/cart/remove', [CartController::class, 'remove'])->name('cart.remove');
Route::get('/cart', [CartController::class, 'index'])->name('cart.index');

Route::middleware('auth')->group(function () {
    Route::post('/favorites/toggle', [FavoriteController::class, 'toggle'])->name('favorites.toggle');
    Route::get('/favorites/ids', [FavoriteController::class, 'ids'])->name('favorites.ids');
    Route::get('/favorites', [FavoriteController::class, 'index'])->name('favorites.index');

    // Đặt hàng cần email đã xác thực (tài khoản đăng ký bằng mật khẩu phải nhập mã OTP trong thư trước)
    Route::get('/checkout', [CheckoutController::class, 'index'])->middleware('verified')->name('checkout.index');
    Route::post('/checkout/store', [CheckoutController::class, 'store'])->middleware('verified')->name('checkout.store');
    Route::get('/order/{orderCode}', [CheckoutController::class, 'success'])->name('order.success');

    // Thanh toán online MoMo / VNPay (VNPay chưa có khoá cổng thì /qr là trang quét mã ngân hàng)
    Route::get('/thanh-toan/{order}', [PaymentController::class, 'pay'])->whereNumber('order')->name('payment.pay');
    Route::get('/thanh-toan/{order}/qr', [PaymentController::class, 'qr'])->whereNumber('order')->name('payment.qr');
    Route::post('/thanh-toan/{order}/qr', [PaymentController::class, 'qrReport'])->whereNumber('order')->name('payment.qr.report');
    Route::post('/thanh-toan/{order}/doi-phuong-thuc', [PaymentController::class, 'changeMethod'])->whereNumber('order')->name('payment.change');
    // Thanh toán PayPal: bắt đầu → PayPal duyệt → return → redirect cancel
    Route::get('/checkout/paypal/{orderCode}/start', [\App\Http\Controllers\PayPalController::class, 'start'])->name('paypal.start');
    Route::get('/checkout/paypal/{orderCode}/return', [\App\Http\Controllers\PayPalController::class, 'capture'])->name('paypal.return');
    Route::get('/checkout/paypal/{orderCode}/cancel', [\App\Http\Controllers\PayPalController::class, 'cancel'])->name('paypal.cancel');
});

// Cổng thanh toán gọi về: có chữ ký nên không cần đăng nhập; IPN là máy chủ cổng gọi nên bỏ CSRF (bootstrap/app.php)
Route::get('/thanh-toan/ket-qua/{method}', [PaymentController::class, 'return'])->whereIn('method', ['momo', 'vnpay'])->name('payment.return');
Route::match(['get', 'post'], '/thanh-toan/ipn/{method}', [PaymentController::class, 'ipn'])->whereIn('method', ['momo', 'vnpay'])->name('payment.ipn');

// Trợ lý chat (dữ liệu cửa hàng + từ khoá + Gemini). Khách chưa đăng nhập cũng hỏi được (lịch sử lưu theo phiên)
Route::get('/tro-ly/messages', [App\Http\Controllers\ChatbotController::class, 'messages'])->name('chatbot.messages');
Route::post('/tro-ly/message', [App\Http\Controllers\ChatbotController::class, 'send'])
    ->middleware('throttle:chatbot')->name('chatbot.send');
Route::post('/tro-ly/reset', [App\Http\Controllers\ChatbotController::class, 'reset'])
    ->middleware('throttle:chatbot')->name('chatbot.reset');

Route::get('/menu', function () {
    return view('account.menu');
});

// Các trang thông tin & chính sách
Route::get('/notifications', [\App\Http\Controllers\NotificationController::class, 'index'])->middleware('auth')->name('notifications');
Route::get('/coupons', function () {
    $coupons = \App\Models\Coupon::active()
        ->where('is_public', true)
        ->where(fn ($q) => $q->where('max_uses', 0)->orWhereColumn('used_count', '<', 'max_uses'))
        ->orderByRaw('expired_at IS NULL, expired_at')
        ->get();

    return view('coupons.index', compact('coupons'));
})->name('coupons');
Route::get('/about-us', function () { return view('pages.about-us'); })->name('about-us');
Route::get('/support', function () { return view('pages.support'); })->name('support');
Route::get('/privacy-policy', function () { return view('pages.privacy-policy'); })->name('privacy-policy');
// Hướng dẫn xoá dữ liệu: Facebook yêu cầu khai báo trang này trước khi cho ứng dụng chạy công khai (Live)
Route::get('/xoa-du-lieu', function () { return view('pages.data-deletion'); })->name('data-deletion');
// Thanh toán, giao hàng, điều khoản: một trang, footer link tới từng mục (#thanh-toan, #giao-hang, #dieu-khoan)
Route::get('/chinh-sach', function () { return view('pages.policies'); })->name('policies');

// Các trang hồ sơ, đơn hàng, địa chỉ (yêu thích đã có ở trên)
Route::middleware('auth')->group(function () {
    // Hồ sơ
    Route::get('/profile',          [AccountController::class, 'profile'])->name('account.profile');
    Route::put('/profile',          [AccountController::class, 'updateProfile'])->name('account.update');
    Route::put('/profile/password', [AccountController::class, 'updatePassword'])->name('account.password');
    Route::delete('/profile',       [AccountController::class, 'destroy'])->name('account.destroy');

    Route::get('/orders', [\App\Http\Controllers\CustomerOrderController::class, 'index'])->name('orders');
    Route::get('/orders/{order}', [\App\Http\Controllers\CustomerOrderController::class, 'show'])->name('orders.show');
    Route::get('/orders/{order}/reorder', [\App\Http\Controllers\CustomerOrderController::class, 'reorderPreview'])->name('orders.reorder.preview');
    Route::post('/orders/{order}/reorder', [\App\Http\Controllers\CustomerOrderController::class, 'reorder'])->name('orders.reorder');
    Route::get('/orders/{order}/review', [\App\Http\Controllers\CustomerOrderController::class, 'reviewForm'])->name('orders.review');
    Route::post('/orders/{order}/review', [\App\Http\Controllers\CustomerOrderController::class, 'review'])->name('orders.review.store');

    // Địa chỉ
    Route::get('/addresses',                    [AddressController::class, 'index'])->name('addresses.index');
    Route::post('/addresses',                   [AddressController::class, 'store'])->name('addresses.store');
    Route::put('/addresses/{address}',          [AddressController::class, 'update'])->name('addresses.update');
    Route::delete('/addresses/{address}',       [AddressController::class, 'destroy'])->name('addresses.destroy');
    Route::post('/addresses/{address}/default', [AddressController::class, 'setDefault'])->name('addresses.default');
});

require __DIR__ . '/customer-order-cancel.php';
require __DIR__ . '/customer-notification-actions.php';