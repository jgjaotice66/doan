# Toy Store – Website thương mại điện tử bán đồ chơi sưu tầm

Đồ án: cửa hàng trực tuyến bán figure, mô hình Gundam, LEGO, Funko…

**Tính năng chính**

- **Khách:** xem và lọc sản phẩm (danh mục, thương hiệu, độ tuổi, giá), yêu thích, giỏ hàng, đặt hàng (COD hoặc chuyển khoản bằng mã VietQR), theo dõi và huỷ đơn, yêu cầu trả hàng kèm ảnh / video, đọc tin tức.
- **Hỗ trợ khách:** chatbot hiểu câu tự nhiên (không dấu, teencode, sai chính tả nhẹ), nhớ ngữ cảnh nhiều lượt, trả lời giá / còn hàng / độ tuổi của từng sản phẩm, so sánh, gợi ý món tương tự, tư vấn quà từng bước, xem giỏ hàng / yêu thích, gợi ý riêng theo lịch sử mua, thêm vào giỏ ngay trong chat, tra đơn (có thanh tiến trình), giải đáp chính sách và câu hỏi thường gặp; lời mời chat tự động (theo kịch bản, không dùng AI, không tốn phí); nút gọi hotline.
- **Quản trị viên:** dashboard doanh thu, sản phẩm và ảnh (mô tả soạn bằng trình soạn thảo, chèn được ảnh), danh mục, thương hiệu, đơn hàng và thanh toán, trả hàng và hoàn tiền, kho và lịch sử kho, người dùng, banner, bài viết, cài đặt cửa hàng.
- **Giao diện:** chế độ sáng / tối cho cả cửa hàng và trang quản trị, dùng tốt trên điện thoại, đạt độ tương phản WCAG AA.

| Phần | Công nghệ |
|---|---|
| Backend | Laravel 13 (PHP 8.3), REST API `/api/v1`, Sanctum (token), MySQL |
| Frontend | React 19 + Vite, React Router, TanStack Query, Zustand, Tailwind CSS 4 (cửa hàng), Ant Design 6 (trang quản trị) |
| Kiểm thử | PHPUnit (461 trường hợp feature test), ESLint, Playwright (kịch bản giao diện) |

## Tài liệu

- [Cơ sở dữ liệu (ERD)](docs/erd.md)
- [Use case](docs/use-cases.md)
- [Danh sách API](docs/api.md)
- [Luồng nghiệp vụ và sơ đồ trạng thái](docs/flows.md): kiến trúc, đặt hàng, trạng thái đơn / thanh toán / trả hàng, quy ước doanh thu, tồn kho, chatbot
- [Thiết kế giao diện](docs/ui.md): hệ thống màu, sáng / tối, độ tương phản, bố cục, khả năng truy cập
- [Kiểm thử](docs/testing.md): test tự động theo chức năng, kịch bản trên giao diện, lỗi đã phát hiện và sửa

## 1. Yêu cầu môi trường

| Phần mềm | Phiên bản | Ghi chú |
|---|---|---|
| PHP | 8.3 trở lên | Cần extension `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd`, `intl`, `zip` |
| Composer | 2.x | |
| MySQL | 8.x (hoặc MariaDB 10.6+) | Trên Windows có thể dùng WAMP / XAMPP / Laragon |
| Node.js | 20.19+ hoặc 22+ (đã chạy với 24) | Kèm npm |
| Git | | |

### Chỉnh `php.ini` (để upload video minh chứng trả hàng)

Khách được tải tối đa 5 file minh chứng, mỗi video tới 50 MB. Mặc định PHP chỉ nhận 2 MB / file, nên cần mở `php.ini` của bản PHP đang dùng (`php --ini` cho biết đường dẫn), sửa:

```ini
upload_max_filesize = 64M
post_max_size = 300M
```

Nên sao lưu file gốc trước khi sửa (VD `php.ini.bak`). Sửa xong, khởi động lại `php artisan serve`.

## 2. Cài đặt

### Bước 1 – Lấy mã nguồn

```bash
git clone <địa-chỉ-repo> toystore
cd toystore
```

### Bước 2 – Tạo database

Tạo 2 database rỗng: `toystore` để chạy và `toystore_test` để chạy test. Dùng phpMyAdmin hoặc lệnh:

