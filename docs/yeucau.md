# TÀI LIỆU ĐẶC TẢ YÊU CẦU PHẦN MỀM (SRS)
## Đề tài: Website Quản lý Lịch hẹn & Dịch vụ Tiệm Tóc / Spa
- **Giảng viên hướng dẫn:** Thầy Nguyễn Minh Phúc
- **Đơn vị:** Trường Đại học Lạc Hồng (LHU)
- **Công nghệ triển khai:** PHP 8.x + MariaDB (HeidiSQL) + Bootstrap 5 + JavaScript

---

# BƯỚC 1: ĐỊNH HÌNH Ý TƯỞNG & ĐÁNH GIÁ TÍNH KHẢ THI

## 1.1 Chuẩn hóa ý tưởng (4 thành tố cốt lõi)
1. **Mô tả ý tưởng:**
   - Xây dựng ứng dụng web thương mại & dịch vụ giúp số hóa quy trình đặt lịch cắt tóc, làm tóc, chăm sóc da và thư giãn trực tuyến cho khách hàng.
   - Hỗ trợ chủ tiệm/spa dễ dàng quản lý lịch hẹn, nhân viên, danh mục dịch vụ và kiểm soát xung đột khung giờ (tránh trùng lịch).
2. **Mục tiêu chung:**
   - Triển khai thành công một trang web dịch vụ hoàn chỉnh, giải quyết bài toán đặt lịch online thực tế của khách hàng và tối ưu hóa vận hành nội bộ cửa hàng.
3. **Mục tiêu chi tiết:**
   - Cho phép khách hàng tra cứu thông tin dịch vụ, bảng giá, thời lượng và thông tin thợ.
   - Cung cấp form đặt lịch trực tuyến có chọn ngày, giờ, dịch vụ và nhân viên phục vụ.
   - Xây dựng thuật toán kiểm tra xung đột thời gian (Slot Conflict Prevention) ở phía backend để đảm bảo không trùng lịch.
   - Cung cấp trang quản trị (Admin) để duyệt/hủy lịch hẹn, quản lý danh mục dịch vụ (CRUD), quản lý thợ và phân ca làm việc (work shifts).
   - Thống kê cơ bản: Đếm số lịch hẹn theo ngày/tuần, danh sách lịch hôm nay.
4. **Kết quả mong đợi (Định lượng):**
   - 100% không xảy ra tình trạng 1 thợ bị trùng 2 lịch trong cùng một khung giờ.
   - Tốc độ phản hồi và xử lý đặt lịch dưới 2 giây.
   - Giao diện thân thiện, chuẩn Responsive tương thích trên cả máy tính lẫn thiết bị di động.

## 1.2 Đánh giá tính khả thi (3 góc nhìn)
1. **Khả thi kỹ thuật:**
   - *Frontend:* Đã hoàn thiện giao diện bằng HTML5, CSS3, JavaScript và Bootstrap 5.
   - *Backend:* PHP 8.x thuần kết cấu trúc module, dễ lập trình, dễ debug, tài liệu phong phú.
   - *Database:* MariaDB (thao tác trực quan qua HeidiSQL), cấu trúc bảng chuẩn hóa khóa ngoại và ràng buộc toàn vẹn.
2. **Khả thi thời gian (Kế hoạch 2 tháng):**
   - *Tuần 1 - 2:* Phân tích nghiệp vụ, hoàn thiện tài liệu đặc tả (SRS) và cấu trúc CSDL (`test.sql`).
   - *Tuần 3 - 4:* Lập trình module kết nối CSDL, hiển thị dịch vụ, thợ và form đặt lịch phía khách hàng.
   - *Tuần 5 - 6:* Hiện thực hóa logic kiểm tra chống trùng lịch và trang quản trị Admin (duyệt/hủy lịch, CRUD dịch vụ, thợ).
   - *Tuần 7:* Hoàn thiện thống kê báo cáo và kiểm thử toàn diện hệ thống.
   - *Tuần 8:* Đóng gói sản phẩm và viết quyển báo cáo đồ án tốt nghiệp.
3. **Khả thi nguồn lực:**
   - 1 sinh viên thực hiện, triển khai trên máy tính cá nhân (localhost), không tốn chi phí mua server hay API trả phí.

---

# BƯỚC 2: XÁC ĐỊNH TÁC NHÂN (ACTOR) VÀ HÀNH VI (BEHAVIOR)

