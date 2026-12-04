<?php
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
// Só para o servidor embutido do PHP (php -S). Em produção quem roteia é o Apache (.htaccess).
if (preg_match('#^/api/#', $uri)) {
    $_SERVER['PATH_INFO'] = substr($uri, 4); // /api/track -> /track, como no Apache
    require __DIR__ . '/api/index.php';
    return true;
}
$file = __DIR__ . '/public' . $uri;
if ($uri !== '/' && is_file($file)) return false; // serve estático
require __DIR__ . '/public/index.html';
