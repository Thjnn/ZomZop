<?php

namespace App\Services\Chatbot;

use App\Models\ChatbotKeyword;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * "Bộ não" trả lời bằng dữ liệu thật, không cần AI: hiểu tiếng Việt có dấu / không dấu,
 * nhận ra ý định (hỏi giá, gợi ý theo ngân sách / số người / khẩu vị, mã giảm giá, phí giao, thanh toán,
 * chi nhánh, đơn hàng, calo...) rồi ghép câu trả lời kèm thẻ món và gợi ý câu hỏi tiếp theo.
 *
 * analyze() cho biết câu này nên trả lời ngay bằng dữ liệu (direct = true) hay để AI diễn đạt (gợi ý mở, câu lạ).
 */
class Brain
{
    /** Từ chung chung không dùng để dò tên món */
    private const STOPWORDS = ['co', 'khong', 'ko', 'k', 'mon', 'gi', 'nao', 'cho', 'minh', 'toi', 'em', 'anh', 'chi', 'ban', 'voi', 'va',
        'la', 'nhe', 'a', 'ah', 'oi', 'di', 'the', 'nay', 'do', 'kia', 'mot', 'cai', 'phan', 'xin', 'hoi', 'muon', 'can', 'an', 'uong',
        'gia', 'bao', 'nhieu', 'tien', 'duoc', 'nhung', 'cac', 'nhu', 'sao', 'ngon', 'hay', 'thi', 'ma', 'de', 'o', 'tai', 'trong',
        'ngoai', 'tren', 'duoi', 'hon', 'nhat', 'qua', 'lam', 'rat', 'nua', 'them', 've', 'cua', 'ai', 'goi', 'y', 'tu', 'van', 'shop'];

    /** Số đếm bằng chữ */
    private const NUMBER_WORDS = ['mot' => 1, 'hai' => 2, 'ba' => 3, 'bon' => 4, 'tu' => 4, 'nam' => 5, 'sau' => 6, 'bay' => 7, 'tam' => 8, 'chin' => 9, 'muoi' => 10];

    /** Khẩu vị → cách nhận ra món (tag, chữ trong tên/mô tả, danh mục) */
    private const PREFERENCES = [
        'cay'      => ['label' => 'cay',            'words' => ['cay', 'spicy'],                          'match' => ['cay', 'spicy']],
        'ga'       => ['label' => 'gà',             'words' => ['ga', 'chicken', 'ga ran', 'ga chien'],   'match' => ['ga', 'chicken'], 'category' => 'ga-chien'],
        'bo'       => ['label' => 'bò',             'words' => ['bo', 'beef'],                            'match' => ['bo', 'beef']],
        'hai_san'  => ['label' => 'hải sản',        'words' => ['hai san', 'tom', 'muc', 'seafood'],      'match' => ['hai san', 'tom', 'muc', 'seafood']],
        'pho_mai'  => ['label' => 'phô mai',        'words' => ['pho mai', 'cheese', 'pho mat'],          'match' => ['pho mai', 'cheese']],
        // "chay" chỉ xét tag / tên: mô tả hay có "tan chảy", câu hỏi hay có "bán chạy" (bỏ dấu đều thành "chay")
        'chay'     => ['label' => 'chay',           'words' => ['an chay', 'mon chay', 'do chay', 'vegetarian', 'nguoi chay'], 'match' => ['chay', 'vegetarian'], 'tags_only' => true],
        'heo'      => ['label' => 'thịt heo/bacon', 'words' => ['heo', 'lon', 'bacon', 'xuc xich'],       'match' => ['heo', 'lon', 'bacon', 'xuc xich', 'pepperoni']],
        'nam'      => ['label' => 'nấm',            'words' => ['nam rom', 'mushroom', 'nam'],            'match' => ['nam', 'mushroom']],
    ];

    /** Từ đồng nghĩa → slug danh mục */
    private const CATEGORY_WORDS = [
        'burger'   => ['burger', 'hamburger', 'banh burger', 'humberger'],
        'pizza'    => ['pizza', 'pizaa', 'piza'],
        'my-y'     => ['my y', 'mi y', 'spaghetti', 'pasta', 'mi', 'my'],
        'sandwich' => ['sandwich', 'banh mi kep', 'sandwhich'],
        'ga-chien' => ['ga chien', 'ga ran', 'ga gion', 'canh ga', 'dui ga', 'fried chicken'],
        'sides'    => ['sides', 'side', 'mon phu', 'an kem', 'an vat', 'khoai', 'khoai tay', 'khoai chien', 'salad'],
        'do-uong'  => ['do uong', 'nuoc', 'nuoc uong', 'nuoc ngot', 'tra', 'soda', 'coca', 'pepsi', 'sprite', 'drink', 'milo', 'tra sua'],
        'combo'    => ['combo', 'set', 'phan an'],
    ];

    /** Calo ước tính theo danh mục (một phần ăn) */
    private const CALORIES = [
        'burger'   => [450, 800, 'một chiếc burger'],
        'pizza'    => [250, 320, 'một miếng pizza (cả bánh cỡ vừa khoảng 6-8 miếng)'],
        'my-y'     => [500, 750, 'một đĩa mỳ Ý'],
        'sandwich' => [350, 550, 'một chiếc sandwich'],
        'ga-chien' => [250, 400, 'một miếng gà chiên'],
        'sides'    => [200, 450, 'một phần món phụ'],
        'do-uong'  => [0, 250, 'một ly nước (nước ngọt cỡ vừa khoảng 150-250, nước lọc/trà không đường gần 0)'],
        'combo'    => [900, 1400, 'một combo'],
    ];

    private string $text = '';
    private array $history = [];

    public function __construct(private Knowledge $k)
    {
    }

