<?php

namespace App\Services\Chatbot;

use App\Models\Category;
use App\Support\ChatMessage;
use Illuminate\Support\Str;

/**
 * Tư vấn quà theo từng bước khi khách hỏi quà / đồ chơi cho bé: tuổi → bé trai hay gái → bé thích loại nào → ngân sách.
 *
 * Mỗi lượt bot đọc lại những gì đã biết (trong câu + context) và chỉ hỏi bước còn thiếu:
 * - khách nêu thêm thông tin bất cứ lúc nào ("bé gái thì sao?") → cập nhật rồi đi tiếp, không bắt đầu lại;
 * - bước đã bỏ qua ("Sao cũng được") nằm trong `done`, không hỏi lại;
 * - đã biết tuổi thì mỗi bước đều cho xem luôn vài món, câu hỏi chỉ để lọc kỹ hơn.
 *
 * Biết là bé trai / gái: bỏ các món dành riêng cho bé kia (products.gender) và xếp loại bé hay thích lên đầu;
 * khách đã nêu loại hoặc tên cụ thể thì theo ý khách, không lọc theo trai/gái.
 */
class GiftAdvisor
{
    /** Các bước, theo thứ tự hỏi. */
    public const STEPS = ['age', 'gender', 'interest', 'budget'];

    private const GIFT_WORDS = ['qua tang', 'mon qua', 'qua cho', 'qua sinh nhat', 'lam qua', 'tang', 'mua qua', 'tu van qua',
        'goi y qua', 'do choi cho', 'cho be', 'cho con', 'cho chau', 'tre em', 'tre con', 'be trai', 'be gai', 'con trai',
        'con gai', 'chau trai', 'chau gai', 'sinh nhat'];

    private const BOY = ['be trai', 'con trai', 'chau trai', 'thang be', 'cau be', 'trai'];

    private const GIRL = ['be gai', 'con gai', 'chau gai', 'co be', 'gai'];

    private const SKIP = ['sao cung duoc', 'gi cung duoc', 'tuy', 'tuy ban', 'khong biet', 'bo qua', 'chua biet',
        'cai nao cung duoc', 'khong quan trong', 'khong can', 'tat ca', 'loai nao cung duoc', 'ca hai', 'trai gai gi cung duoc'];

    public const SKIP_CHIP = 'Sao cũng được';

    public const AGE_CHIPS = ['Dưới 3 tuổi', '3–5 tuổi', '6–8 tuổi', '9–13 tuổi', '14 tuổi trở lên', self::SKIP_CHIP];

    public const GENDER_CHIPS = ['Bé trai', 'Bé gái', self::SKIP_CHIP];

    public const BUDGET_CHIPS = ['Dưới 300k', 'Từ 300k đến 700k', 'Từ 700k đến 1.5 triệu', 'Trên 1.5 triệu', self::SKIP_CHIP];

    /** Thứ tự gợi ý sở thích (theo slug danh mục). */
    private const INTEREST_ORDER = [
        'boy' => ['gundam', 'mo-hinh-xe', 'lego', 'figure', 'anime-figure', 'board-game', 'funko-pop'],
        'girl' => ['lego', 'funko-pop', 'anime-figure', 'figure', 'board-game', 'mo-hinh-xe', 'gundam'],
    ];

    public function __construct(private ProductSearch $search, private Vocabulary $vocabulary) {}

