<?php

declare(strict_types=1);

namespace Hub\Core;

/**
 * Comparativo de um anuncio do vendedor com ate 5 anuncios de outros
 * vendedores do mesmo item - o que o concorrente tem e o meu nao, onde o
 * meu ja esta na frente, e uma lista de melhorias em ordem de
 * importancia.
 *
 * ENCONTRAR concorrentes (modo "auto", em ordem, ate juntar 5):
 *   1. o mesmo produto do catalogo do meu anuncio (catalog_product_id);
 *   2. o codigo de barras (EAN/GTIN) do meu anuncio -> produtos do
 *      catalogo com esse codigo;
 *   3. busca de anuncios no site pelo titulo, na mesma categoria;
 *   4. busca de produtos do catalogo pelo titulo (e por um titulo mais
 *      curto, se nao achar), ordenados pela semelhanca com o meu titulo.
 * O vendedor tambem pode escolher como pesquisar: titulo (editavel),
 * EAN, texto livre ou links/codigos dos anuncios concorrentes.
 *
 * LER os concorrentes: o Mercado Livre pode recusar os detalhes completos
 * (/items) de anuncios de outros vendedores pra este app - visto em
 * producao. Por isso cada concorrente guarda os dados que vieram de onde
 * ele foi encontrado (lista de anuncios do produto no catalogo, produto
 * do catalogo, resultado da busca, "user product" MLBU...) e, se a
 * leitura completa for recusada, o comparativo usa esses dados parciais:
 * o que nao der pra saber aparece como "nao disponivel" (e fica de fora
 * das contas), em vez de virar um "nao" falso.
 *
 * Cada tentativa vai pra lista "passos" (diagnostico mostrado no popup),
 * com a resposta do Mercado Livre quando ele recusa.
 */
final class ComparadorConcorrentes
{
    public const MAX_CONCORRENTES = 5;
    public const MODOS = ['auto', 'pagina', 'titulo', 'ean', 'texto', 'links'];

    private const TITULO_BOM = 50;
    private const FOTOS_BOAS = 6;

    /** Atributos que nao contam como "ficha tecnica" preenchida. */
    private const ATRIBUTOS_IGNORADOS = ['ITEM_CONDITION', 'SELLER_SKU'];

    /** Atributos que guardam o codigo de barras. */
    private const ATRIBUTOS_CODIGO = ['GTIN', 'EAN', 'UPC', 'ISBN'];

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

    /** @var array<int, array{texto:string, ok:bool}> diagnostico */
    private array $passos = [];

    /** @var array<string, array> ID do anuncio => dados parciais (formato de /items) */
    private array $candidatos = [];

    /** @var array<string, string> ID do anuncio => "user product" (MLBU...) do link colado */
    private array $userProductDoItem = [];

    /** @var array<string, string> ID do anuncio => titulo tirado do link colado */
    private array $tituloDoLink = [];

    /** A pagina publica ja falhou nesta comparacao: nao tenta de novo. */
    private bool $paginaFalhou = false;

    /** Paginas de produto do site lidas nesta comparacao (cada uma demora). */
    private int $paginasDeProduto = 0;
    private const MAX_PAGINAS_PRODUTO = 4;

    /** @var array<int, string> "boosts" que faltam pra ganhar o "Comprar agora" */
    private array $dicasDisputa = [];

    private const BOOSTS = [
        'free_shipping' => 'oferecer frete grátis',
        'fulfillment' => 'usar o Mercado Envios Full',
        'free_installments' => 'oferecer parcelamento sem juros',
        'same_day_shipping' => 'envio no mesmo dia',
        'shipping_collect' => 'usar a coleta do Mercado Envios',
        'flex' => 'usar o Mercado Envios Flex',
    ];

    private readonly PaginaPublicaMl $pagina;

    /** @var array<string, ?array> cache de produtos do catalogo */
    private array $produtos = [];

    /** Recusas guardadas (403) - o endpoint e pulado ate expirar. */
    private const ARQUIVO_RECUSAS = 'kadosys_hub_ml_recusas.json';
    private const RECUSA_TTL = 6 * 3600;

    /** Pagina publica bloqueada (captcha): tenta de novo antes. */
    private const RECUSA_PAGINA_TTL = 3600;

    /** Fracao minima de palavras do texto que o nome do produto do catalogo precisa ter. */
    private const SEMELHANCA_MINIMA = 0.25;

    /** Produtos dos mais vendidos lidos (uma consulta cada). */
    private const MAX_PRODUTOS_MAIS_VENDIDOS = 10;

    private bool $avisouBuscaPulada = false;
    private bool $avisouItensPulados = false;

    /** @var array<string, true> produtos ja consultados nesta comparacao */
    private array $expandidos = [];

    /** @var array<string, ?array> cache de /products/{id} */
    private array $produtosCompletos = [];

    private ?array $ultimaRecusaProduto = null;

    /** @var array<string, array> anuncios ja lidos por inteiro (mais vendidos) */
    private array $itensLidos = [];

    private ?float $precoSugerido = null;

    private bool $referenciasLidas = false;

    /** @var array<string, bool> */
    private array $categoriasVistas = [];

    private string $meuId = '';
    private int $meuVendedor = 0;
    private string $siteId = 'MLB';

    public function __construct(private readonly MercadoLivreClient $api, ?PaginaPublicaMl $pagina = null)
    {
        $this->pagina = $pagina ?? new PaginaPublicaMl();
    }

    /**
     * @param string $modo  auto | titulo | ean | texto | links
     * @param string $termo o texto/EAN/links informados (modos diferentes de "auto")
     */
    public function comparar(string $meuItemId, string $modo = 'auto', string $termo = ''): array
    {
        $resposta = $this->api->buscarItem($meuItemId);

        if ($resposta['status'] !== 200 || empty($resposta['body']['id'])) {
            return ['ok' => false, 'erro' => 'Não foi possível ler o seu anúncio no Mercado Livre: ' . MercadoLivreClient::mensagemErro($resposta)];
        }

        $meu = $resposta['body'];
        $this->meuId = (string) $meu['id'];
        $this->meuVendedor = (int) ($meu['seller_id'] ?? 0);
        $this->siteId = (string) ($meu['site_id'] ?? 'MLB');
        $modo = in_array($modo, self::MODOS, true) ? $modo : 'auto';
        $termo = trim($termo);

        if ($modo !== 'auto' && $termo === '') {
            $modo = 'auto';
        }

        // So numeros (8 a 14 digitos) e um codigo de barras, qualquer que seja o modo escolhido.
        if (in_array($modo, ['titulo', 'texto'], true) && preg_match('/^\d{8,14}$/', preg_replace('/[\s.-]+/', '', $termo) ?? '')) {
            $modo = 'ean';
            $this->passo('O texto informado é um código de barras: pesquisando como EAN.', true);
        }

        $sugestoes = ['titulo' => $this->textoDeBusca((string) ($meu['title'] ?? ''), 8), 'ean' => $this->codigoDeBarras($meu) ?? ''];
        $base = [
            'modo' => $modo,
            'termo' => $termo,
            'sugestoes' => $sugestoes,
            'meu_item_bruto' => $meu,
        ];

        match ($modo) {
            'links' => $this->buscarPorLinks($termo),
            'pagina' => $this->buscarPorPagina($termo),
            'ean' => $this->buscarPorCodigo(preg_replace('/\D+/', '', $termo) ?? ''),
            'titulo', 'texto' => $this->buscarPorTexto($termo, $modo === 'titulo' ? (string) ($meu['category_id'] ?? '') : null),
            default => $this->buscarAutomatico($meu, $sugestoes),
        };

        // Anuncios parecidos das "Referencias de precos" (com preco e link
        // reais) completam qualquer pesquisa.
        if (!$this->completo() && !in_array($modo, ['links', 'pagina'], true)) {
            $this->buscarPorReferencias();
        }

        if ($this->candidatos === []) {
            return $base + [
                'ok' => false,
                'erro' => $modo === 'pagina'
                    ? 'A captura não trouxe anúncios de outros vendedores. Faça a pesquisa no Mercado Livre e clique no favorito "Hub: capturar" na página de resultados.'
                    : ($modo === 'links'
                    ? 'Nenhum dos links/códigos informados é de um anúncio de outro vendedor que o Mercado Livre deixou consultar.'
                    : 'Não encontramos concorrentes com essa pesquisa. Tente outra forma de busca abaixo (título mais curto, EAN ou os links dos anúncios).'),
                'passos' => $this->passos,
            ];
        }

        // Antes de ler os concorrentes: os nomes da ficha servem pra
        // reconhecer as caracteristicas lidas da pagina publica.
        $obrigatorios = $this->atributosDaCategoria((string) ($meu['category_id'] ?? ''));
        $this->fichaAtributos($meu);

        $concorrentes = $this->lerConcorrentes(array_slice(array_keys($this->candidatos), 0, self::MAX_CONCORRENTES));

        if ($concorrentes === []) {
            return $base + [
                'ok' => false,
                'erro' => 'Encontramos concorrentes, mas o Mercado Livre não liberou os dados deles. Veja os detalhes em "Como procuramos".',
                'passos' => $this->passos,
            ];
        }

        $vendedores = $this->vendedores($concorrentes);

        $fichaMinha = $this->ficha($meu + ['_completo' => true] + $this->minhaAvaliacao(), null);
        $fichas = array_map(fn (array $item) => $this->ficha($item, $vendedores[(int) ($item['seller_id'] ?? 0)] ?? null), $concorrentes);

        $avisos = [];

        if (count($fichas) < self::MAX_CONCORRENTES) {
            $avisos[] = sprintf('Encontramos %d concorrente(s) com essa pesquisa.', count($fichas));
        }

        if (array_filter($fichas, static fn ($f) => $f['parcial']) !== []) {
            $avisos[] = 'O Mercado Livre não liberou todos os dados de alguns concorrentes: o que não deu pra saber aparece como "n/d" e não entra nas contas.';
        }

        $atributos = $this->compararAtributos($fichaMinha, $fichas, $obrigatorios);
        $palavras = $this->compararTitulos($fichaMinha, $fichas);

        [$melhorias, $fortes] = $this->analisar($fichaMinha, $fichas, $atributos, $palavras);

        $meuPreco = isset($meu['price']) && is_numeric($meu['price']) ? (float) $meu['price'] : null;

        if ($this->precoSugerido !== null && $meuPreco !== null && $meuPreco > $this->precoSugerido * 1.01) {
            array_unshift($melhorias, [
                'nivel' => 'alta',
                'titulo' => 'Preço acima do sugerido pelo Mercado Livre: ' . self::moeda($this->precoSugerido),
                'detalhe' => sprintf('Seu preço é %s (%d%% acima). A sugestão vem das "Referências de preços" do Mercado Livre, calculada com anúncios parecidos.', self::moeda($meuPreco), (int) round(($meuPreco / $this->precoSugerido - 1) * 100)),
            ]);
        }

        foreach (array_reverse($this->dicasDisputa) as $dica) {
            array_unshift($melhorias, ['nivel' => 'alta', 'titulo' => 'Ganhe o "Comprar agora": ' . $dica, 'detalhe' => 'Sugestão do próprio Mercado Livre para o seu anúncio de catálogo ganhar a disputa.']);
        }

        return $base + [
            'ok' => true,
            'avisos' => $avisos,
            'passos' => $this->passos,
            'meu' => $this->fichaPublica($fichaMinha),
            'concorrentes' => array_map(fn (array $f) => $this->fichaPublica($f), $fichas),
            'linhas' => $this->linhas($fichaMinha, $fichas),
            'atributos' => $atributos,
            'palavras' => $palavras,
            'melhorias' => $melhorias,
            'fortes' => $fichaMinha['parcial'] ? [] : $fortes,
        ];
    }

