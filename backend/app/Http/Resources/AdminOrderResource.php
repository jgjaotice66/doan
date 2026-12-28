<?php

namespace App\Http\Resources;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Http\Request;

/**
 * Đơn hàng phía admin = dữ liệu khách thấy + tài khoản đặt hàng + các thao tác được phép.
 *
 * @mixin Order
 */
class AdminOrderResource extends OrderResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $order = parent::toArray($request);

        return [
            ...$order,
            // Ghi chú của shipper chỉ cửa hàng xem.
            'delivery' => [...$order['delivery'], 'fail_note' => $this->delivery_fail_note],
            // Danh sách không tải từng dòng hàng, chỉ tổng số lượng (withSum).
            'item_count' => $this->relationLoaded('items')
                ? (int) $this->items->sum('quantity')
                : (int) ($this->items_sum_quantity ?? 0),
            'customer' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                // Chỉ trang chi tiết (đã tải items) mới đếm — danh sách không cần, tránh truy vấn từng dòng.
                ...($this->relationLoaded('items') ? [
                    'failed_deliveries' => $this->user->failedCodOrders()->count(),
                    'cod_blocked' => $this->user->isCodBlocked(),
                ] : []),
            ] : null),
            // Nút chuyển trạng thái trên trang chi tiết = đúng các bước server cho phép.
            'allowed_next' => array_map(
                fn (OrderStatus $status) => ['value' => $status->value, 'label' => $status->label()],
                $this->allowedNext(),
            ),
            'can_mark_paid' => $this->awaitsTransfer(),
            'can_mark_refunded' => $this->needsRefund(),
        ];
    }
}
