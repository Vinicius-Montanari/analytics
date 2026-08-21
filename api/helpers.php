<?php
function cors(): void {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    header('Access-Control-Max-Age: 86400');
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }
}
function json_ok(mixed $data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}
function json_err(string $msg, int $code = 400): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}
function body(): array {
    $raw = file_get_contents('php://input');
    return $raw ? (json_decode($raw, true) ?? []) : [];
}
function segment(int $n): string {
    $path = $_SERVER['PATH_INFO'] ?? '';
    if ($path === '') {
        $uri = strtok($_SERVER['REQUEST_URI'] ?? '', '?');
        $uri = preg_replace('#^/+api/?#', '', $uri);
        $path = '/' . $uri;
    }
    $parts = explode('/', trim($path, '/'));
    return $parts[$n] ?? '';
}
// Lê o header Authorization de forma robusta (Apache às vezes não o repassa ao PHP).
function auth_header(): string {
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($h === '' && function_exists('apache_request_headers')) {
        $hdrs = apache_request_headers();
        $h = $hdrs['Authorization'] ?? $hdrs['authorization'] ?? '';
    }
    return $h;
}

// Auth ISOLADA do cliente (nunca toca `usuarios`/CRM)
function authCliente(): array {
    $header = auth_header();
    if (!str_starts_with($header, 'Bearer ')) json_err('Não autorizado', 401);
    $token = trim(substr($header, 7));
    if ($token === '') json_err('Token inválido', 401);
    $st = pdo()->prepare(
        'SELECT c.id, c.nome, c.email, c.must_change_password
         FROM analytics_sessoes s
         JOIN analytics_clientes c ON c.id = s.cliente_id
         WHERE s.token = ? AND s.expires_at > NOW() AND c.ativo = 1'
    );
    $st->execute([$token]);
    $cliente = $st->fetch();
    if (!$cliente) json_err('Sessão inválida ou expirada', 401);
    $cliente['must_change_password'] = (int) $cliente['must_change_password'];
    // Anexa o site. Preferência: vínculo direto via analytics_clientes.site_id — é o que
    // permite mais de uma pessoa acompanhar o mesmo site (dono + cliente).
    // O catch cobre bancos onde a coluna ainda não foi criada (cai no vínculo por posse).
    $site = null;
    try {
        $st2 = pdo()->prepare(
            'SELECT s.id, s.nome, s.site_key, s.dominio
             FROM analytics_clientes c
             JOIN analytics_sites s ON s.id = c.site_id
             WHERE c.id = ?'
        );
        $st2->execute([$cliente['id']]);
        $site = $st2->fetch() ?: null;
    } catch (PDOException) {}
    if (!$site) {
        $st2 = pdo()->prepare('SELECT id, nome, site_key, dominio FROM analytics_sites WHERE cliente_id = ? ORDER BY id LIMIT 1');
        $st2->execute([$cliente['id']]);
        $site = $st2->fetch() ?: null;
    }
    $cliente['site'] = $site;
    return $cliente;
}
