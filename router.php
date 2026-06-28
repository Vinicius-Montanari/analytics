<?php
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/api/#', $uri)) { require __DIR__ . '/api/index.php'; return true; }
$file = __DIR__ . '/public' . $uri;
if ($uri !== '/' && is_file($file)) return false; // serve estático
require __DIR__ . '/public/index.html';
