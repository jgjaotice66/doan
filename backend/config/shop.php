<?php

return [

    /*
    | Địa chỉ frontend React, dùng cho CORS.
    */
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),

    /*
    | Phí vận chuyển theo vùng và cân nặng (VND), so với tỉnh/thành của cửa hàng (mã trong config/provinces.php).
    | Admin sửa được ở "Cài đặt cửa hàng" (giá trị đã lưu ưu tiên hơn .env).
    */
    'shipping' => [
        'province' => env('SHOP_PROVINCE', 'hcm'),
        'same_province' => (int) env('SHIPPING_FEE_SAME_PROVINCE', 20000),
        'same_region' => (int) env('SHIPPING_FEE_SAME_REGION', 30000),
        'other_region' => (int) env('SHIPPING_FEE_OTHER_REGION', 45000),
        // Phí trên gồm 1kg đầu; mỗi kg tiếp theo (làm tròn lên) cộng thêm:
        'extra_same_province' => (int) env('SHIPPING_EXTRA_SAME_PROVINCE', 5000),
        'extra_same_region' => (int) env('SHIPPING_EXTRA_SAME_REGION', 7000),
        'extra_other_region' => (int) env('SHIPPING_EXTRA_OTHER_REGION', 10000),
        // Freeship cho đơn có tiền hàng từ mức này (trống = tắt), giảm tối đa bao nhiêu phí ship (trống = không giới hạn).
        'free_from' => env('FREE_SHIPPING_FROM', 2000000),
        'free_max' => env('FREE_SHIPPING_MAX', 50000),
    ],

    /*
    | Khách bom từ chừng này đơn COD thì chỉ được đặt bằng chuyển khoản (admin mở lại được).
    */
    'cod_max_failed' => (int) env('COD_MAX_FAILED', 2),

    /*
    | Sản phẩm có tồn kho <= ngưỡng này được coi là sắp hết hàng.
    */
    'low_stock_threshold' => (int) env('LOW_STOCK_THRESHOLD', 5),

    /*
    | Múi giờ của cửa hàng: "hôm nay", "tháng này" trên dashboard tính theo giờ này
    | (DB lưu UTC — 0h giờ VN là 17h UTC hôm trước).
    */
    'timezone' => env('SHOP_TIMEZONE', 'Asia/Ho_Chi_Minh'),

    /*
    | Số ngày kể từ khi đơn hoàn thành mà khách còn được gửi yêu cầu trả hàng.
    */
    'return_days' => (int) env('RETURN_DAYS', 10),

    /*
    | Số hotline hiện ở nút gọi nổi trên storefront. Để trống thì ẩn nút.
    | Admin sửa được ở "Cài đặt cửa hàng" (giá trị đã lưu ưu tiên hơn .env).
    */
    'hotline' => env('SHOP_HOTLINE', ''),

    /*
    | Thông tin tài khoản nhận chuyển khoản, dùng để tạo ảnh QR VietQR.
    | Mã ngân hàng xem tại https://api.vietqr.io/v2/banks
    */
    'vietqr' => [
        'bank' => env('VIETQR_BANK', 'MB'),
        'account' => env('VIETQR_ACCOUNT', ''),
        'account_name' => env('VIETQR_ACCOUNT_NAME', ''),
    ],

    /*
    | Ngân hàng admin chọn được ở "Cài đặt cửa hàng": mã VietQR => tên hiển thị.
    */
    'banks' => [
        'VCB' => 'Vietcombank',
        'ICB' => 'VietinBank',
        'BIDV' => 'BIDV',
        'VBA' => 'Agribank',
        'MB' => 'MB Bank',
        'TCB' => 'Techcombank',
        'ACB' => 'ACB',
        'VPB' => 'VPBank',
        'TPB' => 'TPBank',
        'STB' => 'Sacombank',
        'HDB' => 'HDBank',
        'VIB' => 'VIB',
        'SHB' => 'SHB',
        'MSB' => 'MSB',
        'OCB' => 'OCB',
        'SEAB' => 'SeABank',
        'LPB' => 'LPBank',
        'EIB' => 'Eximbank',
    ],

];
