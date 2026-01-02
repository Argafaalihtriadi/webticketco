<?php
$host = "localhost";
$user = "root";
$pass = "";
$db = "localchat";

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    die("Database error");
}

session_start();
