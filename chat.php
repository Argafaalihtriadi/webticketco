<?php
header('Content-Type: application/json');
include "config/db.php";

if (!isset($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'Sesi habis. Silakan login ulang.']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$userId = $_SESSION['user']['id'];

function ensureMessagesTicketIdIsString($conn)
{
    $col = $conn->query("SHOW COLUMNS FROM messages LIKE 'ticket_id'");
    if ($col && ($row = $col->fetch_assoc())) {
        $type = strtolower($row['Type']);
        if (strpos($type, 'varchar') === false) {
            $conn->query("ALTER TABLE messages MODIFY COLUMN ticket_id VARCHAR(30) NULL");
        }
        // Backfill dari id numerik ke ticket_id string jika masih angka
        $conn->query("UPDATE messages m JOIN tickets t ON m.ticket_id = t.id SET m.ticket_id = t.ticket_id WHERE m.ticket_id REGEXP '^[0-9]+$'");
    }
}

function getTicket($conn, $ticketKey)
{
    // Terima baik ID numeric maupun ticket_id string
    if (is_numeric($ticketKey)) {
        $stmt = $conn->prepare("SELECT * FROM tickets WHERE id=?");
        $stmt->bind_param("i", $ticketKey);
    } else {
        $stmt = $conn->prepare("SELECT * FROM tickets WHERE ticket_id=?");
        $stmt->bind_param("s", $ticketKey);
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

ensureMessagesTicketIdIsString($conn);

// GET: Ambil pesan per ticket
if ($method === 'GET') {
    $ticketKey = isset($_GET['ticket_id']) ? $_GET['ticket_id'] : '';
    if ($ticketKey === '') {
        echo json_encode(['status' => 'error', 'message' => 'Ticket belum dipilih.']);
        exit;
    }

    $ticket = getTicket($conn, $ticketKey);
    if (!$ticket) {
        echo json_encode(['status' => 'error', 'message' => 'Ticket tidak ditemukan.']);
        exit;
    }

    $stmt = $conn->prepare("SELECT m.*, u.username, DATE_FORMAT(m.created_at, '%H:%i') as time
                            FROM messages m 
                            JOIN users u ON m.user_id = u.id 
                            WHERE m.ticket_id = ?
                            ORDER BY m.created_at ASC");
    $stmt->bind_param("s", $ticket['ticket_id']);
    $stmt->execute();
    $res = $stmt->get_result();

    $data = [];
    while ($row = $res->fetch_assoc()) {
        $data[] = $row;
    }
    echo json_encode(['status' => 'success', 'data' => $data]);
    exit;
}

// POST: Kirim pesan
if ($method === 'POST') {
    $ticketKey = isset($_POST['ticket_id']) ? $_POST['ticket_id'] : '';
    if ($ticketKey === '') {
        echo json_encode(['status' => 'error', 'message' => 'Ticket belum dipilih.']);
        exit;
    }

    $ticket = getTicket($conn, $ticketKey);
    if (!$ticket) {
        echo json_encode(['status' => 'error', 'message' => 'Ticket tidak ditemukan.']);
        exit;
    }
    if ($ticket['status'] === 'closed') {
        echo json_encode(['status' => 'error', 'message' => 'Ticket sudah ditutup.']);
        exit;
    }

    $message = isset($_POST['message']) ? trim($_POST['message']) : '';
    $file_path = null;

    // Buat folder uploads jika belum ada
    if (!file_exists('uploads')) {
        mkdir('uploads', 0777, true);
    }

    // Handle File Upload (Opsional)
    if (isset($_FILES['file']) && $_FILES['file']['error'] === 0) {
        $ext = pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION);
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx', 'zip'];

        if (in_array(strtolower($ext), $allowed)) {
            // Simpan nama asli file agar bisa ditampilkan (Format: uniqueid_namaasli)
            $clean_name = preg_replace("/[^a-zA-Z0-9\.\-_]/", "_", $_FILES['file']['name']);
            $filename = uniqid() . "_" . $clean_name;
            $destination = "uploads/" . $filename;
            if (move_uploaded_file($_FILES['file']['tmp_name'], $destination)) {
                $file_path = "uploads/" . $filename;
            }
        }
    }

    if ($message !== '' || $file_path !== null) {
        $stmt = $conn->prepare("INSERT INTO messages (ticket_id, user_id, message, file) VALUES (?, ?, ?, ?)");

        if ($stmt) {
            $stmt->bind_param("siss", $ticket['ticket_id'], $userId, $message, $file_path);
            if ($stmt->execute()) {
                echo json_encode(['status' => 'success']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal simpan: ' . $stmt->error]);
            }
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Query Error: ' . $conn->error]);
        }
    } else {
        echo json_encode(['status' => 'empty']);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Metode tidak didukung']);
