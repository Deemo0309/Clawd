```php
<?php
include '../dbconnect.php';

if (!isset($_POST['id'], $_POST['image_path'])) {
    die("Invalid request");
}

$id = intval($_POST['id']);
$imagePath = $_POST['image_path'];


$file = "../" . $imagePath;
if (file_exists($file)) {
    unlink($file);
}

try {

  
    $stmt = $conn->prepare("DELETE FROM product WHERE id = :id");

    $stmt->execute([
        ':id' => $id
    ]);

    header("Location: admin.php");
    exit;

} catch (PDOException $e) {
    echo "Delete failed: " . $e->getMessage();
}
?>
```
