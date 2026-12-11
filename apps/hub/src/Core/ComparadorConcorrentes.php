<?php

declare(strict_types=1);

namespace Hub\Core;

/**
 * Comparativo de um anuncio do vendedor com ate 5 anuncios de outros
 * vendedores do mesmo item - o que o concorrente tem e o meu nao
 * (frete gratis, Full, fotos, video, ficha tecnica, garantia, palavras
 * no titulo...), onde o meu ja esta na frente, e uma lista de melhorias
 * em ordem de importancia.
 *
 * Como os concorrentes sao encontrados (em ordem, ate juntar 5):
 *   1. o mesmo produto do catalogo (catalog_product_id): sao exatamente
 *      os anuncios que disputam a mesma pagina de produto;
 *   2. busca no site pelo titulo, na mesma categoria;
 *   3. se a busca for recusada pra este app: busca de produtos do
 *      catalogo pelo titulo e pega os anuncios desses produtos.
 * O vendedor tambem pode colar os links/codigos dos concorrentes que
 * quer comparar (substitui a busca automatica).
 *
 * Tudo que nao e essencial (descricao, ficha da categoria, reputacao do
 * vendedor) e opcional: se a API recusar, o comparativo sai sem aquela
 * informacao em vez de falhar inteiro.
 */
final class ComparadorConcorrentes
{
    public const MAX_CONCORRENTES = 5;

    private const TITULO_BOM = 50;
    private const FOTOS_BOAS = 6;

    /** Atributos que nao contam como "ficha tecnica" preenchida. */
    private const ATRIBUTOS_IGNORADOS = ['ITEM_CONDITION', 'SELLER_SKU'];

    private const PALAVRAS_VAZIAS = [
        'de', 'da', 'do', 'das', 'dos', 'com', 'sem', 'para', 'pra', 'por', 'em', 'no', 'na', 'nos', 'nas',
        'e', 'ou', 'a', 'o', 'as', 'os', 'um', 'uma', 'kit', 'novo', 'nova', 'original', 'the', 'and', 'for', 'with',
    ];

    private const TIPOS = [
        'gold_pro' => 'Premium',
        'gold_premium' => 'Premium',
        'gold_special' => 'Clássico',
        'gold' => 'Ouro',
        'silver' => 'Prata',
        'bronze' => 'Bronze',
        'free' => 'Grátis',
    ];

    private const LOGISTICAS = [
        'fulfillment' => 'Full',
        'cross_docking' => 'Coleta',
        'xd_drop_off' => 'Ponto de envio',
        'drop_off' => 'Correios',
        'self_service' => 'Flex',
        'custom' => 'Próprio',
        'not_specified' => 'A combinar',
    ];

    /** Nome legivel dos atributos (vem da ficha da categoria ou dos itens). */
    private array $nomesAtributos = [];

    public function __construct(private readonly MercadoLivreClient $api)
    {
    }

    /**
     * @param array<int, string> $entradasManuais links ou codigos colados pelo vendedor
     * @return array{ok:bool, erro?:string, meu_item?:array}
     */
    public function comparar(string $meuItemId, array $entradasManuais = []): array
    {
        $resposta = $this->api->buscarItem($meuItemId);

        if ($resposta['status'] !== 200 || empty($resposta['body']['id'])) {
            return ['ok' => false, 'erro' => 'Não foi possível ler o seu anúncio no Mercado Livre: ' . MercadoLivreClient::mensagemErro($resposta)];
        }

        $meu = $resposta['body'];
        $meuVendedor = (int) ($meu['seller_id'] ?? 0);
        $siteId = (string) ($meu['site_id'] ?? 'MLB');

        if ($entradasManuais !== []) {
            [$ids, $origem, $avisos] = $this->idsManuais($entradasManuais, $meu['id'], $meuVendedor);
        } else {
            [$ids, $origem, $avisos] = $this->idsAutomaticos($meu, $siteId, $meuVendedor);
        }

        if ($ids === []) {
            return [
                'ok' => false,
                'erro' => trim(($entradasManuais !== []
                    ? 'Nenhum dos links/códigos informados é de um anúncio de outro vendedor. '
                    : 'Não encontramos concorrentes automaticamente para este anúncio. Cole abaixo os links dos anúncios concorrentes que você quer comparar. ') . implode(' ', $avisos)),
                'meu_item' => ['id' => $meu['id'], 'titulo' => (string) ($meu['title'] ?? '')],
            ];
        }

        $detalhes = $this->api->detalhesDeItens($ids);

        if ($detalhes['itens'] === [] && $detalhes['erro'] !== null) {
            return ['ok' => false, 'erro' => 'Não foi possível ler os anúncios concorrentes: ' . MercadoLivreClient::mensagemErro($detalhes['erro'])];
        }

        $concorrentes = [];

        foreach ($ids as $id) {
            if (isset($detalhes['itens'][$id]) && (int) ($detalhes['itens'][$id]['seller_id'] ?? 0) !== $meuVendedor) {
                $concorrentes[] = $detalhes['itens'][$id];
            }
        }

        if ($concorrentes === []) {
            return ['ok' => false, 'erro' => 'Os anúncios concorrentes encontrados não puderam ser lidos (podem ter sido finalizados).', 'meu_item' => ['id' => $meu['id'], 'titulo' => (string) ($meu['title'] ?? '')]];
        }

        $obrigatorios = $this->atributosDaCategoria((string) ($meu['category_id'] ?? ''));
        $vendedores = $this->vendedores($concorrentes);

        $fichaMinha = $this->ficha($meu, null);
        $fichas = array_map(fn (array $item) => $this->ficha($item, $vendedores[(int) ($item['seller_id'] ?? 0)] ?? null), $concorrentes);

        if (count($fichas) < self::MAX_CONCORRENTES && $entradasManuais === []) {
            $avisos[] = sprintf('Encontramos %d concorrente(s) para este item.', count($fichas));
        }

        $atributos = $this->compararAtributos($meu, $concorrentes, $obrigatorios);
        $palavras = $this->compararTitulos($fichaMinha, $fichas);

        [$melhorias, $fortes] = $this->analisar($fichaMinha, $fichas, $atributos, $palavras);

        return [
            'ok' => true,
            'origem' => $origem,
            'avisos' => array_values(array_filter($avisos)),
            'meu' => $this->fichaPublica($fichaMinha),
            'concorrentes' => array_map(fn (array $f) => $this->fichaPublica($f), $fichas),
            'linhas' => $this->linhas($fichaMinha, $fichas),
            'atributos' => $atributos,
            'palavras' => $palavras,
            'melhorias' => $melhorias,
            'fortes' => $fortes,
            'meu_item_bruto' => $meu,
        ];
    }

