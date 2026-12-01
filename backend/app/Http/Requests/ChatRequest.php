<?php

namespace App\Http\Requests;

use App\Services\Chatbot\GiftAdvisor;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Một tin nhắn gửi chatbot. `context` là bộ lọc bot trả về ở lần trước, frontend gửi lại nguyên vẹn.
 */
class ChatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:500'],
            // Slug sản phẩm khách đang mở (trang chi tiết) → bot hiểu "cái này".
            'product' => ['nullable', 'string', 'max:255'],
            'context' => ['nullable', 'array'],
            'context.q' => ['nullable', 'string', 'max:100'],
            'context.category' => ['nullable', 'string', 'max:255'],
            'context.brand' => ['nullable', 'string', 'max:255'],
            'context.min_age' => ['nullable', 'integer', 'min:0', 'max:99'],
            'context.price_min' => ['nullable', 'integer', 'min:0'],
            'context.price_max' => ['nullable', 'integer', 'min:0'],
            'context.sort' => ['nullable', Rule::in(ProductIndexRequest::SORTS)],
            'context.min_shown' => ['nullable', 'integer', 'min:1'],
            'context.max_shown' => ['nullable', 'integer', 'min:0'],
            'context.on_sale' => ['nullable', 'boolean'],
            // Danh sách vừa hiện (để hiểu "cái thứ 2") và tất cả món đã xem (để "xem mẫu khác" không lặp).
            'context.shown' => ['nullable', 'array', 'max:10'],
            'context.shown.*' => ['integer', 'min:1'],
            'context.seen' => ['nullable', 'array', 'max:60'],
            'context.seen.*' => ['integer', 'min:1'],
            'context.focus' => ['nullable', 'integer', 'min:1'],
            'context.page' => ['nullable', 'string', 'max:255'],
            // Tư vấn quà: câu bot đang hỏi dở, các bước đã trả lời / bỏ qua, bé trai / gái (any = không quan trọng).
            'context.gift' => ['nullable', 'boolean'],
            'context.ask' => ['nullable', Rule::in(GiftAdvisor::STEPS)],
            'context.done' => ['nullable', 'array', 'max:4'],
            'context.done.*' => [Rule::in(GiftAdvisor::STEPS)],
            'context.gender' => ['nullable', Rule::in(['boy', 'girl', 'any'])],
        ];
    }

    /**
     * Chỉ giữ các khoá đã validate.
     *
     * @return array<string, mixed>
     */
    public function chatContext(): array
    {
        return $this->validated('context') ?? [];
    }
}
