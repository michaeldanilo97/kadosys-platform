<?php

declare(strict_types=1);

namespace Hub\Core;

use Hub\Models\Anuncio;
use Hub\Models\ContaMl;

/**
 * Traz os anuncios de uma conta do Mercado Livre pra tabela local
 * `anuncios`, UMA PAGINA por chamada de passo().
 *
 * Por que em passos: vendedor grande tem milhares de anuncios, e
 * hospedagem compartilhada corta a requisicao em ~30s. Entao a tela
 * chama POST /dashboard/anuncios/sincronizar varias vezes seguidas
 * (assets/js/sincronizar.js), repassando o cursor de uma pra outra e
 * mostrando o progresso; o cron diario (cron/sincronizar_anuncios.php)
 * usa o mesmo passo() num loop, ja que no CLI nao ha limite de tempo.
 *
 * Dois caminhos pra listar os IDs, porque o Mercado Livre recusa alguns
 * endpoints pra aplicativos novos (403 "Resource deprecated", visto em
 * producao - ver MercadoLivreClient::recursoDescontinuado()):
 *   1. modo "scan" (sem limite de quantidade) - cursor = scroll_id;
 *   2. se o scan for recusado: busca paginada comum, separada por
 *      status (ativos, depois pausados) - cursor = "pg:<status>:<offset>:<total anteriores>".
 *      A busca paginada so alcanca os primeiros 1000 anuncios de cada
 *      status.
 * Pros detalhes, o mesmo: tenta a consulta em lote (20 por vez) e, se
 * recusada, busca anuncio por anuncio.
 *
 * Quando a varredura termina sem erro, os anuncios locais dessa conta
 * que nao vieram na listagem sao consultados um a um pra pegar o status
 * real - assim um anuncio finalizado/excluido no Mercado Livre nao fica
 * aparecendo como ativo no painel.
 */
final class SincronizadorAnuncios
{
    /** Itens por passo no modo scan / na busca paginada. */
    public const POR_PASSO = 50;

    private const PREFIXO_PAGINADO = 'pg:';

    /** Status percorridos na busca paginada (fallback do scan). */
    private const STATUS_PAGINADOS = ['active', 'paused'];

    /** Limite da busca paginada do Mercado Livre (offset + limit). */
    private const MAX_OFFSET_PAGINADO = 1000;

    /** Teto de anuncios "ausentes" re-consultados ao final de cada sincronizacao. */
    private const MAX_AUSENTES_POR_SINCRONIZACAO = 200;

    /** Vira true quando o lote (/items?ids=) foi recusado nesta execucao. */
    private bool $multigetIndisponivel = false;

    public function __construct(private readonly MercadoLivreClient $client)
    {
    }

    /**
     * @return array{ok:bool, erro?:string, processados?:int, total?:int, scroll_id?:?string, concluido?:bool, finalizados?:int}
     */
    public function passo(ContaMl $conta, ?string $cursor): array
    {
        $api = $conta->clienteAutenticado($this->client);

        if ($api === null) {
            $atual = ContaMl::find($conta->id, $conta->lojaId);

            return ['ok' => false, 'erro' => $atual?->ultimoErro ?? 'Não foi possível autenticar a conta no Mercado Livre.'];
        }

        $cursor = $cursor !== null && $cursor !== '' ? $cursor : null;

        if ($cursor === null) {
            ContaMl::marcarSincronizacaoIniciada($conta->id);
        }

        if ($cursor !== null && str_starts_with($cursor, self::PREFIXO_PAGINADO)) {
            return $this->passoPaginado($api, $conta, $cursor);
        }

        $lista = $api->listarIdsItens($conta->mlUserId, $cursor, self::POR_PASSO);

        if (MercadoLivreClient::recursoDescontinuado($lista)) {
            // Scan recusado pra este app: recomeca pela busca paginada.
            return $this->passoPaginado($api, $conta, self::PREFIXO_PAGINADO . '0:0:0');
        }

        if ($lista['status'] !== 200) {
            return $this->falhar($conta, $lista, 'listagem dos anúncios (scan)');
        }

        $ids = $this->idsValidos($lista['body']['results'] ?? []);
        $total = (int) ($lista['body']['paging']['total'] ?? 0);

        if ($ids === []) {
            return $this->concluir($api, $conta, $total);
        }

        $processados = $this->gravarDetalhes($api, $conta, $ids, $erro);

        if ($erro !== null) {
            return $erro;
        }

        $proximoScroll = $lista['body']['scroll_id'] ?? null;

        if (!is_string($proximoScroll) || $proximoScroll === '' || count($ids) < self::POR_PASSO) {
            $fim = $this->concluir($api, $conta, $total);
            $fim['processados'] = $processados;

            return $fim;
        }

        return [
            'ok' => true,
            'processados' => $processados,
            'total' => $total,
            'scroll_id' => $proximoScroll,
            'concluido' => false,
        ];
    }