    /**
     * Le um link ou codigo colado. Exemplos:
     *   MLB1234567890 / MLB-1234567890            -> anuncio
     *   .../p/MLB123...                             -> produto do catalogo
     *   .../up/MLBU123...                           -> "user product"
     *   ...?wid=MLB456 (em links de /p/ e /up/)     -> o anuncio escolhido
     *
     * @return array{item: ?string, produto: ?string, user_product: ?string}|null
     */
    public static function interpretarEntrada(string $entrada): ?array
    {
        $texto = strtoupper(trim($entrada));

        if ($texto === '') {
            return null;
        }

        $item = null;
        $produto = null;
        $userProduct = null;

        if (preg_match('/(?:WID|ITEM_ID)=(ML[A-Z])-?(\d{6,})/', $texto, $m)) {
            $item = $m[1] . $m[2];
        }

        if (preg_match('#/UP/(ML[A-Z]U\d{5,})#', $texto, $m) || preg_match('/\b(ML[A-Z]U\d{5,})\b/', $texto, $m)) {
            $userProduct = $m[1];
        }

        if (preg_match('#/P/(ML[A-Z]\d{5,})#', $texto, $m)) {
            $produto = $m[1];
        }

        if ($item === null && $produto === null) {
            // Codigo solto ou link de anuncio (produto.mercadolivre.com.br/MLB-123-...).
            $semUp = preg_replace('/ML[A-Z]U\d+/', '', $texto) ?? $texto;

            if (preg_match('/\b(ML[A-Z])-?(\d{6,})/', $semUp, $m)) {
                $item = $m[1] . $m[2];
            }
        }

        if ($item === null && $produto === null && $userProduct === null) {
            return null;
        }

        return ['item' => $item, 'produto' => $produto, 'user_product' => $userProduct];
    }

    // ------------------------------------------------------------------
    // Estrategias de busca
    // ------------------------------------------------------------------

    private function buscarAutomatico(array $meu, array $sugestoes): void
    {
        $produtoId = (string) ($meu['catalog_product_id'] ?? '');

        // Anuncios parecidos que o proprio Mercado Livre usa pra sugerir o
        // preco: sao concorrentes reais, com preco.
        $this->buscarPorReferencias();

        if (!$this->completo() && ($produtoId !== '' || !empty($meu['catalog_listing']))) {
            $this->disputaCatalogo($produtoId);
        }

        if ($produtoId !== '') {
            $n = $this->expandirProduto($produtoId, self::MAX_CONCORRENTES);
            $this->passo("Mesmo produto do catálogo ({$produtoId}): {$n} concorrente(s).", $n > 0);
        } else {
            $this->passo('Seu anúncio não está ligado a um produto do catálogo.', false);
        }

        if (!$this->completo() && $sugestoes['ean'] !== '') {
            $this->buscarPorCodigo($sugestoes['ean']);
        } elseif ($sugestoes['ean'] === '') {
            $this->passo('Seu anúncio não tem código de barras (EAN/GTIN) na ficha técnica.', false);
        }

        if (!$this->completo() && $sugestoes['titulo'] !== '') {
            $this->buscarPorTexto((string) ($meu['title'] ?? ''), (string) ($meu['category_id'] ?? ''));
        }

        if (!$this->completo()) {
            $this->buscarMaisVendidos((string) ($meu['category_id'] ?? ''), (string) ($meu['title'] ?? ''));
        }
    }

    /** Concorrentes das "Referencias de precos" do meu anuncio. */
    private function buscarPorReferencias(): void
    {
        if ($this->referenciasLidas) {
            return;
        }

        $this->referenciasLidas = true;
        $r = $this->api->referenciasDePreco($this->meuId);

        if ($r['status'] !== 200) {
            $this->passo('Referências de preços do seu anúncio: ' . ($r['status'] === 404 ? 'o Mercado Livre não tem referência para ele.' : $this->recusa($r)), false);

            return;
        }

        $b = is_array($r['body']) ? $r['body'] : [];
        $sugerido = $b['suggested_price']['amount'] ?? $b['suggested_price'] ?? null;
        $menor = $b['lowest_price']['amount'] ?? $b['lowest_price'] ?? null;

        if (is_numeric($sugerido)) {
            $this->precoSugerido = (float) $sugerido;
        }

        $n = 0;
        $anuncios = MercadoLivreClient::anunciosDasReferencias($b);

        foreach ($anuncios as $a) {
            if ($this->completo()) {
                break;
            }

            $n += $this->adicionar($a) ? 1 : 0;
        }

        $this->passo(sprintf(
            'Referências de preços do seu anúncio%s%s: %d anúncio(s) parecido(s), %d concorrente(s).',
            is_numeric($sugerido) ? ' - preço sugerido ' . self::moeda((float) $sugerido) : '',
            is_numeric($menor) ? ', menor preço ' . self::moeda((float) $menor) : '',
            count($anuncios),
            $n
        ), $n > 0 || is_numeric($sugerido));
    }

    /**
     * Concorrentes entre os "Mais vendidos" da categoria (/highlights):
     * a busca de anuncios e proibida pra apps, mas os mais vendidos e a
     * leitura em lote (/items/bulk) de anuncios de outros vendedores sao
     * liberados. Os mais parecidos com o titulo entram primeiro; sem
     * nenhum parecido, entram os mais vendidos (sao a concorrencia direta
     * na categoria).
     */
    private function buscarMaisVendidos(string $categoriaId, string $titulo): void
    {
        if ($categoriaId === '' || isset($this->categoriasVistas[$categoriaId])) {
            return;
        }

        $this->categoriasVistas[$categoriaId] = true;
        $resposta = $this->api->maisVendidos($this->siteId, $categoriaId);

        if ($resposta['status'] !== 200) {
            $this->passo("Mais vendidos da categoria {$categoriaId}: " . $this->recusa($resposta), false);

            return;
        }

        $itens = [];
        $produtos = [];

        foreach ((array) ($resposta['body']['content'] ?? []) as $posicao) {
            if (!is_array($posicao)) {
                continue;
            }

            $id = strtoupper((string) ($posicao['id'] ?? ''));
            $tipo = strtoupper((string) ($posicao['type'] ?? 'ITEM'));

            if ($tipo === 'ITEM' && preg_match('/^ML[A-Z]\d{6,15}$/', $id) && $id !== $this->meuId) {
                $itens[$id] = (int) ($posicao['position'] ?? count($itens) + 1);
            } elseif ($tipo === 'PRODUCT' && preg_match('/^ML[A-Z]\d{4,15}$/', $id)) {
                $produtos[$id] = (int) ($posicao['position'] ?? count($produtos) + 1);
            }
        }

        if ($itens !== []) {
            $this->maisVendidosAnuncios($categoriaId, $itens, $titulo);
        }

        if (!$this->completo() && $produtos !== []) {
            $this->maisVendidosProdutos($categoriaId, $produtos, $titulo);
        }

        if ($itens === [] && $produtos === []) {
            $this->passo("Mais vendidos da categoria {$categoriaId}: lista vazia.", false);
        }
    }

    /** @param array<string, int> $itens codigo => posicao nos mais vendidos */
    private function maisVendidosAnuncios(string $categoriaId, array $itens, string $titulo): void
    {

        $detalhes = $this->api->detalhesDeItens(array_keys($itens));
        $lidos = array_values(array_filter(
            $detalhes['itens'],
            fn (array $item) => (int) ($item['seller_id'] ?? 0) !== $this->meuVendedor
        ));

        if ($lidos === []) {
            $falha = $detalhes['erro'] ?? (reset($detalhes['falhas']) ?: null);
            $this->passo(sprintf('Mais vendidos da categoria %s: %d anúncio(s), mas a leitura foi recusada%s.', $categoriaId, count($itens), $falha !== null ? ' (' . $this->recusa($falha) . ')' : ''), false);

            return;
        }

        $alvo = self::palavras($titulo);
        usort($lidos, static function (array $a, array $b) use ($alvo, $itens) {
            $sa = self::semelhanca($alvo, (string) ($a['title'] ?? ''));
            $sb = self::semelhanca($alvo, (string) ($b['title'] ?? ''));

            return [$sb, $itens[$a['id']] ?? 99] <=> [$sa, $itens[$b['id']] ?? 99];
        });

        $n = 0;

        foreach ($lidos as $item) {
            if ($this->completo()) {
                break;
            }

            if ($this->adicionar($item)) {
                $this->itensLidos[strtoupper((string) $item['id'])] = $item;
                $n++;
            }
        }

        $this->passo(sprintf('Mais vendidos da categoria %s: %d anúncio(s) lido(s), %d concorrente(s).', $categoriaId, count($lidos), $n), $n > 0);
    }

