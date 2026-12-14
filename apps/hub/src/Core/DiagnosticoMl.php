<?php

declare(strict_types=1);

namespace Hub\Core;

/**
 * Diagnostico da API do Mercado Livre para uma conta conectada (Contas >
 * "Diagnostico da API"): testa, de dentro do servidor e com o token da
 * conta, cada recurso que o Hub usa e mostra o que o Mercado Livre
 * respondeu. Serve pra saber o que esta liberado pro aplicativo e pra
 * abrir chamado no suporte do Mercado Livre com os dados certos.
 *
 * Inclui a consulta do proprio aplicativo (/applications/{app_id}): os
 * escopos "urn:mp:..." indicam aplicativo misturado com o Mercado Pago,
 * que o Mercado Livre pediu pra separar (desde 30/08/2026).
 */
final class DiagnosticoMl
{
    private const TERMO_TESTE = 'fone bluetooth';

    /** @var array<int, array{nome:string, caminho:string, status:int, ok:bool, resumo:string, detalhe:string}> */
    private array $testes = [];


    public function __construct(private readonly MercadoLivreClient $api, private readonly int $mlUserId, private readonly string $siteId = 'MLB')
    {
    }

    /**
     * @param array<int, string> $meusItens alguns codigos de anuncios da conta
     * @return array{testes: array, escopos: array<int, string>, escopos_mp: array<int, string>, app: array}
     */
    public function executar(array $meusItens, ?string $itemConcorrente = null): array
    {
        $site = rawurlencode($this->siteId);

        // 1. Token / usuario
        $this->testar('Token da conta (usuário)', '/users/me', function (array $b) {
            return 'Conta ' . ($b['nickname'] ?? '?') . ' (ID ' . ($b['id'] ?? '?') . ').';
        });
        // Sem dados pessoais (CPF, e-mail, endereco, telefone) na tela.
        $ultimo = count($this->testes) - 1;
        $this->testes[$ultimo]['detalhe'] = '';

        // 2. Aplicativo e escopos
        $app = $this->api->aplicativo();
        $escopos = [];

        foreach ((array) ($app['body']['scopes'] ?? []) as $escopo) {
            if (is_string($escopo)) {
                $escopos[] = $escopo;
            }
        }

        $escoposMp = array_values(array_filter($escopos, static fn ($e) => str_starts_with($e, 'urn:mp:')));
        $this->registrar(
            'Aplicativo (App ID ' . $this->api->appId() . ')',
            '/applications/' . $this->api->appId(),
            $app,
            $app['status'] === 200
                ? sprintf(
                    '"%s" - %d escopo(s)%s.',
                    (string) ($app['body']['name'] ?? '?'),
                    count($escopos),
                    $escoposMp !== [] ? ', ATENÇÃO: ' . count($escoposMp) . ' escopo(s) do Mercado Pago (urn:mp:...) - o aplicativo precisa ser separado' : ', nenhum escopo do Mercado Pago (urn:mp:)'
                )
                : null,
            $app['status'] === 200 && $escoposMp === []
        );

        // 3. Busca de anuncios: UMA chamada controlada, com o token atual.
        // Guarda status, corpo completo, headers relevantes e o tipo da falha.
        $caminhoBusca = "/sites/{$site}/search?q=" . rawurlencode(self::TERMO_TESTE) . '&limit=3';
        $busca = $this->api->consultar($caminhoBusca);
        $cabecalhos = $this->cabecalhosRelevantes($this->api->cabecalhosUltimaResposta());
        $this->registrar(
            'Busca de anúncios (/sites/' . $this->siteId . '/search)',
            $caminhoBusca,
            $busca,
            $busca['status'] === 200 ? $this->resumoBusca($busca['body']) : 'Recusado: ' . MercadoLivreClient::mensagemErro($busca) . ' - tipo: ' . MercadoLivreClient::classificarErro($busca) . '.'
        );
        $this->testes[count($this->testes) - 1]['detalhe'] = mb_substr(
            'Corpo: ' . json_encode($busca['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            . ($cabecalhos !== [] ? "\nHeaders: " . implode('; ', array_map(static fn ($k, $v) => "{$k}: {$v}", array_keys($cabecalhos), $cabecalhos)) : ''),
            0,
            1500,
            'UTF-8'
        );

        $this->testar('Lista dos seus anúncios (/users/{id}/items/search)', "/users/{$this->mlUserId}/items/search?limit=1", fn (array $b) => $this->resumoBusca($b));

        $outroItem = $itemConcorrente;

        foreach (($busca['status'] === 200 ? $busca['body']['results'] ?? [] : []) as $res) {
            if (is_array($res) && !empty($res['id']) && (int) ($res['seller']['id'] ?? 0) !== $this->mlUserId) {
                $outroItem ??= (string) $res['id'];
                break;
            }
        }

        // 4. Catalogo
        $produtos = $this->testar('Catálogo: busca de produtos (/products/search)', "/products/search?status=active&site_id={$site}&q=" . rawurlencode(self::TERMO_TESTE . ' jbl') . '&limit=3', function (array $b) {
            $ids = array_map(static fn ($p) => (string) ($p['id'] ?? ''), array_filter((array) ($b['results'] ?? []), 'is_array'));

            return count($ids) . ' produto(s): ' . implode(', ', array_slice($ids, 0, 3)) . '.';
        });
        $produtoId = (string) ($produtos['body']['results'][0]['id'] ?? '');

        if ($produtoId !== '') {
            $produto = $this->testar('Catálogo: vendedor do "Comprar agora" (/products/{id})', '/products/' . rawurlencode($produtoId), function (array $b) use (&$outroItem) {
                $vencedor = $b['buy_box_winner'] ?? null;

                if (is_array($vencedor) && !empty($vencedor['item_id'])) {
                    $outroItem ??= (string) $vencedor['item_id'];

                    return 'Produto "' . mb_substr((string) ($b['name'] ?? ''), 0, 60, 'UTF-8') . '": quem ganha é ' . $vencedor['item_id'] . ' a R$ ' . number_format((float) ($vencedor['price'] ?? 0), 2, ',', '.') . '.';
                }

                return 'Produto "' . mb_substr((string) ($b['name'] ?? ''), 0, 60, 'UTF-8') . '": o Mercado Livre NÃO informou o vendedor do "Comprar agora" (campo buy_box_winner ' . (array_key_exists('buy_box_winner', $b) ? 'vazio' : 'ausente') . ').';
            });
            $this->testes[count($this->testes) - 1]['ok'] = $produto['status'] === 200 && !empty($produto['body']['buy_box_winner']['item_id']);

            $itens = $this->testar('Catálogo: anúncios do produto (/products/{id}/items)', '/products/' . rawurlencode($produtoId) . '/items?limit=3', function (array $b) use (&$outroItem) {
                $ids = array_map(static fn ($r) => (string) ($r['item_id'] ?? ''), array_filter((array) ($b['results'] ?? []), 'is_array'));
                $outroItem ??= $ids[0] ?? null;

                return count($ids) . ' anúncio(s): ' . implode(', ', array_slice($ids, 0, 3)) . '.';
            });

            if ($itens['status'] !== 200) {
                $this->testes[count($this->testes) - 1]['resumo'] .= ' - tipo: ' . MercadoLivreClient::classificarErro($itens) . '.';
            }
        }

        // 5. Seus anuncios: disputa do catalogo e referencias de precos
        $meus = array_slice(array_values($meusItens), 0, 2);

        foreach ($meus as $meu) {
            $this->testar('Preço para ganhar do seu anúncio ' . $meu, '/items/' . rawurlencode($meu) . '/price_to_win?siteId=' . $site . '&version=v2', static function (array $b) {
                $vencedor = is_array($b['winner'] ?? null) ? $b['winner'] : [];

                return 'Status: ' . ($b['status'] ?? '?')
                    . (!empty($b['reason']) ? ' (' . implode(', ', array_map('strval', (array) $b['reason'])) . ')' : '')
                    . (isset($b['price_to_win']) && is_numeric($b['price_to_win']) ? '; preço para ganhar R$ ' . number_format((float) $b['price_to_win'], 2, ',', '.') : '')
                    . (!empty($vencedor['item_id']) ? '; vencedor ' . $vencedor['item_id'] . (isset($vencedor['price']) ? ' a R$ ' . number_format((float) $vencedor['price'], 2, ',', '.') : '') : '')
                    . '.';
            });

            $ref = $this->api->referenciasDePreco($meu);
            $anuncios = $ref['status'] === 200 ? MercadoLivreClient::anunciosDasReferencias((array) $ref['body']) : [];
            $sugerido = $ref['body']['suggested_price']['amount'] ?? $ref['body']['suggested_price'] ?? null;
            $this->registrar(
                'Referências de preços do seu anúncio ' . $meu,
                '/suggestions/items/' . $meu . '/details',
                $ref,
                $ref['status'] === 200 ? sprintf(
                    'Liberada%s: %d anúncio(s) parecido(s)%s.',
                    is_numeric($sugerido) ? ', preço sugerido R$ ' . number_format((float) $sugerido, 2, ',', '.') : '',
                    count($anuncios),
                    $anuncios !== [] ? ' - ' . implode(', ', array_map(static fn ($a) => $a['id'] . ($a['price'] !== null ? ' (R$ ' . number_format($a['price'], 2, ',', '.') . ')' : ''), array_slice($anuncios, 0, 5))) : ''
                ) : ($ref['status'] === 404 ? 'O recurso respondeu, mas não há referência para este anúncio (HTTP 404) - acontece com anúncio pausado, em revisão ou recém-criado.' : null)
            );

            foreach ($anuncios as $a) {
                if (!in_array($a['id'], $meusItens, true)) {
                    $outroItem ??= $a['id'];
                    break;
                }
            }
        }

        // 6. Um anuncio de outro vendedor, consultado individualmente
        if ($outroItem !== null) {
            $r = $this->testar('Anúncio de outro vendedor (' . $outroItem . ') - /items/{id}', '/items/' . rawurlencode($outroItem), static fn (array $b) => 'Liberado: "' . mb_substr((string) ($b['title'] ?? ''), 0, 60, 'UTF-8') . '".');

            if ($r['status'] !== 200) {
                $this->testes[count($this->testes) - 1]['resumo'] .= ' - tipo: ' . MercadoLivreClient::classificarErro($r) . '.';
            }
        }

        return [
            'testes' => $this->testes,
            'escopos' => $escopos,
            'escopos_mp' => $escoposMp,
            'app' => $app['status'] === 200 ? ['nome' => (string) ($app['body']['name'] ?? ''), 'id' => (string) ($app['body']['id'] ?? $this->api->appId())] : [],
        ];
    }

    /** Relatorio em texto (pra colar no chamado do suporte). */
    public static function relatorio(array $resultado, string $appId, int $mlUserId): string
    {
        $linhas = [
            'Diagnóstico da API do Mercado Livre - KADOSYS Hub',
            'Data: ' . date('d/m/Y H:i'),
            'App ID: ' . $appId,
            'Usuário (seller): ' . $mlUserId,
            'Escopos do aplicativo: ' . ($resultado['escopos'] !== [] ? implode(', ', $resultado['escopos']) : 'não informados'),
            '',
        ];

        foreach ($resultado['testes'] as $t) {
            $linhas[] = sprintf('[%s] %s', $t['ok'] ? 'OK' : 'FALHA', $t['nome']);
            $linhas[] = '  GET ' . $t['caminho'] . ($t['status'] > 0 ? ' -> HTTP ' . $t['status'] : '');
            $linhas[] = '  ' . $t['resumo'];

            // Resposta completa das recusas (sem dados pessoais).
            if (!$t['ok'] && $t['detalhe'] !== '') {
                $linhas[] = '  ' . str_replace("\n", "\n  ", $t['detalhe']);
            }
        }

        return implode("\n", $linhas);
    }

    /** @return array{status:int, body:array} */
    private function testar(string $nome, string $caminho, callable $resumir): array
    {
        $r = $this->api->consultar($caminho);
        $this->registrar($nome, $caminho, $r, $r['status'] === 200 ? $resumir($r['body']) : null);

        return $r;
    }

    private function registrar(string $nome, string $caminho, array $r, ?string $resumo, ?bool $ok = null): void
    {
        $detalhe = json_encode($r['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $this->testes[] = [
            'nome' => $nome,
            'caminho' => $caminho,
            'status' => (int) $r['status'],
            'ok' => $ok ?? $r['status'] === 200,
            'resumo' => $resumo ?? ('Recusado: ' . MercadoLivreClient::mensagemErro($r)),
            'detalhe' => mb_substr($detalhe !== false ? $detalhe : '', 0, 700, 'UTF-8'),
        ];
    }

    private function resumoBusca(array $b): string
    {
        $total = (int) ($b['paging']['total'] ?? 0);
        $ids = array_map(static fn ($r) => (string) ($r['id'] ?? ''), array_filter((array) ($b['results'] ?? []), 'is_array'));

        return sprintf('Liberada: %s resultado(s)%s.', number_format($total, 0, ',', '.'), $ids !== [] ? ' - ' . implode(', ', $ids) : '');
    }

    /**
     * Headers que ajudam a entender uma recusa (identificador da
     * requisicao, politica, limite de requisicoes...).
     *
     * @param array<string, string> $cabecalhos
     * @return array<string, string>
     */
    private function cabecalhosRelevantes(array $cabecalhos): array
    {
        return array_filter($cabecalhos, static fn (string $nome) => str_starts_with($nome, 'x-')
            || str_contains($nome, 'ratelimit')
            || in_array($nome, ['retry-after', 'content-type', 'www-authenticate', 'date'], true), ARRAY_FILTER_USE_KEY);
    }
}
