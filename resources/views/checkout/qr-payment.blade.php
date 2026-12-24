@extends('layouts.app')

@section('title', 'Quét mã để thanh toán — ZomZop')

@section('content')
@php
    $bank = config('services.bank');
    $note = \App\Support\PaymentMethods::transferNote($order);
@endphp
<div class="flex items-center justify-center py-8 flex-1">
    <div class="relative w-full max-w-2xl bg-white rounded-3xl shadow-lg p-6 sm:p-8">
        <a href="{{ route('order.success', $order->order_code) }}" aria-label="Đóng" class="absolute top-4 right-5 text-3xl leading-none text-slate-400 hover:text-slate-600">&times;</a>

        <div class="text-center">
            <span class="inline-block bg-blue-900 text-white font-extrabold tracking-widest text-2xl px-6 py-2 rounded-lg">{{ $bank['name'] ?: strtoupper((string) $bank['id']) }}</span>
            <h1 class="text-2xl font-bold text-slate-800 mt-4">Quét mã để thanh toán</h1>
            <p class="text-sm text-slate-500 mt-1">Dùng app ngân hàng bất kỳ để quét · Đơn {{ $order->order_code }}</p>
        </div>

        @error('payment_method')
        <div class="mt-4 bg-red-50 border border-red-300 text-red-700 rounded-xl px-4 py-3 text-sm">{{ $message }}</div>
        @enderror

        <div class="grid sm:grid-cols-[240px_1fr] gap-6 mt-6">
            <div class="text-center">
                <div class="relative border-2 border-blue-100 rounded-2xl p-2 shadow-sm">
                    <img id="qr-img" src="{{ \App\Support\PaymentMethods::vietQrUrl($order) }}" width="240" height="284"
                         alt="Mã VietQR chuyển {{ number_format($order->total, 0, ',', '.') }}đ cho đơn {{ $order->order_code }}" class="w-full object-contain transition">
                    <button type="button" id="qr-reload" hidden class="absolute inset-0 m-auto h-11 w-36 bg-blue-900 text-white font-semibold rounded-xl cursor-pointer">Tải lại mã</button>
                </div>
                <p id="qr-timer" class="text-sm text-slate-400 mt-3">&nbsp;</p>
            </div>

            <div>
                <dl class="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-3 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Số TK</dt><dd class="font-bold text-lg leading-none text-blue-900">{{ $bank['account'] }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Chủ TK</dt><dd class="font-bold text-slate-800 text-right">{{ $bank['holder'] }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Số tiền</dt><dd class="font-bold text-lg leading-none text-red-500">{{ number_format($order->total, 0, ',', '.') }}đ</dd></div>
                    <div class="flex justify-between items-center gap-4"><dt class="text-slate-500">Nội dung</dt>
                        <dd class="font-bold text-slate-800 flex items-center gap-2"><span id="qr-note">{{ $note }}</span>
                            <button type="button" id="qr-copy" class="text-xs font-medium text-indigo-600 bg-indigo-50 border border-indigo-200 rounded px-3 py-1 cursor-pointer">Chép</button></dd></div>
                </dl>
                <ol class="mt-4 space-y-3 text-slate-600">
                    @foreach (['Mở app ngân hàng → Quét QR', 'Kiểm tra thông tin, xác nhận chuyển', 'Ấn nút xác nhận bên dưới'] as $step)
                    <li class="flex items-center gap-3"><span class="shrink-0 w-7 h-7 rounded-full bg-blue-900 text-white text-sm font-bold flex items-center justify-center">{{ $loop->iteration }}</span>{{ $step }}</li>
                    @endforeach
                </ol>
            </div>
        </div>

        <p class="mt-6 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-xl p-4">⚠️ Vui lòng chuyển khoản <strong>đúng số tiền và nội dung</strong>. Đơn hàng sẽ được xác nhận sau khi cửa hàng nhận được tiền.</p>

        <form method="POST" action="{{ route('payment.qr.report', $order) }}" class="mt-5">
            @csrf
            <button class="w-full bg-blue-800 hover:bg-blue-900 text-white font-bold text-lg py-3.5 rounded-xl cursor-pointer">✓ Tôi đã chuyển khoản xong</button>
        </form>

        @if ($others)
        <details class="mt-3" @if ($errors->has('payment_method')) open @endif>
            <summary class="list-none text-center border border-slate-300 text-slate-500 hover:bg-slate-50 py-3 rounded-xl cursor-pointer">← Chọn phương thức khác</summary>
            <form method="POST" action="{{ route('payment.change', $order) }}" class="grid gap-2 mt-2">
                @csrf
                @foreach ($others as $method)
                <button name="payment_method" value="{{ $method }}" class="text-left border border-slate-200 hover:border-blue-400 rounded-xl px-4 py-3 cursor-pointer">
                    <strong class="text-slate-800">{{ \App\Support\PaymentMethods::label($method) }}</strong>
                    <small class="block text-slate-500">{{ \App\Support\PaymentMethods::hint($method) }}</small>
                </button>
                @endforeach
            </form>
        </details>
        @endif
    </div>
</div>
<script>
(() => {
    const img = document.getElementById('qr-img'), timer = document.getElementById('qr-timer'), reload = document.getElementById('qr-reload');
    // VietQR không tự hết hạn; giới hạn 5 phút để khách không quét mã của trang mở quên từ lâu (đơn có thể đã huỷ)
    const end = Date.now() + 300000;
    const tick = () => {
        const left = Math.max(0, Math.ceil((end - Date.now()) / 1000));
        timer.textContent = left ? `Mã hết hạn sau ${left}s` : 'Mã đã hết hạn';
        if (left) return;
        clearInterval(id);
        img.classList.add('blur-md', 'opacity-40');
        reload.hidden = false;
    };
    const id = setInterval(tick, 1000);
    tick();
    reload.addEventListener('click', () => location.reload());

    document.getElementById('qr-copy').addEventListener('click', async event => {
        const button = event.currentTarget, note = document.getElementById('qr-note');
        try {
            await navigator.clipboard.writeText(note.textContent);
        } catch (_) { // trang http thường bị chặn clipboard
            getSelection().selectAllChildren(note);
            document.execCommand('copy');
        }
        button.textContent = 'Đã chép';
        setTimeout(() => { button.textContent = 'Chép'; }, 1500);
    });
})();
</script>
@endsection
