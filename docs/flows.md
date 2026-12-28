# Luồng nghiệp vụ và sơ đồ trạng thái

## 1. Kiến trúc tổng quan

```mermaid
flowchart LR
    B["Trình duyệt<br/>React SPA (Vite :5173)<br/>Storefront: Tailwind<br/>/admin: Ant Design"]
    API["Laravel 13 API (:8000)<br/>/api/v1<br/>Controller → FormRequest → Service → Resource"]
    DB[("MySQL<br/>toystore")]
    FS[["storage/app/public<br/>ảnh sản phẩm, banner, bài viết,<br/>minh chứng trả hàng"]]
    QR["img.vietqr.io<br/>(ảnh QR chuyển khoản)"]

    B -- "axios + Bearer token (Sanctum)" --> API
    API --> DB
    API --> FS
    B -- "thẻ img" --> QR
```

Toàn bộ chạy trên máy cục bộ, không gọi dịch vụ trả phí nào (chatbot cũng tự xử lý trong Laravel). Dịch vụ ngoài duy nhất là ảnh QR của VietQR, trình duyệt tải trực tiếp.

- Controller chỉ nhận request và trả response.
- Kiểm tra dữ liệu nằm ở FormRequest.
- Nghiệp vụ có nhiều bước nằm trong Service: `OrderService`, `StockService`, `ReturnService`, `CartService`, `DashboardService`, `ChatbotService`.
- Mọi thao tác đổi tồn kho, tiền hoặc trạng thái chạy trong `DB::transaction` và khoá dòng (`lockForUpdate`) trước khi đọc trạng thái mới nhất.

## 2. Luồng đặt hàng

```mermaid
sequenceDiagram
    actor K as Khách hàng
    participant FE as React (Checkout)
    participant API as OrderController
    participant S as OrderService
    participant DB as MySQL

    K->>FE: Điền địa chỉ, chọn COD / QR, bấm "Đặt hàng"
    FE->>API: POST /orders
    API->>API: PlaceOrderRequest kiểm tra dữ liệu
    API->>S: place(user, data)
    S->>DB: BEGIN TRANSACTION
    S->>DB: Đọc giỏ hàng
    alt Giỏ trống
        S-->>FE: 422 "Giỏ hàng đang trống"
    end
    S->>DB: SELECT products ... FOR UPDATE (theo id tăng dần)
    S->>S: Kiểm tra từng dòng: còn bán? đủ tồn kho?
    alt Có dòng không mua được
        S->>DB: ROLLBACK
        S-->>FE: 422 + danh sách sản phẩm lỗi
        FE-->>K: Báo lỗi, nút "Về giỏ hàng"
    else Hợp lệ
        S->>DB: INSERT orders (pending, unpaid)
        S->>DB: INSERT order_items (chụp tên + giá)
        S->>DB: UPDATE products.stock − qty
        S->>DB: INSERT stock_movements (reason = order)
        S->>DB: DELETE cart_items
        S->>DB: COMMIT
        S-->>FE: 201 + đơn hàng
        FE-->>K: Trang "Đặt hàng thành công"
        opt Chuyển khoản QR
            FE-->>K: Ảnh VietQR: số tiền = tổng đơn, nội dung = mã đơn
        end
    end
```

Hai điểm quan trọng khi bảo vệ:

- **Chống bán vượt kho:** sản phẩm bị khoá dòng tới hết transaction. Hai khách cùng mua món cuối thì người đến sau phải chờ, đọc lại tồn kho (lúc này đã bằng 0) và nhận lỗi. Khoá theo thứ tự id tăng dần để hai đơn đồng thời không khoá chéo nhau (deadlock).
- **Chụp giá:** `order_items` lưu tên và giá lúc đặt. Sửa giá hay xoá sản phẩm sau đó không làm đổi đơn cũ hay doanh thu cũ.

## 3. Trạng thái đơn hàng