    /**
     * Le "MLB1234567890", "MLB-1234567890" ou links de anuncio/produto
     * (".../p/MLB123?...wid=MLB456"). Codigo de produto do catalogo vira o
     * primeiro anuncio de outro vendedor daquele produto.
     *
     * @return array{tipo: 'item'|'produto', id: string}|null
     */
    public static function interpretarEntrada(string $entrada): ?array
    {
        $entrada = trim($entrada);

        if ($entrada === '') {
            return null;
        }

        $maiusculo = strtoupper($entrada);

        // Link de pagina de produto com o anuncio escolhido (wid / item_id).
        if (preg_match('/(?:WID|ITEM_ID)=(ML[A-Z])-?(\d{6,})/', $maiusculo, $m)) {
            return ['tipo' => 'item', 'id' => $m[1] . $m[2]];
        }

        // Pagina de produto do catalogo: /p/MLB12345.
        if (preg_match('#/P/(ML[A-Z]\d{5,})#', $maiusculo, $m)) {
            return ['tipo' => 'produto', 'id' => $m[1]];
        }

        if (preg_match('/\b(ML[A-Z])-?(\d{6,})/', $maiusculo, $m)) {
            return ['tipo' => 'item', 'id' => $m[1] . $m[2]];
        }

        return null;
    }

    // ------------------------------------------------------------------
    // Encontrar concorrentes
    // ------------------------------------------------------------------

    /** @return array{0: array<int, string>, 1: string, 2: array<int, string>} */
    private function idsManuais(array $entradas, string $meuId, int $meuVendedor): array
    {
        $ids = [];
        $avisos = [];

        foreach (array_slice($entradas, 0, self::MAX_CONCORRENTES) as $entrada) {
            $lido = self::interpretarEntrada((string) $entrada);

            if ($lido === null) {
                $avisos[] = 'Não reconhecemos "' . mb_substr((string) $entrada, 0, 60, 'UTF-8') . '".';
                continue;
            }

            if ($lido['tipo'] === 'item') {
                if ($lido['id'] !== $meuId) {
                    $ids[] = $lido['id'];
                }
                continue;
            }

            $doProduto = $this->idsDoProduto($lido['id'], $meuVendedor, array_merge($ids, [$meuId]), 1);

            if ($doProduto === []) {
                $avisos[] = 'O produto ' . $lido['id'] . ' não tem anúncios de outros vendedores.';
            }

            $ids = array_merge($ids, $doProduto);
        }

        return [array_values(array_unique($ids)), 'manual', $avisos];
    }