```sql
CREATE DATABASE toystore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE toystore_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### Bước 3 – Backend

```bash
cd backend
composer install
cp .env.example .env          # Windows CMD: copy .env.example .env
php artisan key:generate
```

Mở `backend/.env` và sửa thông tin kết nối MySQL nếu khác mặc định (`DB_USERNAME=root`, `DB_PASSWORD=` trống). Sau đó nạp dữ liệu demo:

```bash
php artisan app:reset-demo --force
```

Lệnh này tạo bảng, nạp dữ liệu demo và tạo liên kết `public/storage`. Dữ liệu demo gồm:

- 1 admin và 8 khách;
- 8 danh mục, 10 thương hiệu, 60 sản phẩm;
- 3 banner, 6 bài viết;
- khoảng 80 đơn hàng trải trong 11 tháng, đủ mọi trạng thái, kèm 2 yêu cầu trả hàng, để dashboard có số liệu.

### Bước 4 – Frontend

```bash
cd ../frontend
npm install
cp .env.example .env          # VITE_API_URL=http://localhost:8000/api/v1
```

## 3. Chạy dự án

Mở 2 cửa sổ terminal:

```bash
# Terminal 1 – API tại http://localhost:8000
cd backend
php artisan serve

# Terminal 2 – Giao diện tại http://localhost:5173
cd frontend
npm run dev
```

Truy cập **http://localhost:5173**. Trang quản trị ở **http://localhost:5173/admin**.

### Tài khoản demo

| Vai trò | Email | Mật khẩu |
|---|---|---|
| Quản trị viên | `admin@toystore.test` | `password` |
| Khách hàng (có sẵn đơn, yêu cầu trả hàng) | `khach@toystore.test` | `password` |

### Trước khi demo

- **Tài khoản nhận chuyển khoản:** dữ liệu demo dùng số tài khoản mẫu `0000000000`. Muốn quét mã QR bằng app ngân hàng thật, vào **Admin → Cài đặt**, chọn ngân hàng, nhập số tài khoản và tên chủ tài khoản (in hoa, không dấu). Mã QR của các đơn chưa thanh toán đổi theo ngay.
- **Hotline:** nhập số ở **Admin → Cài đặt → Liên hệ** để hiện nút gọi ở góc dưới bên phải cửa hàng (cạnh nút đổi giao diện sáng / tối).
- **Chatbot:** nút chat màu xanh ở góc dưới bên phải. Bot trả lời theo kịch bản, không dùng AI (không cần khoá API, không cần mạng ngoài). Câu demo gợi ý: "co gundum nao duoi 1tr ko" (sửa lỗi gõ + teencode) → "còn của Bandai không" → "cái thứ 2 giá bn" → "so sánh cái 1 và cái 2" → "xem mẫu khác"; "đồ chơi cho bé 6 tuổi" (bot hỏi tiếp trai hay gái) → "bé gái thì sao" (nhớ 6 tuổi, hỏi sở thích) → "LEGO" → "Dưới 300k"; mở một trang sản phẩm rồi hỏi "còn hàng không", "hợp bé mấy tuổi", "đắt quá"; "đơn hàng của tôi", "giỏ hàng của tôi", "gợi ý cho tôi", "huỷ đơn được không" (sau khi đăng nhập; bấm nút giỏ trên thẻ sản phẩm trong chat để thêm vào giỏ). Cách bot hiểu câu: xem UC14 trong `docs/use-cases.md` và mục 8 trong `docs/flows.md`.
- **Làm mới dữ liệu:** chạy `php artisan app:reset-demo`. Lệnh xoá **toàn bộ** dữ liệu và ảnh đã tải lên rồi nạp lại dữ liệu demo, nên phải gõ `yes` xác nhận; thêm `--force` để bỏ qua bước hỏi. Lệnh từ chối chạy khi `APP_ENV=production`.

## 4. Cấu hình riêng của dự án (`backend/.env`)

| Biến | Mặc định | Ý nghĩa |
|---|---|---|
| `FRONTEND_URL` | `http://localhost:5173` | Địa chỉ frontend, dùng cho CORS |
| `SHOP_PROVINCE` | `hcm` | Tỉnh/thành của cửa hàng (mã trong `backend/config/provinces.php`) để xét khách ở gần hay xa |
| `SHIPPING_FEE_SAME_PROVINCE`, `SHIPPING_FEE_SAME_REGION`, `SHIPPING_FEE_OTHER_REGION` | `20000`, `30000`, `45000` | Phí ship cùng tỉnh / cùng miền / khác miền (VND). Giá trị lưu ở Admin → Cài đặt được ưu tiên hơn |
| `SHIPPING_EXTRA_SAME_PROVINCE`, `SHIPPING_EXTRA_SAME_REGION`, `SHIPPING_EXTRA_OTHER_REGION` | `5000`, `7000`, `10000` | Phí cộng thêm cho mỗi kg sau kg đầu (VND) |
| `FREE_SHIPPING_FROM`, `FREE_SHIPPING_MAX` | `2000000`, `50000` | Freeship cho đơn từ mức này, giảm tối đa bao nhiêu (VND). Để trống = tắt / không giới hạn. Sửa được ở Admin → Cài đặt |
| `COD_MAX_FAILED` | `2` | Khách bom từ chừng này đơn COD thì chỉ được đặt bằng chuyển khoản |
| `LOW_STOCK_THRESHOLD` | `5` | Ngưỡng sắp hết hàng chung. Ngưỡng lưu ở Admin → Cài đặt được ưu tiên hơn; sản phẩm và danh mục có thể đặt ngưỡng riêng (ưu tiên: sản phẩm → danh mục → danh mục cha → chung) |
| `SHOP_TIMEZONE` | `Asia/Ho_Chi_Minh` | Múi giờ tính "hôm nay", "tháng này" trên dashboard |
| `RETURN_DAYS` | `10` | Số ngày sau khi đơn hoàn thành mà khách còn được yêu cầu trả hàng |
| `SHOP_HOTLINE` | (trống) | Số hotline ở nút gọi nổi góc dưới bên phải cửa hàng. Giá trị lưu ở Admin → Cài đặt được ưu tiên hơn; trống thì ẩn nút |
| `VIETQR_BANK`, `VIETQR_ACCOUNT`, `VIETQR_ACCOUNT_NAME` | `MB`, `0000000000`, … | Tài khoản nhận tiền mặc định. Giá trị lưu ở Admin → Cài đặt được ưu tiên hơn |

