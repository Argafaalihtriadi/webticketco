<?php
include "config/db.php";

$messages = "CREATE TABLE IF NOT EXISTS messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id VARCHAR(30) NULL,
    user_id INT NOT NULL,
    message TEXT,
    file VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX(ticket_id)
)";

$tickets = "CREATE TABLE IF NOT EXISTS tickets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id VARCHAR(30) UNIQUE,
    code VARCHAR(30) UNIQUE,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    attachment VARCHAR(255) NULL,
    attachments TEXT NULL,
    status ENUM('open','closed') DEFAULT 'open',
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    closed_at TIMESTAMP NULL DEFAULT NULL
)";

$ok = true;
// Buat tabel users dasar jika belum ada (dengan role)
$users = "CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    role ENUM('user','support') NOT NULL DEFAULT 'user',
    password VARCHAR(255) NOT NULL,
    last_active TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)";
if (!$conn->query($users)) {
    echo "Error create users: " . $conn->error . "<br>";
    $ok = false;
}
if (!$conn->query($tickets)) {
    echo "Error create tickets: " . $conn->error . "<br>";
    $ok = false;
}
if (!$conn->query($messages)) {
    echo "Error create messages: " . $conn->error . "<br>";
    $ok = false;
}

if ($ok) {
    echo "バ. Struktur ticket & messages siap. Silakan hapus file ini dan buka dashboard.php";
}
?>