    /**
     * Phân tích câu hỏi.
     * @param  array<int, array>  $history  tin cũ (role, content, items...)
     * @return array{intent: string, direct: bool, answer: array}
     *   answer = [reply, items (thẻ món), suggestions, link_url, link_label]
     */
    public function analyze(string $message, array $history = []): array
    {
        $this->history = $history;
        // "100.000đ" / "100,000" → "100000" trước khi bỏ dấu câu
        $raw = preg_replace('/(?<=\d)[.,](?=\d{3}(\D|$))/u', '', $message);
        $this->text = ' ' . ChatbotKeyword::normalize($raw) . ' ';

        $facts = [];
        foreach (['order', 'coupon', 'shipping', 'payment', 'branch', 'contact'] as $topic) {
            if ($this->is($topic)) {
                $facts[] = $topic;
            }
        }

        $items     = $this->mentionedItems();
        $wantPrice = $this->is('price');
        $wantCalo  = $this->is('calories');
        $constraints = $this->constraints();
        $wantRecommend = $this->is('recommend') || $constraints['budget'] || $constraints['people'] || $this->is('cheaper');

        // Câu chào / cảm ơn ngắn
        if (!$facts && !$items->count() && !$wantRecommend && str_word_count(trim($this->text)) <= 6) {
            if ($this->is('thanks')) {
                return $this->result('thanks', true, $this->answerThanks());
            }
            if ($this->is('greet')) {
                return $this->result('greet', true, $this->answerGreet());
            }
        }

        // Thông tin cửa hàng: trả lời ngay bằng dữ liệu (có thể gộp nhiều chủ đề trong một câu)
        if ($facts) {
            return $this->result(implode('+', $facts), true, $this->answerFacts($facts));
        }

        if ($wantCalo) {
            return $this->result('calories', false, $this->answerCalories($items));
        }

        // Hỏi giá / hỏi về một món cụ thể (kể cả "món đó giá bao nhiêu" nhắc lại món vừa gợi ý)
        if ($items->isEmpty() && ($wantPrice || $this->is('that')) && !$wantRecommend) {
            $items = $this->itemsFromLastAnswer();
        }
        if ($items->isNotEmpty() && !$wantRecommend) {
            return $this->result('item', true, $this->answerItems($items));
        }

        // "Món nào bán chạy?" là hỏi món bán chạy, không phải nhờ lên thực đơn
        if ($this->is('bestseller') && !$constraints['budget'] && !$constraints['people'] && !$constraints['prefs'] && !$constraints['category']) {
            return $this->result('bestseller', true, $this->answerBestsellers());
        }

        if ($wantRecommend) {
            return $this->result('recommend', false, $this->answerRecommend($constraints));
        }

        if ($this->is('bestseller')) {
            return $this->result('bestseller', true, $this->answerBestsellers());
        }

        if ($constraints['prefs'] || $constraints['avoid']) {
            return $this->result('recommend', false, $this->answerRecommend($constraints));
        }

        if ($slug = $this->mentionedCategory()) {
            return $this->result('category', true, $this->answerCategory($slug, $wantPrice));
        }

        if ($this->is('menu')) {
            return $this->result('menu', true, $this->answerMenu());
        }
        if ($this->is('howto')) {
            return $this->result('howto', true, $this->answerHowTo());
        }
        if ($this->is('account')) {
            return $this->result('account', true, $this->answerAccount());
        }
        if ($wantPrice) {
            return $this->result('price', true, $this->answerAskWhichItem());
        }
        if ($this->is('thanks')) {
            return $this->result('thanks', true, $this->answerThanks());
        }
        if ($this->is('greet')) {
            return $this->result('greet', true, $this->answerGreet());
        }

        return $this->result('unknown', false, $this->answerUnknown());
    }

    // ── Nhận diện ─────────────────────────────────────────────

    private const INTENTS = [
        'greet'      => ['xin chao', 'chao', 'hello', 'hi', 'helo', 'alo', 'hey', 'chao shop', 'chao ban', 'good morning'],
        'thanks'     => ['cam on', 'thank', 'thanks', 'tks', 'thank you', 'cam on nhieu', 'ok cam on', 'tam biet', 'bye'],
        'order'      => ['don hang', 'don cua toi', 'don cua minh', 'don toi', 'don minh', 'trang thai don', 'theo doi don', 'kiem tra don',
            'ma don', 'don dat', 'don vua dat', 'don dang', 'bao gio toi', 'khi nao toi', 'bao lau nua', 'huy don', 'lich su mua', 'lich su don'],
        'coupon'     => ['ma giam gia', 'giam gia', 'khuyen mai', 'voucher', 'coupon', 'uu dai', 'ma km', 'sale', 'freeship', 'free ship', 'ma uu dai', 'code giam'],
        'shipping'   => ['phi ship', 'phi giao', 'giao hang', 'ship', 'van chuyen', 'hoa toc', 'giao tan noi', 'giao nhanh', 'tien ship',
            'giao den', 'co giao', 'giao khong', 'giao do'],
        'payment'    => ['thanh toan', 'tra tien', 'chuyen khoan', 'tien mat', 'momo', 'vnpay', 'the ngan hang', 'quet ma', 'qr', 'cod', 'tra sau'],
        'branch'     => ['chi nhanh', 'dia chi', 'o dau', 'cua hang o dau', 'gio mo cua', 'mo cua', 'dong cua', 'may gio', 'gan nhat', 'co so', 'quan o', 'tiem o'],
        'contact'    => ['hotline', 'so dien thoai', 'lien he', 'sdt', 'goi dien', 'email lien he', 'cham soc khach hang', 'khieu nai', 'phan anh', 'tong dai', 'zalo', 'fanpage'],
        'howto'      => ['cach dat', 'dat hang', 'dat mon', 'huong dan', 'lam sao de', 'lam the nao', 'order nhu the nao', 'mua nhu the nao', 'dat nhu the nao', 'cach mua', 'nhan mon', 'lay hang'],
        'account'    => ['tai khoan', 'dang ky', 'dang nhap', 'mat khau', 'bao mat', 'du lieu', 'thong tin ca nhan', 'rieng tu', 'quyen rieng tu', 'xoa tai khoan', 'doi email'],
        'price'      => ['gia', 'gia ca', 'bao nhieu tien', 'nhieu tien', 'bn tien', 'gia bao nhieu', 'may tien', 'het bao nhieu', 'bao nhieu vay', 'bao nhieu a', 'tien bao nhieu', 'bao nhieu'],
        'calories'   => ['calo', 'calories', 'calorie', 'kcal', 'dinh duong', 'beo', 'giam can', 'an kieng', 'healthy', 'lanh manh', 'it beo', 'tang can'],
        'recommend'  => ['goi y', 'tu van', 'nen an', 'an gi', 'an mon gi', 'chon mon', 'mon nao', 'recommend', 'de xuat', 'chon giup', 'giup minh chon',
            'ngon nhat', 'mon ngon', 'doi qua', 'doi bung', 'bua trua', 'bua toi', 'an sang', 'an trua', 'an toi', 'cho nhom', 'tiec', 'liên hoan',
            'lien hoan', 'sinh nhat', 'an chung', 'an gi ngon', 'nen chon', 'nen goi', 'goi mon', 'chon gi', 'uong gi', 'thu mon', 'mon moi'],
        'cheaper'    => ['re hon', 're nhat', 'mon re', 'gia re', 'tiet kiem', 'it tien', 'sinh vien'],
        'bestseller' => ['ban chay', 'hot', 'noi bat', 'pho bien', 'nhieu nguoi mua', 'best seller', 'bestseller', 'duoc yeu thich', 'top', 'yeu thich nhat'],
        'menu'       => ['thuc don', 'menu', 'co mon gi', 'ban gi', 'co nhung mon', 'cac mon', 'danh muc', 'co gi an', 'ban nhung gi', 'co gi'],
        'that'       => ['mon do', 'mon nay', 'mon kia', 'cai do', 'cai nay', 'mon tren', 'mon dau', 'mon thu'],
    ];

