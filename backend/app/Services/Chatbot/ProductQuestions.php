<?php

namespace App\Services\Chatbot;

use App\Enums\ProductGender;
use App\Models\Product;
use App\Support\ChatMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Câu hỏi về MỘT sản phẩm cụ thể ("còn hàng không?", "cái thứ 2 giá bao nhiêu?", "so sánh cái 1 và 2", "có món nào tương tự?").
 *
 * Sản phẩm được hỏi tìm theo thứ tự: vị trí trong danh sách vừa hiện → "nó/cái này" (món đang bàn hoặc đang mở)
 * → tên sản phẩm trong câu → sản phẩm đang mở. Chỉ trả lời đúng phần được hỏi.
 */
class ProductQuestions
{
    /** @var array<string, list<string>> */
    private const ASPECTS = [
        'stock' => ['con hang', 'het hang', 'con khong', 'con bao nhieu', 'so luong', 'con san', 'co san', 'con ban', 'con mau'],
        'age' => ['may tuoi', 'tuoi nao', 'bao nhieu tuoi', 'do tuoi', 'hop be', 'phu hop', 'choi duoc khong', 'lua tuoi'],
        'price' => ['gia', 'bao nhieu tien', 'khuyen mai', 'giam gia', 'sale', 'giam bao nhieu'],
        'brand' => ['hang nao', 'thuong hieu', 'hang gi', 'cua hang nao', 'nha san xuat', 'xuat xu', 'chinh hang', 'cua ai'],
        'detail' => ['mo ta', 'chi tiet', 'thong tin', 'nhu the nao', 'review', 'gioi thieu', 'ra sao', 'the nao', 'co dep',
            'chat luong', 'co tot', 'kich thuoc', 'to khong', 'lon khong', 'gom nhung gi', 'co gi dac biet'],
    ];

    private const COMPARE = ['so sanh', 'khac nhau', 'khac gi', 'nen chon', 'nen lay', 'nen mua cai nao', 'cai nao tot hon', 'hay hon'];

    private const SIMILAR = ['tuong tu', 'giong vay', 'giong cai', 'giong nhu', 'cung loai', 'na na', 'kieu nhu', 'giong giong'];

    private const TOO_PRICEY = ['dat qua', 'mac qua', 'hoi dat', 'dat the', 'dat vay', 'dat ghe', 'vuot ngan sach', 'khong du tien'];

    private const POINTERS = ['cai nay', 'con nay', 'mon nay', 'bo nay', 'san pham nay', 'mau nay', 'em nay', 'no', 'cai do',
        'con do', 'mon do', 'mau do', 'cai kia', 'hop nay'];

