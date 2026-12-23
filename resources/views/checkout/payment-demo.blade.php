@extends('layouts.app')

@section('title', 'Thanh toán ' . \App\Support\PaymentMethods::label($order->payment_method) . ' — ZomZop')

@section('content')
@php
    $isMomo = $order->payment_method === 'momo';
    $color  = $isMomo ? 'bg-pink-600 hover:bg-pink-700' : 'bg-blue-700 hover:bg-blue-800';
@endphp
<div class="flex items-center justify-center py-10 flex-1">
    <div class="w-full max-w-md bg-white rounded-3xl shadow-lg overflow-hidden">
        <div class="{{ $isMomo ? 'bg-pink-600' : 'bg-blue-700' }} text-white px-6 py-5">
            <p class="text-xs uppercase tracking-wider opacity-80">Cổng thanh toán</p>
            <h1 class="text-2xl font-bold">{{ \App\Support\PaymentMethods::label($order->payment_method) }}</h1>
        </div>
        <div class="p-6 space-y-4">
            <div class="bg-amber-50 border border-amber-300 text-amber-800 rounded-xl px-4 py-3 text-sm">
                <strong>Chế độ thanh toán thử:</strong> chưa cấu hình khoá {{ $isMomo ? 'MoMo' : 'VNPay' }} trong <code>.env</code>
                nên không trừ tiền thật. Bấm "Xác nhận" để giả lập thanh toán thành công.
            </div>
            <dl class="text-sm space-y-2">
                <div class="flex justify-between"><dt class="text-slate-500">Đơn hàng</dt><dd class="font-semibold">{{ $order->order_code }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Người nhận tiền</dt><dd class="font-semibold">ZomZop</dd></div>
                <div class="flex justify-between text-base"><dt class="text-slate-500">Số tiền</dt><dd class="font-bold text-red-500">{{ number_format($order->total, 0, ',', '.') }}đ</dd></div>
            </dl>
            <form method="POST" action="{{ route('payment.demo.complete', $order) }}" class="grid grid-cols-2 gap-3 pt-2">
                @csrf
                <button name="result" value="cancel" class="border border-slate-300 text-slate-600 font-semibold py-3 rounded-xl hover:bg-slate-50">Huỷ</button>
                <button name="result" value="success" class="{{ $color }} text-white font-semibold py-3 rounded-xl">Xác nhận thanh toán</button>
            </form>
        </div>
    </div>
</div>
@endsection