```mermaid
stateDiagram-v2
    [*] --> pending: Khách đặt hàng (trừ kho)
    pending --> confirmed: Admin xác nhận
    pending --> cancelled: Khách huỷ (chưa trả tiền) / Admin huỷ
    confirmed --> shipping: Admin bắt đầu giao
    confirmed --> cancelled: Admin huỷ
    shipping --> completed: Admin xác nhận đã giao (ghi completed_at)
    shipping --> delivery_failed: Khách không nhận (ghi lý do)
    delivery_failed --> shipping: Giao lại (tối đa 3 lần)
    delivery_failed --> cancelled: Hàng đã về kho
    cancelled --> [*]: Hoàn kho (reason = cancel)
    completed --> [*]

    pending: Chờ xác nhận
    confirmed: Đã xác nhận
    shipping: Đang giao
    delivery_failed: Giao thất bại
    completed: Hoàn thành
    cancelled: Đã huỷ
```

- Quy tắc nằm ở `OrderStatus::allowedNext()`. Mọi chuyển trạng thái khác đều bị từ chối (422).
- Đơn **Đang giao** không huỷ thẳng được: phải báo **Giao thất bại** trước, khi hàng về tới kho mới huỷ.
- Khách chỉ huỷ được đơn **Chờ xác nhận** chưa thanh toán. Đơn đã thanh toán phải để cửa hàng huỷ, để không quên hoàn tiền.

### Giao không thành công ("bom hàng")

| Bước | Hệ thống làm gì |
|---|---|
| Shipper báo không giao được → admin bấm **Giao thất bại**, chọn lý do | Đơn sang `delivery_failed`, lưu lý do, ghi chú và thời điểm. **Kho chưa cộng lại** vì hàng còn ở shipper |
| Hẹn được khách → **Giao lại** | Đơn về **Đang giao**, `delivery_attempts` tăng 1. Đủ 3 lần thì không giao lại được nữa |
| Shipper trả hàng → **Hàng đã về kho** | Đơn **Đã huỷ**, cộng lại kho. Khách đã chuyển khoản thì đơn hiện **Cần hoàn tiền** |

**Khoá COD:** đơn COD kết thúc bằng hàng về kho với lý do *Khách từ chối nhận* hoặc *Không liên lạc được* tính là một lần bom. Đủ `COD_MAX_FAILED` lần (mặc định 2) thì khách chỉ đặt được bằng chuyển khoản. Sai địa chỉ, khách hẹn ngày khác, hoặc giao lại thành công đều không tính. Admin thấy số lần bom ở trang Người dùng và trong đơn, mở lại COD được; từ mốc đó đếm lại từ đầu (`users.cod_unlocked_at`).

### Phí vận chuyển theo vùng và cân nặng

Khách chọn tỉnh/thành lúc thanh toán, hệ thống so với tỉnh/thành của cửa hàng:

| Mức | Khi nào | 1kg đầu | Mỗi kg thêm |
|---|---|---|---|
| Cùng tỉnh/thành | Nơi nhận trùng tỉnh của cửa hàng | 20.000 ₫ | 5.000 ₫ |
| Cùng miền | Khác tỉnh, cùng Bắc / Trung / Nam | 30.000 ₫ | 7.000 ₫ |
| Khác miền | Còn lại | 45.000 ₫ | 10.000 ₫ |

- **Cân nặng:** mỗi sản phẩm tính theo số lớn hơn giữa cân thật và cân quy đổi (dài × rộng × cao cm / 5000), nhân số lượng rồi cộng cả đơn. Phí vùng gồm 1kg đầu; phần vượt làm tròn lên từng kg và nhân với giá mỗi kg thêm của vùng.
- **Freeship:** tiền hàng đạt mức admin đặt thì trừ phí ship, tối đa bằng mức trần; phần vượt trần khách trả. Đơn lưu cả phí khách trả (`shipping_fee`) và số đã giảm (`shipping_discount`).
- Phí do server tính lại lúc đặt (`App\Support\Shipping`), không tin số từ trình duyệt, và được lưu vào đơn: đổi bảng giá không ảnh hưởng đơn cũ.
- Tỉnh của cửa hàng, các mức phí và freeship sửa ở Admin → Cài đặt. Danh sách 34 tỉnh/thành ở `config/provinces.php`.
- Giới hạn đã biết: chia theo miền nên hai tỉnh giáp ranh khác miền (VD: Đồng Nai – Lâm Đồng) vẫn tính là xa. Muốn chính xác theo km thì phải nối API hãng vận chuyển.

