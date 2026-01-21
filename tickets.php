<?php
header('Content-Type: application/json');
include "config/db.php";

if (!isset($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'Sesi habis. Silakan login ulang.']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$userId = $_SESSION['user']['id'];
$userRole = isset($_SESSION['user']['role']) ? $_SESSION['user']['role'] : 'user';
$username = isset($_SESSION['user']['username']) ? $_SESSION['user']['username'] : 'User';
$department = isset($_SESSION['user']['department']) ? $_SESSION['user']['department'] : '-';

function sendTelegramNotification($ticketCode, $title, $description, $creatorName, $departement)
{
    // --- KONFIGURASI TELEGRAM ---
    // Masukkan Token Bot dan Chat ID Anda di sini
    $botToken = '8440668625:AAHebCuGTZiCevO_A51my-vniEhm-bVRlFg'; 
    $chatId   = '-5166537768'; // <-- Ganti dengan angka ID yang Anda dapatkan dari langkah no 2

    // Cek jika konfigurasi masih default, jangan jalankan

    $message  = "🔔 <b>TICKET BARU</b>\n\n";
    $message .= "🆔 <b>Code:</b> " . $ticketCode . "\n";
    $message .= "👤 <b>User:</b> " . $creatorName . "\n";
    $message .= "💼 <b>Bagian:</b> " . $departement . "\n";
    $message .= "📝 <b>Judul:</b> " . $title . "\n";
    $message .= "📄 <b>Ket:</b> " . $description . "\n";
    $message .= "⏰ <b>Waktu:</b> " . date('Y-m-d H:i:s');

    $url = "https://api.telegram.org/bot{$botToken}/sendMessage";
    $data = [
        'chat_id' => $chatId,
        'text' => $message,
        'parse_mode' => 'HTML'
    ];

    $options = [
        'http' => [
            'header'  => "Content-type: application/x-www-form-urlencoded\r\n",
            'method'  => 'POST',
            'content' => http_build_query($data),
            'timeout' => 5 // Timeout pendek agar tidak membuat user menunggu lama jika Telegram lambat
        ]
    ];

    try {
        $context  = stream_context_create($options);
        @file_get_contents($url, false, $context);
    } catch (Exception $e) {
        // Abaikan error agar tidak mengganggu proses pembuatan ticket
    }
}

function ensureTicketAttachmentColumn($conn)
{
    $check = $conn->query("SHOW COLUMNS FROM tickets LIKE 'attachment'");
    if ($check && $check->num_rows === 0) {
        $conn->query("ALTER TABLE tickets ADD COLUMN attachment VARCHAR(255) NULL AFTER description");
    }
}

function ensureTicketAttachmentsJsonColumn($conn)
{
    $check = $conn->query("SHOW COLUMNS FROM tickets LIKE 'attachments'");
    if ($check && $check->num_rows === 0) {
        $conn->query("ALTER TABLE tickets ADD COLUMN attachments TEXT NULL AFTER attachment");
    }
}

function ensureTicketIdColumn($conn)
{
    $check = $conn->query("SHOW COLUMNS FROM tickets LIKE 'ticket_id'");
    if ($check && $check->num_rows === 0) {
        $conn->query("ALTER TABLE tickets ADD COLUMN ticket_id VARCHAR(30) UNIQUE AFTER id");
        // Backfill dari kolom code jika sudah ada
        $conn->query("UPDATE tickets SET ticket_id = code WHERE ticket_id IS NULL AND code IS NOT NULL");
    }
}

function generateTicketCode(): string
{
    try {
        $random = strtoupper(bin2hex(random_bytes(4)));
    } catch (Exception $e) {
        $random = strtoupper(substr(uniqid("", true), -8));
    }
    return 'TCK-' . $random;
}

ensureTicketAttachmentColumn($conn);
ensureTicketAttachmentsJsonColumn($conn);
ensureTicketIdColumn($conn);

if ($method === 'GET') {
    $status = isset($_GET['status']) ? strtolower($_GET['status']) : null;
    $baseSql = "SELECT t.*, u.username AS creator, u.department
                FROM tickets t
                JOIN users u ON u.id = t.created_by";
    $params = [];
    $types = "";
    $clauses = [];

    if (in_array($status, ['open', 'closed'])) {
        $clauses[] = "t.status = ?";
        $params[] = $status;
        $types .= "s";
    }
    if ($userRole !== 'support') {
        $clauses[] = "t.created_by = ?";
        $params[] = $userId;
        $types .= "i";
    }

    if ($clauses) {
        $baseSql .= " WHERE " . implode(" AND ", $clauses);
    }

    $baseSql .= " ORDER BY t.created_at DESC";

    if (!empty($params)) {
        $stmt = $conn->prepare($baseSql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
    } else {
        $res = $conn->query($baseSql);
    }

    $rows = [];
    while ($row = $res->fetch_assoc()) {
        $attachments = [];
        if (!empty($row['attachments'])) {
            $decoded = json_decode($row['attachments'], true);
            if (is_array($decoded)) {
                $attachments = $decoded;
            }
        } elseif (!empty($row['attachment'])) {
            $attachments[] = [
                'path' => $row['attachment'],
                'name' => basename($row['attachment'])
            ];
        }
        if (empty($row['ticket_id']) && !empty($row['code'])) {
            $row['ticket_id'] = $row['code'];
        }
        $row['attachments'] = $attachments;
        $rows[] = $row;
    }
    echo json_encode(['status' => 'success', 'data' => $rows]);
    exit;
}

if ($method === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : 'create';

    // Close ticket
    if ($action === 'close') {
        $ticketId = isset($_POST['ticket_id']) ? (int)$_POST['ticket_id'] : 0;
        if ($ticketId <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Ticket tidak ditemukan.']);
            exit;
        }

        $stmt = $conn->prepare("UPDATE tickets SET status='closed', closed_at=NOW() WHERE id=?");
        $stmt->bind_param("i", $ticketId);
        if ($stmt->execute()) {
            echo json_encode(['status' => 'success']);
        } else {
            echo json_encode(['status' => 'error', 'message' => $stmt->error]);
        }
        exit;
    }

    // Tambah lampiran ke ticket existing
    if ($action === 'append_attachment') {
        $ticketKey = isset($_POST['ticket_id']) ? $_POST['ticket_id'] : '';
        if ($ticketKey === '') {
            echo json_encode(['status' => 'error', 'message' => 'Ticket belum dipilih.']);
            exit;
        }
        $ticket = null;
        if (is_numeric($ticketKey)) {
            $stmt = $conn->prepare("SELECT * FROM tickets WHERE id=?");
            $stmt->bind_param("i", $ticketKey);
        } else {
            $stmt = $conn->prepare("SELECT * FROM tickets WHERE ticket_id=?");
            $stmt->bind_param("s", $ticketKey);
        }
        if ($stmt && $stmt->execute()) {
            $ticket = $stmt->get_result()->fetch_assoc();
        }
        if (!$ticket) {
            echo json_encode(['status' => 'error', 'message' => 'Ticket tidak ditemukan.']);
            exit;
        }
        if ($ticket['status'] === 'closed') {
            echo json_encode(['status' => 'error', 'message' => 'Ticket sudah ditutup.']);
            exit;
        }
        if (!file_exists('uploads')) {
            mkdir('uploads', 0777, true);
        }
        $attachments = [];
        if (!empty($ticket['attachments'])) {
            $decoded = json_decode($ticket['attachments'], true);
            if (is_array($decoded)) {
                $attachments = $decoded;
            }
        } elseif (!empty($ticket['attachment'])) {
            $attachments[] = ['path' => $ticket['attachment'], 'name' => basename($ticket['attachment'])];
        }
        $added = [];
        if (isset($_FILES['attachments'])) {
            $allowed = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx', 'zip'];
            foreach ($_FILES['attachments']['name'] as $idx => $name) {
                if ($_FILES['attachments']['error'][$idx] !== 0) continue;
                $ext = pathinfo($name, PATHINFO_EXTENSION);
                if (!in_array(strtolower($ext), $allowed)) continue;
                $cleanName = preg_replace("/[^a-zA-Z0-9\.\-_]/", "_", $name);
                $filename = uniqid('ticket_') . "_" . $cleanName;
                $destination = "uploads/" . $filename;
                if (move_uploaded_file($_FILES['attachments']['tmp_name'][$idx], $destination)) {
                    $attachments[] = ['path' => $destination, 'name' => $cleanName];
                    $added[] = ['path' => $destination, 'name' => $cleanName];
                }
            }
        }
        $attachmentsJson = $attachments ? json_encode($attachments) : null;
        $firstAttachment = isset($attachments[0]) ? $attachments[0]['path'] : null;
        $stmtUpd = $conn->prepare("UPDATE tickets SET attachment=?, attachments=? WHERE id=?");
        $stmtUpd->bind_param("ssi", $firstAttachment, $attachmentsJson, $ticket['id']);
        if ($stmtUpd->execute()) {
            echo json_encode(['status' => 'success', 'data' => $added]);
        } else {
            echo json_encode(['status' => 'error', 'message' => $stmtUpd->error]);
        }
        exit;
    }

    // Create ticket
    $title = isset($_POST['title']) ? trim($_POST['title']) : '';
    $description = isset($_POST['description']) ? trim($_POST['description']) : '';
    $attachments = [];

    if (strlen($title) < 3) {
        echo json_encode(['status' => 'error', 'message' => 'Judul ticket terlalu pendek.']);
        exit;
    }

    // Pastikan folder uploads tersedia
    if (!file_exists('uploads')) {
        mkdir('uploads', 0777, true);
    }

    // Upload lampiran ticket (boleh lebih dari satu)
    if (isset($_FILES['attachments'])) {
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx', 'zip'];
        foreach ($_FILES['attachments']['name'] as $idx => $name) {
            if ($_FILES['attachments']['error'][$idx] !== 0) {
                continue;
            }
            $ext = pathinfo($name, PATHINFO_EXTENSION);
            if (!in_array(strtolower($ext), $allowed)) {
                continue;
            }
            $cleanName = preg_replace("/[^a-zA-Z0-9\.\-_]/", "_", $name);
            $filename = uniqid('ticket_') . "_" . $cleanName;
            $destination = "uploads/" . $filename;
            if (move_uploaded_file($_FILES['attachments']['tmp_name'][$idx], $destination)) {
                $attachments[] = ['path' => $destination, 'name' => $cleanName];
            }
        }
    }

    $code = generateTicketCode();
    $attachmentsJson = $attachments ? json_encode($attachments) : null;
    $firstAttachment = isset($attachments[0]) ? $attachments[0]['path'] : null; // legacy single
    $stmt = $conn->prepare("INSERT INTO tickets (code, ticket_id, title, description, attachment, attachments, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("ssssssi", $code, $code, $title, $description, $firstAttachment, $attachmentsJson, $userId);

    if ($stmt->execute()) {
        $ticketId = $stmt->insert_id;
        
        // Kirim notifikasi ke Telegram
        sendTelegramNotification($code, $title, $description, $username, $department);

        echo json_encode([
            'status' => 'success',
            'data' => [
                'id' => $ticketId,
                'ticket_id' => $code,
                'title' => $title,
                'description' => $description,
                'attachments' => $attachments,
                'status' => 'open',
                'created_by' => $userId,
                'created_at' => date('Y-m-d H:i:s')
            ]
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => $stmt->error]);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Metode tidak didukung']);
