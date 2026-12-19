<?php
$staff_page = basename($_SERVER['SCRIPT_NAME']);
$staff_menu = [
    ['index.php', 'calendar-check', 'Lịch hẹn của tôi'],
    ['shifts.php', 'clock-history', 'Ca trực của tôi'],
    ['reviews.php', 'star', 'Đánh giá của khách'],
    ['analytics.php', 'graph-up-arrow', 'Năng suất cá nhân'],
    ['services.php', 'scissors', 'Bảng dịch vụ & giá'],
];
?>
<button class="admin-menu-toggle" id="staffMenuToggle" type="button" aria-controls="staffSidebar" aria-expanded="false" title="Mở menu chuyên viên">
    <i class="bi bi-list" aria-hidden="true"></i>
    <span class="visually-hidden">Mở menu chuyên viên</span>
</button>

<div class="admin-sidebar-backdrop" id="staffSidebarBackdrop" aria-hidden="true"></div>

<aside class="admin-sidebar" id="staffSidebar" aria-label="Menu chuyên viên">
    <a class="admin-sidebar-brand" href="index.php">
        <span class="brand-icon">💈</span>
        <span class="brand-text">
            <strong><?= htmlspecialchars($cfg_salon_name ?? get_salon_name($pdo)) ?></strong>
            <small style="color: #f59e0b; font-weight: 700; letter-spacing: 0.5px;">CHUYÊN VIÊN</small>
        </span>
    </a>

    <nav class="admin-sidebar-nav">
        <?php foreach ($staff_menu as [$href, $icon, $label]): ?>
            <a class="admin-sidebar-link <?= $staff_page === $href ? 'active' : '' ?>" href="<?= $href ?>" title="<?= htmlspecialchars($label) ?>">
                <i class="bi bi-<?= $icon ?>"></i>
                <span><?= htmlspecialchars($label) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <a class="admin-sidebar-website" href="../index.php" target="_blank" title="Xem website">
        <i class="bi bi-box-arrow-up-right"></i>
        <span>Xem website</span>
    </a>
</aside>

<script>
(function () {
    const body = document.body;
    const toggle = document.getElementById('staffMenuToggle');
    const sidebar = document.getElementById('staffSidebar');
    const backdrop = document.getElementById('staffSidebarBackdrop');
    if (!toggle || !sidebar || !backdrop) return;

    const savedState = sessionStorage.getItem('staffSidebarOpen');
    const shouldOpen = savedState !== null ? savedState === '1' : true;

    function setOpen(open) {
        body.classList.toggle('sidebar-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggle.title = open ? 'Đóng menu' : 'Mở menu';
        toggle.innerHTML = '<i class="bi bi-' + (open ? 'x-lg' : 'list') + '" aria-hidden="true"></i><span class="visually-hidden">' + (open ? 'Đóng menu' : 'Mở menu') + '</span>';
        sessionStorage.setItem('staffSidebarOpen', open ? '1' : '0');
    }

    toggle.addEventListener('click', function () {
        setOpen(!body.classList.contains('sidebar-open'));
    });
    backdrop.addEventListener('click', function () {
        setOpen(false);
    });

    setOpen(shouldOpen);
})();
</script>
