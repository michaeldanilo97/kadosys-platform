<?php

declare(strict_types=1);

/*
| E-mails que dependem da hora (avisos da equipe, tarefas recebidas, prazos
| vencendo e lembretes). Rodar pelo Cron do cPanel a cada 5 minutos:
|
|   php /caminho/apps/neocable/bin/agendador.php --url=https://neo.kadosys.com.br
|
| --url e o endereco do sistema (vai nos botoes dos e-mails). Sem cron o
| sistema tambem envia, mas so enquanto alguem estiver com ele aberto.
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
    $r = \Neo\Core\Agendador::rodar($url, true);
} catch (\Throwable $e) {
    fwrite(STDERR, '[neo agendador] ' . $e::class . ': ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

echo '[neo agendador] ' . ($r === null ? 'outro envio em andamento' : 'e-mails: avisos ' . $r['avisos'] . ' · tarefas ' . $r['tarefas'] . ' · prazos ' . $r['prazos'] . ' · lembretes ' . $r['lembretes']) . PHP_EOL;
exit(0);