    /**
     * Sincronizacao completa de uma vez (usada pelo cron, sem limite de
     * tempo).
     *
     * @return array{ok:bool, erro?:string, processados:int, finalizados:int}
     */
    public function completa(ContaMl $conta): array
    {
        $cursor = null;
        $processados = 0;

        // Trava de seguranca contra loop infinito: 4000 passos de 50.
        for ($i = 0; $i < 4000; $i++) {
            // Recarrega a conta a cada pagina: se o passo anterior renovou
            // o token, o objeto antigo ainda carrega o refresh_token ja
            // usado (o do Mercado Livre e de uso unico) e a proxima
            // renovacao falharia, derrubando a conexao.
            $conta = ContaMl::find($conta->id, $conta->lojaId) ?? $conta;
            $passo = $this->passo($conta, $cursor);

            if (!$passo['ok']) {
                return ['ok' => false, 'erro' => $passo['erro'] ?? 'Erro desconhecido.', 'processados' => $processados, 'finalizados' => 0];
            }

            $processados += (int) ($passo['processados'] ?? 0);

            if (!empty($passo['concluido'])) {
                return ['ok' => true, 'processados' => $processados, 'finalizados' => (int) ($passo['finalizados'] ?? 0)];
            }

            $cursor = $passo['scroll_id'] ?? null;
        }

        return ['ok' => false, 'erro' => 'Sincronização interrompida (limite de páginas atingido).', 'processados' => $processados, 'finalizados' => 0];
    }

    // ------------------------------------------------------------------

    /**
     * Um passo da busca paginada. Cursor: "pg:<indice do status>:<offset>:<total dos status anteriores>".
     */
    private function passoPaginado(MercadoLivreClient $api, ContaMl $conta, string $cursor): array
    {
        $partes = explode(':', substr($cursor, strlen(self::PREFIXO_PAGINADO)));
        $indice = max(0, (int) ($partes[0] ?? 0));
        $offset = max(0, (int) ($partes[1] ?? 0));
        $totalAnteriores = max(0, (int) ($partes[2] ?? 0));

        if (!isset(self::STATUS_PAGINADOS[$indice])) {
            return $this->concluir($api, $conta, $totalAnteriores);
        }

        $status = self::STATUS_PAGINADOS[$indice];
        $lista = $api->listarIdsItensPaginado($conta->mlUserId, $status, $offset, self::POR_PASSO);

        if ($lista['status'] !== 200) {
            return $this->falhar($conta, $lista, 'listagem dos anúncios (' . $status . ')');
        }

        $ids = $this->idsValidos($lista['body']['results'] ?? []);
        $totalStatus = (int) ($lista['body']['paging']['total'] ?? 0);
        $processados = 0;

        if ($ids !== []) {
            $processados = $this->gravarDetalhes($api, $conta, $ids, $erro);

            if ($erro !== null) {
                return $erro;
            }
        }

        $proximoOffset = $offset + self::POR_PASSO;
        $acabouStatus = $ids === []
            || count($ids) < self::POR_PASSO
            || $proximoOffset >= min($totalStatus, self::MAX_OFFSET_PAGINADO);

        $proximoCursor = $acabouStatus
            ? self::PREFIXO_PAGINADO . ($indice + 1) . ':0:' . ($totalAnteriores + $totalStatus)
            : self::PREFIXO_PAGINADO . $indice . ':' . $proximoOffset . ':' . $totalAnteriores;

        if ($acabouStatus && !isset(self::STATUS_PAGINADOS[$indice + 1])) {
            $fim = $this->concluir($api, $conta, $totalAnteriores + $totalStatus);
            $fim['processados'] = $processados;

            return $fim;
        }

        return [
            'ok' => true,
            'processados' => $processados,
            // Os status seguintes ainda nao tem total conhecido - a barra
            // de progresso e aproximada ate o ultimo status.
            'total' => $totalAnteriores + $totalStatus,
            'scroll_id' => $proximoCursor,
            'concluido' => false,
        ];
    }

