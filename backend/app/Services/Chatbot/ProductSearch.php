<?php

namespace App\Services\Chatbot;

use App\Http\Resources\ProductResource;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Queries\ProductFilter;
use App\Support\ChatMessage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

/**
 * Tìm sản phẩm theo câu chat, có nhớ ngữ cảnh:
 * - "còn của Bandai không?" → cộng thêm vào bộ lọc lần trước;
 * - "còn cái rẻ hơn / xịn hơn không?" → dịch khoảng giá;
 * - "xem mẫu khác" → các món chưa xem của cùng bộ lọc;
 * - đổi chủ đề (danh mục/tên mới) → tìm mới, chỉ giữ lại tuổi của bé.
 */
class ProductSearch
{
    /** Số sản phẩm tối đa hiện trong một tin trả lời. */
    public const MAX_PRODUCTS = 4;

    /** Câu có những từ này là đang muốn xem hàng, kể cả khi không nêu tên/giá cụ thể. */
    public const PRODUCT_WORDS = ['mua', 'tim', 'san pham', 'do choi', 'goi y', 'qua', 'tang', 'xem', 'co ban',
        'hang moi', 'ban chay', 'noi bat', 're nhat', 'dat nhat', 'mo hinh'];

    public const SALE_WORDS = ['giam gia', 'khuyen mai', 'dang sale', 'sale', 'dang giam', 'uu dai'];

    public const MORE_WORDS = ['mau khac', 'cai khac', 'mon khac', 'loai khac', 'xem them', 'them mau', 'con nua',
        'khong thich', 'khac nua', 'con gi nua', 'them nua', 'con mau nao'];

    private const CHEAPER = ['re hon', 'mem hon'];

    private const PRICIER = ['xin hon', 'dat hon', 'cao hon', 'tot hon'];

    /** Các khoá bộ lọc lưu trong context. */
    private const FILTER_KEYS = ['q', 'category', 'brand', 'min_age', 'price_min', 'price_max', 'sort', 'on_sale', 'gender'];

    public function __construct(private Vocabulary $vocabulary) {}

    /**
     * Đọc bộ lọc từ câu (không dùng ngữ cảnh). Lưu ý: cắt các phần đã hiểu khỏi $chat.
     *
     * @param  list<string>  $ignore  thêm từ không dùng để tìm theo tên
     * @return array{q: ?string, category: ?string, brand: ?string, min_age: ?int, price_min: ?int, price_max: ?int, sort: ?string, on_sale: bool}
     */
    public function parse(ChatMessage $chat, array $ignore = []): array
    {
        $age = $chat->age();
        $price = $chat->priceRange();
        $category = $chat->takeAlias($this->vocabulary->categoryAliases());
        $brand = $chat->takeAlias($this->vocabulary->brandAliases());

        return [
            'q' => $chat->keywords([...self::ignoredWords(), ...$ignore]) ?: null,
            'category' => $category,
            'brand' => $brand,
            'min_age' => $age,
            'price_min' => $price['min'],
            'price_max' => $price['max'],
            'sort' => match (true) {
                $chat->has(['re nhat', 'gia re', 're re', 're hon', 'binh dan']) => 'price_asc',
                $chat->has(['dat nhat', 'mac nhat', 'xin nhat', 'cao cap', 'xin hon', 'dat hon', 'cao hon']) => 'price_desc',
                $chat->has(['ban chay', 'dang hot', 'hot nhat', 'pho bien', 'nhieu nguoi mua']) => 'best_selling',
                $chat->has(['moi nhat', 'moi ve', 'hang moi']) => 'newest',
                default => null,
            },
            'on_sale' => $chat->has(self::SALE_WORDS),
        ];
    }

