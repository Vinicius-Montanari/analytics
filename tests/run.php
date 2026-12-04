<?php
// Testes das funções puras da API. Rodar: php tests/run.php
require_once __DIR__ . '/../api/db.php';
require_once __DIR__ . '/../api/helpers.php';

$falhas = 0;
function igual($esperado, $obtido, string $nome): void {
    global $falhas;
    if ($esperado === $obtido) { echo "ok    $nome\n"; return; }
    $falhas++;
    echo "FALHA $nome: esperado " . var_export($esperado, true) . ', veio ' . var_export($obtido, true) . "\n";
}

// token_hash: o banco guarda só o hash, que cabe no CHAR(64) da coluna.
$token = bin2hex(random_bytes(32));
igual(64, strlen(token_hash($token)), 'hash do token tem 64 caracteres');
igual(token_hash($token), token_hash($token), 'hash é determinístico');
igual(false, token_hash($token) === $token, 'hash é diferente do token');

// client_ip: primeiro IP válido do X-Forwarded-For, senão REMOTE_ADDR.
igual('203.0.113.7', client_ip(['HTTP_X_FORWARDED_FOR' => '203.0.113.7, 10.0.0.2', 'REMOTE_ADDR' => '10.0.0.2']), 'usa o IP real do proxy');
igual('10.0.0.2', client_ip(['HTTP_X_FORWARDED_FOR' => 'lixo', 'REMOTE_ADDR' => '10.0.0.2']), 'ignora X-Forwarded-For inválido');
igual('10.0.0.2', client_ip(['REMOTE_ADDR' => '10.0.0.2']), 'sem proxy usa REMOTE_ADDR');
igual('0.0.0.0', client_ip([]), 'sem nada não quebra');

// login_bloqueado: qualquer um dos três limites bloqueia.
igual(false, login_bloqueado(4, 4, 4), 'abaixo dos limites libera');
igual(true, login_bloqueado(LOGIN_MAX_EMAIL_IP, 0, 0), 'bloqueia por e-mail e IP');
igual(true, login_bloqueado(0, LOGIN_MAX_EMAIL, 0), 'bloqueia por e-mail vindo de vários IPs');
igual(true, login_bloqueado(0, 0, LOGIN_MAX_IP), 'bloqueia IP testando vários e-mails');

// Sem banco (DB_HOST vazio): o limite falha aberto em vez de derrubar o login.
putenv('DB_HOST=127.0.0.1'); putenv('DB_PORT=1');
igual(false, login_excedeu_limite('a@b.com', '203.0.113.7'), 'sem banco o limite não bloqueia');

echo $falhas ? "\n$falhas falha(s)\n" : "\nTodos passaram\n";
exit($falhas ? 1 : 0);
