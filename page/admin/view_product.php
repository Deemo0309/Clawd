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

$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    die("Invalid product ID");
}

// GET PRODUCT
$stmt = $pdo->prepare("SELECT * FROM product WHERE id = ?");
$stmt->execute([$id]);
$product = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$product) {
    die("Product not found");
}

// GET COLORS
$stmtColor = $pdo->prepare("
    SELECT color_name, color_code, stock 
    FROM product_colors 
    WHERE product_id = ?
");
$stmtColor->execute([$id]);
$colors = $stmtColor->fetchAll(PDO::FETCH_ASSOC);

// GET IMAGES
$stmtImg = $pdo->prepare("
    SELECT image_path 
    FROM product_images 
    WHERE product_id = ?
");
$stmtImg->execute([$id]);
$images = $stmtImg->fetchAll(PDO::FETCH_COLUMN);

// Main image logic
$mainImage = trim((string)($product['image_path'] ?? ''));
if ($mainImage === '' && !empty($images)) {
    $mainImage = $images[0];
}

$productName = (string)($product['product_name'] ?? 'Unnamed Product');
$price = (float)($product['price'] ?? 0);
$category = (string)($product['category'] ?? '-');
$subCategory = (string)($product['sub_category'] ?? '-');
$stock = (int)($product['stock'] ?? 0);
$status = strtolower(trim((string)($product['status'] ?? 'active')));
$description = trim((string)($product['description'] ?? ''));

$isDisabled = ($status === 'disabled');
$isLowStock = ($stock <= 5);

$page_title = "Product Details";
include "../_head_panel.php";
?>

<style>
    .product-details-page {
        display: flex;
        flex-direction: column;
        gap: 24px;
    }

    .details-topbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 14px;
        flex-wrap: wrap;
    }

    .details-title h2 {
        margin: 0;
        font-size: 28px;
        color: #4e342e;
    }

    .details-subtitle {
        margin-top: 6px;
        color: #8d6e63;
        font-size: 14px;
    }

    .details-actions {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
    }

    .hero-layout {
        display: grid;
        grid-template-columns: 1.1fr 1fr;
        gap: 24px;
    }

    .product-preview-card,
    .product-info-card,
    .section-card {
        background: #fff;
        border: 1px solid #eadfd6;
        border-radius: 22px;
        box-shadow: 0 10px 30px rgba(93, 64, 55, 0.08);
    }

    .product-preview-card {
        overflow: hidden;
    }

    .preview-main {
        background: linear-gradient(135deg, #f8f4ef, #fdfaf7);
        padding: 24px;
        min-height: 420px;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .preview-main img {
        width: 100%;
        max-width: 480px;
        height: 360px;
        object-fit: cover;
        border-radius: 18px;
        border: 1px solid #eee1d7;
        background: #fff;
    }

    .no-image-box {
        width: 100%;
        max-width: 480px;
        height: 360px;
        border-radius: 18px;
        border: 1px dashed #d6c2b4;
        background: #f8f3ee;
        color: #9a7b68;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 16px;
        font-weight: 600;
    }

    .thumb-row {
        display: flex;
        gap: 12px;
        flex-wrap: wrap;
        padding: 18px 24px 24px;
        border-top: 1px solid #f1e5db;
        background: #fffaf6;
    }

    .thumb-row img {
        width: 84px;
        height: 84px;
        object-fit: cover;
        border-radius: 14px;
        border: 1px solid #eadfd6;
        background: #fff;
        cursor: pointer;
        transition: 0.2s ease;
    }

    .thumb-row img:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(93, 64, 55, 0.12);
    }

    .product-info-card {
        padding: 26px;
    }

    .product-badges {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        margin-bottom: 16px;
    }

    .badge-pill {
        display: inline-flex;
        align-items: center;
        padding: 8px 14px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 700;
    }

    .badge-active {
        background: #e8f7ee;
        color: #1b7f46;
    }

    .badge-disabled {
        background: #fdecec;
        color: #c62828;
    }

    .badge-low {
        background: #fff4e5;
        color: #b26a00;
    }

    .badge-normal {
        background: #eef7ee;
        color: #1b7f46;
    }

    .product-name {
        margin: 0 0 8px;
        font-size: 30px;
        line-height: 1.2;
        color: #3e2723;
    }

    .product-price {
        font-size: 30px;
        font-weight: 800;
        color: #8d4b20;
        margin-bottom: 20px;
    }

    .info-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 20px;
    }

    .info-item {
        background: #faf7f3;
        border: 1px solid #eee3da;
        border-radius: 16px;
        padding: 16px;
    }

    .info-label {
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.6px;
        color: #9b7b68;
        margin-bottom: 8px;
    }

    .info-value {
        font-size: 15px;
        color: #3e2723;
        font-weight: 600;
        word-break: break-word;
    }

    .description-box {
        margin-top: 8px;
        background: #fffaf6;
        border: 1px solid #eee3da;
        border-radius: 16px;
        padding: 18px;
    }

    .description-box h4 {
        margin: 0 0 10px;
        color: #5d4037;
        font-size: 16px;
    }

    .description-text {
        color: #5f4a42;
        line-height: 1.7;
        font-size: 14px;
        white-space: pre-line;
    }

    .section-card {
        padding: 22px;
    }

    .section-title {
        margin: 0 0 18px;
        font-size: 20px;
        color: #4e342e;
    }

    .gallery-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(170px, 1fr));
        gap: 16px;
    }

    .gallery-item {
        border: 1px solid #eadfd6;
        border-radius: 18px;
        overflow: hidden;
        background: #fff;
    }

    .gallery-item img {
        width: 100%;
        height: 170px;
        object-fit: cover;
        display: block;
        background: #faf7f3;
    }

    .gallery-label {
        padding: 10px 12px;
        font-size: 13px;
        color: #7a5c4d;
        background: #fffaf7;
        border-top: 1px solid #f1e5db;
    }

    .color-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
        gap: 16px;
    }

    .color-card {
        display: flex;
        align-items: center;
        gap: 14px;
        padding: 16px;
        border: 1px solid #eadfd6;
        border-radius: 18px;
        background: #fffaf7;
    }

    .color-swatch {
        width: 54px;
        height: 54px;
        border-radius: 50%;
        border: 3px solid #fff;
        box-shadow: 0 0 0 1px #d9c3b2;
        flex-shrink: 0;
    }

    .color-meta {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    .color-name {
        font-size: 15px;
        font-weight: 700;
        color: #4e342e;
    }

    .color-stock {
        font-size: 13px;
        color: #7b5d4e;
    }

    .empty-state {
        padding: 30px;
        text-align: center;
        color: #8c7468;
        border: 1px dashed #dccabd;
        border-radius: 18px;
        background: #fffaf6;
    }

    @media (max-width: 992px) {
        .hero-layout {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 640px) {
        .info-grid {
            grid-template-columns: 1fr;
        }

        .product-name,
        .product-price {
            font-size: 24px;
        }

        .preview-main img,
        .no-image-box {
            height: 280px;
        }
    }
</style>

<div class="product-details-page">

    <div class="details-topbar">
        <div class="details-title">
            <h2>Product Details</h2>
            <div class="details-subtitle">Admin product preview and information panel</div>
        </div>

        <div class="details-actions">
            <a href="manage_product.php" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Back
            </a>
            <a href="edit_product.php?id=<?= urlencode((string)$id) ?>" class="btn btn-info">
                <i class="fa-solid fa-pen"></i> Edit Product
            </a>
        </div>
    </div>

    <div class="hero-layout">
        <div class="product-preview-card">
            <div class="preview-main">
                <?php if ($mainImage !== ''): ?>
                    <img
                        id="mainPreviewImage"
                        src="../../<?= htmlspecialchars(ltrim($mainImage, '/')) ?>"
                        alt="<?= htmlspecialchars($productName) ?>"
                        onerror="this.style.display='none'; document.getElementById('noImageFallback').style.display='flex';"
                    >
                    <div id="noImageFallback" class="no-image-box" style="display:none;">
                        No Image Available
                    </div>
                <?php else: ?>
                    <div class="no-image-box">No Image Available</div>
                <?php endif; ?>
            </div>

            <?php if (!empty($images)): ?>
                <div class="thumb-row">
                    <?php foreach ($images as $img): ?>
                        <?php $imgPath = trim((string)$img); ?>
                        <?php if ($imgPath !== ''): ?>
                            <img
                                src="../../<?= htmlspecialchars(ltrim($imgPath, '/')) ?>"
                                alt="Product Thumbnail"
                                onclick="changeMainImage(this.src)"
                            >
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="product-info-card">
            <div class="product-badges">
                <span class="badge-pill <?= $isDisabled ? 'badge-disabled' : 'badge-active' ?>">
                    <?= $isDisabled ? 'Disabled' : 'Active' ?>
                </span>

                <span class="badge-pill <?= $isLowStock ? 'badge-low' : 'badge-normal' ?>">
                    <?= $isLowStock ? 'Low Stock' : 'Stock Available' ?>
                </span>
            </div>

            <h1 class="product-name"><?= htmlspecialchars($productName) ?></h1>
            <div class="product-price">RM <?= number_format($price, 2) ?></div>

            <div class="info-grid">
                <div class="info-item">
                    <div class="info-label">Product ID</div>
                    <div class="info-value"><?= (int)$id ?></div>
                </div>

                <div class="info-item">
                    <div class="info-label">Total Stock</div>
                    <div class="info-value"><?= $stock ?></div>
                </div>

                <div class="info-item">
                    <div class="info-label">Category</div>
                    <div class="info-value"><?= htmlspecialchars($category) ?></div>
                </div>

                <div class="info-item">
                    <div class="info-label">Sub Category</div>
                    <div class="info-value"><?= htmlspecialchars($subCategory) ?></div>
                </div>

                <div class="info-item">
                    <div class="info-label">Status</div>
                    <div class="info-value"><?= htmlspecialchars(ucfirst($status)) ?></div>
                </div>

                <div class="info-item">
                    <div class="info-label">Main Image</div>
                    <div class="info-value"><?= $mainImage !== '' ? 'Available' : 'Not Set' ?></div>
                </div>
            </div>

            <div class="description-box">
                <h4>Description</h4>
                <div class="description-text">
                    <?= $description !== '' ? nl2br(htmlspecialchars($description)) : 'No description available for this product.' ?>
                </div>
            </div>
        </div>
    </div>

    <div class="section-card">
        <h3 class="section-title">Product Gallery</h3>

        <?php if (!empty($images)): ?>
            <div class="gallery-grid">
                <?php foreach ($images as $index => $img): ?>
                    <?php $imgPath = trim((string)$img); ?>
                    <?php if ($imgPath !== ''): ?>
                        <div class="gallery-item">
                            <img
                                src="../../<?= htmlspecialchars(ltrim($imgPath, '/')) ?>"
                                alt="Gallery Image <?= $index + 1 ?>"
                                onerror="this.style.display='none';"
                            >
                            <div class="gallery-label">Image <?= $index + 1 ?></div>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">No additional gallery images found.</div>
        <?php endif; ?>
    </div>

    <div class="section-card">
        <h3 class="section-title">Product Colors & Stock</h3>

        <?php if (!empty($colors)): ?>
            <div class="color-grid">
                <?php foreach ($colors as $c): ?>
                    <?php
                        $colorName = (string)($c['color_name'] ?? 'Unnamed');
                        $colorCode = trim((string)($c['color_code'] ?? '#cccccc'));
                        $colorStock = (int)($c['stock'] ?? 0);
                    ?>
                    <div class="color-card">
                        <div class="color-swatch" style="background: <?= htmlspecialchars($colorCode) ?>;"></div>
                        <div class="color-meta">
                            <div class="color-name"><?= htmlspecialchars($colorName) ?></div>
                            <div class="color-stock">Color Code: <?= htmlspecialchars($colorCode) ?></div>
                            <div class="color-stock">Stock: <?= $colorStock ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">No color variations found for this product.</div>
        <?php endif; ?>
    </div>

</div>

<script>
    function changeMainImage(src) {
        const mainImg = document.getElementById('mainPreviewImage');
        const fallback = document.getElementById('noImageFallback');

        if (mainImg) {
            mainImg.style.display = 'block';
            mainImg.src = src;
        }

        if (fallback) {
            fallback.style.display = 'none';
        }
    }
</script>

<?php include "../_foot_panel.php"; ?>