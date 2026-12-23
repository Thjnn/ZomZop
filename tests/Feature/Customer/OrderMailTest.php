<?php

namespace Tests\Feature\Customer;

use App\Mail\OrderMail;
use App\Models\Order;
use App\Services\OrderStatusService;
use App\Support\OrderMails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Manager\CreatesBranchData;
use Tests\TestCase;

class OrderMailTest extends TestCase
{
    use RefreshDatabase, CreatesBranchData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
    }

    public function test_placing_order_queues_confirmation_mail(): void
    {
        $branch   = $this->makeBranch();
        $item     = $this->makeMenuItem();
        $customer = $this->makeUser('customer');
        $cart     = ['branch_id' => $branch->id, 'items' => [['id' => $item->id, 'name' => $item->name, 'price' => 50000, 'quantity' => 2, 'image' => '']]];

        $this->actingAs($customer)->withSession(['cart' => $cart])
            ->post('/checkout/store', ['type' => 'takeaway', 'payment_method' => 'cash']);

        $order = Order::sole();
        Mail::assertQueued(OrderMail::class, fn ($m) => $m->hasTo($customer->email) && $m->kind === 'placed' && $m->order->is($order));
    }

    public function test_status_change_queues_mail_with_status_at_that_time(): void
    {
        $branch = $this->makeBranch();
        $order  = $this->makeOrder($branch);

        app(OrderStatusService::class)->transition($order, 'confirmed', $this->makeUser('manager', $branch));

        Mail::assertQueued(OrderMail::class, fn ($m) => $m->kind === 'status' && $m->status === 'confirmed'
            && $m->hasTo($order->user->email));
    }

    public function test_manager_confirming_bank_transfer_queues_paid_mail_once(): void
    {
        $branch  = $this->makeBranch();
        $manager = $this->makeUser('manager', $branch);
        $order   = $this->makeOrder($branch, ['payment_method' => 'bank']);

        $this->actingAs($manager)->patch(route('manager.orders.paid', $order));
        $this->actingAs($manager)->patch(route('manager.orders.paid', $order));

        Mail::assertQueued(OrderMail::class, 1);
        Mail::assertQueued(OrderMail::class, fn ($m) => $m->kind === 'paid');
        $this->assertNotNull($order->fresh()->paid_at);
    }

    public function test_online_payment_queues_paid_mail(): void
    {
        config(['services.payment_demo' => true]);
        $order = $this->makeOrder($this->makeBranch(), ['payment_method' => 'momo']);

        $this->actingAs($order->user)->post(route('payment.demo.complete', $order), ['result' => 'success']);

        Mail::assertQueued(OrderMail::class, fn ($m) => $m->kind === 'paid');
    }

    public function test_no_mail_for_pos_or_unverified_or_staff(): void
    {
        $branch = $this->makeBranch();
        $staff  = $this->makeUser('staff', $branch);
        OrderMails::send($this->makeOrder($branch, ['channel' => 'pos', 'user_id' => $staff->id]), 'placed');

        $unverified = $this->makeUser('customer');
        $unverified->forceFill(['email_verified_at' => null])->save();
        OrderMails::send($this->makeOrder($branch, ['user_id' => $unverified->id]), 'placed');

        Mail::assertNothingQueued();
    }

    public function test_mail_renders_items_total_and_link(): void
    {
        config(['app.url' => 'https://zomzop.example']);
        $order = $this->makeOrder($this->makeBranch(), ['status' => 'ready']);
        $order->items()->create(['menu_item_id' => $this->makeMenuItem()->id, 'name_snapshot' => 'Burger Bò', 'price_snapshot' => 50000, 'quantity' => 2, 'subtotal' => 100000, 'toppings' => []]);

        $mail = new OrderMail($order->fresh(), 'status');
        $mail->assertHasSubject("Đơn {$order->order_code}: Sẵn sàng");
        $mail->assertSeeInHtml('2 × Burger Bò');
        $mail->assertSeeInHtml('100.000đ');
        $mail->assertSeeInHtml('Mã nhận món: A01');
        $mail->assertSeeInHtml("https://zomzop.example/orders/{$order->id}");
    }
}
