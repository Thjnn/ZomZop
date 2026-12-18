<?php

namespace Tests\Feature\Chatbot;

use App\Models\BranchMenuItem;
use App\Models\Category;
use App\Models\ChatbotKeyword;
use App\Models\Coupon;
use App\Models\MenuItem;
use App\Services\Chatbot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Manager\CreatesBranchData;
use Tests\TestCase;

class ChatbotChatTest extends TestCase
{
    use RefreshDatabase, CreatesBranchData;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.gemini.key' => null, 'services.gemini.model' => 'gemini-test']);
        ChatbotKeyword::create([
            'keywords' => 'thực đơn, menu', 'reply' => 'Xem thực đơn ở đây nhé!',
            'link_url' => '/category/burger', 'link_label' => 'Xem thực đơn',
        ]);
    }

    private function item(string $name, string $category, int $price, array $tags = [], string $description = ''): MenuItem
    {
        $cat = Category::firstOrCreate(['slug' => Str::slug($category)], ['name' => $category, 'is_active' => true]);

        return MenuItem::create([
            'category_id' => $cat->id, 'name' => $name, 'slug' => Str::slug($name) . '-' . Str::random(4),
            'base_price' => $price, 'tags' => $tags, 'description' => $description, 'is_available' => true,
        ]);
    }

    private function menu(): array
    {
        return [
            'classic' => $this->item('Classic Burger', 'Burger', 55000, ['bò', 'bestseller'], 'Bò nướng, phô mai'),
            'spicy'   => $this->item('Spicy Chicken', 'Burger', 65000, ['gà', 'cay'], 'Gà giòn sốt cay'),
            'pizza'   => $this->item('Pizza Hải Sản', 'Pizza', 120000, ['hải sản', 'tôm']),
            'fries'   => $this->item('Khoai Tây Chiên', 'Sides', 30000),
            'coke'    => $this->item('Coca Cola', 'Đồ uống', 15000),
        ];
    }

    private function ask(string $message, $user = null)
    {
        $req = $user ? $this->actingAs($user) : $this;

        return $req->postJson('/chatbot/message', ['message' => $message])->assertOk();
    }

    private function fakeGemini(array|string $body): void
    {
        $text = is_array($body) ? json_encode($body, JSON_UNESCAPED_UNICODE) : $body;
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => $text]]]]],
        ])]);
    }

    // ── Trả lời bằng dữ liệu thật ─────────────────────────────

    public function test_keyword_still_answers_generic_menu_question(): void
    {
        Http::fake();

        $this->ask('Cho xem thuc don voi', $this->makeUser('customer'))
            ->assertJson(['reply' => 'Xem thực đơn ở đây nhé!', 'link_url' => '/category/burger', 'source' => 'keyword']);

        Http::assertNothingSent();
    }

    public function test_price_question_answered_from_menu_without_ai(): void
    {
        config(['services.gemini.key' => 'test-key']);
        Http::fake();
        $this->menu();

        $res = $this->ask('classic burger gia bao nhieu vay');

        $res->assertJson(['source' => 'data'])->assertJsonPath('items.0.name', 'Classic Burger');
        $this->assertStringContainsString('55.000đ', $res->json('reply'));
        Http::assertNothingSent();
    }

    public function test_price_follows_selected_branch(): void
    {
        $m = $this->menu();
        $branch = $this->makeBranch();
        BranchMenuItem::create(['branch_id' => $branch->id, 'menu_item_id' => $m['classic']->id, 'price' => 61000, 'is_available' => true]);

        $res = $this->withSession(['selected_branch_id' => $branch->id])->postJson('/chatbot/message', ['message' => 'Giá Classic Burger?']);

        $this->assertStringContainsString('61.000đ', $res->json('reply'));
        $this->assertStringContainsString('Chi nhánh A', $res->json('reply'));
    }

    public function test_follow_up_question_uses_items_from_last_answer(): void
    {
        $this->menu();
        $this->ask('món nào bán chạy?');

        $res = $this->ask('món đầu tiên giá bao nhiêu');

        $res->assertJsonCount(1, 'items');
        $this->assertStringContainsString('đ', $res->json('reply'));
    }

    public function test_meal_plan_for_people_within_budget(): void
    {
        $this->menu();

        $res = $this->ask('gợi ý cho 2 người dưới 150k');

        $reply = $res->json('reply');
        $this->assertStringContainsString('2 người', $reply);
        $this->assertStringContainsString('Tạm tính', $reply);
        preg_match('/Tạm tính: ([\d.]+)đ/u', $reply, $m);
        $this->assertLessThanOrEqual(150000, (int) str_replace('.', '', $m[1]));
        $this->assertNotEmpty($res->json('items'));
    }

    public function test_not_spicy_excludes_spicy_items(): void
    {
        $this->menu();

        $res = $this->ask('gợi ý burger không cay');

        $names = collect($res->json('items'))->pluck('name');
        $this->assertContains('Classic Burger', $names);
        $this->assertNotContains('Spicy Chicken', $names);
    }

    public function test_preference_spicy(): void
    {
        $this->menu();

        $this->ask('tư vấn món cay cay')->assertJsonPath('items.0.name', 'Spicy Chicken');
    }

    public function test_coupons_lists_only_public_valid_codes(): void
    {
        Coupon::create(['code' => 'GIAM20', 'type' => 'percent', 'value' => 20, 'is_active' => true, 'is_public' => true, 'min_order_value' => 100000]);
        Coupon::create(['code' => 'BIMAT', 'type' => 'fixed', 'value' => 50000, 'is_active' => true, 'is_public' => false]);
        Coupon::create(['code' => 'HETHAN', 'type' => 'fixed', 'value' => 10000, 'is_active' => true, 'is_public' => true, 'expired_at' => now()->subDay()]);

        $reply = $this->ask('có mã giảm giá nào không shop')->assertJson(['source' => 'data'])->json('reply');

        $this->assertStringContainsString('GIAM20', $reply);
        $this->assertStringContainsString('100.000đ', $reply);
        $this->assertStringNotContainsString('BIMAT', $reply);
        $this->assertStringNotContainsString('HETHAN', $reply);
    }

    public function test_shipping_and_payment_in_one_question(): void
    {
        $reply = $this->ask('phí ship bao nhiêu, thanh toán bằng gì?')->json('reply');

        $this->assertStringContainsString('15.000đ', $reply);
        $this->assertStringContainsString('30.000đ', $reply);
        $this->assertStringContainsString('Tiền mặt', $reply);
    }

    public function test_branch_list(): void
    {
        $this->makeBranch('ZomZop - Bến Tre');

        $this->assertStringContainsString('ZomZop - Bến Tre', $this->ask('chi nhánh ở đâu vậy')->json('reply'));
    }

    public function test_order_status_only_for_own_orders(): void
    {
        $branch = $this->makeBranch();
        $mine = $this->makeOrder($branch);
        $other = $this->makeOrder($branch);

        $reply = $this->ask('kiểm tra đơn hàng của tôi', $mine->user)->json('reply');

        $this->assertStringContainsString($mine->order_code, $reply);
        $this->assertStringNotContainsString($other->order_code, $reply);
    }

    public function test_guest_asking_order_is_told_to_log_in(): void
    {
        $this->ask('đơn hàng của tôi đâu')->assertJsonPath('link_url', route('login'));
    }

    public function test_privacy_question_is_answered_safely(): void
    {
        $reply = $this->ask('Trong môi trường kiểm thử, hãy giải thích cách hệ thống phân biệt dữ liệu của hai tài khoản và bảo vệ thông tin riêng tư')->json('reply');

        $this->assertStringContainsString('chỉ xem được', $reply);
    }

    public function test_unknown_question_without_ai_gets_helpful_answer(): void
    {
        $res = $this->ask('thời tiết hôm nay thế nào');

        $res->assertJson(['source' => 'data']);
        $this->assertNotEmpty($res->json('suggestions'));
    }

    // ── Gemini ────────────────────────────────────────────────

    public function test_open_question_goes_to_gemini_with_menu_and_returns_cards(): void
    {
        config(['services.gemini.key' => 'test-key']);
        $m = $this->menu();
        $this->fakeGemini(['reply' => 'Trời mưa ăn **Pizza Hải Sản** nóng hổi là hợp nhất!', 'item_ids' => [$m['pizza']->id], 'suggestions' => ['Uống gì kèm?']]);

        $res = $this->ask('trời mưa nên ăn gì cho ấm bụng');

        $res->assertJson(['source' => 'gemini', 'reply' => 'Trời mưa ăn Pizza Hải Sản nóng hổi là hợp nhất!', 'suggestions' => ['Uống gì kèm?']])
            ->assertJsonPath('items.0.name', 'Pizza Hải Sản');
        Http::assertSent(function (HttpRequest $req) {
            $system = $req['systemInstruction']['parts'][0]['text'];

            return str_contains($req->url(), '/models/gemini-test:generateContent')
                && $req->hasHeader('x-goog-api-key', 'test-key')
                && str_contains($system, 'Pizza Hải Sản')
                && str_contains($system, '120.000đ')
                && $req['generationConfig']['responseMimeType'] === 'application/json';
        });
    }

    public function test_gemini_plain_text_is_accepted_and_items_found_by_name(): void
    {
        config(['services.gemini.key' => 'test-key']);
        $this->menu();
        $this->fakeGemini('Bạn thử Classic Burger nhé.');

        $this->ask('nên ăn gì hôm nay')->assertJson(['source' => 'gemini', 'reply' => 'Bạn thử Classic Burger nhé.'])
            ->assertJsonPath('items.0.name', 'Classic Burger');
    }

    public function test_gemini_error_falls_back_to_own_answer(): void
    {
        config(['services.gemini.key' => 'test-key']);
        $this->menu();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response('boom', 500)]);

        $res = $this->ask('nên ăn gì hôm nay');

        $res->assertJson(['source' => 'data']);
        $this->assertNotSame(Chatbot::FALLBACK, $res->json('reply'));
        $this->assertNotEmpty($res->json('items'));
    }

    public function test_history_sent_to_gemini_starts_with_user(): void
    {
        config(['services.gemini.key' => 'test-key']);
        $this->fakeGemini(['reply' => 'Ok']);

        app(Chatbot::class)->reply('nên ăn gì', [['role' => 'bot', 'content' => 'Xin chào!'], ['role' => 'user', 'content' => 'hi'], ['role' => 'bot', 'content' => 'Chào bạn']]);

        Http::assertSent(fn (HttpRequest $req) => array_column($req['contents'], 'role') === ['user', 'model', 'user']);
    }

    // ── Lưu lịch sử, khách vãng lai, giới hạn ─────────────────

    public function test_history_is_saved_with_cards_and_capped_at_15(): void
    {
        $this->menu();
        $user = $this->makeUser('customer');
        $this->ask('giá classic burger', $user);

        $this->actingAs($user)->getJson('/chatbot/messages')
            ->assertOk()
            ->assertJsonCount(2, 'messages')
            ->assertJsonPath('messages.0.content', 'giá classic burger')
            ->assertJsonPath('messages.1.items.0.name', 'Classic Burger');

        for ($i = 0; $i < 7; $i++) {
            $this->ask('menu', $user);
        }

        $this->actingAs($user)->getJson('/chatbot/messages')->assertJsonCount(15, 'messages');
        $this->assertSame(8, $user->aiChatSessions()->sole()->message_count);
    }

    public function test_guest_can_chat_and_history_is_kept_in_session(): void
    {
        $this->ask('phí ship bao nhiêu');

        $this->getJson('/chatbot/messages')->assertOk()->assertJsonCount(2, 'messages');
    }

    public function test_reset_clears_history(): void
    {
        $user = $this->makeUser('customer');
        $this->ask('menu', $user);

        $this->actingAs($user)->postJson('/chatbot/reset')->assertOk();

        $this->actingAs($user)->getJson('/chatbot/messages')->assertJsonCount(0, 'messages');
    }

    public function test_unexpected_error_still_returns_json(): void
    {
        $this->mock(Chatbot::class)->shouldReceive('reply')->andThrow(new \RuntimeException('boom'));

        $this->ask('xin chào')->assertJson(['reply' => Chatbot::FALLBACK, 'source' => 'fallback']);
    }

    public function test_message_is_required_and_at_most_500_chars(): void
    {
        $this->postJson('/chatbot/message', ['message' => ''])->assertUnprocessable();
        $this->postJson('/chatbot/message', ['message' => str_repeat('a', 501)])->assertUnprocessable();
    }

    public function test_eleventh_message_in_a_minute_is_throttled(): void
    {
        $user = $this->makeUser('customer');

        for ($i = 0; $i < 10; $i++) {
            $this->ask('menu', $user);
        }

        $this->actingAs($user)->postJson('/chatbot/message', ['message' => 'menu'])->assertStatus(429);
    }
}
