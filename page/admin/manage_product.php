<?php
session_start();
require_once "../../dbconnect.php";

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'Admin') {
    header("Location: ../../login.php");
    exit();
}

if (isset($conn) && !isset($pdo)) {
    $pdo = $conn;
}

if (!isset($pdo)) {
    die("Database connection not found.");
}

$search = trim($_GET['search'] ?? '');
$products = [];
$error = '';

try {
    $sql = "
        SELECT 
            id,
            product_name,
            price,
            image_path,
            category,
            sub_category,
            stock,
            status
        FROM product
    ";

    $params = [];

    if ($search !== '') {
        $sql .= "
            WHERE 
                CAST(id AS CHAR) LIKE ?
                OR product_name LIKE ?
                OR category LIKE ?
                OR sub_category LIKE ?
                OR status LIKE ?
        ";
        $like = "%{$search}%";
        $params = [$like, $like, $like, $like, $like];
    }

    $sql .= " ORDER BY id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $error = $e->getMessage();
}

$page_title = "Manage Product";
include "../_head_panel.php";
?>

<style>
.page-wrap{
    padding: 24px;
}

.filter-form{
    display:flex;
    gap:12px;
    align-items:center;
    flex-wrap:wrap;
}

.search-field{
    position:relative;
    flex:1;
    min-width:260px;
}

.search-field i{
    position:absolute;
    left:14px;
    top:50%;
    transform:translateY(-50%);
    color:#b08968;
}

.search-field input{
    width:100%;
    padding:13px 14px 13px 40px;
    border-radius:12px;
    border:1px solid #ddd;
    background:#fff;
    outline:none;
    font-size:14px;
    box-sizing:border-box;
}

.search-field input:focus{
    border-color:#b08968;
    box-shadow:0 0 0 3px rgba(176,137,104,0.12);
}

.error-box{
    border:1px solid #f2b2b2;
    background:#fff1f1;
    color:#b42318;
    border-radius:14px;
    padding:16px 18px;
    font-size:14px;
    font-weight:600;
    margin-bottom:20px;
}

.table-wrap{
    overflow:auto;
}

.product-table{
    width:100%;
    min-width:1000px;
    border-collapse:collapse;
}

.product-table thead tr{
    background:#f9f5f1;
    border-bottom:1px solid #e8d8c8;
}

.product-table th{
    padding:14px;
    text-align:left;
    font-size:14px;
    color:#5f4634;
    white-space:nowrap;
}

.product-table td{
    padding:14px;
    vertical-align:middle;
    font-size:14px;
    color:#333;
    border-bottom:1px solid #f1e7dd;
}

.product-name{
    font-weight:700;
    color:#3e2723;
}

.product-image,
.no-image-box{
    width:62px;
    height:62px;
    border-radius:10px;
    border:1px solid #eadfd4;
}

.product-image{
    object-fit:cover;
    background:#fff;
}

.no-image-box{
    background:#faf7f4;
    display:flex;
    align-items:center;
    justify-content:center;
    color:#999;
    font-size:12px;
}

.badge-pill{
    display:inline-block;
    padding:6px 12px;
    border-radius:999px;
    font-size:12px;
    font-weight:700;
}

.badge-stock-low{
    background:#fff4e5;
    color:#b26a00;
}

.badge-stock-ok{
    background:#eef7ee;
    color:#1b7f46;
}

.badge-status-active{
    background:#e8f7ee;
    color:#1b7f46;
}

.badge-status-disabled{
    background:#fdecec;
    color:#c62828;
}

.action-group{
    display:flex;
    justify-content:flex-end;
    gap:8px;
    flex-wrap:wrap;
}

.empty-state{
    padding:45px 20px;
    text-align:center;
    color:#777;
    font-size:15px;
}

@media (max-width: 768px){
    .page-wrap{
        padding:16px;
    }
}
</style>

