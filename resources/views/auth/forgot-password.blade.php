@extends('layouts.app')

@section('title', 'Quên mật khẩu — ZomZop')

@section('content')
<div class="flex items-center justify-center py-10 flex-1">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-lg p-8">
        <h2 class="text-2xl font-bold text-gray-800 mb-2">Quên mật khẩu? 🔑</h2>
        <p class="text-gray-500 text-sm mb-6">Nhập email tài khoản, ZomZop sẽ gửi link để bạn đặt mật khẩu mới.</p>

        @if (session('success'))
        <div class="bg-green-50 border border-green-300 text-green-700 rounded-lg px-4 py-3 mb-4 text-sm">{{ session('success') }}</div>
        @endif

        <form action="{{ route('password.email') }}" method="POST">
            @csrf
            <label for="email" class="block text-sm font-medium text-gray-700 mb-1">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus placeholder="example@email.com"
                class="w-full border rounded-lg px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-red-400 {{ $errors->has('email') ? 'border-red-500 bg-red-50' : 'border-gray-300' }}">
            @error('email')
            <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
            @enderror

            <button type="submit" class="mt-6 w-full bg-red-600 hover:bg-red-700 text-white font-semibold py-3 rounded-lg transition duration-200">
                Gửi link đặt lại mật khẩu
            </button>
        </form>

        <p class="text-center text-sm text-gray-600 mt-6">
            Nhớ ra rồi? <a href="{{ route('login') }}" class="text-red-500 font-semibold hover:underline">Đăng nhập</a>
        </p>
    </div>
</div>
@endsection
