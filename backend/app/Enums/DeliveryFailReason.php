<?php

namespace App\Enums;

/**
 * Lý do giao hàng không thành công (admin chọn khi shipper báo về).
 */
enum DeliveryFailReason: string
{
    case Refused = 'refused';
    case Unreachable = 'unreachable';
    case WrongAddress = 'wrong_address';
    case Rescheduled = 'rescheduled';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Refused => 'Khách từ chối nhận hàng',
            self::Unreachable => 'Không liên lạc được với khách',
            self::WrongAddress => 'Sai địa chỉ hoặc số điện thoại',
            self::Rescheduled => 'Khách hẹn giao ngày khác',
            self::Other => 'Lý do khác',
        };
    }

    /**
     * Các lý do tính là "bom hàng" (lỗi do khách) — đủ số lần thì khoá COD.
     *
     * @return list<self>
     */
    public static function customerFault(): array
    {
        return [self::Refused, self::Unreachable];
    }
}