    private function is(string $intent): bool
    {
        // "gia đình" không phải hỏi giá
        if ($intent === 'price' && !$this->hasAny(array_diff(self::INTENTS['price'], ['gia']))
            && !preg_match('/ gia (?!dinh )/', $this->text)) {
            return false;
        }

        return $this->hasAny(self::INTENTS[$intent]);
    }

    private function hasAny(array $phrases): bool
    {
        foreach ($phrases as $p) {
            if (str_contains($this->text, ' ' . $p . ' ')) {
                return true;
            }
        }

        return false;
    }

    /** Có cụm phủ định ngay trước $phrase ("không cay", "ko ăn bò", "dị ứng tôm") */
    private function negated(string $phrase): bool
    {
        return (bool) preg_match('/ (khong|ko|k|kg|tranh|di ung|kieng|khong an|ko an|k an|khong thich|ko thich|so|ghet|bo) ' . preg_quote($phrase, '/') . ' /', $this->text);
    }

    /** Món được nhắc tên: mọi chữ trong tên món đều có trong câu (không cần đúng thứ tự, không dấu) */
    private function mentionedItems(): Collection
    {
        $words = array_flip(explode(' ', trim($this->text)));
        $scored = $this->k->items()->map(function ($item) use ($words) {
            $tokens = array_filter(explode(' ', $item['norm']));
            if (!$tokens) {
                return null;
            }
            foreach ($tokens as $t) {
                if (!isset($words[$t])) {
                    return null;
                }
            }
            // Tên chỉ toàn chữ chung ("Pizza", "Burger") là nói danh mục, không phải món
            $distinct = array_diff($tokens, self::STOPWORDS, ['burger', 'pizza', 'combo', 'sandwich', 'spaghetti', 'ga', 'nuoc']);

            return $distinct ? $item + ['score' => count($tokens)] : null;
        })->filter();

        if ($scored->isEmpty()) {
            return collect();
        }
        $best = $scored->max('score');

        return $scored->where('score', $best)->values()->take(4);
    }

    private function itemsFromLastAnswer(): Collection
    {
        $last = collect($this->history)->reverse()->first(fn ($m) => ($m['role'] ?? '') === 'bot' && !empty($m['items']));
        if (!$last) {
            return collect();
        }
        $ids = collect($last['items'])->pluck('id')->all();

        // "món đầu / món thứ hai" → chọn đúng món theo thứ tự
        $pick = match (true) {
            str_contains($this->text, ' dau ') || str_contains($this->text, ' thu nhat ') => 0,
            str_contains($this->text, ' thu hai ') || str_contains($this->text, ' thu 2 ') => 1,
            str_contains($this->text, ' thu ba ') || str_contains($this->text, ' thu 3 ') => 2,
            default => null,
        };
        $items = $this->k->items()->whereIn('id', $ids)->sortBy(fn ($i) => array_search($i['id'], $ids))->values();

        return $pick !== null && $items->has($pick) ? collect([$items[$pick]]) : $items->take(3);
    }

    private function mentionedCategory(): ?string
    {
        $available = $this->k->categories()->pluck('slug')->all();
        $best = null;
        $bestLen = 0;
        foreach (self::CATEGORY_WORDS as $slug => $words) {
            if (!in_array($slug, $available, true)) {
                continue;
            }
            foreach ($words as $w) {
                if (strlen($w) > $bestLen && str_contains($this->text, " {$w} ")) {
                    $best = $slug;
                    $bestLen = strlen($w);
                }
            }
        }
        // Danh mục admin tự thêm: so theo tên
        foreach ($this->k->categories() as $c) {
            if (strlen($c['norm']) > $bestLen && str_contains($this->text, " {$c['norm']} ")) {
                $best = $c['slug'];
                $bestLen = strlen($c['norm']);
            }
        }

        return $best;
    }

