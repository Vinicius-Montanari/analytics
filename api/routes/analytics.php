<?php
$method = $_SERVER['REQUEST_METHOD'];
$sub = segment(1); // login | me | logout | overview | timeseries | sources | funnel | breakdown

// POST /api/analytics/login
if ($method === 'POST' && $sub === 'login') {
    $b = body();
    if (empty($b['email']) || empty($b['password']) || !is_string($b['email']) || !is_string($b['password'])) {
        json_err('Email e senha são obrigatórios');
    }
    $email = mb_substr(strtolower(trim($b['email'])), 0, 190);
    $ip = client_ip();
    if (login_excedeu_limite($email, $ip)) {
        json_err('Muitas tentativas. Tente de novo em ' . LOGIN_JANELA_MIN . ' minutos.', 429);
    }
    $st = pdo()->prepare('SELECT * FROM analytics_clientes WHERE email = ? AND ativo = 1');
    $st->execute([$email]);
    $c = $st->fetch();
    if (!$c || !password_verify($b['password'], $c['password_hash'])) {
        login_registrar_falha($email, $ip);
        json_err('Email ou senha incorretos', 401);
    }
    login_limpar_falhas($email, $ip);
    $token = bin2hex(random_bytes(32));
    $expires = date('Y-m-d H:i:s', strtotime('+30 days'));
    pdo()->prepare('INSERT INTO analytics_sessoes (cliente_id, token, expires_at) VALUES (?,?,?)')
         ->execute([$c['id'], token_hash($token), $expires]);
    json_ok(['token' => $token, 'cliente' => ['id' => $c['id'], 'nome' => $c['nome'], 'email' => $c['email'], 'must_change' => (int) ($c['must_change_password'] ?? 0)]]);
}

// GET /api/analytics/me
if ($method === 'GET' && $sub === 'me') {
    json_ok(authCliente());
}

// DELETE /api/analytics/logout
if ($method === 'DELETE' && $sub === 'logout') {
    $h = auth_header();
    if (str_starts_with($h, 'Bearer ')) {
        pdo()->prepare('DELETE FROM analytics_sessoes WHERE token = ?')->execute([token_hash(trim(substr($h, 7)))]);
    }
    json_ok(['logged_out' => true]);
}

// POST /api/analytics/change-password (autenticado)
if ($method === 'POST' && $sub === 'change-password') {
    $cliente = authCliente();
    $b = body();
    $new = (string) ($b['new_password'] ?? '');
    if (strlen($new) < 8) json_err('A nova senha deve ter ao menos 8 caracteres');
    $st = pdo()->prepare('SELECT password_hash, must_change_password FROM analytics_clientes WHERE id = ?');
    $st->execute([$cliente['id']]);
    $row = $st->fetch();
    // Em trocas normais (não é 1º acesso) exige a senha atual
    if (!$row['must_change_password']) {
        $cur = (string) ($b['current_password'] ?? '');
        if (!password_verify($cur, $row['password_hash'])) json_err('Senha atual incorreta', 401);
    }
    $hash = password_hash($new, PASSWORD_BCRYPT, ['cost' => 12]);
    pdo()->prepare('UPDATE analytics_clientes SET password_hash = ?, must_change_password = 0 WHERE id = ?')
         ->execute([$hash, $cliente['id']]);
    json_ok(['ok' => true]);
}

