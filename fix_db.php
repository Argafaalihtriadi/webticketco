<?php
include "config/db.php";

function cekKolom($conn, $col, $query)
{
    $check = $conn->query("SHOW COLUMNS FROM messages LIKE '$col'");
    if ($check->num_rows == 0) {
        if ($conn->query($query)) {
            echo "Kolom '$col' ditambahkan pada messages.<br>";
        } else {
            echo "Gagal menambahkan kolom '$col': " . $conn->error . "<br>";
        }
    } else {
        echo "Kolom '$col' sudah ada pada messages.<br>";
    }
}

// Pastikan kolom dasar tersedia
cekKolom($conn, 'file', "ALTER TABLE messages ADD COLUMN file VARCHAR(255) NULL");
cekKolom($conn, 'user_id', "ALTER TABLE messages ADD COLUMN user_id INT NOT NULL");
cekKolom($conn, 'ticket_id', "ALTER TABLE messages ADD COLUMN ticket_id VARCHAR(30) NULL");

// Lepas FK yang mungkin masih pakai tipe INT
$fkRes = $conn->query("SELECT CONSTRAINT_NAME FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'messages' AND COLUMN_NAME = 'ticket_id' AND REFERENCED_TABLE_NAME IS NOT NULL");
if ($fkRes && $fkRes->num_rows > 0) {
    while ($fk = $fkRes->fetch_assoc()) {
        $name = $fk['CONSTRAINT_NAME'];
        $conn->query("ALTER TABLE messages DROP FOREIGN KEY `$name`");
        echo "Foreign key $name dihapus dari messages.ticket_id.<br>";
    }
}

// Pastikan tipe ticket_id VARCHAR dan isi sinkron dengan tickets.ticket_id
$colTicketMessage = $conn->query("SHOW COLUMNS FROM messages LIKE 'ticket_id'");
if ($colTicketMessage && ($row = $colTicketMessage->fetch_assoc())) {
    $type = strtolower($row['Type']);
    if (strpos($type, 'varchar') === false) {
        if ($conn->query("ALTER TABLE messages MODIFY COLUMN ticket_id VARCHAR(30) NULL")) {
            echo "Kolom 'ticket_id' pada messages diubah ke VARCHAR(30).<br>";
        } else {
            echo "Gagal mengubah kolom 'ticket_id' pada messages: " . $conn->error . "<br>";
        }
    }
    // Backfill dari id numerik ke ticket_id string
    $conn->query("UPDATE messages m JOIN tickets t ON m.ticket_id = t.id SET m.ticket_id = t.ticket_id WHERE m.ticket_id REGEXP '^[0-9]+$'");
    // Isi null jika ada yang masih kosong tapi punya referensi id
    $conn->query("UPDATE messages m JOIN tickets t ON m.ticket_id IS NULL AND m.ticket_id = t.id SET m.ticket_id = t.ticket_id");
}

// Tambah role ke tabel users jika belum ada
$checkRole = $conn->query("SHOW COLUMNS FROM users LIKE 'role'");
if ($checkRole && $checkRole->num_rows === 0) {
    if ($conn->query("ALTER TABLE users ADD COLUMN role ENUM('user','support') NOT NULL DEFAULT 'user' AFTER username")) {
        echo "Kolom 'role' ditambahkan ke tabel users.<br>";
    } else {
        echo "Gagal menambahkan kolom 'role': " . $conn->error . "<br>";
    }
} else {
    echo "Kolom 'role' sudah ada di tabel users.<br>";
}

// Tambah kolom last_active untuk presence
$checkActive = $conn->query("SHOW COLUMNS FROM users LIKE 'last_active'");
if ($checkActive && $checkActive->num_rows === 0) {
    if ($conn->query("ALTER TABLE users ADD COLUMN last_active TIMESTAMP NULL DEFAULT NULL AFTER password")) {
        echo "Kolom 'last_active' ditambahkan ke tabel users.<br>";
    } else {
        echo "Gagal menambahkan kolom 'last_active': " . $conn->error . "<br>";
    }
} else {
    echo "Kolom 'last_active' sudah ada di tabel users.<br>";
}

// Tambah kolom department untuk bagian
$checkDept = $conn->query("SHOW COLUMNS FROM users LIKE 'department'");
if ($checkDept && $checkDept->num_rows === 0) {
    if ($conn->query("ALTER TABLE users ADD COLUMN department VARCHAR(100) NULL AFTER role")) {
        echo "Kolom 'department' ditambahkan ke tabel users.<br>";
    } else {
        echo "Gagal menambahkan kolom 'department': " . $conn->error . "<br>";
    }
} else {
    echo "Kolom 'department' sudah ada di tabel users.<br>";
}

// Pastikan tabel tickets tersedia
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
if ($conn->query($tickets)) {
    echo "Tabel 'tickets' dipastikan ada.<br>";
} else {
    echo "Gagal membuat tabel 'tickets': " . $conn->error . "<br>";
}

$checkTicketId = $conn->query("SHOW COLUMNS FROM tickets LIKE 'ticket_id'");
if ($checkTicketId && $checkTicketId->num_rows === 0) {
    if ($conn->query("ALTER TABLE tickets ADD COLUMN ticket_id VARCHAR(30) UNIQUE AFTER id")) {
        echo "Kolom 'ticket_id' ditambahkan ke tabel tickets.<br>";
        // Salin nilai dari code jika ada
        $conn->query("UPDATE tickets SET ticket_id = code WHERE ticket_id IS NULL AND code IS NOT NULL");
    } else {
        echo "Gagal menambahkan kolom 'ticket_id': " . $conn->error . "<br>";
    }
} else {
    echo "Kolom 'ticket_id' sudah ada di tabel tickets.<br>";
}

$checkTicketAttachment = $conn->query("SHOW COLUMNS FROM tickets LIKE 'attachment'");
if ($checkTicketAttachment && $checkTicketAttachment->num_rows === 0) {
    if ($conn->query("ALTER TABLE tickets ADD COLUMN attachment VARCHAR(255) NULL AFTER description")) {
        echo "Kolom 'attachment' ditambahkan ke tabel tickets.<br>";
    } else {
        echo "Gagal menambahkan kolom 'attachment': " . $conn->error . "<br>";
    }
} else {
    echo "Kolom 'attachment' sudah ada di tabel tickets.<br>";
}

$checkTicketAttachments = $conn->query("SHOW COLUMNS FROM tickets LIKE 'attachments'");
if ($checkTicketAttachments && $checkTicketAttachments->num_rows === 0) {
    if ($conn->query("ALTER TABLE tickets ADD COLUMN attachments TEXT NULL AFTER attachment")) {
        echo "Kolom 'attachments' ditambahkan ke tabel tickets.<br>";
    } else {
        echo "Gagal menambahkan kolom 'attachments': " . $conn->error . "<br>";
    }
} else {
    echo "Kolom 'attachments' sudah ada di tabel tickets.<br>";
}

// Backfill ticket_id pada tickets bila kosong
$conn->query("UPDATE tickets SET ticket_id = code WHERE (ticket_id IS NULL OR ticket_id = '') AND code IS NOT NULL");

echo "<br>Selesai. Silakan coba chat lagi.";
?>