    /**
     * Busca os detalhes dos IDs (em lote; anuncio por anuncio se o lote
     * for recusado) e grava cada um. Em erro, devolve o array de falha em
     * $erro.
     *
     * @param array<int, string> $ids
     */
    private function gravarDetalhes(MercadoLivreClient $api, ContaMl $conta, array $ids, ?array &$erro): int
    {
        $erro = null;
        $processados = 0;

        foreach ($this->buscarDetalhes($api, $ids) as $resultado) {
            if (isset($resultado['falha'])) {
                $erro = $this->falhar($conta, $resultado['falha'], $resultado['etapa']);

                return $processados;
            }

            if ($resultado['code'] === 200 && !empty($resultado['body']['id'])) {
                Anuncio::upsertDoMl($conta->lojaId, $conta->id, $resultado['body']);
                $processados++;
            }
        }

        return $processados;
    }

    /**
     * Uma entrada por ID, na ordem pedida: ['id', 'code', 'body'] - ou
     * uma entrada ['falha' => resposta, 'etapa' => ...] se a API recusar
     * de um jeito que nao da pra contornar.
     *
     * @param array<int, string> $ids
     * @return iterable<int, array>
     */
    private function buscarDetalhes(MercadoLivreClient $api, array $ids): iterable
    {
        foreach (array_chunk($ids, MercadoLivreClient::MULTIGET_MAX) as $lote) {
            if (!$this->multigetIndisponivel) {
                $resposta = $api->buscarItens($lote);

                if (MercadoLivreClient::recursoDescontinuado($resposta)) {
                    $this->multigetIndisponivel = true;
                } elseif ($resposta['status'] !== 200) {
                    yield ['falha' => $resposta, 'etapa' => 'detalhes dos anúncios (lote)'];

                    return;
                } else {
                    // O multiget devolve uma entrada por ID, na mesma
                    // ordem pedida - e a de 404 nao traz o ID no corpo.
                    foreach (array_values($resposta['body']) as $i => $entrada) {
                        if (isset($lote[$i])) {
                            yield ['id' => $lote[$i], 'code' => (int) ($entrada['code'] ?? 0), 'body' => $entrada['body'] ?? []];
                        }
                    }

                    continue;
                }
            }

            foreach ($lote as $id) {
                $resposta = $api->buscarItem($id);

                if ($resposta['status'] === 200 || $resposta['status'] === 404) {
                    yield ['id' => $id, 'code' => $resposta['status'], 'body' => $resposta['body']];
                    continue;
                }

                yield ['falha' => $resposta, 'etapa' => 'detalhes do anúncio ' . $id];

                return;
            }
        }
    }

    /**
     * @return array{ok:bool, processados:int, total:int, scroll_id:null, concluido:bool, finalizados:int}
     */
    private function concluir(MercadoLivreClient $api, ContaMl $conta, int $total): array
    {
        $atual = ContaMl::find($conta->id, $conta->lojaId);
        $finalizados = 0;

        if ($atual?->sincronizacaoIniciadaEm !== null) {
            $ausentes = Anuncio::idsNaoSincronizadosDesde($conta->id, $atual->sincronizacaoIniciadaEm, self::MAX_AUSENTES_POR_SINCRONIZACAO);

            foreach ($this->buscarDetalhes($api, $ausentes) as $resultado) {
                if (isset($resultado['falha'])) {
                    // Nao e critico: ficam pra proxima sincronizacao.
                    break;
                }

                if ($resultado['code'] === 200 && !empty($resultado['body']['id'])) {
                    Anuncio::upsertDoMl($conta->lojaId, $conta->id, $resultado['body']);
                    if (($resultado['body']['status'] ?? '') === 'closed') {
                        $finalizados++;
                    }
                } elseif ($resultado['code'] === 404) {
                    // Excluido de vez no Mercado Livre.
                    Anuncio::marcarFinalizado($conta->id, $resultado['id']);
                    $finalizados++;
                }
            }
        }

        ContaMl::marcarSincronizada($conta->id);

        return [
            'ok' => true,
            'processados' => 0,
            'total' => $total,
            'scroll_id' => null,
            'concluido' => true,
            'finalizados' => $finalizados,
        ];
    }

    /** @return array<int, string> */
    private function idsValidos(mixed $resultados): array
    {
        if (!is_array($resultados)) {
            return [];
        }

        return array_values(array_filter($resultados, static fn ($id) => is_string($id) && $id !== ''));
    }

    /** @return array{ok:false, erro:string} */
    private function falhar(ContaMl $conta, array $resposta, string $etapa): array
    {
        $erro = 'Falha na ' . $etapa . ': ' . MercadoLivreClient::mensagemErro($resposta);
        ContaMl::registrarErro($conta->id, $erro);

        // 401 = token recusado (ex.: o vendedor desvinculou o app no
        // Mercado Livre): tenta renovar; se nao der, a conta vira "expirada".
        if (($resposta['status'] ?? 0) === 401) {
            $conta->aposRecusaDoToken($this->client);
        }

        return ['ok' => false, 'erro' => $erro];
    }
}
