<?php

namespace App\Mail;

use App\Models\Order;
use App\Services\OrderStatusService;
use App\Support\PaymentMethods;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Thư về đơn hàng gửi cho khách: đặt hàng thành công / đổi trạng thái / đã thanh toán.
 * Đi qua queue (cần queue:work) và chỉ đẩy sau khi transaction lưu đơn đã commit.
 */
class OrderMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public const KINDS = ['placed', 'status', 'paid'];

    /** Trạng thái lúc phát sinh thư (thư xử lý muộn thì đơn có thể đã đổi tiếp) */
    public string $status;

    public function __construct(public Order $order, public string $kind)
    {
        $this->status = $order->status;
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        $code = $this->order->order_code;

        return new Envelope(subject: match ($this->kind) {
            'placed' => "ZomZop đã nhận đơn {$code}",
            'paid'   => "Đơn {$code} đã thanh toán thành công",
            default  => "Đơn {$code}: " . (OrderStatusService::LABELS[$this->status] ?? $this->status),
        });
    }

    public function content(): Content
    {
        $this->order->loadMissing(['items', 'branch', 'user']);

        return new Content(view: 'emails.order', with: [
            'order'        => $this->order,
            'kind'         => $this->kind,
            'status'       => $this->status,
            'statusLabel'  => OrderStatusService::LABELS[$this->status] ?? $this->status,
            'paymentLabel' => PaymentMethods::label($this->order->payment_method),
            'url'          => rtrim(config('app.url'), '/') . route('orders.show', $this->order, false),
        ]);
    }
}