    /**
     * Mais vendidos que sao produtos do catalogo: com vendedor no "Comprar
     * agora", entra o anuncio dele; sem (a API costuma nao informar), entra
     * o proprio produto - titulo, fotos e ficha tecnica do que mais vende,
     * sem preco/vendedor.
     *
     * @param array<string, int> $produtos codigo => posicao nos mais vendidos
     */
    private function maisVendidosProdutos(string $categoriaId, array $produtos, string $titulo): void
    {
        asort($produtos);
        $lidos = [];

        foreach (array_slice($produtos, 0, self::MAX_PRODUTOS_MAIS_VENDIDOS, true) as $id => $posicao) {
            $produto = $this->produtoCompleto($id);

            if ($produto !== null) {
                $lidos[] = ['id' => $id, 'posicao' => $posicao, 'produto' => $produto];
            }
        }

        if ($lidos === []) {
            $this->passo(sprintf('Mais vendidos da categoria %s: %d produto(s) de catálogo, mas a leitura foi recusada%s.', $categoriaId, count($produtos), $this->ultimaRecusaProduto !== null ? ' (' . $this->recusa($this->ultimaRecusaProduto) . ')' : ''), false);

            return;
        }

        $alvo = self::palavras($titulo);
        usort($lidos, static fn (array $a, array $b) => [self::semelhanca($alvo, (string) ($b['produto']['name'] ?? '')), $a['posicao']]
            <=> [self::semelhanca($alvo, (string) ($a['produto']['name'] ?? '')), $b['posicao']]);

        $anuncios = 0;
        $soProduto = 0;

        foreach ($lidos as $l) {
            if ($this->completo()) {
                break;
            }

            $vencedor = $l['produto']['buy_box_winner'] ?? null;

            if (is_array($vencedor) && !empty($vencedor['item_id'])) {
                if ($this->adicionar($this->doProduto($vencedor, $l['id'], $l['produto']))) {
                    $anuncios++;
                }

                continue;
            }

            $parcial = $this->doProduto(['id' => $l['id']], $l['id'], $l['produto']) + [
                'permalink' => 'https://www.mercadolivre.com.br/p/' . $l['id'],
                '_produto' => true,
                '_vendedor_nome' => sprintf('Produto do catálogo · %dº mais vendido', $l['posicao']),
            ];
            unset($parcial['seller_id'], $parcial['catalog_listing']);

            if ($this->adicionar($parcial)) {
                $soProduto++;
            }
        }

        $this->passo(sprintf(
            'Mais vendidos da categoria %s: %d produto(s) de catálogo lido(s) - %d com o anúncio do "Comprar agora"%s.',
            $categoriaId,
            count($lidos),
            $anuncios,
            $soProduto > 0 ? ", {$soProduto} só com os dados do produto (o Mercado Livre não informa vendedor nem preço deles)" : ''
        ), $anuncios + $soProduto > 0);
    }

    private function buscarPorCodigo(string $codigo): void
    {
        if (strlen($codigo) < 8) {
            $this->passo('Código de barras inválido: informe o EAN/GTIN com 8 a 14 dígitos.', false);

            return;
        }

        $resposta = $this->api->buscarProdutosPorCodigo($this->siteId, $codigo, 5);

        if ($resposta['status'] !== 200) {
            $this->passo("Catálogo pelo código de barras {$codigo}: " . $this->recusa($resposta), false);
        } else {
            $produtos = $resposta['body']['results'] ?? [];
            $n = 0;

            foreach (array_slice(is_array($produtos) ? $produtos : [], 0, 3) as $produto) {
                $n += $this->expandirProduto((string) ($produto['id'] ?? ''), $this->faltam(), $produto);

                if ($this->completo()) {
                    break;
                }
            }

            $this->passo(sprintf('Catálogo pelo código de barras %s: %d produto(s), %d concorrente(s).', $codigo, is_array($produtos) ? count($produtos) : 0, $n), $n > 0);
        }

        // O EAN tambem costuma achar anuncios na busca comum.
        if (!$this->completo()) {
            $this->buscarNoSite($codigo, null, 'Busca de anúncios pelo código de barras');
        }
    }

    /** Busca por texto: anuncios no site e produtos do catalogo (texto completo e reduzido). */
    private function buscarPorTexto(string $texto, ?string $categoriaId): void
    {
        $completo = $this->textoDeBusca($texto, 8);
        $curto = $this->textoDeBusca($texto, 4);

        if ($completo === '') {
            return;
        }

        $antes = count($this->candidatos);

        $this->buscarNoSite($completo, $categoriaId, 'Busca de anúncios por "' . $completo . '"');

        if (!$this->completo() && $categoriaId !== null && $categoriaId !== '') {
            // Sem a categoria: anuncios do mesmo item as vezes estao em outra.
            $this->buscarNoSite($completo, null, 'Busca de anúncios sem filtrar a categoria');
        }

        if (!$this->completo()) {
            $this->buscarNoCatalogo($completo);
        }

        // Titulo curto so se o completo nao achou nada (poupa o limite de
        // requisicoes do Mercado Livre).
        if (count($this->candidatos) === $antes && $curto !== $completo) {
            $this->buscarNoSite($curto, $categoriaId, 'Busca de anúncios por "' . $curto . '"');

            if (!$this->completo()) {
                $this->buscarNoCatalogo($curto);
            }
        }

        if (!$this->completo() && $categoriaId !== null && $categoriaId !== '') {
            $this->buscarMaisVendidos($categoriaId, $texto);
        }
    }

    private function buscarNoSite(string $texto, ?string $categoriaId, string $rotulo): void
    {
        // A busca publica de anuncios costuma ser proibida (403) pra apps:
        // depois da primeira recusa ela e pulada por algumas horas, pra nao
        // gastar o limite de requisicoes.
        if (self::recusado('busca_site')) {
            if (!$this->avisouBuscaPulada) {
                $this->passo('Busca de anúncios do site: o Mercado Livre não libera para este app (recusou com 403) - pulada.', false);
                $this->avisouBuscaPulada = true;
            }

            return;
        }

        $resposta = $this->api->buscarNoSite($this->siteId, $texto, $categoriaId, 30);

        if ($resposta['status'] !== 200) {
            if ($resposta['status'] === 403) {
                self::marcarRecusa('busca_site');
                $this->avisouBuscaPulada = true;
            }

            $this->passo($rotulo . ': ' . $this->recusa($resposta), false);

            return;
        }

        $n = 0;

        foreach (($resposta['body']['results'] ?? []) as $r) {
            if (!is_array($r) || $this->completo()) {
                continue;
            }

            $parcial = [
                'id' => (string) ($r['id'] ?? ''),
                'seller_id' => (int) ($r['seller']['id'] ?? $r['seller_id'] ?? 0),
                'title' => $r['title'] ?? null,
                'price' => $r['price'] ?? null,
                'original_price' => $r['original_price'] ?? null,
                'listing_type_id' => $r['listing_type_id'] ?? null,
                'shipping' => $r['shipping'] ?? null,
                'condition' => $r['condition'] ?? null,
                'permalink' => $r['permalink'] ?? null,
                'thumbnail' => $r['thumbnail'] ?? null,
                'catalog_product_id' => $r['catalog_product_id'] ?? null,
                'catalog_listing' => $r['catalog_listing'] ?? null,
                'sold_quantity' => $r['sold_quantity'] ?? null,
            ];

            $n += $this->adicionar($parcial) ? 1 : 0;
        }

        $this->passo(sprintf('%s: %d resultado(s), %d concorrente(s) novo(s).', $rotulo, count($resposta['body']['results'] ?? []), $n), $n > 0);
    }

    private function buscarNoCatalogo(string $texto): void
    {
        $resposta = $this->api->buscarProdutosCatalogo($this->siteId, $texto, 10);

        if ($resposta['status'] !== 200) {
            $this->passo('Catálogo por "' . $texto . '": ' . $this->recusa($resposta), false);

            return;
        }

        $produtos = array_values(array_filter($resposta['body']['results'] ?? [], 'is_array'));

        // Os mais parecidos com o texto primeiro.
        $alvo = self::palavras($texto);
        usort($produtos, static fn ($a, $b) => self::semelhanca($alvo, (string) ($b['name'] ?? '')) <=> self::semelhanca($alvo, (string) ($a['name'] ?? '')));

        // Descarta produtos sem relacao com o texto (pelo menos 1/4 das
        // palavras em comum) - o catalogo devolve resultados mesmo assim.
        $total = count($produtos);
        $produtos = array_values(array_filter($produtos, static fn ($p) => self::semelhanca($alvo, (string) ($p['name'] ?? '')) >= self::SEMELHANCA_MINIMA));
        $ignorados = $total - count($produtos);

        if ($ignorados > 0) {
            $this->passo("Catálogo por \"{$texto}\": {$ignorados} produto(s) com nome pouco parecido ignorado(s).", false);
        }

        $n = 0;

        foreach (array_slice($produtos, 0, 6) as $produto) {
            $n += $this->expandirProduto((string) ($produto['id'] ?? ''), $this->faltam(), $produto);

            if ($this->completo()) {
                break;
            }
        }

        $this->passo(sprintf('Catálogo por "%s": %d produto(s) parecido(s), %d concorrente(s).', $texto, count($produtos), $n), $n > 0);
    }

