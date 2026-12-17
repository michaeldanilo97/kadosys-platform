<?php

declare(strict_types=1);

/*
| Front Controller - NeoCable Intelligence (neo.kadosys.com.br)
*/

use Neo\Core\Request;
use Neo\Core\Router;
use Neo\Core\Session;
use Neo\Core\View;

require dirname(__DIR__) . '/vendor/autoload.php';

$config = require dirname(__DIR__) . '/config/config.php';
date_default_timezone_set($config['timezone']);

if ($config['debug']) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

// Cabecalhos de seguranca basicos.
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

Session::start($config['session_name']);
View::setBasePath(dirname(__DIR__) . '/resources/views');

$router = new Router(Request::capture(), $config['base_path'], $config);
require dirname(__DIR__) . '/routes/web.php';

try {
    // Banco acompanha as fases sozinho (database/migracoes).
    \Neo\Core\Migrador::aplicarPendentes();
    $router->dispatch();
} catch (\Neo\Core\BancoIndisponivel $erro) {
    // Erro de configuracao do banco: mostra o motivo (sem senha) para corrigir no cPanel.
    error_log('[neo] banco: ' . $erro->getMessage());
    Router::erro(503, 'Banco de dados indisponível', $erro->getMessage(), $config);
} catch (\Throwable $erro) {
    error_log('[neo] ' . $erro::class . ': ' . $erro->getMessage() . ' em ' . $erro->getFile() . ':' . $erro->getLine());
    Router::erro(500, 'Erro interno', $config['debug'] ? $erro->getMessage() : 'Algo deu errado. Tente novamente; se continuar, avise o gestor.', $config);
}
