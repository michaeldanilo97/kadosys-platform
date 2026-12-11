<?php

declare(strict_types=1);

namespace Hub\Core;

use Hub\Models\Anuncio;
use Hub\Models\ContaMl;

/**
 * Traz os anuncios de uma conta do Mercado Livre pra tabela local
 * `anuncios`, UMA PAGINA (ate 100 itens) por chamada de passo().
 *
 * Por que em passos: vendedor grande tem milhares de anuncios, e
 * hospedagem compartilhada corta a requisicao em ~30s. Entao a tela
 * chama POST /dashboard/anuncios/sincronizar varias vezes seguidas
 * (assets/js/sincronizar.js), repassando o scroll_id de uma pra outra
 * e mostrando o progresso; o cron diario (cron/sincronizar_anuncios.php)
 * usa o mesmo passo() num loop, ja que no CLI nao ha limite de tempo.
 *
 * Quando a varredura termina sem erro, os anuncios locais dessa conta
 * que nao vieram na listagem sao consultados um a um (em lotes de 20)
 * pra pegar o status real - assim um anuncio finalizado/excluido no
 * Mercado Livre nao fica aparecendo como ativo no painel, sem depender
 * de quais status a busca do Mercado Livre devolve por padrao.
 */
final class SincronizadorAnuncios
{
    public const POR_PASSO = 100;

    public function __construct(private readonly MercadoLivreClient $client)
    {
    }

    /**
     * @return array{ok:bool, erro?:string, processados?:int, total?:int, scroll_id?:?string, concluido?:bool, finalizados?:int}
     */
    public function passo(ContaMl $conta, ?string $scrollId): array
    {
        $api = $conta->clienteAutenticado($this->client);

        if ($api === null) {
            $atual = ContaMl::find($conta->id, $conta->lojaId);

            return ['ok' => false, 'erro' => $atual?->ultimoErro ?? 'Não foi possível autenticar a conta no Mercado Livre.'];
        }

        $primeiroPasso = $scrollId === null || $scrollId === '';

        if ($primeiroPasso) {
            ContaMl::marcarSincronizacaoIniciada($conta->id);
        }

        $lista = $api->listarIdsItens($conta->mlUserId, $primeiroPasso ? null : $scrollId, self::POR_PASSO);

        if ($lista['status'] !== 200) {
            $erro = MercadoLivreClient::mensagemErro($lista);
            ContaMl::registrarErro($conta->id, $erro);

            return ['ok' => false, 'erro' => $erro];
        }

        $ids = array_values(array_filter(
            $lista['body']['results'] ?? [],
            static fn ($id) => is_string($id) && $id !== ''
        ));
        $total = (int) ($lista['body']['paging']['total'] ?? 0);

        if ($ids === []) {
            return $this->concluir($api, $conta, $total);
        }

        $processados = 0;

        foreach (array_chunk($ids, MercadoLivreClient::MULTIGET_MAX) as $lote) {
            $resposta = $api->buscarItens($lote);

            if ($resposta['status'] !== 200) {
                $erro = MercadoLivreClient::mensagemErro($resposta);
                ContaMl::registrarErro($conta->id, $erro);

                return ['ok' => false, 'erro' => $erro];
            }

            foreach ($resposta['body'] as $entrada) {
                // Item individual com erro (ex.: 404 de um item recem
                // excluido) so e pulado - nao derruba o lote inteiro.
                if ((int) ($entrada['code'] ?? 0) !== 200 || empty($entrada['body']['id'])) {
                    continue;
                }

                Anuncio::upsertDoMl($conta->lojaId, $conta->id, $entrada['body']);
                $processados++;
            }
        }

        $proximoScroll = $lista['body']['scroll_id'] ?? null;

        // Sem scroll_id (ou menos itens que o pedido) = foi a ultima
        // pagina; conclui ja, sem precisar de mais uma ida a API.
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
        $scrollId = null;
        $processados = 0;

        // Trava de seguranca contra loop infinito caso a API devolva
        // sempre o mesmo scroll_id: 2000 passos = 200 mil anuncios.
        for ($i = 0; $i < 2000; $i++) {
            // Recarrega a conta a cada pagina: se o passo anterior renovou
            // o token, o objeto antigo ainda carrega o refresh_token ja
            // usado (o do Mercado Livre e de uso unico) e a proxima
            // renovacao falharia, derrubando a conexao.
            $conta = ContaMl::find($conta->id, $conta->lojaId) ?? $conta;
            $passo = $this->passo($conta, $scrollId);

            if (!$passo['ok']) {
                return ['ok' => false, 'erro' => $passo['erro'] ?? 'Erro desconhecido.', 'processados' => $processados, 'finalizados' => 0];
            }

            $processados += (int) ($passo['processados'] ?? 0);

            if (!empty($passo['concluido'])) {
                return ['ok' => true, 'processados' => $processados, 'finalizados' => (int) ($passo['finalizados'] ?? 0)];
            }

            $scrollId = $passo['scroll_id'] ?? null;
        }

        return ['ok' => false, 'erro' => 'Sincronização interrompida (limite de páginas atingido).', 'processados' => $processados, 'finalizados' => 0];
    }

    /**
     * Teto de anuncios "ausentes" re-consultados ao final de cada
     * sincronizacao (20 por chamada a API) - o que passar disso fica pra
     * proxima sincronizacao, pra nao estourar o tempo da requisicao.
     */
    private const MAX_AUSENTES_POR_SINCRONIZACAO = 400;

    /**
     * @return array{ok:bool, processados:int, total:int, scroll_id:null, concluido:bool, finalizados:int}
     */
    private function concluir(MercadoLivreClient $api, ContaMl $conta, int $total): array
    {
        $atual = ContaMl::find($conta->id, $conta->lojaId);
        $finalizados = 0;

        if ($atual?->sincronizacaoIniciadaEm !== null) {
            $ausentes = Anuncio::idsNaoSincronizadosDesde($conta->id, $atual->sincronizacaoIniciadaEm, self::MAX_AUSENTES_POR_SINCRONIZACAO);

            foreach (array_chunk($ausentes, MercadoLivreClient::MULTIGET_MAX) as $lote) {
                $resposta = $api->buscarItens($lote);

                if ($resposta['status'] !== 200) {
                    break;
                }

                // O multiget devolve uma entrada por ID, na mesma ordem
                // pedida - e a de 404 nao traz o ID no corpo.
                foreach (array_values($resposta['body']) as $i => $entrada) {
                    $codigo = (int) ($entrada['code'] ?? 0);

                    if ($codigo === 200 && !empty($entrada['body']['id'])) {
                        Anuncio::upsertDoMl($conta->lojaId, $conta->id, $entrada['body']);
                        if (($entrada['body']['status'] ?? '') === 'closed') {
                            $finalizados++;
                        }
                    } elseif ($codigo === 404 && isset($lote[$i])) {
                        // Excluido de vez no Mercado Livre.
                        Anuncio::marcarFinalizado($conta->id, $lote[$i]);
                        $finalizados++;
                    }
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
}