## 4. Trạng thái thanh toán

```mermaid
stateDiagram-v2
    [*] --> unpaid: Tạo đơn
    unpaid --> paid: QR: admin bấm "Đã nhận tiền"<br/>COD: tự động khi đơn hoàn thành
    paid --> refunded: Đơn bị huỷ sau khi đã trả,<br/>admin bấm "Đã hoàn tiền"

    unpaid: Chưa thanh toán
    paid: Đã thanh toán
    refunded: Đã hoàn tiền
```

- Hệ thống **không** tự đối soát ngân hàng. Admin kiểm tra tài khoản, thấy tiền về đúng mã đơn thì bấm xác nhận.
- Đơn **Đã huỷ** mà còn **Đã thanh toán** được đếm là "cần hoàn tiền" trên dashboard cho tới khi admin ghi nhận đã hoàn.
- Tiền hoàn của yêu cầu trả hàng ghi ở `return_requests.refund_amount`, không đổi `payment_status` của đơn.

## 5. Trạng thái yêu cầu trả hàng

```mermaid
stateDiagram-v2
    [*] --> pending: Khách gửi yêu cầu<br/>(đơn hoàn thành, trong RETURN_DAYS ngày)
    pending --> approved: Admin duyệt
    pending --> rejected: Admin từ chối (bắt buộc lý do)
    approved --> received: Admin nhận hàng<br/>(món restock = true → +kho, reason = return)
    approved --> rejected: Khách không gửi hàng / hàng không đúng
    received --> refunded: Admin chuyển tiền,<br/>ghi refund_amount + refunded_at
    refunded --> [*]
    rejected --> [*]

    pending: Chờ duyệt
    approved: Đã duyệt – chờ khách gửi hàng
    received: Đã nhận hàng
    refunded: Đã hoàn tiền
    rejected: Từ chối
```

- Mỗi đơn chỉ có **một** yêu cầu đang mở tại một thời điểm.
- Tổng số lượng trả của một dòng hàng không vượt số đã mua.
- **Số tiền hoàn:** mặc định = tiền hàng các món trả (không gồm phí ship). Tối đa = tổng đơn trừ các lần đã hoàn trước.

## 6. Quy ước tính doanh thu

**Doanh thu = tổng `total` của các đơn _Hoàn thành_ và _Đã thanh toán_, tính vào ngày `completed_at`, trừ `refund_amount` của các yêu cầu trả hàng, tính vào ngày `refunded_at`.**

- Đơn chưa hoàn thành, kể cả đã chuyển khoản, chưa được tính, vì còn có thể bị huỷ.
- Đơn huỷ không bao giờ được tính.
- Tiền hoàn trả hàng bị trừ vào **ngày hoàn tiền**, không sửa ngược số liệu ngày bán. Báo cáo của tháng đã chốt không bị thay đổi về sau.
- "Hôm nay", "tháng này", "30 ngày", "12 tháng" tính theo giờ cửa hàng (`SHOP_TIMEZONE`, mặc định `Asia/Ho_Chi_Minh`). Ranh giới ngày là 0h giờ Việt Nam.

Mã nguồn: `app/Services/DashboardService.php`.

## 7. Tồn kho và ngưỡng sắp hết hàng

- Mọi thay đổi tồn kho đều đi qua `StockService` và ghi một dòng `stock_movements`, nên luôn có `products.stock = SUM(stock_movements.change)`. Seeder dữ liệu demo có test kiểm tra điều này.

| Lý do (`reason`) | Khi nào | Dấu |
|---|---|---|
| `order` | Đặt hàng | − |
| `cancel` | Huỷ đơn, hoàn kho | + |
| `import` | Admin nhập kho | + |
| `adjust` | Admin điều chỉnh (kiểm kê, hỏng…), bắt buộc ghi chú | ± |
| `return` | Nhận hàng trả về, món còn bán được | + |

