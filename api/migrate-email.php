<?php
// Migração pontual: renomeia o e-mail de login da Daniela.
// Protegido por chave (?key=ADMIN_SEED_PASSWORD). Pode apagar depois.
require_once __DIR__ . '/db.php';
header('Content-Type: text/plain; charset=utf-8');

$seed = env('ADMIN_SEED_PASSWORD');
if (!$seed || ($_GET['key'] ?? '') !== $seed) {
    http_response_code(403);
    echo "Proibido\n";
    exit;
}

try {
    $st = pdo()->prepare("UPDATE analytics_clientes SET email = ? WHERE email = ?");
    $st->execute(['removido@exemplo.com', 'removido@exemplo.com']);
    echo "Linhas atualizadas: " . $st->rowCount() . "\n";
    echo "E-mail atual (id 1): " . pdo()->query("SELECT email FROM analytics_clientes WHERE id = 1")->fetchColumn() . "\n";
    echo "\n✅ OK. Pode apagar api/migrate-email.php.\n";
} catch (Throwable $e) {
    echo "Erro: " . $e->getMessage() . "\n";
}
