<?php

namespace App\Services\Chatbot;

use Illuminate\Support\Str;

/**
 * Dạng chung của mọi câu trả lời chatbot + các hàm định dạng dùng chung.
 */
final class Reply
{
    /** Gợi ý mặc định khi không có gợi ý nào hợp ngữ cảnh hơn. */
    public const SUGGESTIONS = [
        'Gundam dưới 1 triệu',
        'Tư vấn quà cho bé',
        'Đang giảm giá',
        'Đơn hàng của tôi',
        'Chính sách đổi trả',
        'Gọi hotline',
    ];

    /**
     * @param  list<array<string, mixed>>  $products
     * @param  list<array<string, mixed>>  $orders
     * @param  array{label: string, to: string}|null  $link
     * @param  array<string, mixed>|null  $context  null = giữ nguyên ngữ cảnh cũ (ChatbotService tự gắn lại)
     * @param  list<string>|null  $suggestions
     * @return array{intent: string, text: string, products: list<array<string, mixed>>, orders: list<array<string, mixed>>, link: array{label: string, to: string}|null, context: array<string, mixed>|null, suggestions: list<string>}
     */
    public static function make(
        string $intent,
        string $text,
        array $products = [],
        array $orders = [],
        ?array $link = null,
        ?array $context = null,
        ?array $suggestions = null,
    ): array {
        return [
            'intent' => $intent,
            'text' => $text,
            'products' => $products,
            'orders' => $orders,
            'link' => $link,
            'context' => $context,
            'suggestions' => $suggestions ?? self::SUGGESTIONS,
        ];
    }

    /**
     * Chọn một cách nói theo nội dung câu hỏi: cùng câu → cùng trả lời (dễ kiểm thử), câu khác → đổi giọng cho tự nhiên.
     *
     * @param  non-empty-list<string>  $variants
     */
    public static function pick(array $variants, string $seed): string
    {
        return $variants[crc32($seed) % count($variants)];
    }

    public static function money(int $amount): string
    {
        return number_format($amount, 0, ',', '.').'đ';
    }

    /** 0123456789 → "0123 456 789", 19001234 → "1900 1234" (giống formatHotline ở frontend). */
    public static function phone(string $number): string
    {
        return match (true) {
            strlen($number) === 10 => substr($number, 0, 4).' '.substr($number, 4, 3).' '.substr($number, 7),
            Str::startsWith($number, ['1800', '1900']) => substr($number, 0, 4).' '.substr($number, 4),
            default => $number,
        };
    }

    /**
     * Gộp các cụm từ thành danh sách từ đơn (để bỏ khỏi từ khoá tìm kiếm).
     *
     * @param  list<string>  $phrases
     * @return list<string>
     */
    public static function wordsOf(array $phrases): array
    {
        return array_values(array_unique(explode(' ', implode(' ', $phrases))));
    }
}