- **Ngưỡng "sắp hết hàng"** của một sản phẩm, lấy giá trị đầu tiên có đặt:
  1. ngưỡng riêng của sản phẩm (`products.low_stock_threshold`);
  2. ngưỡng của danh mục chứa nó;
  3. ngưỡng của danh mục cha;
  4. ngưỡng chung ở **Admin → Cài đặt**; nếu chưa lưu thì dùng `LOW_STOCK_THRESHOLD` trong `.env` (mặc định 5).

  Sản phẩm có `0 < stock ≤ ngưỡng` là sắp hết; `stock = 0` là hết hàng.

## 8. Chatbot hỗ trợ khách

Chatbot trả lời theo kịch bản, **không dùng AI**: không tốn phí, không cần khoá API, không cần mạng ngoài, và chỉ trả lời bằng dữ liệu thật trong database nên không bịa giá hay tồn kho. Khác thanh tìm kiếm ở chỗ bot **hiểu câu nói tự nhiên** (sai chính tả, teencode), **nhớ ngữ cảnh** nhiều lượt, **trả lời đúng câu hỏi** về một sản phẩm, **so sánh**, **hỏi lại** khi khách hỏi chung chung, và **giải thích vì sao** gợi ý từng món.

### Cấu trúc code

| Lớp | Việc |
|---|---|
| `Support/ChatMessage` | Chuẩn hoá câu (bỏ dấu, chữ thường, teencode), tách giá / tuổi / mã đơn / "cái thứ 2", phần chữ còn lại làm từ khoá |
| `Services/Chatbot/Vocabulary` | Từ vựng của shop (danh mục, thương hiệu, tên sản phẩm) + sửa lỗi gõ |
| `Services/ChatbotService` | Điều phối: chuyển câu qua từng bộ xử lý, giữ `context` |
| `Services/Chatbot/ProductQuestions` | Hỏi về 1 sản phẩm: giá, còn hàng, độ tuổi, thương hiệu, mô tả; so sánh; món tương tự; "đắt quá" |
| `Services/Chatbot/GiftAdvisor` | Tư vấn quà từng bước: tuổi → bé trai / gái → sở thích → ngân sách, đọc lại điều đã biết |
| `Services/Chatbot/ProductSearch` | Tìm sản phẩm, cộng dồn bộ lọc, "xem mẫu khác", dòng lý do trên thẻ |
| `Services/Chatbot/AccountAssistant` | Việc với tài khoản khách: giỏ hàng, yêu thích, gợi ý riêng theo lịch sử mua / yêu thích, hỏi huỷ đơn |
| `Services/Chatbot/OrderCard` | Thẻ đơn hàng gọn dùng chung |
| `Services/Chatbot/Reply` | Dạng câu trả lời chung, định dạng tiền / số điện thoại, chọn cách nói |

### Luồng một tin nhắn

```mermaid
sequenceDiagram
    actor K as Khách
    participant FE as React (ChatPanel)
    participant API as ChatController
    participant S as ChatbotService
    participant DB as MySQL

    K->>FE: Đang xem trang RX-78-2, gõ "con hang ko shop"
    FE->>API: POST /chat { message, context, product: "hg-1144-rx-78-2-gundam" }
    API->>API: ChatRequest kiểm tra (≤ 500 ký tự, context hợp lệ), giới hạn 20 tin/phút
    API->>S: reply(message, context, user, product)
    S->>S: Chuẩn hoá: bỏ dấu, teencode "ko" → "khong"; sửa lỗi gõ theo từ vựng shop
    S->>DB: Lấy sản phẩm đang mở (chỉ sản phẩm đang bán)
    S->>S: Lần lượt các bộ xử lý → ProductQuestions nhận: hỏi "còn hàng", "cái này" = sản phẩm đang mở
    S-->>FE: { intent: product_info, text: "… chỉ còn 3 cái thôi, bạn đặt sớm nhé.", products, context.focus, suggestions }
    FE-->>K: Bong bóng trả lời + thẻ sản phẩm + câu gợi ý ("Hợp bé mấy tuổi?", "Có món nào tương tự không?")
    Note over FE: Lưu context; câu sau gửi lại để bot nhớ đang nói về món nào
```

### Cách chọn câu trả lời

