/* =========================================
   WEBSITE SALON & SPA
   JAVASCRIPT CHÍNH THỨC
========================================= */

function initSalonSpa() {
    // 1. HIỂN THỊ NĂM HIỆN TẠI (Footer)
    const currentYears = document.querySelectorAll("#currentYear");
    currentYears.forEach(function (element) {
        element.textContent = new Date().getFullYear();
    });

    // 2. HIỂN THỊ NGÀY HIỆN TẠI (Thứ, ngày/tháng/năm)
    const currentDate = document.getElementById("currentDate");
    if (currentDate) {
        const now = new Date();
        const dateStr = now.toLocaleDateString("vi-VN", {
            weekday: "long",
            day: "2-digit",
            month: "2-digit",
            year: "numeric"
        });
        currentDate.textContent = dateStr;
    }

    // 3. HIỂN THỊ GIỜ HIỆN TẠI (Đồng hồ nhảy từng giây)
    const currentTime = document.getElementById("currentTime");
    function updateClock() {
        if (currentTime) {
            const now = new Date();
            const timeStr = now.toLocaleTimeString("vi-VN", {
                hour: "2-digit",
                minute: "2-digit",
                second: "2-digit"
            });
            currentTime.textContent = timeStr;
        }
    }
    updateClock();
    setInterval(updateClock, 1000);
}

// Chạy ngay lập tức cả khi DOMContentLoaded đã kích hoạt
if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", initSalonSpa);
} else {
    initSalonSpa();
}