> **Hiểu đơn giản:**
> - **Actor (Tác nhân):** Là **AI** tương tác với trang web? (Gồm con người và hệ thống tự động).
> - **Behavior (Hành vi):** Là người đó **LÀM ĐƯỢC GÌ** trên trang web?

---

### 2.1 Bảng Tổng Hợp Nhanh 4 Tác Nhân

### 2.1 Bảng Tổng Hợp Nhanh 4 Tác Nhân

**1. Khách hàng (Customer) – Primary (Chủ động)**
- Hành vi: Xem giá, danh mục dịch vụ; chọn thợ; đặt lịch hẹn online; tra cứu lịch bằng SĐT.
- Quyền hạn: Chỉ xem và thao tác trên lịch của chính mình.

**2. Nhân viên / Thợ (Staff) – Primary (Chủ động)**
- Hành vi: Đăng nhập; xem ca làm việc; xem khách đặt mình; bấm "Hoàn thành" khi dịch vụ xong.
- Quyền hạn: Chỉ xem và cập nhật lịch của bản thân.

**3. Chủ tiệm / Quản lý (Admin) – Primary (Chủ động)**
- Hành vi: Duyệt/hủy lịch; đổi thợ; thêm/sửa dịch vụ; chia ca thợ; xem doanh thu.
- Quyền hạn: **Toàn quyền** điều hành toàn bộ website.

**4. Hệ thống Email (System) – Secondary (Tự động)**
- Hành vi: Gửi email xác nhận đặt lịch; thông báo kết quả duyệt/hủy lịch cho khách.
- Quyền hạn: Hoạt động ngầm tự động, không cần tương tác người dùng.

---

### 2.2 Chi Tiết Từng Tác Nhân (Ai - Làm gì - Quyền hạn đến đâu)

#### 👤 TÁC NHÂN 1: KHÁCH HÀNG (CUSTOMER)
- **Họ là ai?** Là người có nhu cầu làm đẹp, cắt tóc, spa truy cập vào trang web.
- **Họ làm được gì? (Hành vi):**
  1. **Xem thông tin:** Xem danh sách dịch vụ, bảng giá (VNĐ), thời gian làm (phút) và danh sách thợ.
  2. **Đặt lịch hẹn:** Chọn dịch vụ, chọn thợ ưng ý, chọn ngày giờ và điền số điện thoại để đặt lịch.
  3. **Tra cứu:** Nhập số điện thoại để kiểm tra xem lịch của mình đã được duyệt hay chưa.
  4. **Hủy hẹn:** Yêu cầu hủy lịch nếu bận đột xuất.
- **Giới hạn quyền:** Khách vãng lai, không cần tạo tài khoản rườm rà; tuyệt đối không thể can thiệp vào giá tiền hay xem thông tin của khách khác.

---

#### 👨‍🔧 TÁC NHÂN 2: NHÂN VIÊN / THỢ (STAFF)
- **Họ là ai?** Là thợ cắt tóc, chuyên viên chăm sóc da làm việc tại tiệm.
- **Họ làm được gì? (Hành vi):**
  1. **Đăng nhập:** Đăng nhập vào hệ thống bằng tài khoản nhân viên được cấp.
  2. **Xem lịch làm việc:** Xem hôm nay mình làm ca mấy giờ đến mấy giờ (`work_shifts`).
  3. **Xem danh sách khách:** Xem danh sách những khách hàng đã đặt thợ này trong ngày.
  4. **Bấm hoàn thành:** Khi làm xong cho khách, bấm nút "Hoàn thành" để hệ thống ghi nhận.
- **Giới hạn quyền:** Chỉ thấy thông tin công việc của chính mình; không có quyền đổi giá dịch vụ, không được xóa lịch của khách.

---

#### 👨‍💼 TÁC NHÂN 3: QUẢN TRỊ VIÊN / CHỦ TIỆM (ADMIN)
- **Họ là ai?** Là chủ spa / tiệm tóc hoặc quản lý cửa hàng.
- **Họ làm được gì? (Hành vi):**
  1. **Quản lý lịch hẹn:** Xem tất cả lịch khách đặt, bấm "Duyệt" để nhận khách, hoặc bấm "Hủy" nếu có sự cố.
  2. **Điều phối thợ:** Đổi thợ phục vụ khác cho khách nếu thợ cũ bận đột xuất.
  3. **Quản lý dịch vụ (CRUD):** Thêm dịch vụ mới, chỉnh sửa giá tiền, cập nhật thời lượng phút, ẩn dịch vụ cũ.
  4. **Quản lý thợ & Xếp ca:** Thêm thông tin thợ mới, xếp ca làm việc sáng/chiều cho từng thợ trong tuần.
  5. **Xem thống kê:** Xem tổng số lịch hôm nay, số lịch chờ duyệt, doanh thu tạm tính trong ngày/tuần.
