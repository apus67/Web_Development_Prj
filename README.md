# UIT-FIXED — Hệ thống Quản lý & Báo cáo Sự cố Cơ sở Vật chất UIT

**UIT-FIXED** là ứng dụng web nội bộ hỗ trợ tiếp nhận, theo dõi và xử lý các sự cố cơ sở vật chất tại Trường Đại học Công nghệ Thông tin (UIT) như hỏng máy chiếu, mất điện, lỗi mạng Wi-Fi, hỏng quạt/máy lạnh, bàn ghế...

Phiên bản hiện tại được xây dựng bằng **PHP 8.2+ (MVC thuần)**, **MariaDB/MySQL (PDO)**, **HTML/CSS/JavaScript (jQuery 3.7.1 AJAX)** và tích hợp **Cloudinary** để lưu trữ hình ảnh. Hệ thống không yêu cầu Node.js, Docker hay bước build phức tạp.

### Nhóm người dùng chính

- **Sinh viên (`STUDENT`)**: Gửi báo cáo sự cố kèm tối đa 3 ảnh hiện trường, theo dõi tiến độ xử lý hoặc hủy báo cáo khi còn ở trạng thái chờ duyệt.
- **Quản trị viên (`ADMIN`)**: Xem bảng thống kê tổng quan, duyệt hoặc từ chối báo cáo, phân công kỹ thuật viên kèm hạn xử lý, quản lý danh mục sự cố, phòng ban và tài khoản.
- **Kỹ thuật viên (`TECH_STAFF`)**: Tiếp nhận công việc được giao, cập nhật ghi chú tiến độ và báo cáo hoàn tất kèm ảnh nghiệm thu (tối đa 5 ảnh).

---

## Cấu trúc thư mục & Công dụng từng file

```text
UIT-FIXED/
├── public/                         # Document root duy nhất (trình duyệt truy cập vào đây)
│   ├── index.php                   # Front controller: kiểm tra phiên đăng nhập, phân quyền, điều hướng
│   ├── .htaccess                   # Cấu hình bảo mật cho Apache (chặn directory listing & file ẩn)
│   └── assets/                     # Tài nguyên tĩnh phía Frontend
│       ├── style.css               # Giao diện chính, màu sắc, responsive desktop/mobile
│       ├── app.js                  # Xử lý tương tác UI & gọi API bằng jQuery AJAX
│       ├── dashboard.js            # Vẽ biểu đồ & số liệu cho trang Tổng quan Admin
│       ├── jquery.min.js           # Thư viện jQuery 3.7.1 tích hợp sẵn
│       ├── uit-logo-badge.png      # Logo UIT hiển thị trên màn hình đăng nhập & sidebar
│       └── favicon.png             # Biểu tượng tab trình duyệt
│
├── app/                            # Mã nguồn Backend (PHP MVC)
│   ├── bootstrap.php               # Nạp biến môi trường (.env.php-local), múi giờ +07:00, autoloader
│   ├── Core/                       # Thành phần lõi
│   │   ├── Database.php            # Quản lý kết nối PDO, truy vấn chuẩn bị (prepared statements) & transaction
│   │   └── HttpError.php           # Lớp ngoại lệ chuẩn hóa mã lỗi và thông báo HTTP
│   ├── Controllers/                # Điều phối request
│   │   └── ApiController.php       # Tiếp nhận yêu cầu API/UI, kiểm tra CSRF, rate-limit đăng nhập & phân quyền
│   ├── Models/                     # Truy xuất dữ liệu
│   │   ├── User.php                # Xác thực, kiểm tra vai trò, validate email @gm.uit.edu.vn & mật khẩu
│   │   └── Report.php              # Tìm kiếm, lọc, phân trang danh sách báo cáo theo phạm vi quyền hạn
│   ├── Services/                   # Xử lý nghiệp vụ
│   │   ├── Workflow.php            # Luồng báo cáo: tạo, hủy, duyệt/từ chối, phân công, tiếp nhận, hoàn tất
│   │   ├── Administration.php      # Quản trị danh mục, phòng ban, tài khoản Sinh viên & Kỹ thuật viên
│   │   ├── Statistics.php          # Tổng hợp số liệu & xu hướng thống kê (7/30/90 ngày, toàn kỳ)
│   │   └── Cloudinary.php          # Kiểm tra định dạng/dung lượng ảnh và upload qua Cloudinary REST API
│   └── Views/                      # Giao diện HTML/PHP
│       ├── auth.php                # Trang Đăng nhập / Đăng ký
│       └── layout.php              # Khung giao diện chính sau khi đăng nhập
│
├── database/                       # Thiết kế CSDL & dữ liệu danh mục
│   ├── schema.sql                  # Câu lệnh SQL tạo 14 bảng dữ liệu (InnoDB, utf8mb4)
│   └── uit-rooms.json              # Danh sách 113 phòng học và khu vực thực tế của UIT
│
├── scripts/                        # Công cụ hỗ trợ cài đặt & triển khai cục bộ
│   ├── setup.php                   # Tạo DB, dựng 14 bảng, nạp 113 phòng, danh mục & 3 tài khoản demo
│   └── deploy-local.ps1            # Tạo junction trên Windows từ public/ vào C:\xampp\htdocs\uit-fixed
│
├── tests/                          # Bộ kiểm thử tự động
│   ├── workflow.php                # Kiểm thử toàn bộ quy trình nghiệp vụ trên DB nháp (tự dọn sau khi chạy)
│   ├── http.php                    # Kiểm thử API localhost, CSRF, phân quyền & CRUD
│   ├── qa-regression.php           # Kiểm thử hồi quy đảm bảo các lỗi đã sửa không tái diễn
│   ├── browser-fixture.php         # Tạo dữ liệu mẫu phục vụ kiểm thử trên trình duyệt
│   └── dashboard.test.cjs          # Kiểm tra logic xử lý số liệu trang Tổng quan
│
├── doc/                            # Tài liệu thiết kế, sơ đồ DBML & ghi chú chuyển đổi PHP
├── .env.php-local.example          # File mẫu cấu hình kết nối DB, tài khoản demo & Cloudinary
├── composer.json                   # Khai báo yêu cầu phiên bản PHP, extension & autoload PSR-4
├── .gitignore                      # Loại trừ file cấu hình bí mật, thư mục tạm và dữ liệu không cần push
├── LICENSE                         # Giấy phép mã nguồn mở MIT
└── README.md                       # Tài liệu hướng dẫn cấu trúc và cách chạy dự án
```

