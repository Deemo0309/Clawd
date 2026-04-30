<?php
session_start();
include '../dbconnect.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $product_name = trim($_POST['product_name']);
    $price = $_POST['price'];
    $category = strtolower(trim($_POST['category']));
    $sub_category = strtolower(trim($_POST['sub_category']));

    if (empty($product_name) || empty($price) || empty($category) || empty($sub_category)) {
        die("❌ Please fill in all fields");
    }

    if (!is_numeric($price)) {
        die("❌ Invalid price");
    }

    if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {

        $allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];

        if (!in_array($_FILES['image']['type'], $allowedTypes)) {
            die("❌ Only JPG, PNG, WEBP allowed");
        }

        $targetDir = "../uploads/";
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0777, true);
        }

        $image_name = time() . "_" . bin2hex(random_bytes(5)) . "_" . basename($_FILES['image']['name']);
        $targetFile = $targetDir . $image_name;

        if (move_uploaded_file($_FILES['image']['tmp_name'], $targetFile)) {
            $image_path = "uploads/" . $image_name;
        } else {
            die("❌ Failed to upload image");
        }

    } else {
        die("❌ No image uploaded");
    }

    $sql = "INSERT INTO product (product_name, category, sub_category, price, image_path)
            VALUES (:name, :category, :sub_category, :price, :image)";

    $stmt = $conn->prepare($sql);

    $stmt->bindParam(':name', $product_name);
    $stmt->bindParam(':category', $category);
    $stmt->bindParam(':sub_category', $sub_category);
    $stmt->bindParam(':price', $price);
    $stmt->bindParam(':image', $image_path);

    if ($stmt->execute()) {
        header("Location: admin.php");
        exit;
    } else {
        die("❌ Failed to insert product");
    }
}
?>