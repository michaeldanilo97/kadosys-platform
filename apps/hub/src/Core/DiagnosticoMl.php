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

    private bool $ultimoLoteOk = false;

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

        // 3. Busca de anuncios (com e sem token)
        $q = '?q=' . rawurlencode(self::TERMO_TESTE) . '&limit=3';
        $busca = $this->testar('Busca de anúncios (com token)', "/sites/{$site}/search{$q}", fn (array $b) => $this->resumoBusca($b));
        $publica = $this->api->semToken()->consultar("/sites/{$site}/search{$q}");
        $this->registrar('Busca de anúncios (sem token, pública)', "/sites/{$site}/search{$q}", $publica, $publica['status'] === 200 ? $this->resumoBusca($publica['body']) : null);
        $this->testar('Lista dos seus anúncios (/users/{id}/items/search)', "/users/{$this->mlUserId}/items/search?limit=1", fn (array $b) => $this->resumoBusca($b));

        $outroItem = $itemConcorrente;

        foreach ([$busca, $publica] as $r) {
            foreach (($r['status'] === 200 ? $r['body']['results'] ?? [] : []) as $res) {
                if (is_array($res) && !empty($res['id']) && (int) ($res['seller']['id'] ?? 0) !== $this->mlUserId) {
                    $outroItem = (string) $res['id'];
                    break 2;
                }
            }
        }

        // 4. Catalogo
        $produtos = $this->testar('Catálogo: busca de produtos', "/products/search?status=active&site_id={$site}&q=" . rawurlencode(self::TERMO_TESTE . ' jbl') . '&limit=3', function (array $b) {
            $ids = array_map(static fn ($p) => (string) ($p['id'] ?? ''), array_filter((array) ($b['results'] ?? []), 'is_array'));

            return count($ids) . ' produto(s): ' . implode(', ', array_slice($ids, 0, 3)) . '.';
        });
        $produtoId = (string) ($produtos['body']['results'][0]['id'] ?? '');

        if ($produtoId !== '') {
            $produto = $this->testar('Catálogo: página do produto (vendedor do "Comprar agora")', '/products/' . rawurlencode($produtoId), function (array $b) use (&$outroItem) {
                $vencedor = $b['buy_box_winner'] ?? null;

                if (is_array($vencedor) && !empty($vencedor['item_id'])) {
                    $outroItem ??= (string) $vencedor['item_id'];

                    return 'Produto "' . mb_substr((string) ($b['name'] ?? ''), 0, 60, 'UTF-8') . '": quem ganha é ' . $vencedor['item_id'] . ' a R$ ' . number_format((float) ($vencedor['price'] ?? 0), 2, ',', '.') . '.';
                }

                return 'Produto "' . mb_substr((string) ($b['name'] ?? ''), 0, 60, 'UTF-8') . '": o Mercado Livre NÃO informou o vendedor do "Comprar agora" (campo buy_box_winner ' . (array_key_exists('buy_box_winner', $b) ? 'vazio' : 'ausente') . ').';
            });
            $produtoOk = $produto['status'] === 200 && !empty($produto['body']['buy_box_winner']['item_id']);
            $this->testes[count($this->testes) - 1]['ok'] = $produtoOk;

            $this->testar('Catálogo: anúncios do produto', '/products/' . rawurlencode($produtoId) . '/items?limit=3', function (array $b) use (&$outroItem) {
                $ids = array_map(static fn ($r) => (string) ($r['item_id'] ?? ''), array_filter((array) ($b['results'] ?? []), 'is_array'));
                $outroItem ??= $ids[0] ?? null;

                return count($ids) . ' anúncio(s): ' . implode(', ', array_slice($ids, 0, 3)) . '.';
            });
        }

        // 5. Leitura de anuncios
        $meus = array_slice(array_values($meusItens), 0, 2);

        if ($meus !== []) {
            foreach ($meus as $meu) {
                $this->testar('Preço para ganhar do seu anúncio ' . $meu, '/items/' . rawurlencode($meu) . '/price_to_win?siteId=' . $site . '&version=v2', static function (array $b) {
                    $vencedor = is_array($b['winner'] ?? null) ? $b['winner'] : [];

                    return 'Status: ' . ($b['status'] ?? '?')
                        . (isset($b['price_to_win']) && is_numeric($b['price_to_win']) ? '; preço para ganhar R$ ' . number_format((float) $b['price_to_win'], 2, ',', '.') : '')
                        . (!empty($vencedor['item_id']) ? '; vencedor ' . $vencedor['item_id'] . (isset($vencedor['price']) ? ' a R$ ' . number_format((float) $vencedor['price'], 2, ',', '.') : '') : '')
                        . '.';
                });
            }

            foreach ($meus as $meu) {
                $alternativa = $this->api->consultar('/marketplace/benchmarks/items/' . rawurlencode($meu) . '/details');
                $ref = $this->api->consultar('/suggestions/items/' . rawurlencode($meu) . '/details') + ['caminho' => '/suggestions/items/' . $meu . '/details'];

                if ($ref['status'] !== 200 && $alternativa['status'] === 200) {
                    $ref = $alternativa + ['caminho' => '/marketplace/benchmarks/items/' . $meu . '/details'];
                } elseif ($ref['status'] !== 200) {
                    $this->registrar('Referências de preços (caminho alternativo) ' . $meu, '/marketplace/benchmarks/items/' . $meu . '/details', $alternativa, null);
                }

                $anuncios = $ref['status'] === 200 ? MercadoLivreClient::anunciosDasReferencias((array) $ref['body']) : [];
                $sugerido = $ref['body']['suggested_price']['amount'] ?? $ref['body']['suggested_price'] ?? null;
                $this->registrar(
                    'Referências de preços do seu anúncio ' . $meu,
                    (string) ($ref['caminho'] ?? '/suggestions/items/' . $meu . '/details'),
                    $ref,
                    $ref['status'] === 200 ? sprintf(
                        'Liberada%s: %d anúncio(s) parecido(s)%s.',
                        is_numeric($sugerido) ? ', preço sugerido R$ ' . number_format((float) $sugerido, 2, ',', '.') : '',
                        count($anuncios),
                        $anuncios !== [] ? ' - ' . implode(', ', array_map(static fn ($a) => $a['id'], array_slice($anuncios, 0, 5))) : ''
                    ) : ($ref['status'] === 404 ? 'O Mercado Livre não tem referência para este anúncio (HTTP 404) - teste com um anúncio ativo.' : null)
                );

                foreach ($anuncios as $a) {
                    if (!in_array($a['id'], $meusItens, true)) {
                        $outroItem ??= $a['id'];
                        break;
                    }
                }
            }

            $lote = $this->testar('Seus anúncios em lote (/items/bulk)', '/items/bulk?ids=' . implode(',', array_map('rawurlencode', $meus)), fn (array $b) => $this->resumoLote($b));
            $this->testes[count($this->testes) - 1]['ok'] = $this->testes[count($this->testes) - 1]['status'] === 200 && $this->ultimoLoteOk;

            foreach (MercadoLivreClient::normalizarLote($lote['status'] === 200 ? $lote['body'] : [], $meus) as $e) {
                $categoria = (string) ($e['body']['category_id'] ?? '');

                if ($categoria !== '') {
                    break;
                }
            }
        }

        // 6. Mais vendidos da categoria (forma de achar concorrentes sem a busca)
        $categoria = ($categoria ?? '') !== '' ? $categoria : (string) ($produtos['body']['results'][0]['category_id'] ?? '');

        if ($categoria !== '') {
            $this->testar('Mais vendidos da categoria ' . $categoria . ' (/highlights)', "/highlights/{$site}/category/" . rawurlencode($categoria), function (array $b) use (&$outroItem, &$produtoMaisVendido, $meusItens) {
                $tipos = [];

                foreach ((array) ($b['content'] ?? []) as $p) {
                    if (is_array($p)) {
                        $tipo = (string) ($p['type'] ?? '?');
                        $tipos[$tipo] = ($tipos[$tipo] ?? 0) + 1;

                        if ($tipo === 'PRODUCT' && !empty($p['id'])) {
                            $produtoMaisVendido ??= (string) $p['id'];
                        }

                        if ($tipo === 'ITEM' && !empty($p['id']) && !in_array((string) $p['id'], $meusItens, true)) {
                            $outroItem ??= (string) $p['id'];
                        }
                    }
                }

                return $tipos === [] ? 'Liberada, mas sem posições.' : 'Liberada: ' . implode(', ', array_map(static fn ($t, $n) => "{$n} {$t}", array_keys($tipos), $tipos)) . '.';
            });

            if (($produtoMaisVendido ?? null) !== null) {
                $this->testar('Mais vendido nº 1: vendedor do "Comprar agora" (' . $produtoMaisVendido . ')', '/products/' . rawurlencode($produtoMaisVendido), function (array $b) use (&$outroItem) {
                    $vencedor = $b['buy_box_winner'] ?? null;
                    $nome = mb_substr((string) ($b['name'] ?? ''), 0, 60, 'UTF-8');

                    if (is_array($vencedor) && !empty($vencedor['item_id'])) {
                        $outroItem ??= (string) $vencedor['item_id'];

                        return "\"{$nome}\": quem ganha é {$vencedor['item_id']}.";
                    }

                    return "\"{$nome}\": sem vendedor no \"Comprar agora\" - o Hub usa título, " . count((array) ($b['pictures'] ?? [])) . ' foto(s) e ' . count((array) ($b['attributes'] ?? [])) . ' atributo(s) do produto.';
                });
            }
        }

        if ($outroItem !== null) {
            $this->testar('Anúncio de outro vendedor (' . $outroItem . ')', '/items/' . rawurlencode($outroItem), static fn (array $b) => 'Liberado: "' . mb_substr((string) ($b['title'] ?? ''), 0, 60, 'UTF-8') . '".');
            $this->testar('Descrição do anúncio de outro vendedor', '/items/' . rawurlencode($outroItem) . '/description', static fn (array $b) => 'Liberada: ' . mb_strlen(trim((string) ($b['plain_text'] ?? $b['text'] ?? '')), 'UTF-8') . ' caractere(s).');
            $this->testar('Anúncio de outro vendedor em lote', '/items/bulk?ids=' . rawurlencode($outroItem), fn (array $b) => $this->resumoLote($b));
            $this->testes[count($this->testes) - 1]['ok'] = $this->testes[count($this->testes) - 1]['status'] === 200 && $this->ultimoLoteOk;
        } else {
            $this->testes[] = ['nome' => 'Anúncio de outro vendedor', 'caminho' => '-', 'status' => 0, 'ok' => false, 'resumo' => 'Não testado: nenhuma busca acima trouxe um anúncio de outro vendedor. Cole o código ou link de um concorrente no campo acima e teste de novo.', 'detalhe' => ''];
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

    private function resumoLote(array $b): string
    {
        $entradas = isset($b['results']) && is_array($b['results']) ? $b['results'] : $b;
        $codigos = [];

        $exemplo = '';

        foreach ((array) $entradas as $e) {
            if (is_array($e)) {
                $item = is_array($e['body'] ?? null) ? $e['body'] : $e;
                $codigos[] = (string) ($e['status_code'] ?? $e['code'] ?? $item['status'] ?? (isset($item['id']) ? 200 : '?'));

                if ($exemplo === '' && !empty($item['title']) && !empty($item['id'])) {
                    $exemplo = sprintf(
                        ' Ex.: "%s" - R$ %s, vendedor %s, %d foto(s), %d atributo(s).',
                        mb_substr((string) $item['title'], 0, 50, 'UTF-8'),
                        number_format((float) ($item['price'] ?? 0), 2, ',', '.'),
                        (string) ($item['seller_id'] ?? '?'),
                        count((array) ($item['pictures'] ?? [])),
                        count((array) ($item['attributes'] ?? []))
                    );
                }
            }
        }

        $this->ultimoLoteOk = $codigos !== [] && array_filter($codigos, static fn ($c) => $c !== '200') === [];

        return 'Resposta por anúncio: ' . ($codigos !== [] ? implode(', ', array_map(static fn ($c) => 'HTTP ' . $c, $codigos)) : 'vazia') . '.' . $exemplo;
    }
}
