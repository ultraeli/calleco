<?php

$conn = new mysqli('localhost', 'root', '', 'calledb');

if (!$conn->connect_error) {
    $conn->set_charset('utf8mb4');
}
