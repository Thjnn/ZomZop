@extends('layouts.app')

@section('title', 'Hoàn tất đăng ký — ZomZop')

@section('content')
<div class="flex items-center justify-center py-10 flex-1">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-lg p-8">
        <h2 class="text-2xl font-bold text-gray-800 mb-2">Còn một bước nữa</h2>
        <p class="text-gray-500 text-sm mb-6">
            Tài khoản {{ $providerName }}
            @if ($pending['name']) <strong class="text-gray-700">{{ $pending['name'] }}</strong> @endif
            không cung cấp email. Vui lòng nhập email của bạn; ZomZop sẽ gửi một thư xác nhận, bấm link trong thư là hoàn tất đăng ký.
        </p>

        @if (session('success'))
        <div class="bg-green-50 border border-green-300 text-green-700 rounded-lg px-4 py-3 mb-4 text-sm">{{ session('success') }}</div>
        @endif

        <form action="{{ route('social.email') }}" method="POST">
            @csrf
            <div class="mb-5">
                <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                <input type="email" name="email" value="{{ old('email') }}" placeholder="example@email.com" required autofocus
                       class="w-full border rounded-lg px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-red-400
                              {{ $errors->has('email') ? 'border-red-500 bg-red-50' : 'border-gray-300' }}">
                @error('email')
                <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>
            <button type="submit" class="w-full bg-red-500 hover:bg-red-600 text-white font-semibold py-3 rounded-lg transition duration-200">
                Gửi thư xác nhận
            </button>
        </form>

        <p class="text-center text-sm text-gray-500 mt-5">
            <a href="{{ route('login') }}" class="text-red-500 hover:underline">Quay lại đăng nhập</a>
        </p>
    </div>
</div>
@endsection