    /**
     * Resultados da primeira pagina de uma busca no Mercado Livre,
     * capturados no NAVEGADOR do vendedor (favorito "Hub: capturar" - ver
     * public/assets/js/comparar.js). O servidor nao consegue ler o site
     * (o Mercado Livre pede verificacao), mas o navegador do vendedor sim.
     * Tudo aqui e dado vindo do navegador: validado campo a campo.
     */
    private function buscarPorPagina(string $json): void
    {
        $dados = json_decode($json, true);
        $itens = is_array($dados) && is_array($dados['itens'] ?? null) ? array_slice($dados['itens'], 0, 12) : [];
        $busca = is_array($dados) ? mb_substr(trim((string) ($dados['q'] ?? '')), 0, 120, 'UTF-8') : '';
        $n = 0;
        $proprios = 0;

        foreach ($itens as $i) {
            if (!is_array($i) || $this->completo()) {
                continue;
            }

            $id = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($i['id'] ?? '')) ?? '');

            if (!preg_match('/^ML[A-Z]\d{6,15}$/', $id)) {
                continue;
            }

            if ($id === $this->meuId) {
                $proprios++;
                continue;
            }

            $numero = static fn ($v) => is_numeric($v) && (float) $v > 0 && (float) $v < 10_000_000 ? round((float) $v, 2) : null;
            $texto = static fn ($v, int $max) => is_string($v) && trim($v) !== '' ? mb_substr(trim(preg_replace('/\s+/u', ' ', $v) ?? ''), 0, $max, 'UTF-8') : null;
            $preco = $numero($i['preco'] ?? null);
            $original = $numero($i['preco_original'] ?? null);
            $link = (string) ($i['link'] ?? '');
            $thumb = (string) ($i['thumb'] ?? '');
            $envio = [];

            if (array_key_exists('frete_gratis', $i)) {
                $envio['free_shipping'] = (bool) $i['frete_gratis'];
            }

            if (!empty($i['full'])) {
                $envio['logistic_type'] = 'fulfillment';
            }

            $nota = $numero($i['nota'] ?? null);

            $parcial = array_filter([
                'id' => $id,
                'title' => $texto($i['titulo'] ?? null, 200),
                'price' => $preco,
                'original_price' => $preco !== null ? ($original !== null && $original > $preco ? $original : 0.0) : null,
                'shipping' => $envio !== [] ? $envio : null,
                'listing_type_id' => !empty($i['sem_juros']) ? 'gold_pro' : null,
                'thumbnail' => preg_match('#^https://[a-z0-9.-]*mlstatic\.com/#i', $thumb) ? $thumb : null,
                'permalink' => preg_match('#^https://[a-z0-9.-]*mercadoli(vre|bre)\.com(\.[a-z]{2})?/#i', $link) ? $link : null,
                'sold_quantity' => isset($i['vendidos']) && is_numeric($i['vendidos']) ? (int) $i['vendidos'] : null,
                '_nota' => $nota !== null && $nota <= 5 ? $nota : null,
                '_avaliacoes' => isset($i['avaliacoes']) && is_numeric($i['avaliacoes']) ? (int) $i['avaliacoes'] : null,
                '_vendedor_nome' => $texto($i['loja'] ?? null, 60),
                '_patrocinado' => !empty($i['patrocinado']) ? true : null,
            ], static fn ($v) => $v !== null);

