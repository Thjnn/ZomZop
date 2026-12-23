@php $money = fn ($v) => number_format((float) $v, 0, ',', '.') . 'đ'; @endphp
<div style="font-family:Arial,sans-serif;font-size:15px;color:#1f2937;line-height:1.6;max-width:560px">
    <p>Xin chào {{ $order->user->name }},</p>

    @if ($kind === 'placed')
        <p>ZomZop đã nhận đơn <strong>{{ $order->order_code }}</strong> tại {{ $order->branch->name }}. Cửa hàng sẽ xác nhận trong ít phút.</p>
    @elseif ($kind === 'paid')
        <p>Đơn <strong>{{ $order->order_code }}</strong> đã được thanh toán thành công qua <strong>{{ $paymentLabel }}</strong>.</p>
    @else
        <p>Đơn <strong>{{ $order->order_code }}</strong> vừa chuyển sang trạng thái <strong style="color:#ef4444">{{ $statusLabel }}</strong>.</p>
        @if ($status === 'ready')
            <p>{{ $order->isTakeaway() ? 'Món đã sẵn sàng, bạn ghé cửa hàng nhận nhé. Mã nhận món: ' . $order->pickup_code : 'Món đã sẵn sàng và sắp được giao tới bạn.' }}</p>
        @elseif ($status === 'cancelled')
            <p>Nếu bạn đã thanh toán online, cửa hàng sẽ liên hệ để hoàn tiền.</p>
        @elseif ($status === 'completed')
            <p>Cảm ơn bạn đã đặt món tại ZomZop! Bạn có thể đánh giá món trong trang đơn hàng.</p>
        @endif
    @endif

    <table style="width:100%;border-collapse:collapse;margin:16px 0;font-size:14px">
        @foreach ($order->items as $line)
        <tr>
            <td style="padding:6px 0;border-bottom:1px solid #f1f5f9">{{ $line->quantity }} × {{ $line->name_snapshot }}</td>
            <td style="padding:6px 0;border-bottom:1px solid #f1f5f9;text-align:right">{{ $money($line->subtotal) }}</td>
        </tr>
        @endforeach
        @if ($order->shipping_fee > 0)
        <tr><td style="padding:6px 0">Phí giao</td><td style="padding:6px 0;text-align:right">{{ $money($order->shipping_fee) }}</td></tr>
        @endif
        @if ($order->discount > 0)
        <tr><td style="padding:6px 0">Giảm giá</td><td style="padding:6px 0;text-align:right">-{{ $money($order->discount) }}</td></tr>
        @endif
        <tr>
            <td style="padding:8px 0;font-weight:bold">Tổng cộng</td>
            <td style="padding:8px 0;text-align:right;font-weight:bold;color:#ef4444">{{ $money($order->total) }}</td>
        </tr>
    </table>
    <p style="font-size:14px">
        {{ $order->isTakeaway() ? 'Mang đi · Mã nhận món: ' . $order->pickup_code : 'Giao tới: ' . $order->delivery_address }}<br>
        Thanh toán: {{ $paymentLabel }} · {{ $order->isPaid() ? 'Đã thanh toán' : 'Chưa thanh toán' }}
    </p>

    <p style="margin:24px 0">
        <a href="{{ $url }}" style="background:#ef4444;color:#fff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:bold">Xem đơn hàng</a>
    </p>
    <p style="font-size:13px;color:#6b7280">Thư được gửi tự động từ ZomZop, vui lòng không trả lời thư này.</p>
</div>
