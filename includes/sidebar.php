<?php
declare(strict_types=1);

$navItems = [
    'Overview' => [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'bi-grid-1x2', 'href' => url('admin/dashboard.php')],
    ],
    'Content' => [
        ['key' => 'channels', 'label' => 'Channels', 'icon' => 'bi-tv', 'href' => url('admin/channels.php')],
        ['key' => 'add-channel', 'label' => 'Add Channel', 'icon' => 'bi-plus-circle', 'href' => url('admin/add-channel.php')],
        ['key' => 'categories', 'label' => 'Categories', 'icon' => 'bi-folder2-open', 'href' => url('admin/categories.php')],
    ],
    'Streaming & API' => [
        ['key' => 'preview', 'label' => 'Live Preview', 'icon' => 'bi-play-btn', 'href' => url('admin/preview.php')],
        ['key' => 'stream-checker', 'label' => 'Stream Checker', 'icon' => 'bi-activity', 'href' => url('admin/stream-checker.php')],
        ['key' => 'playlists', 'label' => 'Playlists & API', 'icon' => 'bi-file-earmark-code', 'href' => url('admin/playlists.php')],
    ],
    'System' => [
        ['key' => 'settings', 'label' => 'Settings', 'icon' => 'bi-sliders', 'href' => url('admin/settings.php')],
        ['key' => 'backup', 'label' => 'Backup & Restore', 'icon' => 'bi-database-down', 'href' => url('admin/backup.php')],
    ],
];

$renderSidebarContent = function () use ($navItems, $activeNav, $appName): void {
?>
    <div class="sidebar-brand d-flex align-items-center gap-2">
        <span class="sidebar-brand-icon"><i class="bi bi-broadcast-pin"></i></span>
        <div class="min-w-0">
            <div class="fw-semibold text-light text-truncate small"><?= e($appName) ?></div>
            <div class="text-secondary" style="font-size: 0.72rem;">IPTV Control Panel</div>
        </div>
    </div>

    <nav class="sidebar-nav flex-grow-1 pb-3">
        <?php foreach ($navItems as $section => $items): ?>
            <div class="sidebar-section-label"><?= e($section) ?></div>
            <ul class="nav flex-column">
                <?php foreach ($items as $item): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $activeNav === $item['key'] ? 'active' : '' ?>" href="<?= e($item['href']) ?>">
                            <i class="bi <?= e($item['icon']) ?>"></i>
                            <span><?= e($item['label']) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endforeach; ?>
    </nav>

    <div class="p-3 border-top border-secondary-subtle small text-secondary d-flex justify-content-between align-items-center">
        <span>v<?= e(APP_VERSION) ?></span>
        <span class="badge badge-soft-primary">PHP <?= e(PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION) ?></span>
    </div>
<?php
};
?>

<!-- Desktop Sidebar -->
<aside class="app-sidebar d-none d-lg-flex">
    <?php $renderSidebarContent(); ?>
</aside>

<!-- Mobile Offcanvas Sidebar -->
<div class="offcanvas offcanvas-start app-offcanvas d-lg-none" tabindex="-1" id="mobileSidebar" aria-labelledby="mobileSidebarLabel">
    <div class="offcanvas-header py-2 px-3 border-bottom border-secondary-subtle">
        <span class="fw-semibold small" id="mobileSidebarLabel"><?= e($appName) ?></span>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body p-0 d-flex flex-column">
        <?php $renderSidebarContent(); ?>
    </div>
</div>
