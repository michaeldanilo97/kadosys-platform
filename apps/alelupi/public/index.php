<?php

declare(strict_types=1);

/*
| Front controller - Alelupi (alelupi.com.br)
*/

spl_autoload_register(static function (string $classe): void {
    if (str_starts_with($classe, 'Alelupi\\')) {
        $arq = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($classe, 8)) . '.php';

        if (is_file($arq)) {
            require $arq;
        }
    }
});

use Alelupi\App;
use Alelupi\Sessao;
use Alelupi\Site;

date_default_timezone_set((string) App::config('timezone'));
ini_set('display_errors', App::config('debug') ? '1' : '0');
error_reporting(E_ALL);

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https://i.ytimg.com; frame-src https://www.youtube-nocookie.com; style-src 'self' 'unsafe-inline'; script-src 'self'; font-src 'self'; connect-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

try {
    Sessao::iniciar();
    (new Site())->atender($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
} catch (\Throwable $e) {
    error_log('[alelupi] ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    echo '<!DOCTYPE html><meta charset="utf-8"><title>Alelupi</title><p style="font-family:sans-serif;text-align:center;margin-top:3rem">Ops! Algo deu errado. Tente de novo daqui a pouquinho.</p>';
}
