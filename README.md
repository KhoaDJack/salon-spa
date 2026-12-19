# 💈 Luna Beauty & Spa — Website Quản Lý Lịch Hẹn & Dịch Vụ Tiệm Tóc / Spa

> **Đồ án Tốt nghiệp Đại học — Ngành Công nghệ Thông tin**  
> **Trường Đại học Lạc Hồng (LHU)** · Khoa Công nghệ Thông tin  
> **Sinh viên thực hiện:** Trần Trọng Khoa (`524000436` – Lớp `24CT502`)  
> **Giảng viên hướng dẫn:** ThS. Nguyễn Minh Phúc  

---

## ✨ Tính năng nổi bật

Hệ thống số hóa trọn vẹn quy trình đặt lịch, điều phối và thống kê của tiệm tóc / spa trên **3 cổng vận hành tách biệt** với **9 mô-đun (M1–M9)** và phân quyền **RBAC 5 vai trò** (`admin`, `manager`, `receptionist`, `staff`, `customer`):

1. **Cổng Khách hàng (`index.php`, `pages/*`):**
   - Giao diện thương hiệu **Luna Beauty & Spa** (tông kem ngà ấm `#FAF3EB`, vàng đồng `#B07D38`, nâu espresso `#2D1B12`), thanh điều hướng & chân trang 4 cột dùng chung (`includes/navbar.php`, `includes/footer.php`) và trang Giới thiệu riêng (`pages/about.php`).
   - Xem bảng giá dịch vụ có lọc/tìm kiếm tự động ẩn dịch vụ khi danh mục cha tắt (M1).
   - Đặt lịch đa dịch vụ (Combo) không cần đăng nhập, tự động cộng tiền & thời lượng, kiểm tra **giao thoa khoảng giờ `[start, end)`** và **khóa dòng `SELECT ... FOR UPDATE`** chống đặt trùng đồng thời (M2).
   - Mã QR thanh toán mô phỏng (`pages/demo_payment.php`, token SHA-256) (M9).
   - Tra cứu bảo mật bằng cặp **Số điện thoại + Mã đơn** (`pages/my_appointments.php`), tự hủy đơn trước giới hạn cấu hình, đánh giá 1–5 sao, nút hiện/ẩn mật khẩu & hộp thoại Warning xác nhận đổi mật khẩu (M3, M5, M6).
2. **Cổng Chuyên viên / Thợ (`/staff/`):**
   - Cách ly hoàn toàn phiên làm việc theo `staff_id` (chống IDOR).
   - Theo dõi lịch phục vụ cá nhân kèm cột **Tổng Tiền**, cập nhật tiến độ (*Đang làm → Hoàn tất* có Modal Warning xác nhận doanh thu), điểm danh ca trực theo ngày (`staff/shifts.php`), xem phản hồi sao (`0.0` khi chưa có đánh giá) và thống kê năng suất + xuất Excel (`staff/analytics.php`).
3. **Cổng Quản trị & Lễ tân (`/admin/`):**
   - Điều phối lịch hẹn, tạo đơn Walk-in tại quầy, ghi vết lịch sử tự động **Audit Log** qua Stored Procedure (`sp_update_appointment_status`), chặn truy cập trái phép **HTTP 403** theo RBAC.
   - Quản lý Dịch vụ/Danh mục (`ON DELETE RESTRICT` bảo vệ lịch sử doanh thu), Nhân sự & Ca trực, CRM khách hàng & Danh sách đen (Blacklist SĐT), Kiểm duyệt đánh giá, 18 tham số cấu hình động (`system_settings`), thống kê biểu đồ **Chart.js** và xuất Excel/CSV UTF-8 (M7, M8).

---

## 🛠️ Yêu cầu môi trường

| Thành phần | Phiên bản khuyến nghị | Ghi chú |
| :--- | :--- | :--- |
| **PHP** | `8.2` – `8.5` (đã kiểm thử trên `8.5.11`) | Bật sẵn extension `pdo_mysql`, `mbstring` |
| **Cơ sở dữ liệu** | **MariaDB 10.6+** / **MariaDB 13.0** (hoặc MySQL 8.0+) | Cổng mặc định dự án: **`3301`** (có thể đổi sang `3306`) |
| **Công cụ quản trị CSDL** | **HeidiSQL** (cài sẵn kèm bộ cài MariaDB trên Windows) | Dùng để tạo DB và nạp file SQL nhanh |
| **Trình duyệt** | Chrome / Edge / Firefox bản mới | Kết nối Internet để tải Bootstrap 5.3, Bootstrap Icons & Google Fonts |