```mermaid
flowchart TD
    A[Tin nhắn] --> B[Chuẩn hoá: bỏ dấu, chữ thường, teencode<br/>sửa lỗi gõ theo từ vựng shop]
    B --> AC{Huỷ đơn / giỏ hàng / yêu thích /<br/>gợi ý cho tôi?}
    AC -- có --> AC1[Đọc tài khoản của khách<br/>chưa đăng nhập thì mời đăng nhập]
    AC -- không --> FQ{Câu hỏi thường gặp?<br/>cách đặt hàng, chính hãng, tài khoản}
    FQ -- có --> FQ1[Trả lời theo quy trình thật của shop]
    FQ -- không --> C{Đơn hàng / đổi trả / thanh toán /<br/>phí ship / hotline?}
    C -- có --> C1[Trả lời từ dữ liệu thật<br/>đơn chỉ của chính khách]
    C -- không --> D{Đang tư vấn quà và câu này<br/>trả lời câu bot vừa hỏi?}
    D -- có --> D1[Ghi nhận tuổi / trai-gái / sở thích / ngân sách<br/>→ hỏi bước còn thiếu hoặc ra danh sách]
    D -- không --> E{Hỏi về 1 sản phẩm?<br/>cái thứ 2, cái này, tên món, trang đang mở}
    E -- có --> E1[Chỉ trả lời phần được hỏi: giá, còn hàng,<br/>độ tuổi, hãng, mô tả; so sánh; tương tự; đắt quá]
    E -- không --> F{Hỏi quà / đồ chơi cho bé<br/>mà chưa nêu loại, giá?}
    F -- có --> F1[Dùng lại tuổi / trai-gái đã biết, hỏi bước còn thiếu:<br/>tuổi → trai-gái → sở thích → ngân sách]
    F -- không --> G{Xem mẫu khác?}
    G -- có --> G1[Các món chưa xem của cùng bộ lọc]
    G -- không --> H[Tách giá, tuổi, danh mục, thương hiệu,<br/>sắp xếp, giảm giá; phần chữ còn lại = tên]
    H --> I{Chỉ nêu thêm điều kiện?}
    I -- có --> I1[Cộng vào bộ lọc cũ]
    I -- không --> I2[Tìm mới, nhớ tuổi của bé]
    I1 --> J[Tối đa 4 thẻ + lý do gợi ý + link danh sách;<br/>không ra thì nới dần và nói rõ]
    I2 --> J
    H -- không giống tìm hàng --> K{Chào / cảm ơn?}
    K -- có --> K1[Chào lại / gợi ý theo trang đang mở]
    K -- không --> L[Không hiểu: xin lỗi,<br/>gợi ý câu hỏi + số hotline]
```

### Bộ hiểu câu

| Khách gõ | Bot hiểu |
|---|---|
| "ko", "k", "j", "bn", "dc", "v", "sp", "sdt"… | không, gì, bao nhiêu, được, vậy, sản phẩm, số điện thoại ("500 k" vẫn là 500 nghìn) |
| "gundum", "tamia", "lufy" | Gundam, Tamiya, Luffy (sửa lỗi gõ, bot nói rõ "Mình hiểu “gundum” là “Gundam” nhé") |
| "dưới 800k", "không quá 800.000đ" | giá ≤ 800.000 |
| "trên 500k", "2 triệu trở lên" | giá ≥ … |
| "từ 1 đến 2 triệu" | 1.000.000 – 2.000.000 (số đầu mượn đơn vị của số sau) |
| "tầm 1 triệu", "khoảng 1tr" | 800.000 – 1.200.000 (±20%) |
| "1tr5", "1.5 triệu", "2 củ" | 1.500.000, 1.500.000, 2.000.000 |
| "bé 6 tuổi" | sản phẩm có độ tuổi tối thiểu ≤ 6 |
| "gunpla", "mô hình xe", "lắp ráp", "board game"… | danh mục (theo tên, slug và tên gọi khác) |
| "bandai", "good smile"… | thương hiệu |
| "rẻ nhất", "đắt nhất", "bán chạy", "mới nhất" | cách sắp xếp |
| "đang giảm giá", "khuyến mãi" | chỉ món đang giảm giá |
| "cái thứ 2", "cái đầu tiên", "cái cuối", "cái 1 và cái 3" | vị trí trong danh sách vừa hiện |
| "nó", "cái này", "sản phẩm này" | món đang bàn, hoặc trang sản phẩm đang mở |
| "còn hàng không", "giá bao nhiêu", "hợp bé mấy tuổi", "hãng nào", "giới thiệu" | phần cần trả lời về sản phẩm |
| "so sánh", "tương tự", "đắt quá" | so sánh 2 món / món cùng loại giá gần / món cùng loại rẻ hơn |
| phần chữ còn lại, VD "nendoroid miku" | tìm theo tên: phải có đủ các từ, không cần liền nhau |

