<?php
require __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(array(
    'logged_in' => logged_in(),
    'role'      => role(),
    'name'      => isset($_SESSION['name']) ? $_SESSION['name'] : null,
));
