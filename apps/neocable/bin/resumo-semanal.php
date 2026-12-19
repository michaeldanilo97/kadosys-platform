<?php

declare(strict_types=1);

/*
| Resumo semanal por e-mail - rodar pelo Cron do cPanel, uma vez por semana
| (ex.: segunda-feira 7h). Envia a semana anterior (seg-dom) uma vez so:
| se rodar de novo na mesma semana, nao repete. Desligar/destinatarios:
| tela Administracao > Resumo semanal.
|
|   php /caminho/apps/neocable/bin/resumo-semanal.php
|
| Opcional: --url=https://neo.kadosys.com.br (link do botao no e-mail).
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/vendor/autoload.php';

$config = require dirname(__DIR__) . '/config/config.php';
date_default_timezone_set($config['timezone']);

$url = 'https://neo.kadosys.com.br';

foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--url=')) {
        $url = rtrim(substr($arg, 6), '/');
    }
}

try {
    \Neo\Core\Migrador::aplicarPendentes();
    $r = \Neo\Models\ResumoSemanal::enviar($url, null, true);
} catch (\Throwable $e) {
    fwrite(STDERR, '[neo resumo] ' . $e::class . ': ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

if ($r['motivo'] !== null) {
    echo '[neo resumo] ' . $r['motivo'] . PHP_EOL;
    exit(0);
}

echo '[neo resumo] enviados: ' . $r['enviados'] . ($r['falhas'] !== [] ? ' · falhas: ' . implode(', ', $r['falhas']) : '') . PHP_EOL;
exit($r['falhas'] !== [] && $r['enviados'] === 0 ? 1 : 0);