    /** Ngân sách, số người, khẩu vị thích / tránh, danh mục */
    private function constraints(): array
    {
        $t = $this->text;

        // Số người
        $people = null;
        $num = '(\d{1,2}|' . implode('|', array_keys(self::NUMBER_WORDS)) . ')';
        if (preg_match("/ {$num} (nguoi|dua|ban|thanh vien|be|dua nho|khach|suat|phan) /", $t, $m)
            || preg_match("/ (nhom|team|hoi|gia dinh|nha) {$num} /", $t, $m2)) {
            $n = $m[1] ?? $m2[2];
            $people = ctype_digit($n) ? (int) $n : self::NUMBER_WORDS[$n];
        } elseif ($this->hasAny(['mot minh', 'minh toi', 'an mot minh', '1 minh', 'solo'])) {
            $people = 1;
        } elseif ($this->hasAny(['cap doi', 'hai dua', 'vo chong', 'nguoi yeu', 'couple', 'hen ho'])) {
            $people = 2;
        } elseif ($this->hasAny(['gia dinh', 'ca nha', 'nha minh'])) {
            $people = 4;
        }
        $people = $people ? max(1, min($people, 20)) : null;

        // Ngân sách: "100k", "100 nghìn", "100000", "1 triệu"; bỏ qua số đi với "người"
        $budget = null;
        if (preg_match_all('/ (\d+) ?(k|nghin|ngan|ng|tr|trieu|d|dong|vnd)? /', $t, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $m) {
                $n = (int) $m[1];
                $unit = $m[2] ?? '';
                // Số trơn chỉ là ngân sách khi đi sau "dưới / tầm / khoảng / tối đa / có..." ("20%" hay "3 món" thì không)
                if ($unit === '' && $n < 1000 && !preg_match('/ (duoi|tam|khoang|toi da|khong qua|ngan sach|budget|co|chi co|tong|het) ' . $m[1] . ' /', $t)) {
                    continue;
                }
                $amount = match ($unit) {
                    'k', 'nghin', 'ngan', 'ng' => $n * 1000,
                    'tr', 'trieu'              => $n * 1000000,
                    default                    => $n >= 1000 ? $n : ($n >= 10 && $n <= 2000 ? $n * 1000 : null),
                };
                if ($amount && $amount >= 10000) {
                    $budget = $amount;
                }
            }
        }

        // "rẻ hơn": rẻ hơn món rẻ nhất vừa gợi ý
        $cheaperThan = null;
        if ($this->is('cheaper')) {
            $prev = $this->itemsFromLastAnswer();
            if ($prev->isNotEmpty() && str_contains($t, ' re hon ')) {
                $cheaperThan = $prev->min('price');
            }
        }

        $prefs = [];
        $avoid = [];
        foreach (self::PREFERENCES as $key => $p) {
            foreach ($p['words'] as $w) {
                if (!str_contains($t, " {$w} ")) {
                    continue;
                }
                if ($this->negated($w)) {
                    $avoid[$key] = true;
                } else {
                    $prefs[$key] = true;
                }
            }
        }
        // "nấm" trùng chữ số 5 ("nam"): chỉ coi là nấm khi không đi với người/món
        if (isset($prefs['nam']) && preg_match('/ nam (nguoi|mon|phan|suat) /', $t)) {
            unset($prefs['nam']);
        }

        return [
            'people'   => $people,
            'budget'   => $budget,
            'cheaper'  => $cheaperThan,
            'cheap'    => $this->is('cheaper'),
            'prefs'    => array_keys(array_diff_key($prefs, $avoid)),
            'avoid'    => array_keys($avoid),
            'category' => $this->mentionedCategory(),
            'drink'    => $this->hasAny(['uong gi', 'nuoc gi', 'do uong', 'nuoc uong', 'giai khat']),
        ];
    }

    private function matchesPref(array $item, string $key): bool
    {
        $p = self::PREFERENCES[$key];
        if (isset($p['category']) && $item['category_slug'] === $p['category']) {
            return true;
        }
        $hay = ' ' . $item['norm'] . ' ' . implode(' ', $item['tags']) . ' '
            . (empty($p['tags_only']) ? ChatbotKeyword::normalize($item['description']) . ' ' : '');
        foreach ($p['match'] as $w) {
            if (str_contains($hay, " {$w} ")) {
                return true;
            }
        }

        return false;
    }

    // ── Trả lời ───────────────────────────────────────────────

    private function result(string $intent, bool $direct, array $answer): array
    {
        return ['intent' => $intent, 'direct' => $direct, 'answer' => $answer + ['items' => [], 'suggestions' => [], 'link_url' => null, 'link_label' => null]];
    }

    private function branchNote(): string
    {
        $branch = $this->k->currentBranch();

        return $branch
            ? "Giá theo chi nhánh {$branch->name}, có thể thay đổi; giá chính xác xem ở giỏ hàng."
            : 'Bạn chưa chọn chi nhánh nên đây là giá chung; chọn chi nhánh để xem giá chính xác.';
    }

    private function cards(Collection $items, int $max = 4): array
    {
        return $items->take($max)->map(fn ($i) => Knowledge::card($i))->values()->all();
    }

    private function line(array $i): string
    {
        $price = Knowledge::money($i['price']);
        if ($i['discount'] > 0) {
            $price .= " (giảm {$i['discount']}% từ " . Knowledge::money($i['base_price']) . ')';
        }

        return "- {$i['name']}: {$price}";
    }

    private function answerGreet(): array
    {
        $who = $this->k->user()?->name ? ' ' . $this->k->user()->name : '';
        $branch = $this->k->currentBranch();
        $where = $branch ? " Bạn đang xem thực đơn của chi nhánh {$branch->name}." : ' Bạn nhớ chọn chi nhánh gần nhất để xem đúng món và giá nhé.';

        return [
            'reply'       => "Chào{$who}! Mình là trợ lý ZomZop.{$where}\nMình có thể gợi ý món theo ngân sách, số người, khẩu vị; báo giá món, mã giảm giá, phí giao hàng hoặc kiểm tra đơn của bạn.",
            'suggestions' => ['Gợi ý món cho 2 người dưới 150k', 'Món nào bán chạy?', 'Có mã giảm giá không?', 'Phí giao hàng bao nhiêu?'],
        ];
    }

    private function answerThanks(): array
    {
        return [
            'reply'       => 'Không có gì nè! Cần gợi ý món hay hỏi gì thêm thì cứ nhắn mình nhé. Chúc bạn ngon miệng!',
            'suggestions' => ['Món nào bán chạy?', 'Kiểm tra đơn hàng của tôi'],
        ];
    }

    /** Ghép câu trả lời cho các chủ đề thông tin cửa hàng */
    private function answerFacts(array $facts): array
    {
        $parts = [];
        $link = [null, null];
        $suggestions = [];

        foreach ($facts as $topic) {
            [$text, $url, $label, $more] = match ($topic) {
                'order'    => $this->factOrder(),
                'coupon'   => $this->factCoupon(),
                'shipping' => $this->factShipping(),
                'payment'  => $this->factPayment(),
                'branch'   => $this->factBranch(),
                'contact'  => $this->factContact(),
            };
            $parts[] = $text;
            if ($url && !$link[0]) {
                $link = [$url, $label];
            }
            $suggestions = array_merge($suggestions, $more);
        }

        return [
            'reply'       => implode("\n\n", $parts),
            'link_url'    => $link[0],
            'link_label'  => $link[1],
            'suggestions' => array_values(array_unique(array_slice($suggestions, 0, 4))),
        ];
    }

