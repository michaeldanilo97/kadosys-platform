<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Configuracao geral - NeoCable Intelligence
|--------------------------------------------------------------------------
|
| Aplicacao interna da Neocable (neo.kadosys.com.br), isolada das demais
| aplicacoes Kadosys: banco, usuarios e sessao proprios.
|
| Valores sensiveis (senha do banco, token de instalacao) ficam em
| config/*.local.php, criados direto no servidor (fora do Git).
|
*/

$local = __DIR__ . '/app.local.php';
$overrides = is_file($local) ? require $local : [];

$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$basePath = preg_replace('#/public$#', '', $scriptDir);
$basePath = $basePath === '/' ? '' : rtrim((string) $basePath, '/');

return [
    'app_name' => 'NeoCable Intelligence',
    'env' => getenv('APP_ENV') ?: 'production',
    'debug' => filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOLEAN),
    'base_path' => $basePath,
    'timezone' => 'America/Sao_Paulo',
    'session_name' => 'neocable_session',
    // Sessao expira apos este tempo sem uso (segundos).
    'sessao_inatividade' => 60 * 60 * 4,
    // Token exigido na tela /instalacao (criacao do primeiro gestor).
    // Defina em config/app.local.php: return ['setup_token' => '...'];
    // A tela so funciona enquanto nao existir nenhum usuario.
    'setup_token' => (string) ($overrides['setup_token'] ?? (getenv('NEO_SETUP_TOKEN') ?: '')),
    // Tentativas de login erradas seguidas antes de bloquear por 15 min.
    'login_max_tentativas' => 5,
];
