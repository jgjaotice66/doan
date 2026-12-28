<?php

namespace App\Http\Resources;

use App\Models\Order;
use App\Support\Shipping;
use App\Support\VietQr;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // QR chỉ cần khi chọn chuyển khoản, chưa trả tiền và đơn chưa huỷ.
        $needsQr = $this->awaitsTransfer();
        // Trả hàng: chỉ có khi đã tải returnRequests (trang chi tiết đơn), danh sách đơn không cần.
        $withReturns = $this->relationLoaded('returnRequests');
        $returned = $withReturns ? $this->returnedQuantities() : [];

        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => ['value' => $this->status->value, 'label' => $this->status->label()],
            'payment_method' => ['value' => $this->payment_method->value, 'label' => $this->payment_method->label()],
            'payment_status' => ['value' => $this->payment_status->value, 'label' => $this->payment_status->label()],
            'recipient_name' => $this->recipient_name,
            'phone' => $this->phone,
            'address' => $this->fullAddress(),
            'province' => $this->province ? ['code' => $this->province, 'name' => Shipping::name($this->province)] : null,
            'note' => $this->note,
            'subtotal' => $this->subtotal,
            // shipping_fee = khách trả; phí gốc = shipping_fee + shipping_discount (freeship).
            'shipping_fee' => $this->shipping_fee,
            'shipping_discount' => (int) $this->shipping_discount,
            'shipping_weight' => $this->shipping_weight,
            'total' => $this->total,
            // Số lần đã giao + lý do lần giao thất bại gần nhất (null nếu chưa từng thất bại).
            'delivery' => [
                'attempts' => (int) $this->delivery_attempts,
                'max_attempts' => Order::MAX_DELIVERY_ATTEMPTS,
                'fail_reason' => $this->delivery_fail_reason
                    ? ['value' => $this->delivery_fail_reason->value, 'label' => $this->delivery_fail_reason->label()]
                    : null,
                'failed_at' => $this->delivery_failed_at,
            ],
            'item_count' => $this->whenLoaded('items', fn () => (int) $this->items->sum('quantity')),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(
                fn ($item) => (new OrderItemResource($item))->returnable($withReturns ? max(0, $item->quantity - ($returned[$item->id] ?? 0)) : null),
            )),
            'return_deadline' => $this->when($withReturns, fn () => $this->returnDeadline()),
            'can_request_return' => $this->when($withReturns && $this->relationLoaded('items'), fn () => $this->canRequestReturn()),
            'returns' => ReturnRequestResource::collection($this->whenLoaded('returnRequests')),
            'qr_url' => $needsQr ? VietQr::url($this->resource) : null,
            'bank' => $needsQr ? VietQr::bankInfo() : null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
