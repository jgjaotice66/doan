<?php

namespace App\Services\Chatbot;

use App\Enums\OrderStatus;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use App\Support\ChatMessage;
use App\Support\ShopSettings;

/**
 * Việc của khách với chính tài khoản mình, giống chatbot các sàn: xem giỏ hàng, danh sách yêu thích,
 * gợi ý riêng theo lịch sử mua / yêu thích, hỏi huỷ đơn. Chỉ đọc dữ liệu — thao tác (huỷ, thanh toán) làm ở trang tương ứng.
 */
class AccountAssistant
{
    private const CART = ['gio hang', 'gio cua', 'trong gio', 'xem gio', 'gio do'];

    private const WISHLIST = ['yeu thich', 'da luu', 'wishlist', 'danh sach thich', 'mon da thich'];

    private const FOR_YOU = ['goi y cho toi', 'goi y cho minh', 'goi y cho em', 'danh cho toi', 'danh cho minh', 'hop voi toi',
        'hop voi minh', 'toi nen mua gi', 'minh nen mua gi', 'nen mua gi', 'co gi hay'];

    private const CANCEL = ['huy don', 'huy dat', 'huy order', 'khong mua nua', 'huy mua', 'bo don'];

    public function __construct(private CartService $cart, private ProductSearch $search) {}

