<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
cors();
$resource = segment(0);
match ($resource) {
    'track'     => require __DIR__ . '/routes/track.php',
    'analytics' => require __DIR__ . '/routes/analytics.php',
    default     => json_err('Not found', 404),
};
