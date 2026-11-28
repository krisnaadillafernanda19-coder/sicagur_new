<?php
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$path = str_replace('\\', '/', $path);
if (preg_match('~(?:^|/)(?:uploads|database|config|includes)(?:/|$)~i', $path)
    || preg_match('~\.(?:sql|md|json|docx|env|ini|log|bak|zip)$~i', $path)
    || str_contains($path, '/.')) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Akses langsung ke berkas internal tidak diizinkan.';
    return true;
}
return false;