    /** @return array{0: array<int, string>, 1: string, 2: array<int, string>} */
    private function idsAutomaticos(array $meu, string $siteId, int $meuVendedor): array
    {
        $ids = [];
        $origens = [];
        $avisos = [];
        $ignorar = [(string) $meu['id']];
        $produtoId = (string) ($meu['catalog_product_id'] ?? '');

        if ($produtoId !== '') {
            $ids = $this->idsDoProduto($produtoId, $meuVendedor, $ignorar, self::MAX_CONCORRENTES);

            if ($ids !== []) {
                $origens[] = 'catalogo';
            }
        }

        $texto = $this->textoDeBusca((string) ($meu['title'] ?? ''));

        if (count($ids) < self::MAX_CONCORRENTES && $texto !== '') {
            $busca = $this->api->buscarNoSite($siteId, $texto, (string) ($meu['category_id'] ?? ''), 30);

            if ($busca['status'] === 200) {
                foreach (($busca['body']['results'] ?? []) as $resultado) {
                    $id = (string) ($resultado['id'] ?? '');
                    $vendedor = (int) ($resultado['seller']['id'] ?? $resultado['seller_id'] ?? 0);

                    if ($id === '' || $vendedor === $meuVendedor || in_array($id, $ignorar, true) || in_array($id, $ids, true)) {
                        continue;
                    }

                    $ids[] = $id;

                    if (count($ids) >= self::MAX_CONCORRENTES) {
                        break;
                    }
                }

                $origens[] = 'busca';
            } else {
                // Busca publica recusada (ou fora do ar): tenta achar o
                // produto no catalogo pelo titulo.
                $produtos = $this->api->buscarProdutosCatalogo($siteId, $texto, 5);

                if ($produtos['status'] === 200) {
                    foreach (($produtos['body']['results'] ?? []) as $produto) {
                        $pid = (string) ($produto['id'] ?? '');

                        if ($pid === '' || $pid === $produtoId) {
                            continue;
                        }

                        $faltam = self::MAX_CONCORRENTES - count($ids);
                        $ids = array_merge($ids, $this->idsDoProduto($pid, $meuVendedor, array_merge($ignorar, $ids), $faltam));

                        if (count($ids) >= self::MAX_CONCORRENTES) {
                            break;
                        }
                    }

                    $origens[] = 'catalogo';
                } else {
                    $avisos[] = 'A busca automática do Mercado Livre não respondeu (' . MercadoLivreClient::mensagemErro($busca) . ').';
                }
            }
        }

        return [array_slice(array_values(array_unique($ids)), 0, self::MAX_CONCORRENTES), implode('+', array_unique($origens)) ?: 'busca', $avisos];
    }

    /** @return array<int, string> */
    private function idsDoProduto(string $produtoId, int $meuVendedor, array $ignorar, int $limite): array
    {
        $resposta = $this->api->itensDoProdutoCatalogo($produtoId, 20);

        if ($resposta['status'] !== 200) {
            return [];
        }

        $ids = [];

        foreach (($resposta['body']['results'] ?? []) as $resultado) {
            $id = (string) ($resultado['item_id'] ?? $resultado['id'] ?? '');

            if ($id === '' || (int) ($resultado['seller_id'] ?? 0) === $meuVendedor || in_array($id, $ignorar, true) || in_array($id, $ids, true)) {
                continue;
            }

            $ids[] = $id;

            if (count($ids) >= $limite) {
                break;
            }
        }

        return $ids;
    }

    /** Titulo sem pontuacao, com no maximo 8 palavras - busca muito longa nao acha nada. */
    private function textoDeBusca(string $titulo): string
    {
        $palavras = preg_split('/[^\p{L}\p{N}]+/u', $titulo, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_slice($palavras, 0, 8));
    }

    // ------------------------------------------------------------------
    // Dados opcionais
    // ------------------------------------------------------------------

    /** @return array<string, bool> ID do atributo => obrigatorio */
    private function atributosDaCategoria(string $categoriaId): array
    {
        if ($categoriaId === '') {
            return [];
        }

        $resposta = $this->api->atributosCategoria($categoriaId);

        if ($resposta['status'] !== 200 || !is_array($resposta['body'])) {
            return [];
        }

        $obrigatorios = [];

        foreach ($resposta['body'] as $atributo) {
            $id = (string) ($atributo['id'] ?? '');
            $tags = is_array($atributo['tags'] ?? null) ? $atributo['tags'] : [];

            if ($id === '' || !empty($tags['hidden']) || !empty($tags['read_only'])) {
                continue;
            }

            if (!empty($atributo['name'])) {
                $this->nomesAtributos[$id] = (string) $atributo['name'];
            }

            $obrigatorios[$id] = !empty($tags['required']) || !empty($tags['catalog_required']);
        }

        return $obrigatorios;
    }

    /** @return array<int, array{nickname:string, reputacao:string}> */
    private function vendedores(array $itens): array
    {
        $dados = [];

        foreach ($itens as $item) {
            $id = (int) ($item['seller_id'] ?? 0);

            if ($id <= 0 || isset($dados[$id])) {
                continue;
            }

            $resposta = $this->api->usuario($id);
            $corpo = $resposta['status'] === 200 ? $resposta['body'] : [];
            $dados[$id] = [
                'nickname' => (string) ($corpo['nickname'] ?? ''),
                'reputacao' => $this->reputacao($corpo['seller_reputation'] ?? []),
            ];
        }

        return $dados;
    }

