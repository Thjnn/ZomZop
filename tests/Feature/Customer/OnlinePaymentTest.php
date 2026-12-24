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

    private function bankAccount(): void
    {
        config(['services.bank' => ['id' => 'bidv', 'name' => 'BIDV', 'account' => '0123456789', 'holder' => 'ZOMZOP']]);
    }

    public function test_momo_and_vnpay_hidden_without_keys_or_bank_account(): void
    {
        $this->assertNotContains('momo', PaymentMethods::enabled());
        $this->assertNotContains('vnpay', PaymentMethods::enabled());

        $this->vnpayKeys();
        $this->assertContains('vnpay', PaymentMethods::enabled());
    }

    public function test_checkout_shows_every_configured_method(): void
    {
        $this->momoKeys();
        $this->bankAccount();
        $branch = $this->makeBranch();
        $item   = $this->makeMenuItem();
        $cart   = ['branch_id' => $branch->id, 'items' => [['id' => $item->id, 'name' => $item->name, 'price' => 50000, 'quantity' => 1, 'image' => '']]];

        $this->actingAs($this->makeUser('customer'))->withSession(['cart' => $cart])->get('/checkout')->assertOk()
            ->assertSee('value="cash"', false)->assertSee('value="bank"', false)
            ->assertSee('value="momo"', false)->assertSee('value="vnpay"', false);
    }

    public function test_vnpay_qr_flow_waits_for_manager_confirmation(): void
    {
        $this->bankAccount();
        $this->checkout($this->makeUser('customer'), 'vnpay')->assertRedirect(route('payment.pay', $order = Order::sole()));
        $this->get(route('payment.pay', $order))->assertRedirect(route('payment.qr', $order));
        $this->get(route('payment.qr', $order))->assertOk()
            ->assertSee('Quét mã để thanh toán')->assertSee('0123456789')->assertSee('100.000đ')
            ->assertSee(PaymentMethods::transferNote($order))->assertSee('img.vietqr.io/image/bidv-0123456789', false);

        // Khách báo đã chuyển → vẫn CHƯA trả cho tới khi quản lý xác nhận
        $this->post(route('payment.qr.report', $order))->assertRedirect(route('order.success', $order->order_code));
        $this->assertNotNull($order->fresh()->payment_reported_at);
        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->get(route('order.success', $order->order_code))->assertSee('Bạn đã báo chuyển khoản')->assertDontSee('Thanh toán ngay');

        $manager = $this->makeUser('manager', $order->branch);
        $this->actingAs($manager)->get(route('manager.orders.show', $order))->assertSee('Khách báo đã chuyển');
        $this->actingAs($manager)->patch(route('manager.orders.paid', $order))->assertSessionHasNoErrors();
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_qr_order_can_switch_method_until_reported(): void
    {
        $this->bankAccount();
        $this->checkout($this->makeUser('customer'), 'vnpay');
        $order = Order::sole();

        $this->post(route('payment.change', $order), ['payment_method' => 'momo'])->assertSessionHasErrors('payment_method'); // chưa có khoá
        $this->post(route('payment.change', $order), ['payment_method' => 'cash'])->assertRedirect(route('order.success', $order->order_code));
        $this->assertSame('cash', $order->fresh()->payment_method);

        $order->refresh()->update(['payment_method' => 'vnpay', 'payment_reported_at' => now()]);
        $this->post(route('payment.change', $order), ['payment_method' => 'cash'])->assertSessionHas('error');
        $this->assertSame('vnpay', $order->fresh()->payment_method);
    }

    public function test_momo_order_cannot_switch_method(): void
    {
        $this->momoKeys();
        $this->checkout($this->makeUser('customer'), 'momo');
        $order = Order::sole();

        // Giao dịch MoMo có thể đã mở: đổi sang tiền mặt thì tiền MoMo về sau sẽ không ghi nhận được
        $this->post(route('payment.change', $order), ['payment_method' => 'cash'])->assertSessionHas('error');
        $this->assertSame('momo', $order->fresh()->payment_method);
    }

    public function test_momo_on_phone_opens_app(): void
    {
        $this->momoKeys();
        Http::fake(['test-payment.momo.vn/*' => Http::response(['resultCode' => 0, 'payUrl' => 'https://test-payment.momo.vn/pay/abc', 'deeplink' => 'momo://app?action=payWithApp&sid=XYZ'])]);
        $this->checkout($this->makeUser('customer'), 'momo');
        $order = Order::sole();

        $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Mobile')->get(route('payment.pay', $order))->assertOk()
            ->assertSee('momo://app?action=payWithApp&amp;sid=XYZ', false)->assertSee('https://test-payment.momo.vn/pay/abc', false);
        $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0)')->get(route('payment.pay', $order))
            ->assertRedirect('https://test-payment.momo.vn/pay/abc');
    }

    public function test_other_customer_cannot_touch_my_order(): void
    {
        $this->bankAccount();
        $this->checkout($this->makeUser('customer'), 'vnpay');
        $order = Order::sole();

        $this->actingAs($this->makeUser('customer'));
        $this->get(route('payment.pay', $order))->assertNotFound();
        $this->get(route('payment.qr', $order))->assertNotFound();
        $this->post(route('payment.qr.report', $order))->assertNotFound();
        $this->post(route('payment.change', $order), ['payment_method' => 'cash'])->assertNotFound();
        $this->assertNull($order->fresh()->payment_reported_at);
    }

    public function test_vnpay_uses_real_gateway_when_keys_exist(): void
    {
        $this->bankAccount();
        $this->vnpayKeys();
        $this->checkout($customer = $this->makeUser('customer'), 'vnpay');
        $order = Order::sole();

        $this->post(route('payment.qr.report', $order))->assertSessionHas('error');
        $this->assertNull($order->fresh()->payment_reported_at);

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
