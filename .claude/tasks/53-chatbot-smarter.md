# 53 – Nâng cấp chatbot thông minh hơn (vẫn không dùng AI) — task phụ
**Mục tiêu:** Chatbot khác thanh tìm kiếm: hiểu câu gõ sai / teencode, trả lời đúng câu hỏi về một sản phẩm cụ thể, nhớ ngữ cảnh nhiều lượt, hỏi lại khi khách hỏi chung chung (tư vấn quà), giải thích vì sao gợi ý. Vẫn miễn phí, không cần mạng ngoài.
**Phụ thuộc:** 49 (chatbot), 17 (trang chi tiết sản phẩm)

## Quy tắc đã chốt
- Chuẩn hoá: bỏ dấu, teencode ("ko", "bn", "j", "dc"…; "500 k" vẫn là nghìn). Sửa lỗi gõ theo từ vựng shop (danh mục, thương hiệu, tên sản phẩm) chỉ khi chắc chắn, và nói rõ đã sửa.
- Thứ tự xử lý: đơn hàng / chính sách → trả lời câu đang hỏi dở (tư vấn quà) → hỏi về 1 sản phẩm → bắt đầu tư vấn quà → "xem mẫu khác" → tìm sản phẩm → chào hỏi → không hiểu.
- Sản phẩm được hỏi: "cái thứ N" trong danh sách vừa hiện → "nó / cái này" (món đang bàn hoặc trang đang mở) → tên trong câu → trang đang mở. Chỉ trả lời phần được hỏi (giá, còn hàng, độ tuổi, hãng, mô tả). Có so sánh 2 món, món tương tự, "đắt quá" → món cùng loại rẻ hơn.
- Ngữ cảnh: chỉ nêu thêm điều kiện thì cộng vào bộ lọc cũ; đổi chủ đề thì tìm mới nhưng nhớ tuổi bé; "xem mẫu khác" không lặp món đã xem; câu khác giữa chừng vẫn giữ trí nhớ.
- Tư vấn quà: tuổi → bé trai / gái → sở thích → ngân sách, mỗi câu có nút chọn nhanh và "Sao cũng được". Mỗi lượt đọc lại điều đã biết (câu + context, khoá `done`) và chỉ hỏi bước còn thiếu; nói thêm thông tin giữa chừng ("bé gái thì sao?") thì cập nhật, không bắt đầu lại. Bé trai / gái chỉ xếp loại hay thích lên đầu, không lọc sản phẩm theo giới tính (không thêm cột DB). Không gợi ý phụ kiện làm quà; ngân sách không có món thì đưa món rẻ nhất.
- Thẻ sản phẩm có dòng lý do (giảm %, sắp hết, hợp tuổi, đã bán, shop đề xuất). Câu trả lời có nhiều cách nói, chọn theo nội dung câu (cố định để dễ test).

## File tạo/sửa
- Backend: `Services/ChatbotService.php` (điều phối), mới `Services/Chatbot/{Reply, Vocabulary, ProductSearch, ProductQuestions, GiftAdvisor}.php`; `Support/ChatMessage.php` (teencode, `positions()`, `bareNumber()`, `replaceWord()`); `ChatRequest` (+ `product`, các khoá context mới); `ChatController`.
- Frontend: `api/chat.js`, `features/chat/useChat.js` (gửi slug trang đang xem), `components/chat/ChatPanel.jsx` (dòng lý do, gợi ý theo trang sản phẩm, giữ xuống dòng).
- Test: `tests/Feature/ChatbotConversationTest.php` (44 hàm); `ChatbotTest` cũ giữ nguyên.
- Tài liệu: `docs/flows.md` mục 8, `docs/use-cases.md` UC14, `docs/api.md`, `docs/testing.md`, `docs/ui.md`, `README.md`.

## Tiêu chí hoàn thành
- `php artisan test --compact` đạt (404 trường hợp); lint / build đạt.
- Demo: "co gundum nao duoi 1tr ko" → "còn của Bandai không" → "cái thứ 2 giá bn" → "so sánh cái 1 và cái 2"; "đồ chơi cho bé 6 tuổi" → "bé gái thì sao" → LEGO → "Dưới 300k"; ở trang sản phẩm: "còn hàng không", "có món nào tương tự không", "đắt quá".
