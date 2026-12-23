<?php

namespace Tests\Feature\Customer;

use App\Models\Order;
use App\Models\User;
use App\Support\PaymentMethods;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Manager\CreatesBranchData;
use Tests\TestCase;

class OnlinePaymentTest extends TestCase
{
    use RefreshDatabase, CreatesBranchData;

    private const VNP_SECRET = 'vnp-secret';
    private const MOMO_SECRET = 'momo-secret';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function checkout(User $customer, string $method)
    {
        $branch = $this->makeBranch();
        $item   = $this->makeMenuItem();
        $cart   = ['branch_id' => $branch->id, 'items' => [['id' => $item->id, 'name' => $item->name, 'price' => 50000, 'quantity' => 2, 'image' => '']]];

        return $this->actingAs($customer)->withSession(['cart' => $cart])
            ->post('/checkout/store', ['type' => 'takeaway', 'payment_method' => $method]);
    }

    private function vnpayKeys(): void
    {
        config(['services.vnpay.tmn_code' => 'TESTTMN', 'services.vnpay.hash_secret' => self::VNP_SECRET]);
    }

    private function momoKeys(): void
    {
        config(['services.momo.partner_code' => 'MOMO', 'services.momo.access_key' => 'ak', 'services.momo.secret_key' => self::MOMO_SECRET]);
    }

    /** Dữ liệu VNPay trả về, ký như cổng thật */
    private function vnpayReturn(Order $order, int $amount, string $code = '00'): array
    {
        $p = ['vnp_Amount' => $amount * 100, 'vnp_ResponseCode' => $code, 'vnp_TransactionStatus' => $code,
              'vnp_TxnRef' => $order->id . 'T123', 'vnp_TmnCode' => 'TESTTMN', 'vnp_OrderInfo' => 'Thanh toan don'];
        ksort($p);
        $q = implode('&', array_map(fn ($k, $v) => urlencode($k) . '=' . urlencode((string) $v), array_keys($p), $p));

        return $p + ['vnp_SecureHash' => hash_hmac('sha512', $q, self::VNP_SECRET)];
    }

    private function momoResult(Order $order, int $amount, int $resultCode = 0): array
    {
        $d = ['partnerCode' => 'MOMO', 'orderId' => $order->id . 'T123', 'requestId' => $order->id . 'R123', 'amount' => (string) $amount,
              'orderInfo' => 'Thanh toan', 'orderType' => 'momo_wallet', 'transId' => '999', 'resultCode' => (string) $resultCode,
              'message' => 'ok', 'payType' => 'qr', 'responseTime' => '1', 'extraData' => ''];
        $keys = ['amount', 'extraData', 'message', 'orderId', 'orderInfo', 'orderType', 'partnerCode', 'payType', 'requestId', 'responseTime', 'resultCode', 'transId'];
        $raw  = 'accessKey=ak&' . implode('&', array_map(fn ($k) => $k . '=' . $d[$k], $keys));

        return $d + ['signature' => hash_hmac('sha256', $raw, self::MOMO_SECRET)];
    }

    public function test_momo_and_vnpay_hidden_without_keys_or_demo(): void
    {
        config(['services.payment_demo' => false]);
        $this->assertNotContains('momo', PaymentMethods::enabled());
        $this->assertNotContains('vnpay', PaymentMethods::enabled());

        $this->vnpayKeys();
        $this->assertContains('vnpay', PaymentMethods::enabled());
    }

    public function test_checkout_shows_four_methods_in_demo_mode(): void
    {
        config(['services.payment_demo' => true, 'services.bank.account' => '123']);
        $branch = $this->makeBranch();
        $item   = $this->makeMenuItem();
        $cart   = ['branch_id' => $branch->id, 'items' => [['id' => $item->id, 'name' => $item->name, 'price' => 50000, 'quantity' => 1, 'image' => '']]];

        $this->actingAs($this->makeUser('customer'))->withSession(['cart' => $cart])->get('/checkout')->assertOk()
            ->assertSee('value="cash"', false)->assertSee('value="bank"', false)
            ->assertSee('value="momo"', false)->assertSee('value="vnpay"', false);
    }

    public function test_demo_payment_flow(): void
    {
        config(['services.payment_demo' => true]);
        $customer = $this->makeUser('customer');

        $order = null;
        $this->checkout($customer, 'momo')->assertRedirect(route('payment.pay', $order = Order::sole()));
        $this->get(route('payment.pay', $order))->assertRedirect(route('payment.demo', $order));
        $this->get(route('payment.demo', $order))->assertOk()->assertSee('Chế độ thanh toán thử');

        // Huỷ → vẫn chưa trả, trang đơn có nút thanh toán lại
        $this->post(route('payment.demo.complete', $order), ['result' => 'cancel'])->assertSessionHasErrors('payment');
        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->get(route('order.success', $order->order_code))->assertSee('Thanh toán ngay');

        $this->post(route('payment.demo.complete', $order), ['result' => 'success'])
            ->assertRedirect(route('order.success', $order->order_code));
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->get(route('orders.show', $order))->assertSee('Đã thanh toán qua Ví MoMo');
    }

