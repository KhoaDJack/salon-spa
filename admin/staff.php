<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$message = '';
$message_type = 'success';
$active_tab = $_GET['tab'] ?? 'staff'; // 'staff' hoặc 'shifts'

// =========================================================================
// XỬ LÝ CÁC THAO TÁC POST (STAFF & WORK SHIFTS)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // ---------------------------------------------------------------------
    // 1. NHÂN VIÊN: THÊM MỚI (F4.2)
    // ---------------------------------------------------------------------
    if ($action === 'create_staff') {
        $active_tab = 'staff';
        $full_name  = trim($_POST['full_name'] ?? '');
        $phone      = trim($_POST['phone'] ?? '');
        $email      = trim($_POST['email'] ?? '');
        $position   = trim($_POST['position'] ?? '');
        $experience = (int)($_POST['experience'] ?? 0);
        $status     = isset($_POST['status']) ? 1 : 0;

        $clean_phone = preg_replace('/[^\d+]/', '', $phone);

        if (empty($full_name) || empty($phone) || empty($position)) {
            $message = 'Vui lòng điền đầy đủ Họ tên, Số điện thoại và Chức vụ của nhân viên.';
            $message_type = 'danger';
        } elseif (strlen($clean_phone) < 9 || strlen($clean_phone) > 12) {
            $message = 'Số điện thoại không hợp lệ. Vui lòng nhập số điện thoại gồm 10 chữ số (VD: 0901234567).';
            $message_type = 'danger';
        } else {
            try {
                // 1. Kiểm tra TRÙNG SỐ ĐIỆN THOẠI trong danh sách nhân viên
                $chk_phone = $pdo->prepare("SELECT id, full_name, position FROM staff WHERE phone = :phone LIMIT 1");
                $chk_phone->execute([':phone' => $phone]);
                $existing_staff = $chk_phone->fetch();

                if ($existing_staff) {
                    $message = "Số điện thoại \"$phone\" đã được đăng ký cho nhân viên \"{$existing_staff['full_name']}\" ({$existing_staff['position']}) [#{$existing_staff['id']}]. Mỗi nhân viên phải có số điện thoại riêng biệt!";
                    $message_type = 'danger';
                } elseif (!empty($email) && ($chk_email = $pdo->prepare("SELECT id, full_name FROM staff WHERE email = :email LIMIT 1")) && $chk_email->execute([':email' => $email]) && ($existing_email = $chk_email->fetch())) {
                    $message = "Email \"$email\" đã tồn tại cho nhân viên \"{$existing_email['full_name']}\" [#{$existing_email['id']}]. Vui lòng nhập email khác!";
                    $message_type = 'danger';
                } else {
                    // 2. Kiểm tra tùy chọn cấp tài khoản đăng nhập cho nhân viên
                    $create_account = isset($_POST['create_account']) && $_POST['create_account'] == '1';
                    $username       = trim($_POST['username'] ?? '');
                    $password       = trim($_POST['password'] ?? '');

                    if ($create_account) {
                        if (empty($username) || empty($password)) {
                            $message = 'Vui lòng nhập Tên đăng nhập và Mật khẩu khởi tạo cho tài khoản nhân viên.';
                            $message_type = 'danger';
                        } elseif (strlen($password) < 3) {
                            $message = 'Mật khẩu phải có tối thiểu 3 ký tự.';
                            $message_type = 'danger';
                        } else {
                            // Kiểm tra trùng username trong users
                            $chk_u = $pdo->prepare("SELECT id FROM users WHERE username = :u LIMIT 1");
                            $chk_u->execute([':u' => $username]);
                            if ($chk_u->fetch()) {
                                $message = "Tên tài khoản \"$username\" đã tồn tại trên hệ thống. Vui lòng chọn tên đăng nhập khác!";
                                $message_type = 'danger';
                            } else {
                                // Kiểm tra trùng phone trong users
                                $chk_uphone = $pdo->prepare("SELECT id, username FROM users WHERE phone = :p LIMIT 1");
                                $chk_uphone->execute([':p' => $phone]);
                                $exist_uphone = $chk_uphone->fetch();
                                if ($exist_uphone) {
                                    $message = "Số điện thoại \"$phone\" đã được đăng ký cho tài khoản \"{$exist_uphone['username']}\" trên hệ thống!";
                                    $message_type = 'danger';
                                }
                            }
                        }
                    }

                    if (empty($message)) {
                        $pdo->beginTransaction();
                        $stmt = $pdo->prepare(
                            "INSERT INTO staff (full_name, phone, email, position, experience, status) 
                             VALUES (:full_name, :phone, :email, :position, :experience, :status)"
                        );
                        $stmt->execute([
                            ':full_name'  => $full_name,
                            ':phone'      => $phone,
                            ':email'      => !empty($email) ? $email : null,
                            ':position'   => $position,
                            ':experience' => max(0, $experience),
                            ':status'     => $status
                        ]);
                        $new_staff_id = (int)$pdo->lastInsertId();

                        // Nếu có tạo tài khoản, tạo ngay user role 'staff' liên kết với staff_id này
                        if ($create_account) {
                            $hashed_pwd = password_hash($password, PASSWORD_BCRYPT);
                            $u_stmt = $pdo->prepare("
                                INSERT INTO users (username, password, full_name, email, phone, role, staff_id, status)
                                VALUES (:u, :p, :fn, :em, :ph, 'staff', :sid, 1)
                            ");
                            $u_stmt->execute([
                                ':u'   => $username,
                                ':p'   => $hashed_pwd,
                                ':fn'  => $full_name,
                                ':em'  => !empty($email) ? $email : null,
                                ':ph'  => $phone,
                                ':sid' => $new_staff_id
                            ]);
                        }

                        $pdo->commit();
                        $message = "Đã thêm mới nhân viên \"$full_name\" thành công" . ($create_account ? " kèm tài khoản \"$username\"!" : "!");
                    }
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log($e->getMessage());
                $message = 'Có lỗi xảy ra khi thêm nhân viên: ' . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // ---------------------------------------------------------------------
    // 2. NHÂN VIÊN: CẬP NHẬT THÔNG TIN (F4.2)
    // ---------------------------------------------------------------------
    elseif ($action === 'update_staff') {
        $active_tab    = 'staff';
        $id            = (int)($_POST['id'] ?? 0);
        $full_name     = trim($_POST['full_name'] ?? '');
        $phone         = trim($_POST['phone'] ?? '');
        $email         = trim($_POST['email'] ?? '');
        $position      = trim($_POST['position'] ?? '');
        $experience    = (int)($_POST['experience'] ?? 0);
        $status        = isset($_POST['status']) ? 1 : 0;
        $edit_username = trim($_POST['edit_username'] ?? '');
        $edit_password = trim($_POST['edit_password'] ?? '');

        $clean_phone = preg_replace('/[^\d+]/', '', $phone);

        if ($id <= 0 || empty($full_name) || empty($phone) || empty($position)) {
            $message = 'Dữ liệu cập nhật nhân viên không hợp lệ. Vui lòng kiểm tra lại.';
            $message_type = 'danger';
        } elseif (!preg_match('/^0[35789][0-9]{8}$/', $clean_phone)) {
            $message = 'Số điện thoại không hợp lệ. Vui lòng nhập đúng 10 chữ số bắt đầu bằng 03, 05, 07, 08 hoặc 09.';
            $message_type = 'danger';
        } else {
            try {
                // Kiểm tra trùng SĐT với nhân viên khác
                $chk_phone = $pdo->prepare("SELECT id, full_name, position FROM staff WHERE phone = :phone AND id != :id LIMIT 1");
                $chk_phone->execute([':phone' => $phone, ':id' => $id]);
                $existing_staff = $chk_phone->fetch();

                // Kiểm tra tài khoản hiện đang liên kết với nhân viên này (nếu có)
                $lk_stmt = $pdo->prepare("SELECT id, username FROM users WHERE staff_id = :sid LIMIT 1");
                $lk_stmt->execute([':sid' => $id]);
                $linked_user = $lk_stmt->fetch();

                if ($existing_staff) {
                    $message = "Số điện thoại \"$phone\" đã thuộc về nhân viên khác (\"{$existing_staff['full_name']}\" #{$existing_staff['id']}). Vui lòng kiểm tra lại!";
                    $message_type = 'danger';
                } elseif (!empty($email) && ($chk_email = $pdo->prepare("SELECT id, full_name FROM staff WHERE email = :email AND id != :id LIMIT 1")) && $chk_email->execute([':email' => $email, ':id' => $id]) && ($existing_email = $chk_email->fetch())) {
                    $message = "Email \"$email\" đã thuộc về nhân viên khác (\"{$existing_email['full_name']}\" #{$existing_email['id']})!";
                    $message_type = 'danger';
                } elseif (!$linked_user && !empty($edit_username) && empty($edit_password)) {
                    $message = 'Vui lòng nhập Mật khẩu khởi tạo khi cấp tài khoản mới cho nhân viên này!';
                    $message_type = 'danger';
                } elseif (!empty($edit_password) && strlen($edit_password) < 3) {
                    $message = 'Mật khẩu của nhân viên phải có tối thiểu 3 ký tự.';
                    $message_type = 'danger';
                } else {
                    // Kiểm tra trùng Username nếu có nhập edit_username
                    if (!empty($edit_username)) {
                        $chk_u = $pdo->prepare("SELECT id, phone FROM users WHERE username = :u AND (:uid = 0 OR id != :uid2) LIMIT 1");
                        $uid_curr = $linked_user ? (int)$linked_user['id'] : 0;
                        $chk_u->execute([':u' => $edit_username, ':uid' => $uid_curr, ':uid2' => $uid_curr]);
                        $conflict_u = $chk_u->fetch();
                        if ($conflict_u && ($linked_user || $conflict_u['phone'] !== $phone)) {
                            $message = "Tên đăng nhập \"$edit_username\" đã được sử dụng bởi tài khoản khác!";
                            $message_type = 'danger';
                        }
                    }

                    if (empty($message)) {
                        $pdo->beginTransaction();
                        $stmt = $pdo->prepare(
                            "UPDATE staff 
                             SET full_name = :full_name, phone = :phone, email = :email, 
                                 position = :position, experience = :experience, status = :status 
                             WHERE id = :id"
                        );
                        $stmt->execute([
                            ':full_name'  => $full_name,
                            ':phone'      => $phone,
                            ':email'      => !empty($email) ? $email : null,
                            ':position'   => $position,
                            ':experience' => max(0, $experience),
                            ':status'     => $status,
                            ':id'         => $id
                        ]);

                        $acc_note = '';
                        if ($linked_user) {
                            // Cập nhật tài khoản đã liên kết (kèm đổi mật khẩu & trạng thái nếu có)
                            $u_uname = !empty($edit_username) ? $edit_username : $linked_user['username'];
                            if (!empty($edit_password)) {
                                $hashed = password_hash($edit_password, PASSWORD_BCRYPT);
                                $sync_u = $pdo->prepare("UPDATE users SET username = :u, password = :p, full_name = :fn, phone = :ph, email = :em, role = 'staff', status = :st WHERE id = :uid");
                                $sync_u->execute([
                                    ':u'   => $u_uname,
                                    ':p'   => $hashed,
                                    ':fn'  => $full_name,
                                    ':ph'  => $phone,
                                    ':em'  => !empty($email) ? $email : null,
                                    ':st'  => $status,
                                    ':uid' => $linked_user['id']
                                ]);
                                $acc_note = " (Đã cập nhật mật khẩu mới cho tài khoản @$u_uname)";
                            } else {
                                $sync_u = $pdo->prepare("UPDATE users SET username = :u, full_name = :fn, phone = :ph, email = :em, role = 'staff', status = :st WHERE id = :uid");
                                $sync_u->execute([
                                    ':u'   => $u_uname,
                                    ':fn'  => $full_name,
                                    ':ph'  => $phone,
                                    ':em'  => !empty($email) ? $email : null,
                                    ':st'  => $status,
                                    ':uid' => $linked_user['id']
                                ]);
                            }
                        } elseif (!empty($edit_username) && !empty($edit_password)) {
                            // Nhân viên chưa có tài khoản -> Cấp mới hoặc nối tài khoản trùng SĐT
                            $hashed = password_hash($edit_password, PASSWORD_BCRYPT);
                            $chk_p_user = $pdo->prepare("SELECT id FROM users WHERE phone = :p LIMIT 1");
                            $chk_p_user->execute([':p' => $phone]);
                            $exist_p_user = $chk_p_user->fetch();

                            if ($exist_p_user) {
                                $link_u = $pdo->prepare("UPDATE users SET username = :u, password = :p, full_name = :fn, email = :em, role = 'staff', staff_id = :sid, status = :st WHERE id = :uid");
                                $link_u->execute([
                                    ':u'   => $edit_username,
                                    ':p'   => $hashed,
                                    ':fn'  => $full_name,
                                    ':em'  => !empty($email) ? $email : null,
                                    ':sid' => $id,
                                    ':st'  => $status,
                                    ':uid' => $exist_p_user['id']
                                ]);
                            } else {
                                $ins_u = $pdo->prepare("
                                    INSERT INTO users (username, password, full_name, email, phone, role, staff_id, status)
                                    VALUES (:u, :p, :fn, :em, :ph, 'staff', :sid, :st)
                                ");
                                $ins_u->execute([
                                    ':u'   => $edit_username,
                                    ':p'   => $hashed,
                                    ':fn'  => $full_name,
                                    ':em'  => !empty($email) ? $email : null,
                                    ':ph'  => $phone,
                                    ':sid' => $id,
                                    ':st'  => $status
                                ]);
                            }
                            $acc_note = " (Đã cấp tài khoản đăng nhập @$edit_username)";
                        }

                        $pdo->commit();
                        $message = "Đã cập nhật thông tin nhân viên #$id thành công" . $acc_note . "!";
                    }
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log($e->getMessage());
                $message = 'Lỗi khi cập nhật nhân viên: ' . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // ---------------------------------------------------------------------
    // 3. NHÂN VIÊN: BẬT / TẮT TRẠNG THÁI (TOGGLE STATUS & ĐỒNG BỘ TÀI KHOẢN)
    // ---------------------------------------------------------------------
    elseif ($action === 'toggle_staff_status') {
        $active_tab = 'staff';
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("UPDATE staff SET status = IF(status = 1, 0, 1) WHERE id = :id");
                $stmt->execute([':id' => $id]);

                // Đồng bộ khóa / mở tài khoản đăng nhập của nhân viên tương ứng
                $sync_st = $pdo->prepare("
                    UPDATE users u
                    JOIN staff s ON u.staff_id = s.id
                    SET u.status = s.status
                    WHERE s.id = :id
                ");
                $sync_st->execute([':id' => $id]);
                $pdo->commit();

                $message = "Đã thay đổi trạng thái làm việc và đồng bộ trạng thái tài khoản của nhân viên #$id!";
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log($e->getMessage());
                $message = 'Lỗi khi thay đổi trạng thái: ' . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // ---------------------------------------------------------------------
    // 4. NHÂN VIÊN: XÓA AN TOÀN
    // ---------------------------------------------------------------------
    elseif ($action === 'delete_staff') {
        $active_tab = 'staff';
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                // Kiểm tra liên kết lịch hẹn
                $check_app = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE staff_id = :id");
                $check_app->execute([':id' => $id]);
                $app_count = (int)$check_app->fetchColumn();

                // Kiểm tra liên kết tài khoản đăng nhập
                $check_user = $pdo->prepare("SELECT COUNT(*) FROM users WHERE staff_id = :id");
                $check_user->execute([':id' => $id]);
                $user_count = (int)$check_user->fetchColumn();

                if ($app_count > 0) {
                    $message = "Không thể xóa nhân viên #$id vì đã phụ trách $app_count lịch hẹn trong hệ thống. Hãy chuyển trạng thái sang \"Tạm nghỉ\" để bảo lưu dữ liệu lịch sử!";
                    $message_type = 'warning';
                } elseif ($user_count > 0) {
                    $message = "Không thể xóa nhân viên #$id vì đang liên kết với tài khoản đăng nhập quản trị!";
                    $message_type = 'warning';
                } else {
                    $stmt = $pdo->prepare("DELETE FROM staff WHERE id = :id");
                    $stmt->execute([':id' => $id]);
                    $message = "Đã xóa nhân viên #$id thành công khỏi hệ thống!";
                }
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = 'Lỗi khi xóa nhân viên: ' . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // ---------------------------------------------------------------------
    // 5. CA TRỰC: THÊM MỚI PHÂN CÔNG CA (F4.4 - HỖ TRỢ XẾP 1 NGÀY & HÀNG LOẠT 1 THÁNG)
    // ---------------------------------------------------------------------
    elseif ($action === 'create_shift') {
        $active_tab    = 'shifts';
        $schedule_mode = trim($_POST['schedule_mode'] ?? 'batch'); // 'batch' hoặc 'single'
        $raw_staff_id  = trim($_POST['staff_id'] ?? '');
        $apply_all     = isset($_POST['apply_all_staff']) && $_POST['apply_all_staff'] == '1';
        $shift_type    = trim($_POST['shift_type'] ?? 'morning');
        $start_time    = trim($_POST['start_time'] ?? '08:00');
        $end_time      = trim($_POST['end_time'] ?? '14:00');
        $status        = (int)($_POST['status'] ?? 1);
        $note          = trim($_POST['note'] ?? '');

        // Áp dụng khung giờ ca mẫu nếu chọn
        if ($shift_type === 'morning') {
            $start_time = '08:00:00';
            $end_time   = '14:00:00';
            if (empty($note)) $note = 'Ca sáng (08:00 - 14:00)';
        } elseif ($shift_type === 'afternoon') {
            $start_time = '14:00:00';
            $end_time   = '20:00:00';
            if (empty($note)) $note = 'Ca chiều (14:00 - 20:00)';
        } elseif ($shift_type === 'full') {
            $start_time = '08:00:00';
            $end_time   = '20:00:00';
            if (empty($note)) $note = 'Ca cả ngày (08:00 - 20:00)';
        } else {
            // Tùy chỉnh
            if (strlen($start_time) === 5) $start_time .= ':00';
            if (strlen($end_time) === 5) $end_time .= ':00';
        }

        // Xác định danh sách nhân viên áp dụng
        $target_staff_ids = [];
        if ($apply_all || $raw_staff_id === 'all') {
            $all_st_stmt = $pdo->query("SELECT id FROM staff WHERE status = 1 ORDER BY id ASC");
            $target_staff_ids = $all_st_stmt->fetchAll(PDO::FETCH_COLUMN);
        } elseif ((int)$raw_staff_id > 0) {
            $target_staff_ids = [(int)$raw_staff_id];
        }

        if (empty($target_staff_ids)) {
            $message = 'Vui lòng chọn nhân viên tiếp nhận ca trực hoặc chọn áp dụng cho tất cả nhân viên!';
            $message_type = 'danger';
        } elseif ($schedule_mode === 'single') {
            // ================= CHẾ ĐỘ 1 NGÀY =================
            $work_date = trim($_POST['work_date'] ?? date('Y-m-d'));
            $today = date('Y-m-d');
            $curr_time = date('H:i:s');
            if (empty($work_date)) {
                $message = 'Vui lòng chọn ngày làm việc.';
                $message_type = 'danger';
            } elseif ($work_date < $today) {
                $message = 'Không thể xếp ca trực cho ngày trong quá khứ (' . date('d/m/Y', strtotime($work_date)) . '). Vui lòng chọn từ ngày hôm nay trở đi!';
                $message_type = 'danger';
            } elseif ($work_date === $today && $end_time <= $curr_time) {
                $message = 'Không thể xếp ca trực (' . substr($start_time, 0, 5) . ' - ' . substr($end_time, 0, 5) . ') cho ngày hôm nay vì khung giờ này đã kết thúc (hiện tại là ' . date('H:i') . '). Vui lòng chọn ca chiều hoặc xếp cho các ngày tiếp theo!';
                $message_type = 'danger';
            } else {
                try {
                    $created_c = 0;
                    $skipped_c = 0;
                    foreach ($target_staff_ids as $sid) {
                        $check = $pdo->prepare("SELECT id FROM work_shifts WHERE staff_id = :sid AND work_date = :wdate LIMIT 1");
                        $check->execute([':sid' => $sid, ':wdate' => $work_date]);
                        $existing_id = $check->fetchColumn();

                        if ($existing_id) {
                            $conflict_mode = trim($_POST['conflict_mode'] ?? 'skip');
                            if ($conflict_mode === 'overwrite') {
                                $stmt = $pdo->prepare("UPDATE work_shifts SET start_time = :stime, end_time = :etime, status = :stt, note = :note WHERE id = :id");
                                $stmt->execute([
                                    ':stime' => $start_time,
                                    ':etime' => $end_time,
                                    ':stt'   => $status,
                                    ':note'  => !empty($note) ? $note : null,
                                    ':id'    => $existing_id
                                ]);
                                $created_c++;
                            } else {
                                $skipped_c++;
                                continue;
                            }
                        } else {
                            $stmt = $pdo->prepare("INSERT INTO work_shifts (staff_id, work_date, start_time, end_time, status, note) VALUES (:sid, :wdate, :stime, :etime, :stt, :note)");
                            $stmt->execute([
                                ':sid'   => $sid,
                                ':wdate' => $work_date,
                                ':stime' => $start_time,
                                ':etime' => $end_time,
                                ':stt'   => $status,
                                ':note'  => !empty($note) ? $note : null
                            ]);
                            $created_c++;
                        }
                    }
                    if ($created_c > 0) {
                        $message = "Đã xếp thành công ca trực ngày " . date('d/m/Y', strtotime($work_date)) . " cho $created_c nhân viên!" . ($skipped_c > 0 ? " (Đã bỏ qua $skipped_c nhân viên đã có ca)" : "");
                    } else {
                        $message = "Các nhân viên được chọn đã có ca trực vào ngày " . date('d/m/Y', strtotime($work_date)) . " rồi (Đã bỏ qua theo tùy chọn).";
                        $message_type = 'warning';
                    }
                } catch (PDOException $e) {
                    error_log($e->getMessage());
                    $message = 'Lỗi khi tạo ca trực: ' . $e->getMessage();
                    $message_type = 'danger';
                }
            }
        } else {
            // ================= CHẾ ĐỘ HÀNG LOẠT (KHOẢNG NGÀY / 1 THÁNG) =================
            $date_from     = trim($_POST['date_from'] ?? date('Y-m-d'));
            $date_to       = trim($_POST['date_to'] ?? date('Y-m-t'));
            $weekdays      = isset($_POST['weekdays']) && is_array($_POST['weekdays']) ? array_map('intval', $_POST['weekdays']) : [];
            $conflict_mode = trim($_POST['conflict_mode'] ?? 'skip'); // 'skip' hoặc 'overwrite'

            if (empty($date_from) || empty($date_to)) {
                $message = 'Vui lòng chọn ngày bắt đầu và kết thúc của đợt xếp ca!';
                $message_type = 'danger';
            } elseif (strtotime($date_from) > strtotime($date_to)) {
                $message = 'Ngày bắt đầu không được lớn hơn ngày kết thúc.';
                $message_type = 'danger';
            } elseif (empty($weekdays)) {
                $message = 'Vui lòng chọn ít nhất 1 thứ trong tuần để lặp lại ca trực (VD: Thứ 2 đến Thứ 7)!';
                $message_type = 'danger';
            } else {
                try {
                    $pdo->beginTransaction();

                    $start_dt = new DateTime($date_from);
                    $end_dt   = (new DateTime($date_to))->modify('+1 day');
                    $period   = new DatePeriod($start_dt, new DateInterval('P1D'), $end_dt);

                    $today_date = date('Y-m-d');
                    $created_count = 0;
                    $updated_count = 0;
                    $skipped_count = 0;
                    $past_skipped_count = 0;

                    // Chuẩn bị statement
                    $stmt_check  = $pdo->prepare("SELECT id FROM work_shifts WHERE staff_id = :sid AND work_date = :wdate LIMIT 1");
                    $stmt_insert = $pdo->prepare("INSERT INTO work_shifts (staff_id, work_date, start_time, end_time, status, note) VALUES (:sid, :wdate, :stime, :etime, :stt, :note)");
                    $stmt_update = $pdo->prepare("UPDATE work_shifts SET start_time = :stime, end_time = :etime, status = :stt, note = :note WHERE id = :id");

                    foreach ($target_staff_ids as $sid) {
                        foreach ($period as $dt) {
                            $wdate = $dt->format('Y-m-d');

                            // LOGIC BẢO VỆ: Không xếp ca vào những ngày đã qua trong quá khứ (< ngày hiện tại)
                            // HOẶC nếu là ngày hôm nay nhưng khung giờ ca đã kết thúc so với giờ hiện tại
                            if ($wdate < $today_date || ($wdate === $today_date && $end_time <= date('H:i:s'))) {
                                $past_skipped_count++;
                                continue;
                            }

                            $dow = (int)$dt->format('N'); // 1 = T2, ..., 7 = CN
                            if (!in_array($dow, $weekdays, true)) {
                                continue;
                            }

                            $stmt_check->execute([':sid' => $sid, ':wdate' => $wdate]);
                            $existing_id = $stmt_check->fetchColumn();

                            if ($existing_id) {
                                if ($conflict_mode === 'overwrite') {
                                    $stmt_update->execute([
                                        ':stime' => $start_time,
                                        ':etime' => $end_time,
                                        ':stt'   => $status,
                                        ':note'  => !empty($note) ? $note : null,
                                        ':id'    => $existing_id
                                    ]);
                                    $updated_count++;
                                } else {
                                    $skipped_count++;
                                }
                            } else {
                                $stmt_insert->execute([
                                    ':sid'   => $sid,
                                    ':wdate' => $wdate,
                                    ':stime' => $start_time,
                                    ':etime' => $end_time,
                                    ':stt'   => $status,
                                    ':note'  => !empty($note) ? $note : null
                                ]);
                                $created_count++;
                            }
                        }
                    }

                    $pdo->commit();

                    $msg_parts = [];
                    if ($created_count > 0) $msg_parts[] = "tạo mới <strong>$created_count</strong> ca trực";
                    if ($updated_count > 0) $msg_parts[] = "cập nhật (ghi đè) <strong>$updated_count</strong> ca";
                    if ($skipped_count > 0) $msg_parts[] = "bỏ qua <strong>$skipped_count</strong> ca đã tồn tại";
                    if ($past_skipped_count > 0) $msg_parts[] = "tự động bỏ qua <strong>$past_skipped_count</strong> ca đã qua trong quá khứ hoặc ca đã hết giờ hôm nay";

                    $summary_str = !empty($msg_parts) ? implode(', ', $msg_parts) : 'không có thay đổi';
                    $staff_count_str = count($target_staff_ids) . " nhân viên";
                    $date_range_str = date('d/m/Y', strtotime($date_from)) . " đến " . date('d/m/Y', strtotime($date_to));

                    $message = "Đã xếp ca thành công cho $staff_count_str ($date_range_str): $summary_str!";
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log($e->getMessage());
                    $message = 'Lỗi trong quá trình xếp ca hàng loạt: ' . $e->getMessage();
                    $message_type = 'danger';
                }
            }
        }
    }

    // ---------------------------------------------------------------------
    // 6. CA TRỰC: CẬP NHẬT / ĐỔI THỢ / ĐỔI GIỜ (F4.4, F4.6)
    // ---------------------------------------------------------------------
    elseif ($action === 'update_shift') {
        $active_tab = 'shifts';
        $shift_id   = (int)($_POST['id'] ?? 0);
        $staff_id   = (int)($_POST['staff_id'] ?? 0);
        $work_date  = trim($_POST['work_date'] ?? '');
        $start_time = trim($_POST['start_time'] ?? '');
        $end_time   = trim($_POST['end_time'] ?? '');
        $status     = (int)($_POST['status'] ?? 1);
        $note       = trim($_POST['note'] ?? '');

        if ($shift_id <= 0 || $staff_id <= 0 || empty($work_date) || empty($start_time) || empty($end_time)) {
            $message = 'Thông tin cập nhật ca trực không hợp lệ.';
            $message_type = 'danger';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "UPDATE work_shifts 
                     SET staff_id = :staff_id, work_date = :work_date, start_time = :start_time, 
                         end_time = :end_time, status = :status, note = :note 
                     WHERE id = :id"
                );
                $stmt->execute([
                    ':staff_id'   => $staff_id,
                    ':work_date'  => $work_date,
                    ':start_time' => $start_time,
                    ':end_time'   => $end_time,
                    ':status'     => $status,
                    ':note'       => !empty($note) ? $note : null,
                    ':id'         => $shift_id
                ]);
                $message = "Đã cập nhật ca trực #$shift_id thành công!";
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = 'Lỗi khi cập nhật ca trực: ' . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // ---------------------------------------------------------------------
    // 7. CA TRỰC: ĐỔI TRẠNG THÁI CA (ĐI LÀM <-> NGHỈ PHÉP - F4.5)
    // ---------------------------------------------------------------------
    elseif ($action === 'toggle_shift_status') {
        $active_tab = 'shifts';
        $shift_id = (int)($_POST['id'] ?? 0);
        if ($shift_id > 0) {
            try {
                $stmt = $pdo->prepare("UPDATE work_shifts SET status = IF(status = 1, 0, 1) WHERE id = :id");
                $stmt->execute([':id' => $shift_id]);
                $message = "Đã chuyển đổi trạng thái ca trực #$shift_id!";
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = 'Lỗi khi đổi trạng thái ca trực: ' . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // ---------------------------------------------------------------------
    // 8. CA TRỰC: XÓA CA TRỰC
    // ---------------------------------------------------------------------
    elseif ($action === 'delete_shift') {
        $active_tab = 'shifts';
        $shift_id = (int)($_POST['id'] ?? 0);
        if ($shift_id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM work_shifts WHERE id = :id");
                $stmt->execute([':id' => $shift_id]);
                $message = "Đã xóa ca trực #$shift_id!";
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = 'Lỗi khi xóa ca trực: ' . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // ---------------------------------------------------------------------
    // 9. CA TRỰC: XÓA CA TRỰC HÀNG LOẠT (THEO THÁNG / KHOẢNG NGÀY)
    // ---------------------------------------------------------------------
    elseif ($action === 'delete_shifts_batch') {
        $active_tab = 'shifts';
        $del_staff_id  = trim($_POST['del_staff_id'] ?? 'all');
        $del_date_from = trim($_POST['del_date_from'] ?? '');
        $del_date_to   = trim($_POST['del_date_to'] ?? '');

        if (empty($del_date_from) || empty($del_date_to)) {
            $message = 'Vui lòng chọn khoảng ngày cần xóa ca trực!';
            $message_type = 'danger';
        } else {
            try {
                $del_where  = ["work_date BETWEEN :d_from AND :d_to"];
                $del_params = [':d_from' => $del_date_from, ':d_to' => $del_date_to];

                if ($del_staff_id !== 'all' && (int)$del_staff_id > 0) {
                    $del_where[] = "staff_id = :sid";
                    $del_params[':sid'] = (int)$del_staff_id;
                }

                $del_sql = "DELETE FROM work_shifts WHERE " . implode(' AND ', $del_where);
                $del_stmt = $pdo->prepare($del_sql);
                $del_stmt->execute($del_params);
                $deleted_count = $del_stmt->rowCount();

                $message = "Đã xóa thành công <strong>$deleted_count</strong> ca trực trong khoảng ngày từ " . date('d/m/Y', strtotime($del_date_from)) . " đến " . date('d/m/Y', strtotime($del_date_to)) . "!";
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = 'Lỗi khi xóa ca trực hàng loạt: ' . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }
}

// =========================================================================
// LẤY DỮ LIỆU TAB 1: DANH SÁCH NHÂN SỰ (.SKILL CHUẨN)
// =========================================================================

// Lấy danh sách các vị trí/chức vụ thực tế để đưa vào bộ lọc
$positions_list = [];
try {
    $pos_stmt = $pdo->query("SELECT DISTINCT position FROM staff WHERE position IS NOT NULL AND position != '' ORDER BY position ASC");
    $positions_list = $pos_stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    $positions_list = [];
}

// Tham số Tab 1
$q_staff        = trim($_GET['q_staff'] ?? '');
$pos_staff      = trim($_GET['pos_staff'] ?? '');
$status_staff   = trim($_GET['status_staff'] ?? '');
$sort_staff     = trim($_GET['sort_staff'] ?? 'id_asc');
$page_staff     = max(1, (int)($_GET['page_staff'] ?? 1));
$per_page_staff = $_GET['per_page_staff'] ?? '10';

// Xây dựng điều kiện WHERE cho Nhân sự
$staff_where = [];
$staff_params = [];

if ($q_staff !== '') {
    $staff_where[] = "(s.full_name LIKE :q OR s.phone LIKE :q OR s.email LIKE :q OR s.position LIKE :q)";
    $staff_params[':q'] = "%$q_staff%";
}
if ($pos_staff !== '') {
    $staff_where[] = "s.position = :pos";
    $staff_params[':pos'] = $pos_staff;
}
if ($status_staff !== '' && in_array($status_staff, ['0', '1'], true)) {
    $staff_where[] = "s.status = :stat";
    $staff_params[':stat'] = (int)$status_staff;
}

$staff_where_clause = !empty($staff_where) ? "WHERE " . implode(' AND ', $staff_where) : "";

// Sắp xếp
$staff_order_clause = match ($sort_staff) {
    'id_desc'     => 'ORDER BY s.id DESC',
    'name_asc'    => 'ORDER BY s.full_name ASC',
    'exp_desc'    => 'ORDER BY s.experience DESC',
    'exp_asc'     => 'ORDER BY s.experience ASC',
    'app_desc'    => 'ORDER BY appointment_count DESC',
    'rating_desc' => 'ORDER BY avg_rating DESC, review_count DESC',
    default       => 'ORDER BY s.id ASC'
};

// Đếm tổng số bản ghi nhân viên
$count_staff_sql = "SELECT COUNT(*) FROM staff s $staff_where_clause";
$c_staff_stmt = $pdo->prepare($count_staff_sql);
$c_staff_stmt->execute($staff_params);
$total_staff_records = (int)$c_staff_stmt->fetchColumn();

// Xử lý phân trang
if ($per_page_staff === 'all') {
    $limit_staff = $total_staff_records > 0 ? $total_staff_records : 1000;
    $offset_staff = 0;
    $total_staff_pages = 1;
} else {
    $limit_staff = in_array((int)$per_page_staff, [10, 20, 50], true) ? (int)$per_page_staff : 10;
    $total_staff_pages = max(1, (int)ceil($total_staff_records / $limit_staff));
    if ($page_staff > $total_staff_pages) $page_staff = $total_staff_pages;
    $offset_staff = ($page_staff - 1) * $limit_staff;
}

// Truy vấn danh sách nhân viên kèm số lịch, điểm sao đánh giá và tài khoản Cổng Thợ liên kết
$staff_sql = "
    SELECT s.*, 
           COUNT(DISTINCT a.id) AS appointment_count,
           COALESCE(ROUND(AVG(r.rating), 1), 0.0) AS avg_rating,
           COUNT(DISTINCT r.id) AS review_count,
           MAX(u.username) AS account_username,
           MAX(u.status) AS account_status
    FROM staff s
    LEFT JOIN appointments a ON s.id = a.staff_id
    LEFT JOIN reviews r ON s.id = r.staff_id AND r.status = 'approved'
    LEFT JOIN users u ON u.staff_id = s.id
    $staff_where_clause
    GROUP BY s.id
    $staff_order_clause
    LIMIT $limit_staff OFFSET $offset_staff
";
$s_stmt = $pdo->prepare($staff_sql);
$s_stmt->execute($staff_params);
$staff_list = $s_stmt->fetchAll();

// Thống kê Tab 1
$stat_total_staff    = (int)$pdo->query("SELECT COUNT(*) FROM staff")->fetchColumn();
$stat_active_staff   = (int)$pdo->query("SELECT COUNT(*) FROM staff WHERE status = 1")->fetchColumn();
$stat_inactive_staff = (int)$pdo->query("SELECT COUNT(*) FROM staff WHERE status = 0")->fetchColumn();


// =========================================================================
// LẤY DỮ LIỆU TAB 2: PHÂN CÔNG CA TRỰC (`work_shifts`) (.SKILL CHUẨN)
// =========================================================================

// Danh sách toàn bộ nhân viên dùng cho dropdown chọn nhân viên
$all_staff_dropdown = [];
try {
    $all_staff_dropdown = $pdo->query("SELECT id, full_name, position, status FROM staff ORDER BY full_name ASC")->fetchAll();
} catch (PDOException $e) {
    $all_staff_dropdown = [];
}

// Tham số Tab 2
$q_shift          = trim($_GET['q_shift'] ?? '');
$filter_date      = trim($_GET['filter_date'] ?? 'all');
$filter_staff_id  = (int)($_GET['filter_staff_id'] ?? 0);
$filter_shift_st  = trim($_GET['filter_shift_st'] ?? '');
$sort_shift       = trim($_GET['sort_shift'] ?? 'date_desc');
$page_shift       = max(1, (int)($_GET['page_shift'] ?? 1));
$per_page_shift   = $_GET['per_page_shift'] ?? '10';

// Xây dựng điều kiện WHERE cho Ca trực
$shift_where = [];
$shift_params = [];

if ($q_shift !== '') {
    $shift_where[] = "(w.note LIKE :qs OR s.full_name LIKE :qs)";
    $shift_params[':qs'] = "%$q_shift%";
}
if ($filter_staff_id > 0) {
    $shift_where[] = "w.staff_id = :sid";
    $shift_params[':sid'] = $filter_staff_id;
}
if ($filter_shift_st !== '' && in_array($filter_shift_st, ['0', '1'], true)) {
    $shift_where[] = "w.status = :ws";
    $shift_params[':ws'] = (int)$filter_shift_st;
}

// Lọc thời gian ca trực
$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('+1 day'));
$next_7_days = date('Y-m-d', strtotime('+7 days'));

if ($filter_date === 'today') {
    $shift_where[] = "w.work_date = :f_today";
    $shift_params[':f_today'] = $today;
} elseif ($filter_date === 'tomorrow') {
    $shift_where[] = "w.work_date = :f_tom";
    $shift_params[':f_tom'] = $tomorrow;
} elseif ($filter_date === 'week') {
    $shift_where[] = "w.work_date BETWEEN :f_t1 AND :f_t2";
    $shift_params[':f_t1'] = $today;
    $shift_params[':f_t2'] = $next_7_days;
} elseif ($filter_date === 'month') {
    $shift_where[] = "w.work_date BETWEEN :f_m1 AND :f_m2";
    $shift_params[':f_m1'] = date('Y-m-01');
    $shift_params[':f_m2'] = date('Y-m-t');
} elseif ($filter_date === 'next_month') {
    $shift_where[] = "w.work_date BETWEEN :f_nm1 AND :f_nm2";
    $shift_params[':f_nm1'] = date('Y-m-01', strtotime('first day of next month'));
    $shift_params[':f_nm2'] = date('Y-m-t', strtotime('first day of next month'));
} elseif (!empty($filter_date) && $filter_date !== 'all') {
    // Ngày cụ thể
    $shift_where[] = "w.work_date = :f_specific";
    $shift_params[':f_specific'] = $filter_date;
}

$shift_where_clause = !empty($shift_where) ? "WHERE " . implode(' AND ', $shift_where) : "";

// Sắp xếp ca trực
$shift_order_clause = match ($sort_shift) {
    'date_asc'  => 'ORDER BY w.work_date ASC, w.start_time ASC',
    'staff_asc' => 'ORDER BY s.full_name ASC, w.work_date DESC',
    default     => 'ORDER BY w.work_date DESC, w.start_time ASC'
};

// Đếm tổng số bản ghi ca trực
$count_shift_sql = "
    SELECT COUNT(*) 
    FROM work_shifts w 
    LEFT JOIN staff s ON w.staff_id = s.id 
    $shift_where_clause
";
$c_shift_stmt = $pdo->prepare($count_shift_sql);
$c_shift_stmt->execute($shift_params);
$total_shift_records = (int)$c_shift_stmt->fetchColumn();

// Phân trang ca trực
if ($per_page_shift === 'all') {
    $limit_shift = $total_shift_records > 0 ? $total_shift_records : 1000;
    $offset_shift = 0;
    $total_shift_pages = 1;
} else {
    $limit_shift = in_array((int)$per_page_shift, [10, 20, 50], true) ? (int)$per_page_shift : 10;
    $total_shift_pages = max(1, (int)ceil($total_shift_records / $limit_shift));
    if ($page_shift > $total_shift_pages) $page_shift = $total_shift_pages;
    $offset_shift = ($page_shift - 1) * $limit_shift;
}

// Truy vấn danh sách ca trực
$shifts_sql = "
    SELECT w.*, s.full_name AS staff_name, s.position AS staff_position, s.phone AS staff_phone
    FROM work_shifts w
    LEFT JOIN staff s ON w.staff_id = s.id
    $shift_where_clause
    $shift_order_clause
    LIMIT $limit_shift OFFSET $offset_shift
";
$sh_stmt = $pdo->prepare($shifts_sql);
$sh_stmt->execute($shift_params);
$shifts_list = $sh_stmt->fetchAll();

// Thống kê Tab 2
$stat_total_shifts  = (int)$pdo->query("SELECT COUNT(*) FROM work_shifts")->fetchColumn();
$stat_today_shifts  = (int)$pdo->query("SELECT COUNT(*) FROM work_shifts WHERE work_date = '$today'")->fetchColumn();
$stat_active_shifts = (int)$pdo->query("SELECT COUNT(*) FROM work_shifts WHERE status = 1")->fetchColumn();
$stat_leave_shifts  = (int)$pdo->query("SELECT COUNT(*) FROM work_shifts WHERE status = 0")->fetchColumn();

// Hàm lấy chữ cái đầu tạo avatar
function getInitials($fullName) {
    $words = preg_split('/\s+/u', trim($fullName));
    if (count($words) >= 2) {
        $first = getFirstChar($words[0]);
        $last  = getFirstChar(end($words));
        return $first . $last;
    }
    return 'NV';
}

function getFirstChar($str) {
    if (function_exists('mb_substr')) {
        return mb_strtoupper(mb_substr($str, 0, 1, 'UTF-8'), 'UTF-8');
    }
    if (preg_match('/^./u', $str, $match)) {
        return strtoupper($match[0]);
    }
    return strtoupper(substr($str, 0, 1));
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý Nhân sự & Lịch trực - <?= htmlspecialchars($cfg_salon_name) ?> Admin</title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../css/admin-layout.css">

    <style>
        body {
            background-color: #f8f9fa;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }
        .stat-card {
            border: none;
            border-radius: 12px;
            transition: transform 0.2s ease;
        }
        .stat-card:hover {
            transform: translateY(-3px);
        }
        .table-card {
            border-radius: 12px;
            border: none;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }
        .staff-avatar-sm {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #0d6efd, #0dcaf0);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 13px;
            flex-shrink: 0;
        }
        .nav-tabs .nav-link {
            font-size: 1.05rem;
            font-weight: 600;
            color: #6c757d;
            border: none;
            padding: 12px 24px;
            border-bottom: 3px solid transparent;
        }
        .nav-tabs .nav-link.active {
            color: #0d6efd;
            border-bottom: 3px solid #0d6efd;
            background: transparent;
        }
    </style>
</head>

<body class="admin-layout">
    <?php require_once __DIR__ . '/_sidebar.php'; ?>

    <!-- NAVBAR ADMIN -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top shadow-sm">
        <div class="container-fluid px-4">
            <a class="navbar-brand fw-bold" href="index.php">
                💈 <?= htmlspecialchars($cfg_salon_name) ?> <span class="badge bg-primary ms-1">Admin</span>
            </a>

            <!-- Menu quản trị -->
            <div class="navbar-nav me-auto ms-3 d-flex flex-row gap-3">
                <a class="nav-link text-white-50" href="index.php">
                    <i class="bi bi-calendar-check me-1"></i> Quản lý Lịch hẹn
                </a>
                <a class="nav-link text-white-50" href="services.php">
                    <i class="bi bi-scissors me-1"></i> Quản lý Dịch vụ
                </a>
                <a class="nav-link text-white fw-semibold active" href="staff.php">
                    <i class="bi bi-people me-1"></i> Nhân sự & Ca trực
                </a>
                <a class="nav-link text-white-50" href="customers.php">
                    <i class="bi bi-person-lines-fill me-1 text-info"></i> Khách hàng & CRM
                </a>
                <a class="nav-link text-white-50" href="reviews.php">
                    <i class="bi bi-star me-1 text-warning"></i> Đánh giá
                </a>
                <a class="nav-link text-white-50" href="analytics.php">
                    <i class="bi bi-graph-up-arrow me-1"></i> Thống kê
                </a>
                <a class="nav-link text-white-50" href="users.php">
                    <i class="bi bi-shield-check me-1 text-success"></i> Tài khoản & RBAC
                </a>
                <a class="nav-link text-white-50" href="settings.php">
                    <i class="bi bi-gear-fill me-1 text-warning"></i> Cấu hình
                </a>
            </div>

            <div class="ms-auto d-flex align-items-center gap-3">
                <!-- Chuông thông báo thời gian thực (M6 - F6.5) -->
                <button type="button" class="btn btn-outline-light btn-sm position-relative" id="testChimeBtn" title="Thông báo thời gian thực & Bấm để thử chuông">
                    <i class="bi bi-bell-fill text-warning"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" id="navbarNotifBadge" style="display:none;">0</span>
                </button>

                <span class="text-light small d-none d-md-inline">
                    Xin chào, <strong><?= htmlspecialchars($_SESSION['full_name']) ?></strong> 
                    <span class="badge bg-secondary"><?= strtoupper($_SESSION['role']) ?></span>
                </span>
                <a href="../pages/staff.php" target="_blank" class="btn btn-outline-light btn-sm">
                    <i class="bi bi-box-arrow-up-right"></i> Xem Trang Khách
                </a>
                <a href="../pages/logout.php" class="btn btn-danger btn-sm">
                    <i class="bi bi-box-arrow-right"></i> Đăng xuất
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid px-4 py-4">

        <!-- THÔNG BÁO ALERT -->
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
                <i class="bi bi-info-circle-fill me-2"></i><?= htmlspecialchars($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- HEADER TIÊU ĐỀ + NÚT THAO TÁC NHANH -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
            <div>
                <h3 class="fw-bold mb-1">Quản lý Nhân sự & Phân công Lịch trực</h3>
                <p class="text-muted mb-0">Điều phối thợ chuyên viên, phân ca trực sáng/chiều, quản lý nghỉ phép và lịch làm việc</p>
            </div>
            <div class="d-flex gap-2 mt-2 mt-md-0">
                <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#createStaffModal">
                    <i class="bi bi-person-plus-fill me-1"></i> Thêm Nhân Viên Mới
                </button>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createShiftModal">
                    <i class="bi bi-calendar-plus-fill me-1"></i> Xếp Ca Trực Mới
                </button>
            </div>
        </div>

        <!-- TABS ĐIỀU HƯỚNG CHÍNH -->
        <ul class="nav nav-tabs mb-4 border-bottom">
            <li class="nav-item">
                <a class="nav-link <?= $active_tab === 'staff' ? 'active' : '' ?>" href="staff.php?tab=staff">
                    <i class="bi bi-people-fill me-2"></i>Danh Sách Nhân Sự & Hồ Sơ (<?= $stat_total_staff ?>)
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $active_tab === 'shifts' ? 'active' : '' ?>" href="staff.php?tab=shifts">
                    <i class="bi bi-calendar-week me-2"></i>Phân Công Ca Trực & Nghỉ Phép (<?= $stat_total_shifts ?>)
                </a>
            </li>
        </ul>

        <?php if ($active_tab === 'staff'): ?>
            <!-- =============================================================
                 TAB 1: QUẢN LÝ NHÂN SỰ & HỒ SƠ THỢ (F4.1, F4.2)
            ============================================================== -->

            <!-- THẺ THỐNG KÊ NHÂN VIÊN -->
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="card stat-card bg-white shadow-sm p-3 border-start border-primary border-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <p class="text-muted small mb-1 fw-bold">TỔNG SỐ NHÂN SỰ</p>
                                <h3 class="fw-bold mb-0 text-dark"><?= $stat_total_staff ?></h3>
                            </div>
                            <div class="fs-1 text-primary"><i class="bi bi-people-fill"></i></div>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card stat-card bg-white shadow-sm p-3 border-start border-success border-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <p class="text-muted small mb-1 fw-bold">ĐANG LÀM VIỆC (NHẬN LỊCH)</p>
                                <h3 class="fw-bold mb-0 text-success"><?= $stat_active_staff ?></h3>
                            </div>
                            <div class="fs-1 text-success"><i class="bi bi-check-circle-fill"></i></div>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card stat-card bg-white shadow-sm p-3 border-start border-secondary border-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <p class="text-muted small mb-1 fw-bold">TẠM NGHỈ / KHÓA</p>
                                <h3 class="fw-bold mb-0 text-secondary"><?= $stat_inactive_staff ?></h3>
                            </div>
                            <div class="fs-1 text-secondary"><i class="bi bi-person-slash"></i></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- THANH TÌM KIẾM, BỘ LỌC, SẮP XẾP VÀ PHÂN TRANG CHO NHÂN SỰ CHUẨN .SKILL -->
            <div class="card table-card bg-white mb-4">
                <div class="card-body p-3">
                    <form method="GET" action="staff.php" class="row g-2 align-items-center">
                        <input type="hidden" name="tab" value="staff">

                        <!-- Tìm kiếm từ khóa -->
                        <div class="col-md-3">
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                                <input type="text" class="form-control" name="q_staff" value="<?= htmlspecialchars($q_staff) ?>" placeholder="Tên, SĐT, Email, chức vụ...">
                            </div>
                        </div>

                        <!-- Lọc theo Vị trí / Chức vụ -->
                        <div class="col-md-2">
                            <select class="form-select" name="pos_staff">
                                <option value="">-- Tất cả chức vụ --</option>
                                <?php foreach ($positions_list as $pos): ?>
                                    <option value="<?= htmlspecialchars($pos) ?>" <?= $pos_staff === $pos ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($pos) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Lọc theo Trạng thái -->
                        <div class="col-md-2">
                            <select class="form-select" name="status_staff">
                                <option value="">-- Trạng thái --</option>
                                <option value="1" <?= $status_staff === '1' ? 'selected' : '' ?>>Đang làm việc</option>
                                <option value="0" <?= $status_staff === '0' ? 'selected' : '' ?>>Tạm nghỉ / Khóa</option>
                            </select>
                        </div>

                        <!-- Sắp xếp -->
                        <div class="col-md-2">
                            <select class="form-select" name="sort_staff">
                                <option value="id_asc" <?= $sort_staff === 'id_asc' ? 'selected' : '' ?>>ID tăng dần</option>
                                <option value="id_desc" <?= $sort_staff === 'id_desc' ? 'selected' : '' ?>>ID giảm dần</option>
                                <option value="name_asc" <?= $sort_staff === 'name_asc' ? 'selected' : '' ?>>Họ tên A-Z</option>
                                <option value="exp_desc" <?= $sort_staff === 'exp_desc' ? 'selected' : '' ?>>Kinh nghiệm cao ➔ thấp</option>
                                <option value="exp_asc" <?= $sort_staff === 'exp_asc' ? 'selected' : '' ?>>Kinh nghiệm thấp ➔ cao</option>
                                <option value="app_desc" <?= $sort_staff === 'app_desc' ? 'selected' : '' ?>>Nhiều lịch hẹn nhất</option>
                                <option value="rating_desc" <?= $sort_staff === 'rating_desc' ? 'selected' : '' ?>>Đánh giá sao cao nhất</option>
                            </select>
                        </div>

                        <!-- Hiển thị mỗi trang -->
                        <div class="col-md-1">
                            <select class="form-select" name="per_page_staff" title="Số lượng mỗi trang">
                                <option value="10" <?= $per_page_staff === '10' ? 'selected' : '' ?>>10</option>
                                <option value="20" <?= $per_page_staff === '20' ? 'selected' : '' ?>>20</option>
                                <option value="50" <?= $per_page_staff === '50' ? 'selected' : '' ?>>50</option>
                                <option value="all" <?= $per_page_staff === 'all' ? 'selected' : '' ?>>Tất cả</option>
                            </select>
                        </div>

                        <!-- Nút Lọc & Nút Reset -->
                        <div class="col-md-2 d-flex gap-1">
                            <button type="submit" class="btn btn-primary w-100"><i class="bi bi-funnel me-1"></i> Lọc</button>
                            <a href="staff.php?tab=staff" class="btn btn-outline-secondary" title="Đặt lại bộ lọc"><i class="bi bi-arrow-counterclockwise"></i></a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- BẢNG DANH SÁCH NHÂN SỰ -->
            <div class="card table-card bg-white">
                <div class="card-header bg-white py-3 border-0 d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold mb-0 text-dark">
                        <i class="bi bi-table me-2 text-primary"></i>Danh sách nhân viên (<?= $total_staff_records ?> kết quả)
                    </h5>
                    <span class="badge bg-light text-dark border">
                        <?= $stat_active_staff ?> đang nhận lịch | <?= $stat_inactive_staff ?> tạm nghỉ
                    </span>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4" style="width: 70px;">ID</th>
                                <th>Nhân viên</th>
                                <th>Số điện thoại</th>
                                <th>Tài khoản Cổng Thợ</th>
                                <th>Chức vụ / Vị trí</th>
                                <th>Kinh nghiệm</th>
                                <th>Lịch phụ trách</th>
                                <th>Đánh giá sao</th>
                                <th>Trạng thái</th>
                                <th class="text-end pe-4" style="width: 250px;">Hành động</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($staff_list)): ?>
                                <tr>
                                    <td colspan="9" class="text-center py-5 text-muted">
                                        <i class="bi bi-people display-4 d-block mb-3 text-secondary"></i>
                                        Không tìm thấy nhân viên nào phù hợp với bộ lọc tìm kiếm.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($staff_list as $st): ?>
                                    <tr>
                                        <td class="ps-4 fw-bold text-muted">#<?= $st['id'] ?></td>
                                        <td>
                                            <div class="d-flex align-items-center gap-3">
                                                <div class="staff-avatar-sm">
                                                    <?= getInitials($st['full_name']) ?>
                                                </div>
                                                <div>
                                                    <div class="fw-bold text-dark"><?= htmlspecialchars($st['full_name']) ?></div>
                                                    <small class="text-muted">Mã: NV-<?= str_pad($st['id'], 3, '0', STR_PAD_LEFT) ?></small>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <a href="tel:<?= htmlspecialchars($st['phone']) ?>" class="text-decoration-none">
                                                <i class="bi bi-telephone text-primary me-1"></i><?= htmlspecialchars($st['phone']) ?>
                                            </a>
                                            <?php if (!empty($st['email'])): ?>
                                                <div class="text-muted small"><i class="bi bi-envelope me-1"></i><?= htmlspecialchars($st['email']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($st['account_username'])): ?>
                                                <span class="badge bg-info-subtle text-dark border border-info-subtle px-2 py-1" title="Tài khoản đăng nhập Cổng Thợ">
                                                    <i class="bi bi-person-badge-fill text-primary me-1"></i><code>@<?= htmlspecialchars($st['account_username']) ?></code>
                                                </span>
                                                <?php if (isset($st['account_status']) && (int)$st['account_status'] === 0): ?>
                                                    <div class="small text-danger mt-1"><i class="bi bi-lock-fill"></i> Đang khóa TK</div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1">
                                                    <i class="bi bi-exclamation-circle me-1"></i>Chưa cấp TK
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-primary border border-primary-subtle px-2 py-1">
                                                <i class="bi bi-briefcase me-1"></i><?= htmlspecialchars($st['position']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <strong><?= (int)$st['experience'] ?></strong> năm
                                        </td>
                                        <td>
                                            <?php if ($st['appointment_count'] > 0): ?>
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                                    <?= $st['appointment_count'] ?> lịch hẹn
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-light text-muted border">0 lịch</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <a href="reviews.php?staff_id=<?= $st['id'] ?>" class="text-decoration-none" title="Xem chi tiết các đánh giá của nhân viên này">
                                                <?php if ((int)$st['review_count'] > 0): ?>
                                                    <span class="badge bg-warning-subtle text-dark border border-warning-subtle px-2 py-1">
                                                        <i class="bi bi-star-fill text-warning me-1"></i><?= number_format((float)$st['avg_rating'], 1) ?>
                                                        <span class="text-muted small">(<?= (int)$st['review_count'] ?>)</span>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-light text-muted border px-2 py-1">
                                                        <i class="bi bi-star text-secondary me-1"></i>0.0
                                                        <span class="small">(Chưa có)</span>
                                                    </span>
                                                <?php endif; ?>
                                            </a>
                                        </td>
                                        <td>
                                            <?php if ($st['status'] == 1): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                    <i class="bi bi-check-circle me-1"></i>Đang làm việc
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">
                                                    <i class="bi bi-pause-circle me-1"></i>Tạm nghỉ
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end pe-4">
                                            <div class="btn-group btn-group-sm">
                                                <!-- Nút xem lịch trực của thợ này -->
                                                <a href="staff.php?tab=shifts&filter_staff_id=<?= $st['id'] ?>" class="btn btn-outline-info" title="Xem ca trực của nhân viên này">
                                                    <i class="bi bi-calendar-event"></i> Ca
                                                </a>

                                                <!-- Nút Sửa -->
                                                <button 
                                                    type="button" 
                                                    class="btn btn-outline-primary edit-staff-btn"
                                                    data-id="<?= $st['id'] ?>"
                                                    data-name="<?= htmlspecialchars($st['full_name']) ?>"
                                                    data-phone="<?= htmlspecialchars($st['phone']) ?>"
                                                    data-email="<?= htmlspecialchars($st['email'] ?? '') ?>"
                                                    data-position="<?= htmlspecialchars($st['position']) ?>"
                                                    data-experience="<?= (int)$st['experience'] ?>"
                                                    data-status="<?= $st['status'] ?>"
                                                    data-username="<?= htmlspecialchars($st['account_username'] ?? '') ?>"
                                                    title="Chỉnh sửa thông tin & Tài khoản"
                                                >
                                                    <i class="bi bi-pencil-square"></i> Sửa
                                                </button>

                                                <!-- Nút Bật/Tắt trạng thái -->
                                                <form method="POST" action="staff.php" class="d-inline" onsubmit="return confirm('Bạn có chắc muốn đổi trạng thái làm việc của nhân viên này?');">
                                                    <input type="hidden" name="action" value="toggle_staff_status">
                                                    <input type="hidden" name="id" value="<?= $st['id'] ?>">
                                                    <button type="submit" class="btn <?= $st['status'] == 1 ? 'btn-outline-warning' : 'btn-outline-success' ?>" title="<?= $st['status'] == 1 ? 'Chuyển sang tạm nghỉ' : 'Kích hoạt đi làm' ?>">
                                                        <i class="bi <?= $st['status'] == 1 ? 'bi-pause-circle' : 'bi-play-circle' ?>"></i>
                                                        <?= $st['status'] == 1 ? 'Ẩn' : 'Hiện' ?>
                                                    </button>
                                                </form>

                                                <!-- Nút Xóa -->
                                                <form method="POST" action="staff.php" class="d-inline" onsubmit="return confirm('⚠️ CẢNH BÁO: Bạn có chắc chắn muốn xóa nhân viên này khỏi hệ thống?');">
                                                    <input type="hidden" name="action" value="delete_staff">
                                                    <input type="hidden" name="id" value="<?= $st['id'] ?>">
                                                    <button type="submit" class="btn btn-outline-danger" title="Xóa nhân viên">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- THANH PHÂN TRANG CHUẨN .SKILL -->
                <?php if ($total_staff_pages > 1 && $per_page_staff !== 'all'): ?>
                    <div class="card-footer bg-white py-3 d-flex justify-content-between align-items-center">
                        <span class="text-muted small">
                            Hiển thị từ <strong><?= $offset_staff + 1 ?></strong> đến <strong><?= min($offset_staff + $limit_staff, $total_staff_records) ?></strong> trên tổng số <strong><?= $total_staff_records ?></strong> nhân viên
                        </span>
                        <nav>
                            <ul class="pagination pagination-sm mb-0">
                                <li class="page-item <?= $page_staff <= 1 ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?tab=staff&page_staff=<?= $page_staff - 1 ?>&q_staff=<?= urlencode($q_staff) ?>&pos_staff=<?= urlencode($pos_staff) ?>&status_staff=<?= urlencode($status_staff) ?>&sort_staff=<?= $sort_staff ?>&per_page_staff=<?= $per_page_staff ?>">&laquo; Trước</a>
                                </li>
                                <?php for ($p = 1; $p <= $total_staff_pages; $p++): ?>
                                    <li class="page-item <?= $p === $page_staff ? 'active' : '' ?>">
                                        <a class="page-link" href="?tab=staff&page_staff=<?= $p ?>&q_staff=<?= urlencode($q_staff) ?>&pos_staff=<?= urlencode($pos_staff) ?>&status_staff=<?= urlencode($status_staff) ?>&sort_staff=<?= $sort_staff ?>&per_page_staff=<?= $per_page_staff ?>"><?= $p ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?= $page_staff >= $total_staff_pages ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?tab=staff&page_staff=<?= $page_staff + 1 ?>&q_staff=<?= urlencode($q_staff) ?>&pos_staff=<?= urlencode($pos_staff) ?>&status_staff=<?= urlencode($status_staff) ?>&sort_staff=<?= $sort_staff ?>&per_page_staff=<?= $per_page_staff ?>">Sau &raquo;</a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                <?php endif; ?>
            </div>

        <?php else: ?>
            <!-- =============================================================
                 TAB 2: PHÂN CÔNG CA TRỰC (`work_shifts` - F4.3, F4.4, F4.5, F4.6)
            ============================================================== -->

            <!-- THẺ THỐNG KÊ CA TRỰC -->
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <div class="card stat-card bg-white shadow-sm p-3 border-start border-primary border-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <p class="text-muted small mb-1 fw-bold">TỔNG CA PHÂN CÔNG</p>
                                <h3 class="fw-bold mb-0 text-dark"><?= $stat_total_shifts ?></h3>
                            </div>
                            <div class="fs-1 text-primary"><i class="bi bi-calendar3"></i></div>
                        </div>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="card stat-card bg-white shadow-sm p-3 border-start border-info border-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <p class="text-muted small mb-1 fw-bold">CA TRỰC HÔM NAY</p>
                                <h3 class="fw-bold mb-0 text-info"><?= $stat_today_shifts ?></h3>
                            </div>
                            <div class="fs-1 text-info"><i class="bi bi-calendar-check"></i></div>
                        </div>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="card stat-card bg-white shadow-sm p-3 border-start border-success border-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <p class="text-muted small mb-1 fw-bold">CA ĐI LÀM (HOẠT ĐỘNG)</p>
                                <h3 class="fw-bold mb-0 text-success"><?= $stat_active_shifts ?></h3>
                            </div>
                            <div class="fs-1 text-success"><i class="bi bi-check-circle-fill"></i></div>
                        </div>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="card stat-card bg-white shadow-sm p-3 border-start border-warning border-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <p class="text-muted small mb-1 fw-bold">NGHỈ PHÉP / VẮNG</p>
                                <h3 class="fw-bold mb-0 text-warning"><?= $stat_leave_shifts ?></h3>
                            </div>
                            <div class="fs-1 text-warning"><i class="bi bi-calendar-x"></i></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- THANH TÌM KIẾM, BỘ LỌC, SẮP XẾP VÀ PHÂN TRANG CA TRỰC CHUẨN .SKILL -->
            <div class="card table-card bg-white mb-4">
                <div class="card-body p-3">
                    <form method="GET" action="staff.php" class="row g-2 align-items-center">
                        <input type="hidden" name="tab" value="shifts">

                        <!-- Tìm kiếm -->
                        <div class="col-md-3">
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                                <input type="text" class="form-control" name="q_shift" value="<?= htmlspecialchars($q_shift) ?>" placeholder="Tên thợ hoặc ghi chú ca...">
                            </div>
                        </div>

                        <!-- Lọc theo Thời gian -->
                        <div class="col-md-2">
                            <select class="form-select" name="filter_date">
                                <option value="all" <?= $filter_date === 'all' ? 'selected' : '' ?>>-- Tất cả ngày --</option>
                                <option value="today" <?= $filter_date === 'today' ? 'selected' : '' ?>>Hôm nay (<?= date('d/m') ?>)</option>
                                <option value="tomorrow" <?= $filter_date === 'tomorrow' ? 'selected' : '' ?>>Ngày mai</option>
                                <option value="week" <?= $filter_date === 'week' ? 'selected' : '' ?>>7 ngày tới</option>
                                <option value="month" <?= $filter_date === 'month' ? 'selected' : '' ?>>Tháng này (T<?= date('m/Y') ?>)</option>
                                <option value="next_month" <?= $filter_date === 'next_month' ? 'selected' : '' ?>>Tháng sau (T<?= date('m/Y', strtotime('+1 month')) ?>)</option>
                            </select>
                        </div>

                        <!-- Lọc theo Nhân viên -->
                        <div class="col-md-2">
                            <select class="form-select" name="filter_staff_id">
                                <option value="0">-- Tất cả nhân viên --</option>
                                <?php foreach ($all_staff_dropdown as $ast): ?>
                                    <option value="<?= $ast['id'] ?>" <?= $filter_staff_id === (int)$ast['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($ast['full_name']) ?> (<?= htmlspecialchars($ast['position']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Lọc theo Trạng thái ca -->
                        <div class="col-md-2">
                            <select class="form-select" name="filter_shift_st">
                                <option value="">-- Trạng thái ca --</option>
                                <option value="1" <?= $filter_shift_st === '1' ? 'selected' : '' ?>>Đi làm</option>
                                <option value="0" <?= $filter_shift_st === '0' ? 'selected' : '' ?>>Nghỉ phép / Vắng</option>
                            </select>
                        </div>

                        <!-- Sắp xếp ca -->
                        <div class="col-md-1">
                            <select class="form-select" name="sort_shift">
                                <option value="date_desc" <?= $sort_shift === 'date_desc' ? 'selected' : '' ?>>Ngày mới nhất</option>
                                <option value="date_asc" <?= $sort_shift === 'date_asc' ? 'selected' : '' ?>>Ngày cũ nhất</option>
                                <option value="staff_asc" <?= $sort_shift === 'staff_asc' ? 'selected' : '' ?>>Tên thợ A-Z</option>
                            </select>
                        </div>

                        <!-- Phân trang ca -->
                        <div class="col-md-1">
                            <select class="form-select" name="per_page_shift" title="Số lượng mỗi trang">
                                <option value="10" <?= $per_page_shift === '10' ? 'selected' : '' ?>>10</option>
                                <option value="20" <?= $per_page_shift === '20' ? 'selected' : '' ?>>20</option>
                                <option value="50" <?= $per_page_shift === '50' ? 'selected' : '' ?>>50</option>
                                <option value="all" <?= $per_page_shift === 'all' ? 'selected' : '' ?>>Tất cả</option>
                            </select>
                        </div>

                        <!-- Nút Lọc & Reset -->
                        <div class="col-md-1 d-flex gap-1">
                            <button type="submit" class="btn btn-primary w-100" title="Tìm kiếm & Lọc"><i class="bi bi-funnel"></i></button>
                            <a href="staff.php?tab=shifts" class="btn btn-outline-secondary" title="Reset bộ lọc"><i class="bi bi-arrow-counterclockwise"></i></a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- BẢNG DANH SÁCH CA TRỰC -->
            <div class="card table-card bg-white">
                <div class="card-header bg-white py-3 border-0 d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold mb-0 text-dark">
                        <i class="bi bi-calendar-range me-2 text-primary"></i>Lịch phân công trực & Nghỉ phép (<?= $total_shift_records ?> bản ghi)
                    </h5>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#batchDeleteShiftsModal" title="Xóa toàn bộ ca của một tháng hoặc khoảng ngày">
                            <i class="bi bi-trash3 me-1"></i> Xóa Ca Hàng Loạt
                        </button>
                        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#createShiftModal">
                            <i class="bi bi-calendar-plus-fill me-1"></i> Xếp Ca Trực
                        </button>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4" style="width: 70px;">Mã</th>
                                <th>Nhân viên trực</th>
                                <th>Ngày làm việc</th>
                                <th>Khung giờ ca</th>
                                <th>Trạng thái ca</th>
                                <th>Ghi chú ca trực</th>
                                <th class="text-end pe-4" style="width: 220px;">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($shifts_list)): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-5 text-muted">
                                        <i class="bi bi-calendar-x display-4 d-block mb-3 text-secondary"></i>
                                        Không tìm thấy ca trực nào phù hợp với bộ lọc hiện tại. Hãy bấm <strong>"Xếp Ca Trực Mới"</strong>!
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($shifts_list as $sh): ?>
                                    <tr>
                                        <td class="ps-4 fw-bold text-muted">#<?= $sh['id'] ?></td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="staff-avatar-sm" style="width:34px; height:34px; font-size:11px;">
                                                    <?= getInitials($sh['staff_name'] ?? 'NV') ?>
                                                </div>
                                                <div>
                                                    <div class="fw-bold text-dark"><?= htmlspecialchars($sh['staff_name'] ?? 'Chưa xác định') ?></div>
                                                    <small class="text-muted"><?= htmlspecialchars($sh['staff_position'] ?? 'Chuyên viên') ?></small>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="fw-bold text-dark">
                                                <?= date('d/m/Y', strtotime($sh['work_date'])) ?>
                                            </div>
                                            <small class="text-muted">
                                                <?= date('l', strtotime($sh['work_date'])) === 'Sunday' ? 'Chủ nhật' : 'Thứ ' . (date('N', strtotime($sh['work_date'])) + 1) ?>
                                            </small>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-dark border px-2 py-1">
                                                <i class="bi bi-clock me-1 text-primary"></i>
                                                <?= substr($sh['start_time'], 0, 5) ?> - <?= substr($sh['end_time'], 0, 5) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php 
                                                $sh_wdate = $sh['work_date'];
                                                $sh_is_today = ($sh_wdate === $today);
                                                $sh_is_future = ($sh_wdate > $today);
                                                $sh_confirmed = !empty($sh['confirmed_at']);
                                            ?>
                                            <?php if ($sh['status'] == 1): ?>
                                                <?php if ($sh_is_today): ?>
                                                    <?php if ($sh_confirmed): ?>
                                                        <span class="badge bg-success-subtle text-success border border-success-subtle" title="Nhân viên đã xác nhận vào ca">
                                                            <i class="bi bi-check-circle-fill me-1"></i>Đã vào ca (<?= date('H:i', strtotime($sh['confirmed_at'])) ?>)
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge bg-warning text-dark" title="Nhân viên chưa bấm xác nhận vào ca">
                                                            <i class="bi bi-hourglass-split me-1"></i>Chưa check-in
                                                        </span>
                                                    <?php endif; ?>
                                                <?php elseif ($sh_is_future): ?>
                                                    <span class="badge bg-info-subtle text-info border border-info-subtle">
                                                        <i class="bi bi-calendar-event me-1"></i>Lịch dự kiến
                                                    </span>
                                                <?php else: ?>
                                                    <?php if ($sh_confirmed): ?>
                                                        <span class="badge bg-success-subtle text-success border border-success-subtle" title="Nhân viên đã hoàn thành ca có điểm danh lúc <?= date('H:i d/m/Y', strtotime($sh['confirmed_at'])) ?>">
                                                            <i class="bi bi-check-circle-fill me-1"></i>Có mặt (<?= date('H:i', strtotime($sh['confirmed_at'])) ?>)
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle" title="Ca trực đã qua nhưng nhân viên KHÔNG bấm điểm danh">
                                                            <i class="bi bi-x-circle me-1"></i>Vắng / Không điểm danh
                                                        </span>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                                    <i class="bi bi-pause-circle me-1"></i>Nghỉ phép / Vắng
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($sh['note'])): ?>
                                                <span class="text-muted small">
                                                    <i class="bi bi-chat-left-dots me-1"></i><?= htmlspecialchars($sh['note']) ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted fst-italic small">Không có ghi chú</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end pe-4">
                                            <div class="btn-group btn-group-sm">
                                                <!-- Nút Sửa ca / Đổi thợ ca trực (F4.6) -->
                                                <button 
                                                    type="button" 
                                                    class="btn btn-outline-primary edit-shift-btn"
                                                    data-id="<?= $sh['id'] ?>"
                                                    data-staff="<?= $sh['staff_id'] ?>"
                                                    data-date="<?= $sh['work_date'] ?>"
                                                    data-start="<?= substr($sh['start_time'], 0, 5) ?>"
                                                    data-end="<?= substr($sh['end_time'], 0, 5) ?>"
                                                    data-status="<?= $sh['status'] ?>"
                                                    data-note="<?= htmlspecialchars($sh['note'] ?? '') ?>"
                                                    title="Sửa ca / Đổi thợ trực"
                                                >
                                                    <i class="bi bi-pencil-square"></i> Sửa
                                                </button>

                                                <!-- Nút Toggle Đi làm <-> Nghỉ phép (F4.5) -->
                                                <form method="POST" action="staff.php" class="d-inline" onsubmit="return confirm('Bạn có muốn đổi trạng thái làm việc/nghỉ phép của ca trực này?');">
                                                    <input type="hidden" name="action" value="toggle_shift_status">
                                                    <input type="hidden" name="id" value="<?= $sh['id'] ?>">
                                                    <button type="submit" class="btn <?= $sh['status'] == 1 ? 'btn-outline-warning' : 'btn-outline-success' ?>" title="<?= $sh['status'] == 1 ? 'Chuyển sang Nghỉ phép' : 'Chuyển sang Đi làm' ?>">
                                                        <i class="bi <?= $sh['status'] == 1 ? 'bi-moon' : 'bi-sun' ?>"></i>
                                                        <?= $sh['status'] == 1 ? 'Nghỉ' : 'Làm' ?>
                                                    </button>
                                                </form>

                                                <!-- Nút Xóa Ca -->
                                                <form method="POST" action="staff.php" class="d-inline" onsubmit="return confirm('Bạn có chắc muốn xóa ca trực này?');">
                                                    <input type="hidden" name="action" value="delete_shift">
                                                    <input type="hidden" name="id" value="<?= $sh['id'] ?>">
                                                    <button type="submit" class="btn btn-outline-danger" title="Xóa ca trực">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- THANH PHÂN TRANG CA TRỰC CHUẨN .SKILL -->
                <?php if ($total_shift_pages > 1 && $per_page_shift !== 'all'): ?>
                    <div class="card-footer bg-white py-3 d-flex justify-content-between align-items-center">
                        <span class="text-muted small">
                            Hiển thị từ <strong><?= $offset_shift + 1 ?></strong> đến <strong><?= min($offset_shift + $limit_shift, $total_shift_records) ?></strong> trên tổng số <strong><?= $total_shift_records ?></strong> ca trực
                        </span>
                        <nav>
                            <ul class="pagination pagination-sm mb-0">
                                <li class="page-item <?= $page_shift <= 1 ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?tab=shifts&page_shift=<?= $page_shift - 1 ?>&q_shift=<?= urlencode($q_shift) ?>&filter_date=<?= urlencode($filter_date) ?>&filter_staff_id=<?= $filter_staff_id ?>&filter_shift_st=<?= urlencode($filter_shift_st) ?>&sort_shift=<?= $sort_shift ?>&per_page_shift=<?= $per_page_shift ?>">&laquo; Trước</a>
                                </li>
                                <?php for ($ps = 1; $ps <= $total_shift_pages; $ps++): ?>
                                    <li class="page-item <?= $ps === $page_shift ? 'active' : '' ?>">
                                        <a class="page-link" href="?tab=shifts&page_shift=<?= $ps ?>&q_shift=<?= urlencode($q_shift) ?>&filter_date=<?= urlencode($filter_date) ?>&filter_staff_id=<?= $filter_staff_id ?>&filter_shift_st=<?= urlencode($filter_shift_st) ?>&sort_shift=<?= $sort_shift ?>&per_page_shift=<?= $per_page_shift ?>"><?= $ps ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?= $page_shift >= $total_shift_pages ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?tab=shifts&page_shift=<?= $page_shift + 1 ?>&q_shift=<?= urlencode($q_shift) ?>&filter_date=<?= urlencode($filter_date) ?>&filter_staff_id=<?= $filter_staff_id ?>&filter_shift_st=<?= urlencode($filter_shift_st) ?>&sort_shift=<?= $sort_shift ?>&per_page_shift=<?= $per_page_shift ?>">Sau &raquo;</a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                <?php endif; ?>
            </div>

        <?php endif; ?>

    </div>

    <!-- ==========================================
         MODAL THÊM MỚI NHÂN VIÊN
    =========================================== -->
    <div class="modal fade" id="createStaffModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-person-plus-fill me-1"></i> Thêm Nhân Viên Mới
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="staff.php">
                    <input type="hidden" name="action" value="create_staff">
                    <div class="modal-body p-4">

                        <div class="mb-3">
                            <label class="form-label fw-bold">Họ và tên <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="full_name" placeholder="Ví dụ: Nguyễn Văn A" required>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Số điện thoại <span class="text-danger">*</span></label>
                                <input type="tel" class="form-control" name="phone" placeholder="0901234567" required>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Email</label>
                                <input type="email" class="form-control" name="email" placeholder="nv@example.com">
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-7 mb-3">
                                <label class="form-label fw-bold">Chức vụ / Vị trí <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="position" list="positionSuggestions" placeholder="Nhập hoặc chọn chức vụ" required>
                                <datalist id="positionSuggestions">
                                    <option value="Thợ cắt tóc">
                                    <option value="Chuyên viên Spa">
                                    <option value="Kỹ thuật viên gội đầu">
                                    <option value="Chuyên gia uốn nhuộm">
                                    <option value="Kỹ thuật viên massage">
                                    <option value="Stylist trưởng">
                                </datalist>
                            </div>

                            <div class="col-md-5 mb-3">
                                <label class="form-label fw-bold">Kinh nghiệm (năm)</label>
                                <input type="number" class="form-control" name="experience" min="0" max="50" value="1" required>
                            </div>
                        </div>

                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" name="status" id="createStaffStatus" checked>
                            <label class="form-check-label fw-semibold" for="createStaffStatus">Đang làm việc (Hiển thị cho khách đặt lịch)</label>
                        </div>

                        <!-- Tùy chọn cấp tài khoản đăng nhập cho nhân viên (Mặc định BẬT sẵn) -->
                        <div class="border rounded p-3 bg-light mt-3">
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" name="create_account" id="createStaffAccountSwitch" value="1" checked onchange="toggleStaffAccountFields(this)">
                                <label class="form-check-label fw-bold text-primary" for="createStaffAccountSwitch">
                                    <i class="bi bi-person-badge me-1"></i> Cấp tài khoản đăng nhập Cổng Thợ cho nhân viên này
                                </label>
                            </div>
                            <div id="staffAccountFields" style="display: block;" class="mt-3 pt-2 border-top">
                                <div class="row g-2">
                                    <div class="col-md-6 mb-2">
                                        <label class="form-label fw-semibold small mb-1">Tên đăng nhập (Username) <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control form-control-sm" name="username" id="staffAccountUsername" placeholder="VD: tho_minh, nv_lan..." required>
                                    </div>
                                    <div class="col-md-6 mb-2">
                                        <label class="form-label fw-semibold small mb-1">Mật khẩu khởi tạo <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control form-control-sm" name="password" id="staffAccountPassword" value="123" placeholder="Tối thiểu 3 ký tự" required>
                                    </div>
                                </div>
                                <small class="text-muted d-block">
                                    <i class="bi bi-info-circle me-1"></i>Tự động tạo tài khoản vai trò <strong>Thợ (Staff)</strong> để nhân viên đăng nhập xem lịch hẹn & xác nhận ca trực.
                                </small>
                            </div>
                        </div>

                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save me-1"></i> Lưu Nhân Viên
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ==========================================
         MODAL CẬP NHẬT NHÂN VIÊN
    =========================================== -->
    <div class="modal fade" id="editStaffModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-pencil-square me-1"></i> Cập Nhật Thông Tin Nhân Viên
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="staff.php">
                    <input type="hidden" name="action" value="update_staff">
                    <input type="hidden" name="id" id="editStaffId">
                    <div class="modal-body p-4">

                        <div class="mb-3">
                            <label class="form-label fw-bold">Họ và tên <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="full_name" id="editStaffName" required>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Số điện thoại <span class="text-danger">*</span></label>
                                <input type="tel" class="form-control" name="phone" id="editStaffPhone" required>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Email</label>
                                <input type="email" class="form-control" name="email" id="editStaffEmail">
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-7 mb-3">
                                <label class="form-label fw-bold">Chức vụ / Vị trí <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="position" id="editStaffPosition" list="positionSuggestions" required>
                            </div>

                            <div class="col-md-5 mb-3">
                                <label class="form-label fw-bold">Kinh nghiệm (năm)</label>
                                <input type="number" class="form-control" name="experience" id="editStaffExperience" min="0" max="50" required>
                            </div>
                        </div>

                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" name="status" id="editStaffStatus">
                            <label class="form-check-label fw-semibold" for="editStaffStatus">Đang làm việc (Hiển thị cho khách đặt lịch & Kích hoạt tài khoản)</label>
                        </div>

                        <!-- Quản lý Tài khoản & Mật khẩu Cổng Thợ ngay trong Modal Sửa Nhân Viên -->
                        <div class="border rounded p-3 bg-light mt-3">
                            <div class="fw-bold text-primary mb-2" id="editStaffAccountHeader">
                                <i class="bi bi-key-fill me-1"></i> Tài khoản đăng nhập Cổng Thợ (<code>/staff/</code>)
                            </div>
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold small mb-1">Tên đăng nhập (Username)</label>
                                    <input type="text" class="form-control form-control-sm" name="edit_username" id="editStaffUsername" placeholder="VD: tho_lan, tho_hoang...">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold small mb-1" id="editStaffPasswordLabel">Mật khẩu mới / Khởi tạo</label>
                                    <input type="text" class="form-control form-control-sm" name="edit_password" id="editStaffPassword" placeholder="Để trống nếu giữ nguyên MK cũ">
                                </div>
                            </div>
                            <small class="text-muted d-block mt-2" id="editStaffAccountHint">
                                <i class="bi bi-info-circle me-1"></i>Nếu nhân viên chưa có tài khoản, nhập Username + Mật khẩu để cấp ngay. Nếu đã có, nhập mật khẩu mới khi cần đặt lại.
                            </small>
                        </div>

                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-lg me-1"></i> Cập Nhật Thay Đổi
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ==========================================
         MODAL THÊM CA TRỰC MỚI (F4.4 - HỖ TRỢ XẾP 1 THÁNG & 1 NGÀY)
    =========================================== -->
    <div class="modal fade" id="createShiftModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-primary text-white">
                    <div>
                        <h5 class="modal-title fw-bold mb-0">
                            <i class="bi bi-calendar3 me-1"></i> Xếp Ca Trực Cho Nhân Viên
                        </h5>
                        <small class="text-white-50">Hỗ trợ xếp ca tự động theo tháng, theo tuần hoặc theo ngày cụ thể (F4.4)</small>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="staff.php" id="createShiftForm">
                    <input type="hidden" name="action" value="create_shift">
                    <input type="hidden" name="schedule_mode" id="scheduleModeInput" value="batch">

                    <div class="modal-body p-4">

                        <!-- CHỌN CHẾ ĐỘ XẾP CA (PILLS TABS) -->
                        <div class="mb-3">
                            <ul class="nav nav-pills nav-fill p-1 bg-light rounded border">
                                <li class="nav-item">
                                    <button type="button" class="nav-link active fw-bold py-2" id="modeBatchTab" onclick="setShiftMode('batch')">
                                        <i class="bi bi-calendar-range me-1 text-primary"></i> 📅 Xếp Cả Tháng / Khoảng Ngày (Khuyên dùng)
                                    </button>
                                </li>
                                <li class="nav-item">
                                    <button type="button" class="nav-link fw-semibold text-secondary py-2" id="modeSingleTab" onclick="setShiftMode('single')">
                                        <i class="bi bi-calendar-day me-1"></i> 📆 Xếp 1 Ngày Cụ Thể
                                    </button>
                                </li>
                            </ul>
                        </div>

                        <!-- 1. CHỌN NHÂN VIÊN TIẾP NHẬN CA -->
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label fw-bold mb-0">Nhân viên tiếp nhận ca <span class="text-danger">*</span></label>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" id="applyAllStaffSwitch" name="apply_all_staff" value="1" onchange="toggleApplyAllStaff(this)">
                                    <label class="form-check-label fw-semibold text-primary small" for="applyAllStaffSwitch">
                                        Áp dụng cho TẤT CẢ nhân viên đang làm việc
                                    </label>
                                </div>
                            </div>
                            <select class="form-select" name="staff_id" id="createStaffSelect" required onchange="updateLivePreview()">
                                <option value="">-- Chọn nhân viên tiếp nhận ca --</option>
                                <option value="all">⭐ [TẤT CẢ NHÂN VIÊN ĐANG HOẠT ĐỘNG]</option>
                                <?php foreach ($all_staff_dropdown as $st): ?>
                                    <option value="<?= $st['id'] ?>" data-name="<?= htmlspecialchars($st['full_name']) ?>">
                                        <?= htmlspecialchars($st['full_name']) ?> (<?= htmlspecialchars($st['position']) ?>) <?= $st['status'] == 0 ? ' - [Tạm nghỉ]' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- 2A. KHỐI THỜI GIAN: CHẾ ĐỘ CẢ THÁNG / KHOẢNG NGÀY (BATCH) -->
                        <div id="batchDateSection">
                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="form-label fw-bold mb-0">Khoảng thời gian xếp ca <span class="text-danger">*</span></label>
                                    <span class="text-muted small">Chọn nhanh:</span>
                                </div>
                                <div class="d-flex flex-wrap gap-1 mb-2">
                                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="setQuickDateRange('this_month')">
                                        <i class="bi bi-calendar-month me-1"></i>Cả Tháng Này (T<?= date('m/Y') ?>)
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="setQuickDateRange('next_month')">
                                        <i class="bi bi-calendar-plus me-1"></i>Cả Tháng Sau (T<?= date('m/Y', strtotime('+1 month')) ?>)
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="setQuickDateRange('next_7_days')">
                                        7 Ngày Tới
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="setQuickDateRange('next_30_days')">
                                        30 Ngày Tới
                                    </button>
                                </div>
                                <div class="row g-2">
                                    <div class="col-md-6">
                                        <div class="input-group">
                                            <span class="input-group-text bg-light small"><i class="bi bi-calendar-event me-1"></i>Từ ngày</span>
                                            <input type="date" class="form-control" name="date_from" id="dateFromInput" value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>" onchange="updateLivePreview()">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="input-group">
                                            <span class="input-group-text bg-light small"><i class="bi bi-calendar-check me-1"></i>Đến ngày</span>
                                            <input type="date" class="form-control" name="date_to" id="dateToInput" value="<?= date('Y-m-t') ?>" min="<?= date('Y-m-d') ?>" onchange="updateLivePreview()">
                                        </div>
                                    </div>
                                </div>
                                <div class="form-text text-muted small mt-1">
                                    <i class="bi bi-shield-check text-success me-1"></i>Hệ thống tự động bảo vệ: chỉ xếp ca từ ngày hôm nay (<strong><?= date('d/m/Y') ?></strong>) trở đi, không xếp lùi về quá khứ.
                                </div>
                            </div>

                            <!-- Chọn các thứ trong tuần (Lặp lại) -->
                            <div class="mb-3 p-3 bg-light rounded border">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <label class="form-label fw-bold mb-0">
                                        <i class="bi bi-arrow-repeat me-1 text-primary"></i>Các ngày trong tuần làm việc (Lặp lại):
                                    </label>
                                    <div class="btn-group btn-group-sm">
                                        <button type="button" class="btn btn-outline-secondary btn-xs py-0" onclick="setWeekdaysPreset('all')">Tất cả (T2-CN)</button>
                                        <button type="button" class="btn btn-outline-primary btn-xs py-0" onclick="setWeekdaysPreset('workdays')">T2 đến T7 (Nghỉ CN)</button>
                                        <button type="button" class="btn btn-outline-secondary btn-xs py-0" onclick="setWeekdaysPreset('weekend')">Chỉ T7, CN</button>
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-3">
                                    <div class="form-check">
                                        <input class="form-check-input weekday-cb" type="checkbox" name="weekdays[]" value="1" id="wd_1" checked onchange="updateLivePreview()">
                                        <label class="form-check-label fw-semibold" for="wd_1">Thứ 2</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input weekday-cb" type="checkbox" name="weekdays[]" value="2" id="wd_2" checked onchange="updateLivePreview()">
                                        <label class="form-check-label fw-semibold" for="wd_2">Thứ 3</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input weekday-cb" type="checkbox" name="weekdays[]" value="3" id="wd_3" checked onchange="updateLivePreview()">
                                        <label class="form-check-label fw-semibold" for="wd_3">Thứ 4</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input weekday-cb" type="checkbox" name="weekdays[]" value="4" id="wd_4" checked onchange="updateLivePreview()">
                                        <label class="form-check-label fw-semibold" for="wd_4">Thứ 5</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input weekday-cb" type="checkbox" name="weekdays[]" value="5" id="wd_5" checked onchange="updateLivePreview()">
                                        <label class="form-check-label fw-semibold" for="wd_5">Thứ 6</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input weekday-cb" type="checkbox" name="weekdays[]" value="6" id="wd_6" checked onchange="updateLivePreview()">
                                        <label class="form-check-label fw-semibold text-primary" for="wd_6">Thứ 7</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input weekday-cb" type="checkbox" name="weekdays[]" value="7" id="wd_7" onchange="updateLivePreview()">
                                        <label class="form-check-label fw-semibold text-danger" for="wd_7">Chủ nhật</label>
                                    </div>
                                </div>
                            </div>

                            <!-- Tùy chọn xử lý trùng lặp ca -->
                            <div class="mb-3">
                                <label class="form-label fw-bold small text-muted mb-1">Nếu ngày đó nhân viên đã có ca trực:</label>
                                <div class="d-flex gap-4">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="conflict_mode" id="conflictSkip" value="skip" checked>
                                        <label class="form-check-label small" for="conflictSkip">
                                            <strong>Bỏ qua ngày đã có ca</strong> (An toàn, tránh trùng lịch)
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="conflict_mode" id="conflictOverwrite" value="overwrite">
                                        <label class="form-check-label small" for="conflictOverwrite">
                                            <strong>Ghi đè / Cập nhật khung giờ mới</strong>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- 2B. KHỐI THỜI GIAN: CHẾ ĐỘ 1 NGÀY CỤ THỂ (SINGLE) -->
                        <div id="singleDateSection" style="display: none;">
                            <div class="mb-3">
                                <label class="form-label fw-bold">Ngày làm việc cụ thể <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" name="work_date" id="singleWorkDate" value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>" onchange="updateLivePreview()">
                                <div class="form-text text-muted small mt-1">
                                    <i class="bi bi-calendar-event me-1"></i>Chọn ngày làm việc từ hôm nay trở đi.
                                </div>
                            </div>
                        </div>

                        <!-- 3. CHỌN LOẠI CA & KHUNG GIỜ -->
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Chọn loại ca mẫu nhanh</label>
                                <select class="form-select" name="shift_type" id="createShiftTypeSelect" onchange="handleShiftTypeChange()">
                                    <option value="morning">Ca sáng (08:00 - 14:00)</option>
                                    <option value="afternoon">Ca chiều (14:00 - 20:00)</option>
                                    <option value="full">Ca cả ngày (08:00 - 20:00)</option>
                                    <option value="custom">Tùy chỉnh khung giờ...</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Trạng thái ca trực</label>
                                <select class="form-select" name="status">
                                    <option value="1">Đi làm bình thường</option>
                                    <option value="0">Nghỉ phép / Đăng ký bận (Block time)</option>
                                </select>
                            </div>
                        </div>

                        <!-- Khung giờ tùy chỉnh -->
                        <div class="row g-2 mb-3" id="customTimeRow" style="display: none;">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Giờ bắt đầu</label>
                                <input type="time" class="form-control" name="start_time" id="createStartTime" value="08:00" onchange="updateLivePreview()">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Giờ kết thúc</label>
                                <input type="time" class="form-control" name="end_time" id="createEndTime" value="14:00" onchange="updateLivePreview()">
                            </div>
                        </div>

                        <!-- Ghi chú nội bộ -->
                        <div class="mb-3">
                            <label class="form-label fw-bold">Ghi chú ca trực / Nhiệm vụ nội bộ</label>
                            <input type="text" class="form-control" name="note" id="createShiftNote" placeholder="VD: Trực sảnh chính, phụ trách uốn nhuộm, ca làm việc tháng <?= date('m/Y') ?>...">
                        </div>

                        <!-- 4. LIVE PREVIEW DỰ KIẾN KẾT QUẢ -->
                        <div id="livePreviewBox" class="alert alert-primary py-2 px-3 mb-0 d-flex align-items-center border-0 shadow-sm">
                            <i class="bi bi-lightbulb-fill text-warning fs-4 me-2"></i>
                            <div class="small fw-semibold" id="previewText">
                                Đang tính toán dự kiến số ca trực...
                            </div>
                        </div>

                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-primary px-4 fw-bold">
                            <i class="bi bi-check-circle me-1"></i> Lưu & Phân Ca
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ==========================================
         MODAL XÓA CA TRỰC HÀNG LOẠT (THEO THÁNG / KHOẢNG NGÀY)
    =========================================== -->
    <div class="modal fade" id="batchDeleteShiftsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-trash3-fill me-1"></i> Xóa Ca Trực Hàng Loạt
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="staff.php">
                    <input type="hidden" name="action" value="delete_shifts_batch">
                    <div class="modal-body p-4">
                        <div class="alert alert-warning small mb-3">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i>
                            Thao tác này giúp bạn dọn dẹp hoặc hủy xếp lại lịch cho <strong>cả một tháng hoặc một khoảng ngày</strong> mà không cần bấm xóa từng dòng.
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Nhân viên cần xóa ca trực</label>
                            <select class="form-select" name="del_staff_id">
                                <option value="all">⭐ -- XÓA TẤT CẢ NHÂN VIÊN --</option>
                                <?php foreach ($all_staff_dropdown as $st): ?>
                                    <option value="<?= $st['id'] ?>">
                                        <?= htmlspecialchars($st['full_name']) ?> (<?= htmlspecialchars($st['position']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label fw-bold mb-0">Khoảng thời gian cần xóa</label>
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-outline-secondary btn-xs py-0" onclick="document.getElementById('delDateFrom').value='<?= date('Y-m-01') ?>'; document.getElementById('delDateTo').value='<?= date('Y-m-t') ?>'">Tháng Này</button>
                                    <button type="button" class="btn btn-outline-secondary btn-xs py-0" onclick="document.getElementById('delDateFrom').value='<?= date('Y-m-01', strtotime('+1 month')) ?>'; document.getElementById('delDateTo').value='<?= date('Y-m-t', strtotime('+1 month')) ?>'">Tháng Sau</button>
                                </div>
                            </div>
                            <div class="row g-2">
                                <div class="col-6">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-light">Từ</span>
                                        <input type="date" class="form-control" name="del_date_from" id="delDateFrom" value="<?= date('Y-m-01') ?>" required>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-light">Đến</span>
                                        <input type="date" class="form-control" name="del_date_to" id="delDateTo" value="<?= date('Y-m-t') ?>" required>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-danger fw-bold" onclick="return confirm('Bạn có chắc chắn muốn xóa toàn bộ các ca trực trong khoảng ngày đã chọn?')">
                            <i class="bi bi-trash3 me-1"></i> Xác Nhận Xóa Ca
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ==========================================
         MODAL CHỈNH SỬA / ĐỔI THỢ CA TRỰC (F4.4, F4.6)
    =========================================== -->
    <div class="modal fade" id="editShiftModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-pencil-square me-1"></i> Cập Nhật / Đổi Thợ Ca Trực #<span id="displayShiftId"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="staff.php">
                    <input type="hidden" name="action" value="update_shift">
                    <input type="hidden" name="id" id="editShiftId">
                    <div class="modal-body p-4">

                        <div class="mb-3">
                            <label class="form-label fw-bold">Nhân viên trực (Cho phép đổi ca cho thợ khác) <span class="text-danger">*</span></label>
                            <select class="form-select" name="staff_id" id="editShiftStaffId" required>
                                <?php foreach ($all_staff_dropdown as $st): ?>
                                    <option value="<?= $st['id'] ?>">
                                        <?= htmlspecialchars($st['full_name']) ?> (<?= htmlspecialchars($st['position']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Ngày làm việc <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" name="work_date" id="editShiftDate" required>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Giờ bắt đầu <span class="text-danger">*</span></label>
                                <input type="time" class="form-control" name="start_time" id="editShiftStart" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Giờ kết thúc <span class="text-danger">*</span></label>
                                <input type="time" class="form-control" name="end_time" id="editShiftEnd" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Trạng thái ca trực</label>
                            <select class="form-select" name="status" id="editShiftStatus">
                                <option value="1">Đi làm bình thường</option>
                                <option value="0">Nghỉ phép / Đăng ký bận (Block time)</option>
                            </select>
                        </div>

                        <div class="mb-2">
                            <label class="form-label fw-bold">Ghi chú ca trực</label>
                            <input type="text" class="form-control" name="note" id="editShiftNote">
                        </div>

                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-lg me-1"></i> Lưu Cập Nhật
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- JavaScript xử lý Modal -->
    <script>
        // Modal Sửa Nhân viên
        document.querySelectorAll('.edit-staff-btn').forEach(button => {
            button.addEventListener('click', function() {
                document.getElementById('editStaffId').value = this.dataset.id;
                document.getElementById('editStaffName').value = this.dataset.name;
                document.getElementById('editStaffPhone').value = this.dataset.phone;
                document.getElementById('editStaffEmail').value = this.dataset.email;
                document.getElementById('editStaffPosition').value = this.dataset.position;
                document.getElementById('editStaffExperience').value = this.dataset.experience;
                document.getElementById('editStaffStatus').checked = (this.dataset.status === '1');

                const currentUname = this.dataset.username || '';
                const uInput = document.getElementById('editStaffUsername');
                const pInput = document.getElementById('editStaffPassword');
                const pLabel = document.getElementById('editStaffPasswordLabel');
                const hintEl = document.getElementById('editStaffAccountHint');

                if (uInput && pInput) {
                    uInput.value = currentUname;
                    pInput.value = '';
                    if (currentUname !== '') {
                        pLabel.innerHTML = 'Đổi mật khẩu mới <small class="text-muted fw-normal">(Tùy chọn)</small>';
                        pInput.placeholder = 'Để trống nếu giữ nguyên mật khẩu hiện tại';
                        hintEl.innerHTML = '<i class="bi bi-check-circle-fill text-success me-1"></i>Nhân viên này đã có tài khoản <strong>@' + currentUname + '</strong>. Chỉ nhập ô mật khẩu nếu muốn đổi mật khẩu mới.';
                    } else {
                        pLabel.innerHTML = 'Mật khẩu khởi tạo <span class="text-danger">*</span>';
                        pInput.placeholder = 'VD: 123 hoặc 123456';
                        hintEl.innerHTML = '<i class="bi bi-exclamation-triangle-fill text-warning me-1"></i>Nhân viên này <strong>chưa có tài khoản</strong>. Hãy nhập Username & Mật khẩu để cấp tài khoản Cổng Thợ ngay!';
                    }
                }

                const editModal = new bootstrap.Modal(document.getElementById('editStaffModal'));
                editModal.show();
            });
        });

        // =========================================================================
        // JAVASCRIPT XẾP CA TRỰC HÀNG LOẠT (F4.4)
        // =========================================================================
        function setShiftMode(mode) {
            const modeInput = document.getElementById('scheduleModeInput');
            const batchTab = document.getElementById('modeBatchTab');
            const singleTab = document.getElementById('modeSingleTab');
            const batchSection = document.getElementById('batchDateSection');
            const singleSection = document.getElementById('singleDateSection');
            const singleDateInput = document.getElementById('singleWorkDate');

            modeInput.value = mode;

            if (mode === 'batch') {
                batchTab.className = 'nav-link active fw-bold py-2';
                singleTab.className = 'nav-link fw-semibold text-secondary py-2';
                batchSection.style.display = 'block';
                singleSection.style.display = 'none';
                if (singleDateInput) singleDateInput.removeAttribute('required');
            } else {
                singleTab.className = 'nav-link active fw-bold py-2';
                batchTab.className = 'nav-link fw-semibold text-secondary py-2';
                batchSection.style.display = 'none';
                singleSection.style.display = 'block';
                if (singleDateInput) singleDateInput.setAttribute('required', 'required');
            }

            updateLivePreview();
        }

        function setQuickDateRange(preset) {
            const now = new Date();
            const fromInput = document.getElementById('dateFromInput');
            const toInput = document.getElementById('dateToInput');

            function formatDate(d) {
                const year = d.getFullYear();
                const month = String(d.getMonth() + 1).padStart(2, '0');
                const day = String(d.getDate()).padStart(2, '0');
                return `${year}-${month}-${day}`;
            }

            if (preset === 'this_month') {
                const lastDay = new Date(now.getFullYear(), now.getMonth() + 1, 0);
                // Bắt đầu từ ngày hôm nay để không tạo ca trực vào các ngày đã qua trong quá khứ
                fromInput.value = formatDate(now);
                toInput.value = formatDate(lastDay);
            } else if (preset === 'next_month') {
                const firstDay = new Date(now.getFullYear(), now.getMonth() + 1, 1);
                const lastDay = new Date(now.getFullYear(), now.getMonth() + 2, 0);
                fromInput.value = formatDate(firstDay);
                toInput.value = formatDate(lastDay);
            } else if (preset === 'next_7_days') {
                const next7 = new Date();
                next7.setDate(now.getDate() + 7);
                fromInput.value = formatDate(now);
                toInput.value = formatDate(next7);
            } else if (preset === 'next_30_days') {
                const next30 = new Date();
                next30.setDate(now.getDate() + 30);
                fromInput.value = formatDate(now);
                toInput.value = formatDate(next30);
            }

            updateLivePreview();
        }

        function setWeekdaysPreset(preset) {
            const cbs = document.querySelectorAll('.weekday-cb');
            cbs.forEach(cb => {
                const val = parseInt(cb.value, 10);
                if (preset === 'all') {
                    cb.checked = true;
                } else if (preset === 'workdays') {
                    cb.checked = (val >= 1 && val <= 6); // T2 - T7
                } else if (preset === 'weekend') {
                    cb.checked = (val === 6 || val === 7); // T7, CN
                }
            });
            updateLivePreview();
        }

        function toggleApplyAllStaff(switchElem) {
            const selectElem = document.getElementById('createStaffSelect');
            if (switchElem.checked) {
                selectElem.value = 'all';
                selectElem.setAttribute('disabled', 'disabled');
            } else {
                selectElem.removeAttribute('disabled');
                if (selectElem.value === 'all') {
                    selectElem.value = '';
                }
            }
            updateLivePreview();
        }

        // Đảm bảo khi submit form thì select không bị disabled để gửi dữ liệu
        const createShiftForm = document.getElementById('createShiftForm');
        if (createShiftForm) {
            createShiftForm.addEventListener('submit', function() {
                const selectElem = document.getElementById('createStaffSelect');
                if (selectElem && selectElem.disabled) {
                    selectElem.disabled = false;
                }
            });
        }

        function handleShiftTypeChange() {
            const shiftType = document.getElementById('createShiftTypeSelect').value;
            const customTimeRow = document.getElementById('customTimeRow');
            if (shiftType === 'custom') {
                customTimeRow.style.display = 'flex';
            } else {
                customTimeRow.style.display = 'none';
            }
            updateLivePreview();
        }

        function updateLivePreview() {
            const previewText = document.getElementById('previewText');
            if (!previewText) return;

            const mode = document.getElementById('scheduleModeInput').value;
            const shiftType = document.getElementById('createShiftTypeSelect').value;
            const applyAll = document.getElementById('applyAllStaffSwitch')?.checked;
            const staffSelect = document.getElementById('createStaffSelect');

            let shiftName = 'Ca sáng (08:00 - 14:00)';
            if (shiftType === 'afternoon') shiftName = 'Ca chiều (14:00 - 20:00)';
            else if (shiftType === 'full') shiftName = 'Ca cả ngày (08:00 - 20:00)';
            else if (shiftType === 'custom') {
                const s = document.getElementById('createStartTime').value || '08:00';
                const e = document.getElementById('createEndTime').value || '14:00';
                shiftName = `Khung giờ ${s} - ${e}`;
            }

            let staffLabel = 'nhân viên được chọn';
            if (applyAll || staffSelect.value === 'all') {
                staffLabel = 'TẤT CẢ nhân viên đang hoạt động';
            } else if (staffSelect.selectedIndex > 0) {
                staffLabel = staffSelect.options[staffSelect.selectedIndex].text.split('(')[0].trim();
            }

            if (mode === 'single') {
                const singleDate = document.getElementById('singleWorkDate').value;
                const dFormatted = singleDate ? singleDate.split('-').reverse().join('/') : 'chưa chọn ngày';
                previewText.innerHTML = `✨ Dự kiến: Xếp <strong>1 ca trực</strong> (${shiftName}) cho <strong>${staffLabel}</strong> vào ngày <strong>${dFormatted}</strong>.`;
                return;
            }

            // Chế độ Batch (Cả tháng / Khoảng ngày)
            const dateFromStr = document.getElementById('dateFromInput').value;
            const dateToStr = document.getElementById('dateToInput').value;

            if (!dateFromStr || !dateToStr) {
                previewText.innerHTML = `Vui lòng chọn khoảng thời gian hợp lệ để tính toán số ca trực.`;
                return;
            }

            const dFrom = new Date(dateFromStr);
            const dTo = new Date(dateToStr);

            if (dFrom > dTo) {
                previewText.innerHTML = `<span class="text-danger">Ngày bắt đầu không được lớn hơn ngày kết thúc!</span>`;
                return;
            }

            // Lấy các thứ được chọn
            const selectedWeekdays = [];
            document.querySelectorAll('.weekday-cb:checked').forEach(cb => {
                selectedWeekdays.push(parseInt(cb.value, 10));
            });

            if (selectedWeekdays.length === 0) {
                previewText.innerHTML = `<span class="text-danger">Vui lòng chọn ít nhất 1 thứ trong tuần để lặp lại ca trực!</span>`;
                return;
            }

            // Duyệt đếm số ngày phù hợp và loại trừ ngày quá khứ
            let matchDays = 0;
            let pastDaysCount = 0;
            const todayMidnight = new Date();
            todayMidnight.setHours(0, 0, 0, 0);

            const cur = new Date(dFrom);
            while (cur <= dTo) {
                const checkDate = new Date(cur);
                checkDate.setHours(0, 0, 0, 0);

                if (checkDate < todayMidnight) {
                    pastDaysCount++;
                } else {
                    let isoDow = cur.getDay() === 0 ? 7 : cur.getDay();
                    if (selectedWeekdays.includes(isoDow)) {
                        matchDays++;
                    }
                }
                cur.setDate(cur.getDate() + 1);
            }

            const fromFormatted = dateFromStr.split('-').reverse().join('/');
            const toFormatted = dateToStr.split('-').reverse().join('/');
            const pastNote = pastDaysCount > 0 ? ` <span class="badge bg-secondary-subtle text-secondary border fw-normal ms-1">(Đã bỏ qua ${pastDaysCount} ngày quá khứ)</span>` : '';

            if (applyAll || staffSelect.value === 'all') {
                previewText.innerHTML = `✨ Dự kiến: Xếp <strong>${matchDays} ngày trực / nhân viên</strong> (${shiftName}) cho <strong>${staffLabel}</strong> từ <strong>${fromFormatted}</strong> đến <strong>${toFormatted}</strong>.${pastNote}`;
            } else {
                previewText.innerHTML = `✨ Dự kiến: Xếp <strong>${matchDays} ca trực</strong> (${shiftName}) cho <strong>${staffLabel}</strong> từ <strong>${fromFormatted}</strong> đến <strong>${toFormatted}</strong>.${pastNote}`;
            }
        }

        // Khởi tạo preview khi mở modal hoặc trang tải xong
        document.addEventListener('DOMContentLoaded', function() {
            updateLivePreview();
        });

        // Toggle giờ tùy chỉnh khi thêm ca
        const shiftTypeSelect = document.getElementById('createShiftTypeSelect');
        const customTimeRow = document.getElementById('customTimeRow');
        if (shiftTypeSelect && customTimeRow) {
            shiftTypeSelect.addEventListener('change', function() {
                if (this.value === 'custom') {
                    customTimeRow.style.display = 'flex';
                } else {
                    customTimeRow.style.display = 'none';
                }
            });
        }

        // Modal Sửa Ca Trực / Đổi Thợ
        document.querySelectorAll('.edit-shift-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const shiftId = this.dataset.id;
                document.getElementById('editShiftId').value = shiftId;
                document.getElementById('displayShiftId').textContent = shiftId;
                document.getElementById('editShiftStaffId').value = this.dataset.staff;
                document.getElementById('editShiftDate').value = this.dataset.date;
                document.getElementById('editShiftStart').value = this.dataset.start;
                document.getElementById('editShiftEnd').value = this.dataset.end;
                document.getElementById('editShiftStatus').value = this.dataset.status;
                document.getElementById('editShiftNote').value = this.dataset.note;

                const editShiftModal = new bootstrap.Modal(document.getElementById('editShiftModal'));
                editShiftModal.show();
            });
        });

        // Bật tắt khu vực tạo tài khoản cho nhân viên
        function toggleStaffAccountFields(switchElem) {
            const fields = document.getElementById('staffAccountFields');
            const u = document.getElementById('staffAccountUsername');
            const p = document.getElementById('staffAccountPassword');
            if (fields) {
                fields.style.display = switchElem.checked ? 'block' : 'none';
                if (switchElem.checked) {
                    u.setAttribute('required', 'required');
                    p.setAttribute('required', 'required');
                    u.focus();
                } else {
                    u.removeAttribute('required');
                    p.removeAttribute('required');
                }
            }
        }
    </script>

    <!-- Chuông & Thông báo thời gian thực (M6 - F6.5) -->
    <script src="../js/realtime_notifications.js"></script>

</body>

</html>