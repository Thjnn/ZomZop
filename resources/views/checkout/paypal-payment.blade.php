{{-- Nút thanh toán PayPal cho đơn chọn PayPal nhưng chưa trả. Dùng ở trang đặt hàng thành công + trang theo dõi đơn --}}
@if ($order->payment_method === 'paypal' && !$order->isPaid() && $order->status !== 'cancelled' && \App\Services\PayPal::configured())
<section class="bg-white rounded-3xl border border-slate-100 shadow-sm p-6 text-left">
    <h2 class="font-bold text-slate-800 text-lg text-center">Thanh toán bằng PayPal</h2>
    <p class="text-sm text-slate-500 text-center mt-1">
        Đơn {{ $order->order_code }} · {{ number_format($order->total, 0, ',', '.') }}đ
        (≈ ${{ \App\Services\PayPal::usd((int) $order->total) }})
    </p>
    <a href="{{ route('paypal.start', $order->order_code) }}"
       class="mt-4 flex items-center justify-center gap-2 bg-[#ffc439] hover:bg-[#f4b400] text-slate-900 font-bold px-6 py-3 rounded-full transition">
        Thanh toán với PayPal
    </a>
    <p class="text-xs text-slate-400 text-center mt-3">Bạn sẽ được chuyển sang trang PayPal rồi quay lại đây sau khi thanh toán.</p>
</section>
@endif
