<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Cron - Sincronizacao diaria dos anuncios do Mercado Livre (KADOSYS Hub)
|--------------------------------------------------------------------------
|
| Roda uma vez por dia (configurar no "Cron Jobs" do cPanel, ex.: de
| madrugada, 0 4 * * *):
|   php /home/kadosys1/public_html/apps/hub/cron/sincronizar_anuncios.php
|
| Percorre todas as contas do Mercado Livre conectadas (de lojas ativas)
| e traz os anuncios atualizados, usando o MESMO motor da sincronizacao
| manual da tela (Hub\Core\SincronizadorAnuncios), so que de uma vez
| (no CLI nao ha limite de tempo de requisicao). Tambem serve pra
| manter o refresh_token "vivo": o do Mercado Livre expira se ficar
| meses sem uso, e cada sincronizacao renova o token quando preciso.
|
| Uma conta com erro (token revogado, API fora) nao interrompe as
| demais - o erro fica registrado em ml_contas.ultimo_erro e aparece pro
| lojista na tela "Contas Mercado Livre".
|
*/

require dirname(__DIR__) . '/vendor/autoload.php';

use Hub\Core\MercadoLivreClient;
use Hub\Core\SincronizadorAnuncios;
use Hub\Models\ContaMl;

$config = require dirname(__DIR__) . '/config/config.php';
date_default_timezone_set($config['timezone']);

function log_cron_sync(string $mensagem): void
{
    fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . '] ' . $mensagem . "\n");
}

if (realpath($argv[0] ?? '') === __FILE__) {
    $client = new MercadoLivreClient();

    if (!$client->configurado()) {
        log_cron_sync('Integracao com o Mercado Livre nao configurada (config/mercadolivre.php) - nada a fazer.');
        exit(0);
    }

    $contas = ContaMl::conectadasDeLojasAtivas();
    log_cron_sync(sprintf('%d conta(s) conectada(s) para sincronizar.', count($contas)));

    $sincronizador = new SincronizadorAnuncios($client);
    $falhas = 0;

    foreach ($contas as $conta) {
        try {
            $resultado = $sincronizador->completa($conta);
        } catch (\Throwable $erro) {
            $resultado = ['ok' => false, 'erro' => $erro->getMessage(), 'processados' => 0];
        }

        if ($resultado['ok']) {
            log_cron_sync(sprintf(
                'Conta #%d (%s, loja #%d): %d anuncio(s) sincronizado(s), %d finalizado(s).',
                $conta->id,
                $conta->nickname,
                $conta->lojaId,
                $resultado['processados'],
                $resultado['finalizados'] ?? 0
            ));
        } else {
            $falhas++;
            log_cron_sync(sprintf('Conta #%d (%s): ERRO - %s', $conta->id, $conta->nickname, $resultado['erro'] ?? '?'));
        }
    }

    exit($falhas > 0 ? 1 : 0);
}