    /**
     * Câu có nêu điều kiện lọc nào không (danh mục, giá, tuổi, thương hiệu, sắp xếp, giảm giá)?
     *
     * @param  array<string, mixed>  $filters
     */
    public static function hasConditions(array $filters): bool
    {
        return collect($filters)->only(['category', 'brand', 'min_age', 'price_min', 'price_max', 'sort', 'on_sale'])
            ->contains(fn ($value) => $value !== null && $value !== false);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null null khi câu không giống tìm hàng
     */
    public function reply(ChatMessage $chat, array $context): ?array
    {
        $wantsProducts = $chat->has(self::PRODUCT_WORDS);
        $fresh = $this->parse($chat);
        $previous = self::filtersOf($context);
        $nothingNew = $fresh['category'] === null && $fresh['brand'] === null && $fresh['min_age'] === null && $fresh['q'] === null
            && $fresh['price_min'] === null && $fresh['price_max'] === null;
        $cheaper = $chat->has(self::CHEAPER) && isset($context['min_shown']);
        $pricier = $chat->has(self::PRICIER) && isset($context['max_shown']);

        if (($cheaper || $pricier) && $nothingNew) {
            // "Còn cái rẻ hơn / xịn hơn không?" → giữ bộ lọc cũ, dịch khoảng giá.
            $candidates = [[
                ...$previous,
                'price_min' => $cheaper ? $previous['price_min'] : (int) $context['max_shown'] + 1,
                'price_max' => $cheaper ? (int) $context['min_shown'] - 1 : $previous['price_max'],
                'sort' => $cheaper ? 'price_asc' : 'price_desc',
            ]];
            $wantsProducts = true;
        } elseif (self::hasTopic($previous) && $fresh['category'] === null && $fresh['q'] === null && self::hasConditions($fresh)) {
            // Chỉ nêu thêm điều kiện ("của Bandai thôi", "dưới 500k") → cộng vào bộ lọc cũ; không ra gì thì tìm mới.
            $candidates = [array_replace($previous, array_filter($fresh, fn ($v) => $v !== null && $v !== false)), $fresh];
            $wantsProducts = true;
        } else {
            // Chủ đề mới → tìm mới, nhưng vẫn nhớ tuổi của bé.
            if ($fresh['min_age'] === null && $previous['min_age'] !== null && ($fresh['category'] || $fresh['q'] || $fresh['brand'])) {
                $fresh['min_age'] = $previous['min_age'];
            }
            $candidates = [$fresh];
        }

        $found = null;
        foreach ($candidates as $filters) {
            $result = $this->find($filters, $wantsProducts);
            if ($result && $result['page']->isNotEmpty()) {
                $found = $result;
                break;
            }
            $found ??= $result;
        }

        return $found ? $this->present($found, seed: $chat->text) : null;
    }

    /**
     * "Xem mẫu khác" → các món chưa xem của cùng bộ lọc.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null
     */
    public function more(ChatMessage $chat, array $context): ?array
    {
        $seen = $context['seen'] ?? $context['shown'] ?? [];
        if (! $chat->has(self::MORE_WORDS) || $chat->has([...self::CHEAPER, ...self::PRICIER]) || $seen === []) {
            return null;
        }

        $filters = self::filtersOf($context);
        $page = $this->query($filters)->whereNotIn('products.id', $seen)->paginate(self::MAX_PRODUCTS);

        if ($page->isEmpty()) {
            return Reply::make('products',
                'Mình đã cho bạn xem hết các mẫu'.$this->describe($filters).' rồi. Bạn thử đổi khoảng giá hoặc loại đồ chơi khác nhé.',
                context: [...$context, 'shown' => []],
                suggestions: ['Món bán chạy', 'Đang giảm giá', 'Tư vấn quà cho bé']);
        }

        $count = count($page->items());

        return $this->present(['filters' => $filters, 'asked' => $filters, 'page' => $page], seed: $chat->text, seen: $seen,
            fullText: $page->total() > $count ? "Còn {$page->total()} mẫu nữa, đây là {$count} mẫu tiếp theo:" : "Đây là {$count} mẫu còn lại:");
    }

    /**
     * Tìm theo bộ lọc có sẵn (dùng cho tư vấn quà) và trả lời luôn.
     *
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $extraContext
     * @param  list<string>|null  $suggestions
     * @return array<string, mixed>
     */
    public function show(array $filters, string $intro, array $extraContext = [], ?array $suggestions = null): array
    {
        $filters = [...self::filtersOf([]), ...$filters];
        $filters['sort'] ??= 'best_selling';
        $reply = $this->present($this->find($filters, true), seed: $intro, intro: $intro);
        $reply['context'] = [...Arr::except($reply['context'], ['prefer', 'not_category']), ...$extraContext];
        if ($suggestions !== null) {
            $reply['suggestions'] = $suggestions;
        }

        return $reply;
    }

    /**
     * Thẻ sản phẩm kèm một dòng lý do vì sao bot gợi ý (giảm giá, sắp hết, hợp tuổi, bán chạy…).
     *
     * @param  iterable<Product>  $products
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public static function cards(iterable $products, array $filters = []): array
    {
        return collect($products)
            ->map(fn (Product $product) => [...(new ProductResource($product))->resolve(), 'reason' => self::reason($product, $filters)])
            ->values()
            ->all();
    }

    /**
     * Query sản phẩm đang bán theo bộ lọc của bot. Tuổi = "phù hợp với bé X tuổi" (min_age ≤ X).
     * Bé trai / gái chỉ dùng khi khách chưa nêu loại hay tên cụ thể: bé gái thích Gundam thì vẫn phải thấy Gundam.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Product>
     */
    public function query(array $filters): Builder
    {
        $query = Product::query()
            ->active()
            ->with(['brand', 'category.parent', 'images' => fn ($q) => $q->limit(2)])
            ->when(($filters['min_age'] ?? null) !== null, fn (Builder $q) => $q->where('min_age', '<=', $filters['min_age']))
            ->when($filters['on_sale'] ?? false, fn (Builder $q) => $q->whereNotNull('sale_price')->whereColumn('sale_price', '<', 'price'))
            ->when($filters['not_category'] ?? null, fn (Builder $q, string $slug) => $q->whereDoesntHave('category', fn (Builder $c) => $c
                ->where('slug', $slug)->orWhereHas('parent', fn (Builder $p) => $p->where('slug', $slug))))
            // Ưu tiên một số danh mục lên đầu (tư vấn quà biết bé trai / gái) — chỉ xếp trước, không loại món nào.
            ->when($filters['prefer'] ?? null, fn (Builder $q, array $slugs) => $q->orderByRaw(
                'FIELD((SELECT COALESCE(parent.slug, c.slug) FROM categories c LEFT JOIN categories parent ON parent.id = c.parent_id'
                .' WHERE c.id = products.category_id), '.implode(', ', array_fill(0, count($slugs), '?')).') DESC',
                array_reverse($slugs),
            ));

        $specific = ($filters['category'] ?? null) !== null || ($filters['q'] ?? null) !== null;
        $gender = $filters['gender'] ?? null;

        return ProductFilter::apply($query, [
            'gender' => ! $specific && in_array($gender, ['boy', 'girl'], true) ? $gender : null,
            'q' => $filters['q'] ?? null,
            'category' => $filters['category'] ?? null,
            'brand' => ($filters['brand'] ?? null) ? [$filters['brand']] : null,
            'price_min' => $filters['price_min'] ?? null,
            'price_max' => $filters['price_max'] ?? null,
            'sort' => $filters['sort'] ?? 'newest',
        ]);
    }

    /**
     * " thuộc Gundam / Gunpla, giá dưới 800.000đ" — mô tả lại bộ lọc bot đã hiểu.
     *
     * @param  array<string, mixed>  $filters
     */
    public function describe(array $filters): string
    {
        $parts = array_filter([
            ($filters['q'] ?? null) ? "khớp “{$filters['q']}”" : null,
            ($filters['category'] ?? null) ? 'thuộc '.Category::where('slug', $filters['category'])->value('name') : null,
            ($filters['brand'] ?? null) ? 'của '.Brand::where('slug', $filters['brand'])->value('name') : null,
            ($filters['min_age'] ?? null) !== null ? "hợp với bé {$filters['min_age']} tuổi" : null,
            ($filters['on_sale'] ?? false) ? 'đang giảm giá' : null,
            match (true) {
                ($filters['price_min'] ?? null) !== null && ($filters['price_max'] ?? null) !== null => 'giá từ '.Reply::money($filters['price_min']).' đến '.Reply::money($filters['price_max']),
                // 499.999 (sau "rẻ hơn") đọc thành "dưới 500.000đ".
                ($filters['price_max'] ?? null) !== null => 'giá dưới '.Reply::money($filters['price_max'] % 1000 === 999 ? $filters['price_max'] + 1 : $filters['price_max']),
                ($filters['price_min'] ?? null) !== null => 'giá từ '.Reply::money($filters['price_min']),
                default => null,
            },
        ]);

        return $parts ? ' '.implode(', ', $parts) : '';
    }

    /**
     * Bộ lọc đang lưu trong context (thiếu khoá nào thì null).
     *
     * @param  array<string, mixed>  $context
     * @return array{q: ?string, category: ?string, brand: ?string, min_age: ?int, price_min: ?int, price_max: ?int, sort: ?string, on_sale: bool}
     */
    public static function filtersOf(array $context): array
    {
        $filters = [];
        foreach (self::FILTER_KEYS as $key) {
            $filters[$key] = $context[$key] ?? null;
        }
        $filters['on_sale'] = (bool) $filters['on_sale'];

        return $filters;
    }

    /**
     * Từ đã dùng để nhận ý định — không đưa vào từ khoá tìm theo tên.
     *
     * @return list<string>
     */
    public static function ignoredWords(): array
    {
        return Reply::wordsOf([...self::PRODUCT_WORDS, ...self::SALE_WORDS, ...self::MORE_WORDS,
            'xin chao', 'chao', 'hello', 'hi', 'hey', 'alo', 'cam on', 'thank', 'thanks', 'ok']);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{filters: array<string, mixed>, asked: array<string, mixed>, page: LengthAwarePaginator<int, Product>}|null
     */
    private function find(array $filters, bool $wantsProducts): ?array
    {
        $hasConditions = self::hasConditions(array_replace($filters, ['sort' => null]));
        if (! $hasConditions && $filters['q'] === null && ! $wantsProducts) {
            return null;
        }

        // Hỏi chung chung ("gợi ý quà tặng") → món bán chạy.
        if (! $hasConditions && $filters['q'] === null) {
            $filters['sort'] ??= 'best_selling';
        }

        $asked = $filters;
        $page = $this->query($filters)->paginate(self::MAX_PRODUCTS);

        // Từ khoá không khớp tên nào → nới dần: bỏ danh mục ("figure one piece" có thể nằm ở Anime Figure),
        // rồi bỏ từ khoá nếu vẫn còn điều kiện khác (giá, tuổi…) hoặc khách đang hỏi xem hàng.
        if ($page->isEmpty() && $filters['q'] !== null) {
            $relaxations = array_filter([
                $filters['category'] !== null ? ['category' => null] : null,
                $hasConditions || $wantsProducts ? ['q' => null] : null,
            ]);
            foreach ($relaxations as $relaxation) {
                $candidate = array_replace($filters, $relaxation);
                if ($candidate['q'] === null && ! $hasConditions) {
                    $candidate['sort'] ??= 'best_selling';
                }
                $candidatePage = $this->query($candidate)->paginate(self::MAX_PRODUCTS);
                if ($candidatePage->isNotEmpty()) {
                    [$filters, $page] = [$candidate, $candidatePage];
                    break;
                }
            }
        }

        // Chỉ có từ lạ (không danh mục/giá/tuổi) mà tìm không ra → coi như không hiểu.
        if ($page->isEmpty() && ! $hasConditions && ! $wantsProducts) {
            return null;
        }

        return ['filters' => $filters, 'asked' => $asked, 'page' => $page];
    }

    /**
     * @param  array{filters: array<string, mixed>, asked: array<string, mixed>, page: LengthAwarePaginator<int, Product>}  $result
     * @param  list<int>  $seen  id đã xem trước đó (khi "xem mẫu khác")
     * @param  string|null  $intro  câu mở đầu thay cho "Mình tìm được N sản phẩm…"
     * @param  string|null  $fullText  thay toàn bộ lời dẫn
     * @return array<string, mixed>
     */
    private function present(array $result, string $seed, array $seen = [], ?string $intro = null, ?string $fullText = null): array
    {
        ['filters' => $filters, 'asked' => $asked, 'page' => $page] = $result;
        $products = collect($page->items());
        $description = $this->describe($filters);

        if ($products->isEmpty()) {
            return Reply::make('products',
                "Hiện chưa có sản phẩm nào{$description}. Bạn thử nới khoảng giá hoặc đổi từ khoá xem sao nhé.",
                context: $filters,
                suggestions: ['Món bán chạy', 'Đang giảm giá', 'Tư vấn quà cho bé', 'Gọi hotline']);
        }

        $total = $page->total();
        $count = $products->count();
        $shown = $products->pluck('id')->all();
        $seen = array_slice(array_values(array_unique([...$seen, ...$shown])), -60);

        if ($fullText !== null) {
            $text = $fullText;
        } else {
            $intro = match (true) {
                $asked['q'] !== $filters['q'] => "Mình không thấy món nào khớp “{$asked['q']}”, nhưng có {$total} sản phẩm{$description}",
                $intro !== null => $intro,
                default => Reply::pick([
                    "Mình tìm được {$total} sản phẩm{$description}",
                    "Shop đang có {$total} sản phẩm{$description}",
                    "Có {$total} sản phẩm{$description} nè",
                ], $seed),
            };
            $text = $total > $count ? "{$intro}. Đây là {$count} món {$this->sortLabel($filters['sort'])}:" : "{$intro}:";
        }

        $prices = $products->map(fn (Product $p) => $p->final_price);

        return Reply::make('products', $text,
            products: self::cards($products, $filters),
            link: ['label' => $total > $count ? "Xem tất cả {$total} sản phẩm" : 'Mở trang sản phẩm', 'to' => $this->listUrl($filters)],
            context: [...$filters, 'min_shown' => $prices->min(), 'max_shown' => $prices->max(), 'shown' => $shown, 'seen' => $seen],
            suggestions: array_values(array_filter([
                $count >= 2 ? 'So sánh cái 1 và cái 2' : 'Cái đầu tiên còn hàng không?',
                $count >= 2 ? 'Cái đầu tiên còn hàng không?' : null,
                $total > count($seen) ? 'Xem mẫu khác' : null,
                'Còn cái nào rẻ hơn không?',
                'Có cái nào xịn hơn không?',
            ])),
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private static function reason(Product $product, array $filters): ?string
    {
        $tags = [];
        if ($product->sale_price !== null && $product->sale_price < $product->price) {
            $tags[] = 'Giảm '.(int) round((1 - $product->sale_price / $product->price) * 100).'%';
        }
        if ($product->stock === 0) {
            $tags[] = 'Tạm hết hàng';
        } elseif ($product->isLowStock()) {
            $tags[] = "Chỉ còn {$product->stock} cái";
        }
        if (($filters['min_age'] ?? null) !== null) {
            $tags[] = $product->min_age > 0 ? "Hợp bé từ {$product->min_age} tuổi" : 'Mọi lứa tuổi';
        }
        if (($filters['sort'] ?? null) === 'best_selling' && (int) $product->sold_quantity > 0) {
            $tags[] = "Đã bán {$product->sold_quantity}";
        }
        if ($product->is_featured) {
            $tags[] = 'Shop đề xuất';
        }

        return $tags ? implode(' · ', array_slice($tags, 0, 2)) : null;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private static function hasTopic(array $filters): bool
    {
        return $filters['category'] !== null || $filters['q'] !== null || $filters['brand'] !== null || $filters['on_sale'];
    }

    /**
     * Link "Xem tất cả" sang trang danh sách (cùng tên tham số với ProductListPage).
     * Độ tuổi không đưa vào: trang danh sách lọc đúng nhóm tuổi, còn bot lọc "phù hợp với tuổi".
     *
     * @param  array<string, mixed>  $filters
     */
    private function listUrl(array $filters): string
    {
        $query = http_build_query(array_filter([
            'q' => $filters['q'],
            'category' => $filters['category'],
            'brand' => $filters['brand'],
            'price_min' => $filters['price_min'],
            'price_max' => $filters['price_max'],
            'sort' => $filters['sort'] === 'newest' ? null : $filters['sort'],
        ], fn ($value) => $value !== null), '', '&', PHP_QUERY_RFC3986);

        return '/products'.($query !== '' ? "?{$query}" : '');
    }

    private function sortLabel(?string $sort): string
    {
        return match ($sort) {
            'price_asc' => 'rẻ nhất',
            'price_desc' => 'giá cao nhất',
            'best_selling' => 'bán chạy nhất',
            default => 'mới nhất',
        };
    }
}
