<?php
// Migração pontual: troca o e-mail de login da Daniela (id 1).
// Protegido por ?key=ADMIN_SEED_PASSWORD. NÃO altera senha. APAGUE após rodar.
require_once __DIR__ . '/db.php';
header('Content-Type: text/plain; charset=utf-8');

$seed = env('ADMIN_SEED_PASSWORD');
if (!$seed || !hash_equals($seed, (string) ($_GET['key'] ?? ''))) {
    http_response_code(403);
    echo "Proibido\n";
    exit;
}

$DE   = 'removido@exemplo.com';
$PARA = 'removido@exemplo.com';

try {
    $db = pdo();
    $sel = $db->prepare('SELECT id, email, ativo, must_change_password FROM analytics_clientes WHERE id = 1');

    $sel->execute();
    $antes = $sel->fetch();
    if (!$antes) { echo "ERRO: cliente id=1 nao existe.\n"; exit; }
    echo "Antes:  email='{$antes['email']}' | ativo={$antes['ativo']} | must_change={$antes['must_change_password']}\n";

    if ($antes['email'] === $PARA) {
        echo "\nNada a fazer — o e-mail ja e '$PARA'.\n";
        exit;
    }
    if ($antes['email'] !== $DE) {
        echo "\nABORTADO: esperava encontrar '$DE'.\n";
        echo "Estado inesperado — confira antes de rodar de novo.\n";
        exit;
    }

    // a coluna email e UNIQUE: confirma que ninguem mais ocupa o destino
    $ch = $db->prepare('SELECT id FROM analytics_clientes WHERE email = ? AND id <> 1');
    $ch->execute([$PARA]);
    if ($ch->fetchColumn()) {
        echo "\nABORTADO: outro cliente ja usa '$PARA'.\n";
        exit;
    }

    $up = $db->prepare('UPDATE analytics_clientes SET email = ? WHERE id = 1');
    $up->execute([$PARA]);
    echo "Linhas atualizadas: " . $up->rowCount() . "\n";

    $sel->execute();
    $dep = $sel->fetch();
    echo "Depois: email='{$dep['email']}' | ativo={$dep['ativo']} | must_change={$dep['must_change_password']}\n";

    echo "\nA senha NAO foi tocada (segue o ADMIN_SEED_PASSWORD, com troca no 1o acesso).\n";
    echo "OK. APAGUE api/migrate-email.php depois de rodar.\n";
} catch (Throwable $e) {
    echo "ERRO: " . $e->getMessage() . "\n";
}
