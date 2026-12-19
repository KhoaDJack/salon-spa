<?php
$admin_page = basename($_SERVER['SCRIPT_NAME']);
$admin_menu = [
    ['index.php', 'calendar-check', 'Quản lý lịch hẹn'],
    ['services.php', 'scissors', 'Quản lý dịch vụ'],
    ['staff.php', 'people', 'Nhân sự & ca trực'],
    ['customers.php', 'person-lines-fill', 'Khách hàng & CRM'],
    ['reviews.php', 'star', 'Đánh giá'],
    ['analytics.php', 'graph-up-arrow', 'Thống kê'],
    ['users.php', 'shield-check', 'Tài khoản & RBAC'],
    ['settings.php', 'gear-fill', 'Cấu hình hệ thống'],
];
?>
<button class="admin-menu-toggle" id="adminMenuToggle" type="button" aria-controls="adminSidebar" aria-expanded="false" title="Mở menu quản trị">
    <i class="bi bi-list" aria-hidden="true"></i>
    <span class="visually-hidden">Mở menu quản trị</span>
</button>

<div class="admin-sidebar-backdrop" id="adminSidebarBackdrop" aria-hidden="true"></div>

<aside class="admin-sidebar" id="adminSidebar" aria-label="Menu quản trị">
    <a class="admin-sidebar-brand" href="index.php">
        <span class="brand-icon">💈</span>
        <span class="brand-text">
            <strong><?= htmlspecialchars($cfg_salon_name ?? get_salon_name($pdo)) ?></strong>
            <small>QUẢN TRỊ</small>
        </span>
    </a>

    <nav class="admin-sidebar-nav">
        <?php foreach ($admin_menu as [$href, $icon, $label]): ?>
            <a class="admin-sidebar-link <?= $admin_page === $href ? 'active' : '' ?>" href="<?= $href ?>" title="<?= htmlspecialchars($label) ?>">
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
    const toggle = document.getElementById('adminMenuToggle');
    const sidebar = document.getElementById('adminSidebar');
    const backdrop = document.getElementById('adminSidebarBackdrop');
    if (!toggle || !sidebar || !backdrop) return;

    const savedState = sessionStorage.getItem('adminSidebarOpen');
    const shouldOpen = savedState !== null && savedState === '1';

    function setOpen(open) {
        body.classList.toggle('sidebar-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggle.title = open ? 'Đóng menu quản trị' : 'Mở menu quản trị';
        toggle.innerHTML = '<i class="bi bi-' + (open ? 'x-lg' : 'list') + '" aria-hidden="true"></i><span class="visually-hidden">' + (open ? 'Đóng menu quản trị' : 'Mở menu quản trị') + '</span>';
        sessionStorage.setItem('adminSidebarOpen', open ? '1' : '0');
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