    private function reputacao(mixed $reputacao): string
    {
        if (!is_array($reputacao)) {
            return '';
        }

        $lider = [
            'platinum' => 'MercadoLíder Platinum',
            'gold' => 'MercadoLíder Gold',
            'silver' => 'MercadoLíder',
        ][(string) ($reputacao['power_seller_status'] ?? '')] ?? '';

        $nivel = [
            '5_green' => 'Reputação verde',
            '4_light_green' => 'Reputação verde-clara',
            '3_yellow' => 'Reputação amarela',
            '2_orange' => 'Reputação laranja',
            '1_red' => 'Reputação vermelha',
        ][(string) ($reputacao['level_id'] ?? '')] ?? '';

        return $lider !== '' ? $lider : $nivel;
    }

    /** Tamanho da descricao: int, 0 = sem descricao, null = nao deu pra consultar. */
    private function tamanhoDescricao(string $itemId): ?int
    {
        $resposta = $this->api->descricaoItem($itemId);

        if ($resposta['status'] === 404) {
            return 0;
        }

        if ($resposta['status'] !== 200) {
            return null;
        }

        $texto = trim((string) ($resposta['body']['plain_text'] ?? $resposta['body']['text'] ?? ''));

        return mb_strlen($texto, 'UTF-8');
    }

    // ------------------------------------------------------------------
    // Ficha de cada anuncio
    // ------------------------------------------------------------------

    private function ficha(array $item, ?array $vendedor): array
    {
        $shipping = is_array($item['shipping'] ?? null) ? $item['shipping'] : [];
        $preco = (float) ($item['price'] ?? 0);
        $original = isset($item['original_price']) && is_numeric($item['original_price']) ? (float) $item['original_price'] : null;
        $atributos = $this->fichaAtributos($item);

        $garantia = [];

        foreach (($item['sale_terms'] ?? []) as $termo) {
            if (in_array($termo['id'] ?? '', ['WARRANTY_TYPE', 'WARRANTY_TIME'], true) && !empty($termo['value_name'])) {
                $garantia[] = (string) $termo['value_name'];
            }
        }

        if ($garantia === [] && !empty($item['warranty'])) {
            $garantia[] = (string) $item['warranty'];
        }

        $logistica = (string) ($shipping['logistic_type'] ?? '');
        $titulo = (string) ($item['title'] ?? '');

        return [
            'id' => (string) ($item['id'] ?? ''),
            'titulo' => $titulo,
            'permalink' => (string) ($item['permalink'] ?? ''),
            'thumbnail' => (string) ($item['secure_thumbnail'] ?? $item['thumbnail'] ?? ''),
            'vendedor' => $vendedor['nickname'] ?? '',
            'reputacao' => $vendedor['reputacao'] ?? '',
            'preco' => $preco,
            'preco_original' => $original !== null && $original > $preco ? $original : null,
            'tipo' => (string) ($item['listing_type_id'] ?? ''),
            'tipo_label' => self::TIPOS[(string) ($item['listing_type_id'] ?? '')] ?? (string) ($item['listing_type_id'] ?? '-'),
            'premium' => in_array($item['listing_type_id'] ?? '', ['gold_pro', 'gold_premium'], true),
            'frete_gratis' => !empty($shipping['free_shipping']),
            'logistica' => $logistica,
            'logistica_label' => self::LOGISTICAS[$logistica] ?? ($logistica !== '' ? $logistica : '-'),
            'full' => $logistica === 'fulfillment',
            'fotos' => is_array($item['pictures'] ?? null) ? count($item['pictures']) : 0,
            'video' => !empty($item['video_id']),
            'titulo_len' => mb_strlen($titulo, 'UTF-8'),
            'descricao_len' => $this->tamanhoDescricao((string) ($item['id'] ?? '')),
            'atributos' => $atributos,
            'variacoes' => is_array($item['variations'] ?? null) ? count($item['variations']) : 0,
            'garantia' => implode(' · ', $garantia),
            'condicao' => (string) ($item['condition'] ?? ''),
            'catalogo' => !empty($item['catalog_listing']),
            'vendidos' => isset($item['sold_quantity']) && is_numeric($item['sold_quantity']) ? (int) $item['sold_quantity'] : null,
        ];
    }

    /** O que vai pro navegador sobre cada anuncio (cabecalho das colunas). */
    private function fichaPublica(array $f): array
    {
        return [
            'id' => $f['id'],
            'titulo' => $f['titulo'],
            'permalink' => $f['permalink'],
            'thumbnail' => $f['thumbnail'],
            'vendedor' => $f['vendedor'],
            'reputacao' => $f['reputacao'],
            'preco' => $f['preco'],
        ];
    }

