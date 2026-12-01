# 54 – Logo lớn hơn + chatbot giống chatbot các sàn — task phụ
**Mục tiêu:** Logo header nổi bật hơn. Chatbot làm được những việc khách quen dùng ở chatbot các sàn (Shopee, Tiki, shop Haravan/Sapo): xem giỏ hàng / yêu thích, gợi ý riêng, hỏi huỷ đơn, câu hỏi thường gặp, thêm vào giỏ ngay trong chat, lời mời chat tự động. Vẫn không dùng AI, chỉ dùng dữ liệu và quy trình có thật.
**Phụ thuộc:** 53 (chatbot thông minh), 18 (giỏ hàng), 19 (yêu thích), 21 (huỷ đơn)

## Quy tắc đã chốt
- Bot chỉ **đọc** dữ liệu tài khoản; mọi thao tác thay đổi (huỷ đơn, thanh toán) làm ở trang tương ứng. Riêng thêm vào giỏ dùng API giỏ hàng có sẵn từ nút trên thẻ.
- Giỏ hàng trong chat dùng `CartService::summary` (cùng cách tính với trang giỏ). Gợi ý riêng: món bán chạy cùng danh mục với món đã mua / yêu thích, bỏ món đã mua.
- Câu hỏi thường gặp chỉ trả lời theo quy trình thật: cách đặt hàng, hàng chính hãng (thương hiệu lấy từ dữ liệu), tài khoản (email không đổi được, quên mật khẩu → hotline). Không dùng từ "tài khoản" trơn để khỏi lẫn với "số tài khoản" ngân hàng.
- Lời mời chat: sau 8 giây, mỗi phiên một lần, tắt được, đổi lời theo trang sản phẩm.

## File tạo/sửa
- Backend: mới `Services/Chatbot/AccountAssistant.php`, `Services/Chatbot/OrderCard.php`; `ChatbotService` (thứ tự xử lý, câu hỏi thường gặp, chào theo tên).
- Frontend: `layouts/StoreLayout.jsx` (logo), `components/chat/ChatPanel.jsx` (nút thêm vào giỏ, tiến trình đơn, giờ gửi), `features/chat/useChat.js` (chào theo tên, giờ gửi), `components/FloatingActions.jsx` (bong bóng mời chat).
- Test: `tests/Feature/ChatbotAccountTest.php` (13 hàm).
- Tài liệu: `docs/flows.md`, `docs/use-cases.md` UC14, `docs/api.md`, `docs/ui.md`, `docs/testing.md`, `README.md`.

## Tiêu chí hoàn thành
- `php artisan test --compact` đạt (417 trường hợp); lint / build đạt.
- Demo (đăng nhập `khach@toystore.test`): "gundam duoi 1tr" → bấm nút giỏ trên thẻ → "giỏ hàng của tôi" → "gợi ý cho tôi" → "huỷ đơn được không" → "đơn hàng của tôi" (thanh tiến trình); ở trang chủ đợi 8 giây thấy lời mời chat.
