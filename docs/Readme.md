# ✂️ Website Quản lý Lịch hẹn & Dịch vụ Tiệm Tóc / Spa (Salon & Spa)

[![PHP](https://img.shields.io/badge/PHP-8.x-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![MariaDB](https://img.shields.io/badge/MariaDB-10.x-003545?logo=mariadb&logoColor=white)](https://mariadb.org/)
[![Bootstrap 5](https://img.shields.io/badge/Bootstrap-5.3-7952B3?logo=bootstrap&logoColor=white)](https://getbootstrap.com/)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://opensource.org/licenses/MIT)

Hệ thống website thương mại & dịch vụ hỗ trợ khách hàng đặt lịch làm tóc, chăm sóc sắc đẹp trực tuyến; tự động ngăn chặn xung đột trùng lịch thợ, tích hợp cổng quản trị phân ca làm việc và theo dõi doanh thu cho chủ tiệm salon/spa.

- **Đề tài:** Website Quản lý Lịch hẹn & Dịch vụ Tiệm Tóc / Spa
- **Giảng viên hướng dẫn:** Thầy Nguyễn Minh Phúc
- **Đơn vị:** Trường Đại học Lạc Hồng (LHU)

---

## 📌 Mục lục (Table of Contents)
- [Giới thiệu dự án (About The Project)](#-giới-thiệu-dự-án-about-the-project)
  - [Các tính năng nổi bật (Key Features)](#các-tính-năng-nổi-bật-key-features)
  - [Công nghệ sử dụng (Built With)](#công-nghệ-sử-dụng-built-with)
- [Cấu trúc thư mục (Project Structure)](#-cấu-trúc-thư-mục-project-structure)
- [Yêu cầu hệ thống & Cài đặt (Getting Started)](#-yêu-cầu-hệ-thống--cài-đặt-getting-started)
  - [Yêu cầu môi trường (Prerequisites)](#yêu-cầu-môi-trường-prerequisites)
  - [Các bước cài đặt (Installation)](#các-bước-cài-đặt-installation)
  - [Tài khoản demo (Demo Accounts)](#tài-khoản-demo-demo-accounts)
- [Tài liệu đặc tả (SRS Document)](#-tài-liệu-đặc-tả-srs-document)
- [Giấy phép (License) & Tác giả](#-giấy-phép-license--tác-giả)

---

## 📖 Giới thiệu dự án (About The Project)

Dự án ra đời nhằm giải quyết bài toán đặt lịch thủ công, tình trạng khách hàng phải chờ đợi lâu tại tiệm hoặc xảy ra xung đột khi 1 thợ bị trùng nhiều khách cùng lúc. Hệ thống số hóa toàn diện quy trình tiếp nhận lịch hẹn từ lúc khách đăng ký online đến khi thợ hoàn thành ca phục vụ.

### Các tính năng nổi bật (Key Features)

#### 1. Dành cho Khách hàng (Customer):
- 🔍 **Xem dịch vụ & Bảng giá:** Tra cứu giá niêm yết, thời lượng (phút), mô tả dịch vụ chi tiết.
- 💈 **Xem thông tin thợ:** Xem danh sách chuyên viên cắt tóc/spa, kinh nghiệm tay nghề.
- 📅 **Đặt lịch trực tuyến:** Chọn ngày, chọn khung giờ còn trống trong ca trực của thợ.
- 📱 **QR thanh toán demo:** Quét QR sau khi đặt lịch để ghi nhận thanh toán giả lập; không kết nối ngân hàng và không chuyển tiền thật.
- ⚡ **Thuật toán chống trùng lịch (Slot Conflict Prevention):** Tự động phát hiện và ngăn chặn nếu thợ đã có hẹn trước đó.
- 📱 **Tra cứu lịch cá nhân:** Tra cứu trạng thái lịch hẹn (*Chờ duyệt / Đã duyệt / Hoàn thành / Đã hủy*) nhanh chóng chỉ với Số điện thoại.

#### 2. Dành cho Nhân viên / Thợ (Staff):
- 🔑 **Đăng nhập nhân viên:** Phân quyền vai trò riêng biệt.
- 📋 **Xem lịch làm việc cá nhân:** Xem danh sách khách hàng đặt mình theo ngày và ca trực.
- ✅ **Cập nhật trạng thái:** Bấm xác nhận hoàn thành dịch vụ sau khi phục vụ khách xong.

#### 3. Dành cho Quản trị viên / Chủ tiệm (Admin):
- 📊 **Dashboard Thống kê:** Báo cáo tổng số lịch trong ngày, lịch chờ duyệt, lịch hoàn thành và doanh thu tạm tính.
- 📝 **Duyệt / Hủy lịch hẹn:** Tiếp nhận đơn đặt lịch của khách hàng, xác nhận hoặc hủy kèm lý do.
- ⚙️ **Quản lý Dịch vụ (CRUD Services):** Thêm, sửa giá tiền, cập nhật thời lượng phút, ẩn/xóa dịch vụ.
- 👥 **Quản lý Thợ & Xếp ca (Staff & Work Shifts):** Thêm nhân viên mới, phân ca làm việc (sáng/chiều) linh hoạt theo tuần.

### Công nghệ sử dụng (Built With)

* **Backend:** PHP 8.x (Lập trình cấu trúc Module, kết nối CSDL an toàn qua PHP PDO & Prepared Statements).
* **Database:** MariaDB / MySQL (Quản lý trực quan với HeidiSQL / phpMyAdmin).
* **Frontend:** HTML5, CSS3, JavaScript (ES6+), Bootstrap 5.
* **Giao thức & Lưu trữ:** PHP Session Auth, AJAX / Fetch API.

---

## 📁 Cấu trúc thư mục (Project Structure)

```text
salon-spa/
├── admin/                     # Phân hệ quản trị (Admin Dashboard)
│   ├── auth_check.php         # Middleware kiểm tra quyền đăng nhập Admin/Staff
│   ├── index.php              # Bảng điều khiển, thống kê & duyệt lịch hẹn
│   ├── services.php           # Quản lý danh mục dịch vụ (Thêm/Sửa/Xóa/Giá)
│   └── staff.php              # Quản lý nhân viên & phân ca làm việc (work_shifts)
├── css/                       # File định dạng giao diện tùy biến & Bootstrap
├── js/                        # File xử lý sự kiện frontend & AJAX
├── images/                    # Hình ảnh dịch vụ, banner, ảnh đại diện thợ
├── booking.php                # Giao diện & logic xử lý đặt lịch hẹn trực tuyến
├── db.php                     # File cấu hình kết nối CSDL (PDO MariaDB)
├── index.php                  # Trang chủ giới thiệu tiệm tóc & spa
├── login.php                  # Trang đăng nhập phân quyền cho Admin & Staff
├── logout.php                 # Đăng xuất và hủy phiên làm việc (Session destroy)
├── my_appointments.php        # Trang tra cứu lịch hẹn theo Số điện thoại của khách
├── services.php               # Trang hiển thị bảng giá & danh mục dịch vụ
├── staff.php                  # Trang giới thiệu đội ngũ chuyên viên/thợ
├── test.sql                   # Script cấu trúc CSDL ban đầu
├── sample_data.sql            # Script dữ liệu mẫu (Tài khoản, dịch vụ, thợ, ca trực)
├── yeucau.md                  # Tài liệu đặc tả 5 bước chuẩn SRS theo phương pháp luận
└── README.md                  # Hướng dẫn chi tiết dự án
```

---

## ⚡ Yêu cầu hệ thống & Cài đặt (Getting Started)

### Yêu cầu môi trường (Prerequisites)
- Cài đặt một trong các phần mềm Web Server: **XAMPP**, **Laragon**, hoặc **WampServer**.
- **PHP:** Phiên bản `>= 8.0`.
- **MySQL / MariaDB:** Phiên bản `>= 10.4`.

### Các bước cài đặt (Installation)

1. **Tải mã nguồn về thư mục web server:**
   - Với XAMPP: Đặt thư mục `salon-spa` vào `C:/xampp/htdocs/salon-spa`.
   - Với Laragon: Đặt vào `C:/laragon/www/salon-spa`.

2. **Khởi tạo Cơ sở dữ liệu (Database):**
   - Mở **phpMyAdmin** (hoặc **HeidiSQL**).
   - Tạo một cơ sở dữ liệu mới có tên: `salon_spa` với bảng mã `utf8mb4_unicode_ci`.
   - Import lần lượt 2 file script SQL trong thư mục dự án:
     1. Import file `test.sql` (Tạo bảng cấu trúc).
     2. Import file `sample_data.sql` (Chèn dữ liệu mẫu).
   - Chạy `php database/migrate_m9_demo_payments.php` từ thư mục gốc để tạo bảng ghi nhận QR thanh toán demo.

3. **Cấu hình kết nối CSDL (`db.php`):**
   Mở file `db.php` và điều chỉnh lại thông số kết nối tương ứng với môi trường của bạn:
   ```php
   $host = '127.0.0.1';
   $port = '3301';        // Hoặc cổng MariaDB của bạn (ví dụ: 3301 / 3306)
   $dbname = 'salon_spa';
   $username = 'root';    // Tài khoản MySQL/MariaDB
   $password = '1234';        // Mật khẩu MySQL của bạn
   ```

4. **Khởi chạy ứng dụng:**
   - Mở trình duyệt web và truy cập đường dẫn:
     - Giao diện khách hàng: `http://localhost/salon-spa/index.php`
     - Đặt lịch hẹn: `http://localhost/salon-spa/booking.php`
     - Tra cứu lịch hẹn: `http://localhost/salon-spa/my_appointments.php`
     - Đăng nhập Quản trị & Nhân viên: `http://localhost/salon-spa/login.php`

---

## 🔑 Tài khoản demo (Demo Accounts)

Sau khi import file `sample_data.sql`, bạn có thể thử nghiệm các vai trò:

| Vai trò | Tài khoản | Mật khẩu | Quyền hạn |
| :--- | :--- | :--- | :--- |
| **Quản trị viên (Admin)** | `admin` | `123456` *(hoặc pass mẫu trong SQL)* | Quản lý toàn bộ hệ thống, duyệt lịch, xem doanh thu |
| **Nhân viên / Thợ (Staff)** | `staff1` | `123456` | Xem ca trực cá nhân, xem khách đặt, hoàn thành lịch |

---

## 📑 Tài liệu đặc tả (SRS Document)

Tài liệu đặc tả yêu cầu phần mềm đầy đủ theo 5 bước phương pháp luận được biên soạn chi tiết tại file [yeucau.md](file:///c:/Users/Admin-PC/OneDrive/Desktop/salon-spa/yeucau.md):
- **Bước 1:** Định hình ý tưởng & Đánh giá tính khả thi (Mô tả, mục tiêu, kết quả định lượng, 3 góc nhìn khả thi).
- **Bước 2:** Xác định Tác nhân (Actor) và Hành vi (Behavior).
- **Bước 3:** Đặc tả User Stories & Tiêu chí nghiệm thu (Acceptance Criteria - AC).
- **Bước 4:** Thiết kế luồng người dùng (User Flow) chạy trực tiếp trên **PlantText / PlantUML**.
- **Bước 5:** Thiết kế Module và đặc tả kỹ thuật I-P-O (Input - Processing - Output & thuật toán chống trùng lịch).

---

## 📄 Giấy phép (License) & Tác giả

- Dự án phục vụ mục đích học tập và báo cáo đồ án tại **Trường Đại học Lạc Hồng (LHU)**.
- Phân phối theo giấy phép [MIT License](https://opensource.org/licenses/MIT).