<?php
include '../dbconnect.php';
session_start();

// ===== Get product ID =====
$id = $_POST['id'] ?? null;
if (!$id) die("Product ID missing.");

// ===== Fetch existing product =====
$stmt = $conn->prepare("SELECT * FROM product WHERE id=?");
$stmt->execute([$id]);
$product = $stmt->fetch();
if (!$product) die("Product not found.");

// ===== Fields =====
$product_name = !empty($_POST['product_name']) ? $_POST['product_name'] : $product['product_name'];
$category     = !empty($_POST['category']) ? $_POST['category'] : $product['category'];
$subcategory  = !empty($_POST['sub_category']) ? $_POST['sub_category'] : $product['sub_category'];
$price        = isset($_POST['price']) && $_POST['price'] !== '' ? $_POST['price'] : $product['price'];
$stock        = isset($_POST['stock']) && $_POST['stock'] !== '' ? $_POST['stock'] : $product['stock'];

// ===== Handle main image =====
$main_image_path = $product['image_path'];
if (!empty($_FILES['image']['name'])) {
    $imgName = $_FILES['image']['name'];
    $imgTmp  = $_FILES['image']['tmp_name'];
    $ext     = pathinfo($imgName, PATHINFO_EXTENSION);
    $newName = 'uploads/' . uniqid() . '.' . $ext;
    if (move_uploaded_file($imgTmp, '../' . $newName)) {
        $main_image_path = $newName;
        // unlink('../'.$product['image_path']); // optional: delete old main image
    }
}

// ===== Handle hover image =====
$hover_image_path = $product['hover_image'] ?? $main_image_path;
if (!empty($_FILES['hover_image']['name'])) {
    $hoverName = $_FILES['hover_image']['name'];
    $hoverTmp  = $_FILES['hover_image']['tmp_name'];
    $extHover  = pathinfo($hoverName, PATHINFO_EXTENSION);
    $newHover  = 'uploads/' . uniqid() . '.' . $extHover;
    if (move_uploaded_file($hoverTmp, '../' . $newHover)) {
        $hover_image_path = $newHover;
        // unlink('../'.$product['hover_image']); // optional: delete old hover image
    }
}

// ===== Update product table =====
$updateStmt = $conn->prepare("
    UPDATE product 
    SET product_name=?, category=?, sub_category=?, price=?, stock=?, image_path=?, hover_image=? 
    WHERE id=?
");
$updateStmt->execute([
    $product_name,
    $category,
    $subcategory,
    $price,
    $stock,
    $main_image_path,
    $hover_image_path,
    $id
]);

// ===== Handle deleted extra images =====
if (!empty($_POST['deleted_extra_images'])) {
    $deletedImages = explode(',', $_POST['deleted_extra_images']);
    $stmtDel = $conn->prepare("DELETE FROM product_images WHERE image_path = ?");
    foreach ($deletedImages as $img) {
        $stmtDel->execute([$img]);
        // Optional: delete actual file from server
        if (file_exists('../' . $img)) unlink('../' . $img);
    }
}

// ===== Handle new extra images =====
if (!empty($_FILES['extra_images']['name'][0])) {
    $extraFiles = $_FILES['extra_images'];
    for ($i = 0; $i < count($extraFiles['name']); $i++) {
        $name = $extraFiles['name'][$i];
        $tmp  = $extraFiles['tmp_name'][$i];
        $ext  = pathinfo($name, PATHINFO_EXTENSION);
        $newExtra = 'uploads/' . uniqid() . '.' . $ext;
        if (move_uploaded_file($tmp, '../' . $newExtra)) {
            $stmtExtra = $conn->prepare("INSERT INTO product_images (product_id, image_path) VALUES (?, ?)");
            $stmtExtra->execute([$id, $newExtra]);
        }
    }
}

// ===== Redirect with success toast =====
header("Location: edit_product.php?id=$id&success=1");
exit;
?>