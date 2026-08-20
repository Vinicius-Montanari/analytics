<?php
// Diagnóstico TEMPORÁRIO e SOMENTE LEITURA do analytics.
// Protegido por chave (?key=ADMIN_SEED_PASSWORD). APAGUE depois de usar.
require_once __DIR__ . '/db.php';
header('Content-Type: text/plain; charset=utf-8');

$seed = env('ADMIN_SEED_PASSWORD');
if (!$seed || !hash_equals($seed, (string) ($_GET['key'] ?? ''))) {
    http_response_code(403);
    echo "Proibido\n";
    exit;
}

$SITE_KEY_LP = '2c37445b611b63f61a3ea962522a5901'; // o que está no track.js da LP

function h(string $t): void { echo "\n" . str_repeat('=', 58) . "\n$t\n" . str_repeat('=', 58) . "\n"; }

try {
    $db = pdo();
    echo "Banco: " . env('DB_NAME') . " @ " . env('DB_HOST') . "\n";
    echo "Hora do servidor: " . $db->query('SELECT NOW()')->fetchColumn() . "\n";

    h('1) CONTAS DE LOGIN (analytics_clientes)');
    $rows = $db->query("SELECT id, nome, email, ativo, must_change_password,
                        LEFT(password_hash, 7) AS hp, created_at
                        FROM analytics_clientes ORDER BY id")->fetchAll();
    if (!$rows) echo "!! NENHUM cliente cadastrado.\n";
    foreach ($rows as $r) {
        echo "  id={$r['id']} | email='{$r['email']}' | nome={$r['nome']}\n";
        echo "     ativo={$r['ativo']} | must_change_password={$r['must_change_password']}"
           . " | hash={$r['hp']}... | criado={$r['created_at']}\n";
    }

    h('2) SITES VINCULADOS (analytics_sites)');
    $sites = $db->query("SELECT id, cliente_id, nome, site_key, dominio FROM analytics_sites ORDER BY id")->fetchAll();
    if (!$sites) echo "!! NENHUM site — o dashboard retorna 404 'Cliente sem site'.\n";
    foreach ($sites as $s) {
        $ok = $s['site_key'] === $SITE_KEY_LP ? 'CONFERE com o track.js da LP' : '*** NAO BATE com o track.js ***';
        echo "  id={$s['id']} | cliente_id={$s['cliente_id']} | {$s['nome']} | dominio={$s['dominio']}\n";
        echo "     site_key={$s['site_key']}  <-- $ok\n";
    }

    h('3) SESSOES');
    echo "  validas agora: " . $db->query("SELECT COUNT(*) FROM analytics_sessoes WHERE expires_at > NOW()")->fetchColumn() . "\n";
    foreach ($db->query("SELECT cliente_id, created_at, expires_at FROM analytics_sessoes ORDER BY id DESC LIMIT 5")->fetchAll() as $r) {
        echo "  cliente_id={$r['cliente_id']} | criada={$r['created_at']} | expira={$r['expires_at']}\n";
    }

    h('4) VOLUME DE EVENTOS COLETADOS');
    $ev = $db->query("SELECT site_id, COUNT(*) total, MIN(created_at) p, MAX(created_at) u
                      FROM analytics_events GROUP BY site_id")->fetchAll();
    if (!$ev) echo "!! ZERO eventos — a coleta nunca gravou nada.\n";
    foreach ($ev as $r) echo "  site_id={$r['site_id']} | total={$r['total']} | de {$r['p']} ate {$r['u']}\n";

    if ($sites) {
        $sid = (int) $sites[0]['id'];

        h('5) METRICAS — ULTIMOS 30 DIAS');
        $st = $db->prepare("SELECT SUM(tipo='pageview') visitas,
               COUNT(DISTINCT CASE WHEN tipo='pageview' THEN visitor_id END) visitantes,
               SUM(tipo='whatsapp_click') wa, SUM(tipo='checkout_click') ck,
               SUM(tipo='video_play') vp
               FROM analytics_events WHERE site_id=? AND created_at >= NOW() - INTERVAL 30 DAY");
        $st->execute([$sid]);
        $m = $st->fetch();
        $visitas = (int) $m['visitas']; $wa = (int) $m['wa'];
        printf("  Visitas ............. %d\n", $visitas);
        printf("  Visitantes unicos ... %d\n", (int) $m['visitantes']);
        printf("  Cliques WhatsApp .... %d\n", $wa);
        printf("  Cliques checkout .... %d\n", (int) $m['ck']);
        printf("  Plays de video ...... %d\n", (int) $m['vp']);
        printf("  Conversao ........... %s%%\n", $visitas ? round($wa / $visitas * 100, 1) : 0);

        h('6) POR DIA (ultimos 14 dias)');
        $st = $db->prepare("SELECT DATE(created_at) d, SUM(tipo='pageview') visitas,
               COUNT(DISTINCT CASE WHEN tipo='pageview' THEN visitor_id END) visitantes,
               SUM(tipo='whatsapp_click') wa
               FROM analytics_events WHERE site_id=? AND created_at >= NOW() - INTERVAL 14 DAY
               GROUP BY DATE(created_at) ORDER BY d");
        $st->execute([$sid]);
        $dias = $st->fetchAll();
        if (!$dias) echo "  (sem eventos nos ultimos 14 dias)\n";
        foreach ($dias as $r) echo "  {$r['d']} | visitas={$r['visitas']} | visitantes={$r['visitantes']} | whatsapp={$r['wa']}\n";

        h('7) FONTES DE TRAFEGO (30 dias)');
        $st = $db->prepare("SELECT COALESCE(NULLIF(utm_source,''),'direto') fonte, COUNT(*) v
               FROM analytics_events WHERE site_id=? AND tipo='pageview'
               AND created_at >= NOW() - INTERVAL 30 DAY GROUP BY fonte ORDER BY v DESC LIMIT 10");
        $st->execute([$sid]);
        foreach ($st->fetchAll() as $r) printf("  %-20s %d\n", $r['fonte'], $r['v']);
    }

    echo "\nOK — nada foi alterado. APAGUE api/diag.php depois de ler.\n";
} catch (Throwable $e) {
    echo "ERRO: " . $e->getMessage() . "\n";
}
