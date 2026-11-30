<?php
require __DIR__ . '/includes/session.php';
requireLogin();
session_write_close();
require __DIR__ . '/includes/product_photos.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$path = $id ? productPhotoPath($id) : null;
$bytes = $path && is_file($path) ? @file_get_contents($path) : false;
$info = $bytes === false ? null : productImageInfo($bytes);
if (!$info) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $info['mime']);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
echo $bytes;