    /**
     * Bắt đầu (hoặc bắt đầu lại) tư vấn khi câu nói về quà / đồ chơi cho bé.
     * Tuổi, trai/gái đã biết từ trước (context) thì dùng lại, không hỏi lại.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null
     */
    public function start(ChatMessage $chat, array $context): ?array
    {
        if (! $chat->has(self::GIFT_WORDS)) {
            return null;
        }

        // Nêu thương hiệu / tên cụ thể / "đang giảm giá" → là tìm hàng bình thường.
        $filters = $this->search->parse(clone $chat);
        if ($filters['brand'] || $filters['q'] || $filters['on_sale']) {
            return null;
        }

        $inGift = ! empty($context['gift']);
        $priceGiven = $filters['price_min'] !== null || $filters['price_max'] !== null;
        $state = [
            ...ProductSearch::filtersOf([]),
            'min_age' => $filters['min_age'] ?? $context['min_age'] ?? null,
            'gender' => $this->gender($chat) ?? $context['gender'] ?? null,
            'category' => $filters['category'],
            'price_min' => $priceGiven ? $filters['price_min'] : ($inGift ? $context['price_min'] ?? null : null),
            'price_max' => $priceGiven ? $filters['price_max'] : ($inGift ? $context['price_max'] ?? null : null),
        ];
        // Chỉ giữ các bước "đã bỏ qua" về bé (tuổi, trai/gái); sở thích, ngân sách hỏi lại cho món quà mới.
        $done = $inGift ? array_values(array_intersect($context['done'] ?? [], ['age', 'gender'])) : [];

        return $this->resume($state, $done, $chat->text);
    }

    /**
     * Khách trả lời câu bot vừa hỏi (context.ask), hoặc nêu thêm thông tin về bé giữa chừng.
     * Không liên quan → null (xử lý như câu bình thường).
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null
     */
    public function answer(ChatMessage $chat, array $context): ?array
    {
        if (empty($context['gift'])) {
            return null;
        }

        // Tư vấn xong rồi mà khách gõ thêm một con số → số nhỏ là tuổi, số lớn là ngân sách ("500" = 500k).
        $bare = $chat->bareNumber();
        $ask = $context['ask'] ?? ($bare !== null ? ($bare <= 18 ? 'age' : 'budget') : null);
        if ($ask === null) {
            return null;
        }

        $state = [...ProductSearch::filtersOf($context), 'gender' => $context['gender'] ?? null];
        $done = $context['done'] ?? [];
        $skip = $chat->has(self::SKIP);
        $probe = clone $chat;

        // Thông tin về bé nêu ở bất kỳ bước nào ("bé gái 7 tuổi") đều ghi nhận.
        $learned = false;
        if ($gender = $this->gender($chat)) {
            [$state['gender'], $learned] = [$gender, true];
        }
        // Một con số trơn: là tuổi nếu đang hỏi tuổi, hoặc chưa biết tuổi và không phải đang hỏi ngân sách.
        $bareIsAge = $ask === 'age' || ($ask !== 'budget' && $state['min_age'] === null);
        $age = $probe->age() ?? ($bareIsAge ? $bare : null);
        if ($age !== null && $age <= 99) {
            [$state['min_age'], $learned] = [$age, true];
        }

        $answered = match ($ask) {
            'age' => $age !== null,
            'gender' => $gender !== null,
            'interest' => $this->readInterest($probe, $state, $skip || $learned),
            'budget' => $this->readBudget($probe, $state),
            default => false,
        };

        if (! $answered && $skip) {
            $done[] = $ask;
            if ($ask === 'gender') {
                $state['gender'] = 'any';
            }
        } elseif (! $answered && ! $learned) {
            return null;
        }

        return $this->resume($state, $done, $chat->text);
    }

