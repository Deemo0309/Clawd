<?php

require_once '../../lib/base.php';
require_login(); 

// Get the logged-in user’s information from the database using their session ID.
$user_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// Admin product list
$products = [];
if ($user['role'] === 'Admin') {
    try {
        $stmtProducts = $pdo->prepare("SELECT * FROM product ORDER BY id DESC");
        $stmtProducts->execute();
        $products = $stmtProducts->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $products = [];
    }
}

$page_title = 'Dashboard';
include '../_head_panel.php';
?>

<div class="card">
    <div class="card-header">
        <h2><?php echo $user['role'] === 'Admin' ? 'Admin' : 'Member'; ?> Dashboard</h2>
    </div>

    <div class="card-body">
        <p class="dashboard-welcome">
            Welcome back, <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>! We're glad to have you here.
        </p>
    </div>

    <div class="card-footer">
        <a href="profile.php" class="btn btn-primary">
            <i class="fas fa-user"></i> View Profile
        </a>

        <a href="../../order/order_list.php" class="btn btn-info" style="margin-left: 10px;">
            <i class="fas fa-box-open"></i> Orders Listing
        </a>

        <?php if ($user['role'] === 'Admin'): ?>
            <a href="../../order/batch_operations.php" class="btn text-white" style="background-color: #5cf683; margin-left: 10px; font-weight: bold; border: none;">
                <i class="fas fa-layer-group"></i> Batch Operations
            </a>

            <a href="../admin/manage_product.php" class="btn btn-warning" style="margin-left: 10px;">
                <i class="fas fa-boxes-stacked"></i> Manage Product
            </a>
        <?php endif; ?>

        <a href="/security/login.php" class="btn btn-secondary" style="margin-left: 10px;">
            <i class="fas fa-sign-out-alt"></i> Logout
        </a>
    </div>
</div>

<?php
include '../_foot_panel.php';
?>