    private function factOrder(): array
    {
        if (!$this->k->user()) {
            return ['Bạn đăng nhập để mình xem được đơn hàng của bạn nhé. Mình chỉ xem đơn của chính tài khoản đang đăng nhập.', $this->path('login'), 'Đăng nhập', ['Cách đặt hàng như thế nào?']];
        }
        $orders = $this->k->recentOrders();
        if ($orders->isEmpty()) {
            return ['Bạn chưa có đơn hàng nào. Mình gợi ý vài món để bạn đặt thử nhé?', null, null, ['Món nào bán chạy?', 'Gợi ý món dưới 100k']];
        }

        $lines = $orders->map(fn ($o) => "- Đơn {$o['code']} ({$o['created']}, {$o['type']}" . ($o['branch'] ? ", {$o['branch']}" : '') . "): {$o['status']}, tổng " . Knowledge::money($o['total']))->implode("\n");
        $first = $orders->first();
        $tip = match ($first['raw']) {
            'pending'   => 'Đơn mới nhất đang chờ chi nhánh xác nhận; lúc này bạn vẫn huỷ được trong trang chi tiết đơn.',
            'confirmed', 'cooking' => 'Đơn mới nhất đang được chuẩn bị, bạn đợi chút nhé.',
            'ready'     => 'Đơn mới nhất đã sẵn sàng, bạn có thể đến nhận hoặc chờ giao tới.',
            default     => 'Muốn đặt lại đơn cũ, bạn mở chi tiết đơn và bấm "Đặt lại".',
        };

        return ["Các đơn gần đây của bạn:\n{$lines}\n{$tip}", $first['url'], 'Xem đơn mới nhất', ['Có mã giảm giá không?']];
    }

    private function factCoupon(): array
    {
        $coupons = $this->k->coupons();
        if ($coupons->isEmpty()) {
            return ['Hiện chưa có mã giảm giá công khai nào. Bạn bật nhận email ưu đãi trong hồ sơ để không bỏ lỡ mã mới nhé.', null, null, ['Món nào đang giảm giá?']];
        }
        $lines = $coupons->take(5)->map(function ($c) {
            $s = "- {$c->code}: {$c->summary}";
            if ($c->min_order_value) {
                $s .= ', đơn từ ' . Knowledge::money((int) $c->min_order_value);
            }
            if ($c->expired_at) {
                $s .= ', hạn ' . $c->expired_at->format('d/m/Y');
            }

            return $s;
        })->implode("\n");

        return ["Mã giảm giá đang có:\n{$lines}\nNhập mã ở bước thanh toán; mỗi đơn dùng được một mã món và một mã phí giao (nếu có).", $this->path('coupons'), 'Xem tất cả mã', ['Phí giao hàng bao nhiêu?']];
    }

    private function factShipping(): array
    {
        $fees = $this->k->shippingFees();

        return ["Phí giao hàng: tiêu chuẩn " . Knowledge::money($fees['standard']) . ', hỏa tốc ' . Knowledge::money($fees['express'])
            . ".\nNhận tại quầy (mang đi) thì không mất phí. Thời gian giao tuỳ khoảng cách và lượng đơn ở chi nhánh; hỏa tốc được ưu tiên làm trước."
            . ($this->k->coupons()->contains(fn ($c) => in_array($c->scope, ['ship', 'express'], true)) ? "\nĐang có mã giảm phí giao, hỏi mình \"mã giảm giá\" để xem nhé." : ''),
            null, null, ['Có mã freeship không?', 'Thanh toán bằng gì?']];
    }

    private function factPayment(): array
    {
        $methods = $this->k->paymentMethods();
        $text = $methods
            ? 'Khi đặt online bạn có thể thanh toán bằng: ' . implode(', ', $methods) . '.'
            : 'Hiện cửa hàng tạm tắt thanh toán online, bạn thanh toán trực tiếp tại quầy nhé.';
        if (in_array('Chuyển khoản', $methods, true)) {
            $text .= "\nChọn Chuyển khoản sẽ có mã QR (VietQR) kèm nội dung chuyển khoản, chi nhánh xác nhận khi nhận được tiền.";
        }
        $text .= "\nTại quầy nhận tiền mặt, chuyển khoản và thẻ ngân hàng. Ví MoMo/VNPay hiện chưa hỗ trợ.";

        return [$text, null, null, ['Phí giao hàng bao nhiêu?']];
    }

    private function factBranch(): array
    {
        $branches = $this->k->branches();
        if ($branches->isEmpty()) {
            return ['Hiện chưa có chi nhánh nào mở.', null, null, []];
        }
        $current = $this->k->branchId();
        $lines = $branches->map(function ($b) use ($current) {
            $hours = $b->open_time && $b->close_time ? ', mở ' . substr($b->open_time, 0, 5) . ' - ' . substr($b->close_time, 0, 5) : '';
            $phone = $b->phone ? ", ĐT {$b->phone}" : '';

            return "- {$b->name}" . ($b->id === $current ? ' (đang chọn)' : '') . ": {$b->address}{$hours}{$phone}";
        })->implode("\n");

        return ["ZomZop có {$branches->count()} chi nhánh:\n{$lines}", $this->path('branches.select'), 'Chọn chi nhánh', ['Phí giao hàng bao nhiêu?']];
    }

    private function factContact(): array
    {
        $parts = array_filter([
            $this->k->hotline() ? 'hotline ' . $this->k->hotline() : null,
            $this->k->contactEmail() ? 'email ' . $this->k->contactEmail() : null,
        ]);
        $text = $parts ? 'Bạn liên hệ ZomZop qua ' . implode(' hoặc ', $parts) . '.' : 'Bạn gửi yêu cầu ở trang Hỗ trợ nhé.';

        return [$text . ' Có thể gửi góp ý, khiếu nại ở trang Hỗ trợ, nhóm chăm sóc khách hàng sẽ phản hồi sớm.', $this->path('support'), 'Trang hỗ trợ', []];
    }

    private function answerItems(Collection $items): array
    {
        if ($items->count() === 1) {
            $i = $items->first();
            $reply = "{$i['name']}" . ($i['category'] ? " ({$i['category']})" : '') . ': ' . Knowledge::money($i['price']);
            if ($i['discount'] > 0) {
                $reply .= ", đang giảm {$i['discount']}% từ " . Knowledge::money($i['base_price']);
            }
            $reply .= '.';
            if ($i['description']) {
                $reply .= "\n" . \Illuminate\Support\Str::limit($i['description'], 180);
            }
            $extra = array_filter([
                $i['bestseller'] ? 'Món bán chạy' : null,
                $i['rating'] ? "đánh giá {$i['rating']}/5" : null,
                $i['prep_time'] ? "chuẩn bị khoảng {$i['prep_time']} phút" : null,
                $i['has_toppings'] ? 'có thể chọn thêm topping' : null,
            ]);
            if ($extra) {
                $reply .= "\n" . ucfirst(implode(', ', $extra)) . '.';
            }
            $reply .= "\n" . $this->branchNote();

            $pair = $this->pairWith($i);

            return [
                'reply'       => $reply,
                'items'       => $this->cards(collect([$i])),
                'suggestions' => array_values(array_filter([$pair ? "Ăn kèm {$i['name']} với gì?" : null, "{$i['name']} bao nhiêu calo?", 'Có mã giảm giá không?'])),
            ];
        }

        return [
            'reply'       => "Mình tìm thấy các món này:\n" . $items->map(fn ($i) => $this->line($i))->implode("\n") . "\n" . $this->branchNote(),
            'items'       => $this->cards($items),
            'suggestions' => ['Món nào bán chạy?', 'Có mã giảm giá không?'],
        ];
    }

