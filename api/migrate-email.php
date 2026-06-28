<?php
// Migração/reset pontual da Daniela (id 1): e-mail novo + senha do seed + troca forçada.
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
    $hash = password_hash($seed, PASSWORD_BCRYPT, ['cost' => 12]);
    $st = pdo()->prepare(
        "UPDATE analytics_clientes
         SET email = ?, password_hash = ?, must_change_password = 1, ativo = 1
         WHERE id = 1"
    );
    $st->execute(['removido@exemplo.com', $hash]);
    echo "Linhas atualizadas: " . $st->rowCount() . "\n";
    $row = pdo()->query("SELECT email, must_change_password FROM analytics_clientes WHERE id = 1")->fetch();
    echo "E-mail: {$row['email']} | must_change: {$row['must_change_password']}\n";
    echo "\n✅ OK. (e-mail trocado, senha = ADMIN_SEED_PASSWORD, troca forçada). Pode apagar api/migrate-email.php.\n";
} catch (Throwable $e) {
    echo "Erro: " . $e->getMessage() . "\n";
}
