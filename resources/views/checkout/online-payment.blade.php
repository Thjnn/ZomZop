{{-- Trạng thái trả tiền MoMo / VNPay. Dùng ở trang đặt hàng thành công + trang theo dõi đơn --}}
@if (in_array($order->payment_method, \App\Services\PaymentGateway::ONLINE, true))
<section class="bg-white rounded-3xl border border-slate-100 shadow-sm p-6 text-left space-y-3">
    @error('payment')
    <div class="bg-red-50 border border-red-300 text-red-700 rounded-xl px-4 py-3 text-sm">{{ $message }}</div>
    @enderror
    @if ($order->isPaid())
        <p class="text-green-700 font-semibold">✓ Đã thanh toán qua {{ \App\Support\PaymentMethods::label($order->payment_method) }}.</p>
    @elseif ($order->status === 'cancelled')
        <p class="text-slate-500 text-sm">Đơn đã huỷ, không cần thanh toán.</p>
    @elseif ($order->payment_reported_at)
        <p class="text-sm text-amber-700 bg-amber-50 rounded-xl p-3">Bạn đã báo chuyển khoản lúc {{ $order->payment_reported_at->format('H:i d/m/Y') }}. Đơn sẽ chuyển sang "Đã thanh toán" khi cửa hàng xác nhận nhận được tiền.</p>
    @else
        <p class="text-sm text-slate-600">Đơn đang <strong>chờ thanh toán</strong> qua {{ \App\Support\PaymentMethods::label($order->payment_method) }}.</p>
        <a href="{{ route('payment.pay', $order) }}"
           class="block text-center {{ $order->payment_method === 'momo' ? 'bg-pink-600 hover:bg-pink-700' : 'bg-blue-700 hover:bg-blue-800' }} text-white font-semibold py-3 rounded-xl transition">
            Thanh toán ngay · {{ number_format($order->total, 0, ',', '.') }}đ
        </a>
    @endif
</section>
@endif
