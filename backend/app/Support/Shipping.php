<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Phí ship theo vùng và cân nặng: so tỉnh/thành nhận hàng với tỉnh/thành của cửa hàng
 * → cùng tỉnh / cùng miền / khác miền,
 * cộng thêm theo kg, trừ freeship cho đơn đủ tiền. Giá từng mức và tỉnh của shop admin sửa ở Cài đặt cửa hàng.
 */
class Shipping
{
    public const ZONES = [
        'same_province' => 'Cùng tỉnh/thành',
        'same_region' => 'Cùng miền',
        'other_region' => 'Khác miền',
    ];

    /** Cách gọi khác khách hay gõ với chatbot (không dấu). */
    private const ALIASES = [
        'hcm' => ['tphcm', 'tp hcm', 'hcm', 'sai gon', 'sg', 'ho chi minh'],
        'ha-noi' => ['hn'],
    ];

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(config('provinces'));
    }

    public static function name(?string $province): ?string
    {
        return $province === null ? null : (config("provinces.{$province}")[0] ?? null);
    }

    public static function zone(string $province): string
    {
        $shop = ShopSettings::shipping()['province'];

        return match (true) {
            $province === $shop => 'same_province',
            config("provinces.{$province}")[1] === config("provinces.{$shop}")[1] => 'same_region',
            default => 'other_region',
        };
    }

    /**
     * Phí ship một đơn: phí vùng (gồm 1kg đầu) + mỗi kg thêm, rồi trừ freeship nếu đủ tiền hàng.
     *
     * @param  int  $weight  gram, xem Product::shippingWeight()
     * @return array{original: int, discount: int, fee: int} fee = số khách trả
     */
    public static function quote(string $province, int $weight = 0, int $subtotal = 0): array
    {
        $settings = ShopSettings::shipping();
        $zone = self::zone($province);

        $extraKg = max(0, (int) ceil($weight / 1000) - 1);
        $original = $settings[$zone] + $extraKg * $settings["extra_{$zone}"];

        $free = $settings['free_from'] !== null && $subtotal >= $settings['free_from'];
        $discount = $free ? min($original, $settings['free_max'] ?? $original) : 0;

        return ['original' => $original, 'discount' => $discount, 'fee' => $original - $discount];
    }

    /**
     * Freeship đang áp dụng và còn thiếu bao nhiêu tiền hàng; null = shop không bật freeship.
     *
     * @return array{from: int, max: ?int, remaining: int}|null
     */
    public static function freeShipping(int $subtotal): ?array
    {
        ['free_from' => $from, 'free_max' => $max] = ShopSettings::shipping();

        return $from === null ? null : ['from' => $from, 'max' => $max, 'remaining' => max(0, $from - $subtotal)];
    }

    /**
     * Mọi tỉnh/thành kèm vùng và phí cho một giỏ hàng — cho ô chọn ở trang thanh toán.
     * Không truyền gì = phí của đơn tới 1kg.
     *
     * @return list<array{code: string, name: string, zone: array{value: string, label: string}, original: int, discount: int, fee: int}>
     */
    public static function quotes(int $weight = 0, int $subtotal = 0): array
    {
        return array_map(function (string $code) use ($weight, $subtotal) {
            $zone = self::zone($code);

            return [
                'code' => $code,
                'name' => self::name($code),
                'zone' => ['value' => $zone, 'label' => self::ZONES[$zone]],
                ...self::quote($code, $weight, $subtotal),
            ];
        }, self::codes());
    }

    /**
     * Tỉnh/thành được nhắc tới trong câu chat; không có → null.
     */
    public static function mentionedIn(ChatMessage $chat): ?string
    {
        foreach (config('provinces') as $code => [$name]) {
            if ($chat->has([Str::lower(Str::ascii($name, 'vi')), ...self::ALIASES[$code] ?? []])) {
                return $code;
            }
        }

        return null;
    }
}
