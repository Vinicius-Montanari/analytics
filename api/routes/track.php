<?php
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_err('Método não permitido', 405);

$b = body();
$siteKey = is_string($b['site_key'] ?? null) ? trim($b['site_key']) : '';
$tipo = $b['tipo'] ?? '';
$tiposValidos = ['pageview','whatsapp_click','checkout_click','video_play','scroll','page_time'];

// Falha silenciosa: nunca vaza erro para o tracker; sempre 204.
if ($siteKey === '' || !in_array($tipo, $tiposValidos, true)) {
    http_response_code(204); exit;
}

$st = pdo()->prepare('SELECT id FROM analytics_sites WHERE site_key = ?');
$st->execute([$siteKey]);
$siteId = $st->fetchColumn();
if (!$siteId) { http_response_code(204); exit; }

$cut = static fn($v, $n) => is_string($v) ? mb_substr($v, 0, $n) : null;
$device = in_array($b['device'] ?? '', ['mobile','desktop'], true) ? $b['device'] : 'other';
$visitor = $cut($b['visitor_id'] ?? '', 32) ?: 'anon';
$meta = isset($b['meta']) && is_array($b['meta']) ? json_encode($b['meta'], JSON_UNESCAPED_UNICODE) : null;

try {
    pdo()->prepare(
      'INSERT INTO analytics_events
       (site_id, visitor_id, tipo, label, path, referrer, utm_source, utm_medium, utm_campaign, device, meta)
       VALUES (?,?,?,?,?,?,?,?,?,?,?)'
    )->execute([
      $siteId, $visitor, $tipo,
      $cut($b['label'] ?? null, 60),
      $cut($b['path'] ?? null, 255),
      $cut($b['referrer'] ?? null, 255),
      $cut($b['utm_source'] ?? null, 80),
      $cut($b['utm_medium'] ?? null, 80),
      $cut($b['utm_campaign'] ?? null, 120),
      $device, $meta,
    ]);
} catch (\Throwable $e) {
    // falha silenciosa — nunca vaza erro para o tracker
}

http_response_code(204);