    public function __construct(private ProductSearch $search) {}

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null null khi câu không hỏi về sản phẩm cụ thể
     */
    public function reply(ChatMessage $chat, array $context, ?Product $page): ?array
    {
        $aspects = $this->aspects($chat);
        $compare = $chat->has(self::COMPARE);
        $similar = $chat->has(self::SIMILAR);
        $pointer = $chat->has(self::POINTERS);
        $positions = $chat->positions();
        $referenced = $this->byPosition($positions, $context['shown'] ?? []);
        $focus = $this->find($context['focus'] ?? null) ?? $page;

        // "Đắt quá" khi đang bàn về một món → gợi ý món cùng loại rẻ hơn.
        $subject = $referenced->first() ?? $focus;
        if ($subject && $chat->has(self::TOO_PRICEY)) {
            return $this->similar($subject, $context, cheaperOnly: true);
        }

        if ($compare) {
            $pair = match (true) {
                $referenced->count() >= 2 => $referenced->take(2),
                $referenced->count() === 1 && $focus && $focus->isNot($referenced->first()) => collect([$focus, $referenced->first()]),
                default => $this->byPosition([1, 2], $context['shown'] ?? []),
            };

            return $pair->count() === 2
                ? $this->compare($pair->values(), $context)
                : Reply::make('clarify', 'Bạn muốn so sánh 2 món nào? Tìm sản phẩm trước rồi gõ “so sánh cái 1 và cái 2” nhé.',
                    suggestions: ['Gundam dưới 1 triệu', 'Món bán chạy', 'Đang giảm giá']);
        }

        if ($aspects === [] && ! $similar && ! $pointer && $referenced->isEmpty()) {
            return null;
        }

        // Câu có điều kiện lọc ("gundam giá rẻ", "đồ đang giảm giá") là đang tìm hàng, trừ khi chỉ rõ món nào.
        $probe = clone $chat;
        $filters = $this->search->parse($probe, Reply::wordsOf([...array_merge(...array_values(self::ASPECTS)), ...self::SIMILAR, ...self::POINTERS]));
        $pointsAtOne = $referenced->isNotEmpty() || ($pointer && $focus);
        if (! $pointsAtOne && ProductSearch::hasConditions($filters)) {
            return null;
        }

        $product = $referenced->first()
            ?? ($pointer ? $focus : null)
            ?? ($filters['q'] !== null ? $this->byName($filters['q']) : null)
            ?? ($filters['q'] === null ? $focus : null);

        if (! $product) {
            if ($filters['q'] !== null || $aspects === []) {
                return null;
            }

            return Reply::make('clarify', 'Bạn đang hỏi về món nào? Gõ tên sản phẩm (VD “RX-78 còn hàng không?”), hoặc mở trang sản phẩm rồi hỏi mình nhé.',
                suggestions: ['Món bán chạy', 'Đang giảm giá', 'Tư vấn quà cho bé']);
        }

        return $similar ? $this->similar($product, $context) : $this->answer($product, $aspects, $context, $chat->text);
    }

    /**
     * @return list<string>
     */
    private function aspects(ChatMessage $chat): array
    {
        $found = [];
        foreach (self::ASPECTS as $aspect => $phrases) {
            if ($chat->has($phrases)) {
                $found[] = $aspect;
            }
        }

        // "bao nhiêu" đứng riêng là hỏi giá — trừ "bao nhiêu tuổi", "còn bao nhiêu".
        if (! in_array('price', $found, true) && $chat->has(['bao nhieu']) && ! $chat->has(['bao nhieu tuoi', 'con bao nhieu'])) {
            $found[] = 'price';
        }

        return $found;
    }