    /**
     * Hỏi bước còn thiếu đầu tiên; đủ hết thì đưa danh sách quà.
     *
     * @param  array<string, mixed>  $state
     * @param  list<string>  $done  bước đã trả lời hoặc đã bỏ qua
     * @return array<string, mixed>
     */
    private function resume(array $state, array $done, string $seed): array
    {
        $known = [
            'age' => $state['min_age'] !== null,
            'gender' => $state['gender'] !== null,
            'interest' => $state['category'] !== null || $state['q'] !== null,
            'budget' => $state['price_min'] !== null || $state['price_max'] !== null,
        ];
        $done = array_values(array_filter(self::STEPS, fn (string $step) => $known[$step] || in_array($step, $done, true)));
        $next = collect(self::STEPS)->first(fn (string $step) => ! in_array($step, $done, true));
        $state = [...$state, 'gift' => true, 'done' => $done];
        $kid = Str::ucfirst($this->kid($state)).($state['min_age'] !== null ? " {$state['min_age']} tuổi" : '');

        return match ($next) {
            'age' => $this->askOrShow($state, 'age', Reply::pick([
                'Mình giúp bạn chọn quà cho '.$this->kid($state).' nhé! '.Str::ucfirst($this->kid($state)).' bao nhiêu tuổi rồi? Mình chọn đồ hợp lứa tuổi cho an toàn.',
                'Để chọn quà cho '.$this->kid($state).' cho chuẩn, bạn cho mình biết bé mấy tuổi nhé?',
            ], $seed), self::AGE_CHIPS),
            'gender' => $this->askOrShow($state, 'gender',
                'Bé là bé trai hay bé gái nè? Mình sẽ ưu tiên gợi ý loại bé hay thích hơn.', self::GENDER_CHIPS),
            'interest' => $this->askOrShow($state, 'interest', Reply::pick([
                "{$kid} thích loại nào nhất? Chọn bên dưới, hoặc gõ tên nhân vật / loại đồ chơi bé thích nhé.",
                "{$kid} mê món gì nè? Bạn chọn một loại bên dưới hoặc gõ tên nhân vật bé thích nhé.",
            ], $seed), $this->interestChips($state['gender'])),
            'budget' => $this->askOrShow($state, 'budget', 'Bạn định chi khoảng bao nhiêu để mình lọc tiếp?', self::BUDGET_CHIPS),
            default => $this->finish($state),
        };
    }

    /**
     * Đủ thông tin → danh sách quà. Không có món nào trong ngân sách → đưa mấy món rẻ nhất còn lại thay vì bỏ khách giữa chừng.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function finish(array $state): array
    {
        $filters = $this->withPreference(ProductSearch::filtersOf($state), $state);
        $extra = ['gift' => true, 'gender' => $state['gender'], 'done' => $state['done']];
        $reply = $this->search->show($filters, 'Quà hợp cho '.$this->kid($state).' —'.$this->search->describe($filters), $extra);

        $hasBudget = $filters['price_min'] !== null || $filters['price_max'] !== null;
        if ($reply['products'] !== [] || ! $hasBudget) {
            return $reply;
        }

        $cheapest = $this->search->show([...$filters, 'price_min' => null, 'price_max' => null, 'sort' => 'price_asc'],
            'Chưa có món nào'.$this->search->describe($filters).'. Đây là mấy món rẻ nhất còn lại hợp với '.$this->kid($state), $extra,
            suggestions: ['Sao cũng được', 'Từ 300k đến 700k', 'Từ 700k đến 1.5 triệu', 'Có cái nào xịn hơn không?']);
        // Giữ ngân sách khách đã chọn trong trí nhớ (danh sách chỉ là gợi ý thay thế).
        $cheapest['context'] = [...$cheapest['context'], 'price_min' => $filters['price_min'], 'price_max' => $filters['price_max'], 'sort' => null];

        return $cheapest['products'] !== [] ? $cheapest : $reply;
    }

    /**
     * Chưa chọn loại → bỏ phụ kiện (không phải món làm quà cho bé); biết bé trai / gái thì xếp các loại bé hay thích lên đầu
     * và lọc theo products.gender (ProductSearch::query).
     *
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function withPreference(array $filters, array $state): array
    {
        if ($filters['category'] !== null || $filters['q'] !== null) {
            return $filters;
        }

        $order = self::INTEREST_ORDER[$state['gender'] ?? ''] ?? null;

        return [...$filters, 'gender' => $state['gender'] ?? null, 'not_category' => 'phu-kien', 'prefer' => $order ? array_slice($order, 0, 3) : null];
    }

    /**
     * Đã biết tuổi / sở thích / ngân sách → cho xem luôn vài món rồi hỏi tiếp; chưa biết gì hoặc không có món nào → chỉ hỏi.
     *
     * @param  array<string, mixed>  $state
     * @param  list<string>  $chips
     * @return array<string, mixed>
     */
    private function askOrShow(array $state, string $ask, string $question, array $chips): array
    {
        $filters = ProductSearch::filtersOf($state);
        $hasFilters = $filters['min_age'] !== null || $filters['category'] !== null || $filters['q'] !== null
            || $filters['price_min'] !== null || $filters['price_max'] !== null;

        if ($hasFilters) {
            $liked = $filters['category'] ? Category::where('slug', $filters['category'])->value('name') : $filters['q'];
            $intro = 'Mình chọn mấy món bán chạy cho '.$this->kid($state)
                .($filters['min_age'] !== null ? " {$filters['min_age']} tuổi" : '').($liked ? " thích {$liked}" : '')
                .($filters['price_max'] !== null ? ', giá dưới '.Reply::money($filters['price_max']) : '');
            $reply = $this->search->show($this->withPreference($filters, $state), $intro,
                ['gift' => true, 'gender' => $state['gender'], 'done' => $state['done']]);

            if ($reply['products'] !== []) {
                $reply['text'] = "{$intro}. {$question}";
                $reply['context']['ask'] = $ask;
                $reply['suggestions'] = $chips;

                return $reply;
            }
        }

        return Reply::make('ask', $question, context: [...$state, 'ask' => $ask], suggestions: $chips);
    }

