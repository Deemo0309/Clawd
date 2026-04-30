<?php
session_start();
require_once "../../dbconnect.php";

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'Admin') {
    header("Location: ../login.php");
    exit();
}

$id = (int)($_GET['id'] ?? 0);
$action = $_GET['action'] ?? '';

if ($id <= 0 || !in_array($action, ['enable', 'disable'])) {
    header("Location: /page/member/dashboard.php");
    exit();
}

$newStatus = ($action === 'disable') ? 'disabled' : 'active';

try {
    $stmt = $pdo->prepare("UPDATE product SET status = ? WHERE id = ?");
    $stmt->execute([$newStatus, $id]);

    header("Location: /page/member/dashboard.php");
    exit();
} catch (PDOException $e) {
    die("Error updating product status: " . $e->getMessage());
}