<?php
giris_gerek();
$f = $_GET['f'] ?? '';
$yol = ROOT . '/storage/foto/' . $f;
if (!preg_match('/^\d{6}-[a-f0-9]{16}\.jpg$/', $f) || !is_file($yol)) { http_response_code(404); exit; }
header('Content-Type: image/jpeg');
header('Cache-Control: private, max-age=86400');
header('Content-Length: ' . filesize($yol));
readfile($yol);