<div class="page-wrap">

    <div class="card" style="margin-bottom:20px;">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;">
            <h2 style="margin:0;">Manage Product</h2>

            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                <a href="add_product.php" class="btn btn-primary">
                    <i class="fa-solid fa-plus"></i> Add Product
                </a>

                <a href="../member/dashboard.php" class="btn btn-secondary">
                    <i class="fa-solid fa-arrow-left"></i> Back
                </a>
            </div>
        </div>
    </div>

    <div class="card" style="margin-bottom:20px;">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;">
            <h2 style="margin:0;">Search Product</h2>
        </div>

        <div class="card-body">
            <form method="GET" class="filter-form">
                <div class="search-field">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input
                        type="text"
                        name="search"
                        value="<?= htmlspecialchars($search) ?>"
                        placeholder="Search by ID, product name, category, sub category, or status..."
                    >
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-search"></i> Search
                </button>

                <a href="manage_product.php" class="btn btn-secondary">
                    <i class="fa-solid fa-rotate-left"></i> Reset
                </a>
            </form>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="error-box">
            Error: <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;">
            <h2 style="margin:0;">Product List</h2>
        </div>

        <div class="card-body table-wrap">
            <?php if (!empty($products)): ?>
                <table class="product-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Product Name</th>
                            <th>Price</th>
                            <th>Image</th>
                            <th>Category</th>
                            <th>Sub Category</th>
                            <th>Stock</th>
                            <th>Status</th>
                            <th style="text-align:right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($products as $row): ?>
                            <?php
                                $productId   = (int)($row['id'] ?? 0);
                                $productName = (string)($row['product_name'] ?? '');
                                $price       = (float)($row['price'] ?? 0);
                                $imagePath   = trim((string)($row['image_path'] ?? ''));
                                $category    = (string)($row['category'] ?? '-');
                                $subCategory = (string)($row['sub_category'] ?? '-');
                                $stock       = (int)($row['stock'] ?? 0);
                                $status      = strtolower(trim((string)($row['status'] ?? 'active')));
                                $isDisabled  = ($status === 'disabled');
                                $isLowStock  = ($stock <= 5);
                            ?>
                            <tr>
                                <td><?= $productId ?></td>
                                <td class="product-name"><?= htmlspecialchars($productName) ?></td>
                                <td>RM <?= number_format($price, 2) ?></td>
                                <td>
                                    <?php if ($imagePath !== ''): ?>
                                        <img
                                            src="../../<?= htmlspecialchars(ltrim($imagePath, '/')) ?>"
                                            alt="<?= htmlspecialchars($productName) ?>"
                                            class="product-image"
                                            onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                        >
                                        <div class="no-image-box" style="display:none;">No Image</div>
                                    <?php else: ?>
                                        <div class="no-image-box">No Image</div>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($category) ?></td>
                                <td><?= htmlspecialchars($subCategory) ?></td>
                                <td>
                                    <?php if ($isLowStock): ?>
                                        <span class="badge-pill badge-stock-low"><?= $stock ?> (Low)</span>
                                    <?php else: ?>
                                        <span class="badge-pill badge-stock-ok"><?= $stock ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($isDisabled): ?>
                                        <span class="badge-pill badge-status-disabled">Disabled</span>
                                    <?php else: ?>
                                        <span class="badge-pill badge-status-active">Active</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="action-group">
                                        <a href="view_product.php?id=<?= $productId ?>" class="btn btn-success">
                                            <i class="fa-solid fa-eye"></i> View
                                        </a>

                                        <a href="edit_product.php?id=<?= urlencode((string)$productId) ?>" class="btn btn-info">
                                            <i class="fa-solid fa-pen"></i> Edit
                                        </a>

                                        <?php if ($isDisabled): ?>
                                            <a href="toggle-product-status.php?id=<?= urlencode((string)$productId) ?>&action=enable"
                                               onclick="return confirm('Enable this product?')"
                                               class="btn btn-primary">
                                                <i class="fa-solid fa-eye"></i> Enable
                                            </a>
                                        <?php else: ?>
                                            <a href="toggle-product-status.php?id=<?= urlencode((string)$productId) ?>&action=disable"
                                               onclick="return confirm('Disable this product?')"
                                               class="btn btn-warning">
                                                <i class="fa-solid fa-eye-slash"></i> Disable
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class="empty-state">No products found.</div>
            <?php endif; ?>
        </div>
    </div>

</div>

<?php include "../_foot_panel.php"; ?>