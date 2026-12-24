@extends('layouts.app')

@section('title', 'Xác thực email — ZomZop')

@section('content')
<div class="flex items-center justify-center py-10 flex-1">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-lg p-8 text-center">
        <div class="mx-auto mb-4 w-14 h-14 rounded-full bg-red-50 flex items-center justify-center">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
            </svg>
        </div>
        <h2 class="text-2xl font-bold text-gray-800 mb-2">Xác thực email của bạn</h2>
        <p class="text-gray-500 text-sm mb-5">
            ZomZop đã gửi mã xác thực 6 số tới <strong class="text-gray-700">{{ auth()->user()->email }}</strong>.
            Nhập mã để hoàn tất. Sau khi xác thực, bạn mới đặt hàng được.
        </p>

        @if (session('success'))
        <div class="bg-green-50 border border-green-300 text-green-700 rounded-lg px-4 py-3 mb-4 text-sm">{{ session('success') }}</div>
        @endif
        @if (session('warning'))
        <div class="bg-amber-50 border border-amber-300 text-amber-700 rounded-lg px-4 py-3 mb-4 text-sm">{{ session('warning') }}</div>
        @endif
        @if ($errors->any())
        <div class="bg-red-50 border border-red-300 text-red-700 rounded-lg px-4 py-3 mb-4 text-sm">{{ $errors->first() }}</div>
        @endif

        @if ($devLink)
        {{-- Chỉ hiện trên máy dev (thư ghi vào log, không gửi thật) --}}
        <div class="bg-sky-50 border border-sky-300 text-sky-800 rounded-lg px-4 py-3 mb-4 text-sm text-left">
            Máy đang chạy thử (MAIL_MAILER=log) nên thư không được gửi thật, mã nằm trong <code>storage/logs/laravel.log</code>.
            <a href="{{ $devLink }}" class="font-semibold underline">Bấm vào đây để xác thực ngay</a>.
        </div>
        @endif

        <form action="{{ route('verification.code') }}" method="POST" class="mb-3">
            @csrf
            <input type="text" name="code" required autofocus inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7"
                   placeholder="000000" aria-label="Mã xác thực 6 số" title="Mã gồm 6 chữ số"
                   class="w-full text-center text-3xl font-bold tracking-[0.4em] text-gray-800 placeholder:text-gray-200 border border-gray-300 rounded-lg py-3 mb-3 focus:outline-none focus:ring-2 focus:ring-red-400">
            <button type="submit" class="w-full bg-red-500 hover:bg-red-600 text-white font-semibold py-3 rounded-lg transition duration-200">
                Xác nhận
            </button>
        </form>
        <p class="text-xs text-gray-400 mb-3">Mã có hiệu lực trong {{ \App\Support\EmailOtp::MINUTES }} phút.</p>

        <form action="{{ route('verification.send') }}" method="POST" class="mb-3">
            @csrf
            <button type="submit" class="w-full border border-gray-300 text-gray-600 hover:bg-gray-50 font-semibold py-3 rounded-lg transition duration-200">
                Gửi lại mã
            </button>
        </form>
        <p class="text-xs text-gray-400 mb-4">Không thấy thư? Hãy xem cả mục Spam / Quảng cáo. Sai email thì sửa ở <a href="{{ route('account.profile') }}" class="text-red-500 hover:underline">Hồ sơ của tôi</a>.</p>
        <a href="{{ route('home') }}" class="text-sm text-gray-500 hover:text-red-500">Tiếp tục xem thực đơn</a>
    </div>
</div>
@endsection