    public function test_other_customer_cannot_pay_or_demo_my_order(): void
    {
        config(['services.payment_demo' => true]);
        $this->checkout($this->makeUser('customer'), 'vnpay');
        $order = Order::sole();

        $other = $this->makeUser('customer');
        $this->actingAs($other)->get(route('payment.pay', $order))->assertNotFound();
        $this->actingAs($other)->post(route('payment.demo.complete', $order), ['result' => 'success'])->assertNotFound();
        $this->assertSame('unpaid', $order->fresh()->payment_status);
    }

    public function test_demo_disabled_when_real_keys_exist(): void
    {
        config(['services.payment_demo' => true]);
        $this->vnpayKeys();
        $this->checkout($customer = $this->makeUser('customer'), 'vnpay');
        $order = Order::sole();

        $this->post(route('payment.demo.complete', $order), ['result' => 'success'])->assertNotFound();

        $res = $this->get(route('payment.pay', $order));
        $url = $res->headers->get('Location');
        $this->assertStringStartsWith('https://sandbox.vnpayment.vn/paymentv2/vpcpay.html?', $url);
        $this->assertStringContainsString('vnp_Amount=10000000', $url);
        $this->assertStringContainsString('vnp_SecureHash=', $url);
    }

    public function test_vnpay_return_with_valid_signature_marks_paid(): void
    {
        $this->vnpayKeys();
        $this->checkout($this->makeUser('customer'), 'vnpay');
        $order = Order::sole();

        $this->get(route('payment.return', 'vnpay') . '?' . http_build_query($this->vnpayReturn($order, 100000)))
            ->assertRedirect(route('order.success', $order->order_code));
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_vnpay_rejects_tampered_signature_wrong_amount_and_failed_code(): void
    {
        $this->vnpayKeys();
        $this->checkout($this->makeUser('customer'), 'vnpay');
        $order = Order::sole();

        $tampered = $this->vnpayReturn($order, 100000);
        $tampered['vnp_Amount'] = 100; // sửa số tiền sau khi ký
        $this->get(route('payment.return', 'vnpay') . '?' . http_build_query($tampered))->assertRedirect(route('home'));

        $this->get(route('payment.return', 'vnpay') . '?' . http_build_query($this->vnpayReturn($order, 1000)))->assertSessionHasErrors('payment');
        $this->get(route('payment.return', 'vnpay') . '?' . http_build_query($this->vnpayReturn($order, 100000, '24')))->assertSessionHasErrors('payment');

        $this->getJson(route('payment.ipn', 'vnpay') . '?' . http_build_query($tampered))->assertJson(['RspCode' => '97']);
        $this->assertSame('unpaid', $order->fresh()->payment_status);
    }

    public function test_vnpay_ipn_marks_paid(): void
    {
        $this->vnpayKeys();
        $this->checkout($this->makeUser('customer'), 'vnpay');
        $order = Order::sole();
        auth()->logout();

        $this->getJson(route('payment.ipn', 'vnpay') . '?' . http_build_query($this->vnpayReturn($order, 100000)))
            ->assertJson(['RspCode' => '00']);
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_momo_creates_payment_and_ipn_marks_paid(): void
    {
        $this->momoKeys();
        Http::fake(['test-payment.momo.vn/*' => Http::response(['resultCode' => 0, 'payUrl' => 'https://test-payment.momo.vn/pay/abc'])]);
        $this->checkout($this->makeUser('customer'), 'momo');
        $order = Order::sole();

        $this->get(route('payment.pay', $order))->assertRedirect('https://test-payment.momo.vn/pay/abc');
        Http::assertSent(fn ($req) => $req['amount'] === 100000 && $req['requestType'] === 'captureWallet' && strlen($req['signature']) === 64);

        // IPN từ máy chủ MoMo: không có CSRF, không đăng nhập
        auth()->logout();
        $this->postJson(route('payment.ipn', 'momo'), $this->momoResult($order, 100000))->assertNoContent();
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_momo_gateway_error_shows_message(): void
    {
        $this->momoKeys();
        Http::fake(['test-payment.momo.vn/*' => Http::response(['resultCode' => 11, 'message' => 'Từ chối'], 200)]);
        $this->checkout($this->makeUser('customer'), 'momo');
        $order = Order::sole();

        $this->get(route('payment.pay', $order))->assertRedirect(route('order.success', $order->order_code))->assertSessionHasErrors('payment');
    }

    public function test_momo_return_rejects_bad_signature(): void
    {
        $this->momoKeys();
        Http::fake(['*' => Http::response(['resultCode' => 0, 'payUrl' => 'https://x'])]);
        $this->checkout($this->makeUser('customer'), 'momo');
        $order = Order::sole();

        $data = $this->momoResult($order, 100000);
        $data['signature'] = str_repeat('a', 64);
        $this->get(route('payment.return', 'momo') . '?' . http_build_query($data))->assertRedirect(route('home'));
        $this->assertSame('unpaid', $order->fresh()->payment_status);
    }
}
