<?php
include "../config/db.php";

$msg = $_POST['message'];
$fileName = "";

if (!empty($_FILES['file']['name'])) {
    $fileName = time() . "_" . $_FILES['file']['name'];
    move_uploaded_file(
        $_FILES['file']['tmp_name'],
        "../uploads/" . $fileName
    );
}

$user = $_SESSION['user']['username'];
$conn->query("INSERT INTO messages(user_id,message,file)
VALUES('{$_SESSION['user']['id']}','$msg','$fileName')");

$html = "<div><b>$user:</b> $msg";

if ($fileName) {
    $html .= "<br><a href='uploads/$fileName' target='_blank'>📎 Download</a>";
}

$html .= "</div>";

echo json_encode(["html" => $html]);
