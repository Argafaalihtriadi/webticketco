<?php
header('Content-Type: application/json');
include "config/db.php";

if (!isset($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'Sesi habis']);
    exit;
}

$userId = $_SESSION['user']['id'];

// Update last_active untuk user yang sedang login (heartbeat)
$stmt = $conn->prepare("UPDATE users SET last_active = NOW() WHERE id = ?");
if ($stmt) {
    $stmt->bind_param("i", $userId);
    $stmt->execute();
}

// Ambil semua support beserta status online (aktif dalam 5 menit terakhir)
$online = [];
$res = $conn->query("SELECT username, IF(last_active >= (NOW() - INTERVAL 5 MINUTE), 1, 0) AS online FROM users WHERE role='support' ORDER BY username");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $online[] = [
            'username' => $row['username'],
            'online' => (bool)$row['online']
        ];
    }
}

echo json_encode(['status' => 'success', 'data' => $online]);
