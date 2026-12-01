<?php

namespace App\Services\Chatbot;

use App\Models\Order;

/**
 * Thẻ đơn hàng gọn trong tin trả lời chatbot (cần withSum('items as item_count', 'quantity')).
 */
final class OrderCard
{
    /**
     * @return array{code: string, status: array{value: string, label: string}, total: int, item_count: int, created_at: ?string}
     */
    public static function from(Order $order): array
    {
        return [
            'code' => $order->code,
            'status' => ['value' => $order->status->value, 'label' => $order->status->label()],
            'total' => $order->total,
            'item_count' => (int) $order->item_count,
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }
}
