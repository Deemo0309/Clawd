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
    die("Invalid product ID.");
}

$error = '';
$success = '';
$product = [];
$productColors = [];
$productGallery = [];

function h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function normalizeDbPath(string $path): string {
    return str_replace('\\', '/', trim($path));
}

function uploadImageFile(array $fileInfo, string $prefix, string $uploadDirAbs, string $uploadDirDb): string {
    $tmp = $fileInfo['tmp_name'] ?? '';
    $name = $fileInfo['name'] ?? '';

    if ($tmp === '' || $name === '') {
        throw new Exception("Invalid upload file.");
    }

    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        throw new Exception("Only JPG, JPEG, PNG and WEBP are allowed.");
    }

    if (!is_dir($uploadDirAbs)) {
        mkdir($uploadDirAbs, 0777, true);
    }

    $newName = $prefix . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $fullPath = rtrim($uploadDirAbs, '/\\') . '/' . $newName;
    $dbPath = rtrim($uploadDirDb, '/\\') . '/' . $newName;
    $dbPath = str_replace('\\', '/', $dbPath);

    if (!move_uploaded_file($tmp, $fullPath)) {
        throw new Exception("Failed to upload image.");
    }

    return $dbPath;
}

try {
    $stmt = $pdo->prepare("SELECT * FROM product WHERE id = ?");
    $stmt->execute([$id]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$product) {
        die("Product not found.");
    }

    $stmtColors = $pdo->prepare("
        SELECT id, color_name, color_code, image_path, stock
        FROM product_colors
        WHERE product_id = ?
        ORDER BY id ASC
    ");
    $stmtColors->execute([$id]);
    $productColors = $stmtColors->fetchAll(PDO::FETCH_ASSOC);

    $stmtGallery = $pdo->prepare("
        SELECT id, image_path
        FROM product_images
        WHERE product_id = ?
        ORDER BY id ASC
    ");
    $stmtGallery->execute([$id]);
    $productGallery = $stmtGallery->fetchAll(PDO::FETCH_ASSOC);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $product_name = trim($_POST['product_name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $sub_category = trim($_POST['sub_category'] ?? '');
        $price = (float)($_POST['price'] ?? 0);
        $material = trim($_POST['material'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $status = trim($_POST['status'] ?? 'active');
        $on_sale = isset($_POST['on_sale']) ? 1 : 0;

        $existingColorIds = $_POST['existing_color_id'] ?? [];
        $existingColorNames = $_POST['existing_color_name'] ?? [];
        $existingColorCodes = $_POST['existing_color_code'] ?? [];
        $existingColorStocks = $_POST['existing_color_stock'] ?? [];
        $existingColorCurrentImages = $_POST['existing_color_current_image'] ?? [];

        $newColorNames = $_POST['new_color_name'] ?? [];
        $newColorCodes = $_POST['new_color_code'] ?? [];
        $newColorStocks = $_POST['new_color_stock'] ?? [];

        $deleteColorIds = $_POST['delete_color_id'] ?? [];
        $deleteGalleryIds = $_POST['delete_gallery_id'] ?? [];

        if ($product_name === '') {
            throw new Exception("Product name is required.");
        }

        if ($category === '') {
            throw new Exception("Category is required.");
        }

        if ($price < 0) {
            throw new Exception("Price cannot be negative.");
        }

        $allowedCategories = ['sofa', 'chair', 'table', 'bed', 'slideboard'];
        if (!in_array(strtolower($category), $allowedCategories, true)) {
            throw new Exception("Invalid category selected.");
        }

        $allowedStatus = ['active', 'disabled'];
        if (!in_array(strtolower($status), $allowedStatus, true)) {
            throw new Exception("Invalid status selected.");
        }

        $image_path = $product['image_path'] ?? '';

        if (isset($_FILES['image_path']) && !empty($_FILES['image_path']['name'])) {
            $image_path = uploadImageFile(
                $_FILES['image_path'],
                'product_' . $id,
                "../../uploads/product",
                "uploads/product"
            );
        }

        $pdo->beginTransaction();

        $totalColorStock = 0;

        // Update existing colors
        if (!empty($existingColorIds)) {
            foreach ($existingColorIds as $index => $colorId) {
                $colorId = (int)$colorId;
                if ($colorId <= 0) {
                    continue;
                }

                $colorName = trim($existingColorNames[$index] ?? '');
                $colorCode = trim($existingColorCodes[$index] ?? '');
                $colorStock = (int)($existingColorStocks[$index] ?? 0);
                $currentImage = trim($existingColorCurrentImages[$index] ?? '');

                if ($colorName === '') {
                    throw new Exception("Existing color name cannot be empty.");
                }

                if ($colorStock < 0) {
                    throw new Exception("Color stock cannot be negative.");
                }

                $colorImagePath = $currentImage;

                if (
                    isset($_FILES['existing_color_image']['name'][$index]) &&
                    !empty($_FILES['existing_color_image']['name'][$index])
                ) {
                    $fileInfo = [
                        'name' => $_FILES['existing_color_image']['name'][$index],
                        'tmp_name' => $_FILES['existing_color_image']['tmp_name'][$index]
                    ];

                    $colorImagePath = uploadImageFile(
                        $fileInfo,
                        'product_color_' . $id . '_' . $colorId,
                        "../../uploads/product_colors",
                        "uploads/product_colors"
                    );
                }

                $stmtUpdateColor = $pdo->prepare("
                    UPDATE product_colors
                    SET color_name = ?, color_code = ?, image_path = ?, stock = ?
                    WHERE id = ? AND product_id = ?
                ");
                $stmtUpdateColor->execute([
                    $colorName,
                    $colorCode,
                    $colorImagePath,
                    $colorStock,
                    $colorId,
                    $id
                ]);

                $totalColorStock += $colorStock;
            }
        }

        // Add new colors
        if (!empty($newColorNames)) {
            foreach ($newColorNames as $index => $colorNameRaw) {
                $colorName = trim($colorNameRaw ?? '');
                $colorCode = trim($newColorCodes[$index] ?? '');
                $colorStock = (int)($newColorStocks[$index] ?? 0);

                if ($colorName === '' && $colorCode === '' && $colorStock === 0) {
                    continue;
                }

                if ($colorName === '') {
                    throw new Exception("New color name cannot be empty.");
                }

                if ($colorStock < 0) {
                    throw new Exception("New color stock cannot be negative.");
                }

                $colorImagePath = '';

                if (
                    isset($_FILES['new_color_image']['name'][$index]) &&
                    !empty($_FILES['new_color_image']['name'][$index])
                ) {
                    $fileInfo = [
                        'name' => $_FILES['new_color_image']['name'][$index],
                        'tmp_name' => $_FILES['new_color_image']['tmp_name'][$index]
                    ];

                    $colorImagePath = uploadImageFile(
                        $fileInfo,
                        'product_color_new_' . $id . '_' . $index,
                        "../../uploads/product_colors",
                        "uploads/product_colors"
                    );
                }

                $stmtInsertColor = $pdo->prepare("
                    INSERT INTO product_colors (product_id, color_name, color_code, image_path, stock)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmtInsertColor->execute([
                    $id,
                    $colorName,
                    $colorCode,
                    $colorImagePath,
                    $colorStock
                ]);

                $totalColorStock += $colorStock;
            }
        }

        // Delete selected colors
        if (!empty($deleteColorIds)) {
            foreach ($deleteColorIds as $deleteId) {
                $deleteId = (int)$deleteId;
                if ($deleteId <= 0) {
                    continue;
                }

                $stmtDeleteColor = $pdo->prepare("
                    DELETE FROM product_colors
                    WHERE id = ? AND product_id = ?
                ");
                $stmtDeleteColor->execute([$deleteId, $id]);
            }
        }

        // Recalculate color stock
        $stmtFinalRecalc = $pdo->prepare("
            SELECT COALESCE(SUM(stock), 0) AS total_stock
            FROM product_colors
            WHERE product_id = ?
        ");
        $stmtFinalRecalc->execute([$id]);
        $totalColorStock = (int)$stmtFinalRecalc->fetchColumn();

        // Delete selected gallery images
        if (!empty($deleteGalleryIds)) {
            foreach ($deleteGalleryIds as $galleryId) {
                $galleryId = (int)$galleryId;
                if ($galleryId <= 0) {
                    continue;
                }

                $stmtDeleteGallery = $pdo->prepare("
                    DELETE FROM product_images
                    WHERE id = ? AND product_id = ?
                ");
                $stmtDeleteGallery->execute([$galleryId, $id]);
            }
        }

        // Add new gallery images
        if (isset($_FILES['gallery_images']) && !empty($_FILES['gallery_images']['name'])) {
            $galleryNames = $_FILES['gallery_images']['name'];
            $galleryTmp = $_FILES['gallery_images']['tmp_name'];

            foreach ($galleryNames as $index => $galleryName) {
                if (empty($galleryName)) {
                    continue;
                }

                $fileInfo = [
                    'name' => $galleryNames[$index],
                    'tmp_name' => $galleryTmp[$index]
                ];

                $galleryPath = uploadImageFile(
                    $fileInfo,
                    'product_gallery_' . $id . '_' . $index,
                    "../../uploads/product_gallery",
                    "uploads/product_gallery"
                );

                $stmtInsertGallery = $pdo->prepare("
                    INSERT INTO product_images (product_id, image_path)
                    VALUES (?, ?)
                ");
                $stmtInsertGallery->execute([$id, $galleryPath]);
            }
        }

        // Update product
        $stmtUpdate = $pdo->prepare("
            UPDATE product
            SET product_name = ?,
                category = ?,
                sub_category = ?,
                price = ?,
                stock = ?,
                material = ?,
                description = ?,
                status = ?,
                on_sale = ?,
                image_path = ?
            WHERE id = ?
        ");

        $stmtUpdate->execute([
            $product_name,
            strtolower($category),
            $sub_category,
            $price,
            $totalColorStock,
            $material,
            $description,
            strtolower($status),
            $on_sale,
            $image_path,
            $id
        ]);

        $pdo->commit();

        $success = "Product, color stock, and gallery images updated successfully.";

        $stmt = $pdo->prepare("SELECT * FROM product WHERE id = ?");
        $stmt->execute([$id]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);

        $stmtColors = $pdo->prepare("
            SELECT id, color_name, color_code, image_path, stock
            FROM product_colors
            WHERE product_id = ?
            ORDER BY id ASC
        ");
        $stmtColors->execute([$id]);
        $productColors = $stmtColors->fetchAll(PDO::FETCH_ASSOC);

        $stmtGallery = $pdo->prepare("
            SELECT id, image_path
            FROM product_images
            WHERE product_id = ?
            ORDER BY id ASC
        ");
        $stmtGallery->execute([$id]);
        $productGallery = $stmtGallery->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $error = $e->getMessage();
}

$categoryOptions = [
    'sofa' => ['1-seater', '2-seater', '3-seater', '4-seater', 'sectionals', 'recliner', 'ottoman'],
    'chair' => ['bean bags', 'bar and counter stools'],
    'table' => ['coffee table', 'dining table', 'side table'],
    'bed' => ['bed frames', 'mattress', 'pillows and bolsters'],
    'slideboard' => ['slideboard']
];

$page_title = "Edit Product";
include "../_head_panel.php";
?>

<div class="card" style="margin-bottom:20px;">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;">
        <h2 style="margin:0;">Edit Product</h2>

        <a href="manage_product.php" class="btn btn-secondary">
            <i class="fa-solid fa-arrow-left"></i> Back
        </a>
    </div>
</div>

<?php if ($error): ?>
    <div class="card" style="margin-bottom:20px;border:1px solid #f2b2b2;background:#fff1f1;">
        <div class="card-body" style="color:#b42318;">
            <?= h($error) ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($success): ?>
    <div class="card" style="margin-bottom:20px;border:1px solid #abefc6;background:#ecfdf3;">
        <div class="card-body" style="color:#027a48;">
            <?= h($success) ?>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
            <div style="display:grid;grid-template-columns:repeat(2,minmax(280px,1fr));gap:18px;">

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Product ID</label>
                    <input
                        type="text"
                        value="<?= h($product['id'] ?? '') ?>"
                        readonly
                        style="padding:13px 14px;border-radius:14px;border:1px solid #ddd;background:#f1ece6;outline:none;font-size:14px;">
                </div>

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Product Name</label>
                    <input
                        type="text"
                        name="product_name"
                        value="<?= h($product['product_name'] ?? '') ?>"
                        required
                        style="padding:13px 14px;border-radius:14px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;font-size:14px;">
                </div>

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Category</label>
                    <select
                        name="category"
                        id="categorySelect"
                        onchange="updateSubcategories()"
                        style="padding:13px 14px;border-radius:14px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;font-size:14px;">
                        <?php foreach ($categoryOptions as $cat => $subs): ?>
                            <option value="<?= h($cat) ?>" <?= (($product['category'] ?? '') === $cat) ? 'selected' : '' ?>>
                                <?= h(ucfirst($cat)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Sub Category</label>
                    <select
                        name="sub_category"
                        id="subCategorySelect"
                        style="padding:13px 14px;border-radius:14px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;font-size:14px;">
                    </select>
                </div>

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Price</label>
                    <input
                        type="number"
                        name="price"
                        step="0.01"
                        min="0"
                        value="<?= h($product['price'] ?? '0') ?>"
                        style="padding:13px 14px;border-radius:14px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;font-size:14px;">
                </div>

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Total Stock</label>
                    <input
                        type="text"
                        value="<?= h($product['stock'] ?? '0') ?>"
                        readonly
                        style="padding:13px 14px;border-radius:14px;border:1px solid #ddd;background:#f1ece6;outline:none;font-size:14px;">
                    <small style="color:#8b6b55;">Auto calculated from all color stock.</small>
                </div>

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Material</label>
                    <input
                        type="text"
                        name="material"
                        value="<?= h($product['material'] ?? '') ?>"
                        style="padding:13px 14px;border-radius:14px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;font-size:14px;">
                </div>

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Status</label>
                    <select
                        name="status"
                        style="padding:13px 14px;border-radius:14px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;font-size:14px;">
                        <option value="active" <?= (($product['status'] ?? 'active') === 'active') ? 'selected' : '' ?>>Active</option>
                        <option value="disabled" <?= (($product['status'] ?? '') === 'disabled') ? 'selected' : '' ?>>Disabled</option>
                    </select>
                </div>

                <div style="display:flex;flex-direction:column;gap:8px;grid-column:1 / -1;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Description</label>
                    <textarea
                        name="description"
                        style="min-height:120px;padding:13px 14px;border-radius:14px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;font-size:14px;resize:vertical;"><?= h($product['description'] ?? '') ?></textarea>
                </div>

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Current Main Image</label>
                    <?php if (!empty($product['image_path'])): ?>
                        <img
                            src="../../<?= h(ltrim(normalizeDbPath((string)$product['image_path']), '/')) ?>"
                            alt="Product"
                            style="width:120px;height:120px;object-fit:cover;border-radius:12px;border:1px solid #eadfd4;background:#fff;">
                    <?php else: ?>
                        <div style="width:120px;height:120px;display:flex;align-items:center;justify-content:center;border-radius:12px;border:1px solid #eadfd4;background:#faf7f4;color:#999;">
                            No Image
                        </div>
                    <?php endif; ?>
                </div>

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Replace Main Image</label>
                    <input
                        type="file"
                        name="image_path"
                        accept=".jpg,.jpeg,.png,.webp"
                        style="padding:12px;border-radius:12px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;font-size:14px;">
                </div>

                <div style="display:flex;align-items:center;gap:10px;grid-column:1 / -1;">
                    <input
                        type="checkbox"
                        id="on_sale"
                        name="on_sale"
                        <?= !empty($product['on_sale']) ? 'checked' : '' ?>
                        style="width:18px;height:18px;">
                    <label for="on_sale" style="font-size:14px;font-weight:700;color:#5f4634;">Product is on sale</label>
                </div>
            </div>

            <!-- GALLERY -->
            <div style="margin-top:28px;padding-top:20px;border-top:1px solid #eadfd4;">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
                    <h3 style="margin:0;color:#5f4634;">Product Gallery Images</h3>
                </div>

                <?php if (!empty($productGallery)): ?>
                    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:16px;margin-bottom:16px;">
                        <?php foreach ($productGallery as $gallery): ?>
                            <div style="border:1px solid #eadfd4;border-radius:12px;padding:10px;background:#fff;">
                                <img
                                    src="../../<?= h(ltrim(normalizeDbPath((string)$gallery['image_path']), '/')) ?>"
                                    alt="Gallery Image"
                                    style="width:100%;height:100px;object-fit:cover;border-radius:10px;margin-bottom:10px;">
                                <label style="display:flex;align-items:center;gap:6px;font-size:13px;color:#7a5c47;">
                                    <input type="checkbox" name="delete_gallery_id[]" value="<?= (int)$gallery['id'] ?>">
                                    Remove
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div style="margin-bottom:16px;color:#8b6b55;font-size:14px;">No gallery images yet.</div>
                <?php endif; ?>

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Add Gallery Images</label>
                    <input
                        type="file"
                        name="gallery_images[]"
                        accept=".jpg,.jpeg,.png,.webp"
                        multiple
                        style="padding:12px;border-radius:12px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;font-size:14px;">
                    <small style="color:#8b6b55;">You can select multiple gallery pictures at once.</small>
                </div>
            </div>

            <!-- COLOR STOCK -->
            <div style="margin-top:28px;padding-top:20px;border-top:1px solid #eadfd4;">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
                    <h3 style="margin:0;color:#5f4634;">Color Stock Control</h3>
                    <button type="button" class="btn btn-primary" onclick="addColorRow()">
                        <i class="fa-solid fa-plus"></i> Add Color
                    </button>
                </div>

                <div style="overflow:auto;">
                    <table style="width:100%;border-collapse:collapse;min-width:950px;">
                        <thead>
                            <tr style="background:#f9f5f1;border-bottom:1px solid #e8d8c8;">
                                <th style="padding:12px;text-align:left;">Delete</th>
                                <th style="padding:12px;text-align:left;">Color Name</th>
                                <th style="padding:12px;text-align:left;">Color Code</th>
                                <th style="padding:12px;text-align:left;">Image</th>
                                <th style="padding:12px;text-align:left;">Replace / Upload</th>
                                <th style="padding:12px;text-align:left;">Stock</th>
                            </tr>
                        </thead>
                        <tbody id="colorTableBody">
                            <?php foreach ($productColors as $color): ?>
                                <tr>
                                    <td style="padding:12px;border-bottom:1px solid #f1e7dd;">
                                        <label style="display:flex;align-items:center;gap:6px;">
                                            <input type="checkbox" name="delete_color_id[]" value="<?= h($color['id']) ?>">
                                            Remove
                                        </label>
                                        <input type="hidden" name="existing_color_id[]" value="<?= h($color['id']) ?>">
                                        <input type="hidden" name="existing_color_current_image[]" value="<?= h($color['image_path'] ?? '') ?>">
                                    </td>

                                    <td style="padding:12px;border-bottom:1px solid #f1e7dd;">
                                        <input type="text" name="existing_color_name[]" value="<?= h($color['color_name'] ?? '') ?>" style="width:100%;padding:10px;border-radius:10px;border:1px solid #ddd;">
                                    </td>

                                    <td style="padding:12px;border-bottom:1px solid #f1e7dd;">
                                        <input type="text" name="existing_color_code[]" value="<?= h($color['color_code'] ?? '') ?>" placeholder="#000000" style="width:100%;padding:10px;border-radius:10px;border:1px solid #ddd;">
                                    </td>

                                    <td style="padding:12px;border-bottom:1px solid #f1e7dd;">
                                        <?php if (!empty($color['image_path'])): ?>
                                            <img src="../../<?= h(ltrim(normalizeDbPath((string)$color['image_path']), '/')) ?>" alt="Color Image" style="width:56px;height:56px;object-fit:cover;border-radius:10px;border:1px solid #ddd;">
                                        <?php else: ?>
                                            <div style="width:56px;height:56px;display:flex;align-items:center;justify-content:center;border-radius:10px;border:1px solid #ddd;background:#faf7f4;color:#999;font-size:12px;">
                                                No Image
                                            </div>
                                        <?php endif; ?>
                                    </td>

                                    <td style="padding:12px;border-bottom:1px solid #f1e7dd;">
                                        <input type="file" name="existing_color_image[]" accept=".jpg,.jpeg,.png,.webp" style="width:100%;">
                                    </td>

                                    <td style="padding:12px;border-bottom:1px solid #f1e7dd;">
                                        <input type="number" min="0" name="existing_color_stock[]" value="<?= h($color['stock'] ?? '0') ?>" style="width:100%;padding:10px;border-radius:10px;border:1px solid #ddd;">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div style="margin-top:14px;color:#8b6b55;font-size:14px;">
                    Product total stock will automatically follow the sum of all color stock.
                </div>
            </div>

            <div style="margin-top:24px;display:flex;gap:12px;flex-wrap:wrap;">
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-floppy-disk"></i> Save Changes
                </button>

                <a href="manage_product.php" class="btn btn-secondary">
                    Cancel
                </a>
            </div>
        </form>
    </div>
</div>

<script>
const categoryMap = <?= json_encode($categoryOptions) ?>;
const currentSubCategory = <?= json_encode($product['sub_category'] ?? '') ?>;

function updateSubcategories() {
    const category = document.getElementById('categorySelect').value;
    const subSelect = document.getElementById('subCategorySelect');
    const options = categoryMap[category] || [];

    subSelect.innerHTML = '';

    options.forEach(function(sub) {
        const opt = document.createElement('option');
        opt.value = sub;
        opt.textContent = sub;
        if (sub === currentSubCategory) {
            opt.selected = true;
        }
        subSelect.appendChild(opt);
    });
}

function addColorRow() {
    const tbody = document.getElementById('colorTableBody');
    const tr = document.createElement('tr');

    tr.innerHTML = `
        <td style="padding:12px;border-bottom:1px solid #f1e7dd;">
            <span style="color:#8b6b55;">New</span>
        </td>
        <td style="padding:12px;border-bottom:1px solid #f1e7dd;">
            <input type="text" name="new_color_name[]" placeholder="Color name" style="width:100%;padding:10px;border-radius:10px;border:1px solid #ddd;">
        </td>
        <td style="padding:12px;border-bottom:1px solid #f1e7dd;">
            <input type="text" name="new_color_code[]" placeholder="#000000" style="width:100%;padding:10px;border-radius:10px;border:1px solid #ddd;">
        </td>
        <td style="padding:12px;border-bottom:1px solid #f1e7dd;">
            <div style="width:56px;height:56px;display:flex;align-items:center;justify-content:center;border-radius:10px;border:1px solid #ddd;background:#faf7f4;color:#999;font-size:12px;">
                New
            </div>
        </td>
        <td style="padding:12px;border-bottom:1px solid #f1e7dd;">
            <input type="file" name="new_color_image[]" accept=".jpg,.jpeg,.png,.webp" style="width:100%;">
        </td>
        <td style="padding:12px;border-bottom:1px solid #f1e7dd;">
            <input type="number" min="0" name="new_color_stock[]" value="0" style="width:100%;padding:10px;border-radius:10px;border:1px solid #ddd;">
        </td>
    `;

    tbody.appendChild(tr);
}

updateSubcategories();
</script>

<?php include "../_foot_panel.php"; ?>