- **Giới hạn quyền:** **Toàn quyền tối cao** kiểm soát mọi chức năng và dữ liệu của cửa hàng.

---

#### 🤖 TÁC NHÂN 4: HỆ THỐNG GỬI EMAIL (EMAIL SERVICE)
- **Nó là gì?** Là dịch vụ gửi thư tự động (tác nhân hệ thống bên thứ ba).
- **Nó làm gì? (Hành vi):**
  1. Ngay khi khách đặt lịch thành công $\rightarrow$ Gửi email xác nhận kèm mã lịch hẹn cho khách.
  2. Khi Admin bấm duyệt hoặc hủy lịch $\rightarrow$ Gửi email thông báo kết quả cho khách biết.
- **Quyền hạn:** Hoạt động ngầm ở tầng backend, chỉ kích hoạt khi có sự kiện từ website.

---

# BƯỚC 3: ĐẶC TẢ YÊU CẦU BẰNG USER STORIES & ACCEPTANCE CRITERIA (AC)

> **Quy chuẩn tuân thủ:** 100% User Story được viết theo cấu trúc `As a... I want to... So that...`, mỗi Actor có từ 3 đến 4 stories, và 100% kèm theo tiêu chí Acceptance Criteria (Given - When - Then) bao quát cả Happy Path và Exception Path.

## 3.1 Nhóm Khách Hàng (Customer)

### US-01: Duyệt xem danh mục dịch vụ
- **User Story:** Là một Khách hàng, tôi muốn xem danh sách dịch vụ chi tiết gồm tên, mô tả, giá tiền và thời lượng thực hiện, để tôi có thể chủ động cân nhắc dịch vụ phù hợp với ngân sách và thời gian của mình.
- **AC 01 (Happy Path):**
  - **Given:** Khách hàng truy cập trang `services.php` (hoặc `services.html`);
  - **When:** Hệ thống truy vấn bảng `services` thành công;
  - **Then:** Hiển thị danh sách các thẻ dịch vụ có tên, giá niêm yết (VNĐ), thời gian thực hiện (phút) và nút "Đặt lịch".
- **AC 02 (Exception Path - Lỗi dữ liệu trống):**
  - **Given:** Hệ thống mất kết nối CSDL hoặc bảng `services` tạm thời trống;
  - **When:** Khách hàng tải trang;
  - **Then:** Hệ thống hiển thị thông báo: *"Dịch vụ đang được cập nhật, quý khách vui lòng quay lại sau"* và không làm crash giao diện.

### US-02: Đặt lịch hẹn trực tuyến (Cốt lõi đồ án)
- **User Story:** Là một Khách hàng, tôi muốn chọn dịch vụ, chọn thợ phục vụ, ngày và khung giờ để gửi yêu cầu đặt hẹn, để tôi có lịch làm đẹp chắc chắn mà không phải ngồi chờ tại salon.
- **AC 01 (Happy Path - Đặt lịch thành công):**
  - **Given:** Khách hàng ở màn hình đặt lịch `booking.php`;
  - **When:** Nhập đúng họ tên, SĐT 10 số hợp lệ, chọn dịch vụ, chọn thợ, ngày giờ còn trống trong ca trực rồi bấm "Xác nhận đặt lịch";
  - **Then:** Hệ thống lưu một bản ghi vào bảng `appointments` với trạng thái `pending`, hiển thị thông báo đặt lịch thành công kèm mã lịch hẹn và làm trống form.
- **AC 02 (Exception Path - Trùng lịch thợ):**
  - **Given:** Khách hàng chọn khung giờ mà thợ đó đã có một lịch hẹn khác trong CSDL;
  - **When:** Khách hàng bấm "Xác nhận đặt lịch";
  - **Then:** Hệ thống chặn lưu dữ liệu, giữ lại các thông tin đã điền và báo lỗi: *"Thợ bạn chọn đã kín lịch vào khung giờ này, vui lòng chọn giờ khác hoặc đổi thợ!"*.