    // ------------------------------------------------------------------
    // Comparacoes
    // ------------------------------------------------------------------

    /**
     * Uma linha por criterio: o texto de cada celula e se ela e "sim"
     * (ponto positivo), "nao" (falta) ou "neutro".
     */
    private function linhas(array $meu, array $outros): array
    {
        $todos = array_merge([$meu], $outros);
        $precos = array_map(static fn ($f) => $f['preco'], $outros);
        $mediana = self::mediana($precos);
        $maxAtributos = max(array_map(static fn ($f) => count($f['atributos']), $todos));
        $medianaFotos = self::mediana(array_map(static fn ($f) => $f['fotos'], $outros));

        $celula = static fn (string $texto, string $estado = 'neutro') => ['texto' => $texto, 'estado' => $estado];
        $linhas = [];

        $celulasPreco = [];

        foreach ($todos as $i => $f) {
            $texto = self::moeda($f['preco']);

            if ($i === 0) {
                $estado = $mediana > 0 && $f['preco'] > $mediana * 1.1 ? 'nao' : ($mediana > 0 && $f['preco'] <= $mediana ? 'sim' : 'neutro');
                $celulasPreco[] = $celula($texto, $estado);
                continue;
            }

            if ($meu['preco'] > 0) {
                $dif = ($f['preco'] - $meu['preco']) / $meu['preco'] * 100;

                if (abs($dif) >= 0.5) {
                    $texto .= sprintf(' (%s%s%%)', $dif > 0 ? '+' : '−', number_format(abs($dif), 0, ',', '.'));
                }
            }

            // "alerta": concorrente mais barato que voce.
            $celulasPreco[] = $celula($texto, $f['preco'] < $meu['preco'] ? 'alerta' : 'neutro');
        }

        $linhas[] = ['criterio' => 'Preço', 'celulas' => $celulasPreco];

        $linhas[] = ['criterio' => 'Promoção (preço "de/por")', 'celulas' => array_map(fn ($f) => $f['preco_original'] !== null
            ? $celula('De ' . self::moeda($f['preco_original']) . ' (−' . number_format((1 - $f['preco'] / $f['preco_original']) * 100, 0) . '%)', 'sim')
            : $celula('Sem promoção', 'nao'), $todos)];

        $linhas[] = ['criterio' => 'Tipo de anúncio', 'celulas' => array_map(fn ($f) => $celula($f['tipo_label'] . ($f['premium'] ? ' (parcela sem juros)' : ''), $f['premium'] ? 'sim' : 'neutro'), $todos)];
        $linhas[] = ['criterio' => 'Frete grátis', 'celulas' => array_map(fn ($f) => $celula($f['frete_gratis'] ? 'Sim' : 'Não', $f['frete_gratis'] ? 'sim' : 'nao'), $todos)];
        $linhas[] = ['criterio' => 'Envio', 'celulas' => array_map(fn ($f) => $celula($f['logistica_label'], $f['full'] ? 'sim' : 'neutro'), $todos)];
        $linhas[] = ['criterio' => 'Fotos', 'celulas' => array_map(fn ($f) => $celula((string) $f['fotos'], $f['fotos'] >= max(self::FOTOS_BOAS, $medianaFotos) ? 'sim' : 'nao'), $todos)];
        $linhas[] = ['criterio' => 'Vídeo / clip', 'celulas' => array_map(fn ($f) => $celula($f['video'] ? 'Sim' : 'Não', $f['video'] ? 'sim' : 'nao'), $todos)];
        $linhas[] = ['criterio' => 'Título (caracteres)', 'celulas' => array_map(fn ($f) => $celula((string) $f['titulo_len'], $f['titulo_len'] >= self::TITULO_BOM ? 'sim' : ($f['titulo_len'] < 40 ? 'nao' : 'neutro')), $todos)];
        $linhas[] = ['criterio' => 'Descrição (caracteres)', 'celulas' => array_map(fn ($f) => $f['descricao_len'] === null
            ? $celula('Não consultada')
            : ($f['descricao_len'] === 0 ? $celula('Sem descrição', 'nao') : $celula(number_format($f['descricao_len'], 0, ',', '.'), $f['descricao_len'] >= 500 ? 'sim' : ($f['descricao_len'] < 200 ? 'nao' : 'neutro'))), $todos)];
        $linhas[] = ['criterio' => 'Ficha técnica (atributos)', 'celulas' => array_map(fn ($f) => $celula((string) count($f['atributos']), $maxAtributos > 0 && count($f['atributos']) >= $maxAtributos * 0.9 ? 'sim' : 'nao'), $todos)];
        $linhas[] = ['criterio' => 'Garantia', 'celulas' => array_map(fn ($f) => $f['garantia'] !== '' ? $celula($f['garantia'], 'sim') : $celula('Não informada', 'nao'), $todos)];
        $linhas[] = ['criterio' => 'Variações', 'celulas' => array_map(fn ($f) => $celula($f['variacoes'] > 0 ? (string) $f['variacoes'] : 'Não'), $todos)];
        $linhas[] = ['criterio' => 'Condição', 'celulas' => array_map(fn ($f) => $celula(['new' => 'Novo', 'used' => 'Usado', 'refurbished' => 'Recondicionado'][$f['condicao']] ?? ($f['condicao'] ?: '-')), $todos)];
        $linhas[] = ['criterio' => 'Catálogo', 'celulas' => array_map(fn ($f) => $celula($f['catalogo'] ? 'Sim' : 'Não', $f['catalogo'] ? 'sim' : 'neutro'), $todos)];

        if (array_filter($todos, static fn ($f) => $f['vendidos'] !== null) !== []) {
            $linhas[] = ['criterio' => 'Vendidos', 'celulas' => array_map(fn ($f) => $celula($f['vendidos'] !== null ? number_format($f['vendidos'], 0, ',', '.') : '-'), $todos)];
        }

        return $linhas;
    }

