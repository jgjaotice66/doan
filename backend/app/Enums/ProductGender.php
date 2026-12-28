<?php

namespace App\Enums;

/**
 * Sản phẩm hướng tới bé nào. Chỉ là gợi ý để lọc, không cấm bé nào chơi món gì.
 */
enum ProductGender: string
{
    case Boy = 'boy';
    case Girl = 'girl';
    case Unisex = 'unisex';

    public function label(): string
    {
        return match ($this) {
            self::Boy => 'Bé trai',
            self::Girl => 'Bé gái',
            self::Unisex => 'Cả bé trai và bé gái',
        };
    }
}