### Tóm tắt vai trò từng khu vực

| Thư mục / File | Vai trò chính |
|---|---|
| `public/` | Cổng vào web duy nhất; chứa `index.php`, `.htaccess` và CSS/JS/hình ảnh. |
| `app/` | Toàn bộ logic Backend PHP MVC (Controllers, Models, Services, Views, Core). |
| `database/` | Cấu trúc 14 bảng (`schema.sql`) và danh mục 113 phòng UIT (`uit-rooms.json`). |
| `scripts/` | Script cài đặt database ban đầu (`setup.php`) và liên kết vào XAMPP (`deploy-local.ps1`). |
| `tests/` | Các bài kiểm thử quy trình nghiệp vụ, HTTP API và hồi quy. |
| `doc/` | Tài liệu kiến trúc và đối chiếu chuyển đổi sang PHP MVC ([`doc/php-migration.md`](doc/php-migration.md)). |

---

## Yêu cầu môi trường

- **PHP >= 8.2** với các extensions được bật: `pdo`, `pdo_mysql`, `mbstring`, `curl`, `fileinfo`.
- **Apache** và **MariaDB / MySQL** (khuyên dùng **XAMPP** trên Windows để có sẵn toàn bộ).
- **Không bắt buộc** Node.js, npm build, Docker hay `composer install` (`app/bootstrap.php` đã có autoloader tích hợp sẵn).
- **Tài khoản Cloudinary** *(tùy chọn)*: Chỉ cần nếu sử dụng tính năng tải ảnh sự cố và ảnh nghiệm thu lên đám mây.

---

## Hướng dẫn cài đặt & chạy dự án

### Bước 1: Clone mã nguồn về máy

```bash
git clone https://github.com/apus67/Web_Development_Prj.git
cd Web_Development_Prj
```

### Bước 2: Khởi động Apache và MySQL

Mở **XAMPP Control Panel** và bấm **Start** cho cả **Apache** và **MySQL**.

> **Lưu ý kiểm tra PHP extensions:** Trong `C:\xampp\php\php.ini`, đảm bảo các dòng `extension=pdo_mysql`, `extension=mbstring`, `extension=curl`, `extension=fileinfo` không bị comment dấu `;`.

### Bước 3: Tạo file cấu hình `.env.php-local`

Sao chép file mẫu `.env.php-local.example` thành `.env.php-local`:

- **Trên Windows PowerShell:**
  ```powershell
  Copy-Item .env.php-local.example .env.php-local
  ```
- **Trên macOS / Linux / Git Bash:**
  ```bash
  cp .env.php-local.example .env.php-local
  ```

Mở `.env.php-local` và điền thông tin phù hợp:

