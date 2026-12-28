<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Shipping = 'shipping';
    case DeliveryFailed = 'delivery_failed';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Chờ xác nhận',
            self::Confirmed => 'Đã xác nhận',
            self::Shipping => 'Đang giao',
            self::DeliveryFailed => 'Giao thất bại',
            self::Completed => 'Hoàn thành',
            self::Cancelled => 'Đã huỷ',
        };
    }

    /**
     * Luồng trạng thái hợp lệ — quy tắc duy nhất cho cả khách và admin:
     * pending → confirmed → shipping → completed; huỷ được khi pending hoặc confirmed.
     * Khách không nhận: shipping → delivery_failed → giao lại (shipping) hoặc hàng về kho (cancelled, hoàn kho).
     * Giới hạn số lần giao xét ở Order::allowedNext().
     *
     * @return list<self>
     */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Shipping, self::Cancelled],
            self::Shipping => [self::Completed, self::DeliveryFailed],
            self::DeliveryFailed => [self::Shipping, self::Cancelled],
            self::Completed, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedNext(), true);
    }
}
