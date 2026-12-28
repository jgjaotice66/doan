<?php

namespace App\Http\Requests\Admin;

use App\Enums\DeliveryFailReason;
use App\Enums\OrderStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Chỉ kiểm tra giá trị có tồn tại; chuyển có hợp lệ hay không do OrderService quyết định.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(OrderStatus::class)],
            // Chỉ dùng khi báo giao thất bại.
            'reason' => ['nullable', 'required_if:status,'.OrderStatus::DeliveryFailed->value, Rule::enum(DeliveryFailReason::class)],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Vui lòng chọn trạng thái mới.',
            'status.enum' => 'Trạng thái không hợp lệ.',
            'reason.required_if' => 'Vui lòng chọn lý do giao thất bại.',
            'reason.enum' => 'Lý do không hợp lệ.',
            'note.max' => 'Ghi chú tối đa 255 ký tự.',
        ];
    }

    public function status(): OrderStatus
    {
        return OrderStatus::from($this->validated('status'));
    }

    public function failReason(): ?DeliveryFailReason
    {
        return DeliveryFailReason::tryFrom((string) $this->validated('reason'));
    }
}