### US-03: Tra cứu lịch hẹn cá nhân
- **User Story:** Là một Khách hàng, tôi muốn nhập số điện thoại để tra cứu lại lịch hẹn của mình, để kiểm tra xem tiệm đã xác nhận duyệt lịch chưa hoặc xem lại giờ hẹn.
- **AC 01 (Happy Path):**
  - **Given:** Khách hàng ở trang tra cứu lịch hẹn;
  - **When:** Nhập đúng số điện thoại đã dùng để đặt lịch và bấm "Tra cứu";
  - **Then:** Hiển thị bảng danh sách các lịch đã đặt cùng trạng thái rõ ràng (Chờ duyệt / Đã xác nhận / Hoàn thành / Đã hủy).
- **AC 02 (Exception Path - Không tìm thấy lịch):**
  - **Given:** Khách hàng nhập số điện thoại chưa từng đặt lịch hoặc nhập sai số;
  - **When:** Bấm "Tra cứu";
  - **Then:** Hệ thống thông báo: *"Không tìm thấy thông tin lịch hẹn nào khớp với số điện thoại này"*.

---

## 3.2 Nhóm Nhân Viên / Thợ (Staff)

### US-04: Đăng nhập tài khoản nhân viên
- **User Story:** Là một Nhân viên, tôi muốn đăng nhập vào hệ thống bằng tài khoản được cấp, để truy cập vào lịch làm việc cá nhân của mình.
- **AC 01 (Happy Path):**
  - **Given:** Nhân viên ở trang `login.php`;
  - **When:** Nhập đúng tên đăng nhập, mật khẩu và chọn vai trò "Nhân viên";
  - **Then:** Hệ thống đối chiếu bảng `users` với `role = 'staff'`, khởi tạo Session đăng nhập và chuyển vào trang làm việc của nhân viên.
- **AC 02 (Exception Path - Sai tài khoản/mật khẩu):**
  - **Given:** Nhân viên nhập sai thông tin hoặc tài khoản bị vô hiệu hóa;
  - **When:** Bấm "Đăng nhập";
  - **Then:** Giữ nguyên trang đăng nhập và hiển thị cảnh báo đỏ: *"Tên đăng nhập hoặc mật khẩu không chính xác!"*.

### US-05: Xem danh sách lịch hẹn được phân công
- **User Story:** Là một Nhân viên, tôi muốn xem danh sách khách hàng đặt mình theo từng ngày, để tôi biết trước giờ phục vụ và chuẩn bị dụng cụ phù hợp.
- **AC 01 (Happy Path):**
  - **Given:** Nhân viên đã đăng nhập thành công;
  - **When:** Chọn ngày làm việc cần xem;
  - **Then:** Hệ thống hiển thị danh sách các lịch hẹn có `staff_id` trùng với ID của nhân viên, sắp xếp theo thứ tự giờ phục vụ tăng dần.
- **AC 02 (Exception Path - Ngày không có khách):**
  - **Given:** Ngày được chọn không có khách hàng nào đặt thợ này;
  - **When:** Tải danh sách lịch hẹn;
  - **Then:** Hệ thống hiển thị thông báo: *"Hôm nay bạn không có lịch hẹn nào, sẵn sàng đón khách vãng lai"*.

### US-06: Cập nhật trạng thái hoàn thành dịch vụ
- **User Story:** Là một Nhân viên, tôi muốn đánh dấu hoàn thành dịch vụ sau khi phục vụ xong một khách hàng, để hệ thống ghi nhận công việc và giải phóng khung giờ.
- **AC 01 (Happy Path):**
  - **Given:** Lịch hẹn của khách đang ở trạng thái `confirmed` (Đã xác nhận);
  - **When:** Nhân viên bấm nút "Hoàn thành ca phục vụ";
  - **Then:** Hệ thống cập nhật trường `status` thành `completed` trong bảng `appointments` và cập nhật giao diện ngay lập tức.
- **AC 02 (Exception Path - Sai trạng thái):**
  - **Given:** Lịch hẹn đang ở trạng thái `pending` (chưa duyệt) hoặc `cancelled` (đã hủy);
  - **When:** Nhân viên bấm hoàn thành;
  - **Then:** Hệ thống từ chối cập nhật và cảnh báo: *"Chỉ có thể hoàn thành các lịch hẹn đã được duyệt xác nhận"*.

---

## 3.3 Nhóm Quản Trị Viên (Admin)