    /** Một món phụ / đồ uống hợp với món chính */
    private function pairWith(array $item): ?array
    {
        if (in_array($item['category_slug'], ['do-uong', 'sides', 'combo'], true)) {
            return null;
        }

        return $this->k->items()->whereIn('category_slug', ['sides', 'do-uong'])->sortByDesc(fn ($i) => $this->score($i))->first();
    }

    private function score(array $i): float
    {
        return ($i['bestseller'] ? 3 : 0) + ($i['featured'] ? 1.5 : 0) + ($i['rating'] ?? 3.5) + ($i['discount'] > 0 ? 1 : 0);
    }

    /**
     * Gợi ý thực đơn: lọc theo khẩu vị / danh mục / tránh, rồi chọn món chính + món phụ + nước cho đủ số người,
     * không vượt ngân sách. Không có số người thì gợi ý vài món tiêu biểu.
     */
    private function answerRecommend(array $c): array
    {
        $all = $this->k->items();
        if ($all->isEmpty()) {
            return ['reply' => 'Hiện chi nhánh chưa có món nào đang bán. Bạn thử chọn chi nhánh khác nhé.', 'link_url' => $this->path('branches.select'), 'link_label' => 'Chọn chi nhánh'];
        }

        $pool = $all->reject(fn ($i) => collect($c['avoid'])->contains(fn ($a) => $this->matchesPref($i, $a)));
        $liked = fn ($i) => collect($c['prefs'])->filter(fn ($p) => $this->matchesPref($i, $p))->count();
        $rank = fn ($i) => $liked($i) * 4 + $this->score($i) - ($c['cheap'] ? $i['price'] / 50000 : 0);

        if ($c['cheaper']) {
            $pool = $pool->filter(fn ($i) => $i['price'] < $c['cheaper']);
        }
        if ($c['category']) {
            $inCat = $pool->where('category_slug', $c['category']);
            $pool = $inCat->isNotEmpty() ? $inCat : $pool;
        }
        if ($c['prefs']) {
            $likedPool = $pool->filter(fn ($i) => $liked($i) > 0);
            $pool = $likedPool->isNotEmpty() ? $likedPool : $pool;
        }
        if ($c['drink']) {
            $drinks = $pool->where('category_slug', 'do-uong');
            $pool = $drinks->isNotEmpty() ? $drinks : $pool;
        }

        $want = $this->describeWant($c);

        // Có số người → lên một bữa đủ ăn
        if ($c['people'] && !$c['drink']) {
            $plan = $this->planMeal($pool, $all, $c, $rank);
            if ($plan) {
                [$chosen, $total] = $plan;
                $lines = $chosen->map(fn ($row) => "- {$row['qty']} x {$row['item']['name']}: " . Knowledge::money($row['item']['price'] * $row['qty']))->implode("\n");
                $note = $c['budget'] && $total > $c['budget']
                    ? "\nNgân sách hơi sát, đây là phương án rẻ nhất mình tìm được."
                    : ($c['budget'] ? "\nCòn dư khoảng " . Knowledge::money($c['budget'] - $total) . ', bạn có thể thêm topping hoặc món tráng miệng.' : '');

                return [
                    'reply'       => "Gợi ý bữa cho {$c['people']} người{$want}:\n{$lines}\nTạm tính: " . Knowledge::money($total) . " (chưa gồm phí giao).{$note}\n" . $this->branchNote(),
                    'items'       => $this->cards($chosen->pluck('item'), 6),
                    'suggestions' => ['Có mã giảm giá không?', 'Gợi ý rẻ hơn', 'Phí giao hàng bao nhiêu?'],
                ];
            }
        }

        $list = $pool->when($c['budget'], fn ($q) => $q->filter(fn ($i) => $i['price'] <= $c['budget']))
            ->sortByDesc($rank)->values()->take(4);
        if ($list->isEmpty()) {
            $cheapest = $all->sortBy('price')->take(3);

            return [
                'reply'       => 'Chưa có món nào hợp đúng yêu cầu' . ($c['budget'] ? ' trong ' . Knowledge::money($c['budget']) : '') . ". Mấy món giá mềm nhất hiện có:\n"
                    . $cheapest->map(fn ($i) => $this->line($i))->implode("\n"),
                'items'       => $this->cards($cheapest),
                'suggestions' => ['Món nào bán chạy?', 'Xem thực đơn'],
            ];
        }

        $reasons = $list->map(function ($i) use ($c) {
            $why = array_filter([
                collect($c['prefs'])->filter(fn ($p) => $this->matchesPref($i, $p))->map(fn ($p) => self::PREFERENCES[$p]['label'])->implode(', ') ?: null,
                $i['bestseller'] ? 'bán chạy' : null,
                $i['rating'] ? "{$i['rating']} sao" : null,
                $i['discount'] > 0 ? "đang giảm {$i['discount']}%" : null,
            ]);

            return $this->line($i) . ($why ? ' (' . implode(', ', $why) . ')' : '');
        })->implode("\n");

        return [
            'reply'       => "Mình gợi ý{$want}:\n{$reasons}\n" . $this->branchNote() . "\nBạn cho mình biết số người và ngân sách để mình lên cả bữa nhé.",
            'items'       => $this->cards($list),
            'suggestions' => ['Gợi ý cho 2 người dưới 150k', 'Món không cay', 'Uống gì ngon?'],
        ];
    }

