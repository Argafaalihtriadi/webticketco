<?php
include "../config/db.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../index.php");
    exit;
}

$username = trim($_POST['username']);
$password = trim($_POST['password']);

$q = $conn->prepare("SELECT * FROM users WHERE username=?");
$q->bind_param("s", $username);
$q->execute();
$res = $q->get_result();
$row = $res->fetch_assoc(); // Ganti nama variabel agar tidak bentrok dengan $user di db.php

if ($row && password_verify($password, $row['password'])) {
    if (!isset($row['role']) || !$row['role']) {
        $row['role'] = 'user';
    }
    // Update last_active saat login
    $stmtActive = $conn->prepare("UPDATE users SET last_active = NOW() WHERE id = ?");
    if ($stmtActive) {
        $stmtActive->bind_param("i", $row['id']);
        $stmtActive->execute();
    }
    $_SESSION['user'] = $row;
    header("Location: ../dashboard.php");
    exit;
} else {
    $_SESSION['login_error'] = "Username atau password salah.";
    header("Location: ../index.php");
    exit;
}
