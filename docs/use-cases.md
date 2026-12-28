# Use case

Hệ thống có 3 tác nhân:

- **Khách vãng lai:** chưa đăng nhập.
- **Khách hàng:** đã đăng nhập, `role = customer`.
- **Quản trị viên:** `role = admin`.

Khách hàng làm được mọi việc của khách vãng lai. Tài khoản bị khoá không đăng nhập được, và nếu đang đăng nhập thì bị đăng xuất ở thao tác tiếp theo.

## Sơ đồ use case

```mermaid
flowchart LR
    G(["👤 Khách vãng lai"])
    C(["👤 Khách hàng"])
    A(["👤 Quản trị viên"])

    subgraph Store["Cửa hàng (storefront)"]
        UC1([Xem trang chủ: banner, nổi bật, hàng mới, tin mới])
        UC2([Tìm kiếm, lọc, sắp xếp sản phẩm])
        UC3([Xem chi tiết sản phẩm])
        UC4([Đọc tin tức NEWS])
        UC5([Đăng ký / Đăng nhập])
        UC6([Quản lý giỏ hàng])
        UC7([Đặt hàng: COD hoặc chuyển khoản QR])
        UC8([Xem đơn của tôi, chi tiết đơn])
        UC9([Huỷ đơn đang chờ xác nhận])
        UC10([Yêu cầu trả hàng])
        UC11([Quản lý danh sách yêu thích])
        UC12([Cập nhật hồ sơ, đổi mật khẩu])
        UC13([Đổi giao diện sáng / tối, gọi hotline])
        UC14([Hỏi chatbot: tìm hàng, hỏi về sản phẩm, tư vấn quà, tra đơn, chính sách])
    end

    subgraph Admin["Trang quản trị /admin"]
        AD1([Xem dashboard thống kê])
        AD2([Quản lý sản phẩm và ảnh])
        AD3([Quản lý danh mục, thương hiệu])
        AD4([Xử lý đơn: đổi trạng thái, xác nhận tiền, hoàn tiền])
        AD5([Xử lý yêu cầu trả hàng])
        AD6([Quản lý kho: nhập, điều chỉnh, ngưỡng, lịch sử])
        AD7([Khoá / mở khoá tài khoản, mở lại COD])
        AD8([Quản lý banner])
        AD9([Quản lý bài viết NEWS])
        AD10([Cài đặt: tài khoản nhận tiền, phí ship, hotline, ngưỡng chung])
    end

    G --- UC1 & UC2 & UC3 & UC4 & UC5 & UC13 & UC14
    C --- UC6 & UC7 & UC8 & UC9 & UC10 & UC11 & UC12
    C -.->|kế thừa| G
    A --- AD1 & AD2 & AD3 & AD4 & AD5 & AD6 & AD7 & AD8 & AD9 & AD10
```

## Danh sách use case

### Khách vãng lai / Khách hàng

| Mã | Use case | Mô tả ngắn |
|---|---|---|
| UC1 | Xem trang chủ | Slider banner, sản phẩm nổi bật, hàng mới, danh mục, tin mới. |
| UC2 | Tìm kiếm và lọc | Tìm theo tên hoặc SKU; lọc theo danh mục (danh mục cha gồm cả danh mục con), thương hiệu, giới tính (bé trai / bé gái, kèm hàng hợp cả hai), độ tuổi, khoảng giá; sắp xếp mới nhất / giá tăng / giá giảm / bán chạy; phân trang. Bộ lọc nằm trên URL nên chia sẻ được link. |
| UC3 | Xem chi tiết sản phẩm | Ảnh, giá (giá gốc gạch ngang nếu đang khuyến mãi), tồn kho, sản phẩm liên quan. Mô tả (chữ + ảnh) nằm dưới, rộng hết khung; mô tả dài được thu gọn kèm nút **Xem thêm / Thu gọn**. |
| UC4 | Đọc NEWS | Danh sách bài đã xuất bản, bài ghim nổi bật, chi tiết bài. |
| UC5 | Đăng ký / Đăng nhập | Giới hạn 10 lần mỗi phút. Tài khoản bị khoá không đăng nhập được. |
| UC6 | Quản lý giỏ hàng | Thêm, đổi số lượng, xoá. Không cho vượt tồn kho; báo dòng nào đã hết hàng hoặc ngừng bán. |
| UC7 | Đặt hàng | Xem đặc tả bên dưới. |
| UC8 | Xem đơn của tôi | Lọc theo trạng thái; chi tiết có tiến trình đơn, mã QR (nếu chuyển khoản và chưa trả), yêu cầu trả hàng. |
| UC9 | Huỷ đơn | Chỉ khi đơn còn **Chờ xác nhận** và **chưa thanh toán**. Kho được hoàn lại. |
| UC10 | Yêu cầu trả hàng | Xem đặc tả bên dưới. |
| UC11 | Yêu thích | Thêm / bỏ từ thẻ sản phẩm hoặc trang chi tiết; xem danh sách. |
| UC12 | Hồ sơ | Sửa tên, số điện thoại; đổi mật khẩu (phải nhập mật khẩu cũ). |
| UC13 | Đổi giao diện, gọi hotline | Nút nổi góc dưới bên phải: chuyển sáng / tối (nhớ lựa chọn, lần đầu theo hệ điều hành); nút điện thoại di chuột hiện số hotline, bấm để gọi. Khách vãng lai cũng dùng được. |
| UC14 | Hỏi chatbot | Xem đặc tả bên dưới. |

