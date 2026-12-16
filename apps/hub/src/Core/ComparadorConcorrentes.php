<?php

declare(strict_types=1);

namespace Hub\Core;

/**
 * Os 5 principais concorrentes de um anuncio - SO com recursos oficiais e
 * documentados da API do Mercado Livre (nada de leitura de paginas do
 * site, nem de /items/bulk pra contornar a recusa de /items/{id}).
 *
 * FONTES (em ordem, ate juntar 5 concorrentes validos):
 *   1. Busca de anuncios: GET /sites/MLB/search, com a melhor consulta
 *      que os dados do meu anuncio permitem - GTIN/EAN; senao marca +
 *      modelo (na categoria); senao o titulo. No maximo 2 consultas; depois
 *      de um 403 a busca e pulada por algumas horas.
 *   2. Catalogo: o vencedor do "Comprar agora" (buy_box_winner) do meu
 *      produto de catalogo ou do produto com o meu GTIN (/products/...).
 *   3. price_to_win do meu anuncio de catalogo: o vencedor da disputa.
 *   4. Referencias de precos do meu anuncio (/suggestions/items/{id}/details):
 *      anuncios parecidos que o proprio Mercado Livre usa pra sugerir preco.
 *
 * Cada candidato recebe uma CORRESPONDENCIA com o meu produto (mesmo
 * GTIN, mesmo produto do catalogo, mesma marca e modelo, ou semelhanca de
 * titulo e atributos); os incompativeis (marca/modelo diferentes) e os do
 * proprio vendedor ficam de fora, um anuncio por vendedor. A lista NAO e
 * completada artificialmente: se houver 2 validos, mostra 2.
 *
 * So se usa o que a fonte devolveu: o que ela nao informa aparece como
 * "n/d" e nao entra nas contas. O resultado fica em cache (CACHE_TTL) por
 * anuncio e pesquisa, pra nao repetir consultas.
 */
final class ComparadorConcorrentes
{
    public const MAX_CONCORRENTES = 5;
    public const MODOS = ['auto', 'titulo', 'ean', 'texto', 'links'];

    /** Validade do resultado guardado. */
    public const CACHE_TTL = 6 * 3600;
    private const PASTA_CACHE = 'kadosys_hub_concorrentes';
    private const VERSAO_CACHE = 5;

    /** Pontuacao minima de correspondencia pra entrar na lista. */
    private const CORRESPONDENCIA_MINIMA = 45;

    /** Ultimo recurso: o produto do catalogo mais parecido entra mesmo com menos pontos. */
    private const CORRESPONDENCIA_RESERVA = 20;
    private const MAX_CONSULTAS_BUSCA = 2;
    private const LIMITE_BUSCA = 50;

    private const TITULO_BOM = 50;
    private const FOTOS_BOAS = 6;

    /** Atributos que nao contam como "ficha tecnica" preenchida. */
    private const ATRIBUTOS_IGNORADOS = ['ITEM_CONDITION', 'SELLER_SKU'];

    /** Atributos que guardam o codigo de barras. */
    private const ATRIBUTOS_CODIGO = ['GTIN', 'EAN', 'UPC', 'ISBN'];

    /** Atributos de identidade (ja pesam na correspondencia por conta propria). */
    private const ATRIBUTOS_IDENTIDADE = ['GTIN', 'EAN', 'UPC', 'ISBN', 'BRAND', 'MODEL', 'ITEM_CONDITION', 'SELLER_SKU', 'MPN'];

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

    private const CONDICOES = ['new' => 'Novo', 'used' => 'Usado', 'refurbished' => 'Recondicionado', 'not_specified' => 'Não informada'];

    private const FONTES = [
        'busca' => 'Busca de anúncios',
        'catalogo' => '"Comprar agora" do catálogo',
        'disputa' => 'Vencedor do "Comprar agora"',
        'referencia' => 'Referências de preços do Mercado Livre',
        'link' => 'Link informado',
        'ofertas' => 'Ofertas do produto no catálogo',
        'parecido' => 'Produto parecido do catálogo',
    ];

    /** Fatores (boosts) do price_to_win: nome legivel => o que fazer no Mercado Livre. */
    private const BOOSTS = [
        'free_shipping' => ['Frete grátis', 'ative o frete grátis no anúncio (Editar > Forma de entrega). Acima de R$ 79 ele já é obrigatório e pago por você.'],
        'fulfillment' => ['Mercado Envios Full', 'envie estoque para o centro de distribuição do Mercado Livre (Vendas > Full). Anúncio Full costuma ganhar por prazo e confiança.'],
        'free_installments' => ['Parcelamento sem juros', 'mude o tipo do anúncio para Premium, que inclui parcelamento sem juros para o comprador (a tarifa é maior).'],
        'same_day_shipping' => ['Envio no mesmo dia', 'despache no mesmo dia da venda (tempo de preparo 0, Flex ou Full na sua região).'],
        'shipping_collect' => ['Coleta do Mercado Envios', 'peça a coleta em Vendas > Preferências de envio para o pacote sair mais rápido.'],
        'flex' => ['Mercado Envios Flex', 'ative o Flex (entrega pela sua conta na sua cidade) em Preferências de envio.'],
        'delivery_time' => ['Prazo de entrega', 'o vencedor chega antes. Zere ou reduza o "tempo de preparo", despache mais cedo ou use Full/Flex.'],
        'shipping_cost' => ['Custo de envio', 'o frete do vencedor sai mais barato para o comprador. Ofereça frete grátis ou use Full para baratear o envio.'],
        'price' => ['Preço', 'baixe o preço até o "preço para ganhar" indicado pelo Mercado Livre.'],
        'reputation' => ['Reputação', 'o vencedor tem reputação melhor. Evite atrasos, cancelamentos e reclamações para subir de cor.'],
    ];

    /** Descricoes que o ML manda sem id conhecido => chave de BOOSTS (a primeira que casar). */
    private const BOOSTS_POR_TEXTO = [
        'custo de envio' => 'shipping_cost', 'costo de env' => 'shipping_cost', 'shipping cost' => 'shipping_cost',
        'frete gr' => 'free_shipping', 'free shipping' => 'free_shipping', 'envío gratis' => 'free_shipping',
        'mesmo dia' => 'same_day_shipping', 'same day' => 'same_day_shipping',
        'prazo' => 'delivery_time', 'delivery' => 'delivery_time', 'tiempo de entrega' => 'delivery_time',
        'fulfillment' => 'fulfillment', 'full' => 'fulfillment', 'parcel' => 'free_installments', 'cuotas' => 'free_installments', 'installment' => 'free_installments',
        'flex' => 'flex', 'coleta' => 'shipping_collect', 'reputa' => 'reputation', 'preço' => 'price', 'precio' => 'price', 'price' => 'price',
    ];

    /** Recusas guardadas (403) - o recurso e pulado ate expirar. */
    private const ARQUIVO_RECUSAS = 'kadosys_hub_ml_recusas.json';
    private const RECUSA_TTL = 6 * 3600;

    /** Nome legivel dos atributos (vem da ficha da categoria ou dos itens). */
    private array $nomesAtributos = [];

    /** @var array<int, array{texto:string, ok:bool}> como procuramos */
    private array $passos = [];

    /** @var array<string, array> ID do anuncio => candidato (formato de /items + _fonte) */
    private array $candidatos = [];

    /** @var array<string, array{0:string,1:string}> fatores que faltam pra ganhar o "Comprar agora" */
    private array $dicasDisputa = [];

    /** Resumo da disputa (status, preco para ganhar, vencedor) para o card de melhorias. */
    private array $disputa = [];

    private ?float $precoSugerido = null;

    /** Pontuacao minima em vigor (baixa so no ultimo recurso). */
    private int $minimo = self::CORRESPONDENCIA_MINIMA;

    /** @var array<string, true> produtos do catalogo achados pelo meu GTIN/EAN (= mesmo produto) */
    private array $produtosDoGtin = [];

    /** Produtos do catalogo ja consultados (ofertas), pra nao repetir. */
    private array $produtosConsultados = [];

    /** @var array<string, array> produtos do catalogo achados por texto, com a pontuacao */
    private array $produtosParecidos = [];

