<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function redirect($url) {
    header("Location: $url");
    exit();
}

function temp($key) {
    $val = $_SESSION[$key] ?? null;
    unset($_SESSION[$key]);
    return $val;
}