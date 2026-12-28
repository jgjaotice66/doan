<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Cài đặt cửa hàng admin sửa được. Thứ tự ưu tiên: bảng settings → config/shop.php (.env).
 * Toàn bộ bảng được cache; lưu xong thì xoá cache → lần đọc sau (VD: QR của đơn) thấy giá trị mới ngay.
 */
class ShopSettings
{
    private const CACHE_KEY = 'shop_settings';

    /** Các khoá thông tin chuyển khoản ↔ khoá config mặc định. */
    private const BANK_KEYS = [
        'bank' => 'vietqr.bank',
        'account' => 'vietqr.account',
        'account_name' => 'vietqr.account_name',
    ];

    public static function get(string $key): ?string
    {
        $saved = Cache::rememberForever(self::CACHE_KEY, fn () => Setting::pluck('value', 'key')->all());

        return $saved[$key] ?? config("shop.{$key}");
    }

    /**
     * @return array{bank: string, account: string, account_name: string}
     */
    public static function bankAccount(): array
    {
        return array_map(fn (string $key) => (string) self::get($key), self::BANK_KEYS);
    }

    /**
     * @param  array{bank: string, account: string, account_name: string}  $data
     */
    public static function updateBankAccount(array $data): void
    {
        DB::transaction(function () use ($data) {
            foreach (self::BANK_KEYS as $field => $key) {
                Setting::updateOrCreate(['key' => $key], ['value' => $data[$field]]);
            }
        });

        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Ngưỡng "sắp hết hàng" chung (khi sản phẩm và danh mục không đặt riêng).
     */
    public static function lowStockThreshold(): int
    {
        return (int) self::get('low_stock_threshold');
    }

    /**
     * Số hotline của cửa hàng; null khi chưa đặt (storefront ẩn nút gọi).
     */
    public static function hotline(): ?string
    {
        $hotline = self::get('hotline');

        return $hotline === null || $hotline === '' ? null : $hotline;
    }

    public static function updateHotline(?string $hotline): void
    {
        Setting::updateOrCreate(['key' => 'hotline'], ['value' => $hotline ?? '']);

        Cache::forget(self::CACHE_KEY);
    }

    /** Các mức tiền của phí ship. */
    private const SHIPPING_FEES = [
        'same_province', 'same_region', 'other_region',
        'extra_same_province', 'extra_same_region', 'extra_other_region',
    ];

    /**
     * Tỉnh/thành của cửa hàng, phí ship từng vùng (kg đầu + mỗi kg thêm) và freeship (xem App\Support\Shipping).
     * free_from null = tắt freeship; free_max null = giảm không giới hạn.
     *
     * @return array{province: string, same_province: int, same_region: int, other_region: int, extra_same_province: int, extra_same_region: int, extra_other_region: int, free_from: ?int, free_max: ?int}
     */
    public static function shipping(): array
    {
        $fees = [];
        foreach (self::SHIPPING_FEES as $field) {
            $fees[$field] = (int) self::get("shipping.{$field}");
        }

        return [
            'province' => (string) self::get('shipping.province'),
            ...$fees,
            'free_from' => (int) self::get('shipping.free_from') ?: null,
            'free_max' => (int) self::get('shipping.free_max') ?: null,
        ];
    }

    /**
     * @param  array<string, string|int|null>  $data  cùng các khoá với shipping()
     */
    public static function updateShipping(array $data): void
    {
        DB::transaction(function () use ($data) {
            foreach (['province', ...self::SHIPPING_FEES, 'free_from', 'free_max'] as $field) {
                // Trống lưu thành chuỗi rỗng (không phải null) để không rơi về giá trị trong .env.
                Setting::updateOrCreate(['key' => "shipping.{$field}"], ['value' => (string) $data[$field]]);
            }
        });

        Cache::forget(self::CACHE_KEY);
    }

    public static function updateLowStockThreshold(int $threshold): void
    {
        Setting::updateOrCreate(['key' => 'low_stock_threshold'], ['value' => (string) $threshold]);

        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Danh sách ngân hàng (config shop.banks) dạng [{ code, name }] — cho ô chọn ngân hàng.
     *
     * @return list<array{code: string, name: string}>
     */
    public static function banks(): array
    {
        return collect(config('shop.banks'))
            ->map(fn (string $name, string $code) => ['code' => $code, 'name' => $name])
            ->values()
            ->all();
    }
}
