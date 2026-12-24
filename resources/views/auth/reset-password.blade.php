@extends('layouts.app')

@section('title', 'Đặt lại mật khẩu — ZomZop')

@section('content')
<div class="flex items-center justify-center py-10 flex-1">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-lg p-8">
        <h2 class="text-2xl font-bold text-gray-800 mb-2">Đặt mật khẩu mới</h2>
        <p class="text-gray-500 text-sm mb-5">Nhập mã 6 số gửi tới <strong class="text-gray-700">{{ $email }}</strong> và mật khẩu mới (ít nhất 6 ký tự).</p>

        @if (session('success'))
        <div class="bg-green-50 border border-green-300 text-green-700 rounded-lg px-4 py-3 mb-4 text-sm">{{ session('success') }}</div>
        @endif

        <form action="{{ route('password.update') }}" method="POST" class="space-y-4">
            @csrf
            <input type="hidden" name="email" value="{{ $email }}">

            <div>
                <label for="code" class="block text-sm font-medium text-gray-700 mb-1">Mã xác thực</label>
                <input id="code" type="text" name="code" required autofocus inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7"
                    placeholder="000000" title="Mã gồm 6 chữ số"
                    class="w-full text-center text-3xl font-bold tracking-[0.4em] text-gray-800 placeholder:text-gray-200 border rounded-lg py-3 focus:outline-none focus:ring-2 focus:ring-red-400 {{ $errors->has('code') ? 'border-red-500 bg-red-50' : 'border-gray-300' }}">
                @error('code')
                <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                @enderror
                <p class="text-xs text-gray-400 mt-1">Mã có hiệu lực trong {{ \App\Support\EmailOtp::MINUTES }} phút.</p>
            </div>
            <div>
                <label for="password" class="block text-sm font-medium text-gray-700 mb-1">Mật khẩu mới</label>
                <input id="password" type="password" name="password" required autocomplete="new-password"
                    class="w-full border rounded-lg px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-red-400 {{ $errors->has('password') ? 'border-red-500 bg-red-50' : 'border-gray-300' }}">
                @error('password')
                <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="password_confirmation" class="block text-sm font-medium text-gray-700 mb-1">Nhập lại mật khẩu mới</label>
                <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"
                    class="w-full border border-gray-300 rounded-lg px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-red-400">
            </div>

            <button type="submit" class="w-full bg-red-600 hover:bg-red-700 text-white font-semibold py-3 rounded-lg transition duration-200">
                Lưu mật khẩu mới
            </button>
        </form>

        <form action="{{ route('password.email') }}" method="POST" class="mt-3">
            @csrf
            <input type="hidden" name="email" value="{{ $email }}">
            <button type="submit" class="w-full border border-gray-300 text-gray-600 hover:bg-gray-50 font-semibold py-3 rounded-lg transition duration-200">Gửi lại mã</button>
        </form>
        <p class="text-center text-sm mt-4"><a href="{{ route('password.request') }}" class="text-gray-500 hover:text-red-500">Dùng email khác</a></p>
    </div>
</div>
@endsection
