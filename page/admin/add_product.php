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

$error = '';
$success = '';

$categoryOptions = [
    'sofa' => ['1-seater', '2-seater', '3-seater', '4-seater', 'sectionals', 'recliner', 'ottoman'],
    'chair' => ['bean bags', 'bar and counter stools'],
    'table' => ['coffee table', 'dining table', 'side table'],
    'bed' => ['bed frames', 'mattress', 'pillows and bolsters'],
    'slideboard' => ['slideboard']
];

$formData = [
    'product_name' => '',
    'category' => 'sofa',
    'sub_category' => '1-seater',
    'price' => '',
    'stock' => '0',
    'material' => '',
    'description' => '',
    'status' => 'active',
    'on_sale' => 0,
    'sales' => 0,
    'views' => 0
];

function h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function uploadImageFile(array $fileInfo, string $prefix, string $uploadDirAbs, string $uploadDirDb): string {
    $tmp = $fileInfo['tmp_name'] ?? '';
    $name = $fileInfo['name'] ?? '';
    $error = $fileInfo['error'] ?? UPLOAD_ERR_OK;
    $size = (int)($fileInfo['size'] ?? 0);

    if ($error !== UPLOAD_ERR_OK) {
        throw new Exception("Failed to upload image. Upload error code: " . $error);
    }

    if ($tmp === '' || $name === '' || $size <= 0) {
        throw new Exception("Invalid upload file.");
    }

    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        throw new Exception("Only JPG, JPEG, PNG and WEBP files are allowed.");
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
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS product_images (
            id INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT NOT NULL,
            image_path VARCHAR(255) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS product_colors (
            id INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT NOT NULL,
            color_name VARCHAR(100) NOT NULL,
            color_code VARCHAR(30) DEFAULT '',
            image_path VARCHAR(255) DEFAULT '',
            stock INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $formData['product_name'] = trim($_POST['product_name'] ?? '');
        $formData['category'] = strtolower(trim($_POST['category'] ?? ''));
        $formData['sub_category'] = trim($_POST['sub_category'] ?? '');
        $formData['price'] = trim($_POST['price'] ?? '0');
        $formData['material'] = trim($_POST['material'] ?? '');
        $formData['description'] = trim($_POST['description'] ?? '');
        $formData['status'] = strtolower(trim($_POST['status'] ?? 'active'));
        $formData['on_sale'] = isset($_POST['on_sale']) ? 1 : 0;
        $formData['sales'] = trim($_POST['sales'] ?? '0');
        $formData['views'] = trim($_POST['views'] ?? '0');

        if ($formData['product_name'] === '') {
            throw new Exception("Product name is required.");
        }

        if (!array_key_exists($formData['category'], $categoryOptions)) {
            throw new Exception("Invalid category selected.");
        }

        if (!in_array($formData['sub_category'], $categoryOptions[$formData['category']], true)) {
            throw new Exception("Invalid sub category for selected category.");
        }

        if (!is_numeric($formData['price']) || (float)$formData['price'] < 0) {
            throw new Exception("Price must be a valid positive number.");
        }

        if (!in_array($formData['status'], ['active', 'disabled'], true)) {
            throw new Exception("Invalid status selected.");
        }

        if (!is_numeric($formData['sales']) || (int)$formData['sales'] < 0) {
            throw new Exception("Sales must be a valid non-negative number.");
        }

        if (!is_numeric($formData['views']) || (int)$formData['views'] < 0) {
            throw new Exception("Views must be a valid non-negative number.");
        }

        $colorNames  = $_POST['color_name'] ?? [];
        $colorCodes  = $_POST['color_code'] ?? [];
        $colorStocks = $_POST['color_stock'] ?? [];

        $totalColorStock = 0;
        $hasColorRow = false;

        foreach ($colorNames as $index => $colorNameRaw) {
            $colorName = trim($colorNameRaw ?? '');
            $colorCode = trim($colorCodes[$index] ?? '');
            $colorStock = (int)($colorStocks[$index] ?? 0);

            if ($colorName === '' && $colorCode === '' && $colorStock === 0) {
                continue;
            }

            $hasColorRow = true;

            if ($colorName === '') {
                throw new Exception("Color name cannot be empty.");
            }

            if ($colorStock < 0) {
                throw new Exception("Color stock cannot be negative.");
            }

            $totalColorStock += $colorStock;
        }

        $formData['stock'] = (string)$totalColorStock;

        $uploadedGalleryImages = [];

        if (isset($_FILES['gallery_images']) && isset($_FILES['gallery_images']['name']) && is_array($_FILES['gallery_images']['name'])) {
            foreach ($_FILES['gallery_images']['name'] as $index => $galleryName) {
                $galleryName = trim((string)$galleryName);

                if ($galleryName === '') {
                    continue;
                }

                $galleryError = $_FILES['gallery_images']['error'][$index] ?? UPLOAD_ERR_NO_FILE;
                if ($galleryError === UPLOAD_ERR_NO_FILE) {
                    continue;
                }

                $fileInfo = [
                    'name' => $_FILES['gallery_images']['name'][$index],
                    'tmp_name' => $_FILES['gallery_images']['tmp_name'][$index],
                    'error' => $_FILES['gallery_images']['error'][$index],
                    'size' => $_FILES['gallery_images']['size'][$index]
                ];

                $galleryPath = uploadImageFile(
                    $fileInfo,
                    'product_gallery',
                    "../../uploads/product_gallery",
                    "uploads/product_gallery"
                );

                $uploadedGalleryImages[] = $galleryPath;
            }
        }

        if (empty($uploadedGalleryImages)) {
            throw new Exception("Please upload at least one gallery image.");
        }

        $mainImage = $uploadedGalleryImages[0];

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            INSERT INTO product (
                product_name,
                category,
                sub_category,
                price,
                stock,
                material,
                description,
                status,
                on_sale,
                sales,
                views,
                image_path
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $formData['product_name'],
            $formData['category'],
            $formData['sub_category'],
            (float)$formData['price'],
            (int)$formData['stock'],
            $formData['material'],
            $formData['description'],
            $formData['status'],
            (int)$formData['on_sale'],
            (int)$formData['sales'],
            (int)$formData['views'],
            $mainImage
        ]);

        $productId = $pdo->lastInsertId();

        $stmtGallery = $pdo->prepare("
            INSERT INTO product_images (product_id, image_path)
            VALUES (?, ?)
        ");

        foreach ($uploadedGalleryImages as $galleryPath) {
            $stmtGallery->execute([$productId, $galleryPath]);
        }

        if ($hasColorRow) {
            $stmtColor = $pdo->prepare("
                INSERT INTO product_colors (product_id, color_name, color_code, image_path, stock)
                VALUES (?, ?, ?, ?, ?)
            ");

            foreach ($colorNames as $index => $colorNameRaw) {
                $colorName = trim($colorNameRaw ?? '');
                $colorCode = trim($colorCodes[$index] ?? '');
                $colorStock = (int)($colorStocks[$index] ?? 0);

                if ($colorName === '' && $colorCode === '' && $colorStock === 0) {
                    continue;
                }

                $colorImagePath = '';

                if (
                    isset($_FILES['color_image']['name'][$index]) &&
                    !empty($_FILES['color_image']['name'][$index]) &&
                    ($_FILES['color_image']['error'][$index] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
                ) {
                    $fileInfo = [
                        'name' => $_FILES['color_image']['name'][$index],
                        'tmp_name' => $_FILES['color_image']['tmp_name'][$index],
                        'error' => $_FILES['color_image']['error'][$index],
                        'size' => $_FILES['color_image']['size'][$index]
                    ];

                    $colorImagePath = uploadImageFile(
                        $fileInfo,
                        'product_color_' . $productId . '_' . $index,
                        "../../uploads/product_colors",
                        "uploads/product_colors"
                    );
                }

                $stmtColor->execute([
                    $productId,
                    $colorName,
                    $colorCode,
                    $colorImagePath,
                    $colorStock
                ]);
            }
        }

        $pdo->commit();

        $success = "Product added successfully.";

        $formData = [
            'product_name' => '',
            'category' => 'sofa',
            'sub_category' => '1-seater',
            'price' => '',
            'stock' => '0',
            'material' => '',
            'description' => '',
            'status' => 'active',
            'on_sale' => 0,
            'sales' => 0,
            'views' => 0
        ];
    }
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $error = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Product - FurniHome</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body style="margin:0;background:#f8f4ef;font-family:'Segoe UI',sans-serif;color:#222;">

<div style="display:flex;min-height:100vh;">

    <aside style="
        width:285px;
        min-height:100vh;
        background:linear-gradient(180deg,#4a2a18 0%, #6b2c00 55%, #7a3a12 100%);
        color:#fff;
        padding:22px 18px;
        box-sizing:border-box;
        box-shadow:8px 0 24px rgba(0,0,0,0.08);
    ">
        <div style="
            display:flex;
            align-items:center;
            gap:14px;
            margin-bottom:26px;
            padding-bottom:18px;
            border-bottom:1px solid rgba(255,255,255,0.12);
        ">
            <div style="
                width:48px;height:48px;border-radius:16px;
                background:rgba(255,255,255,0.14);
                display:flex;align-items:center;justify-content:center;
                color:#ffd8b2;font-size:20px;
            ">
                <i class="fa-solid fa-house"></i>
            </div>

            <div style="display:flex;flex-direction:column;line-height:1.2;">
                <strong style="font-size:22px;font-weight:800;color:#fff;">FurniHome</strong>
                <span style="font-size:12px;font-weight:700;color:#f5d2b1;letter-spacing:1px;">
                    ADMIN PANEL
                </span>
            </div>
        </div>

        <nav style="display:flex;flex-direction:column;gap:10px;">
            <a href="../member/dashboard.php" style="
                display:flex;align-items:center;gap:12px;
                padding:13px 14px;border-radius:16px;
                color:rgba(255,255,255,0.92);text-decoration:none;font-size:15px;font-weight:600;
            ">
                <i class="fa-solid fa-gauge-high" style="width:18px;text-align:center;color:#ffe7d1;"></i>
                <span>Dashboard</span>
            </a>

            <a href="list.php" style="
                display:flex;align-items:center;gap:12px;
                padding:13px 14px;border-radius:16px;
                color:rgba(255,255,255,0.92);text-decoration:none;font-size:15px;font-weight:600;
            ">
                <i class="fa-solid fa-users" style="width:18px;text-align:center;color:#ffe7d1;"></i>
                <span>Manage Member</span>
            </a>

            <a href="manage_product.php" style="
                display:flex;align-items:center;gap:12px;
                padding:13px 14px;border-radius:16px;
                background:linear-gradient(135deg,#fff 0%,#f7efe8 100%);
                color:#6b2c00;text-decoration:none;font-size:15px;font-weight:700;
                box-shadow:0 10px 22px rgba(0,0,0,0.14);
            ">
                <i class="fa-solid fa-boxes-stacked" style="width:18px;text-align:center;color:#6b2c00;"></i>
                <span>Manage Product</span>
            </a>

            <a href="../../logout.php" style="
                display:flex;align-items:center;gap:12px;
                padding:13px 14px;border-radius:16px;
                color:rgba(255,255,255,0.92);text-decoration:none;font-size:15px;font-weight:600;
                background:rgba(255,255,255,0.08);margin-top:8px;
            ">
                <i class="fa-solid fa-right-from-bracket" style="width:18px;text-align:center;color:#ffe7d1;"></i>
                <span>Logout</span>
            </a>
        </nav>
    </aside>

    <main style="flex:1;padding:24px 26px;overflow:auto;">
        <div style="
            display:flex;justify-content:space-between;align-items:center;gap:16px;
            background:#fff;border:1px solid #eee4d8;border-radius:22px;
            padding:18px 22px;margin-bottom:22px;box-shadow:0 8px 20px rgba(0,0,0,0.04);
        ">
            <h1 style="margin:0;font-size:30px;font-weight:800;color:#111;">Add Product</h1>

            <a href="manage_product.php" style="
                display:inline-flex;align-items:center;gap:8px;
                padding:12px 16px;border-radius:12px;
                background:#f5ede6;color:#6b2c00;text-decoration:none;font-weight:700;border:1px solid #e6d3c2;
            ">
                <i class="fa-solid fa-arrow-left"></i> Back
            </a>
        </div>

        <?php if ($error): ?>
            <div style="background:#fff1f1;color:#b42318;border:1px solid #f2b2b2;border-radius:14px;padding:14px 16px;margin-bottom:20px;">
                <?= h($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div style="background:#ecfdf3;color:#027a48;border:1px solid #abefc6;border-radius:14px;padding:14px 16px;margin-bottom:20px;">
                <?= h($success) ?>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" style="
            background:#fff;border:1px solid #eee4d8;border-radius:20px;
            padding:24px;box-shadow:0 8px 20px rgba(0,0,0,0.04);
        ">
            <div style="display:grid;grid-template-columns:repeat(2,minmax(280px,1fr));gap:18px;">

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Product Name</label>
                    <input type="text" name="product_name" value="<?= h($formData['product_name']) ?>" required
                        style="padding:13px 14px;border-radius:14px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;font-size:14px;">
                </div>

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Category</label>
                    <select name="category" id="categorySelect" onchange="updateSubcategories()"
                        style="padding:13px 14px;border-radius:14px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;font-size:14px;">
                        <?php foreach ($categoryOptions as $cat => $subs): ?>
                            <option value="<?= h($cat) ?>" <?= ($formData['category'] === $cat) ? 'selected' : '' ?>>
                                <?= h(ucfirst($cat)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Sub Category</label>
                    <select name="sub_category" id="subCategorySelect"
                        style="padding:13px 14px;border-radius:14px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;font-size:14px;">
                    </select>
                </div>

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Price</label>
                    <input type="number" name="price" step="0.01" min="0" value="<?= h((string)$formData['price']) ?>"
                        style="padding:13px 14px;border-radius:14px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;font-size:14px;">
                </div>

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Total Stock</label>
                    <input type="text" id="totalStock" name="stock" value="<?= h((string)$formData['stock']) ?>" readonly
                        style="padding:13px 14px;border-radius:14px;border:1px solid #ddd;background:#f1ece6;outline:none;font-size:14px;">
                    <small style="color:#8b6b55;">Auto calculated from all color stock.</small>
                </div>

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Material</label>
                    <input type="text" name="material" value="<?= h($formData['material']) ?>"
                        style="padding:13px 14px;border-radius:14px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;font-size:14px;">
                </div>

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Status</label>
                    <select name="status"
                        style="padding:13px 14px;border-radius:14px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;font-size:14px;">
                        <option value="active" <?= ($formData['status'] === 'active') ? 'selected' : '' ?>>Active</option>
                        <option value="disabled" <?= ($formData['status'] === 'disabled') ? 'selected' : '' ?>>Disabled</option>
                    </select>
                </div>

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Sales</label>
                    <input type="number" name="sales" min="0" value="<?= h((string)$formData['sales']) ?>"
                        style="padding:13px 14px;border-radius:14px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;font-size:14px;">
                </div>

                <div style="display:flex;flex-direction:column;gap:8px;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Views</label>
                    <input type="number" name="views" min="0" value="<?= h((string)$formData['views']) ?>"
                        style="padding:13px 14px;border-radius:14px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;font-size:14px;">
                </div>

                <div style="display:flex;flex-direction:column;gap:8px;grid-column:1 / -1;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Description</label>
                    <textarea name="description"
                        style="min-height:120px;padding:13px 14px;border-radius:14px;border:1px solid #e6d3c2;background:#faf7f4;outline:none;font-size:14px;resize:vertical;"><?= h($formData['description']) ?></textarea>
                </div>

                <div style="display:flex;flex-direction:column;gap:12px;grid-column:1 / -1;">
                    <label style="font-size:14px;font-weight:700;color:#5f4634;">Product Gallery Images</label>

                    <div id="galleryInputWrap" style="display:flex;flex-direction:column;gap:12px;">
                        <div class="gallery-input-row" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:12px;border:1px solid #e6d3c2;border-radius:14px;background:#faf7f4;">
                            <input
                                type="file"
                                name="gallery_images[]"
                                accept=".jpg,.jpeg,.png,.webp"
                                onchange="previewSingleImage(this)"
                                style="flex:1;min-width:240px;padding:10px;border-radius:10px;border:1px solid #ddd;background:#fff;">

                            <button type="button" onclick="removeGalleryRow(this)" style="
                                background:#fbe9e7;
                                color:#b42318;
                                border:1px solid #f2b2b2;
                                padding:10px 14px;
                                border-radius:10px;
                                font-weight:700;
                                cursor:pointer;
                            ">
                                Remove
                            </button>

                            <div class="gallery-preview-box" style="
                                width:90px;
                                height:90px;
                                border:1px dashed #d3b9a2;
                                border-radius:12px;
                                display:flex;
                                align-items:center;
                                justify-content:center;
                                overflow:hidden;
                                background:#fff;
                                color:#999;
                                font-size:12px;
                            ">
                                Preview
                            </div>
                        </div>
                    </div>

                    <div>
                        <button type="button" onclick="addGalleryRow()" style="
                            padding:12px 16px;
                            border:none;
                            border-radius:12px;
                            background:#6b2c00;
                            color:#fff;
                            font-weight:700;
                            cursor:pointer;
                        ">
                            <i class="fa-solid fa-plus"></i> Add More Photo
                        </button>
                    </div>

                    <small style="color:#8b6b55;">
                        First gallery image will become the main product image.
                    </small>
                </div>

                <div style="margin-top:28px;padding-top:20px;border-top:1px solid #eadfd4;grid-column:1 / -1;">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
                        <h3 style="margin:0;color:#5f4634;">Color Stock Control</h3>
                        <button type="button" onclick="addColorRow()" style="
                            padding:12px 16px;
                            border:none;
                            border-radius:12px;
                            background:#1677ff;
                            color:#fff;
                            font-weight:700;
                            cursor:pointer;
                        ">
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
                                    <th style="padding:12px;text-align:left;">Upload</th>
                                    <th style="padding:12px;text-align:left;">Stock</th>
                                </tr>
                            </thead>
                            <tbody id="colorTableBody"></tbody>
                        </table>
                    </div>

                    <div style="margin-top:14px;color:#8b6b55;font-size:14px;">
                        Product total stock will automatically follow the sum of all color stock.
                    </div>
                </div>

                <div style="display:flex;align-items:center;gap:10px;">
                    <input type="checkbox" id="on_sale" name="on_sale" <?= !empty($formData['on_sale']) ? 'checked' : '' ?>
                        style="width:18px;height:18px;">
                    <label for="on_sale" style="font-size:14px;font-weight:700;color:#5f4634;">Product is on sale</label>
                </div>
            </div>

            <div style="margin-top:24px;display:flex;gap:12px;flex-wrap:wrap;">
                <button type="submit" style="
                    padding:13px 20px;border:none;border-radius:14px;
                    background:#6b2c00;color:#fff;font-weight:700;cursor:pointer;
                ">
                    <i class="fa-solid fa-plus"></i> Add Product
                </button>

                <a href="manage_product.php" style="
                    padding:13px 20px;border-radius:14px;
                    background:#f5ede6;color:#6b2c00;text-decoration:none;font-weight:700;border:1px solid #e6d3c2;
                ">
                    Cancel
                </a>
            </div>
        </form>
    </main>
</div>

<script>
const categoryMap = <?= json_encode($categoryOptions) ?>;
const currentSubCategory = <?= json_encode($formData['sub_category']) ?>;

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

function previewSingleImage(input) {
    const previewBox = input.closest('.gallery-input-row').querySelector('.gallery-preview-box');
    previewBox.innerHTML = '';

    if (!input.files || !input.files[0]) {
        previewBox.textContent = 'Preview';
        return;
    }

    const file = input.files[0];
    const reader = new FileReader();

    reader.onload = function(e) {
        const img = document.createElement('img');
        img.src = e.target.result;
        img.style.width = '100%';
        img.style.height = '100%';
        img.style.objectFit = 'cover';
        previewBox.appendChild(img);
    };

    reader.readAsDataURL(file);
}

function addGalleryRow() {
    const wrap = document.getElementById('galleryInputWrap');

    const row = document.createElement('div');
    row.className = 'gallery-input-row';
    row.style.display = 'flex';
    row.style.alignItems = 'center';
    row.style.gap = '12px';
    row.style.flexWrap = 'wrap';
    row.style.padding = '12px';
    row.style.border = '1px solid #e6d3c2';
    row.style.borderRadius = '14px';
    row.style.background = '#faf7f4';

    row.innerHTML = `
        <input
            type="file"
            name="gallery_images[]"
            accept=".jpg,.jpeg,.png,.webp"
            onchange="previewSingleImage(this)"
            style="flex:1;min-width:240px;padding:10px;border-radius:10px;border:1px solid #ddd;background:#fff;"
        >

        <button type="button" onclick="removeGalleryRow(this)" style="
            background:#fbe9e7;
            color:#b42318;
            border:1px solid #f2b2b2;
            padding:10px 14px;
            border-radius:10px;
            font-weight:700;
            cursor:pointer;
        ">
            Remove
        </button>

        <div class="gallery-preview-box" style="
            width:90px;
            height:90px;
            border:1px dashed #d3b9a2;
            border-radius:12px;
            display:flex;
            align-items:center;
            justify-content:center;
            overflow:hidden;
            background:#fff;
            color:#999;
            font-size:12px;
        ">
            Preview
        </div>
    `;

    wrap.appendChild(row);
}

function removeGalleryRow(button) {
    const wrap = document.getElementById('galleryInputWrap');
    const rows = wrap.querySelectorAll('.gallery-input-row');

    if (rows.length === 1) {
        const input = rows[0].querySelector('input[type="file"]');
        const preview = rows[0].querySelector('.gallery-preview-box');
        input.value = '';
        preview.innerHTML = 'Preview';
        return;
    }

    button.closest('.gallery-input-row').remove();
}

function addColorRow() {
    const tbody = document.getElementById('colorTableBody');
    const tr = document.createElement('tr');

    tr.innerHTML = `
        <td style="padding:12px;border-bottom:1px solid #f1e7dd;">
            <button type="button" onclick="removeColorRow(this)" style="
                background:#fbe9e7;
                color:#b42318;
                border:1px solid #f2b2b2;
                padding:8px 12px;
                border-radius:10px;
                font-weight:700;
                cursor:pointer;
            ">
                Remove
            </button>
        </td>

        <td style="padding:12px;border-bottom:1px solid #f1e7dd;">
            <input type="text" name="color_name[]" placeholder="Color name"
                style="width:100%;padding:10px;border-radius:10px;border:1px solid #ddd;">
        </td>

        <td style="padding:12px;border-bottom:1px solid #f1e7dd;">
            <input type="text" name="color_code[]" placeholder="#000000"
                style="width:100%;padding:10px;border-radius:10px;border:1px solid #ddd;">
        </td>

        <td style="padding:12px;border-bottom:1px solid #f1e7dd;">
            <div class="color-preview-box" style="
                width:56px;height:56px;display:flex;align-items:center;justify-content:center;
                border-radius:10px;border:1px solid #ddd;background:#faf7f4;color:#999;font-size:12px;overflow:hidden;
            ">
                No Image
            </div>
        </td>

        <td style="padding:12px;border-bottom:1px solid #f1e7dd;">
            <input type="file" name="color_image[]" accept=".jpg,.jpeg,.png,.webp"
                onchange="previewColorImage(this)" style="width:100%;">
        </td>

        <td style="padding:12px;border-bottom:1px solid #f1e7dd;">
            <input type="number" min="0" name="color_stock[]" value="0"
                oninput="updateTotalStock()"
                style="width:100%;padding:10px;border-radius:10px;border:1px solid #ddd;">
        </td>
    `;

    tbody.appendChild(tr);
    updateTotalStock();
}

function removeColorRow(button) {
    button.closest('tr').remove();
    updateTotalStock();
}

function updateTotalStock() {
    let total = 0;
    document.querySelectorAll('input[name="color_stock[]"]').forEach(function(input) {
        total += parseInt(input.value || 0, 10);
    });
    document.getElementById('totalStock').value = total;
}

function previewColorImage(input) {
    const previewBox = input.closest('tr').querySelector('.color-preview-box');
    previewBox.innerHTML = '';

    if (!input.files || !input.files[0]) {
        previewBox.textContent = 'No Image';
        return;
    }

    const reader = new FileReader();
    reader.onload = function(e) {
        const img = document.createElement('img');
        img.src = e.target.result;
        img.style.width = '100%';
        img.style.height = '100%';
        img.style.objectFit = 'cover';
        previewBox.appendChild(img);
    };
    reader.readAsDataURL(input.files[0]);
}

updateSubcategories();
addColorRow();
</script>

</body>
</html>