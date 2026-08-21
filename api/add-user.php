<?php
// Cria o usuário de acompanhamento da Framelink com acesso ao site da Daniela.
// Idempotente. Protegido por ?key=ADMIN_SEED_PASSWORD. APAGUE após rodar.
require_once __DIR__ . '/db.php';
header('Content-Type: text/plain; charset=utf-8');

$seed = env('ADMIN_SEED_PASSWORD');
if (!$seed || !hash_equals($seed, (string) ($_GET['key'] ?? ''))) {
    http_response_code(403);
    echo "Proibido\n";
    exit;
}

$EMAIL = 'removido@exemplo.com';   // o login normaliza para minúsculas
$NOME  = 'Framelink - Acompanhamento';
$SENHA = 'removido@exemplo.com';

try {
    $db = pdo();

    // 1) coluna de vinculo direto — permite varios usuarios verem o mesmo site
    if (!$db->query("SHOW COLUMNS FROM analytics_clientes LIKE 'site_id'")->fetch()) {
        $db->exec('ALTER TABLE analytics_clientes ADD COLUMN site_id INT UNSIGNED NULL');
        echo "OK  coluna analytics_clientes.site_id criada\n";
    } else {
        echo "..  coluna site_id ja existia\n";
    }

    // 2) site a ser acompanhado
    $site = $db->query('SELECT id, nome FROM analytics_sites ORDER BY id LIMIT 1')->fetch();
    if (!$site) { echo "ERRO: nenhum site cadastrado.\n"; exit; }
    $siteId = (int) $site['id'];
    echo "..  site alvo: id={$siteId} ({$site['nome']})\n";

    // 3) cria ou reseta o usuario
    $hash = password_hash($SENHA, PASSWORD_BCRYPT, ['cost' => 12]);
    $st = $db->prepare(
        'INSERT INTO analytics_clientes (nome, email, password_hash, ativo, must_change_password, site_id)
         VALUES (?,?,?,1,1,?)
         ON DUPLICATE KEY UPDATE nome=VALUES(nome), password_hash=VALUES(password_hash),
                                 ativo=1, must_change_password=1, site_id=VALUES(site_id)'
    );
    $st->execute([$NOME, $EMAIL, $hash, $siteId]);
    echo "OK  usuario gravado (linhas afetadas: {$st->rowCount()})\n";

    echo "\n== CONTAS DE LOGIN ==\n";
    foreach ($db->query('SELECT id, nome, email, ativo, must_change_password, site_id
                         FROM analytics_clientes ORDER BY id')->fetchAll() as $c) {
        printf("  id=%d | %-28s | %s\n", $c['id'], $c['nome'], $c['email']);
        printf("        ativo=%d | trocar_senha=%d | site_id=%s\n",
               $c['ativo'], $c['must_change_password'], $c['site_id'] ?? 'NULL (usa posse)');
    }

    echo "\nA Daniela nao foi tocada. APAGUE api/add-user.php depois de rodar.\n";
} catch (Throwable $e) {
    echo "ERRO: " . $e->getMessage() . "\n";
}