### Quản trị viên

| Mã | Use case | Mô tả ngắn |
|---|---|---|
| AD1 | Dashboard | Doanh thu hôm nay / tháng này, đơn chờ xử lý, khách mới, sắp hết hàng; biểu đồ doanh thu 30 ngày / 12 tháng; top sản phẩm bán chạy; tỉ lệ trạng thái đơn. |
| AD2 | Sản phẩm | Tạo, sửa, ẩn, xoá mềm; tải nhiều ảnh, đổi thứ tự ảnh, xoá ảnh. Soạn mô tả bằng trình soạn thảo (tiêu đề, đậm / nghiêng, danh sách, link, chèn ảnh bằng nút ảnh / kéo-thả / dán). Lọc theo danh mục, thương hiệu, trạng thái, tồn kho (hết hàng / sắp hết). Đầu trang có thông báo **cần nhập hàng** (số sản phẩm hết và sắp hết, nút lọc nhanh, nút sang trang Kho); menu Sản phẩm có badge cam đếm số sản phẩm cần nhập. |
| AD3 | Danh mục, thương hiệu | CRUD; không xoá được khi còn sản phẩm (danh mục: cả khi còn danh mục con). Danh mục có danh mục cha. |
| AD4 | Đơn hàng | Lọc, tìm theo mã hoặc tên; chuyển trạng thái theo đúng luồng; bấm **Đã nhận tiền** cho đơn chuyển khoản; bấm **Đã hoàn tiền** cho đơn đã huỷ sau khi khách trả tiền. |
| AD5 | Trả hàng | Duyệt hoặc từ chối (kèm lý do); xác nhận đã nhận hàng (chọn món nào nhập lại kho); ghi nhận đã hoàn tiền với số tiền thực hoàn. |
| AD6 | Kho | Danh sách tồn, lọc sắp hết / hết hàng; nhập kho hoặc điều chỉnh (kèm ghi chú); đặt ngưỡng riêng; xem lịch sử biến động. |
| AD7 | Người dùng | Tìm kiếm, khoá / mở khoá. Không tự khoá chính mình. |
| AD8 | Banner | CRUD, bật / tắt, sắp xếp thứ tự. |
| AD9 | NEWS | Soạn bài HTML (chèn ảnh), lưu nháp / xuất bản, ghim tin nổi bật. |
| AD10 | Cài đặt | Ngân hàng, số tài khoản, tên chủ tài khoản dùng để tạo QR; số hotline; ngưỡng sắp hết hàng chung. |

## Đặc tả các use case chính

### UC7 – Đặt hàng

- **Tác nhân:** Khách hàng.
- **Tiền điều kiện:** đã đăng nhập, giỏ có ít nhất 1 sản phẩm.
- **Luồng chính:**
  1. Khách mở trang Thanh toán. Hệ thống điền sẵn tên và số điện thoại từ hồ sơ.
  2. Khách nhập địa chỉ, ghi chú (tuỳ chọn), chọn **COD** hoặc **Chuyển khoản QR**, bấm Đặt hàng.
  3. Hệ thống, trong một transaction:
     - khoá các sản phẩm trong giỏ;
     - kiểm tra lại tồn kho và trạng thái đang bán;
     - tạo đơn, lưu lại giá và tên sản phẩm;
     - trừ kho và ghi lịch sử kho;
     - xoá giỏ.
  4. Hệ thống chuyển tới trang Đặt hàng thành công. Nếu chọn chuyển khoản, trang hiện ảnh VietQR có sẵn số tiền và nội dung là mã đơn.
