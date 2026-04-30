<?php
require_once '../../lib/base.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: /security/login.php');
    exit;
}

$user_role = $_SESSION['role'] ?? 'Member';
$user_name = trim(($_SESSION['first_name'] ?? '') . ' ' . ($_SESSION['last_name'] ?? 'User'));
$user_photo = $_SESSION['photo'] ?? '';
$currentFile = basename($_SERVER['PHP_SELF']);
$currentPath = $_SERVER['PHP_SELF'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($page_title) ? htmlspecialchars($page_title) : 'FurniHome Panel'; ?></title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="../../css/app.css">

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="../../js/app.js"></script>
    <script src="../../js/validation.js"></script>
</head>

<body>

    <div class="panel-dashboard">

        <!-- SIDEBAR -->
        <aside class="sidebar">

            <!-- LOGO -->
            <div class="sidebar-logo">
                <div class="logo-icon">
                    <i class="fa-solid fa-house"></i>
                </div>

                <div>
                    <div class="logo-title">FurniHome</div>
                    <div class="logo-role">
                        <?= htmlspecialchars($user_role) ?> PANEL
                    </div>
                </div>
            </div>

            <!-- NAV -->
            <nav class="sidebar-nav">

                <a href="../../page/member/dashboard.php"
                    class="sidebar-link <?= ($currentFile == 'dashboard.php') ? 'active' : '' ?>">
                    <i class="fa-solid fa-gauge-high"></i> Dashboard
                </a>

                <a href="../../page/member/profile.php"
                    class="sidebar-link <?= ($currentFile == 'profile.php') ? 'active' : '' ?>">
                    <i class="fa-solid fa-user"></i> My Profile
                </a>

                <a href="../../order/order_list.php"
                    class="sidebar-link <?= (strpos($currentPath, 'order_list.php') !== false) ? 'active' : '' ?>">
                    <i class="fa-solid fa-box-open"></i> Orders Listing
                </a>

                <?php if ($user_role === 'Admin'): ?>

                    <div class="sidebar-section">ADMIN</div>

                    <a href="../../page/admin/list.php"
                        class="sidebar-link <?= (strpos($currentPath, 'page/admin/list.php') !== false) ? 'active' : '' ?>">
                        <i class="fa-solid fa-users"></i> Manage Member
                    </a>

                    <div class="sidebar-submenu">
                        <a href="../../page/admin/user_register_report.php"
                            class="sidebar-sublink <?= (strpos($currentPath, 'page/admin/user_register_report.php') !== false) ? 'active-sub' : '' ?>">
                            <i class="fa-solid fa-chart-column"></i> User Reporting
                        </a>
                    </div>

                    <a href="../../page/admin/manage_product.php"
                        class="sidebar-link <?= (strpos($currentPath, 'manage_product.php') !== false || $currentFile == 'edit.php' || $currentFile == 'add_product.php') ? 'active' : '' ?>">
                        <i class="fa-solid fa-boxes-stacked"></i> Manage Product
                    </a>


                    <div class="sidebar-submenu">
                        <a href="../../page/admin/product_reporting.php"
                            class="sidebar-sublink <?= (strpos($currentPath, 'page/admin/product_reporting.php') !== false) ? 'active-sub' : '' ?>">
                            <i class="fa-solid fa-chart-column"></i> Product Reporting
                        </a>
                    </div>
                    <a href="../../page/admin/manage_review.php"
                        class="sidebar-link <?= (strpos($currentPath, 'manage_review.php') !== false) ? 'active' : '' ?>">
                        <i class="fa-solid fa-comments"></i> Manage Reviews
                    </a>
                <?php endif; ?>

                <a href="/security/login.php" class="sidebar-link logout">
                    <i class="fa-solid fa-right-from-bracket"></i> Logout
                </a>

            </nav>

        </aside>

        <!-- MAIN CONTENT -->
        <main class="panel-main-content">

            <div class="top-bar">
                <h1><?= isset($page_title) ? $page_title : 'Panel'; ?></h1>

                <div class="panel-user">
                    <?php if ($user_photo): ?>
                        <img src="../../uploads/profile/<?= htmlspecialchars($user_photo); ?>" class="profile-avatar">
                    <?php endif; ?>

                    <span>Welcome, <?= htmlspecialchars($user_name); ?></span>
                </div>
            </div>

            <!-- FLASH MESSAGES -->
            <?php if (isset($_SESSION['error'])): ?>
                <div class="flash-error">
                    <?= htmlspecialchars($_SESSION['error']); ?>
                </div>
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['success'])): ?>
                <div class="flash-success">
                    <?= htmlspecialchars($_SESSION['success']); ?>
                </div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>

</body>