Sửa lỗi gõ chỉ làm khi chắc chắn: từ dài ≥ 4 ký tự, không phải từ tiếng Việt thông dụng, cùng chữ cái đầu, lệch 1 ký tự (2 nếu từ dài ≥ 7) và chỉ có đúng một từ gần nhất.

### Trí nhớ cuộc trò chuyện (`context`)

Bot không lưu gì trên server. Mỗi câu trả lời kèm `context`, frontend gửi lại nguyên vẹn ở tin sau:

| Khoá | Dùng để |
|---|---|
| `q`, `category`, `brand`, `min_age`, `price_min`, `price_max`, `sort`, `on_sale` | Bộ lọc đang dùng. "Còn của Bandai không?" cộng thêm vào; đổi danh mục / tên thì tìm mới nhưng vẫn nhớ tuổi của bé |
| `min_shown`, `max_shown` | "Còn cái nào rẻ hơn / xịn hơn không?" |
| `shown`, `seen` | "Cái thứ 2…" (danh sách vừa hiện); "Xem mẫu khác" không lặp món đã xem |
| `focus`, `page` | Món đang bàn ("nó", "cái này"); mở trang sản phẩm khác thì "cái này" đổi theo |
| `gift`, `ask`, `done`, `gender` | Tư vấn quà: câu đang hỏi dở (`age` / `gender` / `interest` / `budget`), các bước đã trả lời hoặc bỏ qua (không hỏi lại), bé trai / gái (`any` = không quan trọng) |

Câu không liên quan (hỏi phí ship giữa chừng) được trả lời bình thường, trí nhớ giữ nguyên, chỉ bỏ câu đang hỏi dở.

### Tư vấn quà từng bước

Các bước theo thứ tự: **tuổi → bé trai hay gái → bé thích loại nào → ngân sách**. Mỗi lượt bot gom những gì đã biết (trong câu vừa gõ + `context`) rồi chỉ hỏi **bước còn thiếu đầu tiên**:

- Câu đã có sẵn thông tin thì bỏ qua bước đó: "đồ chơi cho bé 6 tuổi" → cho xem luôn vài món hợp 6 tuổi và hỏi "bé trai hay bé gái?".
- Khách nêu thêm thông tin ở bất kỳ lúc nào thì bot cập nhật rồi đi tiếp, **không bắt đầu lại**: "bé gái thì sao?" giữ tuổi 6, đổi sang gợi ý cho bé gái. Đã tư vấn xong mà hỏi "còn bé trai thì sao?" thì nhớ tuổi, chỉ hỏi lại sở thích. Gõ một con số sau khi đã có danh sách: số nhỏ (≤ 18) là tuổi, số lớn là ngân sách ("500" = 500k).
- "Sao cũng được" / "trai gái gì cũng được" → bước đó ghi vào `done`, không hỏi lại.
- Đã biết tuổi thì mỗi câu hỏi đều kèm vài món phù hợp, câu hỏi chỉ để lọc kỹ hơn. Phụ kiện không được gợi ý làm quà khi khách chưa chọn loại.
- Ngân sách không có món nào → bot nói rõ và đưa mấy món rẻ nhất còn lại thay vì dừng.

