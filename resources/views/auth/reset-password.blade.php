@extends('layouts.app')

@section('title', 'Đặt lại mật khẩu — ZomZop')

@section('content')
<div class="flex items-center justify-center py-10 flex-1">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-lg p-8">
        <h2 class="text-2xl font-bold text-gray-800 mb-2">Đặt mật khẩu mới</h2>
        <p class="text-gray-500 text-sm mb-6">Mật khẩu ít nhất 6 ký tự.</p>

        <form action="{{ route('password.update') }}" method="POST" class="space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <div>
                <label for="email" class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email', $email) }}" required
                    class="w-full border rounded-lg px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-red-400 {{ $errors->has('email') ? 'border-red-500 bg-red-50' : 'border-gray-300' }}">
                @error('email')
                <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                @enderror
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
    </div>
</div>
@endsection