    /**
     * Câu trả lời cho "bé thích loại nào?": tên danh mục, hoặc tên nhân vật / loại đồ chơi (tìm theo tên).
     *
     * @param  array<string, mixed>  $state
     */
    private function readInterest(ChatMessage $probe, array &$state, bool $noKeywords): bool
    {
        $category = $probe->takeAlias($this->vocabulary->categoryAliases());
        $q = $category || $noKeywords ? null : ($probe->keywords(ProductSearch::ignoredWords()) ?: null);
        if ($category === null && $q === null) {
            return false;
        }

        [$state['category'], $state['q']] = [$category, $q];

        return true;
    }

    /**
     * Câu trả lời cho ngân sách: "dưới 300k", "từ 300k đến 700k", hoặc chỉ một số ("500" = 500 nghìn).
     *
     * @param  array<string, mixed>  $state
     */
    private function readBudget(ChatMessage $probe, array &$state): bool
    {
        $bare = $probe->bareNumber();
        $price = $probe->priceRange();
        if ($price['min'] === null && $price['max'] === null && $bare !== null) {
            $price['max'] = $bare < 1000 ? $bare * 1000 : $bare;
        }
        if ($price['min'] === null && $price['max'] === null) {
            return false;
        }

        [$state['price_min'], $state['price_max']] = [$price['min'], $price['max']];

        return true;
    }

    /**
     * Tên danh mục làm nút chọn sở thích; biết trai/gái thì đổi thứ tự cho hợp.
     *
     * @return list<string>
     */
    private function interestChips(?string $gender): array
    {
        $categories = $this->vocabulary->interestCategories();
        $order = array_flip(self::INTEREST_ORDER[$gender] ?? array_keys($categories));
        uksort($categories, fn (string $a, string $b) => ($order[$a] ?? 99) <=> ($order[$b] ?? 99));

        return [...array_slice(array_values($categories), 0, 5), self::SKIP_CHIP];
    }

    private function gender(ChatMessage $chat): ?string
    {
        $girl = $chat->has(self::GIRL);
        $boy = $chat->has(self::BOY);

        // "trai gái gì cũng được", "cho cả bé trai và bé gái" → không quan trọng.
        return match (true) {
            $girl && $boy => 'any',
            $girl => 'girl',
            $boy => 'boy',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function kid(array $state): string
    {
        return match ($state['gender'] ?? null) {
            'boy' => 'bé trai',
            'girl' => 'bé gái',
            default => 'bé',
        };
    }
}