---

## 🚀 Hướng dẫn cài đặt từ A–Z (PHP + MariaDB + HeidiSQL)

### Bước 1: Tải mã nguồn về máy
```bash
git clone https://github.com/KhoaDJack/salon-spa.git
cd salon-spa
```
*(Hoặc bấm nút **Code → Download ZIP** trên GitHub rồi giải nén vào thư mục bất kỳ, ví dụ `C:\salon-spa`.)*

---

### Bước 2: Cài đặt MariaDB & mở HeidiSQL
1. Tải và cài đặt **MariaDB Server** tại https://mariadb.org/download/ *(khi cài trên Windows, nhớ tích chọn kèm **HeidiSQL** — mặc định đã chọn sẵn)*.
2. Trong bước cấu hình MariaDB:
   - Đặt mật khẩu cho tài khoản `root` *(ví dụ trong dự án đang để `1234`, hoặc bạn đặt mật khẩu riêng của bạn)*.
   - Chọn cổng TCP **Port**: mặc định của MariaDB là `3306`, còn trên máy phát triển gốc đang dùng **`3301`** *(dùng cổng nào cũng được, chỉ cần khớp với bước 4)*.
   - Đảm bảo dịch vụ **MariaDB** đang ở trạng thái **Running** trong Windows Services.

---

### Bước 3: Nạp Cơ sở dữ liệu (`salon_spa`) bằng HeidiSQL (1-Click)
1. Mở ứng dụng **HeidiSQL**.
2. Ở màn hình **Session manager**, bấm **New** để tạo kết nối mới với các thông số:
   - **Network type:** `MariaDB or MySQL (TCP/IP)`
   - **Hostname / IP:** `127.0.0.1`
   - **User:** `root`
   - **Password:** mật khẩu `root` bạn đã đặt ở Bước 2 *(mặc định dự án: `1234`)*
   - **Port:** `3301` *(hoặc `3306` tùy lúc bạn cài MariaDB)*
3. Bấm **Open** để đăng nhập vào MariaDB.
4. Trên thanh menu trên cùng của HeidiSQL, chọn:
   - **`File` → `Load SQL file...`** (hoặc nhấn `Ctrl + O`)
   - Chọn tệp **`database/salon_spa_full.sql`** *(tệp trọn gói gồm đủ lệnh tạo database `salon_spa`, **12 bảng chuẩn 3NF**, **12 khóa ngoại**, **2 Stored Procedures** và dữ liệu mẫu)*.
   - Nếu HeidiSQL hỏi bảng mã (Encoding), chọn **`UTF-8`** rồi bấm OK.
5. Nhấn **`F9`** (hoặc nút mũi tên xanh **Execute SQL**) để chạy toàn bộ tệp SQL.
6. Nhấn **`F5`** ở cây thư mục bên trái để làm mới → bạn sẽ thấy database **`salon_spa`** với đầy đủ **12 bảng** và **2 thủ tục lưu trữ** (`sp_get_dashboard_stats`, `sp_update_appointment_status`).

> **Ghi chú kỹ thuật:** Nếu bạn muốn dựng từng bước theo lịch sử nâng cấp thay vì dùng `salon_spa_full.sql`, thư mục `database/` vẫn lưu đầy đủ bộ kịch bản gốc (`test.sql` → `sample_data.sql` → `remake_schema.sql` → `migrate_m5.php` → `migrate_m8.php` → `migrate_m9_demo_payments.php` → `migrate_fk_integrity.php`).

---

### Bước 4: Cấu hình kết nối CSDL trong PHP
Mở tệp [`config/db.php`](config/db.php) và kiểm tra 5 dòng kết nối đầu tệp khớp với máy của bạn:

```php
$host     = '127.0.0.1';
$port     = '3301';      // Đổi thành '3306' nếu máy bạn cài MariaDB ở cổng mặc định 3306
$dbname   = 'salon_spa';
$username = 'root';
$password = '1234';      // Đổi thành mật khẩu root MariaDB trên máy của bạn
```