### US-07: Tiếp nhận và Phê duyệt / Hủy lịch hẹn
- **User Story:** Là một Admin, tôi muốn duyệt hoặc từ chối các lịch hẹn mới từ khách gửi về, để kiểm soát việc phục vụ tại salon một cách khoa học.
- **AC 01 (Happy Path - Duyệt lịch):**
  - **Given:** Admin xem danh sách các lịch hẹn đang ở trạng thái `pending`;
  - **When:** Admin bấm nút "Duyệt lịch hẹn";
  - **Then:** Trạng thái trong CSDL đổi thành `confirmed` và hệ thống ghi nhận đã duyệt.
- **AC 02 (Exception Path - Hủy lịch thiếu lý do):**
  - **Given:** Admin cần hủy lịch do tiệm có việc đột xuất;
  - **When:** Bấm "Hủy lịch" nhưng bỏ trống ô lý do hủy;
  - **Then:** Hệ thống cảnh báo: *"Vui lòng nhập lý do hủy lịch vào mục ghi chú trước khi xác nhận hủy"*.

### US-08: Quản lý danh mục Dịch vụ (CRUD Service)
- **User Story:** Là một Admin, tôi muốn thêm mới, chỉnh sửa giá và cập nhật thời lượng các dịch vụ, để thông tin hiển thị trên website luôn chính xác với bảng giá thực tế.
- **AC 01 (Happy Path - Thêm mới dịch vụ):**
  - **Given:** Admin ở màn hình thêm dịch vụ;
  - **When:** Nhập tên dịch vụ, mức giá hợp lệ $> 0$ và thời lượng $> 0$ phút rồi bấm "Lưu";
  - **Then:** Thêm một dòng mới vào bảng `services` và hiển thị thông báo *"Thêm dịch vụ thành công"*.
- **AC 02 (Exception Path - Sai dữ liệu đầu vào):**
  - **Given:** Admin bỏ trống tên dịch vụ hoặc nhập giá tiền âm / chứa ký tự chữ cái;
  - **When:** Bấm "Lưu";
  - **Then:** Hệ thống chặn gửi dữ liệu, bôi đỏ trường lỗi và báo: *"Giá tiền phải là số dương và tên dịch vụ không được để trống"*.

### US-09: Quản lý Nhân viên và Phân ca làm việc (CRUD Staff & Shifts)
- **User Story:** Là một Admin, tôi muốn quản lý thông tin thợ và xếp lịch ca làm việc trong tuần, để hệ thống có cơ sở kiểm tra thợ có đang trong ca trực khi khách đặt hẹn hay không.
- **AC 01 (Happy Path - Tạo ca làm việc):**
  - **Given:** Admin chọn một thợ trong danh sách nhân viên;
  - **When:** Chọn ngày làm việc, giờ bắt đầu và giờ kết thúc hợp lệ rồi bấm "Lưu ca";
  - **Then:** Hệ thống thêm bản ghi vào bảng `work_shifts` với `status = 1`.
- **AC 02 (Exception Path - Giờ kết thúc sai quy tắc):**
  - **Given:** Admin nhập giờ kết thúc sớm hơn hoặc trùng với giờ bắt đầu;
  - **When:** Bấm "Lưu ca";
  - **Then:** Hệ thống cảnh báo: *"Giờ kết thúc ca làm việc phải sau giờ bắt đầu"*.

### US-10: Xem thống kê và báo cáo hoạt động (Report & Statistics)
- **User Story:** Là một Admin, tôi muốn xem biểu đồ và số liệu thống kê tổng số lịch hẹn hôm nay, số lịch đã hoàn thành và doanh thu tạm tính, để tôi nắm bắt được tình hình kinh doanh của tiệm tóc.
- **AC 01 (Happy Path):**
  - **Given:** Admin truy cập trang Tổng quan (Dashboard);
  - **When:** Hệ thống tính toán tổng hợp từ bảng `appointments` và `services`;
  - **Then:** Hiển thị 4 thẻ số liệu rõ ràng: (1) Tổng lịch hôm nay, (2) Lịch chờ duyệt, (3) Lịch đã hoàn thành, (4) Tổng doanh thu dự kiến trong ngày/tuần.
- **AC 02 (Exception Path - Ngày không có dữ liệu):**
  - **Given:** Chưa có lịch hẹn nào phát sinh trong ngày;
  - **When:** Tải bảng thống kê;
  - **Then:** Hệ thống hiển thị số lượng 0 và không bị lỗi chia cho 0 hoặc lỗi câu lệnh SQL.

---

# BƯỚC 4: THIẾT KẾ LUỒNG (USER FLOW) - MÃ PLANTUML

