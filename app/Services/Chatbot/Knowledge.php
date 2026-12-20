<?php

namespace App\Services\Chatbot;

use App\Models\Branch;
use App\Models\BranchMenuItem;
use App\Models\Category;
use App\Models\ChatbotKeyword;
use App\Models\Coupon;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\BranchMenu;
use App\Services\OrderStatusService;
use App\Support\PaymentMethods;
use App\Support\Shipping;
use Illuminate\Support\Collection;

/**
 * Dữ liệu thật của cửa hàng cho chatbot: món đang bán (giá theo chi nhánh đang chọn), danh mục,
 * mã giảm giá công khai, chi nhánh, phí giao, thanh toán, đơn gần đây của khách.
 * Mỗi phần chỉ truy vấn khi được dùng tới, và chỉ một lần trong một lượt trả lời.
 */
class Knowledge
{
    private ?Collection $items = null;
    private ?Collection $categories = null;
    private ?Collection $coupons = null;
    private ?Collection $branches = null;

    public function __construct(private BranchMenu $menu, private ?User $user = null)
    {
    }

    public function user(): ?User
    {
        return $this->user;
    }

    public function branchId(): ?int
    {
        return $this->menu->currentBranchId();
    }

    public function currentBranch(): ?Branch
    {
        $id = $this->branchId();

        return $id ? $this->branches()->firstWhere('id', $id) : null;
    }

    /**
     * Món đang bán, mỗi món là mảng gọn để chatbot xử lý:
     * id, name, norm (tên không dấu), category, category_slug, tags (không dấu), description, price (đã giảm, theo chi nhánh),
     * base_price, discount, bestseller, featured, rating, has_toppings, image, url
     */
    public function items(): Collection
    {
        if ($this->items !== null) {
            return $this->items;
        }

        $branchId = $this->branchId();
        $models = $this->menu->filterAvailable(MenuItem::query()->with(['images', 'category'])->withRating(), $branchId)
            ->orderBy('menu_items.name')->get();
        $this->menu->applyPrices($models, $branchId);

        $bestsellers = BranchMenuItem::query()->where('is_bestseller', true)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->pluck('menu_item_id')->flip();

        return $this->items = $models->map(fn (MenuItem $m) => [
            'id'            => $m->id,
            'name'          => $m->name,
            'norm'          => ChatbotKeyword::normalize($m->name),
            'category'      => $m->category?->name ?? '',
            'category_slug' => $m->category?->slug ?? '',
            'tags'          => collect($m->tagList())->map(fn ($t) => ChatbotKeyword::normalize((string) $t))->filter()->values()->all(),
            'description'   => trim(strip_tags((string) $m->description)),
            'price'         => (int) round($m->discounted_price),
            'base_price'    => (int) $m->base_price,
            'discount'      => (int) $m->discount_percent,
            'bestseller'    => isset($bestsellers[$m->id]) || in_array('bestseller', $m->tagList(), true),
            'featured'      => (bool) $m->is_featured,
            'rating'        => $m->reviews_avg_rating ? round((float) $m->reviews_avg_rating, 1) : null,
            'prep_time'     => $m->prep_time_minutes,
            'has_toppings'  => $m->has_toppings,
            'image'         => $m->image_url,
            'url'           => route('search', ['q' => $m->name]),
        ])->values();
    }

    public function categories(): Collection
    {
        return $this->categories ??= Category::where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'slug'])
            ->map(fn ($c) => ['name' => $c->name, 'slug' => $c->slug, 'norm' => ChatbotKeyword::normalize($c->name)]);
    }

    /** Mã giảm giá công khai còn dùng được */
    public function coupons(): Collection
    {
        return $this->coupons ??= Coupon::active()->where('is_public', true)->orderByDesc('value')->limit(8)->get()
            ->filter(fn (Coupon $c) => $c->isValid())->values();
    }

    /** Topping phổ biến (tên không trùng), rẻ trước */
    public function toppings(): Collection
    {
        return \App\Models\MenuItemTopping::query()->orderBy('price')->get(['name', 'price'])
            ->unique(fn ($t) => mb_strtolower($t->name))->map(fn ($t) => ['name' => $t->name, 'price' => (int) $t->price])->values();
    }

    public function branches(): Collection
    {
        return $this->branches ??= Branch::where('is_active', true)->orderBy('id')->get();
    }

    public function shippingFees(): array
    {
        return Shipping::fees();
    }

    /** Tên phương thức thanh toán online đang bật */
    public function paymentMethods(): array
    {
        return array_map(fn ($k) => PaymentMethods::label($k), PaymentMethods::enabled());
    }

    public function hotline(): ?string
    {
        return Setting::get('hotline') ?: null;
    }

    public function contactEmail(): ?string
    {
        return Setting::get('email') ?: null;
    }

    /** 3 đơn gần nhất của khách đang chat (khách chưa đăng nhập: rỗng) */
    public function recentOrders(): Collection
    {
        if (!$this->user) {
            return collect();
        }

        return Order::with('branch')->where('user_id', $this->user->id)->latest()->limit(3)->get()
            ->map(fn (Order $o) => [
                'code'    => $o->order_code,
                'status'  => OrderStatusService::LABELS[$o->status] ?? $o->status,
                'raw'     => $o->status,
                'total'   => (int) $o->total,
                'type'    => Order::TYPE_LABELS[$o->type] ?? $o->type,
                'branch'  => $o->branch?->name,
                'created' => $o->created_at?->format('H:i d/m/Y'),
                'url'     => route('orders.show', $o),
            ]);
    }

    public static function money(int $amount): string
    {
        return number_format($amount, 0, ',', '.') . 'đ';
    }

    /** Thẻ món gửi về trình duyệt */
    public static function card(array $item): array
    {
        return [
            'id'           => $item['id'],
            'name'         => $item['name'],
            'price'        => self::money($item['price']),
            'old_price'    => $item['discount'] > 0 ? self::money($item['base_price']) : null,
            'image'        => $item['image'],
            'has_toppings' => $item['has_toppings'],
            'url'          => $item['url'],
        ];
    }
}