    /**
     * Atributos preenchidos por algum concorrente (ou obrigatorios na
     * categoria), com o valor de cada um. Os que faltam no meu vem
     * primeiro, dos mais usados pelos concorrentes pros menos.
     */
    private function compararAtributos(array $meu, array $concorrentes, array $obrigatorios): array
    {
        $fichaMinha = $this->fichaAtributos($meu);
        $fichas = array_map(fn ($c) => $this->fichaAtributos($c), $concorrentes);
        $ids = array_keys($fichaMinha);

        foreach ($fichas as $f) {
            $ids = array_merge($ids, array_keys($f));
        }

        foreach ($obrigatorios as $id => $obrigatorio) {
            if ($obrigatorio) {
                $ids[] = $id;
            }
        }

        $linhas = [];

        foreach (array_unique($ids) as $id) {
            $valores = array_map(static fn ($f) => $f[$id] ?? null, $fichas);
            $qtd = count(array_filter($valores, static fn ($v) => $v !== null));
            $obrigatorio = $obrigatorios[$id] ?? false;

            // Atributo que so o meu tem e nao e obrigatorio nao interessa aqui.
            if ($qtd === 0 && !$obrigatorio) {
                continue;
            }

            $linhas[] = [
                'id' => $id,
                'nome' => $this->nomesAtributos[$id] ?? $id,
                'obrigatorio' => $obrigatorio,
                'meu' => $fichaMinha[$id] ?? null,
                'concorrentes' => $valores,
                'qtd' => $qtd,
            ];
        }

        usort($linhas, static function ($a, $b) {
            $faltaA = $a['meu'] === null ? 0 : 1;
            $faltaB = $b['meu'] === null ? 0 : 1;

            return [$faltaA, !$a['obrigatorio'], -$a['qtd'], $a['nome']] <=> [$faltaB, !$b['obrigatorio'], -$b['qtd'], $b['nome']];
        });

        return $linhas;
    }

    /** @return array<string, string> */
    private function fichaAtributos(array $item): array
    {
        $atributos = [];

        foreach (($item['attributes'] ?? []) as $atributo) {
            $id = (string) ($atributo['id'] ?? '');
            $valor = trim((string) ($atributo['value_name'] ?? ''));

            if ($id !== '' && !in_array($id, self::ATRIBUTOS_IGNORADOS, true) && $valor !== '' && $valor !== '-1') {
                $atributos[$id] = $valor;
                $this->nomesAtributos[$id] ??= (string) ($atributo['name'] ?? $id);
            }
        }

        return $atributos;
    }

    /** Palavras que aparecem nos titulos dos concorrentes e nao no meu. */
    private function compararTitulos(array $meu, array $outros): array
    {
        $minhas = array_flip(self::palavras($meu['titulo']));
        $contagem = [];
        $exemplo = [];

        foreach ($outros as $f) {
            foreach (array_unique(self::palavras($f['titulo'])) as $palavra) {
                $contagem[$palavra] = ($contagem[$palavra] ?? 0) + 1;
            }

            // Guarda a grafia original (com acento) pra mostrar.
            foreach (preg_split('/[^\p{L}\p{N}]+/u', $f['titulo'], -1, PREG_SPLIT_NO_EMPTY) ?: [] as $original) {
                $exemplo[self::normalizar($original)] ??= mb_strtolower($original, 'UTF-8');
            }
        }

        $minimo = count($outros) >= 3 ? 2 : 1;
        $faltando = [];

        foreach ($contagem as $palavra => $qtd) {
            if ($qtd >= $minimo && !isset($minhas[$palavra])) {
                $faltando[] = ['palavra' => $exemplo[$palavra] ?? $palavra, 'qtd' => $qtd];
            }
        }

        usort($faltando, static fn ($a, $b) => [$b['qtd'], $a['palavra']] <=> [$a['qtd'], $b['palavra']]);

        $tamanhos = array_map(static fn ($f) => $f['titulo_len'], $outros);

        return [
            'faltando' => array_slice($faltando, 0, 12),
            'meu_len' => $meu['titulo_len'],
            'media_len' => $tamanhos !== [] ? (int) round(array_sum($tamanhos) / count($tamanhos)) : 0,
        ];
    }

