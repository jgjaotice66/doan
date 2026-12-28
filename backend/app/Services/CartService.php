<?php

namespace App\Services;

use App\Models\CartItem;
use App\Models\Product;
use App\Models\User;
use App\Support\Shipping;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class CartService
{
    /**
     * Các dòng trong giỏ, kèm sản phẩm (ảnh đại diện + thương hiệu) để hiển thị.
     *
     * @return Collection<int, CartItem>
     */
    public function items(User $user): Collection
    {
        return $user->cartItems()
            ->with(['product' => fn ($q) => $q->with(['brand', 'category.parent', 'images' => fn ($i) => $i->limit(1)])])
            ->orderBy('id')
            ->get();
    }

    /**
     * Toàn bộ giỏ + tạm tính (chỉ dòng mua được). Phí ship xem shippingQuotes().
     *
     * @return array{items: Collection<int, CartItem>, count: int, subtotal: int, has_unavailable: bool, cod_allowed: bool, shipping_weight: int, free_shipping: array{from: int, max: ?int, remaining: int}|null}
     */
    public function summary(User $user): array
    {
        $items = $this->items($user);
        $available = $this->available($items);
        $subtotal = (int) $available->sum('line_total');

        return [
            'items' => $items,
            'count' => (int) $items->sum('quantity'),
            'subtotal' => $subtotal,
            'has_unavailable' => $available->count() !== $items->count(),
            'cod_allowed' => ! $user->isCodBlocked(),
            'shipping_weight' => $this->shippingWeight($available),
            'free_shipping' => Shipping::freeShipping($subtotal),
        ];
    }

    /**
     * Phí ship của giỏ này tới từng tỉnh/thành (chỉ tính dòng mua được).
     *
     * @return list<array<string, mixed>> xem Shipping::quotes()
     */
    public function shippingQuotes(User $user): array
    {
        $available = $this->available($this->items($user));

        return Shipping::quotes($this->shippingWeight($available), (int) $available->sum('line_total'));
    }

    /**
     * @param  Collection<int, CartItem>  $items
     */
    private function shippingWeight(Collection $items): int
    {
        return (int) $items->sum(fn (CartItem $item) => $item->product->shippingWeight() * $item->quantity);
    }

    /**
     * @param  Collection<int, CartItem>  $items
     * @return Collection<int, CartItem>
     */
    private function available(Collection $items): Collection
    {
        return $items->filter(fn (CartItem $item) => $item->unavailableReason() === null);
    }

    /**
     * Thêm vào giỏ; sản phẩm đã có thì cộng dồn số lượng.
     *
     * @throws ValidationException tổng số lượng vượt tồn kho
     */
    public function add(User $user, Product $product, int $quantity): CartItem
    {
        $item = $user->cartItems()->firstOrNew(['product_id' => $product->id]);
        $existing = $item->exists ? $item->quantity : 0;

        $this->ensureInStock($product, $existing + $quantity, $existing);

        $item->quantity = $existing + $quantity;
        $item->save();

        return $item;
    }

    /**
     * Đặt lại số lượng một dòng.
     *
     * @throws ValidationException số lượng vượt tồn kho
     */
    public function updateQuantity(CartItem $item, int $quantity): CartItem
    {
        $this->ensureInStock($item->product, $quantity);

        $item->update(['quantity' => $quantity]);

        return $item;
    }

    private function ensureInStock(Product $product, int $wanted, int $alreadyInCart = 0): void
    {
        if ($wanted <= $product->stock) {
            return;
        }

        $message = match (true) {
            $product->stock === 0 => 'Sản phẩm đã hết hàng.',
            $alreadyInCart > 0 => "Chỉ còn {$product->stock} sản phẩm trong kho (giỏ của bạn đã có {$alreadyInCart}).",
            default => "Chỉ còn {$product->stock} sản phẩm trong kho.",
        };

        throw ValidationException::withMessages(['quantity' => $message]);
    }
}