            $n += $this->adicionar($parcial) ? 1 : 0;
        }

        $this->passo(sprintf(
            'Primeira página do Mercado Livre%s: %d anúncio(s) capturado(s) no seu navegador, %d de outro(s) vendedor(es)%s.',
            $busca !== '' ? ' para "' . $busca . '"' : '',
            count($itens),
            $n,
            $proprios > 0 ? ' (o seu anúncio também apareceu)' : ''
        ), $n > 0);
    }

    private function buscarPorLinks(string $texto): void
    {
        $entradas = preg_split('/[\s,;]+/u', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $usados = 0;

        foreach ($entradas as $entrada) {
            if ($usados >= self::MAX_CONCORRENTES) {
                break;
            }

            $lido = self::interpretarEntrada($entrada);

            if ($lido === null) {
                // Pedacos soltos de um link quebrado em linhas: ignora calado
                // se nao tem cara de codigo.
                if (preg_match('/ML[A-Z]/i', $entrada)) {
                    $this->passo('Não reconhecemos "' . mb_substr($entrada, 0, 60, 'UTF-8') . '".', false);
                }
                continue;
            }

            $usados++;

            if ($lido['item'] !== null) {
                if ($lido['item'] === $this->meuId) {
                    $this->passo('O link ' . $lido['item'] . ' é do seu próprio anúncio.', false);
                    continue;
                }

                if ($lido['user_product'] !== null) {
                    $this->userProductDoItem[$lido['item']] = $lido['user_product'];
                }

                $tituloLink = self::tituloDoLink($entrada);

                if ($tituloLink !== null) {
                    $this->tituloDoLink[$lido['item']] = $tituloLink;
                }

                $this->adicionar(['id' => $lido['item']]);
                $this->passo('Link informado: anúncio ' . $lido['item'] . '.', true);
                continue;
            }

            if ($lido['produto'] !== null) {
                $n = $this->expandirProduto($lido['produto'], 1);
                $this->passo("Link de produto {$lido['produto']}: {$n} anúncio(s) de outro vendedor.", $n > 0);
                continue;
            }

            // So o MLBU: le o "user product" e cai no produto do catalogo dele.
            $up = $this->api->userProduct((string) $lido['user_product']);
            $pid = $up['status'] === 200 ? (string) ($up['body']['catalog_product_id'] ?? '') : '';

            if ($pid !== '') {
                $n = $this->expandirProduto($pid, 1);
                $this->passo("Link {$lido['user_product']}: produto {$pid}, {$n} anúncio(s).", $n > 0);
            } else {
                $this->passo("Link {$lido['user_product']}: " . ($up['status'] === 200 ? 'sem produto do catálogo ligado.' : $this->recusa($up)) . ' Copie o link com "wid=MLB..." ou o código MLB do anúncio.', false);
            }
        }
    }

    /**
     * Anuncios de outros vendedores de um produto do catalogo.
     *
     * 1. lista de anuncios do produto (/products/{id}/items) - costuma ser
     *    recusada pra apps (403 "policy returned UNAUTHORIZED"): depois da
     *    primeira recusa ela e pulada por algumas horas;
     * 2. o vendedor que ganha o "Comprar agora" (buy_box_winner) da pagina
     *    do produto (/products/{id});
     * 3. produto "pai" sem anuncios: tenta os filhos.
     */
    private function expandirProduto(string $produtoId, int $limite, ?array $dadosProduto = null, int $nivel = 0): int
    {
        if ($produtoId === '' || $limite <= 0 || isset($this->expandidos[$produtoId])) {
            return 0;
        }

        $this->expandidos[$produtoId] = true;

        if ($dadosProduto !== null && !isset($this->produtos[$produtoId])) {
            $this->produtos[$produtoId] = $dadosProduto;
        }

        $n = 0;

        if (!self::recusado('itens_produto')) {
            $resposta = $this->api->itensDoProdutoCatalogo($produtoId, 20);

            if ($resposta['status'] === 200) {
                $produto = $this->produtoCompleto($produtoId) ?? $dadosProduto;

                foreach (($resposta['body']['results'] ?? []) as $r) {
                    if ($n >= $limite || !is_array($r)) {
                        break;
                    }

                    $n += $this->adicionar($this->doProduto($r, $produtoId, $produto)) ? 1 : 0;
                }
            } elseif ($resposta['status'] === 403) {
                self::marcarRecusa('itens_produto');
                $this->avisouItensPulados = true;
                $this->passo('Lista de anúncios dos produtos do catálogo: ' . $this->recusa($resposta) . ' - usando o vendedor do "Comprar agora" de cada produto.', false);
            } elseif ($resposta['status'] !== 404) {
                $this->passo("Anúncios do produto {$produtoId}: " . $this->recusa($resposta), false);
            }
        } elseif (!$this->avisouItensPulados) {
            $this->passo('Lista de anúncios dos produtos do catálogo: o Mercado Livre não libera para este app (403) - usando o vendedor do "Comprar agora" de cada produto.', false);
            $this->avisouItensPulados = true;
        }

        $completo = null;

        if ($n === 0) {
            $completo = $this->produtoCompleto($produtoId);
            $vencedor = $completo['buy_box_winner'] ?? $dadosProduto['buy_box_winner'] ?? null;

            $nome = (string) ($completo['name'] ?? $dadosProduto['name'] ?? '');
            $rotulo = 'Produto ' . $produtoId . ($nome !== '' ? ' "' . mb_substr($nome, 0, 70, 'UTF-8') . '"' : '');
            $filhosQtd = count(is_array($completo['children_ids'] ?? null) ? $completo['children_ids'] : []);

            if (is_array($vencedor) && !empty($vencedor['item_id'])) {
                $adicionou = $this->adicionar($this->doProduto($vencedor, $produtoId, $completo ?? $dadosProduto));
                $n += $adicionou ? 1 : 0;

                if (!$adicionou && (int) ($vencedor['seller_id'] ?? 0) === $this->meuVendedor) {
                    $this->passo($rotulo . ': o "Comprar agora" é seu.', false);
                }
            } elseif ($completo === null && $this->ultimaRecusaProduto !== null) {
                $this->passo($rotulo . ': ' . $this->recusa($this->ultimaRecusaProduto), false);
            } else {
                $pelaPagina = $this->anunciosPelaPagina($produtoId, $limite - $n, $completo ?? $dadosProduto);

                if ($pelaPagina !== null) {
                    $n += $pelaPagina;
                    $this->passo($rotulo . ': ' . $pelaPagina . ' anúncio(s) de outro vendedor na página do produto ("Outras opções de compra").', $pelaPagina > 0);
                } else {
                    $this->passo($rotulo . ': a API não informa vendedor no "Comprar agora"' . ($filhosQtd > 0 ? " - consultando as {$filhosQtd} variação(ões)." : '.'), false);
                }
            }
        }

        if ($n < $limite && $nivel === 0) {
            $filhos = $completo['children_ids'] ?? $dadosProduto['children_ids'] ?? ($this->produtos[$produtoId]['children_ids'] ?? []);

            foreach (array_slice(is_array($filhos) ? $filhos : [], 0, 4) as $filho) {
                $n += $this->expandirProduto((string) $filho, $limite - $n, null, 1);

                if ($n >= $limite) {
                    break;
                }
            }
        }

        return $n;
    }

    /** Pagina completa do produto do catalogo (com buy_box_winner), em cache. */
    /**
     * Anuncios do produto lidos da pagina publica dele no site (quando a
     * API nao informa nenhum). null = a pagina nao foi consultada/lida.
     */
    private function anunciosPelaPagina(string $produtoId, int $limite, ?array $produto): ?int
    {
        if ($limite <= 0 || $this->paginasDeProduto >= self::MAX_PAGINAS_PRODUTO || $this->paginaFalhou || self::recusado('pagina_publica')) {
            return null;
        }

        $this->paginasDeProduto++;
        $lida = $this->pagina->anunciosDoProduto($produtoId);

        if (!$lida['ok']) {
            if ($lida['bloqueio'] ?? true) {
                $this->paginaFalhou = true;
                self::marcarRecusa('pagina_publica', self::RECUSA_PAGINA_TTL);
            }

            $this->passo("Página do produto {$produtoId} no site: não foi possível ler ({$lida['motivo']}).", false);

            return null;
        }

        $n = 0;

        foreach ($lida['ids'] as $itemId) {
            if ($n >= $limite) {
                break;
            }

            // So o codigo: o resto vem da pagina do anuncio na leitura dos concorrentes.
            $parcial = ['id' => $itemId, 'catalog_product_id' => $produtoId];

            if (!empty($produto['name'])) {
                $parcial['title'] = (string) $produto['name'];
            }

            $n += $this->adicionar($parcial) ? 1 : 0;
        }

        return $n;
    }

    /**
     * "Preco para ganhar" do MEU anuncio de catalogo (/items/{id}/price_to_win):
     * diz se estou ganhando o "Comprar agora", quem ganha e a que preco,
     * e o que falta (boosts). O vencedor entra como concorrente.
     */
    private function disputaCatalogo(string $produtoId): void
    {
        $r = $this->api->precoParaGanhar($this->meuId, $this->siteId);

        if ($r['status'] !== 200 || !is_array($r['body'])) {
            $this->passo('Disputa do "Comprar agora" (preço para ganhar): ' . ($r['status'] === 404 ? 'seu anúncio não participa de uma página de catálogo.' : $this->recusa($r)), false);

            return;
        }

        $b = $r['body'];
        $status = (string) ($b['status'] ?? '');
        $rotulos = [
            'winning' => 'você está GANHANDO o "Comprar agora"',
            'sharing_first_place' => 'você está DIVIDINDO o primeiro lugar',
            'competing' => 'você está PERDENDO o "Comprar agora"',
            'listed' => 'seu anúncio está no catálogo, mas não disputa (falta cumprir algum requisito)',
            'not_listed' => 'seu anúncio não está publicado na página do catálogo, então não disputa o "Comprar agora"',
        ];
        $texto = 'Disputa do "Comprar agora": ' . ($rotulos[$status] ?? ($status !== '' ? $status : 'sem status'));

        if (isset($b['price_to_win']) && is_numeric($b['price_to_win'])) {
            $texto .= '; preço para ganhar ' . self::moeda((float) $b['price_to_win']);
        }

        $vencedor = is_array($b['winner'] ?? null) ? $b['winner'] : [];
        $vencedorId = strtoupper((string) ($vencedor['item_id'] ?? ''));

        if ($vencedorId !== '' && $vencedorId !== $this->meuId) {
            $texto .= "; quem ganha: {$vencedorId}" . (isset($vencedor['price']) && is_numeric($vencedor['price']) ? ' a ' . self::moeda((float) $vencedor['price']) : '');
            $pid = $produtoId !== '' ? $produtoId : (string) ($b['catalog_product_id'] ?? '');
            $produto = $pid !== '' ? $this->produtoCompleto($pid) : null;
            $this->adicionar(array_filter([
                'price' => isset($vencedor['price']) && is_numeric($vencedor['price']) ? (float) $vencedor['price'] : null,
            ], static fn ($v) => $v !== null) + $this->doProduto(['item_id' => $vencedorId], $pid, $produto));
        }

        if (isset($b['competitors_sharing_first_place']) && (int) $b['competitors_sharing_first_place'] > 0) {
            $texto .= '; ' . (int) $b['competitors_sharing_first_place'] . ' concorrente(s) dividindo o primeiro lugar';
        }

        $this->passo($texto . '.', in_array($status, ['winning', 'sharing_first_place'], true));

        // O que falta pra ganhar (frete gratis, Full, parcelas sem juros...).
        foreach ((is_array($b['boosts'] ?? null) ? $b['boosts'] : []) as $boost) {
            if (!is_array($boost) || !in_array((string) ($boost['status'] ?? ''), ['opportunity', 'not_boosted'], true)) {
                continue;
            }

            $nome = self::BOOSTS[(string) ($boost['id'] ?? '')] ?? (string) ($boost['description'] ?? $boost['id'] ?? '');

            if ($nome !== '') {
                $this->dicasDisputa[] = $nome;
                $this->passo('Para ganhar o "Comprar agora", o Mercado Livre sugere: ' . $nome . '.', false);
            }
        }
    }

    private function produtoCompleto(string $produtoId): ?array
    {
        if (!array_key_exists($produtoId, $this->produtosCompletos)) {
            $resposta = $this->api->produtoCatalogo($produtoId);
            $ok = $resposta['status'] === 200 && is_array($resposta['body']) && !empty($resposta['body']['id']);
            $this->produtosCompletos[$produtoId] = $ok ? $resposta['body'] : null;
            $this->ultimaRecusaProduto = $ok ? null : $resposta;

            if ($ok) {
                $this->produtos[$produtoId] = $resposta['body'];
            }
        }

        return $this->produtosCompletos[$produtoId];
    }

    /** Anuncio vindo de /products/{id}/items (ou buy box), com os dados do produto. */
    private function doProduto(array $r, string $produtoId, ?array $produto): array
    {
        $parcial = [
            'id' => (string) ($r['item_id'] ?? $r['id'] ?? ''),
            'seller_id' => (int) ($r['seller_id'] ?? 0),
            'price' => $r['price'] ?? null,
            'original_price' => $r['original_price'] ?? null,
            'listing_type_id' => $r['listing_type_id'] ?? null,
            'shipping' => $r['shipping'] ?? null,
            'condition' => $r['condition'] ?? null,
            'catalog_listing' => true,
            'catalog_product_id' => $produtoId,
        ];

        if (array_key_exists('sale_terms', $r) || array_key_exists('warranty', $r)) {
            $parcial['sale_terms'] = is_array($r['sale_terms'] ?? null) ? $r['sale_terms'] : [];
            $parcial['warranty'] = $r['warranty'] ?? null;
        }

        // Anuncio de catalogo usa o titulo, as fotos e a ficha do produto.
        if ($produto !== null) {
            $parcial['title'] = $produto['name'] ?? null;

            if (is_array($produto['pictures'] ?? null) && $produto['pictures'] !== []) {
                $parcial['pictures'] = $produto['pictures'];
                $parcial['thumbnail'] = (string) ($produto['pictures'][0]['url'] ?? $produto['pictures'][0]['secure_url'] ?? '');
            }

            if (is_array($produto['attributes'] ?? null) && $produto['attributes'] !== []) {
                $parcial['attributes'] = $produto['attributes'];
            }
        }

        return $parcial;
    }

    /** Guarda um concorrente (ou completa os dados de um ja guardado). */
    private function adicionar(array $parcial): bool
    {
        $id = strtoupper((string) ($parcial['id'] ?? ''));

        if ($id === '' || $id === $this->meuId || (int) ($parcial['seller_id'] ?? 0) === $this->meuVendedor && $this->meuVendedor > 0) {
            return false;
        }

        $parcial = array_filter($parcial, static fn ($v) => $v !== null);
        $parcial['id'] = $id;

        if (isset($this->candidatos[$id])) {
            $this->candidatos[$id] += $parcial;

            return false;
        }

        if ($this->completo()) {
            return false;
        }

        // Um anuncio por vendedor: varios do mesmo concorrente nao ajudam.
        $vendedor = (int) ($parcial['seller_id'] ?? 0);

        if ($vendedor > 0) {
            foreach ($this->candidatos as $c) {
                if ((int) ($c['seller_id'] ?? 0) === $vendedor) {
                    return false;
                }
            }
        }

        $this->candidatos[$id] = $parcial;

        return true;
    }

    private function completo(): bool
    {
        return count($this->candidatos) >= self::MAX_CONCORRENTES;
    }

    private function faltam(): int
    {
        return self::MAX_CONCORRENTES - count($this->candidatos);
    }

    // ------------------------------------------------------------------
    // Leitura dos concorrentes
    // ------------------------------------------------------------------

    /** @return array<int, array> itens no formato de /items (completos ou parciais) */
    private function lerConcorrentes(array $ids): array
    {
        $faltando = array_values(array_filter($ids, fn ($id) => !isset($this->itensLidos[$id]) && empty($this->candidatos[$id]['_produto'])));
        $detalhes = $faltando !== [] ? $this->api->detalhesDeItens($faltando) : ['itens' => [], 'falhas' => [], 'erro' => null];
        $detalhes['itens'] += array_intersect_key($this->itensLidos, array_flip($ids));
        $recusas = [];
        $itens = [];

        foreach ($ids as $id) {
            if (isset($detalhes['itens'][$id])) {
                $item = $detalhes['itens'][$id];

                if ((int) ($item['seller_id'] ?? 0) === $this->meuVendedor) {
                    continue;
                }

                $itens[] = $item + ['_completo' => true];
                continue;
            }

            // Produto do catalogo (mais vendidos) sem anuncio conhecido.
            if (!empty($this->candidatos[$id]['_produto'])) {
                $itens[] = $this->candidatos[$id] + ['_completo' => false];
                continue;
            }

            $falha = $detalhes['falhas'][$id] ?? $detalhes['erro'];

            if ($falha !== null) {
                $recusas[] = $this->recusa($falha);
            }

            $parcial = $this->candidatos[$id];

            // Link com "user product" (MLBU): completa com titulo/fotos/ficha dele.
            if (isset($this->userProductDoItem[$id])) {
                $parcial = $this->completarComUserProduct($parcial, $this->userProductDoItem[$id]);
            }

            // A pagina publica do anuncio (a que o comprador ve).
            $parcial = $this->completarComPagina($parcial);

            if (!isset($parcial['title']) && isset($this->tituloDoLink[$id])) {
                $parcial['title'] = $this->tituloDoLink[$id];
                $this->passo("Anúncio {$id}: usamos o título que está no link.", true);
            }

            if (!isset($parcial['price']) && !isset($parcial['title'])) {
                $this->passo("Anúncio {$id}: sem dados disponíveis.", false);
                continue;
            }

            $itens[] = $parcial + ['_completo' => false];
        }

        if ($recusas !== []) {
            $this->passo(sprintf(
                'Leitura completa de %d concorrente(s) recusada pelo Mercado Livre (%s). Usamos outras fontes (catálogo, busca e página pública do anúncio).',
                count($recusas),
                implode('; ', array_unique($recusas))
            ), false);
        } elseif (array_filter($itens, static fn ($i) => !empty($i['_completo'])) !== []) {
            $this->passo('Leitura completa dos concorrentes: ok.', true);
        }

        return $itens;
    }

    /** Completa um concorrente com os dados da pagina publica do anuncio. */
    private function completarComPagina(array $parcial): array
    {
        $id = (string) $parcial['id'];

        if ($this->paginaFalhou || self::recusado('pagina_publica')) {
            if (!$this->paginaFalhou) {
                $this->passo('Página pública dos anúncios: pulada (bloqueada pelo Mercado Livre há pouco).', false);
                $this->paginaFalhou = true;
            }

            return $parcial;
        }

        $lida = $this->pagina->ler($id);

        if (!$lida['ok']) {
            if ($lida['bloqueio'] ?? true) {
                $this->paginaFalhou = true;
                self::marcarRecusa('pagina_publica', self::RECUSA_PAGINA_TTL);
            }

            $this->passo("Página pública do anúncio {$id}: não foi possível ler ({$lida['motivo']}).", false);

            return $parcial;
        }

        $dados = $lida['dados'];

        // Caracteristicas da pagina vem por nome: liga ao ID da ficha da categoria.
        if (isset($dados['attributes'])) {
            $porNome = [];

            foreach ($this->nomesAtributos as $atributoId => $nome) {
                $porNome[self::chaveNome($nome)] = $atributoId;
            }

            $atributos = [];

            foreach ($dados['attributes'] as $a) {
                $chave = self::chaveNome($a['name']);
                $atributoId = $porNome[$chave] ?? 'PAGINA_' . strtoupper(substr(md5($chave), 0, 10));
                $this->nomesAtributos[$atributoId] ??= $a['name'];
                $atributos[] = ['id' => $atributoId, 'name' => $a['name'], 'value_name' => $a['value_name']];
            }

            $dados['attributes'] = $atributos;
        }

        $lidos = array_filter([
            isset($dados['title']) ? 'título' : null,
            isset($dados['price']) ? 'preço' : null,
            isset($dados['pictures']) ? count($dados['pictures']) . ' foto(s)' : null,
            isset($dados['attributes']) ? count($dados['attributes']) . ' característica(s)' : null,
            isset($dados['_descricao_len']) ? 'descrição' : null,
        ]);
        $this->passo("Página pública do anúncio {$id}: lida (" . ($lidos !== [] ? implode(', ', $lidos) : 'poucos dados') . ').', true);

        // Os dados da API (quando vieram) tem prioridade.
        if (isset($parcial['shipping'], $dados['shipping'])) {
            $parcial['shipping'] += $dados['shipping'];
            unset($dados['shipping']);
        }

        // O titulo do proprio anuncio vale mais que o nome do produto do catalogo.
        if (isset($dados['title'])) {
            $parcial['title'] = $dados['title'];
        }

        return $parcial + $dados;
    }

    private function completarComUserProduct(array $parcial, string $userProductId): array
    {
        $up = $this->api->userProduct($userProductId);

        if ($up['status'] !== 200) {
            $this->passo("User product {$userProductId}: " . $this->recusa($up), false);

            return $parcial;
        }

        $corpo = $up['body'];
        $pid = (string) ($corpo['catalog_product_id'] ?? '');

        // Com produto do catalogo: os dados de preco/frete vem da lista de anuncios dele.
        if ($pid !== '') {
            $lista = $this->api->itensDoProdutoCatalogo($pid, 50);

            foreach (($lista['status'] === 200 ? $lista['body']['results'] ?? [] : []) as $r) {
                if (is_array($r) && strtoupper((string) ($r['item_id'] ?? '')) === $parcial['id']) {
                    $parcial += array_filter($this->doProduto($r, $pid, $this->produtoCompleto($pid)), static fn ($v) => $v !== null);
                    break;
                }
            }
        }

        $parcial += array_filter([
            'title' => $corpo['name'] ?? null,
            'seller_id' => isset($corpo['user_id']) ? (int) $corpo['user_id'] : null,
            'pictures' => is_array($corpo['pictures'] ?? null) && $corpo['pictures'] !== [] ? $corpo['pictures'] : null,
            'attributes' => is_array($corpo['attributes'] ?? null) && $corpo['attributes'] !== [] ? $corpo['attributes'] : null,
        ], static fn ($v) => $v !== null);

        return $parcial;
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

    /** Nota media e quantidade de avaliacoes do MEU anuncio (vazio se nao der). */
    private function minhaAvaliacao(): array
    {
        $r = $this->api->avaliacoesItem($this->meuId);

        if ($r['status'] !== 200 || !is_array($r['body'])) {
            return [];
        }

        $total = (int) ($r['body']['paging']['total'] ?? 0);
        $nota = $r['body']['rating_average'] ?? null;

        return ['_avaliacoes' => $total, '_nota' => $total > 0 && is_numeric($nota) ? (float) $nota : null];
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
    // Ficha de cada anuncio (null = nao sabemos)
    // ------------------------------------------------------------------

    private function ficha(array $item, ?array $vendedor): array
    {
        $completo = !empty($item['_completo']);
        $shipping = is_array($item['shipping'] ?? null) ? $item['shipping'] : null;
        $preco = isset($item['price']) && is_numeric($item['price']) ? (float) $item['price'] : null;
        $original = isset($item['original_price']) && is_numeric($item['original_price']) ? (float) $item['original_price'] : null;
        $tipo = isset($item['listing_type_id']) ? (string) $item['listing_type_id'] : null;
        $logistica = $shipping !== null && isset($shipping['logistic_type']) ? (string) $shipping['logistic_type'] : null;
        $titulo = trim((string) ($item['title'] ?? ''));
        $id = (string) ($item['id'] ?? '');

        $garantia = null;

        if ($completo || array_key_exists('sale_terms', $item) || array_key_exists('warranty', $item)) {
            $partes = [];

            foreach ((is_array($item['sale_terms'] ?? null) ? $item['sale_terms'] : []) as $termo) {
                if (in_array($termo['id'] ?? '', ['WARRANTY_TYPE', 'WARRANTY_TIME'], true) && !empty($termo['value_name'])) {
                    $partes[] = (string) $termo['value_name'];
                }
            }

            if ($partes === [] && !empty($item['warranty'])) {
                $partes[] = (string) $item['warranty'];
            }

            $garantia = implode(' · ', $partes);
        }

        $promocao = null;

        if ($completo || array_key_exists('original_price', $item)) {
            $promocao = $original !== null && $preco !== null && $original > $preco ? $original : 0.0;
        } elseif ($preco !== null) {
            $promocao = 0.0; // resultado de busca/catalogo sem original_price: sem promocao
        }

        return [
            'id' => $id,
            'parcial' => !$completo,
            'titulo' => $titulo,
            'permalink' => (string) ($item['permalink'] ?? '') ?: self::linkDoAnuncio($id),
            'thumbnail' => (string) ($item['secure_thumbnail'] ?? $item['thumbnail'] ?? ''),
            'vendedor' => ($vendedor['nickname'] ?? '') !== '' ? $vendedor['nickname'] : (string) ($item['_vendedor_nome'] ?? ''),
            'patrocinado' => !empty($item['_patrocinado']),
            'produto' => !empty($item['_produto']),
            // [nota, quantidade]; null = nao sabemos
            'avaliacao' => array_key_exists('_avaliacoes', $item) ? [isset($item['_nota']) ? (float) $item['_nota'] : null, (int) $item['_avaliacoes']] : (isset($item['_nota']) ? [(float) $item['_nota'], 0] : null),
            'reputacao' => $vendedor['reputacao'] ?? '',
            'preco' => $preco,
            // 0.0 = sem promocao; null = nao sabemos
            'preco_original' => $promocao,
            'tipo_label' => $tipo !== null ? (self::TIPOS[$tipo] ?? $tipo) : null,
            'premium' => $tipo !== null ? in_array($tipo, ['gold_pro', 'gold_premium'], true) : null,
            'frete_gratis' => $shipping !== null && array_key_exists('free_shipping', $shipping) ? (bool) $shipping['free_shipping'] : null,
            'logistica_label' => $logistica !== null ? (self::LOGISTICAS[$logistica] ?? $logistica) : null,
            'full' => $logistica !== null ? $logistica === 'fulfillment' : null,
            'fotos' => is_array($item['pictures'] ?? null) ? count($item['pictures']) : null,
            'video' => $completo ? !empty($item['video_id']) : null,
            'titulo_len' => $titulo !== '' ? mb_strlen($titulo, 'UTF-8') : null,
            // A descricao costuma ser liberada mesmo quando o anuncio e recusado.
            'descricao_len' => $completo ? $this->tamanhoDescricao($id) : (!empty($item['_produto']) ? null : ($item['_descricao_len'] ?? $this->tamanhoDescricao($id))),
            'atributos' => is_array($item['attributes'] ?? null) ? $this->fichaAtributos($item) : null,
            'variacoes' => $completo ? (is_array($item['variations'] ?? null) ? count($item['variations']) : 0) : null,
            'garantia' => $garantia,
            'condicao' => isset($item['condition']) ? (string) $item['condition'] : null,
            'catalogo' => array_key_exists('catalog_listing', $item) ? !empty($item['catalog_listing']) : null,
            'vendidos' => isset($item['sold_quantity']) && is_numeric($item['sold_quantity']) ? (int) $item['sold_quantity'] : null,
        ];
    }

    /** O que vai pro navegador sobre cada anuncio (cabecalho das colunas). */
    private function fichaPublica(array $f): array
    {
        return [
            'id' => $f['id'],
            'titulo' => $f['titulo'] !== '' ? $f['titulo'] : $f['id'],
            'permalink' => $f['permalink'],
            'thumbnail' => $f['thumbnail'],
            'vendedor' => $f['vendedor'],
            'reputacao' => $f['reputacao'],
            'preco' => $f['preco'],
            'parcial' => $f['parcial'],
            'patrocinado' => $f['patrocinado'],
            'produto' => $f['produto'],
        ];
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

    // ------------------------------------------------------------------
    // Comparacoes
    // ------------------------------------------------------------------

    /**
     * Uma linha por criterio: o texto de cada celula e o estado - "sim"
     * (ponto positivo), "nao" (falta), "alerta" (concorrente mais barato),
     * "neutro" ou "nd" (nao disponivel).
     */
    private function linhas(array $meu, array $outros): array
    {
        $todos = array_merge([$meu], $outros);
        $conhecidos = static fn (string $campo) => array_values(array_filter(array_map(static fn ($f) => $f[$campo], $outros), static fn ($v) => $v !== null));

        $mediana = self::mediana($conhecidos('preco'));
        $medianaFotos = self::mediana($conhecidos('fotos'));
        $contagemAtributos = array_map(static fn ($f) => $f['atributos'] === null ? null : count($f['atributos']), $todos);
        $maxAtributos = max(array_merge([0], array_filter($contagemAtributos, static fn ($v) => $v !== null)));

        $nd = ['texto' => 'n/d', 'estado' => 'nd'];
        $celula = static fn (string $texto, string $estado = 'neutro') => ['texto' => $texto, 'estado' => $estado];
        $coluna = static fn (string $campo, callable $montar) => array_map(static fn ($f) => $f[$campo] === null ? $nd : $montar($f[$campo], $f), $todos);
        $linhas = [];

        $celulasPreco = [];

        foreach ($todos as $i => $f) {
            if ($f['preco'] === null) {
                $celulasPreco[] = $nd;
                continue;
            }

            $texto = self::moeda($f['preco']);

            if ($i === 0) {
                $estado = $mediana > 0 && $f['preco'] > $mediana * 1.1 ? 'nao' : ($mediana > 0 && $f['preco'] <= $mediana ? 'sim' : 'neutro');
                $celulasPreco[] = $celula($texto, $estado);
                continue;
            }

            if ($meu['preco'] !== null && $meu['preco'] > 0) {
                $dif = ($f['preco'] - $meu['preco']) / $meu['preco'] * 100;

                if (abs($dif) >= 0.5) {
                    $texto .= sprintf(' (%s%s%%)', $dif > 0 ? '+' : '−', number_format(abs($dif), 0, ',', '.'));
                }
            }

            $celulasPreco[] = $celula($texto, $meu['preco'] !== null && $f['preco'] < $meu['preco'] ? 'alerta' : 'neutro');
        }

        $linhas[] = ['criterio' => 'Preço', 'celulas' => $celulasPreco];

        $linhas[] = ['criterio' => 'Promoção (preço "de/por")', 'celulas' => $coluna('preco_original', fn ($original, $f) => $original > 0
            ? $celula('De ' . self::moeda($original) . ' (−' . number_format((1 - $f['preco'] / $original) * 100, 0) . '%)', 'sim')
            : $celula('Sem promoção', 'nao'))];

        $linhas[] = ['criterio' => 'Tipo de anúncio', 'celulas' => $coluna('tipo_label', fn ($label, $f) => $celula($label . ($f['premium'] ? ' (parcela sem juros)' : ''), $f['premium'] ? 'sim' : 'neutro'))];
        $linhas[] = ['criterio' => 'Frete grátis', 'celulas' => $coluna('frete_gratis', fn ($v) => $celula($v ? 'Sim' : 'Não', $v ? 'sim' : 'nao'))];
        $linhas[] = ['criterio' => 'Envio', 'celulas' => $coluna('logistica_label', fn ($label, $f) => $celula($label, $f['full'] ? 'sim' : 'neutro'))];
        $linhas[] = ['criterio' => 'Fotos', 'celulas' => $coluna('fotos', fn ($v) => $celula((string) $v, $v >= max(self::FOTOS_BOAS, $medianaFotos) ? 'sim' : 'nao'))];
        $linhas[] = ['criterio' => 'Vídeo / clip', 'celulas' => $coluna('video', fn ($v) => $celula($v ? 'Sim' : 'Não', $v ? 'sim' : 'nao'))];
        $linhas[] = ['criterio' => 'Título (caracteres)', 'celulas' => $coluna('titulo_len', fn ($v) => $celula((string) $v, $v >= self::TITULO_BOM ? 'sim' : ($v < 40 ? 'nao' : 'neutro')))];
        $linhas[] = ['criterio' => 'Descrição (caracteres)', 'celulas' => $coluna('descricao_len', fn ($v) => $v === 0
            ? $celula('Sem descrição', 'nao')
            : $celula(number_format($v, 0, ',', '.'), $v >= 500 ? 'sim' : ($v < 200 ? 'nao' : 'neutro')))];
        $linhas[] = ['criterio' => 'Ficha técnica (atributos)', 'celulas' => $coluna('atributos', fn ($v) => $celula((string) count($v), $maxAtributos > 0 && count($v) >= $maxAtributos * 0.9 ? 'sim' : 'nao'))];
        $linhas[] = ['criterio' => 'Garantia', 'celulas' => $coluna('garantia', fn ($v) => $v !== '' ? $celula($v, 'sim') : $celula('Não informada', 'nao'))];
        $linhas[] = ['criterio' => 'Variações', 'celulas' => $coluna('variacoes', fn ($v) => $celula($v > 0 ? (string) $v : 'Não'))];
        $linhas[] = ['criterio' => 'Condição', 'celulas' => $coluna('condicao', fn ($v) => $celula(['new' => 'Novo', 'used' => 'Usado', 'refurbished' => 'Recondicionado'][$v] ?? ($v ?: '-')))];
        $linhas[] = ['criterio' => 'Catálogo', 'celulas' => $coluna('catalogo', fn ($v) => $celula($v ? 'Sim' : 'Não', $v ? 'sim' : 'neutro'))];

        if (array_filter($outros, static fn ($f) => $f['avaliacao'] !== null) !== []) {
            $linhas[] = ['criterio' => 'Avaliação dos compradores', 'celulas' => $coluna('avaliacao', fn ($v) => $v[0] === null || $v[1] === 0 && $v[0] === null
                ? $celula('Sem avaliações', 'nao')
                : $celula(number_format($v[0], 1, ',', '.') . ' ★' . ($v[1] > 0 ? ' (' . number_format($v[1], 0, ',', '.') . ')' : ''), $v[0] >= 4.5 ? 'sim' : ($v[0] < 4.0 ? 'nao' : 'neutro')))];
        }

        if (array_filter($todos, static fn ($f) => $f['vendidos'] !== null) !== []) {
            $linhas[] = ['criterio' => 'Vendidos', 'celulas' => $coluna('vendidos', fn ($v) => $celula(number_format($v, 0, ',', '.')))];
        }

        return $linhas;
    }

    /**
     * Atributos preenchidos por algum concorrente (ou obrigatorios na
     * categoria). Valor de cada concorrente: texto, null (nao preencheu)
     * ou false (ficha dele nao disponivel). Os que faltam no meu vem
     * primeiro.
     */
    private function compararAtributos(array $meu, array $fichas, array $obrigatorios): array
    {
        $minha = $meu['atributos'] ?? [];
        $ids = array_keys($minha);

        foreach ($fichas as $f) {
            $ids = array_merge($ids, array_keys($f['atributos'] ?? []));
        }

        foreach ($obrigatorios as $id => $obrigatorio) {
            if ($obrigatorio) {
                $ids[] = $id;
            }
        }

        $linhas = [];

        foreach (array_unique($ids) as $id) {
            $valores = array_map(static fn ($f) => $f['atributos'] === null ? false : ($f['atributos'][$id] ?? null), $fichas);
            $qtd = count(array_filter($valores, static fn ($v) => is_string($v)));
            $obrigatorio = $obrigatorios[$id] ?? false;

            // Atributo que so o meu tem e nao e obrigatorio nao interessa aqui.
            if ($qtd === 0 && !$obrigatorio) {
                continue;
            }

            $linhas[] = [
                'id' => $id,
                'nome' => $this->nomesAtributos[$id] ?? $id,
                'obrigatorio' => $obrigatorio,
                'meu' => $minha[$id] ?? null,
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

    /** Palavras que aparecem nos titulos dos concorrentes e nao no meu. */
    private function compararTitulos(array $meu, array $outros): array
    {
        $outros = array_values(array_filter($outros, static fn ($f) => $f['titulo'] !== ''));
        $minhas = array_flip(self::palavras($meu['titulo']));
        $contagem = [];
        $exemplo = [];

        foreach ($outros as $f) {
            foreach (array_unique(self::palavras($f['titulo'])) as $palavra) {
                $contagem[$palavra] = ($contagem[$palavra] ?? 0) + 1;
            }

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
            'meu_len' => $meu['titulo_len'] ?? 0,
            'media_len' => $tamanhos !== [] ? (int) round(array_sum($tamanhos) / count($tamanhos)) : 0,
        ];
    }

    /**
     * Lista de melhorias (com prioridade) e pontos fortes. Cada criterio
     * so conta os concorrentes em que ele e conhecido.
     *
     * @return array{0: array<int, array{nivel:string, titulo:string, detalhe:string}>, 1: array<int, string>}
     */
    private function analisar(array $meu, array $outros, array $atributos, array $palavras): array
    {
        $melhorias = [];
        $fortes = [];
        $add = static function (string $nivel, string $titulo, string $detalhe) use (&$melhorias) {
            $melhorias[] = ['nivel' => $nivel, 'titulo' => $titulo, 'detalhe' => $detalhe];
        };
        // [quantos tem, de quantos sabemos] pra um teste num campo.
        $conta = static function (string $campo, callable $teste) use ($outros): array {
            $conhecidos = array_filter($outros, static fn ($f) => $f[$campo] !== null);

            return [count(array_filter($conhecidos, $teste)), count($conhecidos)];
        };

        // Preco
        $precos = array_values(array_filter(array_map(static fn ($f) => $f['preco'], $outros), static fn ($p) => $p !== null));
        $mediana = self::mediana($precos);
        $menor = $precos !== [] ? min($precos) : 0;

        if ($meu['preco'] !== null && $mediana > 0) {
            if ($meu['preco'] > $mediana * 1.1) {
                $add('alta', 'Preço acima dos concorrentes', sprintf(
                    'Seu preço (%s) está %s%% acima da mediana dos concorrentes (%s). O menor preço encontrado é %s.',
                    self::moeda($meu['preco']),
                    number_format(($meu['preco'] / $mediana - 1) * 100, 0, ',', '.'),
                    self::moeda($mediana),
                    self::moeda($menor)
                ));
            } elseif ($meu['preco'] <= $menor) {
                $fortes[] = 'Você tem o menor preço entre os anúncios comparados.';
            } elseif ($meu['preco'] <= $mediana) {
                $fortes[] = 'Seu preço está abaixo da mediana dos concorrentes.';
            }
        }

        // Frete gratis
        [$comFrete, $n] = $conta('frete_gratis', static fn ($f) => $f['frete_gratis']);

        if ($n > 0 && $meu['frete_gratis'] !== null) {
            if (!$meu['frete_gratis'] && $comFrete >= (int) ceil($n / 2)) {
                $add('alta', 'Ofereça frete grátis', "{$comFrete} de {$n} concorrentes oferecem frete grátis e você não. Isso pesa na posição da busca e na decisão de compra.");
            } elseif ($meu['frete_gratis'] && $comFrete < (int) ceil($n / 2)) {
                $fortes[] = 'Você oferece frete grátis e a maioria dos concorrentes não.';
            }
        }

        // Full
        [$comFull, $n] = $conta('full', static fn ($f) => $f['full']);

        if ($n > 0 && $meu['full'] !== null) {
            if (!$meu['full'] && $comFull >= 2) {
                $add('media', 'Avalie enviar pelo Full', "{$comFull} de {$n} concorrentes usam o Mercado Envios Full (entrega mais rápida e destaque na busca).");
            } elseif ($meu['full'] && $comFull < (int) ceil($n / 2)) {
                $fortes[] = 'Seu anúncio está no Full, com entrega mais rápida que a maioria.';
            }
        }

        // Tipo de anuncio
        [$premium, $n] = $conta('premium', static fn ($f) => $f['premium']);

        if ($n > 0 && $meu['premium'] === false && $premium >= (int) ceil($n / 2)) {
            $add('media', 'Considere o anúncio Premium', "{$premium} de {$n} concorrentes são Premium (parcelamento sem juros e mais exposição).");
        }

        // Fotos
        $fotos = array_values(array_filter(array_map(static fn ($f) => $f['fotos'], $outros), static fn ($v) => $v !== null));

        if ($fotos !== [] && $meu['fotos'] !== null) {
            $medianaFotos = (int) round(self::mediana($fotos));

            if ($meu['fotos'] < max(self::FOTOS_BOAS, $medianaFotos)) {
                $add($meu['fotos'] < 3 ? 'alta' : 'media', 'Adicione mais fotos', "Você tem {$meu['fotos']} foto(s); os concorrentes têm em média {$medianaFotos}. Mostre detalhes, embalagem, medidas e o produto em uso.");
            } elseif ($meu['fotos'] > $medianaFotos) {
                $fortes[] = "Você tem mais fotos ({$meu['fotos']}) que a maioria dos concorrentes.";
            }
        }

        // Video
        [$comVideo, $n] = $conta('video', static fn ($f) => $f['video']);

        if ($n > 0 && $meu['video'] !== null) {
            if (!$meu['video'] && $comVideo > 0) {
                $add('baixa', 'Adicione um vídeo/clip', "{$comVideo} de {$n} concorrentes têm vídeo no anúncio.");
            } elseif ($meu['video'] && $comVideo < (int) ceil($n / 2)) {
                $fortes[] = 'Seu anúncio tem vídeo e a maioria dos concorrentes não.';
            }
        }

        // Titulo
        if ($palavras['media_len'] > 0 && $meu['titulo_len'] !== null
            && ($meu['titulo_len'] < 40 || ($palavras['media_len'] - $meu['titulo_len']) >= 10)) {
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
        [$comGarantia, $n] = $conta('garantia', static fn ($f) => $f['garantia'] !== '');

        if ($n > 0 && $meu['garantia'] === '' && $comGarantia > 0) {
            $add('baixa', 'Informe a garantia', "{$comGarantia} de {$n} concorrentes informam garantia no anúncio.");
        }

        // Promocao
        [$emPromocao, $n] = $conta('preco_original', static fn ($f) => $f['preco_original'] > 0);

        if ($n > 0 && $meu['preco_original'] !== null && $meu['preco_original'] <= 0 && $emPromocao >= (int) ceil($n / 2)) {
            $add('baixa', 'Concorrentes estão em promoção', "{$emPromocao} de {$n} concorrentes mostram preço \"de/por\". Avalie criar uma promoção ou desconto.");
        }

        $ordem = ['alta' => 0, 'media' => 1, 'baixa' => 2];
        usort($melhorias, static fn ($a, $b) => $ordem[$a['nivel']] <=> $ordem[$b['nivel']]);

        return [$melhorias, $fortes];
    }

    // ------------------------------------------------------------------

    private static function arquivoRecusas(): string
    {
        return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . self::ARQUIVO_RECUSAS;
    }

    private static function recusado(string $chave): bool
    {
        $dados = @json_decode((string) @file_get_contents(self::arquivoRecusas()), true);

        return is_array($dados) && isset($dados[$chave]) && (int) $dados[$chave] > time();
    }

    private static function marcarRecusa(string $chave, int $ttl = self::RECUSA_TTL): void
    {
        $arquivo = self::arquivoRecusas();
        $dados = @json_decode((string) @file_get_contents($arquivo), true);
        $dados = is_array($dados) ? $dados : [];
        $dados[$chave] = time() + $ttl;
        @file_put_contents($arquivo, json_encode($dados), LOCK_EX);
    }

    private function passo(string $texto, bool $ok): void
    {
        $this->passos[] = ['texto' => $texto, 'ok' => $ok];
    }

    /** Resumo de uma resposta de erro pro diagnostico. */
    private function recusa(array $resposta): string
    {
        $status = (int) ($resposta['status'] ?? 0);

        if ($status === 0) {
            return 'sem resposta do Mercado Livre';
        }

        return MercadoLivreClient::mensagemErro($resposta);
    }

    /** Primeiro EAN/GTIN valido da ficha do anuncio. */
    private function codigoDeBarras(array $item): ?string
    {
        foreach (($item['attributes'] ?? []) as $atributo) {
            if (!in_array($atributo['id'] ?? '', self::ATRIBUTOS_CODIGO, true)) {
                continue;
            }

            foreach (preg_split('/[^0-9]+/', (string) ($atributo['value_name'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $codigo) {
                if (strlen($codigo) >= 8 && strlen($codigo) <= 14) {
                    return $codigo;
                }
            }
        }

        return null;
    }

    /** Titulo sem pontuacao, com no maximo N palavras - busca muito longa nao acha nada. */
    private function textoDeBusca(string $titulo, int $maxPalavras): string
    {
        $palavras = preg_split('/[^\p{L}\p{N}]+/u', $titulo, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_slice($palavras, 0, $maxPalavras));
    }

    /**
     * Titulo que vem no proprio link do anuncio:
     * .../MLB-6850038752-kit-4-pecas-amortecedor-...-_JM -> "kit 4 pecas amortecedor ..."
     */
    public static function tituloDoLink(string $link): ?string
    {
        if (!preg_match('#/ML[A-Z]-?\d{6,}-([a-z0-9][a-z0-9-]{4,})#i', $link, $m)) {
            return null;
        }

        $slug = preg_replace('/-?_[A-Z]{2,}.*$/', '', $m[1]) ?? $m[1];
        $titulo = trim(str_replace('-', ' ', $slug));

        return mb_strlen($titulo, 'UTF-8') >= 5 ? ucfirst($titulo) : null;
    }

    private static function chaveNome(string $nome): string
    {
        return implode(' ', preg_split('/[^a-z0-9]+/', self::normalizar($nome), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    private static function linkDoAnuncio(string $id): string
    {
        return preg_match('/^(ML[A-Z])(\d+)$/', $id, $m) ? 'https://produto.mercadolivre.com.br/' . $m[1] . '-' . $m[2] : '';
    }

    /** Fracao das palavras do alvo que aparecem no nome (0..1). */
    private static function semelhanca(array $alvo, string $nome): float
    {
        if ($alvo === []) {
            return 0.0;
        }

        $nomePalavras = array_flip(self::palavras($nome));
        $iguais = count(array_filter($alvo, static fn ($p) => isset($nomePalavras[$p])));

        return $iguais / count($alvo);
    }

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
