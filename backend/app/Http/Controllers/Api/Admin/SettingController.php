<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Support\Shipping;
use App\Support\ShopSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Cài đặt cửa hàng: tài khoản nhận chuyển khoản (dùng cho QR của mọi đơn chưa thanh toán).
 */
class SettingController extends Controller
{
    public function show(): JsonResponse
    {
        return $this->response();
    }

    public function update(UpdateSettingsRequest $request): JsonResponse
    {
        ShopSettings::updateBankAccount($request->safe()->only(['bank', 'account', 'account_name']));
        if ($request->has('low_stock_threshold')) {
            ShopSettings::updateLowStockThreshold((int) $request->validated('low_stock_threshold'));
        }

        return $this->response();
    }

    /**
     * Chỉ sửa ngưỡng "sắp hết hàng" chung (thẻ Kho hàng) — không cần gửi kèm tài khoản ngân hàng.
     */
    public function updateLowStock(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'low_stock_threshold' => ['required', 'integer', 'min:0', 'max:1000'],
        ], [
            'low_stock_threshold.required' => 'Vui lòng nhập ngưỡng sắp hết hàng.',
            'low_stock_threshold.integer' => 'Ngưỡng phải là số nguyên.',
            'low_stock_threshold.min' => 'Ngưỡng không được âm.',
            'low_stock_threshold.max' => 'Ngưỡng tối đa 1000.',
        ]);

        ShopSettings::updateLowStockThreshold($validated['low_stock_threshold']);

        return $this->response();
    }

    /**
     * Số hotline cho nút gọi nổi trên storefront. Bỏ khoảng trắng, dấu chấm, gạch ngang trước khi kiểm tra;
     * gửi rỗng / null để ẩn nút.
     */
    public function updateHotline(Request $request): JsonResponse
    {
        $hotline = $request->input('hotline');
        $request->merge(['hotline' => is_string($hotline) ? (preg_replace('/[\s.\-]/', '', $hotline) ?: null) : $hotline]);

        $validated = $request->validate([
            'hotline' => ['present', 'nullable', 'string', 'regex:/^(0\d{9,10}|1[89]00\d{4,6})$/'],
        ], [
            'hotline.regex' => 'Số hotline không hợp lệ. Nhập số bắt đầu bằng 0 (10–11 số) hoặc tổng đài 1800/1900.',
        ]);

        ShopSettings::updateHotline($validated['hotline']);

        return $this->response();
    }

    /**
     * Tỉnh/thành của cửa hàng, phí ship 3 mức (kg đầu + mỗi kg thêm) và freeship. Đơn đã đặt giữ nguyên phí cũ.
     */
    public function updateShipping(Request $request): JsonResponse
    {
        $fee = ['required', 'integer', 'min:0', 'max:1000000'];

        ShopSettings::updateShipping($request->validate([
            'province' => ['required', 'string', Rule::in(Shipping::codes())],
            'same_province' => $fee,
            'same_region' => [...$fee, 'gte:same_province'],
            'other_region' => [...$fee, 'gte:same_region'],
            'extra_same_province' => $fee,
            'extra_same_region' => [...$fee, 'gte:extra_same_province'],
            'extra_other_region' => [...$fee, 'gte:extra_same_region'],
            // Trống = tắt freeship / giảm không giới hạn.
            'free_from' => ['present', 'nullable', 'integer', 'min:1000', 'max:1000000000'],
            'free_max' => ['present', 'nullable', 'integer', 'min:1000', 'max:1000000'],
        ], [
            'province.required' => 'Vui lòng chọn tỉnh/thành của cửa hàng.',
            'province.in' => 'Tỉnh/thành không hợp lệ.',
            'free_from.integer' => 'Mức đơn được freeship phải là số nguyên.',
            'free_from.min' => 'Mức đơn được freeship tối thiểu 1.000 ₫. Muốn tắt thì để trống.',
            'free_from.max' => 'Mức đơn được freeship tối đa 1.000.000.000 ₫.',
            'free_max.integer' => 'Mức giảm tối đa phải là số nguyên.',
            'free_max.min' => 'Mức giảm tối đa ít nhất 1.000 ₫. Không giới hạn thì để trống.',
            '*.required' => 'Vui lòng nhập phí ship.',
            '*.integer' => 'Phí ship phải là số nguyên.',
            '*.min' => 'Phí ship không được âm.',
            '*.max' => 'Phí ship tối đa 1.000.000 ₫.',
            'same_region.gte' => 'Phí cùng miền không được thấp hơn phí cùng tỉnh.',
            'other_region.gte' => 'Phí khác miền không được thấp hơn phí cùng miền.',
            'extra_same_region.gte' => 'Phí mỗi kg thêm cùng miền không được thấp hơn cùng tỉnh.',
            'extra_other_region.gte' => 'Phí mỗi kg thêm khác miền không được thấp hơn cùng miền.',
        ]));

        return $this->response();
    }

    private function response(): JsonResponse
    {
        return response()->json([
            'data' => [
                ...ShopSettings::bankAccount(),
                'hotline' => ShopSettings::hotline(),
                'low_stock_threshold' => ShopSettings::lowStockThreshold(),
                'shipping' => ShopSettings::shipping(),
                'banks' => ShopSettings::banks(),
            ],
        ]);
    }
}
