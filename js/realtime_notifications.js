/**
 * MÔ-ĐUN M6 - F6.5: HỆ THỐNG THÔNG BÁO THỜI GIAN THỰC & CHUÔNG BÁO (NOTIFICATION ENGINE)
 * Sử dụng Web Audio API để phát âm thanh chuông "Ding-Dong" thời gian thực không phụ thuộc file ngoài
 */

(function () {
    let lastAppointmentId = 0;
    let pollInterval = null;

    // 1. Bộ phát âm thanh chuông Web Audio API (Crystal Ding-Dong Chime)
    function playNotificationSound() {
        try {
            const AudioContext = window.AudioContext || window.webkitAudioContext;
            if (!AudioContext) return;
            const ctx = new AudioContext();

            // Tone 1: Tần số 587.33 Hz (Nốt D5 - Ding)
            const osc1 = ctx.createOscillator();
            const gain1 = ctx.createGain();
            osc1.type = 'sine';
            osc1.frequency.setValueAtTime(587.33, ctx.currentTime);
            gain1.gain.setValueAtTime(0.25, ctx.currentTime);
            gain1.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.5);
            osc1.connect(gain1);
            gain1.connect(ctx.destination);
            osc1.start(ctx.currentTime);
            osc1.stop(ctx.currentTime + 0.5);

            // Tone 2: Tần số 880.00 Hz (Nốt A5 - Dong ngân vang)
            const osc2 = ctx.createOscillator();
            const gain2 = ctx.createGain();
            osc2.type = 'sine';
            osc2.frequency.setValueAtTime(880, ctx.currentTime + 0.12);
            gain2.gain.setValueAtTime(0.3, ctx.currentTime + 0.12);
            gain2.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.8);
            osc2.connect(gain2);
            gain2.connect(ctx.destination);
            osc2.start(ctx.currentTime + 0.12);
            osc2.stop(ctx.currentTime + 0.8);
        } catch (err) {
            console.warn("Chưa tương tác trang hoặc trình duyệt chặn âm thanh:", err);
        }
    }

    // 2. Tạo Toast Container trên màn hình nếu chưa có
    function ensureToastContainer() {
        let container = document.getElementById('notifToastContainer');
        if (!container) {
            container = document.createElement('div');
            container.id = 'notifToastContainer';
            container.className = 'toast-container position-fixed top-0 end-0 p-3';
            container.style.zIndex = '9999';
            document.body.appendChild(container);
        }
        return container;
    }

    // 3. Hiển thị Popup Toast nổi trên màn hình
    function showAppointmentToast(item) {
        const container = ensureToastContainer();
        const toastId = 'toast_' + Date.now() + '_' + Math.random().toString(36).substr(2, 5);

        const toastEl = document.createElement('div');
        toastEl.className = 'toast show border-0 shadow-lg mb-2';
        toastEl.setAttribute('role', 'alert');
        toastEl.setAttribute('aria-live', 'assertive');
        toastEl.setAttribute('aria-atomic', 'true');
        toastEl.id = toastId;

        toastEl.innerHTML = `
            <div class="toast-header bg-primary text-white border-0 py-2">
                <i class="bi bi-bell-fill me-2 fs-6"></i>
                <strong class="me-auto">LỊCH HẸN MỚI #${item.id}</strong>
                <small class="text-white-50">Vừa xong</small>
                <button type="button" class="btn-close btn-close-white ms-2" data-bs-dismiss="toast"></button>
            </div>
            <div class="toast-body bg-white p-3">
                <div class="fw-bold text-dark fs-6">${escapeHtml(item.customer_name)}</div>
                <div class="small text-muted mb-2">
                    <i class="bi bi-telephone text-primary me-1"></i>${escapeHtml(item.customer_phone)}
                </div>
                <div class="p-2 bg-light rounded small mb-2 border-start border-3 border-primary">
                    <div><strong>Dịch vụ:</strong> ${escapeHtml(item.service_names || 'Dịch vụ Salon')}</div>
                    <div><strong>Giờ hẹn:</strong> <span class="badge bg-primary">${escapeHtml(item.appointment_time.substr(0, 5))} ngày ${escapeHtml(item.appointment_date)}</span></div>
                    ${item.staff_name ? `<div><strong>Chuyên viên:</strong> ${escapeHtml(item.staff_name)}</div>` : ''}
                </div>
                <div class="text-end">
                    <a href="index.php" class="btn btn-sm btn-outline-primary py-1 px-3">
                        <i class="bi bi-eye me-1"></i> Xem chi tiết
                    </a>
                </div>
            </div>
        `;

        container.appendChild(toastEl);

        // Tự động đóng toast sau 8 giây
        setTimeout(() => {
            if (toastEl && toastEl.parentNode) {
                toastEl.classList.remove('show');
                setTimeout(() => toastEl.remove(), 400);
            }
        }, 8000);

        // Thêm sự kiện đóng nút X
        const closeBtn = toastEl.querySelector('.btn-close');
        if (closeBtn) {
            closeBtn.addEventListener('click', () => toastEl.remove());
        }
    }

    // 4. Cập nhật Badge chuông trên Navbar
    function updateNavbarBadge(unreadCount) {
        const badge = document.getElementById('navbarNotifBadge');
        if (badge) {
            if (unreadCount > 0) {
                badge.textContent = unreadCount > 99 ? '99+' : unreadCount;
                badge.style.display = 'inline-block';
            } else {
                badge.style.display = 'none';
            }
        }
    }

    function escapeHtml(text) {
        if (!text) return '';
        return String(text).replace(/[&<>"']/g, function (m) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
        });
    }

    // 5. Hàm Polling kiểm tra lịch mới
    function pollNotifications() {
        const url = `api_notifications.php?last_id=${lastAppointmentId}&t=${Date.now()}`;
        fetch(url)
            .then(res => res.json())
            .then(data => {
                if (data.status === 'init') {
                    lastAppointmentId = data.latest_id;
                    updateNavbarBadge(data.unread_count);
                    return;
                }

                if (data.status === 'ok') {
                    if (data.latest_id > lastAppointmentId) {
                        lastAppointmentId = data.latest_id;
                    }

                    updateNavbarBadge(data.unread_count);

                    if (data.has_new && Array.isArray(data.new_items) && data.new_items.length > 0) {
                        // Phát chuông báo thời gian thực (F6.5)
                        playNotificationSound();

                        // Hiển thị từng Toast thông báo
                        data.new_items.forEach(item => {
                            showAppointmentToast(item);
                        });
                    }
                }
            })
            .catch(err => {
                // Im lặng khi mạng chập chờn để không làm phiền người dùng
                console.debug("Polling notification check:", err);
            });
    }

    // 6. Khởi động hệ thống khi tải trang xong
    document.addEventListener('DOMContentLoaded', function () {
        // Lần đầu khởi tạo lấy mốc last_id
        pollNotifications();

        // Định kỳ kiểm tra mỗi 6 giây
        pollInterval = setInterval(pollNotifications, 6000);

        // Gắn nút thử chuông nếu có
        const testBtn = document.getElementById('testChimeBtn');
        if (testBtn) {
            testBtn.addEventListener('click', function (e) {
                e.preventDefault();
                playNotificationSound();
                showAppointmentToast({
                    id: 999,
                    customer_name: 'Khách hàng thử nghiệm',
                    customer_phone: '0901234567',
                    service_names: 'Cắt tóc nam & Gội đầu dưỡng sinh',
                    appointment_date: new Date().toLocaleDateString('vi-VN'),
                    appointment_time: '14:30:00',
                    staff_name: 'Minh Nguyễn'
                });
            });
        }
    });

    // Xuất hàm ra window để có thể gọi thủ công khi cần
    window.RealtimeNotifier = {
        playChime: playNotificationSound,
        testToast: function () {
            playNotificationSound();
            showAppointmentToast({
                id: 100,
                customer_name: 'Trần Trọng Khoa',
                customer_phone: '0918964812',
                service_names: 'Chăm sóc da & Trị liệu Spa',
                appointment_date: new Date().toLocaleDateString('vi-VN'),
                appointment_time: '15:00:00'
            });
        }
    };
})();
