<?php
header('Content-Type: application/json');
include "config/db.php";

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'support') {
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $role = trim($_POST['role'] ?? 'user');
    $department = trim($_POST['department'] ?? '');

    if (empty($username) || empty($password)) {
        echo json_encode(['status' => 'error', 'message' => 'Username dan Password wajib diisi']);
        exit;
    }

    // Cek username exist
    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) {
        echo json_encode(['status' => 'error', 'message' => 'Username sudah digunakan']);
        exit;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    
    $ins = $conn->prepare("INSERT INTO users (username, password, role, department) VALUES (?, ?, ?, ?)");
    $ins->bind_param("ssss", $username, $hash, $role, $department);
    
    if ($ins->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'User berhasil dibuat']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal membuat user: ' . $ins->error]);
    }
    exit;
}