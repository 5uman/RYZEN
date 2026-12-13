<?php
require_once __DIR__ . '/auth.php';
$baseUrl = '/rescuemind';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#16744b">
    <title><?= esc($pageTitle ?? 'RescueMind') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= $baseUrl ?>/assets/css/style.css">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-light bg-white sticky-top border-bottom">
    <div class="container">
        <a class="navbar-brand brand" href="<?= $baseUrl ?>/index.php" aria-label="RescueMind home">
            <img class="brand-emblem" src="<?= $baseUrl ?>/assets/images/rescuemind-emblem.jpeg" alt="">
            <span>Rescue<span>Mind</span></span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavigation" aria-controls="mainNavigation" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNavigation">
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <li class="nav-item"><a class="nav-link" href="<?= $baseUrl ?>/index.php">Home</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= $baseUrl ?>/volunteers/register.php">Offer Help</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= $baseUrl ?>/missing-persons/index.php">Missing Persons</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= $baseUrl ?>/help/nearby.php">Find Nearby Help</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= $baseUrl ?>/index.php#about">About</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= $baseUrl ?>/index.php#features">Features</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= $baseUrl ?>/index.php#contact">Contact</a></li>
                <?php if (isLoggedIn()): ?>
                    <li class="nav-item ms-lg-2">
                        <a class="btn btn-outline-success btn-sm" href="<?= $baseUrl ?>/dashboard/index.php">Dashboard</a>
                    </li>
                    <li class="nav-item ms-lg-2"><a class="nav-link" href="<?= $baseUrl ?>/logout.php">Logout</a></li>
                <?php else: ?>
                    <li class="nav-item ms-lg-2"><a class="nav-link" href="<?= $baseUrl ?>/login.php">Login</a></li>
                    <li class="nav-item"><a class="btn btn-success btn-sm px-3" href="<?= $baseUrl ?>/register.php">Register</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