**Bé trai / gái:** mỗi sản phẩm có trường `gender` (bé trai / bé gái / cả hai). Biết là bé trai hay gái thì bot bỏ các món dành riêng cho bé kia, **xếp các loại bé hay thích lên đầu** (bé trai: Gundam, Mô hình xe, LEGO; bé gái: LEGO, Funko Pop, Anime Figure), đổi thứ tự nút gợi ý sở thích và gọi đúng "bé trai / bé gái" trong câu. Khách đã nêu loại hoặc tên cụ thể (bé gái thích Gundam) thì theo ý khách, không lọc theo giới tính.

### Giống chatbot các sàn: tài khoản, câu hỏi thường gặp, thao tác ngay trong chat

| Khách hỏi | Bot làm | Ghi chú |
|---|---|---|
| "giỏ hàng của tôi" | Liệt kê món trong giỏ (số lượng trên dòng lý do), tạm tính (chưa gồm phí ship); báo món hết hàng / ngừng bán; nút "Thanh toán ngay" (hoặc "Mở giỏ hàng" khi có món không mua được) | Dùng `CartService::summary` — cùng cách tính với trang giỏ hàng |
| "sản phẩm yêu thích của tôi" | Món đã lưu (mới lưu trước), nhắc món đang giảm giá / tạm hết hàng | Hỏi tiếp "cái thứ 2…", "so sánh…" được vì bot ghi nhớ danh sách vừa hiện |
| "gợi ý cho tôi", "có gì hợp với mình" | Món bán chạy cùng danh mục với những gì khách đã mua / yêu thích, bỏ món đã mua; chưa có lịch sử thì đưa món bán chạy nhất | Chưa đăng nhập: mời đăng nhập để gợi ý chuẩn hơn |
| "huỷ đơn được không" | Giải thích quy tắc (tự huỷ khi "Chờ xác nhận", đã xác nhận / đang giao thì gọi hotline, đã chuyển khoản thì shop hoàn tiền) + các đơn còn huỷ được | Bot không tự huỷ — khách bấm "Huỷ đơn" trong trang chi tiết đơn (tránh huỷ nhầm) |
| "đặt hàng như thế nào", "hàng có chính hãng không", "đổi mật khẩu ở đâu" | Trả lời theo quy trình thật của shop; quên mật khẩu → hotline | Không hứa chính sách shop không có |
| "xin chào" khi đã đăng nhập | Chào theo tên | Tin chào đầu tiên cũng gọi tên và gợi ý "Giỏ hàng của tôi", "Gợi ý cho tôi" |

Trên giao diện: mỗi thẻ sản phẩm trong chat có **nút thêm vào giỏ** (chưa đăng nhập thì chuyển sang trang đăng nhập); thẻ đơn hàng có **thanh tiến trình** Đặt → Xác nhận → Giao → Hoàn thành; mỗi tin có **giờ gửi**; sau 8 giây ở trang, **bong bóng mời chat** hiện cạnh nút chat kèm chấm đỏ (mỗi phiên một lần, ở trang sản phẩm thì mời hỏi về chính món đó).

### Dòng lý do trên thẻ sản phẩm

Mỗi thẻ có tối đa 2 lý do lấy từ dữ liệu thật, theo thứ tự: đang giảm X% → chỉ còn N cái / tạm hết → hợp bé từ X tuổi (khi khách nêu tuổi) → đã bán N (khi xếp theo bán chạy) → shop đề xuất.

- **An toàn:** tra đơn chỉ trong đơn của tài khoản đang gửi token. Đoán mã đơn của người khác chỉ nhận câu "không thấy đơn". Sản phẩm ẩn hoặc đã xoá không bao giờ hiện, kể cả khi gửi slug của trang ẩn.
- **Lịch sử chat** chỉ nằm trong `sessionStorage` của trình duyệt, không lưu database, và tự xoá khi đăng nhập hoặc đăng xuất.
- **Giới hạn:** bot không hiểu ý kiến chủ quan ("cái nào đẹp hơn?") hay câu ngoài phạm vi shop; những câu đó bot nói thẳng là chưa hiểu và gợi ý hotline. Nếu sau này cần, có thể nối thêm mô hình AI (VD Ollama chạy trên máy) ở bước "không hiểu" mà không phải sửa các bước trước.
