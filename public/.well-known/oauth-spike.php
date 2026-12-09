<?php

// SPIKE A07 (descartável, não vai para main). Responde o que o servidor recebe.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$body = file_get_contents('php://input');

echo json_encode([
    'method' => $_SERVER['REQUEST_METHOD'] ?? null,
    'uri' => $_SERVER['REQUEST_URI'] ?? null,
    'has_authorization_header' => isset($_SERVER['HTTP_AUTHORIZATION']) || isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']),
    'content_type' => $_SERVER['CONTENT_TYPE'] ?? null,
    'body_bytes' => strlen((string) $body),
    'php_version' => PHP_VERSION,
    'outbound_https' => (function () {
        $ctx = stream_context_create(['http' => ['timeout' => 5]]);
        $r = @file_get_contents('https://chatgpt.com/', false, $ctx, 0, 64);

        return $r !== false;
    })(),
], JSON_UNESCAPED_SLASHES);