- **Luồng ngoại lệ:**
  - 3a. Có sản phẩm hết hàng, không đủ số lượng hoặc đã ngừng bán: không tạo đơn, kho giữ nguyên. Hệ thống báo từng sản phẩm lỗi và đưa nút quay về giỏ.
  - 3b. Hai khách cùng mua món cuối cùng: nhờ khoá dòng sản phẩm, chỉ một người đặt được, người còn lại nhận lỗi 3a.
- **Hậu điều kiện:** đơn ở trạng thái **Chờ xác nhận**, chưa thanh toán; tồn kho đã giảm.

### UC9 – Huỷ đơn (khách)

- **Tiền điều kiện:** đơn của chính khách, trạng thái **Chờ xác nhận**, chưa thanh toán.
- **Luồng chính:** khách bấm Huỷ đơn, xác nhận. Hệ thống chuyển đơn sang **Đã huỷ** và cộng lại kho (lý do `cancel`).
- **Ngoại lệ:**
  - Đơn đã được xác nhận: báo khách liên hệ cửa hàng.
  - Đơn đã thanh toán: báo khách liên hệ cửa hàng để cửa hàng huỷ và hoàn tiền.
  - Bấm huỷ hai lần: lần sau bị từ chối, kho không bị cộng hai lần.

### AD4 – Xử lý đơn hàng (admin)

- **Luồng chính:**
  - Admin mở chi tiết đơn. Hệ thống chỉ hiện các nút chuyển trạng thái hợp lệ: Xác nhận → Bắt đầu giao → Đã giao xong.
  - Khi đơn **Hoàn thành**: ghi `completed_at`; nếu là COD thì tự đánh dấu đã thanh toán (shipper đã thu tiền).
- **Thanh toán chuyển khoản:** admin kiểm tra tài khoản ngân hàng, thấy tiền về đúng mã đơn thì bấm **Đã nhận tiền**. Hệ thống không tự kiểm tra giao dịch.
- **Huỷ:** admin huỷ được khi đơn **Chờ xác nhận** hoặc **Đã xác nhận**; kho được hoàn. Nếu khách đã trả tiền, đơn hiện nhắc **Cần hoàn tiền** cho tới khi admin bấm **Đã hoàn tiền**.
- **Giao không thành công (bom hàng):** admin bấm **Giao thất bại** và chọn lý do; sau đó **Giao lại** (tối đa 3 lần) hoặc **Hàng đã về kho** (huỷ đơn, cộng lại kho, đơn đã trả tiền thì chuyển sang cần hoàn tiền). Khách bom đủ 2 đơn COD chỉ còn đặt được bằng chuyển khoản, admin mở lại được ở trang Người dùng.
- **Ngoại lệ:** chuyển sai luồng (VD: Hoàn thành → Đang giao) bị từ chối với thông báo rõ.

### UC10 / AD5 – Trả hàng và hoàn tiền

- **Tiền điều kiện:** đơn **Hoàn thành**, còn trong hạn `RETURN_DAYS` ngày (mặc định 10) kể từ ngày hoàn thành, không có yêu cầu nào khác đang mở.
- **Luồng chính:**
  1. Khách chọn sản phẩm và số lượng muốn trả, chọn lý do, tải 1–5 ảnh hoặc video minh chứng, nhập tài khoản nhận tiền hoàn.
  2. Admin xem minh chứng, **duyệt** hoặc **từ chối** (bắt buộc nhập lý do).
  3. Khách gửi hàng về. Admin bấm **Đã nhận hàng**, chọn món nào còn bán được để nhập lại kho (lý do `return`).
  4. Admin chuyển tiền cho khách ngoài hệ thống, rồi bấm **Đã hoàn tiền** với số tiền thực hoàn:
     - mặc định = tiền hàng các món trả, không gồm phí ship;
     - tối đa = tổng đơn trừ các lần đã hoàn trước đó.
- **Ngoại lệ:**
  - Số lượng trả vượt số còn trả được.
  - Quá hạn trả hàng.
  - File sai định dạng hoặc quá dung lượng.
- **Hậu điều kiện:** số tiền hoàn bị trừ khỏi doanh thu vào ngày hoàn tiền.

