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
    $st->execute([token_hash($token)]);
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

// ---------------------------------------------------------------------------
// Sessão: o banco guarda só o SHA-256 do token. Quem ler a tabela não consegue
// usar as sessões; o token em si só existe no navegador do cliente.
function token_hash(string $token): string {
    return hash('sha256', $token);
}

// IP de quem chamou. Atrás do proxy do EasyPanel o IP real é o primeiro do X-Forwarded-For.
function client_ip(?array $server = null): string {
    $server ??= $_SERVER;
    $xff = trim(explode(',', (string) ($server['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);
    if ($xff !== '' && filter_var($xff, FILTER_VALIDATE_IP)) return $xff;
    return (string) ($server['REMOTE_ADDR'] ?? '0.0.0.0');
}

// ---------------------------------------------------------------------------
// Limite de tentativas de login (falhas nos últimos 15 minutos).
// Por e-mail e IP pega o caso comum; só por e-mail pega quem troca de IP (ou forja o
// X-Forwarded-For); só por IP pega quem testa muitos e-mails.
const LOGIN_JANELA_MIN = 15;
const LOGIN_MAX_EMAIL_IP = 5;
const LOGIN_MAX_EMAIL = 20;
const LOGIN_MAX_IP = 30;

function login_bloqueado(int $porEmailIp, int $porEmail, int $porIp): bool {
    return $porEmailIp >= LOGIN_MAX_EMAIL_IP || $porEmail >= LOGIN_MAX_EMAIL || $porIp >= LOGIN_MAX_IP;
}

// Se o banco recusar (ex.: sem permissão de CREATE), o limite desliga e o login segue
// funcionando; o erro vai para o log do PHP.
function login_falhas_seguro(callable $fn, $padrao) {
    try { return $fn(); } catch (\Throwable $e) {
        error_log('[analytics] limite de login indisponível: ' . $e->getMessage());
        return $padrao;
    }
}

function login_falhas_tabela(): void {
    static $pronto = false;
    if ($pronto) return;
    pdo()->exec('CREATE TABLE IF NOT EXISTS analytics_login_falhas (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(190) NOT NULL,
        ip VARCHAR(45) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_email (email, created_at),
        INDEX idx_ip (ip, created_at)
    )');
    $pronto = true;
}

function login_excedeu_limite(string $email, string $ip): bool {
    return login_falhas_seguro(fn () => login_contar_e_decidir($email, $ip), false);
}

function login_contar_e_decidir(string $email, string $ip): bool {
    login_falhas_tabela();
    $st = pdo()->prepare(
        'SELECT COALESCE(SUM(email = ? AND ip = ?), 0) AS email_ip,
                COALESCE(SUM(email = ?), 0)            AS email,
                COALESCE(SUM(ip = ?), 0)               AS ip
         FROM analytics_login_falhas
         WHERE created_at >= NOW() - INTERVAL ' . LOGIN_JANELA_MIN . ' MINUTE
           AND (email = ? OR ip = ?)'
    );
    $st->execute([$email, $ip, $email, $ip, $email, $ip]);
    $c = $st->fetch();
    return login_bloqueado((int) $c['email_ip'], (int) $c['email'], (int) $c['ip']);
}

function login_registrar_falha(string $email, string $ip): void {
    login_falhas_seguro(function () use ($email, $ip) {
        login_falhas_tabela();
        pdo()->prepare('INSERT INTO analytics_login_falhas (email, ip) VALUES (?, ?)')->execute([$email, $ip]);
        pdo()->exec('DELETE FROM analytics_login_falhas WHERE created_at < NOW() - INTERVAL 1 DAY');
    }, null);
}

function login_limpar_falhas(string $email, string $ip): void {
    login_falhas_seguro(function () use ($email, $ip) {
        login_falhas_tabela();
        pdo()->prepare('DELETE FROM analytics_login_falhas WHERE email = ? AND ip = ?')->execute([$email, $ip]);
    }, null);
}