// Todas as rotas abaixo exigem cliente logado e filtram pelo site dele.
if ($method === 'GET' && in_array($sub, ['overview','timeseries','sources','funnel','breakdown'], true)) {
    $cliente = authCliente();
    if (!$cliente['site']) json_err('Cliente sem site', 404);
    $siteId = (int) $cliente['site']['id'];

    $range = $_GET['range'] ?? '30d';
    $days = ['7d' => 7, '30d' => 30, '90d' => 90][$range] ?? 30;
    $since = date('Y-m-d 00:00:00', strtotime("-$days days"));

    $q = function (string $sql, array $args) {
        $st = pdo()->prepare($sql); $st->execute($args); return $st;
    };

    if ($sub === 'overview') {
        $visitas = $q("SELECT COUNT(*) FROM analytics_events WHERE site_id=? AND tipo='pageview' AND created_at>=?", [$siteId, $since])->fetchColumn();
        $visitantes = $q("SELECT COUNT(DISTINCT visitor_id) FROM analytics_events WHERE site_id=? AND tipo='pageview' AND created_at>=?", [$siteId, $since])->fetchColumn();
        $wa = $q("SELECT COUNT(*) FROM analytics_events WHERE site_id=? AND tipo='whatsapp_click' AND created_at>=?", [$siteId, $since])->fetchColumn();
        $ck = $q("SELECT COUNT(*) FROM analytics_events WHERE site_id=? AND tipo='checkout_click' AND created_at>=?", [$siteId, $since])->fetchColumn();
        $plays = $q("SELECT COUNT(*) FROM analytics_events WHERE site_id=? AND tipo='video_play' AND created_at>=?", [$siteId, $since])->fetchColumn();
        $tempo = $q("SELECT AVG(CAST(JSON_EXTRACT(meta,'\$.seconds') AS UNSIGNED)) FROM analytics_events WHERE site_id=? AND tipo='page_time' AND created_at>=?", [$siteId, $since])->fetchColumn();
        $conv = $visitas > 0 ? round(($wa / $visitas) * 100, 1) : 0;
        json_ok(['range'=>$range,'visitas'=>(int)$visitas,'visitantes'=>(int)$visitantes,'whatsapp'=>(int)$wa,'checkout'=>(int)$ck,'video_plays'=>(int)$plays,'conversao'=>$conv,'tempo_medio'=>$tempo!==null?(int)round($tempo):0]);
    }

    if ($sub === 'timeseries') {
        $rows = $q("SELECT DATE(created_at) d, COUNT(*) visitas, COUNT(DISTINCT visitor_id) visitantes
                    FROM analytics_events WHERE site_id=? AND tipo='pageview' AND created_at>=?
                    GROUP BY DATE(created_at) ORDER BY d", [$siteId, $since])->fetchAll();
        json_ok(['range'=>$range,'series'=>$rows]);
    }

    if ($sub === 'sources') {
        $rows = $q("SELECT COALESCE(NULLIF(utm_source,''),'direto') fonte,
                           COALESCE(NULLIF(utm_campaign,''),'—') campanha, COUNT(*) visitas
                    FROM analytics_events WHERE site_id=? AND tipo='pageview' AND created_at>=?
                    GROUP BY fonte, campanha ORDER BY visitas DESC LIMIT 20", [$siteId, $since])->fetchAll();
        json_ok(['range'=>$range,'sources'=>$rows]);
    }

    if ($sub === 'funnel') {
        $u = function (string $tipo, ?string $label) use ($q, $siteId, $since) {
            $sql = "SELECT COUNT(DISTINCT visitor_id) FROM analytics_events WHERE site_id=? AND tipo=? AND created_at>=?";
            $args = [$siteId, $tipo, $since];
            if ($label !== null) { $sql .= " AND label=?"; $args[] = $label; }
            return (int) $q($sql, $args)->fetchColumn();
        };
        json_ok(['range'=>$range,'funnel'=>[
            ['etapa'=>'Visitaram','valor'=>$u('pageview',null)],
            ['etapa'=>'Chegaram ao preço','valor'=>$u('scroll','price')],
            ['etapa'=>'Clicaram no WhatsApp','valor'=>$u('whatsapp_click',null)],
            ['etapa'=>'Clicaram no checkout','valor'=>$u('checkout_click',null)],
        ]]);
    }

    if ($sub === 'breakdown') {
        $dim = $_GET['dim'] ?? 'device';
        if ($dim === 'device') {
            $rows = $q("SELECT device chave, COUNT(*) total FROM analytics_events WHERE site_id=? AND tipo='pageview' AND created_at>=? GROUP BY device ORDER BY total DESC", [$siteId, $since])->fetchAll();
        } elseif ($dim === 'video') {
            $rows = $q("SELECT label chave, COUNT(*) total FROM analytics_events WHERE site_id=? AND tipo='video_play' AND created_at>=? GROUP BY label ORDER BY total DESC", [$siteId, $since])->fetchAll();
        } elseif ($dim === 'cta') {
            $rows = $q("SELECT label chave, COUNT(*) total FROM analytics_events WHERE site_id=? AND tipo='whatsapp_click' AND created_at>=? GROUP BY label ORDER BY total DESC", [$siteId, $since])->fetchAll();
        } else {
            json_err('dim inválida', 400);
        }
        json_ok(['range'=>$range,'dim'=>$dim,'breakdown'=>$rows]);
    }
}

json_err('Not found', 404);
