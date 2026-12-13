<?php
$role = $_SESSION['user']['role'] ?? 'Citizen';
$links = [
    'Citizen' => [
        ['house', 'Dashboard', '/dashboard/index.php'],
        ['plus-circle', 'Report Emergency', '/reports/create.php'],
        ['clock-history', 'My Reports', '/reports/list.php'],
    ],
    'Coordinator' => [
        ['house', 'Dashboard', '/dashboard/index.php'],
        ['list-check', 'Reports', '/reports/list.php'],
        ['map', 'Disaster Map', '/map/index.php'],
        ['people', 'Rescue Teams', '/teams/index.php'],
        ['box-seam', 'Resources', '/resources/index.php'],
    ],
    'Rescue Team' => [
        ['house', 'Dashboard', '/rescue-team/dashboard.php'],
        ['clipboard-check', 'Assignments', '/rescue-team/assignments.php'],
    ],
    'Admin' => [
        ['house', 'Dashboard', '/admin/dashboard.php'],
        ['people', 'Users', '/admin/users.php'],
        ['exclamation-diamond', 'Reports', '/admin/reports.php'],
        ['shield', 'Teams', '/admin/teams.php'],
        ['box-seam', 'Resources', '/admin/resources.php'],
    ],
];
$roleLinks = $links[$role] ?? $links['Citizen'];
?>
<aside class="app-sidebar">
    <div class="sidebar-brand">
        <span class="brand-mark"><i class="bi bi-shield-plus-fill"></i></span>
        <span>RescueMind</span>
    </div>
    <nav class="sidebar-nav" aria-label="Dashboard navigation">
        <?php foreach ($roleLinks as [$icon, $label, $path]): ?>
            <a href="<?= $baseUrl . esc($path) ?>"><i class="bi bi-<?= esc($icon) ?>"></i><span><?= esc($label) ?></span></a>
        <?php endforeach; ?>
    </nav>
    <a class="sidebar-logout" href="<?= $baseUrl ?>/logout.php"><i class="bi bi-box-arrow-right"></i><span>Logout</span></a>
</aside>
