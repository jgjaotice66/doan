# 55 – Góp ý của giáo viên: bom hàng, phí ship xa/gần, lọc giới tính
**Mục tiêu:** Xử lý đơn COD giao tới nơi mà khách không nhận; phí ship theo nơi nhận thay cho phí cố định; lọc sản phẩm theo bé trai / bé gái.
**Phụ thuộc:** 12 (bộ lọc), 21 (trạng thái đơn), 23 (thanh toán), 30 (đơn admin), 42 (cài đặt), 54 (chatbot)

## Quy tắc đã chốt
- **Bom hàng:** `shipping → delivery_failed` (bắt buộc lý do) → giao lại (tối đa 3 lần) hoặc hàng về kho (huỷ + hoàn kho). Từ 2 đơn COD bị bom do lỗi khách thì chỉ được chuyển khoản; admin mở lại được.
- **Phí ship:** 3 mức cùng tỉnh / cùng miền / khác miền so với tỉnh của cửa hàng, admin sửa được. Server tính lại lúc đặt và lưu vào đơn.
- **Cân nặng:** sản phẩm có cân nặng (gram) và kích thước hộp; tính theo số lớn hơn giữa cân thật và D × R × C / 5000. Phí vùng gồm 1kg đầu, mỗi kg thêm cộng tiền.
- **Freeship:** đơn từ 2.000.000đ giảm tối đa 50.000đ phí ship; admin sửa hoặc tắt được. Có trần vì hàng to nặng gửi xa phí cao.
- **Giới tính:** `products.gender` = boy / girl / unisex (mặc định). Lọc bé trai hoặc bé gái luôn kèm hàng unisex.

## File chính
- Backend: `Enums/DeliveryFailReason`, `Enums/ProductGender`, `Support/Shipping`, `config/provinces.php`, 2 migration `2026_12_28_*`; sửa `OrderService`, `Order`, `User`, `ShopSettings`, `ProductFilter`, chatbot, seeder.
- Frontend: `ui/Select`, `admin/DeliveryFailedModal`; sửa trang Thanh toán, Giỏ hàng, Đơn hàng (khách + admin), Người dùng, Cài đặt, bộ lọc, form sản phẩm.
- Test: `ShippingFeeTest`, `DeliveryFailedTest`, `ProductGenderTest`.

## Tiêu chí hoàn thành
- `php artisan test` đạt (461 trường hợp); lint / build đạt.
- Demo: đặt đơn COD → admin xác nhận → bắt đầu giao → Giao thất bại → Hàng đã về kho → tồn kho cộng lại; đổi tỉnh ở trang thanh toán thấy phí đổi; lọc "Bé gái".
