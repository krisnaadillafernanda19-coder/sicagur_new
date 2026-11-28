<?php
function sicagur_local_test_enabled(): bool
{
    $envVal = getenv('APP_ENV');
    if ($envVal === false || $envVal === '') {
        $envVal = $_SERVER['APP_ENV'] ?? ($_ENV['APP_ENV'] ?? 'production');
    }
    $authVal = getenv('SICAGUR_TEST_AUTH');
    if ($authVal === false || $authVal === '') {
        $authVal = $_SERVER['SICAGUR_TEST_AUTH'] ?? ($_ENV['SICAGUR_TEST_AUTH'] ?? '');
    }
    $env = strtolower(trim((string) $envVal));
    $enabled = (string) $authVal === '1';
    $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return $env === 'development' && $enabled && in_array($remote, ['127.0.0.1', '::1'], true);
}
