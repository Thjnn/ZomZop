<?php

namespace Tests\Feature\Customer;

use App\Models\Order;
use App\Support\PaymentMethods;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Manager\CreatesBranchData;
use Tests\TestCase;

class PayPalCheckoutTest extends TestCase
{
    use CreatesBranchData, RefreshDatabase;

    private const API = 'https://api-m.sandbox.paypal.com';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config([
            'services.paypal.client_id' => 'test-client',
            'services.paypal.secret' => 'test-secret',
            'services.paypal.mode' => 'sandbox',
            'services.paypal.vnd_per_usd' => 25000,
        ]);
    }

    private function cart(): array
    {
        $branch = $this->makeBranch();
        $item = $this->makeMenuItem();

        return ['branch_id' => $branch->id, 'items' => [['id' => $item->id, 'name' => $item->name, 'price' => 50000, 'quantity' => 1, 'image' => '/images/test.jpg']]];
    }

    private function paypalOrder(int $total = 100000): Order
    {
        return $this->makeOrder($this->makeBranch(), [
            'user_id' => $this->makeUser('customer')->id,
            'payment_method' => 'paypal',
            'payment_ref' => 'PP-ORDER-1',
            'subtotal' => $total,
            'total' => $total,
        ]);
    }

    /** Giả lập API PayPal: token, tạo order, capture (mặc định thu đủ 4.00 USD cho đơn 100.000đ) */
    private function fakePayPal(?array $capture = null): void
    {
        Http::fake([
            self::API.'/v2/checkout/orders/*/capture' => Http::response($capture ?? [
                'status' => 'COMPLETED',
                'purchase_units' => [[
                    'payments' => ['captures' => [[
                        'id' => 'CAP-1',
                        'status' => 'COMPLETED',
                        'amount' => ['currency_code' => 'USD', 'value' => '4.00'],
                    ]]],
                ]],
            ]),
            self::API.'/v2/checkout/orders' => Http::response([
                'id' => 'PP-ORDER-NEW',
                'links' => [['rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=PP-ORDER-NEW']],
            ], 201),
            self::API.'/v1/oauth2/token' => Http::response(['access_token' => 'access-token']),
        ]);
    }

    public function test_paypal_is_enabled_only_when_configured(): void
    {
        $this->assertContains('paypal', PaymentMethods::enabled());

        config(['services.paypal.client_id' => null]);
        $this->assertNotContains('paypal', PaymentMethods::enabled());
    }

    public function test_checkout_shows_paypal_option(): void
    {
        $this->actingAs($this->makeUser('customer'))->withSession(['cart' => $this->cart()])
            ->get('/checkout')->assertOk()
            ->assertSee('PayPal')->assertSee('value="paypal"', false);
    }

    public function test_placing_a_paypal_order_redirects_to_payment_start(): void
    {
        $this->actingAs($this->makeUser('customer'))->withSession(['cart' => $this->cart()])
            ->post('/checkout/store', ['type' => 'takeaway', 'payment_method' => 'paypal'])
            ->assertRedirect(route('paypal.start', Order::sole()->order_code));

        $this->assertSame('paypal', Order::sole()->payment_method);
    }

    public function test_start_creates_paypal_order_and_redirects_to_approval(): void
    {
        $this->fakePayPal();
        $order = $this->paypalOrder();
        $order->update(['payment_ref' => null]); // đơn vừa đặt, chưa có giao dịch PayPal

        $this->actingAs($order->user)->get(route('paypal.start', $order->order_code))
            ->assertRedirect('https://www.sandbox.paypal.com/checkoutnow?token=PP-ORDER-NEW');

        $this->assertSame('PP-ORDER-NEW', $order->fresh()->payment_ref);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v2/checkout/orders')
            && $request['purchase_units'][0]['amount'] === ['currency_code' => 'USD', 'value' => '4.00']);
    }

    public function test_cannot_start_payment_for_another_users_order(): void
    {
        Http::fake();
        $order = $this->paypalOrder();

        $this->actingAs($this->makeUser('customer'))->get(route('paypal.start', $order->order_code))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_return_captures_payment_and_marks_order_paid(): void
    {
        $this->fakePayPal();
        $order = $this->paypalOrder();

        $this->actingAs($order->user)
            ->get(route('paypal.return', ['orderCode' => $order->order_code, 'token' => 'PP-ORDER-1']))
            ->assertRedirect(route('order.success', $order->order_code))
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertNotNull($order->paid_at);
    }

    public function test_return_with_token_not_created_for_the_order_is_rejected(): void
    {
        Http::fake();
        $order = $this->paypalOrder();

        $this->actingAs($order->user)
            ->get(route('paypal.return', ['orderCode' => $order->order_code, 'token' => 'FAKE-TOKEN']))
            ->assertSessionHas('error');

        $this->assertSame('unpaid', $order->fresh()->payment_status);
        Http::assertNothingSent();
    }

    public function test_wrong_captured_amount_does_not_mark_order_paid(): void
    {
        $this->fakePayPal([
            'status' => 'COMPLETED',
            'purchase_units' => [[
                'payments' => ['captures' => [[
                    'id' => 'CAP-2',
                    'status' => 'COMPLETED',
                    'amount' => ['currency_code' => 'USD', 'value' => '99.00'],
                ]]],
            ]],
        ]);
        $order = $this->paypalOrder();

        $this->actingAs($order->user)
            ->get(route('paypal.return', ['orderCode' => $order->order_code, 'token' => 'PP-ORDER-1']))
            ->assertSessionHas('error');

        $this->assertSame('unpaid', $order->fresh()->payment_status);
    }

    public function test_start_captures_previously_approved_transaction_instead_of_charging_again(): void
    {
        $this->fakePayPal(); // giao dịch cũ PP-ORDER-1 đã được khách duyệt → capture thành công
        $order = $this->paypalOrder();

        $this->actingAs($order->user)->get(route('paypal.start', $order->order_code))
            ->assertRedirect(route('order.success', $order->order_code));

        $this->assertTrue($order->fresh()->isPaid());
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/v2/checkout/orders'));
    }

    public function test_start_does_not_create_new_transaction_while_previous_is_pending(): void
    {
        $this->fakePayPal(['status' => 'COMPLETED', 'purchase_units' => [['payments' => ['captures' => [['id' => 'CAP-1', 'status' => 'PENDING']]]]]]);
        $order = $this->paypalOrder();

        $this->actingAs($order->user)->get(route('paypal.start', $order->order_code))
            ->assertRedirect(route('order.success', $order->order_code))->assertSessionHas('error');

        $this->assertSame('PP-ORDER-1', $order->fresh()->payment_ref);
        $this->assertFalse($order->fresh()->isPaid());
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/v2/checkout/orders'));
    }

    public function test_cash_order_cannot_be_switched_to_paypal(): void
    {
        Http::fake();
        $order = $this->paypalOrder();
        $order->update(['payment_method' => 'cash', 'payment_ref' => null]);

        $this->actingAs($order->user)->get(route('paypal.start', $order->order_code))->assertNotFound();
        $this->assertSame('cash', $order->fresh()->payment_method);
        Http::assertNothingSent();
    }

    public function test_cancelled_order_is_not_captured(): void
    {
        $this->fakePayPal();
        $order = $this->paypalOrder();
        $order->update(['status' => 'cancelled']);

        $this->actingAs($order->user)->get(route('paypal.return', [$order->order_code, 'token' => 'PP-ORDER-1']))
            ->assertSessionHas('error');
        $this->assertFalse($order->fresh()->isPaid());
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/capture'));
    }

    public function test_start_replaces_transaction_only_when_paypal_confirms_not_approved(): void
    {
        $this->fakePayPal(['name' => 'UNPROCESSABLE_ENTITY', 'details' => [['issue' => 'ORDER_NOT_APPROVED']]]);
        $order = $this->paypalOrder();

        $this->actingAs($order->user)->get(route('paypal.start', $order->order_code))
            ->assertRedirect('https://www.sandbox.paypal.com/checkoutnow?token=PP-ORDER-NEW');
        $this->assertSame('PP-ORDER-NEW', $order->fresh()->payment_ref);
    }

    public function test_start_fails_closed_on_unknown_capture_result(): void
    {
        // Lỗi máy chủ PayPal / số tiền lệch: không biết đã thu chưa → không tạo giao dịch mới
        foreach ([['name' => 'INTERNAL_SERVER_ERROR'], ['status' => 'COMPLETED', 'purchase_units' => [['payments' => ['captures' => [['id' => 'C', 'status' => 'COMPLETED', 'amount' => ['currency_code' => 'USD', 'value' => '1.00']]]]]]]] as $body) {
            Http::swap(new \Illuminate\Http\Client\Factory());
            $this->fakePayPal($body);
            $order = $this->paypalOrder();

            $this->actingAs($order->user)->get(route('paypal.start', $order->order_code))
                ->assertRedirect(route('order.success', $order->order_code))->assertSessionHas('error');
            $this->assertSame('PP-ORDER-1', $order->fresh()->payment_ref);
            $this->assertFalse($order->fresh()->isPaid());
            Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/v2/checkout/orders'));
        }
    }
}
