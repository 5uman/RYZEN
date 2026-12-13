<?php
$role = $_SESSION['user']['role'] ?? 'Citizen';
$links = [
    'Citizen' => [
        ['house', 'Dashboard', '/dashboard/index.php'],
        ['plus-circle', 'Report Emergency', '/reports/create.php'],
        ['clock-history', 'My Reports', '/reports/list.php'],
    ],
    'Coordinator' => [
        ['house', 'Command Centre', '/dashboard/command-center.php'],
        ['list-check', 'Reports', '/reports/list.php'],
        ['box-seam', 'Resource Allocation', '/resources/allocate.php'],
        ['signpost-split', 'Rescue Routes', '/map/routes.php'],
        ['people', 'Rescue Teams', '/teams/index.php'],
    ],
    'Rescue Team' => [
        ['house', 'Dashboard', '/rescue-team/dashboard.php'],
        ['clipboard-check', 'Assignments', '/rescue-team/assignments.php'],
    ],
    'Admin' => [
        ['house', 'Dashboard', '/admin/dashboard.php'],
        ['broadcast-pin', 'Command Centre', '/dashboard/command-center.php'],
        ['people', 'Users', '/admin/users.php'],
        ['exclamation-diamond', 'Reports', '/admin/reports.php'],
        ['shield', 'Teams', '/admin/teams.php'],
        ['box-seam', 'Resources', '/admin/resources.php'],
        ['diagram-3', 'Resource Allocation', '/resources/allocate.php'],
        ['signpost-split', 'Rescue Routes', '/map/routes.php'],
    ],
];
$roleLinks = $links[$role] ?? $links['Citizen'];
?>
<aside class="app-sidebar">
    <div class="sidebar-brand">
        <img class="brand-emblem" src="<?= $baseUrl ?>/assets/images/rescuemind-emblem.jpeg" alt="">
        <span>RescueMind</span>
    </div>
    <nav class="sidebar-nav" aria-label="Dashboard navigation">
        <?php foreach ($roleLinks as [$icon, $label, $path]): ?>
            <a href="<?= $baseUrl . esc($path) ?>"><i class="bi bi-<?= esc($icon) ?>"></i><span><?= esc($label) ?></span></a>
        <?php endforeach; ?>
    </nav>
    <a class="sidebar-logout" href="<?= $baseUrl ?>/logout.php"><i class="bi bi-box-arrow-right"></i><span>Logout</span></a>
</aside>