> **Lưu ý thực hành:** Các đoạn mã bên dưới chạy 100% trên công cụ **[planttext.com](https://www.planttext.com)**. Bạn chỉ cần copy khối mã dán vào ô soạn thảo của trang web để render sơ đồ tự động.

## 4.1 Mã PlantUML cho Luồng Đăng Nhập & Phân Quyền (US-04)

```plantuml
@startuml
title Luồng Người Dùng Đăng Nhập & Phân Quyền (Salon & Spa)
skinparam conditionStyle insidediamond

start

:Truy cập trang login.php;
:Nhập Username và Password;
:Nhấn nút "Đăng nhập";

if (Tài khoản tồn tại trong bảng users?) then (Có)
  if (Mật khẩu khớp với mã băm trong DB?) then (Đúng)
    if (Vai trò role trong CSDL?) then (admin)
      :Khởi tạo Session Admin;
      :Chuyển hướng vào Dashboard Quản trị (admin/index.php);
      stop
    else (staff)
      :Khởi tạo Session Staff;
      :Chuyển hướng vào Màn hình Lịch Nhân viên;
      stop
    endif
  else (Sai mật khẩu)
    :Hiển thị cảnh báo: "Mật khẩu không chính xác";
    :Quay lại màn hình đăng nhập;
    stop
  endif
else (Không tồn tại)
  :Hiển thị cảnh báo: "Tài khoản không tồn tại";
  :Quay lại màn hình đăng nhập;
  stop
endif

@enduml
```

## 4.2 Mã PlantUML cho Luồng Đặt Lịch & Chống Trùng Lịch (US-02 - Trọng tâm đồ án)

```plantuml
@startuml
title Luồng Khách Hàng Đặt Lịch & Kiểm Tra Chống Trùng Lịch (US-02)
skinparam conditionStyle insidediamond

start

:Khách hàng mở trang booking.php;
:Chọn Dịch vụ chăm sóc (lấy duration từ DB);
:Chọn Thợ / Nhân viên phục vụ (staff_id);
:Chọn Ngày hẹn (appointment_date) & Giờ hẹn (appointment_time);
:Nhập Họ tên và Số điện thoại 10 số;
:Nhấn nút "Xác nhận đặt lịch";

if (Thông tin nhập vào form hợp lệ?) then (Hợp lệ)
  if (Khung giờ đặt nằm trong ca trực của thợ (work_shifts)?) then (Trong ca trực)
    if (Thợ có bị trùng lịch hẹn khác cùng giờ trong appointments?) then (Khung giờ còn trống)
      :Thêm lịch hẹn mới vào CSDL với trạng thái 'pending';
      :Gửi email xác nhận đặt lịch cho khách;
      :Hiển thị màn hình: "Đặt lịch thành công, mã lịch hẹn #ID";
      stop
    else (Bị trùng lịch bận)
      :Hiển thị thông báo lỗi: "Thợ đã có lịch bận vào khung giờ này, vui lòng chọn giờ khác!";
      stop
    endif
  else (Ngoài ca trực)
    :Hiển thị thông báo lỗi: "Thợ không có ca làm việc vào thời gian này!";
    stop
  endif
else (Dữ liệu rỗng hoặc sai SĐT)
  :Hiển thị cảnh báo: "Vui lòng nhập đầy đủ thông tin và đúng định dạng SĐT!";
  stop
endif

@enduml
```

## 4.3 Mã PlantUML cho Luồng Quản Trị Duyệt / Hủy Lịch Hẹn (US-07)

```plantuml
@startuml
title Luồng Admin Phê Duyệt / Hủy Lịch Hẹn (US-07)
skinparam conditionStyle insidediamond

start

:Admin vào danh sách lịch hẹn chờ duyệt (status = pending);
:Xem chi tiết: Tên khách, SĐT, Dịch vụ, Thợ, Giờ hẹn;

if (Quyết định của Admin?) then (Duyệt lịch)
  :Cập nhật trạng thái status = 'confirmed';
  :Gửi thông báo duyệt lịch thành công cho khách;
  :Cập nhật danh sách trên màn hình;
  stop
else (Hủy lịch)
  :Yêu cầu Admin nhập lý do hủy vào ghi chú;
  if (Admin đã nhập lý do?) then (Có lý do)
    :Cập nhật status = 'cancelled' kèm ghi chú;
    :Giải phóng khung giờ đó cho thợ;
    :Cập nhật danh sách trên màn hình;
    stop
  else (Để trống lý do)
    :Hiển thị cảnh báo: "Vui lòng nhập lý do hủy lịch!";
    stop
  endif
endif

@enduml
```

---

# BƯỚC 5: THIẾT KẾ MODULE & ĐẶC TẢ KỸ THUẬT I-P-O

> **Chuẩn hóa kỹ thuật:** Mỗi chức năng con được bóc tách rõ ràng 3 phần: **Input (Dữ liệu vào)** $\rightarrow$ **Processing (Thuật toán & SQL)** $\rightarrow$ **Output (Kết quả trả về)**.

## 📦 MODULE 1: XÁC THỰC & PHÂN QUYỀN (AUTH MODULE)
- **Bảng dữ liệu:** `users`
- **Actor:** Admin, Staff

### Chức năng 1.1: Đăng nhập hệ thống
- **Actor:** Admin, Staff
- **Input:** `username` (string), `password` (string), `role` (enum: 'admin' | 'staff')
- **Processing:**
  1. Kiểm tra không để trống dữ liệu đầu vào.
  2. Sử dụng Prepared Statement truy vấn: `SELECT * FROM users WHERE username = ? AND role = ? LIMIT 1`.
  3. Nếu không tìm thấy người dùng $\rightarrow$ trả về lỗi tài khoản không tồn tại.
  4. Nếu tìm thấy, đối chiếu mật khẩu bằng hàm `password_verify($password, $user['password'])`.
  5. Nếu mật khẩu chính xác, khởi tạo session: `$_SESSION['user_id']`, `$_SESSION['role']`, `$_SESSION['staff_id']`.
- **Output:**
  - *Thành công:* Trả về HTTP 200 / Chuyển hướng đến Dashboard quản trị tương ứng.
  - *Thất bại:* Trả về HTTP 401 kèm thông báo: *"Tên đăng nhập hoặc mật khẩu không chính xác"*.

### Chức năng 1.2: Đăng xuất hệ thống
- **Actor:** Admin, Staff
- **Input:** Yêu cầu đăng xuất từ phiên hiện tại.
- **Processing:** Hủy toàn bộ dữ liệu phiên bằng `session_unset()` và `session_destroy()`.
- **Output:** Chuyển hướng người dùng về trang `login.php`.

---

## 📦 MODULE 2: QUẢN LÝ DỊCH VỤ (SERVICE MODULE)
- **Bảng dữ liệu:** `services`
- **Actor:** Khách hàng (xem), Admin (CRUD)

### Chức năng 2.1: Hiển thị danh sách dịch vụ
- **Actor:** Khách hàng, Admin
- **Input:** Không có (hoặc tham số lọc `status = 1`).
- **Processing:** Thực thi truy vấn: `SELECT id, name, description, price, duration FROM services WHERE status = 1 ORDER BY id ASC`.
- **Output:** Mảng dữ liệu dịch vụ để render ra giao diện thẻ card (`services.php`) và danh sách chọn trong form đặt lịch.

### Chức năng 2.2: Thêm mới hoặc Cập nhật dịch vụ
- **Actor:** Admin
- **Input:** `name` (string), `price` (decimal $> 0$), `duration` (int $> 0$, số phút), `description` (text)
- **Processing:**
  1. Validate dữ liệu: `name` không rỗng, `price >= 0`, `duration >= 15`.
  2. Chạy câu lệnh SQL: `INSERT INTO services ...` hoặc `UPDATE services SET ... WHERE id = ?`.
- **Output:** Thông báo: *"Cập nhật dịch vụ thành công"*.

---

## 📦 MODULE 3: QUẢN LÝ NHÂN VIÊN & CA LÀM VIỆC (STAFF & SHIFT MODULE)
- **Bảng dữ liệu:** `staff`, `work_shifts`
- **Actor:** Khách hàng (xem thợ), Staff (xem ca), Admin (CRUD)

### Chức năng 3.1: Hiển thị danh sách thợ
- **Actor:** Khách hàng, Admin
- **Input:** Không có.
- **Processing:** Thực thi truy vấn: `SELECT id, full_name, position, experience FROM staff WHERE status = 1`.
- **Output:** Danh sách nhân viên để hiển thị lên `staff.php` và dropdown chọn thợ tại form đặt lịch.

### Chức năng 3.2: Phân ca làm việc cho thợ
- **Actor:** Admin
- **Input:** `staff_id` (int), `work_date` (date), `start_time` (time), `end_time` (time)
- **Processing:**
  1. Kiểm tra: `start_time < end_time`.
  2. Kiểm tra tránh tạo trùng ca cho cùng một thợ trong cùng ngày.
  3. Thêm bản ghi vào bảng `work_shifts`.
- **Output:** Thông báo: *"Đã phân ca làm việc thành công"*.

---

## 📦 MODULE 4: ĐẶT LỊCH HẸN & CHỐNG TRÙNG LỊCH (APPOINTMENT & CONFLICT MODULE)
- **Bảng dữ liệu:** `appointments`, kết hợp `services`, `work_shifts`
- **Actor:** Khách hàng (đặt lịch, tra cứu), Staff (hoàn thành), Admin (duyệt/hủy)

### Chức năng 4.1: Kiểm tra xung đột & Đặt lịch hẹn (Xử lý chống trùng lịch)
- **Actor:** Khách hàng
- **Input:** `customer_name`, `customer_phone`, `customer_email`, `service_id`, `staff_id`, `appointment_date`, `appointment_time`, `note`
- **Processing (Thuật toán Backend):**
  1. **Bước 1:** Kiểm tra tính hợp lệ của họ tên và SĐT (10 số).
  2. **Bước 2:** Lấy thời lượng (`duration`) của dịch vụ từ bảng `services`. Giờ kết thúc dự kiến = `appointment_time + duration`.
  3. **Bước 3:** Kiểm tra ca trực trong bảng `work_shifts`. Nếu khung giờ nằm ngoài ca của thợ $\rightarrow$ từ chối.
  4. **Bước 4 (Conflict Check):** Quét CSDL kiểm tra xem thợ đã có lịch bận nào giao nhau trong khung giờ này chưa:
     ```sql
     SELECT COUNT(*) FROM appointments 
     WHERE staff_id = ? 
       AND appointment_date = ? 
       AND status IN ('pending', 'confirmed')
       AND (appointment_time < ? AND ADDTIME(appointment_time, SEC_TO_TIME(?*60)) > ?)
     ```
  5. Nếu `COUNT > 0` $\rightarrow$ Thợ đã bận, chặn lưu và báo lỗi.
  6. Nếu `COUNT == 0` $\rightarrow$ Khung giờ trống, thực hiện: `INSERT INTO appointments (...) VALUES (..., 'pending')`.
- **Output:**
  - *Thành công:* Trả về HTTP 201 kèm mã đặt lịch và thông báo thành công.
  - *Trùng lịch:* Trả về HTTP 409 Conflict kèm cảnh báo: *"Thợ đã có lịch bận vào khung giờ này!"*.

### Chức năng 4.2: Duyệt hoặc Hủy lịch hẹn
- **Actor:** Admin
- **Input:** `appointment_id` (int), `new_status` ('confirmed' | 'cancelled'), `admin_note` (text)
- **Processing:** Cập nhật bảng `appointments` với trạng thái mới và lưu lý do vào ghi chú.
- **Output:** Thông báo cập nhật trạng thái lịch hẹn thành công.

### Chức năng 4.3: Đánh dấu hoàn thành lịch hẹn
- **Actor:** Staff
- **Input:** `appointment_id` (int)
- **Processing:** Cập nhật `status = 'completed'` cho lịch hẹn tương ứng của thợ đang đăng nhập.
- **Output:** Thông báo: *"Đã hoàn thành ca phục vụ"*.

---

## 📦 MODULE 5: THỐNG KÊ & BÁO CÁO (REPORT & DASHBOARD MODULE)
- **Bảng dữ liệu:** `appointments`, `services`
- **Actor:** Admin

### Chức năng 5.1: Báo cáo số liệu hoạt động trong ngày / tuần
- **Actor:** Admin
- **Input:** `filter_date` (mặc định là ngày hiện tại `CURDATE()`)
- **Processing:**
  1. Đếm tổng lịch hẹn hôm nay: `SELECT COUNT(*) FROM appointments WHERE appointment_date = CURDATE()`.
  2. Đếm số lịch chờ duyệt: `SELECT COUNT(*) FROM appointments WHERE appointment_date = CURDATE() AND status = 'pending'`.
  3. Đếm số lịch đã hoàn thành: `SELECT COUNT(*) FROM appointments WHERE appointment_date = CURDATE() AND status = 'completed'`.
  4. Tính tổng doanh thu:
     ```sql
     SELECT IFNULL(SUM(s.price), 0) FROM appointments a 
     JOIN services s ON a.service_id = s.id 
     WHERE a.appointment_date = CURDATE() AND a.status = 'completed'
     ```
- **Output:** Mảng 4 chỉ số hiển thị lên 4 thẻ thông tin của trang Dashboard Admin.