| Biến | Ý nghĩa | Giá trị gợi ý |
|---|---|---|
| `DB_HOST` | Địa chỉ máy chủ MySQL/MariaDB | `127.0.0.1` |
| `DB_PORT` | Cổng MySQL/MariaDB | `3306` |
| `DB_NAME` | Tên database của ứng dụng | `uit_fixed_php` |
| `DB_USER` | Tài khoản DB cho ứng dụng | `uit_fixed_app` |
| `DB_PASSWORD` | Mật khẩu của `DB_USER` | Tự đặt mật khẩu ngẫu nhiên |
| `DB_SETUP_USER` | Tài khoản có quyền tạo DB/User khi chạy `setup.php` | `root` |
| `DB_SETUP_PASSWORD` | Mật khẩu của `DB_SETUP_USER` (XAMPP mặc định để trống) | *(để trống nếu dùng XAMPP mặc định)* |
| `DEMO_PASSWORD` | Mật khẩu dùng chung cho 3 tài khoản demo khi khởi tạo | Tự đặt mật khẩu cục bộ |
| `CLOUDINARY_CLOUD_NAME` | Cloud Name trên Cloudinary *(tùy chọn)* | Lấy từ Cloudinary Dashboard |
| `CLOUDINARY_API_KEY` | API Key trên Cloudinary *(tùy chọn)* | Lấy từ Cloudinary Dashboard |
| `CLOUDINARY_API_SECRET` | API Secret trên Cloudinary *(tùy chọn)* | Lấy từ Cloudinary Dashboard |

### Bước 4: Khởi tạo database & nạp dữ liệu nền

Chạy script cài đặt một lần (trên Windows dùng PHP của XAMPP hoặc `php` nếu đã thêm vào PATH):

```powershell
C:\xampp\php\php.exe scripts/setup.php
```

Script này thực hiện an toàn (không xóa hay ghi đè dữ liệu hiện có):
- Tạo database `uit_fixed_php` (charset `utf8mb4`).
- Dựng 14 bảng từ `database/schema.sql`.
- Tạo user `DB_USER` với quyền giới hạn (`SELECT, INSERT, UPDATE, DELETE`).
- Nạp sẵn 113 phòng/khu vực UIT từ `database/uit-rooms.json`, các phòng ban và danh mục sự cố mẫu.
- Khởi tạo 3 tài khoản demo với mật khẩu lấy từ `DEMO_PASSWORD`.

### Bước 5: Chạy ứng dụng

Bạn có thể chọn **1 trong 3 cách** dưới đây:

- **Cách 1 — Chạy qua XAMPP trên Windows (khuyên dùng):**
  Chạy script nối thư mục `public/` vào `C:\xampp\htdocs\uit-fixed` (không ghi đè nếu đã có thư mục khác):
  ```powershell
  powershell -ExecutionPolicy Bypass -File scripts/deploy-local.ps1
  ```
  Sau đó mở trình duyệt tại: **`http://localhost:8080/uit-fixed/`** *(hoặc **`http://localhost/uit-fixed/`** nếu Apache của bạn dùng cổng 80 mặc định)*.

- **Cách 2 — Chạy nhanh bằng PHP built-in server (không cần cấu hình XAMPP htdocs):**
  ```bash
  php -S 127.0.0.1:8000 -t public
  ```
  Sau đó mở trình duyệt tại: **`http://127.0.0.1:8000/`** *(vẫn cần bật MySQL/MariaDB)*.

- **Cách 3 — Trỏ Apache VirtualHost trực tiếp:**
  Cấu hình `DocumentRoot` của Apache VirtualHost trỏ thẳng vào thư mục `public/` của dự án.

---

## Tài khoản trải nghiệm (Demo)

Sau khi chạy `scripts/setup.php`, bạn có thể đăng nhập bằng một trong 3 tài khoản sau (mật khẩu là giá trị `DEMO_PASSWORD` bạn đã cấu hình trong `.env.php-local`):

| Vai trò | Email đăng nhập |
|---|---|
| Quản trị viên (`ADMIN`) | `admin@gm.uit.edu.vn` |
| Sinh viên (`STUDENT`) | `student@gm.uit.edu.vn` |
| Kỹ thuật viên (`TECH_STAFF`) | `staff@gm.uit.edu.vn` |

---

## Kiểm thử tự động

Dự án cung cấp sẵn bộ kiểm thử giúp xác minh nghiệp vụ và HTTP API:

```powershell
# 1. Kiểm thử toàn bộ quy trình nghiệp vụ (tạo database nháp riêng và tự dọn sau khi chạy)
C:\xampp\php\php.exe tests/workflow.php

# 2. Kiểm thử HTTP API, CSRF, phân quyền & CRUD trên localhost (yêu cầu server đang chạy)
C:\xampp\php\php.exe tests/http.php

# 3. Kiểm thử hồi quy QA
C:\xampp\php\php.exe tests/qa-regression.php
```

---

## Lưu ý bảo mật & Tài liệu tham khảo

- File `.env.php-local` chứa thông tin mật khẩu DB và khóa Cloudinary đã được thêm vào `.gitignore` — **tuyệt đối không commit** lên GitHub.
- Không sử dụng tài khoản và mật khẩu demo cho môi trường triển khai công khai (production).
- Tham khảo thêm chi tiết kiến trúc và đối chiếu chuyển đổi sang PHP MVC tại [`doc/php-migration.md`](doc/php-migration.md).