    /**
     * Lista de melhorias (com prioridade) e pontos fortes.
     *
     * @return array{0: array<int, array{nivel:string, titulo:string, detalhe:string}>, 1: array<int, string>}
     */
    private function analisar(array $meu, array $outros, array $atributos, array $palavras): array
    {
        $n = count($outros);
        $quantos = static fn (callable $teste) => count(array_filter($outros, $teste));
        $metade = max(1, (int) ceil($n / 2));
        $melhorias = [];
        $fortes = [];
        $add = static function (string $nivel, string $titulo, string $detalhe) use (&$melhorias) {
            $melhorias[] = ['nivel' => $nivel, 'titulo' => $titulo, 'detalhe' => $detalhe];
        };

        // Preco
        $precos = array_map(static fn ($f) => $f['preco'], $outros);
        $mediana = self::mediana($precos);
        $menor = $precos !== [] ? min($precos) : 0;

        if ($mediana > 0 && $meu['preco'] > $mediana * 1.1) {
            $add('alta', 'Preço acima dos concorrentes', sprintf(
                'Seu preço (%s) está %s%% acima da mediana dos concorrentes (%s). O menor preço encontrado é %s.',
                self::moeda($meu['preco']),
                number_format(($meu['preco'] / $mediana - 1) * 100, 0, ',', '.'),
                self::moeda($mediana),
                self::moeda($menor)
            ));
        } elseif ($menor > 0 && $meu['preco'] <= $menor) {
            $fortes[] = 'Você tem o menor preço entre os anúncios comparados.';
        } elseif ($mediana > 0 && $meu['preco'] <= $mediana) {
            $fortes[] = 'Seu preço está abaixo da mediana dos concorrentes.';
        }

        // Frete gratis
        $comFrete = $quantos(static fn ($f) => $f['frete_gratis']);

        if (!$meu['frete_gratis'] && $comFrete >= $metade) {
            $add('alta', 'Ofereça frete grátis', "{$comFrete} de {$n} concorrentes oferecem frete grátis e você não. Isso pesa na posição da busca e na decisão de compra.");
        } elseif ($meu['frete_gratis'] && $comFrete < $metade) {
            $fortes[] = 'Você oferece frete grátis e a maioria dos concorrentes não.';
        }

        // Full
        $comFull = $quantos(static fn ($f) => $f['full']);

        if (!$meu['full'] && $comFull >= 2) {
            $add('media', 'Avalie enviar pelo Full', "{$comFull} de {$n} concorrentes usam o Mercado Envios Full (entrega mais rápida e destaque na busca).");
        } elseif ($meu['full'] && $comFull < $metade) {
            $fortes[] = 'Seu anúncio está no Full, com entrega mais rápida que a maioria.';
        }

        // Tipo de anuncio
        $premium = $quantos(static fn ($f) => $f['premium']);

        if (!$meu['premium'] && $premium >= $metade) {
            $add('media', 'Considere o anúncio Premium', "{$premium} de {$n} concorrentes são Premium (parcelamento sem juros e mais exposição).");
        }

        // Fotos
        $medianaFotos = (int) round(self::mediana(array_map(static fn ($f) => $f['fotos'], $outros)));
        $alvoFotos = max(self::FOTOS_BOAS, $medianaFotos);

        if ($meu['fotos'] < $alvoFotos) {
            $add($meu['fotos'] < 3 ? 'alta' : 'media', 'Adicione mais fotos', "Você tem {$meu['fotos']} foto(s); os concorrentes têm em média {$medianaFotos}. Mostre detalhes, embalagem, medidas e o produto em uso.");
        } elseif ($meu['fotos'] > $medianaFotos) {
            $fortes[] = "Você tem mais fotos ({$meu['fotos']}) que a maioria dos concorrentes.";
        }

        // Video
        $comVideo = $quantos(static fn ($f) => $f['video']);

        if (!$meu['video'] && $comVideo > 0) {
            $add('baixa', 'Adicione um vídeo/clip', "{$comVideo} de {$n} concorrentes têm vídeo no anúncio.");
        } elseif ($meu['video'] && $comVideo < $metade) {
            $fortes[] = 'Seu anúncio tem vídeo e a maioria dos concorrentes não.';
        }

        // Titulo
        if ($meu['titulo_len'] < 40 || ($palavras['media_len'] - $meu['titulo_len']) >= 10) {
            $add('media', 'Use melhor o título', "Seu título tem {$meu['titulo_len']} caracteres; os concorrentes usam em média {$palavras['media_len']}. Inclua marca, modelo e as características que o comprador pesquisa.");
        }

        if ($palavras['faltando'] !== []) {
            $lista = implode(', ', array_map(static fn ($p) => '"' . $p['palavra'] . '"', array_slice($palavras['faltando'], 0, 8)));
            $add('media', 'Palavras que os concorrentes usam no título', "Aparecem nos títulos dos concorrentes e não no seu: {$lista}. Avalie quais descrevem o seu produto.");
        }

        // Descricao
        $descricoes = array_values(array_filter(array_map(static fn ($f) => $f['descricao_len'], $outros), static fn ($d) => $d !== null));

        if ($meu['descricao_len'] === 0) {
            $add('alta', 'Escreva uma descrição', 'Seu anúncio está sem descrição. Explique o produto, o que vem na caixa, medidas, uso e garantia.');
        } elseif ($meu['descricao_len'] !== null && $descricoes !== [] && $meu['descricao_len'] < self::mediana($descricoes) * 0.5) {
            $add('media', 'Descrição curta', sprintf('Sua descrição tem %s caracteres; a dos concorrentes tem em média %s.', number_format($meu['descricao_len'], 0, ',', '.'), number_format(self::mediana($descricoes), 0, ',', '.')));
        }

        // Ficha tecnica
        $faltando = array_values(array_filter($atributos, static fn ($a) => $a['meu'] === null));
        $obrigatoriosFaltando = array_values(array_filter($faltando, static fn ($a) => $a['obrigatorio']));

        if ($obrigatoriosFaltando !== []) {
            $add('alta', 'Preencha os atributos obrigatórios', 'Faltam na sua ficha técnica: ' . implode(', ', array_map(static fn ($a) => $a['nome'], array_slice($obrigatoriosFaltando, 0, 8))) . '.');
        }

        $outrosFaltando = array_values(array_filter($faltando, static fn ($a) => !$a['obrigatorio']));

        if ($outrosFaltando !== []) {
            $add(count($outrosFaltando) >= 5 ? 'media' : 'baixa', 'Complete a ficha técnica', 'Os concorrentes informam e você não: ' . implode(', ', array_map(static fn ($a) => $a['nome'] . ' (' . $a['qtd'] . ')', array_slice($outrosFaltando, 0, 10))) . '. Ficha completa ajuda o anúncio a aparecer nos filtros da busca.');
        }

        if ($faltando === [] && $atributos !== []) {
            $fortes[] = 'Sua ficha técnica tem tudo o que os concorrentes informam.';
        }

        // Garantia
        $comGarantia = $quantos(static fn ($f) => $f['garantia'] !== '');

        if ($meu['garantia'] === '' && $comGarantia > 0) {
            $add('baixa', 'Informe a garantia', "{$comGarantia} de {$n} concorrentes informam garantia no anúncio.");
        }

        // Promocao
        $emPromocao = $quantos(static fn ($f) => $f['preco_original'] !== null);

        if ($meu['preco_original'] === null && $emPromocao >= $metade) {
            $add('baixa', 'Concorrentes estão em promoção', "{$emPromocao} de {$n} concorrentes mostram preço \"de/por\". Avalie criar uma promoção ou desconto.");
        }

        $ordem = ['alta' => 0, 'media' => 1, 'baixa' => 2];
        usort($melhorias, static fn ($a, $b) => $ordem[$a['nivel']] <=> $ordem[$b['nivel']]);

        return [$melhorias, $fortes];
    }

    // ------------------------------------------------------------------

    /** @return array<int, string> */
    private static function palavras(string $titulo): array
    {
        $palavras = preg_split('/[^\p{L}\p{N}]+/u', $titulo, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $saida = [];

        foreach ($palavras as $palavra) {
            $normal = self::normalizar($palavra);

            if (mb_strlen($normal, 'UTF-8') < 2 || in_array($normal, self::PALAVRAS_VAZIAS, true)) {
                continue;
            }

            $saida[] = $normal;
        }

        return $saida;
    }

    private static function normalizar(string $palavra): string
    {
        $palavra = mb_strtolower($palavra, 'UTF-8');

        return strtr($palavra, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
            'é' => 'e', 'ê' => 'e', 'è' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ò' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n',
        ]);
    }

    /** @param array<int, int|float> $valores */
    private static function mediana(array $valores): float
    {
        if ($valores === []) {
            return 0.0;
        }

        sort($valores);
        $meio = intdiv(count($valores), 2);

        return count($valores) % 2 ? (float) $valores[$meio] : ($valores[$meio - 1] + $valores[$meio]) / 2;
    }

    private static function moeda(float $valor): string
    {
        return 'R$ ' . number_format($valor, 2, ',', '.');
    }
}