    private function describeWant(array $c): string
    {
        $bits = array_filter([
            $c['prefs'] ? 'vị ' . collect($c['prefs'])->map(fn ($p) => self::PREFERENCES[$p]['label'])->implode(', ') : null,
            $c['avoid'] ? 'không ' . collect($c['avoid'])->map(fn ($p) => self::PREFERENCES[$p]['label'])->implode(', ') : null,
            $c['category'] ? collect($this->k->categories())->firstWhere('slug', $c['category'])['name'] ?? null : null,
            $c['budget'] ? 'ngân sách ' . Knowledge::money($c['budget']) : null,
            $c['cheaper'] ? 'rẻ hơn món vừa gợi ý' : null,
        ]);

        return $bits ? ' (' . implode(', ', $bits) . ')' : '';
    }

    /**
     * Lên bữa cho N người: ưu tiên combo; không thì mỗi người một món chính, cứ 2 người thêm một món phụ, mỗi người một nước.
     * Vượt ngân sách thì thay dần bằng món rẻ hơn.
     * @return array{0: Collection, 1: int}|null
     */
    private function planMeal(Collection $pool, Collection $all, array $c, \Closure $rank): ?array
    {
        $n = $c['people'];
        $mains = $pool->whereNotIn('category_slug', ['sides', 'do-uong'])->sortByDesc($rank)->values();
        if ($mains->isEmpty()) {
            $mains = $all->whereNotIn('category_slug', ['sides', 'do-uong'])->sortByDesc($rank)->values();
        }
        if ($mains->isEmpty()) {
            return null;
        }
        $sides  = $all->where('category_slug', 'sides')->reject(fn ($i) => collect($c['avoid'])->contains(fn ($a) => $this->matchesPref($i, $a)))->sortByDesc($rank)->values();
        $drinks = $all->where('category_slug', 'do-uong')->sortByDesc($rank)->values();

        $cheapDrinks = $drinks->sortBy('price')->values();
        $cheapSides = $sides->sortBy('price')->values();

        $build = function (Collection $mainsOrdered, ?array $side, ?array $drink) use ($n) {
            $rows = collect();
            // Món chính: đa dạng, mỗi món 1 phần, quay vòng nếu ít món; một pizza đủ cho 2 người
            $slots = $n;
            $k = 0;
            while ($slots > 0 && $mainsOrdered->isNotEmpty()) {
                $item = $mainsOrdered[$k % $mainsOrdered->count()];
                $this->addRow($rows, $item, 1);
                $slots -= $item['category_slug'] === 'pizza' ? 2 : 1;
                $k++;
            }
            if ($side && $n >= 2) {
                $this->addRow($rows, $side, (int) ceil($n / 2));
            }
            if ($drink) {
                $this->addRow($rows, $drink, $n);
            }

            return $rows;
        };
        $total = fn (Collection $rows) => $rows->sum(fn ($r) => $r['item']['price'] * $r['qty']);

        // Từ đầy đủ nhất đến tiết kiệm nhất; lấy phương án đầu tiên vừa ngân sách
        $cheapMains = $mains->sortBy('price')->values();
        $options = [
            [$mains, $sides->first(), $drinks->first()],
            [$mains, $sides->first(), $cheapDrinks->first()],
            [$mains, $cheapSides->first(), $cheapDrinks->first()],
            [$cheapMains, $cheapSides->first(), $cheapDrinks->first()],
            [$mains, null, $cheapDrinks->first()],
            [$cheapMains, null, $cheapDrinks->first()],
            [$mains, null, null],
            [$cheapMains, null, null],
        ];
        foreach ($options as [$m, $side, $drink]) {
            $plan = $build($m, $side, $drink);
            if (!$c['budget'] || $total($plan) <= $c['budget']) {
                return [$plan, $total($plan)];
            }
        }
        $plan = $build($cheapMains, null, null);

        return [$plan, $total($plan)];
    }

    private function addRow(Collection $rows, array $item, int $qty): void
    {
        $key = $rows->search(fn ($r) => $r['item']['id'] === $item['id']);
        if ($key !== false) {
            $row = $rows[$key];
            $row['qty'] += $qty;
            $rows[$key] = $row;
        } else {
            $rows->push(['item' => $item, 'qty' => $qty]);
        }
    }

    private function answerBestsellers(): array
    {
        $top = $this->k->items()->sortByDesc(fn ($i) => $this->score($i))->values()->take(5);
        if ($top->isEmpty()) {
            return ['reply' => 'Chi nhánh này hiện chưa có món nào đang bán.'];
        }

        return [
            'reply'       => "Các món được yêu thích nhất:\n" . $top->map(fn ($i) => $this->line($i) . ($i['rating'] ? " ({$i['rating']} sao)" : ''))->implode("\n") . "\n" . $this->branchNote(),
            'items'       => $this->cards($top),
            'link_url'    => $this->path('bestsellers'),
            'link_label'  => 'Xem món bán chạy',
            'suggestions' => ['Gợi ý cho 2 người dưới 150k', 'Có mã giảm giá không?'],
        ];
    }

    private function answerCategory(string $slug, bool $wantPrice): array
    {
        $items = $this->k->items()->where('category_slug', $slug)->sortByDesc(fn ($i) => $this->score($i))->values();
        $name = $this->k->categories()->firstWhere('slug', $slug)['name'] ?? $slug;
        if ($items->isEmpty()) {
            return ['reply' => "Danh mục {$name} hiện chưa có món nào đang bán ở chi nhánh này.", 'suggestions' => ['Xem thực đơn', 'Món nào bán chạy?']];
        }
        $range = $items->min('price') === $items->max('price')
            ? Knowledge::money($items->min('price'))
            : 'từ ' . Knowledge::money($items->min('price')) . ' đến ' . Knowledge::money($items->max('price'));

        return [
            'reply'       => "{$name} có {$items->count()} món, giá {$range}:\n" . $items->take(6)->map(fn ($i) => $this->line($i))->implode("\n")
                . ($items->count() > 6 ? "\n... và " . ($items->count() - 6) . ' món khác.' : '') . "\n" . $this->branchNote(),
            'items'       => $this->cards($items),
            'link_url'    => $this->path('category.show', ['slug' => $slug]),
            'link_label'  => "Xem tất cả {$name}",
            'suggestions' => ["{$name} nào bán chạy nhất?", "{$name} bao nhiêu calo?", 'Gợi ý món dưới 100k'],
        ];
    }

