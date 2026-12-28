<?php

namespace App\Services;

use App\Enums\DeliveryFailReason;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\StockReason;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Shipping;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    /** Bỏ các ký tự dễ nhầm (0/O, 1/I) khỏi mã đơn khách phải gõ khi chuyển khoản. */
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(private StockService $stock) {}

    /**
     * Tạo đơn từ giỏ hàng. Toàn bộ chạy trong 1 transaction: lỗi ở bất kỳ bước nào
     * thì không tạo đơn, không trừ kho, giỏ giữ nguyên.
     *
     * @param  array{recipient_name: string, phone: string, address: string, province: string, note?: ?string, payment_method: string}  $data
     *
     * @throws ValidationException giỏ trống hoặc có sản phẩm không mua được
     */
    public function place(User $user, array $data): Order
    {
        return DB::transaction(function () use ($user, $data) {
            $items = $user->cartItems()->orderBy('product_id')->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['cart' => 'Giỏ hàng đang trống.']);
            }

            $method = PaymentMethod::from($data['payment_method']);
            if ($method === PaymentMethod::Cod && $user->isCodBlocked()) {
                throw ValidationException::withMessages([
                    'payment_method' => 'Tài khoản có nhiều đơn COD không nhận hàng nên tạm thời chỉ đặt được bằng chuyển khoản.',
                ]);
            }

            // Khoá các dòng sản phẩm tới hết transaction: 2 người cùng mua món cuối thì chỉ 1 người được.
            // Khoá theo thứ tự id tăng dần để hai đơn đồng thời không khoá chéo nhau (deadlock).
            $products = Product::withTrashed()
                ->whereKey($items->pluck('product_id'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $this->ensurePurchasable($items, $products);

            $subtotal = $items->sum(fn (CartItem $item) => $item->product->final_price * $item->quantity);
            $weight = $items->sum(fn (CartItem $item) => $item->product->shippingWeight() * $item->quantity);
            $shipping = Shipping::quote($data['province'], $weight, $subtotal);

            $order = $user->orders()->create([
                'code' => $this->generateCode(),
                'recipient_name' => $data['recipient_name'],
                'phone' => $data['phone'],
                'address' => $data['address'],
                'province' => $data['province'],
                'note' => $data['note'] ?? null,
                'subtotal' => $subtotal,
                'shipping_fee' => $shipping['fee'],
                'shipping_discount' => $shipping['discount'],
                'shipping_weight' => $weight,
                'total' => $subtotal + $shipping['fee'],
                'payment_method' => $method,
                'payment_status' => PaymentStatus::Unpaid,
                'status' => OrderStatus::Pending,
            ]);

            foreach ($items as $item) {
                // Chụp lại tên + giá tại thời điểm đặt: sau này sửa sản phẩm, đơn cũ không đổi.
                $order->items()->create([
                    'product_id' => $item->product->id,
                    'product_name' => $item->product->name,
                    'price' => $item->product->final_price,
                    'quantity' => $item->quantity,
                ]);

                $this->stock->decrease($item->product, $item->quantity, StockReason::Order, $order, $user);
            }

            $user->cartItems()->delete();

            return $order;
        });
    }

    /**
     * Chuyển trạng thái đơn theo OrderStatus::allowedNext(). Dùng chung cho khách (huỷ) và admin (task 30).
     *   - Huỷ → hoàn kho từng dòng (reason = cancel).
     *   - Đang giao → tính thêm 1 lần giao.
     *   - Giao thất bại → ghi lý do; kho CHƯA hoàn vì hàng còn ở shipper. Hàng về tới kho thì admin huỷ đơn.
     *   - Hoàn thành + COD → tự đánh dấu đã thanh toán (shipper đã thu tiền).
     *
     * @throws ValidationException chuyển sai luồng
     */
    public function changeStatus(Order $order, OrderStatus $to, User $actor, ?DeliveryFailReason $reason = null, ?string $note = null): Order
    {
        return DB::transaction(function () use ($order, $to, $actor, $reason, $note) {
            // Khoá lại dòng đơn và đọc trạng thái mới nhất: bấm huỷ 2 lần (hoặc khách + admin cùng huỷ)
            // thì lần sau thấy đơn đã huỷ và bị từ chối → kho không bị hoàn 2 lần.
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($to, $locked->allowedNext(), true)) {
                throw ValidationException::withMessages([
                    'status' => $locked->status->canTransitionTo($to)
                        ? 'Đã giao '.Order::MAX_DELIVERY_ATTEMPTS.' lần, không giao lại được nữa. Hãy nhận hàng về kho.'
                        : "Không thể chuyển đơn từ “{$locked->status->label()}” sang “{$to->label()}”.",
                ]);
            }

            if ($to === OrderStatus::Cancelled) {
                $this->restock($locked, $actor);
            }

            if ($to === OrderStatus::Shipping) {
                $locked->delivery_attempts++;
            }
            if ($to === OrderStatus::DeliveryFailed) {
                if (! $reason) {
                    throw ValidationException::withMessages(['reason' => 'Vui lòng chọn lý do giao thất bại.']);
                }
                $locked->fill(['delivery_fail_reason' => $reason, 'delivery_fail_note' => $note, 'delivery_failed_at' => now()]);
            }

            $locked->status = $to;
            if ($to === OrderStatus::Completed) {
                // Doanh thu tính vào ngày hoàn thành.
                $locked->completed_at = now();
                if ($locked->payment_method === PaymentMethod::Cod) {
                    $locked->payment_status = PaymentStatus::Paid;
                }
            }
            $locked->save();

            $order->setRawAttributes($locked->getAttributes(), true);

            return $order;
        });
    }

    /**
     * Admin xác nhận đã nhận tiền chuyển khoản. COD không dùng (tự paid khi hoàn thành),
     * đơn đã huỷ hoặc đã trả rồi thì từ chối.
     *
     * @throws ValidationException đơn không còn chờ tiền chuyển khoản
     */
    public function markPaid(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->awaitsTransfer()) {
                throw ValidationException::withMessages(['payment' => match (true) {
                    $locked->payment_method !== PaymentMethod::BankQr => 'Đơn COD được tự đánh dấu đã thanh toán khi hoàn thành.',
                    $locked->payment_status === PaymentStatus::Paid => 'Đơn này đã được xác nhận thanh toán.',
                    default => 'Đơn đã huỷ, không thể xác nhận thanh toán.',
                }]);
            }

            $locked->payment_status = PaymentStatus::Paid;
            $locked->save();

            $order->setRawAttributes($locked->getAttributes(), true);

            return $order;
        });
    }

    /**
     * Admin ghi nhận đã chuyển trả tiền cho đơn huỷ sau khi khách đã thanh toán (làm thủ công ngoài hệ thống).
     *
     * @throws ValidationException đơn không ở trạng thái cần hoàn tiền
     */
    public function markRefunded(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->needsRefund()) {
                throw ValidationException::withMessages(['payment' => match (true) {
                    $locked->payment_status === PaymentStatus::Refunded => 'Đơn này đã được hoàn tiền.',
                    $locked->payment_status === PaymentStatus::Unpaid => 'Khách chưa thanh toán đơn này, không có gì để hoàn.',
                    default => 'Chỉ hoàn tiền cho đơn đã huỷ.',
                }]);
            }

            $locked->payment_status = PaymentStatus::Refunded;
            $locked->save();

            $order->setRawAttributes($locked->getAttributes(), true);

            return $order;
        });
    }

    /**
     * Khách tự huỷ: chỉ khi đơn còn chờ xác nhận (đã xác nhận thì phải liên hệ cửa hàng).
     *
     * @throws ValidationException đơn không còn ở trạng thái chờ xác nhận
     */
    public function cancelByCustomer(Order $order, User $customer): Order
    {
        if ($order->status !== OrderStatus::Pending) {
            throw ValidationException::withMessages([
                'status' => 'Chỉ huỷ được đơn đang chờ xác nhận. Vui lòng liên hệ cửa hàng để được hỗ trợ.',
            ]);
        }

        // Tiền đã về thì cửa hàng phải hoàn → để cửa hàng huỷ (và nhớ hoàn tiền), khách không tự huỷ.
        if ($order->payment_status === PaymentStatus::Paid) {
            throw ValidationException::withMessages([
                'status' => 'Đơn đã thanh toán, vui lòng liên hệ cửa hàng để huỷ.',
            ]);
        }

        return $this->changeStatus($order, OrderStatus::Cancelled, $customer);
    }

    /**
     * Hoàn kho cho từng dòng của đơn. Sản phẩm đã xoá mềm vẫn hoàn;
     * dòng mất liên kết sản phẩm (product_id = null) thì bỏ qua.
     */
    private function restock(Order $order, User $actor): void
    {
        $items = $order->items()->whereNotNull('product_id')->get();

        $products = Product::withTrashed()
            ->whereKey($items->pluck('product_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($items as $item) {
            if ($product = $products->get($item->product_id)) {
                $this->stock->increase($product, $item->quantity, StockReason::Cancel, $order, $actor);
            }
        }
    }

    /**
     * Kiểm tra lại từng dòng trên dữ liệu vừa khoá (giỏ có thể đã cũ).
     *
     * @param  Collection<int, CartItem>  $items
     * @param  Collection<int, Product>  $products
     */
    private function ensurePurchasable($items, $products): void
    {
        $errors = [];

        foreach ($items as $item) {
            $item->setRelation('product', $products->get($item->product_id));

            if ($reason = $item->unavailableReason()) {
                $name = $item->product?->name ?? "Sản phẩm #{$item->product_id}";
                $errors[] = "{$name}: {$reason}";
            }
        }

        if ($errors) {
            throw ValidationException::withMessages(['items' => $errors]);
        }
    }

    /**
     * Mã đơn dạng TS + yyMMdd + 4 ký tự, ví dụ TS2611035K7Q.
     */
    private function generateCode(): string
    {
        do {
            $suffix = collect(range(1, 4))
                ->map(fn () => self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)])
                ->implode('');
            $code = 'TS'.now()->format('ymd').$suffix;
        } while (Order::where('code', $code)->exists());

        return $code;
    }
}