**Quy ước doanh thu:** chỉ tính đơn *Hoàn thành* và *Đã thanh toán*, vào ngày hoàn thành, theo giờ cửa hàng. Tiền hoàn của yêu cầu trả hàng được trừ vào ngày hoàn tiền. Chi tiết xem [docs/flows.md](docs/flows.md#6-quy-ước-tính-doanh-thu).

## 5. Kiểm thử

```bash
# Backend: dùng database toystore_test (cấu hình trong backend/phpunit.xml)
cd backend
php artisan test

# Frontend
cd frontend
npm run lint
npm run build
```

## 6. Cấu trúc thư mục

```
backend/
  app/Enums/             Trạng thái đơn, thanh toán, trả hàng, lý do kho… (kèm luồng chuyển hợp lệ)
  app/Http/Controllers/  Api/ (cửa hàng) và Api/Admin/ (quản trị)
  app/Http/Requests/     Kiểm tra dữ liệu đầu vào (thông báo tiếng Việt)
  app/Services/          Nghiệp vụ: đặt hàng, kho, trả hàng, giỏ, thống kê, chatbot (Chatbot/: tìm hàng, hỏi sản phẩm, tư vấn quà, từ vựng)
  app/Support/           Tiện ích: cài đặt cửa hàng, VietQR, lọc HTML bài viết, bộ hiểu câu chatbot
  app/Queries/           Bộ lọc sản phẩm dùng chung (trang danh sách và chatbot)
  database/seeders/      Dữ liệu demo
  routes/api.php         Toàn bộ API /api/v1
  tests/Feature/         Feature test
frontend/src/
  api/                   Hàm gọi API (axios)
  features/              Hook TanStack Query theo module
  pages/store, pages/admin
  components/, layouts/, stores/ (Zustand)
  components/chat/       Khung chatbot
  index.css              Token màu Mecha Gold (sáng / tối)
docs/                    Tài liệu báo cáo
```

## 7. Lỗi thường gặp

| Hiện tượng | Cách xử lý |
|---|---|
| `SQLSTATE[HY000] [1049] Unknown database` | Chưa tạo database `toystore` (bước 2) hoặc sai tên trong `.env` |
| Ảnh sản phẩm tải lên không hiện | Chạy `php artisan storage:link` |
| Gửi yêu cầu trả hàng có video báo lỗi / mất dữ liệu form | Chưa tăng `upload_max_filesize`, `post_max_size` trong `php.ini` |
| Frontend báo "Không kết nối được máy chủ" | Backend chưa chạy, hoặc `VITE_API_URL` trong `frontend/.env` sai cổng |
| Lỗi CORS | `FRONTEND_URL` trong `backend/.env` phải đúng địa chỉ đang mở frontend |
| Test lỗi kết nối DB | Chưa tạo database `toystore_test` |
| Chatbot báo "Bạn gửi hơi nhanh" | Quá 20 tin / phút, đợi 1 phút |