    /**
     * @param  list<string>  $aspects
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function answer(Product $product, array $aspects, array $context, string $seed): array
    {
        $name = $product->name;
        $sentences = [];
        $kidAge = isset($context['min_age']) ? (int) $context['min_age'] : null;

        // Không hỏi gì cụ thể ("cái thứ 2 thì sao?") → tóm tắt giá, tồn kho, tuổi.
        $aspects = $aspects ?: ['price', 'stock', 'age'];

        foreach ($aspects as $i => $aspect) {
            $subject = $i === 0 ? $name : 'Món này';
            $sentences[] = match ($aspect) {
                'price' => $this->priceSentence($product, $subject, $seed),
                'stock' => match (true) {
                    $product->stock === 0 => ($i === 0 ? 'Rất tiếc, ' : '')."{$subject} đang tạm hết hàng.",
                    $product->isLowStock() => "{$subject} chỉ còn {$product->stock} cái thôi, bạn đặt sớm nhé.",
                    default => Reply::pick(["{$subject} vẫn còn hàng, bạn đặt được ngay.", "{$subject} còn hàng nha, shop giao được liền."], $seed),
                },
                'age' => $this->ageSentence($product, $subject, $kidAge)
                    .($product->gender === ProductGender::Unisex ? '' : ' Shop xếp món này vào nhóm cho '.Str::lower($product->gender->label()).'.'),
                'brand' => $subject.($product->brand ? " là hàng {$product->brand->name} chính hãng" : ' là hàng chính hãng')
                    .($product->category ? ", thuộc danh mục {$product->category->name}." : '.'),
                'detail' => $this->excerpt($product) ?? "{$subject} chưa có mô tả chi tiết, bạn xem ảnh trong trang sản phẩm nhé.",
            };
        }

        $remaining = array_diff(['stock', 'age', 'price', 'detail'], $aspects);
        $suggestions = array_values(array_filter([
            $product->stock === 0 ? 'Có món nào tương tự không?' : null,
            in_array('stock', $remaining, true) ? 'Còn hàng không?' : null,
            in_array('age', $remaining, true) ? 'Hợp bé mấy tuổi?' : null,
            in_array('price', $remaining, true) ? 'Giá bao nhiêu?' : null,
            in_array('detail', $remaining, true) ? 'Giới thiệu sản phẩm này' : null,
            $product->stock > 0 ? 'Có món nào tương tự không?' : null,
        ]));

        return Reply::make('product_info', implode(' ', $sentences),
            products: ProductSearch::cards([$product], $context),
            link: ['label' => 'Xem chi tiết sản phẩm', 'to' => "/products/{$product->slug}"],
            context: [...$context, 'focus' => $product->id],
            suggestions: array_slice($suggestions, 0, 4));
    }

    private function priceSentence(Product $product, string $subject, string $seed): string
    {
        $price = Reply::money($product->final_price);

        if ($product->sale_price !== null && $product->sale_price < $product->price) {
            $percent = (int) round((1 - $product->sale_price / $product->price) * 100);

            return "{$subject} đang giảm {$percent}%, còn {$price} (giá gốc ".Reply::money($product->price).').';
        }

        return Reply::pick(["{$subject} có giá {$price}.", "Giá của {$subject} là {$price}."], $seed);
    }

    private function ageSentence(Product $product, string $subject, ?int $kidAge): string
    {
        if ($product->min_age === 0) {
            return "{$subject} dùng được cho mọi lứa tuổi".($kidAge !== null ? ", bé {$kidAge} tuổi chơi thoải mái." : '.');
        }

        $sentence = "{$subject} hợp với bé từ {$product->min_age} tuổi trở lên";

        return match (true) {
            $kidAge === null => "{$sentence}.",
            $kidAge >= $product->min_age => "{$sentence}, bé {$kidAge} tuổi chơi được nhé.",
            default => "{$sentence}, hơi sớm cho bé {$kidAge} tuổi — có chi tiết nhỏ, bạn cân nhắc giúp mình.",
        };
    }

    /**
     * Đoạn đầu của mô tả (bỏ thẻ HTML), cắt ở khoảng 240 ký tự.
     */
    private function excerpt(Product $product): ?string
    {
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(
            str_replace(['</p>', '<br>', '<br />', '</li>'], ' ', (string) $product->description),
        ))));

        return $text === '' ? null : Str::limit($text, 240, '…', preserveWords: true);
    }

    /**
     * @param  Collection<int, Product>  $pair
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function compare(Collection $pair, array $context): array
    {
        [$a, $b] = [$pair[0], $pair[1]];
        $line = fn (Product $p) => "• {$p->name}: ".implode(' · ', array_filter([
            Reply::money($p->final_price),
            $p->stock === 0 ? 'hết hàng' : ($p->isLowStock() ? "còn {$p->stock} cái" : 'còn hàng'),
            $p->min_age > 0 ? "từ {$p->min_age} tuổi" : 'mọi lứa tuổi',
            $p->brand?->name,
        ]));

        $diff = abs($a->final_price - $b->final_price);
        $cheaper = $a->final_price <= $b->final_price ? $a : $b;
        $notes = [
            $diff === 0 ? 'Hai món cùng giá.' : "{$cheaper->name} rẻ hơn ".Reply::money($diff).'.',
            $a->min_age !== $b->min_age
                ? ($a->min_age < $b->min_age ? $a : $b)->name.' hợp với bé nhỏ tuổi hơn.'
                : null,
            $a->stock === 0 xor $b->stock === 0 ? ($a->stock === 0 ? $a : $b)->name.' đang hết hàng.' : null,
        ];

        return Reply::make('compare', "So sánh nhanh:\n".$line($a)."\n".$line($b)."\n".implode(' ', array_filter($notes)),
            products: ProductSearch::cards([$a, $b], $context),
            context: [...$context, 'focus' => $a->id],
            suggestions: ['Cái đầu tiên còn hàng không?', 'Giới thiệu sản phẩm này', 'Có món nào tương tự không?']);
    }

    /**
     * Cùng danh mục, giá gần nhất (chỉ lấy món rẻ hơn nếu khách chê đắt).
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function similar(Product $product, array $context, bool $cheaperOnly = false): array
    {
        $products = $this->search->query([
            'category' => $product->category?->slug,
            'price_max' => $cheaperOnly ? $product->final_price - 1 : null,
            'sort' => 'newest',
        ])
            ->whereKeyNot($product->id)
            ->reorder()
            // Cột giá là số không âm → ép sang có dấu trước khi trừ, kẻo MySQL báo tràn số.
            ->orderByRaw('ABS(CAST(COALESCE(products.sale_price, products.price) AS SIGNED) - ?)', [$product->final_price])
            ->orderByDesc('products.id')
            ->limit(ProductSearch::MAX_PRODUCTS)
            ->get();

        if ($products->isEmpty()) {
            return Reply::make('similar', $cheaperOnly
                ? "{$product->name} đã là món rẻ nhất trong loại này rồi. Bạn thử xem các món đang giảm giá nhé."
                : "Hiện shop chưa có món nào cùng loại với {$product->name}. Bạn thử xem các món bán chạy nhé.",
                context: [...$context, 'focus' => $product->id],
                suggestions: ['Đang giảm giá', 'Món bán chạy', 'Tư vấn quà cho bé']);
        }

        $shown = $products->pluck('id')->all();

        return Reply::make('similar', $cheaperOnly
            ? "Mấy món cùng loại nhưng rẻ hơn {$product->name} (".Reply::money($product->final_price).'):'
            : "Mấy món cùng loại, giá gần với {$product->name}:",
            products: ProductSearch::cards($products, $context),
            link: $product->category ? ['label' => "Xem thêm {$product->category->name}", 'to' => "/products?category={$product->category->slug}"] : null,
            context: [...$context, 'focus' => $product->id, 'shown' => $shown, 'seen' => $shown],
            suggestions: ['So sánh cái 1 và cái 2', 'Cái đầu tiên còn hàng không?', 'Còn cái nào rẻ hơn không?']);
    }

    /**
     * @param  list<int>  $positions  1-based, -1 = cuối
     * @param  list<int>  $shown
     * @return Collection<int, Product>
     */
    private function byPosition(array $positions, array $shown): Collection
    {
        $ids = array_values(array_filter(array_map(
            fn (int $position) => $position === -1 ? ($shown[count($shown) - 1] ?? null) : ($shown[$position - 1] ?? null),
            $positions,
        )));

        if ($ids === []) {
            return collect();
        }

        $products = $this->base()->whereKey($ids)->get()->keyBy('id');

        return collect($ids)->map(fn (int $id) => $products->get($id))->filter()->values();
    }

    private function byName(string $keywords): ?Product
    {
        $id = $this->search->query(['q' => $keywords, 'sort' => 'best_selling'])->value('products.id');

        return $this->find($id);
    }

    private function find(mixed $id): ?Product
    {
        return $id ? $this->base()->find($id) : null;
    }

    /**
     * @return Builder<Product>
     */
    private function base(): Builder
    {
        return Product::query()->active()->with(['brand', 'category.parent', 'images' => fn ($q) => $q->limit(2)]);
    }
}
