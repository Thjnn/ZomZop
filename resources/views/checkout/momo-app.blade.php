@extends('layouts.app')

@section('title', 'Mở app MoMo — ZomZop')

@section('content')
{{-- Trang trung gian trên điện thoại: tự nhảy sang app MoMo; trình duyệt chặn tự mở thì bấm nút --}}
<div class="flex items-center justify-center py-10 flex-1">
    <div class="w-full max-w-md bg-white rounded-3xl shadow-lg p-6 text-center space-y-4">
        <div class="mx-auto w-16 h-16 rounded-2xl bg-pink-600 text-white font-extrabold text-xl flex items-center justify-center">MoMo</div>
        <h1 class="text-xl font-bold text-slate-800">Đang mở app MoMo…</h1>
        <p class="text-sm text-slate-500">Đơn {{ $order->order_code }} · <strong class="text-red-500">{{ number_format($order->total, 0, ',', '.') }}đ</strong></p>
        <a id="momo-open" href="{{ $links['deeplink'] }}" class="block bg-pink-600 hover:bg-pink-700 text-white font-semibold py-3 rounded-xl">Mở app MoMo</a>
        <a href="{{ $links['payUrl'] }}" class="block border border-slate-300 text-slate-600 font-semibold py-3 rounded-xl">Chưa cài app? Thanh toán trên trang MoMo</a>
        <a href="{{ route('order.success', $order->order_code) }}" class="block text-sm text-slate-500 underline">Đã thanh toán xong, xem đơn hàng</a>
    </div>
</div>
<script>window.location.href = document.getElementById('momo-open').href;</script>
@endsection