> **Kiểm tra extension PHP:** Mở tệp `php.ini` của PHP, chắc chắn dòng `extension=pdo_mysql` và `extension=mbstring` đã được bỏ dấu chấm phẩy (`;`) ở đầu dòng.

---

### Bước 5: Khởi chạy Website
Chọn **1 trong 2 cách** sau:

- **Cách 1 — Chạy nhanh bằng dòng lệnh (Khuyên dùng, không cần quyền Admin):**
  Mở PowerShell / Terminal ngay trong thư mục `salon-spa` và chạy:
  ```bash
  php -S 127.0.0.1:8000
  ```
  Sau đó mở trình duyệt truy cập: **http://127.0.0.1:8000**

- **Cách 2 — Chạy bằng kịch bản khởi động sẵn trên Windows:**
  Nhấp đúp tệp `start_server.bat` *(kịch bản sẽ tự đăng ký tên miền nội bộ `http://lunabeautyspa.local/` và khởi động PHP Built-in Server trên cổng `80` hoặc `8000`)*.

> **Mẹo quét mã QR thanh toán Demo từ điện thoại:** Khởi động server bằng lệnh `php -S 0.0.0.0:8000`, đảm bảo điện thoại và máy tính dùng chung Wi-Fi, sau đó nhập IPv4 máy tính (ví dụ `http://192.168.1.x:8000/`) ngay ở khung mã QR trên trang đặt lịch.

---

## 🔑 Tài khoản dùng thử (Demo Accounts)

Đăng nhập tập trung tại: **`/pages/login.php`**

| Vai trò | Tên đăng nhập | Mật khẩu | Cổng truy cập & Ghi chú |
| :--- | :--- | :--- | :--- |
| **Super Admin** | `admin` | `123` | `/admin/index.php` — Toàn quyền quản trị, thống kê, cấu hình |
| **Lễ tân (Receptionist)** | `letan` | `123` | `/admin/index.php` — Điều phối đơn/CRM; **bị chặn HTTP 403** ở Thống kê/Tài khoản/Cấu hình |
| **Chuyên viên / Thợ** | `staff` | `123` | `/staff/index.php` — Lịch hẹn cá nhân, Tổng tiền, Điểm danh ca, Đánh giá & Năng suất |
| **Khách hàng** | `KhoaPC` | `123456` | `/pages/profile.php` — Hồ sơ thành viên, lịch sử chi tiêu, đặt lại & đánh giá |

*(Xem thêm danh sách các tài khoản thử nghiệm phụ trong tệp [`tai-khoan-mat-khau.txt`](tai-khoan-mat-khau.txt).)*

---

## 📁 Cấu trúc thư mục chính

```text
salon-spa/
├── index.php                     # Trang chủ thương hiệu Luna Beauty & Spa
├── start_server.bat              # Kịch bản chạy nhanh server nội bộ trên Windows
├── includes/                     # Thành phần dùng chung (navbar.php, footer.php 4 cột)
├── pages/                        # Cổng Khách hàng (about, services, staff, booking, my_appointments, profile, login, register, demo_payment)
├── staff/                        # Cổng Chuyên viên / Thợ (index, shifts, reviews, analytics, services, auth_check)
├── admin/                        # Cổng Quản trị & Lễ tân (index, services, staff, customers, reviews, users, settings, analytics, auth_check)
├── config/                       # Kết nối PDO (db.php), thuật toán chống trùng lịch (booking_conflict.php), cấu hình chạy local
├── database/                     # File SQL 1-click (salon_spa_full.sql) & các script schema/migration
├── css/ & js/ & images/          # Giao diện Luna Beauty & Spa, chuông thông báo Web Audio & hình ảnh
├── tests/                        # Kịch bản kiểm thử đồng thời đa tiến trình & hồi quy
└── docs/                         # Tài liệu kỹ thuật hệ thống
```

---

## 🧪 Chạy bộ kiểm thử tự động (tùy chọn)
Sau khi cài đặt xong CSDL và PHP, bạn có thể chạy lại kiểm thử tranh chấp đồng thời đa tiến trình (`SELECT ... FOR UPDATE`) ngay từ Terminal:
```bash
php tests/test_booking_concurrency.php
```