    /** @var array<string, ?array> cache de /products/{id} */
    private array $produtos = [];

    private string $meuId = '';
    private int $meuVendedor = 0;
    private string $siteId = 'MLB';

    /** Dados de identidade do meu produto (GTIN, marca, modelo...). */
    private array $referencia = [];

    private int $consultasBusca = 0;
    private bool $buscaRecusada = false;

    public function __construct(private readonly MercadoLivreClient $api, private readonly ?string $pastaCache = null)
    {
    }

    /**
     * @param string $modo  auto | titulo | ean | texto | links
     * @param string $termo o texto/EAN/links informados (modos diferentes de "auto")
     * @param bool   $atualizar ignora o resultado guardado e consulta de novo
     */
    public function comparar(string $meuItemId, string $modo = 'auto', string $termo = '', bool $atualizar = false): array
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
            $termo = preg_replace('/\D+/', '', $termo) ?? $termo;
        }

        $this->referencia = $this->identidade($meu);
        $sugestoes = [
            'titulo' => $this->textoDeBusca((string) ($meu['title'] ?? ''), 8),
            'ean' => $this->referencia['gtins'][0] ?? '',
        ];
        $base = ['modo' => $modo, 'termo' => $termo, 'sugestoes' => $sugestoes, 'meu_item_bruto' => $meu];

        // Resultado guardado (mesmo anuncio, mesma pesquisa, mesmo preco).
        $chave = sha1(implode('|', [self::VERSAO_CACHE, $this->meuId, $modo, $termo, (string) ($meu['price'] ?? ''), (string) ($meu['last_updated'] ?? '')]));

        if (!$atualizar && ($guardado = $this->lerCache($chave)) !== null) {
            return $base + $guardado + ['cache' => ['reaproveitado' => true, 'gerado_em' => $guardado['gerado_em'] ?? null]];
        }

        match ($modo) {
            'links' => $this->buscarPorLinks($termo),
            'ean' => $this->buscarPorCodigo($termo),
            'titulo', 'texto' => $this->buscarPorTexto($termo, $modo === 'titulo' ? (string) ($meu['category_id'] ?? '') : null),
            default => $this->buscarAutomatico($meu),
        };

        // Complementos oficiais (menos no modo de links, que e explicito).
        if ($modo !== 'links') {
            if (!$this->completo() && ($this->referencia['catalogo'] !== '' || !empty($meu['catalog_listing']))) {
                $this->disputaCatalogo();
            }

            if (!$this->completo()) {
                $this->buscarPorReferencias();
            }

            if ($this->candidatos === [] && $this->produtosParecidos === [] && $modo !== 'ean') {
                $this->catalogoPorTexto($meu);
            }

            $this->garantirOpcao();
        }

        $resultado = $this->montar($meu);
        $resultado['gerado_em'] = date('c');

        if ($resultado['ok']) {
            $this->gravarCache($chave, $resultado);
        }

        return $base + $resultado + ['cache' => ['reaproveitado' => false, 'gerado_em' => $resultado['gerado_em']]];
    }

    // ------------------------------------------------------------------
    // Estrategias de busca
    // ------------------------------------------------------------------

    /**
     * Ordem, da mais certeira pra mais ampla:
     *   1. o produto do catalogo do anuncio (ofertas + vencedor);
     *   2. o GTIN/EAN no catalogo;
     *   3. a busca de anuncios do site (quando o ML libera);
     *   4. produtos do catalogo parecidos (marca + modelo, titulo);
     *   5. no fim (comparar): disputa, referencias e, se ainda nao
     *      houver ninguem, o produto mais parecido do catalogo.
     */
    private function buscarAutomatico(array $meu): void
    {
        $categoria = (string) ($meu['category_id'] ?? '');
        $r = $this->referencia;

        $this->doCatalogo();

        $plano = [];

        if ($r['gtins'] !== []) {
            $plano[] = [$r['gtins'][0], null, 'GTIN/EAN ' . $r['gtins'][0]];
        }

        if ($r['marca_texto'] !== '' && $r['modelo_texto'] !== '') {
            $plano[] = [$r['marca_texto'] . ' ' . $r['modelo_texto'], $categoria, 'marca e modelo "' . $r['marca_texto'] . ' ' . $r['modelo_texto'] . '"'];
        }

        $titulo = $this->textoDeBusca((string) ($meu['title'] ?? ''), 6);

        if ($titulo !== '') {
            $plano[] = [$titulo, $categoria, 'título "' . $titulo . '"'];
        }

        foreach ($plano as [$texto, $cat, $rotulo]) {
            if ($this->completo() || $this->buscaRecusada || $this->consultasBusca >= self::MAX_CONSULTAS_BUSCA) {
                break;
            }

            $this->buscarNoSite($texto, $cat, $rotulo);
        }

        if ($this->buscaRecusada) {
            $this->passo('Sem a busca de anúncios, seguimos pelo catálogo: produtos parecidos, disputa do "Comprar agora" e referências de preços.', false);
        }

        if (!$this->completo()) {
            $this->catalogoPorTexto($meu);
        }

        if ($r['gtins'] === []) {
            $this->passo('Seu anúncio não tem GTIN/EAN na ficha técnica: a correspondência usa marca, modelo, título e atributos.', false);
        }
    }

    /**
     * Produtos do catalogo achados por texto (marca + modelo e titulo):
     * pontua cada um pelo nome e atributos e traz as ofertas dos melhores.
     */
    private function catalogoPorTexto(array $meu): void
    {
        $r = $this->referencia;
        $consultas = [];

        if ($r['marca_texto'] !== '' && $r['modelo_texto'] !== '') {
            $consultas[] = $r['marca_texto'] . ' ' . $r['modelo_texto'];
        }

        $titulo = $this->textoDeBusca((string) ($meu['title'] ?? ''), 8);

        if ($titulo !== '') {
            $consultas[] = $titulo;
        }

        foreach (array_unique($consultas) as $texto) {
            $resposta = $this->api->buscarProdutosCatalogo($this->siteId, $texto, 10);

            if ($resposta['status'] !== 200) {
                $this->passo('Catálogo por "' . $texto . '": ' . $this->recusa($resposta) . '.', false);
                continue;
            }

            $achados = 0;

            foreach ((array) ($resposta['body']['results'] ?? []) as $p) {
                if (!is_array($p) || empty($p['id']) || isset($this->produtosParecidos[(string) $p['id']])) {
                    continue;
                }

                $match = $this->correspondenciaSemMinimo(['title' => $p['name'] ?? '', 'attributes' => $p['attributes'] ?? null, 'catalog_product_id' => (string) $p['id'], '_fonte' => 'parecido']);

                if ($match !== null) {
                    $this->produtosParecidos[(string) $p['id']] = $p + ['_match' => $match];
                    $achados++;
                }
            }

            $this->passo(sprintf('Catálogo por "%s": %d produto(s) compatível(is).', $texto, $achados), $achados > 0);

            if ($achados > 0 && count(array_filter($this->produtosParecidos, fn ($p) => $p['_match']['pontos'] >= self::CORRESPONDENCIA_MINIMA)) >= 3) {
                break;
            }
        }

        uasort($this->produtosParecidos, static fn ($a, $b) => $b['_match']['pontos'] <=> $a['_match']['pontos']);

        foreach (array_slice($this->produtosParecidos, 0, 3, true) as $id => $p) {
            if ($this->completo() || $p['_match']['pontos'] < self::CORRESPONDENCIA_MINIMA) {
                break;
            }

            $this->ofertasDoProduto((string) $id, 'parecido');
        }
    }

    /** Correspondencia ignorando a pontuacao minima (pra ordenar produtos do catalogo). */
    private function correspondenciaSemMinimo(array $c): ?array
    {
        $minimo = $this->minimo;
        $this->minimo = 0;
        $match = $this->correspondencia($c);
        $this->minimo = $minimo;

        return $match;
    }

    /**
     * Ultimo recurso pra sempre haver com o que comparar: aceita o produto
     * do catalogo mais parecido (pontuacao menor), com as ofertas dele ou,
     * sem elas, o proprio produto (link da pagina do catalogo).
     */
    private function garantirOpcao(): void
    {
        if ($this->candidatos !== [] || $this->produtosParecidos === []) {
            return;
        }

        $this->minimo = self::CORRESPONDENCIA_RESERVA;

        foreach (array_slice($this->produtosParecidos, 0, 3, true) as $id => $p) {
            if ($p['_match']['pontos'] < self::CORRESPONDENCIA_RESERVA) {
                break;
            }

            $antes = count($this->candidatos);
            $this->ofertasDoProduto((string) $id, 'parecido');

            if (count($this->candidatos) === $antes) {
                $produto = $this->produto((string) $id) ?? $p;
                $foto = $produto['pictures'][0] ?? $p['pictures'][0] ?? null;
                $faixa = $produto['buy_box_winner_price_range'] ?? null;
                $this->adicionar([
                    'id' => (string) $id,
                    'title' => $produto['name'] ?? $p['name'] ?? null,
                    // faixa de preco do vencedor, quando o catalogo informa
                    'price' => is_array($faixa) && is_numeric($faixa['min']['price'] ?? null) ? (float) $faixa['min']['price'] : null,
                    'attributes' => is_array($produto['attributes'] ?? null) ? $produto['attributes'] : (is_array($p['attributes'] ?? null) ? $p['attributes'] : null),
                    'catalog_product_id' => (string) $id,
                    'permalink' => 'https://www.mercadolivre.com.br/p/' . rawurlencode((string) $id),
                    'thumbnail' => is_array($foto) ? ($foto['secure_url'] ?? $foto['url'] ?? null) : null,
                    '_fonte' => 'parecido',
                ]);
            }

            if ($this->candidatos !== []) {
                break;
            }
        }

        $this->minimo = self::CORRESPONDENCIA_MINIMA;

        if ($this->candidatos !== []) {
            $this->passo('Nenhum concorrente idêntico: mostramos o produto mais parecido do catálogo para você ter uma base de comparação.', true);
        }
    }

    private function buscarPorCodigo(string $codigo): void
    {
        $codigo = preg_replace('/\D+/', '', $codigo) ?? '';

        if (strlen($codigo) < 8 || strlen($codigo) > 14) {
            $this->passo('Código de barras inválido: informe o EAN/GTIN com 8 a 14 dígitos.', false);

            return;
        }

        // O codigo informado passa a valer como o GTIN do produto.
        $this->referencia['gtins'] = array_values(array_unique(array_merge([$codigo], $this->referencia['gtins'])));
        $this->doCatalogo();

        if (!$this->completo()) {
            $this->buscarNoSite($codigo, null, 'GTIN/EAN ' . $codigo);
        }
    }

    private function buscarPorTexto(string $texto, ?string $categoriaId): void
    {
        $texto = $this->textoDeBusca($texto, 10);

        if ($texto !== '') {
            $this->buscarNoSite($texto, $categoriaId, '"' . $texto . '"');

            if (!$this->completo()) {
                $this->catalogoPorTexto(['title' => $texto]);
            }
        }
    }

    /**
     * Uma consulta a /sites/{site}/search. Os dados do concorrente vem do
     * proprio resultado da busca (sem consultar cada anuncio).
     */
    private function buscarNoSite(string $texto, ?string $categoriaId, string $rotulo): void
    {
        if ($this->buscaRecusada || self::recusado('busca_site')) {
            if (!$this->buscaRecusada) {
                $this->passo('Busca de anúncios (/sites/' . $this->siteId . '/search): recusada pelo Mercado Livre na última tentativa (HTTP 403) - não consultada de novo por algumas horas.', false);
            }

            $this->buscaRecusada = true;

            return;
        }

        $this->consultasBusca++;
        $resposta = $this->api->buscarNoSite($this->siteId, $texto, $categoriaId, self::LIMITE_BUSCA);

        if ($resposta['status'] !== 200) {
            if ($resposta['status'] === 403) {
                self::marcarRecusa('busca_site');
                $this->buscaRecusada = true;
            }

            $this->passo(sprintf(
                'Busca de anúncios por %s: %s (%s).',
                $rotulo,
                $this->recusa($resposta),
                MercadoLivreClient::classificarErro($resposta)
            ), false);

            return;
        }

        $resultados = array_values(array_filter((array) ($resposta['body']['results'] ?? []), 'is_array'));
        $n = 0;

        foreach ($resultados as $r) {
            $n += $this->adicionar([
                'id' => (string) ($r['id'] ?? ''),
                'seller_id' => (int) ($r['seller']['id'] ?? $r['seller_id'] ?? 0),
                '_vendedor_nome' => $r['seller']['nickname'] ?? null,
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
                'attributes' => is_array($r['attributes'] ?? null) ? $r['attributes'] : null,
                '_fonte' => 'busca',
            ]) ? 1 : 0;
        }

        $this->passo(sprintf('Busca de anúncios por %s: %d resultado(s), %d concorrente(s) válido(s).', $rotulo, count($resultados), $n), $n > 0);
    }

    /**
     * Produto do catalogo do meu anuncio e os produtos com o meu GTIN:
     * ofertas de cada um (/products/{id}/items) e o vencedor do
     * "Comprar agora" (buy_box_winner), quando o Mercado Livre informa.
     */
    private function doCatalogo(): void
    {
        $produtos = [];

        if ($this->referencia['catalogo'] !== '') {
            $produtos[] = $this->referencia['catalogo'];
        }

        if ($this->referencia['gtins'] !== []) {
            $r = $this->api->buscarProdutosPorCodigo($this->siteId, $this->referencia['gtins'][0], 3);

            if ($r['status'] === 200) {
                foreach ((array) ($r['body']['results'] ?? []) as $p) {
                    if (is_array($p) && !empty($p['id'])) {
                        $produtos[] = (string) $p['id'];
                        $this->produtosDoGtin[(string) $p['id']] = true;

                        // produto "pai": as ofertas ficam nos filhos (variacoes)
                        foreach (array_slice((array) ($p['children_ids'] ?? []), 0, 2) as $filho) {
                            $produtos[] = (string) $filho;
                            $this->produtosDoGtin[(string) $filho] = true;
                        }
                    }
                }

                $this->passo('Catálogo pelo GTIN/EAN ' . $this->referencia['gtins'][0] . ': ' . (count($produtos) > ($this->referencia['catalogo'] !== '' ? 1 : 0) ? 'produto encontrado.' : 'nenhum produto com esse código.'), true);
            } else {
                $this->passo('Catálogo pelo GTIN/EAN: ' . $this->recusa($r) . '.', false);
            }
        }

        foreach (array_slice(array_values(array_unique($produtos)), 0, 4) as $id) {
            if ($this->completo()) {
                break;
            }

            $this->ofertasDoProduto($id, 'ofertas');
        }
    }

    /** Ofertas de um produto do catalogo + o vencedor do "Comprar agora". */
    private function ofertasDoProduto(string $produtoId, string $fonte): void
    {
        if (isset($this->produtosConsultados[$produtoId])) {
            return;
        }

        $this->produtosConsultados[$produtoId] = true;
        $produto = $this->produto($produtoId);
        $nome = $produto !== null ? '"' . mb_substr((string) ($produto['name'] ?? $produtoId), 0, 60, 'UTF-8') . '"' : $produtoId;
        $n = 0;

        if (!self::recusado('produto_ofertas')) {
            $r = $this->api->itensDoProdutoCatalogo($produtoId, 20);

            if ($r['status'] === 200) {
                foreach ((array) ($r['body']['results'] ?? []) as $oferta) {
                    if (is_array($oferta)) {
                        $n += $this->adicionar($this->doProduto($oferta, $produtoId, $produto, $fonte)) ? 1 : 0;
                    }
                }

                $this->passo(sprintf('Ofertas do produto %s no catálogo: %d concorrente(s) válido(s).', $nome, $n), $n > 0);
            } elseif ($r['status'] === 403) {
                self::marcarRecusa('produto_ofertas');
                $this->passo('Ofertas do catálogo (/products/{id}/items): ' . $this->recusa($r) . ' - seguimos com o vencedor do "Comprar agora".', false);
            } elseif ($r['status'] !== 404) {
                $this->passo('Ofertas do produto ' . $nome . ': ' . $this->recusa($r) . '.', false);
            }
        }

        $vencedor = is_array($produto['buy_box_winner'] ?? null) ? $produto['buy_box_winner'] : null;

        if ($vencedor !== null && !empty($vencedor['item_id'])) {
            $n += $this->adicionar($this->doProduto($vencedor, $produtoId, $produto, $fonte === 'ofertas' ? 'catalogo' : $fonte)) ? 1 : 0;
        }

        // Produto "pai" (agrupa cores/tamanhos): as ofertas ficam nos filhos.
        if ($n === 0 && !$this->completo()) {
            $filhos = (array) ($produto['children_ids'] ?? []);

            foreach ((array) ($produto['pickers'] ?? []) as $picker) {
                foreach ((array) ($picker['products'] ?? []) as $opcao) {
                    $filhos[] = (string) ($opcao['product_id'] ?? '');
                }
            }

            foreach (array_slice(array_values(array_unique(array_filter($filhos, 'is_string'))), 0, 2) as $filho) {
                if ($filho !== '' && $filho !== $produtoId) {
                    if (isset($this->produtosDoGtin[$produtoId])) {
                        $this->produtosDoGtin[$filho] = true;
                    }

                    $this->ofertasDoProduto($filho, $fonte);
                }
            }
        }
    }

    /** price_to_win do MEU anuncio de catalogo: situacao, preco pra ganhar e vencedor. */
    private function disputaCatalogo(): void
    {
        $r = $this->api->precoParaGanhar($this->meuId, $this->siteId);

        if ($r['status'] !== 200 || !is_array($r['body'])) {
            $this->passo('Disputa do "Comprar agora" (price_to_win): ' . ($r['status'] === 404 ? 'seu anúncio não participa de uma página de catálogo.' : $this->recusa($r)), false);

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
            $pid = (string) ($b['catalog_product_id'] ?? $this->referencia['catalogo']);
            $this->adicionar($this->doProduto($vencedor + ['item_id' => $vencedorId], $pid, $pid !== '' ? $this->produto($pid) : null, 'disputa'));
        }

        $this->passo($texto . '.', in_array($status, ['winning', 'sharing_first_place'], true));

        $this->disputa = [
            'status' => $status,
            'preco' => isset($b['price_to_win']) && is_numeric($b['price_to_win']) ? (float) $b['price_to_win'] : null,
            'vencedor' => $vencedorId !== '' && $vencedorId !== $this->meuId && isset($vencedor['price']) && is_numeric($vencedor['price']) ? (float) $vencedor['price'] : null,
        ];

        foreach ((is_array($b['boosts'] ?? null) ? $b['boosts'] : []) as $boost) {
            if (!is_array($boost) || !in_array((string) ($boost['status'] ?? ''), ['opportunity', 'not_boosted'], true)) {
                continue;
            }

            $chave = self::chaveBoost((string) ($boost['id'] ?? ''), (string) ($boost['description'] ?? ''));

            if ($chave !== null) {
                $this->dicasDisputa[$chave] = self::BOOSTS[$chave];
            } elseif (($texto = trim((string) ($boost['description'] ?? $boost['id'] ?? ''))) !== '') {
                $this->dicasDisputa[mb_strtolower($texto)] = [$texto, 'fator indicado pelo Mercado Livre em que o vencedor está melhor que você.'];
            }
        }
    }

    private static function chaveBoost(string $id, string $descricao): ?string
    {
        $id = strtolower($id);

        if (isset(self::BOOSTS[$id])) {
            return $id;
        }

        $texto = mb_strtolower($descricao . ' ' . str_replace('_', ' ', $id));

        foreach (self::BOOSTS_POR_TEXTO as $trecho => $chave) {
            if (str_contains($texto, $trecho)) {
                return $chave;
            }
        }

        return null;
    }

    /** Um card so com o que falta para ganhar o "Comprar agora", em vez de um por fator. */
    private function cardDisputa(): ?array
    {
        if ($this->dicasDisputa === []) {
            return null;
        }

        $itens = [];

        foreach ($this->dicasDisputa as [$nome, $acao]) {
            $itens[] = $nome . ': ' . $acao;
        }

        $resumo = [];
        $rotulos = ['competing' => 'Hoje você está perdendo a disputa.', 'listed' => 'Hoje seu anúncio não está disputando.', 'sharing_first_place' => 'Hoje você divide o primeiro lugar.'];

        if (isset($rotulos[$this->disputa['status'] ?? ''])) {
            $resumo[] = $rotulos[$this->disputa['status']];
        }

        if (($this->disputa['vencedor'] ?? null) !== null) {
            $resumo[] = 'O vencedor vende a ' . self::moeda($this->disputa['vencedor']) . '.';
        }

        if (($this->disputa['preco'] ?? null) !== null) {
            $resumo[] = 'Preço para ganhar: ' . self::moeda($this->disputa['preco']) . '.';
        }

        $resumo[] = sprintf('O Mercado Livre (price_to_win) aponta %d fator(es) em que o vencedor está melhor. Comece pelo que for mais barato para você:', count($itens));

        return [
            'nivel' => 'alta',
            'titulo' => 'Como ganhar o "Comprar agora"',
            'detalhe' => implode(' ', $resumo),
            'itens' => $itens,
        ];
    }

    /** Referencias de precos do meu anuncio: preco sugerido e anuncios parecidos. */
    private function buscarPorReferencias(): void
    {
        $r = $this->api->referenciasDePreco($this->meuId);

        if ($r['status'] !== 200) {
            $this->passo('Referências de preços do seu anúncio: ' . ($r['status'] === 404
                ? 'o Mercado Livre não tem referência para ele (comum em anúncio pausado, em revisão ou recém-criado).'
                : $this->recusa($r) . ' (' . MercadoLivreClient::classificarErro($r) . ').'), false);

            return;
        }

        $b = is_array($r['body']) ? $r['body'] : [];
        $sugerido = $b['suggested_price']['amount'] ?? $b['suggested_price'] ?? null;
        $menor = $b['lowest_price']['amount'] ?? $b['lowest_price'] ?? null;

        if (is_numeric($sugerido)) {
            $this->precoSugerido = (float) $sugerido;
        }

        $anuncios = MercadoLivreClient::anunciosDasReferencias($b);
        $n = 0;

        foreach ($anuncios as $a) {
            $n += $this->adicionar($a + ['_fonte' => 'referencia']) ? 1 : 0;
        }

        $this->passo(sprintf(
            'Referências de preços do seu anúncio%s%s: %d anúncio(s) parecido(s), %d concorrente(s) válido(s).',
            is_numeric($sugerido) ? ' - preço sugerido ' . self::moeda((float) $sugerido) : '',
            is_numeric($menor) ? ', menor preço ' . self::moeda((float) $menor) : '',
            count($anuncios),
            $n
        ), $n > 0 || is_numeric($sugerido));
    }

    /** Links/codigos colados: cada anuncio consultado individualmente (/items/{id}). */
    private function buscarPorLinks(string $texto): void
    {
        $entradas = preg_split('/[\s,;]+/', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $vistos = 0;

        foreach ($entradas as $entrada) {
            if ($vistos >= self::MAX_CONCORRENTES) {
                break;
            }

            $alvo = self::interpretarEntrada($entrada);

            if ($alvo === null) {
                continue;
            }

            $vistos++;

            if ($alvo['item'] !== null) {
                $r = $this->api->buscarItem($alvo['item']);

                if ($r['status'] === 200 && !empty($r['body']['id'])) {
                    $ok = $this->adicionar($r['body'] + ['_fonte' => 'link', '_completo' => true]);
                    $this->passo("Anúncio {$alvo['item']}: " . ($ok ? 'lido.' : 'não entrou (é seu, repetido ou de outro produto).'), $ok);
                } else {
                    $this->passo("Anúncio {$alvo['item']}: " . $this->recusa($r) . ' (' . MercadoLivreClient::classificarErro($r) . ').', false);
                }

                continue;
            }

            if ($alvo['produto'] !== null) {
                $produto = $this->produto($alvo['produto']);
                $vencedor = is_array($produto['buy_box_winner'] ?? null) ? $produto['buy_box_winner'] : null;

                if ($vencedor !== null && !empty($vencedor['item_id'])) {
                    $ok = $this->adicionar($this->doProduto($vencedor, $alvo['produto'], $produto, 'link'));
                    $this->passo("Produto {$alvo['produto']}: vencedor do \"Comprar agora\" " . ($ok ? 'adicionado.' : 'não entrou.'), $ok);
                } else {
                    $this->passo("Produto {$alvo['produto']}: o Mercado Livre não informou o vendedor do \"Comprar agora\".", false);
                }
            }
        }

        if ($vistos === 0) {
            $this->passo('Nenhum link ou código de anúncio reconhecido.', false);
        }
    }

    private function produto(string $id): ?array
    {
        if (!array_key_exists($id, $this->produtos)) {
            $r = $this->api->produtoCatalogo($id);
            $this->produtos[$id] = $r['status'] === 200 && !empty($r['body']['id']) ? $r['body'] : null;
        }

        return $this->produtos[$id];
    }

    /** Anuncio vencedor de um produto do catalogo (dados do buy_box_winner + produto). */
    private function doProduto(array $r, string $produtoId, ?array $produto, string $fonte): array
    {
        $c = [
            'id' => (string) ($r['item_id'] ?? $r['id'] ?? ''),
            'seller_id' => (int) ($r['seller_id'] ?? 0),
            'price' => $r['price'] ?? null,
            'original_price' => $r['original_price'] ?? null,
            'listing_type_id' => $r['listing_type_id'] ?? null,
            'shipping' => $r['shipping'] ?? null,
            'condition' => $r['condition'] ?? null,
            'catalog_listing' => true,
            'catalog_product_id' => $produtoId !== '' ? $produtoId : null,
            '_fonte' => $fonte,
        ];

        if ($produto !== null) {
            $c['title'] = $produto['name'] ?? null;
            $c['attributes'] = is_array($produto['attributes'] ?? null) ? $produto['attributes'] : null;
            $foto = $produto['pictures'][0] ?? null;
            $c['thumbnail'] = is_array($foto) ? ($foto['secure_url'] ?? $foto['url'] ?? null) : null;
        }

        return $c;
    }

    // ------------------------------------------------------------------
    // Correspondencia e selecao
    // ------------------------------------------------------------------

    /** Identidade do meu produto: GTINs, marca, modelo, catalogo, palavras do titulo, atributos. */
    private function identidade(array $item): array
    {
        $atributos = $this->valoresAtributos($item['attributes'] ?? []);

        return [
            'gtins' => $this->codigos($item['attributes'] ?? []),
            'marca' => $atributos['BRAND'] ?? '',
            'modelo' => $atributos['MODEL'] ?? '',
            'marca_texto' => $this->valorOriginal($item['attributes'] ?? [], 'BRAND'),
            'modelo_texto' => $this->valorOriginal($item['attributes'] ?? [], 'MODEL'),
            'catalogo' => (string) ($item['catalog_product_id'] ?? ''),
            'condicao' => (string) ($item['condition'] ?? ''),
            'palavras' => self::palavras((string) ($item['title'] ?? '')),
            'atributos' => $atributos,
        ];
    }

    /**
     * Correspondencia de um candidato com o meu produto: pontos (0..100),
     * rotulo e motivo; null = incompativel (fica de fora).
     *
     * @return array{pontos:int, rotulo:string, motivo:string}|null
     */
    private function correspondencia(array $c): ?array
    {
        $ref = $this->referencia;
        $attrs = $this->valoresAtributos($c['attributes'] ?? []);
        $gtins = $this->codigos($c['attributes'] ?? []);

        if ($ref['gtins'] !== [] && array_intersect($ref['gtins'], $gtins) !== []) {
            return ['pontos' => 100, 'rotulo' => 'Mesmo produto', 'motivo' => 'mesmo GTIN/EAN'];
        }

        $catalogo = (string) ($c['catalog_product_id'] ?? '');

        if ($ref['catalogo'] !== '' && $catalogo === $ref['catalogo']) {
            return ['pontos' => 95, 'rotulo' => 'Mesmo produto', 'motivo' => 'mesmo produto do catálogo'];
        }

        if ($catalogo !== '' && isset($this->produtosDoGtin[$catalogo])) {
            return ['pontos' => 100, 'rotulo' => 'Mesmo produto', 'motivo' => 'produto do catálogo com o mesmo GTIN/EAN'];
        }

        if (in_array($c['_fonte'] ?? '', ['disputa'], true)) {
            return ['pontos' => 95, 'rotulo' => 'Mesmo produto', 'motivo' => 'disputa o mesmo "Comprar agora"'];
        }

        $marca = $attrs['BRAND'] ?? '';
        $modelo = $attrs['MODEL'] ?? '';
        $mesmaMarca = $ref['marca'] !== '' && $marca !== '' && self::mesmoValor($ref['marca'], $marca);
        $mesmoModelo = $ref['modelo'] !== '' && $modelo !== '' && self::mesmoValor($ref['modelo'], $modelo);

        // Marca ou modelo informados dos dois lados e diferentes: outro produto.
        if ($ref['marca'] !== '' && $marca !== '' && !$mesmaMarca) {
            return null;
        }

        if ($ref['modelo'] !== '' && $modelo !== '' && !$mesmoModelo) {
            return null;
        }

        $titulo = (string) ($c['title'] ?? '');
        $palavras = self::palavras($titulo);
        $semelhanca = $ref['palavras'] !== [] && $palavras !== []
            ? (self::semelhanca($ref['palavras'], $titulo) + self::semelhanca($palavras, implode(' ', $ref['palavras']))) / 2
            : 0.0;

        // Marca que aparece no titulo do concorrente conta como a marca dele.
        if (!$mesmaMarca && $marca === '' && $ref['marca'] !== '' && in_array(self::normalizar($ref['marca']), $palavras, true)) {
            $mesmaMarca = true;
        }

        // Atributos tecnicos em comum: iguais somam, diferentes tiram.
        $iguais = 0;
        $diferentes = 0;

        foreach ($ref['atributos'] as $id => $valor) {
            if (in_array($id, self::ATRIBUTOS_IDENTIDADE, true) || !isset($attrs[$id])) {
                continue;
            }

            self::mesmoValor($valor, $attrs[$id]) ? $iguais++ : $diferentes++;
        }

        $comparados = $iguais + $diferentes;
        $ajusteAtributos = $comparados > 0 ? (int) round(($iguais - $diferentes) / $comparados * 10) : 0;

        if ($mesmaMarca && $mesmoModelo) {
            return ['pontos' => min(90, 80 + max(0, $ajusteAtributos)), 'rotulo' => 'Equivalente', 'motivo' => 'mesma marca e modelo' . ($comparados > 0 ? ", {$iguais} de {$comparados} atributo(s) iguais" : '')];
        }

        $pontos = (int) round($semelhanca * 70) + ($mesmaMarca ? 15 : 0) + $ajusteAtributos;

        // Referencia de preco: o proprio Mercado Livre considerou parecido.
        if (($c['_fonte'] ?? '') === 'referencia') {
            $pontos = max($pontos, 55);
        }

        $pontos = max(0, min(79, $pontos));

        if ($pontos < $this->minimo) {
            return null;
        }

        $motivos = [];

        if ($mesmaMarca) {
            $motivos[] = 'mesma marca';
        }

        $motivos[] = sprintf('%d%% do título em comum', (int) round($semelhanca * 100));

        if ($comparados > 0) {
            $motivos[] = "{$iguais} de {$comparados} atributo(s) iguais";
        }

        if (($c['_fonte'] ?? '') === 'referencia') {
            $motivos[] = 'parecido segundo o Mercado Livre';
        }

        return ['pontos' => $pontos, 'rotulo' => $pontos >= 65 ? 'Muito parecido' : ($pontos >= self::CORRESPONDENCIA_MINIMA ? 'Similar' : 'O mais parecido encontrado'), 'motivo' => implode(', ', $motivos)];
    }

    /** Guarda um candidato valido (ou completa os dados de um ja guardado). */
    private function adicionar(array $c): bool
    {
        $id = strtoupper((string) ($c['id'] ?? ''));

        if (!preg_match('/^ML[A-Z]\d{6,15}$/', $id) || $id === $this->meuId) {
            return false;
        }

        $vendedor = (int) ($c['seller_id'] ?? 0);

        if ($vendedor > 0 && $vendedor === $this->meuVendedor) {
            return false;
        }

        $c = array_filter($c, static fn ($v) => $v !== null);
        $c['id'] = $id;

        if (isset($this->candidatos[$id])) {
            $this->candidatos[$id] += $c; // completa o que faltava

            return false;
        }

        $match = $this->correspondencia($c);

        if ($match === null) {
            return false;
        }

        // Condicao diferente (novo x usado): mesmo produto, mas outra oferta.
        $minha = (string) ($this->referencia['condicao'] ?? '');
        $dele = (string) ($c['condition'] ?? '');

        if ($minha !== '' && $dele !== '' && $minha !== $dele) {
            $match['pontos'] = max(0, $match['pontos'] - 20);
            $match['rotulo'] = 'Mesmo modelo, outra condição';
            $match['motivo'] .= ', mas ' . mb_strtolower(self::CONDICOES[$dele] ?? $dele, 'UTF-8');

            if ($match['pontos'] < $this->minimo) {
                return false;
            }
        }

        $c['_match'] = $match;

        // Um anuncio por vendedor: fica o de maior correspondencia (empate: o mais barato).
        if ($vendedor > 0) {
            foreach ($this->candidatos as $outroId => $outro) {
                if ((int) ($outro['seller_id'] ?? 0) !== $vendedor) {
                    continue;
                }

                if (self::melhorQue($c, $outro)) {
                    unset($this->candidatos[$outroId]);
                    break;
                }

                return false;
            }
        }

        $this->candidatos[$id] = $c;

        return true;
    }

    private static function melhorQue(array $a, array $b): bool
    {
        $pa = [$a['_match']['pontos'], -(float) ($a['price'] ?? PHP_INT_MAX)];
        $pb = [$b['_match']['pontos'], -(float) ($b['price'] ?? PHP_INT_MAX)];

        return $pa > $pb;
    }

    /** Ja ha 5 concorrentes de alta correspondencia (nao precisa de mais fontes). */
    private function completo(): bool
    {
        $fortes = array_filter($this->candidatos, static fn ($c) => $c['_match']['pontos'] >= 80);

        return count($fortes) >= self::MAX_CONCORRENTES;
    }

    /** Os ate 5 melhores: correspondencia, depois os que tem preco, depois o preco. */
    private function selecionados(): array
    {
        $lista = array_values($this->candidatos);
        usort($lista, static fn ($a, $b) => [
            -$a['_match']['pontos'],
            isset($a['price']) ? 0 : 1,
            (float) ($a['price'] ?? 0),
        ] <=> [
            -$b['_match']['pontos'],
            isset($b['price']) ? 0 : 1,
            (float) ($b['price'] ?? 0),
        ]);

        return array_slice($lista, 0, self::MAX_CONCORRENTES);
    }

    // ------------------------------------------------------------------
    // Resultado
    // ------------------------------------------------------------------

    private function montar(array $meu): array
    {
        $concorrentes = $this->selecionados();

        if ($concorrentes === []) {
            return [
                'ok' => false,
                'erro' => $this->buscaRecusada
                    ? 'O Mercado Livre não liberou a busca de anúncios para o aplicativo (HTTP 403), e as outras fontes oficiais não trouxeram concorrentes válidos para este anúncio. Veja os detalhes em "Como procuramos".'
                    : 'Não encontramos concorrentes válidos (mesmo produto ou muito parecido) para este anúncio. Tente outra pesquisa abaixo.',
                'passos' => $this->passos,
            ];
        }

        $obrigatorios = array_filter($concorrentes, static fn ($c) => !empty($c['attributes'])) !== []
            ? $this->atributosDaCategoria((string) ($meu['category_id'] ?? ''))
            : [];

        $fichaMinha = $this->ficha($meu + ['_completo' => true], true);
        $fichas = array_map(fn (array $c) => $this->ficha($c, false), $concorrentes);

        $atributos = $this->compararAtributos($fichaMinha, $fichas, $obrigatorios);
        $palavras = $this->compararTitulos($fichaMinha, $fichas);
        [$melhorias, $fortes] = $this->analisar($fichaMinha, $fichas, $atributos, $palavras);

        $meuPreco = $fichaMinha['preco'];

        if ($this->precoSugerido !== null && $meuPreco !== null && $meuPreco > $this->precoSugerido * 1.01) {
            array_unshift($melhorias, [
                'nivel' => 'alta',
                'titulo' => 'Preço acima do sugerido pelo Mercado Livre: ' . self::moeda($this->precoSugerido),
                'detalhe' => sprintf('Seu preço é %s (%d%% acima). A sugestão vem das Referências de preços do Mercado Livre.', self::moeda($meuPreco), (int) round(($meuPreco / $this->precoSugerido - 1) * 100)),
            ]);
        }

        if (($card = $this->cardDisputa()) !== null) {
            // o que ja aparece no card da disputa nao repete em outro card
            $repetidos = array_values(array_intersect_key(
                ['free_shipping' => 'Ofereça frete grátis', 'fulfillment' => 'Avalie enviar pelo Full', 'free_installments' => 'Considere o anúncio Premium'],
                $this->dicasDisputa
            ));
            $melhorias = array_values(array_filter($melhorias, static fn (array $m) => !in_array($m['titulo'], $repetidos, true)));

            array_unshift($melhorias, $card);
        }

        $avisos = [];

        if (count($fichas) < self::MAX_CONCORRENTES) {
            $avisos[] = sprintf('Encontramos %d concorrente(s) válido(s) - a lista não é completada com produtos diferentes.', count($fichas));
        }

        if (array_filter($fichas, static fn ($f) => $f['preco'] === null) !== []) {
            $avisos[] = 'A fonte de alguns concorrentes não informou todos os dados: o que não veio aparece como "n/d" e não entra nas contas.';
        }

        return [
            'ok' => true,
            'avisos' => $avisos,
            'passos' => $this->passos,
            'meu' => $this->fichaPublica($fichaMinha),
            'concorrentes' => array_map(fn (array $f) => $this->fichaPublica($f, $meuPreco), $fichas),
            'destaques' => $this->destaques($fichaMinha, $fichas),
            'linhas' => $this->linhas($fichaMinha, $fichas),
            'atributos' => $atributos,
            'palavras' => $palavras,
            'melhorias' => $melhorias,
            'fortes' => $fortes,
        ];
    }

    /**
     * Mais barato, mais caro, mais semelhante (indices em "concorrentes")
     * e a posicao do meu preco entre todos.
     */
    private function destaques(array $meu, array $fichas): array
    {
        $comPreco = array_filter($fichas, static fn ($f) => $f['preco'] !== null);
        $maisBarato = $maisCaro = null;

        if (count($comPreco) >= 2) {
            $precos = array_map(static fn ($f) => $f['preco'], $comPreco);
            $maisBarato = array_search(min($precos), $precos, true);
            $maisCaro = array_search(max($precos), $precos, true);
        } elseif (count($comPreco) === 1) {
            $maisBarato = array_key_first($comPreco);
        }

        $pontos = array_map(static fn ($f) => $f['correspondencia']['pontos'] ?? 0, $fichas);
        $maisSemelhante = $pontos !== [] ? array_search(max($pontos), $pontos, true) : null;

        $posicao = null;

        if ($meu['preco'] !== null && $comPreco !== []) {
            $todos = array_merge([$meu['preco']], array_map(static fn ($f) => $f['preco'], array_values($comPreco)));
            $abaixo = count(array_filter($todos, static fn ($p) => $p < $meu['preco']));
            $lugar = $abaixo + 1;
            $total = count($todos);
            $mediana = self::mediana(array_map(static fn ($f) => $f['preco'], array_values($comPreco)));

            $posicao = [
                'lugar' => $lugar,
                'total' => $total,
                'texto' => $lugar === 1
                    ? "Seu preço é o mais baixo entre {$total} anúncios."
                    : ($lugar === $total ? "Seu preço é o mais alto entre {$total} anúncios." : "Seu preço é o {$lugar}º mais baixo entre {$total} anúncios."),
                'diferenca_mediana' => $mediana > 0 ? round(($meu['preco'] / $mediana - 1) * 100, 1) : null,
            ];
        }

        return [
            'mais_barato' => $maisBarato,
            'mais_caro' => $maisCaro,
            'mais_semelhante' => $maisSemelhante,
            'posicao' => $posicao,
        ];
    }

    private function ficha(array $item, bool $meu): array
    {
        $shipping = is_array($item['shipping'] ?? null) ? $item['shipping'] : null;
        $preco = isset($item['price']) && is_numeric($item['price']) ? (float) $item['price'] : null;
        $original = isset($item['original_price']) && is_numeric($item['original_price']) ? (float) $item['original_price'] : null;
        $tipo = isset($item['listing_type_id']) ? (string) $item['listing_type_id'] : null;
        $logistica = $shipping !== null && isset($shipping['logistic_type']) ? (string) $shipping['logistic_type'] : null;
        $titulo = trim((string) ($item['title'] ?? ''));
        $id = (string) ($item['id'] ?? '');
        $completo = $meu || !empty($item['_completo']);

        $garantia = null;

        if ($completo) {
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

        if ($completo || array_key_exists('original_price', $item) || ($item['_fonte'] ?? '') === 'busca') {
            $promocao = $original !== null && $preco !== null && $original > $preco ? $original : ($preco !== null ? 0.0 : null);
        }

        $vendedorId = (int) ($item['seller_id'] ?? 0);
        $vendedor = (string) ($item['_vendedor_nome'] ?? '');

        return [
            'id' => $id,
            // Sem preco a fonte deixou o essencial de fora.
            'parcial' => !$meu && $preco === null,
            'titulo' => $titulo,
            'permalink' => (string) ($item['permalink'] ?? '') ?: self::linkDoAnuncio($id),
            'thumbnail' => (string) ($item['secure_thumbnail'] ?? $item['thumbnail'] ?? ''),
            'vendedor' => $meu ? '' : ($vendedor !== '' ? $vendedor : ($vendedorId > 0 ? 'Vendedor ' . $vendedorId : '')),
            'vendedor_id' => $vendedorId > 0 ? $vendedorId : null,
            'fonte' => $meu ? '' : (self::FONTES[$item['_fonte'] ?? ''] ?? ''),
            'correspondencia' => $item['_match'] ?? null,
            'preco' => $preco,
            // 0.0 = sem promocao; null = nao sabemos
            'preco_original' => $promocao,
            'tipo_label' => $tipo !== null ? (self::TIPOS[$tipo] ?? $tipo) : null,
            'premium' => $tipo !== null ? in_array($tipo, ['gold_pro', 'gold_premium'], true) : null,
            'frete_gratis' => $shipping !== null && array_key_exists('free_shipping', $shipping) ? (bool) $shipping['free_shipping'] : null,
            'logistica_label' => $logistica !== null ? (self::LOGISTICAS[$logistica] ?? $logistica) : null,
            'full' => $logistica !== null ? $logistica === 'fulfillment' : null,
            'fotos' => $completo && is_array($item['pictures'] ?? null) ? count($item['pictures']) : null,
            'video' => $completo ? !empty($item['video_id']) : null,
            'titulo_len' => $titulo !== '' ? mb_strlen($titulo, 'UTF-8') : null,
            'descricao_len' => $meu ? $this->tamanhoDescricao($id, $item) : null,
            'atributos' => is_array($item['attributes'] ?? null) && $item['attributes'] !== [] ? $this->fichaAtributos($item) : null,
            'variacoes' => $completo ? (is_array($item['variations'] ?? null) ? count($item['variations']) : 0) : null,
            'garantia' => $garantia,
            'condicao' => isset($item['condition']) ? (string) $item['condition'] : null,
            'catalogo' => array_key_exists('catalog_listing', $item) ? !empty($item['catalog_listing']) : null,
            'catalogo_id' => !empty($item['catalog_product_id']) ? (string) $item['catalog_product_id'] : null,
            'vendidos' => isset($item['sold_quantity']) && is_numeric($item['sold_quantity']) ? (int) $item['sold_quantity'] : null,
        ];
    }

    /** O que vai pro navegador sobre cada anuncio (cabecalho das colunas e lista). */
    private function fichaPublica(array $f, ?float $meuPreco = null): array
    {
        return [
            'id' => $f['id'],
            'titulo' => $f['titulo'] !== '' ? $f['titulo'] : $f['id'],
            'permalink' => $f['permalink'],
            'thumbnail' => $f['thumbnail'],
            'vendedor' => $f['vendedor'],
            'vendedor_id' => $f['vendedor_id'],
            'reputacao' => '',
            'preco' => $f['preco'],
            // % do preco do concorrente em relacao ao meu (negativo = mais barato)
            'diferenca' => $meuPreco !== null && $meuPreco > 0 && $f['preco'] !== null ? round(($f['preco'] / $meuPreco - 1) * 100, 1) : null,
            'condicao' => $f['condicao'] !== null ? (self::CONDICOES[$f['condicao']] ?? $f['condicao']) : null,
            'frete_gratis' => $f['frete_gratis'],
            'envio' => $f['logistica_label'],
            'correspondencia' => $f['correspondencia'],
            'fonte' => $f['fonte'],
            'catalogo_id' => $f['catalogo_id'],
            'parcial' => $f['parcial'],
            'patrocinado' => false,
        ];
    }

    // ------------------------------------------------------------------
    // Comparacoes
    // ------------------------------------------------------------------

    /**
     * Uma linha por criterio: texto e estado de cada celula - "sim"
     * (ponto positivo), "nao" (falta), "alerta" (concorrente mais barato),
     * "neutro" ou "nd" (a fonte nao informou). Criterio que nenhum
     * concorrente informou nao vira linha.
     */
    private function linhas(array $meu, array $outros): array
    {
        $todos = array_merge([$meu], $outros);
        $conhecidos = static fn (string $campo) => array_values(array_filter(array_map(static fn ($f) => $f[$campo], $outros), static fn ($v) => $v !== null));
        $mediana = self::mediana($conhecidos('preco'));

        $nd = ['texto' => 'n/d', 'estado' => 'nd'];
        $celula = static fn (string $texto, string $estado = 'neutro') => ['texto' => $texto, 'estado' => $estado];
        $coluna = static fn (string $campo, callable $montar) => array_map(static fn ($f) => $f[$campo] === null ? $nd : $montar($f[$campo], $f), $todos);
        $linhas = [];
        $add = static function (string $criterio, string $campo, callable $montar) use (&$linhas, $conhecidos, $coluna): void {
            if ($conhecidos($campo) !== []) {
                $linhas[] = ['criterio' => $criterio, 'celulas' => $coluna($campo, $montar)];
            }
        };

        $linhas[] = ['criterio' => 'Correspondência com o seu produto', 'celulas' => array_map(static function ($f) use ($celula) {
            if ($f['correspondencia'] === null) {
                return $celula('Seu produto');
            }

            $m = $f['correspondencia'];

            return $celula($m['rotulo'] . ' (' . $m['pontos'] . '%) - ' . $m['motivo'], $m['pontos'] >= 80 ? 'sim' : 'neutro');
        }, $todos)];

        $celulasPreco = [];

        foreach ($todos as $i => $f) {
            if ($f['preco'] === null) {
                $celulasPreco[] = $nd;
                continue;
            }

            $texto = self::moeda($f['preco']);

            if ($i === 0) {
                $celulasPreco[] = $celula($texto, $mediana > 0 && $f['preco'] > $mediana * 1.1 ? 'nao' : ($mediana > 0 && $f['preco'] <= $mediana ? 'sim' : 'neutro'));
                continue;
            }

            if ($meu['preco'] !== null && $meu['preco'] > 0) {
                $dif = ($f['preco'] - $meu['preco']) / $meu['preco'] * 100;
                $texto .= abs($dif) >= 0.5 ? sprintf(' (%s%s%%)', $dif > 0 ? '+' : '−', number_format(abs($dif), 0, ',', '.')) : ' (igual)';
            }

            $celulasPreco[] = $celula($texto, $meu['preco'] !== null && $f['preco'] < $meu['preco'] ? 'alerta' : 'neutro');
        }

        $linhas[] = ['criterio' => 'Preço', 'celulas' => $celulasPreco];

        $add('Promoção (preço "de/por")', 'preco_original', fn ($original, $f) => $original > 0
            ? $celula('De ' . self::moeda($original) . ' (−' . number_format((1 - $f['preco'] / $original) * 100, 0) . '%)', 'sim')
            : $celula('Sem promoção', 'nao'));
        $add('Condição', 'condicao', fn ($v) => $celula(self::CONDICOES[$v] ?? $v));
        $add('Frete grátis', 'frete_gratis', fn ($v) => $celula($v ? 'Sim' : 'Não', $v ? 'sim' : 'nao'));
        $add('Envio', 'logistica_label', fn ($label, $f) => $celula($label, $f['full'] ? 'sim' : 'neutro'));
        $add('Tipo de anúncio', 'tipo_label', fn ($label, $f) => $celula($label . ($f['premium'] ? ' (parcela sem juros)' : ''), $f['premium'] ? 'sim' : 'neutro'));
        $add('Catálogo', 'catalogo', fn ($v) => $celula($v ? 'Sim' : 'Não', $v ? 'sim' : 'neutro'));
        $add('Título (caracteres)', 'titulo_len', fn ($v) => $celula((string) $v, $v >= self::TITULO_BOM ? 'sim' : ($v < 40 ? 'nao' : 'neutro')));
        $add('Fotos', 'fotos', fn ($v) => $celula((string) $v, $v >= self::FOTOS_BOAS ? 'sim' : 'nao'));
        $add('Ficha técnica (atributos)', 'atributos', fn ($v) => $celula((string) count($v)));
        $add('Vendidos', 'vendidos', fn ($v) => $celula(number_format($v, 0, ',', '.')));
        $add('Garantia', 'garantia', fn ($v) => $v !== '' ? $celula($v, 'sim') : $celula('Não informada', 'nao'));

        return $linhas;
    }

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

    /** Tamanho da descricao: int, 0 = sem descricao, null = nao deu pra consultar. */
    /**
     * Tamanho da descricao do seu anuncio. 0 so quando da pra afirmar que
     * nao tem descricao; null quando nao da pra saber (ai o Hub nao
     * sugere "escreva uma descricao" a toa).
     *
     * - "plain_text" pode vir vazio com o texto em "text" (HTML);
     * - alguns anuncios (catalogo / user products) respondem 404 no
     *   /description e devolvem a descricao no /descriptions (lista);
     * - anuncio de catalogo sem descricao propria mostra a descricao do
     *   produto do catalogo pro comprador.
     */
    private function tamanhoDescricao(string $itemId, array $item = []): ?int
    {
        $resposta = $this->api->descricaoItem($itemId);

        if ($resposta['status'] === 200) {
            return self::tamanhoTexto($resposta['body']);
        }

        if ($resposta['status'] !== 404) {
            return null;
        }

        $lista = $this->api->consultar('/items/' . rawurlencode($itemId) . '/descriptions');

        if ($lista['status'] === 200 && is_array($lista['body'])) {
            $maior = 0;

            foreach ((array_is_list($lista['body']) ? $lista['body'] : [$lista['body']]) as $d) {
                if (is_array($d)) {
                    $maior = max($maior, self::tamanhoTexto($d));
                }
            }

            if ($maior > 0) {
                return $maior;
            }
        }

        if (!empty($item['catalog_listing']) || !empty($item['descriptions'])) {
            return null;
        }

        return 0;
    }

    private static function tamanhoTexto(array $descricao): int
    {
        foreach (['plain_text', 'text'] as $campo) {
            $texto = trim(html_entity_decode(strip_tags((string) ($descricao[$campo] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if ($texto !== '') {
                return mb_strlen($texto, 'UTF-8');
            }
        }

        return 0;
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

    /** Titulo sem pontuacao, com no maximo N palavras - busca muito longa nao acha nada. */
    private function textoDeBusca(string $titulo, int $maxPalavras): string
    {
        $palavras = preg_split('/[^\p{L}\p{N}]+/u', $titulo, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_slice($palavras, 0, $maxPalavras));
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

    // ------------------------------------------------------------------
    // Atributos e identidade
    // ------------------------------------------------------------------

    /** @return array<int, string> codigos de barras (GTIN/EAN/UPC) dos atributos */
    private function codigos(mixed $atributos): array
    {
        $codigos = [];

        foreach (is_array($atributos) ? $atributos : [] as $a) {
            if (!is_array($a) || !in_array($a['id'] ?? '', self::ATRIBUTOS_CODIGO, true)) {
                continue;
            }

            $valores = [(string) ($a['value_name'] ?? '')];

            foreach ((array) ($a['values'] ?? []) as $v) {
                if (is_array($v)) {
                    $valores[] = (string) ($v['name'] ?? '');
                }
            }

            foreach ($valores as $valor) {
                foreach (preg_split('/[^0-9]+/', $valor, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $codigo) {
                    if (strlen($codigo) >= 8 && strlen($codigo) <= 14) {
                        $codigos[] = ltrim($codigo, '0') !== '' ? str_pad(ltrim($codigo, '0'), 13, '0', STR_PAD_LEFT) : $codigo;
                    }
                }
            }
        }

        return array_values(array_unique($codigos));
    }

    /** @return array<string, string> ID do atributo => valor normalizado */
    private function valoresAtributos(mixed $atributos): array
    {
        $saida = [];

        foreach (is_array($atributos) ? $atributos : [] as $a) {
            $id = is_array($a) ? (string) ($a['id'] ?? '') : '';
            $valor = is_array($a) ? trim((string) ($a['value_name'] ?? '')) : '';

            if ($id !== '' && $valor !== '' && $valor !== '-1') {
                $saida[$id] = self::chaveValor($valor);

                if (!empty($a['name'])) {
                    $this->nomesAtributos[$id] ??= (string) $a['name'];
                }
            }
        }

        return $saida;
    }

    private function valorOriginal(mixed $atributos, string $id): string
    {
        foreach (is_array($atributos) ? $atributos : [] as $a) {
            if (is_array($a) && ($a['id'] ?? '') === $id) {
                $valor = trim((string) ($a['value_name'] ?? ''));

                return $valor !== '-1' ? $valor : '';
            }
        }

        return '';
    }

    private static function chaveValor(string $valor): string
    {
        return implode(' ', preg_split('/[^a-z0-9]+/', self::normalizar($valor), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /** Valores iguais (ou um contido no outro, ex.: "x1" e "x1 tws"). */
    private static function mesmoValor(string $a, string $b): bool
    {
        $a = self::chaveValor($a);
        $b = self::chaveValor($b);

        if ($a === '' || $b === '') {
            return false;
        }

        return $a === $b || str_replace(' ', '', $a) === str_replace(' ', '', $b);
    }

    // ------------------------------------------------------------------
    // Cache do resultado
    // ------------------------------------------------------------------

    private function arquivoCache(string $chave): string
    {
        $pasta = $this->pastaCache ?? rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . self::PASTA_CACHE;

        if (!is_dir($pasta)) {
            @mkdir($pasta, 0700, true);
        }

        return $pasta . DIRECTORY_SEPARATOR . $chave . '.json';
    }

    private function lerCache(string $chave): ?array
    {
        $arquivo = $this->arquivoCache($chave);

        if (!is_file($arquivo) || filemtime($arquivo) < time() - self::CACHE_TTL) {
            return null;
        }

        $dados = json_decode((string) @file_get_contents($arquivo), true);

        return is_array($dados) && !empty($dados['ok']) ? $dados : null;
    }

    private function gravarCache(string $chave, array $resultado): void
    {
        @file_put_contents($this->arquivoCache($chave), json_encode($resultado, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
}
