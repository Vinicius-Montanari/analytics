<?php
// Setup idempotente — APAGUE após rodar. Acesse via navegador: /api/setup.php
require_once __DIR__ . '/db.php';
header('Content-Type: text/plain; charset=utf-8');
try {
    $db = pdo();
    echo "Conectado.\n\n";

    $db->exec("CREATE TABLE IF NOT EXISTS analytics_clientes (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      nome VARCHAR(120) NOT NULL,
      email VARCHAR(150) NOT NULL UNIQUE,
      password_hash VARCHAR(255) NOT NULL,
      ativo TINYINT(1) DEFAULT 1,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Flag de "trocar senha no 1º acesso" (idempotente: ignora se a coluna já existe)
    try { $db->exec("ALTER TABLE analytics_clientes ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 1"); } catch (PDOException) {}
    echo "✓ analytics_clientes\n";

    $db->exec("CREATE TABLE IF NOT EXISTS analytics_sessoes (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      cliente_id INT UNSIGNED NOT NULL,
      token CHAR(64) NOT NULL UNIQUE,
      expires_at DATETIME NOT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      FOREIGN KEY (cliente_id) REFERENCES analytics_clientes(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    try { $db->exec('CREATE INDEX idx_an_sess_exp ON analytics_sessoes(expires_at)'); } catch (PDOException) {}
    echo "✓ analytics_sessoes\n";

    $db->exec("CREATE TABLE IF NOT EXISTS analytics_sites (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      cliente_id INT UNSIGNED NOT NULL,
      nome VARCHAR(120) NOT NULL,
      site_key CHAR(32) NOT NULL UNIQUE,
      dominio VARCHAR(150),
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      FOREIGN KEY (cliente_id) REFERENCES analytics_clientes(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "✓ analytics_sites\n";

    $db->exec("CREATE TABLE IF NOT EXISTS analytics_events (
      id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      site_id INT UNSIGNED NOT NULL,
      visitor_id CHAR(32) NOT NULL,
      tipo ENUM('pageview','whatsapp_click','checkout_click','video_play','scroll','page_time') NOT NULL,
      label VARCHAR(60),
      path VARCHAR(255),
      referrer VARCHAR(255),
      utm_source VARCHAR(80),
      utm_medium VARCHAR(80),
      utm_campaign VARCHAR(120),
      device ENUM('mobile','desktop','other') DEFAULT 'other',
      meta JSON,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      FOREIGN KEY (site_id) REFERENCES analytics_sites(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    try { $db->exec('CREATE INDEX idx_an_ev_main ON analytics_events(site_id, tipo, created_at)'); } catch (PDOException) {}
    try { $db->exec('CREATE INDEX idx_an_ev_date ON analytics_events(site_id, created_at)'); } catch (PDOException) {}
    echo "✓ analytics_events\n\n";

    // Seed Daniela (idempotente)
    $seed = env('ADMIN_SEED_PASSWORD');
    if (!$seed) { echo "❌ Defina ADMIN_SEED_PASSWORD no .env.\n"; exit; }
    $hash = password_hash($seed, PASSWORD_BCRYPT, ['cost' => 12]);
    $db->prepare("INSERT INTO analytics_clientes (nome, email, password_hash)
                  VALUES ('Daniela Ferrari', 'removido@exemplo.com', ?)
                  ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), ativo = 1, must_change_password = 1")
       ->execute([$hash]);
    $clienteId = (int) $db->query("SELECT id FROM analytics_clientes WHERE email='removido@exemplo.com'")->fetchColumn();
    echo "✓ Cliente Daniela (id $clienteId)\n";

    // Site (cria só se o cliente ainda não tiver site)
    $hasSite = $db->prepare("SELECT site_key FROM analytics_sites WHERE cliente_id = ? LIMIT 1");
    $hasSite->execute([$clienteId]);
    $existing = $hasSite->fetchColumn();
    if ($existing) {
        $siteKey = $existing;
    } else {
        $siteKey = bin2hex(random_bytes(16)); // 32 chars
        $db->prepare("INSERT INTO analytics_sites (cliente_id, nome, site_key, dominio)
                      VALUES (?, 'Daniela Ferrari', ?, 'danielaferrari.com')")
           ->execute([$clienteId, $siteKey]);
    }
    echo "✓ Site Daniela — SITE_KEY: $siteKey\n";
    echo "  (cole esse SITE_KEY no assets/track.js da LP)\n\n";

    // Limpeza pontual dos eventos de teste de validação (visitor_id que não existem em tráfego real)
    $del = $db->exec("DELETE FROM analytics_events WHERE visitor_id IN ('testA','testB','testC')");
    echo "✓ Eventos de teste removidos: $del\n\n";

    echo "Tabelas: " . implode(', ', $db->query("SHOW TABLES LIKE 'analytics\\_%'")->fetchAll(PDO::FETCH_COLUMN)) . "\n";
    echo "\n✅ Setup OK. APAGUE api/setup.php depois.\n";
} catch (PDOException $e) {
    echo "❌ " . $e->getMessage() . "\n";
}
