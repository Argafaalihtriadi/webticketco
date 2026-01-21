<?php
session_start();
if (isset($_SESSION['user']['id'])) {
    $uid = $_SESSION['user']['id'];
    include "../config/db.php";
    $stmt = $conn->prepare("UPDATE users SET last_active = NULL WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $uid);
        $stmt->execute();
    }
}
session_destroy();
header("Location: ../index.php");
exit;
?>