    /**
     * @return array<string, mixed>|null
     */
    public function reply(ChatMessage $chat, ?User $user): ?array
    {
        return match (true) {
            $chat->has(self::CANCEL) => $this->cancel($user),
            $chat->has(self::CART) => $this->cart($user),
            $chat->has(self::WISHLIST) => $this->wishlist($user),
            $chat->has(self::FOR_YOU) && $this->isGeneral($chat) => $this->forYou($user),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function cart(?User $user): array
    {
        if (! $user) {
            return $this->loginFirst('cart', 'xem giỏ hàng');
        }

        $summary = $this->cart->summary($user);
        $items = $summary['items']->filter(fn (CartItem $item) => $item->product !== null);

        if ($items->isEmpty()) {
            return Reply::make('cart', 'Giỏ hàng của bạn đang trống. Mình tìm vài món hay ho cho bạn nhé?',
                suggestions: ['Món bán chạy', 'Đang giảm giá', 'Tư vấn quà cho bé']);
        }

        $cards = $items->take(ProductSearch::MAX_PRODUCTS)->map(function (CartItem $item) {
            $card = ProductSearch::cards([$item->product])[0];
            $problem = $item->unavailableReason();
            $card['reason'] = "Số lượng: {$item->quantity}".($problem ? " · {$problem}" : '');

            return $card;
        })->values()->all();

        $text = "Giỏ của bạn có {$summary['count']} sản phẩm, tạm tính ".Reply::money($summary['subtotal'])
            .($summary['shipping_fee'] > 0 ? ' + phí ship '.Reply::money($summary['shipping_fee']) : '')
            .' = '.Reply::money($summary['total']).'.';
        if ($items->count() > count($cards)) {
            $text .= ' Mình hiện '.count($cards).' món đầu, còn lại xem trong trang giỏ hàng.';
        }
        if ($summary['has_unavailable']) {
            $text .= ' Lưu ý: có món hiện không mua được (hết hàng hoặc ngừng bán), bạn kiểm tra lại trong giỏ nhé.';
        }

        return Reply::make('cart', $text, products: $cards,
            link: $summary['has_unavailable'] ? ['label' => 'Mở giỏ hàng', 'to' => '/cart'] : ['label' => 'Thanh toán ngay', 'to' => '/checkout'],
            suggestions: ['Phí ship bao nhiêu?', 'Thanh toán bằng gì?', 'Gợi ý cho tôi thêm vài món']);
    }

    /**
     * @return array<string, mixed>
     */
    private function wishlist(?User $user): array
    {
        if (! $user) {
            return $this->loginFirst('wishlist', 'xem danh sách yêu thích');
        }

        $query = $user->wishlist()->active();
        $total = (clone $query)->count();
        $products = $query->with(['brand', 'category.parent', 'images' => fn ($q) => $q->limit(2)])
            ->orderByPivot('created_at', 'desc')->limit(ProductSearch::MAX_PRODUCTS)->get();

        if ($products->isEmpty()) {
            return Reply::make('wishlist', 'Bạn chưa lưu sản phẩm nào. Bấm biểu tượng trái tim ở sản phẩm để lưu lại xem sau nhé.',
                suggestions: ['Món bán chạy', 'Đang giảm giá', 'Tư vấn quà cho bé']);
        }

        $onSale = $products->filter(fn (Product $p) => $p->sale_price !== null && $p->sale_price < $p->price);
        $soldOut = $products->filter(fn (Product $p) => $p->stock === 0);
        $text = "Bạn đang lưu {$total} sản phẩm.".match (true) {
            $onSale->isNotEmpty() => ' '.$onSale->pluck('name')->join(', ', ' và ').' đang giảm giá — mua ngay kẻo hết nhé!',
            default => '',
        }.($soldOut->isNotEmpty() ? ' '.$soldOut->pluck('name')->join(', ', ' và ').' đang tạm hết hàng.' : '');

        return Reply::make('wishlist', $text, products: ProductSearch::cards($products),
            link: ['label' => 'Xem danh sách yêu thích', 'to' => '/wishlist'],
            context: ['shown' => $products->pluck('id')->all()],
            suggestions: ['So sánh cái 1 và cái 2', 'Cái đầu tiên còn hàng không?', 'Gợi ý cho tôi thêm vài món']);
    }

    /**
     * Gợi ý riêng: món bán chạy cùng danh mục với những gì khách đã mua / yêu thích, bỏ các món đã mua.
     *
     * @return array<string, mixed>
     */
    private function forYou(?User $user): array
    {
        $bought = $user ? Order::query()->whereBelongsTo($user)->where('status', '!=', OrderStatus::Cancelled)
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')->distinct()->pluck('order_items.product_id')->all() : [];
        $liked = $user ? $user->wishlist()->pluck('products.id')->all() : [];
        $categoryIds = Product::withTrashed()->whereKey([...$bought, ...$liked])->distinct()->pluck('category_id')->all();

        $products = $categoryIds === [] ? collect() : $this->search->query(['sort' => 'best_selling'])
            ->whereIn('products.category_id', $categoryIds)
            ->whereNotIn('products.id', [...$bought, ...$liked])
            ->limit(ProductSearch::MAX_PRODUCTS)->get();

        if ($products->isEmpty()) {
            $products = $this->search->query(['sort' => 'best_selling'])->whereNotIn('products.id', $bought)
                ->limit(ProductSearch::MAX_PRODUCTS)->get();
            $text = $user
                ? 'Mình chưa biết nhiều về sở thích của bạn, đây là mấy món bán chạy nhất shop:'
                : 'Bạn đăng nhập thì mình gợi ý được theo những món bạn đã mua và yêu thích. Tạm thời đây là mấy món bán chạy nhất shop:';
        } else {
            $names = Category::whereKey($products->pluck('category_id')->unique())->pluck('name')->join(', ', ' và ');
            $text = "Dựa trên những món bạn đã mua và yêu thích, mình nghĩ bạn sẽ thích mấy món {$names} này:";
        }

        $shown = $products->pluck('id')->all();

        return Reply::make('for_you', $text, products: ProductSearch::cards($products, ['sort' => 'best_selling']),
            context: ['shown' => $shown, 'seen' => $shown],
            suggestions: ['So sánh cái 1 và cái 2', 'Cái đầu tiên còn hàng không?', 'Tư vấn quà cho bé', 'Đang giảm giá']);
    }

    /**
     * @return array<string, mixed>
     */
    private function cancel(?User $user): array
    {
        $hotline = ShopSettings::hotline();
        $rule = 'Bạn tự huỷ được khi đơn còn ở trạng thái “'.OrderStatus::Pending->label().'”: vào chi tiết đơn → bấm “Huỷ đơn”. '
            .'Đơn đã xác nhận hoặc đang giao thì '.($hotline ? 'gọi hotline '.Reply::phone($hotline) : 'liên hệ shop').' để được hỗ trợ. '
            .'Nếu đã chuyển khoản, shop sẽ hoàn tiền cho bạn.';

        if (! $user) {
            return Reply::make('cancel', $rule.' Bạn đăng nhập để mình xem đơn nào còn huỷ được nhé.',
                link: ['label' => 'Đăng nhập', 'to' => '/login']);
        }

        $pending = $user->orders()->where('status', OrderStatus::Pending)->withSum('items as item_count', 'quantity')
            ->latest()->orderByDesc('id')->limit(3)->get();

        return Reply::make('cancel',
            $rule.($pending->isEmpty() ? ' Hiện bạn không có đơn nào đang chờ xác nhận.' : ' Các đơn bạn còn huỷ được:'),
            orders: $pending->map(fn (Order $order) => OrderCard::from($order))->all(),
            link: ['label' => 'Đơn hàng của tôi', 'to' => '/orders']);
    }

    /**
     * @return array<string, mixed>
     */
    private function loginFirst(string $intent, string $action): array
    {
        return Reply::make($intent, "Bạn đăng nhập để {$action} nhé.", link: ['label' => 'Đăng nhập', 'to' => '/login']);
    }

    /**
     * "Gợi ý cho tôi" chung chung (không kèm danh mục, giá, tên…) — có điều kiện thì để bộ tìm sản phẩm lo.
     */
    private function isGeneral(ChatMessage $chat): bool
    {
        $filters = $this->search->parse(clone $chat, Reply::wordsOf(self::FOR_YOU));

        return ! ProductSearch::hasConditions($filters) && $filters['q'] === null;
    }
}
