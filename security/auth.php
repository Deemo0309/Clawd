<?php
session_start();

if (!isset($_SESSION['user_id']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'Guest')) {
    header("Location: security/login.php");
    exit();
}
?>