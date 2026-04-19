<?php
$conn = new mysqli("localhost", "root", "", "foodie_db");

if ($conn->connect_error) {
    die(json_encode(["status" => "error", "message" => "Connection Failed"]));
}
?>