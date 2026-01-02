<?php
include "../config/db.php";
$msg = $_POST['message'];
$uid = $_SESSION['user']['id'];
$conn->query("INSERT INTO messages(user_id,message) VALUES('$uid','$msg')");