### UC14 – Hỏi chatbot

- **Tác nhân:** khách vãng lai, khách hàng (tra đơn cần đăng nhập).
- **Kích hoạt:** bấm nút chat (góc dưới bên phải), gõ câu hỏi tự do (không dấu, viết tắt, sai chính tả nhẹ đều được) hoặc bấm câu gợi ý. Mở chat ở trang chi tiết sản phẩm thì gợi ý sẵn câu hỏi về chính sản phẩm đó.
- **Cách bot hiểu câu** (`ChatbotService`, không dùng AI, không tốn phí):
  1. Bỏ dấu, chữ thường, đổi teencode ("ko", "bn", "j"…) thành từ đầy đủ; sửa lỗi gõ theo từ vựng của shop ("gundum" → Gundam) và nói rõ đã sửa.
  2. Đơn hàng / đổi trả / thanh toán / phí ship / hotline → trả lời từ dữ liệu thật.
  3. Hỏi về **một sản phẩm cụ thể** ("cái thứ 2 giá bao nhiêu?", "nó hợp bé mấy tuổi?", "RX-78 còn hàng không?", hoặc "còn hàng không?" khi đang mở trang sản phẩm) → chỉ trả lời đúng phần được hỏi. Bot cũng so sánh 2 món, tìm món tương tự, và gợi ý món rẻ hơn khi khách chê "đắt quá".
  4. Hỏi quà / đồ chơi cho bé → bot **hỏi lại từng bước**: tuổi → bé trai hay gái → bé thích loại nào → ngân sách, có nút chọn nhanh và "Sao cũng được". Bot đọc lại điều đã biết và chỉ hỏi bước còn thiếu ("đồ chơi cho bé 6 tuổi" → hỏi luôn trai hay gái; sau đó "bé gái thì sao?" vẫn nhớ 6 tuổi). Biết bé trai / gái thì xếp các loại bé hay thích lên đầu, không loại bớt sản phẩm.
  5. Còn lại là tìm sản phẩm: tách khoảng giá ("dưới 800k", "từ 1 đến 2 triệu", "1tr5", "tầm 500k"), độ tuổi, danh mục, thương hiệu, sắp xếp, "đang giảm giá"; phần chữ còn lại tìm theo tên. Không khớp thì nới dần và nói rõ.
  6. Vẫn không hiểu thì xin lỗi, gợi ý câu hỏi và đưa số hotline. Bot không bịa câu trả lời.
- **Kết quả:** tối đa 4 thẻ sản phẩm, mỗi thẻ có dòng lý do gợi ý ("Giảm 20%", "Chỉ còn 2 cái", "Hợp bé từ 6 tuổi"…), kèm link "Xem tất cả" sang trang danh sách đã lọc; hoặc câu trả lời về một sản phẩm / bảng so sánh; hoặc 3 đơn gần nhất / đơn theo mã (chỉ đơn của chính khách); hoặc chính sách lấy từ cấu hình (`RETURN_DAYS`, `SHIPPING_FEE`, hotline ở Cài đặt).
- **Nhớ ngữ cảnh:** "Gundam dưới 1tr" → "còn của Bandai không?" → "cái thứ 2 thì sao?" → "xem mẫu khác" → "còn cái nào rẻ hơn không?": bot cộng dồn bộ lọc, nhớ danh sách vừa hiện và món đang bàn (`context`).
- **Việc với tài khoản (cần đăng nhập):** "giỏ hàng của tôi" (món, số lượng, tổng tiền, nút thanh toán), "yêu thích của tôi" (nhắc món đang giảm giá), "gợi ý cho tôi" (theo đơn đã mua và yêu thích), "huỷ đơn được không" (quy tắc + các đơn còn huỷ được; khách tự bấm huỷ ở trang đơn). Câu hỏi thường gặp: cách đặt hàng, hàng chính hãng, đổi mật khẩu / thông tin tài khoản.
- **Thao tác ngay trong chat:** thêm sản phẩm vào giỏ từ thẻ sản phẩm; thẻ đơn có thanh tiến trình; tin có giờ gửi; chào theo tên; bong bóng mời chat sau 8 giây (mỗi phiên một lần).
- **Ràng buộc:** tối đa 20 tin mỗi phút; lịch sử chat chỉ giữ trong phiên trình duyệt và xoá khi đổi tài khoản.
