<?php
include "config/db.php";
?>
<!DOCTYPE html>
<html>

<body>
    <h2>Perbaiki Password User</h2>
    <form method="post">
        <input type="text" name="username" placeholder="Username" required>
        <input type="text" name="password" value="123" placeholder="Password Baru" required>
        <button name="reset">Reset Password</button>
    </form>

    <?php
    if (isset($_POST['reset'])) {
        $u = trim($_POST['username']);
        $p = trim($_POST['password']);
        $h = password_hash($p, PASSWORD_DEFAULT);

        $q = $conn->prepare("UPDATE users SET password=? WHERE username=?");
        $q->bind_param("ss", $h, $u);
        $q->execute();

        if ($q->affected_rows > 0) {
            echo "<p style='color:green'>✅ Password <b>$u</b> diubah jadi <b>$p</b>.<br>Hash baru: $h</p>";
            echo "<p>Silakan coba login kembali.</p>";
        } else {
            echo "<p style='color:red'>❌ User tidak ditemukan atau password sudah sama.</p>";
        }
    }
    ?>
</body>

</html>