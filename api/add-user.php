<?php
// Cria ou reseta uma conta de acesso ao painel, ligada a um site.
// Só roda pelo terminal do servidor (no EasyPanel: Console do app):
//
//   php api/add-user.php <email> "<nome>" [site_id]
//
// Sem site_id, usa o primeiro site cadastrado. A senha provisória é gerada aqui,
// aparece uma vez na tela e precisa ser trocada no primeiro acesso.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/db.php';

[, $email, $nome, $siteArg] = array_pad($argv, 4, null);
$email = strtolower(trim((string) $email));
$nome = trim((string) $nome);
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $nome === '') {
    fwrite(STDERR, "Uso: php api/add-user.php <email> \"<nome>\" [site_id]\n");
    exit(1);
}

try {
    $db = pdo();

    // Vínculo direto com o site: permite várias pessoas acompanharem o mesmo site.
    if (!$db->query("SHOW COLUMNS FROM analytics_clientes LIKE 'site_id'")->fetch()) {
        $db->exec('ALTER TABLE analytics_clientes ADD COLUMN site_id INT UNSIGNED NULL');
        echo "OK  coluna analytics_clientes.site_id criada\n";
    }

    if ($siteArg !== null) {
        $st = $db->prepare('SELECT id, nome FROM analytics_sites WHERE id = ?');
        $st->execute([(int) $siteArg]);
        $site = $st->fetch();
    } else {
        $site = $db->query('SELECT id, nome FROM analytics_sites ORDER BY id LIMIT 1')->fetch();
    }
    if (!$site) {
        fwrite(STDERR, "ERRO: site não encontrado.\n");
        exit(1);
    }

    $senha = rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '=');
    $hash = password_hash($senha, PASSWORD_BCRYPT, ['cost' => 12]);
    $st = $db->prepare(
        'INSERT INTO analytics_clientes (nome, email, password_hash, ativo, must_change_password, site_id)
         VALUES (?,?,?,1,1,?)
         ON DUPLICATE KEY UPDATE nome=VALUES(nome), password_hash=VALUES(password_hash),
                                 ativo=1, must_change_password=1, site_id=VALUES(site_id)'
    );
    $st->execute([$nome, $email, $hash, (int) $site['id']]);

    // Senha resetada derruba as sessões abertas dessa conta.
    $db->prepare('DELETE s FROM analytics_sessoes s JOIN analytics_clientes c ON c.id = s.cliente_id WHERE c.email = ?')
       ->execute([$email]);

    echo "OK  {$email} com acesso ao site {$site['id']} ({$site['nome']})\n";
    echo "    Senha provisória: {$senha}\n";
    echo "    Ela vale até o primeiro login, quando o painel pede uma senha nova.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO: ' . $e->getMessage() . "\n");
    exit(1);
}
