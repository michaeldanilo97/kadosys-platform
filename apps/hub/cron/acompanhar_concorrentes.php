<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Cron - Preco dos concorrentes acompanhados (KADOSYS Hub)
|--------------------------------------------------------------------------
|
| Atualiza o preco dos concorrentes que o Hub acompanha sozinho (os que
| apareceram ao comparar um anuncio - tabela anuncio_concorrentes).
| Configurar no "Cron Jobs" do cPanel, ex.: a cada 6 horas (0 0,6,12,18 * * *):
|   php /home/kadosys1/public_html/apps/hub/cron/acompanhar_concorrentes.php
|
| So usa a API oficial, com o token de cada conta:
|   1. /products/{id}/items - ofertas do produto do catalogo (lote);
|   2. /items?ids= (multiget) - os que nao sao de catalogo.
| Recurso que o Mercado Livre recusar (403) e pulado nesta rodada; nada
| e lido de paginas do site.
|
*/

require dirname(__DIR__) . '/vendor/autoload.php';

use Hub\Core\MercadoLivreClient;
use Hub\Models\AnuncioConcorrente;
use Hub\Models\ContaMl;

$config = require dirname(__DIR__) . '/config/config.php';
date_default_timezone_set($config['timezone']);

/** Produtos do catalogo consultados por conta em cada rodada (respeita o limite de requisicoes). */
const MAX_PRODUTOS_POR_CONTA = 60;

function log_cron_concorrentes(string $mensagem): void
{
    fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . '] ' . $mensagem . "\n");
}

/**
 * Atualiza os concorrentes de uma conta. Retorna [atualizados, sem_preco].
 *
 * @param array<int, array> $linhas
 * @return array{0:int, 1:int}
 */
function atualizar_concorrentes(MercadoLivreClient $api, array $linhas): array
{
    $porItem = [];
    $porProduto = [];

    foreach ($linhas as $l) {
        $porItem[(string) $l['ml_item_id']][] = (int) $l['id'];

        if (!empty($l['produto_catalogo'])) {
            $porProduto[(string) $l['produto_catalogo']] = true;
        }
    }

    $lidos = [];
    $produtosRecusados = false;

    foreach (array_slice(array_keys($porProduto), 0, MAX_PRODUTOS_POR_CONTA) as $produto) {
        $r = $api->itensDoProdutoCatalogo($produto, 50);

        if ($r['status'] === 403) {
            $produtosRecusados = true;
            break;
        }

        foreach ($r['status'] === 200 ? (array) ($r['body']['results'] ?? []) : [] as $oferta) {
            $id = strtoupper((string) ($oferta['item_id'] ?? ''));

            if ($id !== '' && isset($porItem[$id]) && is_numeric($oferta['price'] ?? null)) {
                $lidos[$id] = [(float) $oferta['price'], isset($oferta['shipping']['free_shipping']) ? (bool) $oferta['shipping']['free_shipping'] : null];
            }
        }
    }

    if ($produtosRecusados) {
        log_cron_concorrentes('  ofertas do catalogo recusadas pelo Mercado Livre (403) - seguindo com o multiget.');
    }

    $faltam = array_values(array_filter(array_keys($porItem), static fn ($id) => !isset($lidos[$id])));

    foreach (array_chunk($faltam, MercadoLivreClient::MULTIGET_MAX) as $lote) {
        $r = $api->precosDeItens($lote);

        if ($r['status'] !== 200) {
            log_cron_concorrentes('  multiget: HTTP ' . $r['status'] . ' - lote pulado.');
            continue;
        }

        foreach ((array) $r['body'] as $res) {
            $corpo = is_array($res['body'] ?? null) ? $res['body'] : [];
            $id = strtoupper((string) ($corpo['id'] ?? ''));

            if ((int) ($res['code'] ?? 0) === 200 && $id !== '' && is_numeric($corpo['price'] ?? null) && ($corpo['status'] ?? 'active') === 'active') {
                $lidos[$id] = [(float) $corpo['price'], isset($corpo['shipping']['free_shipping']) ? (bool) $corpo['shipping']['free_shipping'] : null];
            }
        }
    }

    $atualizados = 0;

    foreach ($lidos as $id => [$preco, $frete]) {
        foreach ($porItem[$id] as $linhaId) {
            AnuncioConcorrente::atualizarPreco($linhaId, $preco, $frete);
            $atualizados++;
        }
    }

    return [$atualizados, count($porItem) - count($lidos)];
}

if (realpath($argv[0] ?? '') === __FILE__) {
    $client = new MercadoLivreClient();

    if (!$client->configurado()) {
        log_cron_concorrentes('Integracao com o Mercado Livre nao configurada - nada a fazer.');
        exit(0);
    }

    foreach (ContaMl::conectadasDeLojasAtivas() as $conta) {
        try {
            $linhas = AnuncioConcorrente::daConta($conta->id);

            if ($linhas === []) {
                continue;
            }

            $api = $conta->clienteAutenticado($client);

            if ($api === null) {
                log_cron_concorrentes(sprintf('Conta #%d (%s): sem acesso - reconecte a conta.', $conta->id, $conta->nickname));
                continue;
            }

            [$ok, $sem] = atualizar_concorrentes($api, $linhas);
            log_cron_concorrentes(sprintf('Conta #%d (%s): %d preco(s) atualizado(s), %d concorrente(s) sem preco liberado.', $conta->id, $conta->nickname, $ok, $sem));
        } catch (\Throwable $erro) {
            log_cron_concorrentes(sprintf('Conta #%d (%s): ERRO - %s', $conta->id, $conta->nickname, $erro->getMessage()));
        }
    }

    exit(0);
}