    private function answerMenu(): array
    {
        $items = $this->k->items();
        if ($items->isEmpty()) {
            return ['reply' => 'Chi nhánh này hiện chưa có món nào đang bán. Bạn thử chọn chi nhánh khác nhé.', 'link_url' => $this->path('branches.select'), 'link_label' => 'Chọn chi nhánh'];
        }
        $lines = $this->k->categories()->map(function ($cat) use ($items) {
            $in = $items->where('category_slug', $cat['slug']);

            return $in->isEmpty() ? null : "- {$cat['name']}: {$in->count()} món, từ " . Knowledge::money($in->min('price'));
        })->filter()->implode("\n");
        $featured = $items->sortByDesc(fn ($i) => $this->score($i))->take(4);

        return [
            'reply'       => "Thực đơn ZomZop hiện có {$items->count()} món:\n{$lines}\nBạn muốn xem kỹ nhóm nào, hoặc để mình gợi ý theo khẩu vị nhé.",
            'items'       => $this->cards($featured),
            'link_url'    => $this->path('menu.all'),
            'link_label'  => 'Xem toàn bộ thực đơn',
            'suggestions' => ['Có burger nào?', 'Món nào bán chạy?', 'Gợi ý món cay'],
        ];
    }

    private function answerCalories(Collection $items): array
    {
        $slug = $items->first()['category_slug'] ?? $this->mentionedCategory();
        $head = 'Lưu ý: đây là số ước tính theo khẩu phần thường gặp, không phải số đo chính xác của từng món.';

        if ($slug && isset(self::CALORIES[$slug])) {
            [$lo, $hi, $unit] = self::CALORIES[$slug];
            $name = $items->first()['name'] ?? ($this->k->categories()->firstWhere('slug', $slug)['name'] ?? $slug);

            return [
                'reply'       => "{$name}: khoảng {$lo} - {$hi} kcal cho {$unit}.\n{$head}\nMuốn ăn nhẹ hơn: bỏ bớt sốt, chọn nước không đường, chia sẻ món phụ.",
                'items'       => $this->cards($items, 1),
                'suggestions' => ['Món nào ít calo?', 'Gợi ý món cho người ăn kiêng'],
            ];
        }

        $light = $this->k->items()->whereIn('category_slug', ['sandwich', 'ga-chien', 'sides'])->sortBy('price')->take(3);
        $table = collect(self::CALORIES)->only($this->k->categories()->pluck('slug')->all())
            ->map(fn ($v, $s) => '- ' . ($this->k->categories()->firstWhere('slug', $s)['name'] ?? $s) . ": {$v[0]} - {$v[1]} kcal")->implode("\n");

        return [
            'reply'       => "Calo ước tính theo nhóm món (một phần):\n{$table}\n{$head}\nNếu đang ăn kiêng, bạn có thể chọn sandwich, gà không da, món phụ cỡ nhỏ và nước không đường.",
            'items'       => $this->cards($light, 3),
            'suggestions' => ['Burger bao nhiêu calo?', 'Gợi ý món ít calo'],
        ];
    }

    private function answerHowTo(): array
    {
        return [
            'reply'       => "Đặt món ở ZomZop chỉ 4 bước:\n1. Chọn chi nhánh gần bạn (giá và món theo chi nhánh).\n2. Bấm vào món để chọn topping, ghi chú rồi thêm vào giỏ.\n3. Vào giỏ hàng, bấm Thanh toán, chọn mang đi hoặc giao hàng, nhập mã giảm giá nếu có.\n4. Chọn cách thanh toán và xác nhận. Bạn theo dõi trạng thái ở mục Đơn hàng.\nTài khoản đăng ký bằng email cần bấm link xác thực trong thư trước khi đặt.",
            'link_url'    => $this->path('cart.index'),
            'link_label'  => 'Xem giỏ hàng',
            'suggestions' => ['Phí giao hàng bao nhiêu?', 'Thanh toán bằng gì?', 'Có mã giảm giá không?'],
        ];
    }

    private function answerAccount(): array
    {
        return [
            'reply'       => "Về tài khoản và dữ liệu:\n- Mỗi tài khoản chỉ xem được đơn hàng, địa chỉ, lịch sử chat của chính mình; mình cũng chỉ đọc đơn của người đang đăng nhập.\n- Mật khẩu được mã hoá một chiều, nhân viên không xem được.\n- Bạn có thể đăng ký bằng email (cần xác thực qua thư) hoặc đăng nhập nhanh bằng Google/Facebook.\n- Bạn sửa thông tin hoặc xoá tài khoản trong mục Hồ sơ.\nĐừng gửi mật khẩu hay mã OTP vào khung chat nhé.",
            'link_url'    => $this->path('privacy-policy'),
            'link_label'  => 'Chính sách bảo mật',
            'suggestions' => ['Kiểm tra đơn hàng của tôi', 'Liên hệ hỗ trợ'],
        ];
    }

    private function answerAskWhichItem(): array
    {
        $top = $this->k->items()->sortByDesc(fn ($i) => $this->score($i))->take(3);

        return [
            'reply'       => "Bạn muốn hỏi giá món nào? Nhắn tên món (ví dụ \"giá {$this->exampleName()}\") nhé. Vài món được chọn nhiều:\n" . $top->map(fn ($i) => $this->line($i))->implode("\n"),
            'items'       => $this->cards($top),
            'suggestions' => ['Xem thực đơn', 'Gợi ý món dưới 100k'],
        ];
    }

    private function answerUnknown(): array
    {
        return [
            'reply'       => "Mình chưa hiểu rõ ý bạn. Mình là trợ lý đặt món của ZomZop, có thể giúp bạn:\n- Gợi ý món theo khẩu vị, số người, ngân sách\n- Báo giá, mô tả, calo ước tính của món\n- Mã giảm giá, phí giao, cách thanh toán, chi nhánh\n- Kiểm tra đơn hàng của bạn\nBạn thử hỏi lại theo một trong các ý trên nhé.",
            'suggestions' => ['Gợi ý món cho 2 người dưới 150k', 'Món nào bán chạy?', 'Có mã giảm giá không?', 'Kiểm tra đơn hàng của tôi'],
        ];
    }

    private function exampleName(): string
    {
        return $this->k->items()->first()['name'] ?? 'Classic Burger';
    }

    /** Đường dẫn trong web (đầy đủ, nên vẫn đúng khi web đặt trong thư mục con hoặc chạy qua tunnel) */
    private function path(string $name, array $params = []): ?string
    {
        return Route::has($name) ? route($name, $params) : null;
    }
}
