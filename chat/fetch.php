<?php
include "../config/db.php";
$q = $conn->query("SELECT m.*,u.username FROM messages m JOIN users u ON u.id=m.user_id");
while ($d = $q->fetch_assoc()) {
    echo "<b>{$d['username']}:</b> {$d['message']}<br>";
}
