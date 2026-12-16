<?php

declare(strict_types=1);

namespace Hub\Core;

/**
 * "Anunciar a partir de um produto": encontra o produto no catalogo
 * oficial do Mercado Livre e monta um anuncio novo de catalogo na conta
 * do vendedor (POST /items com catalog_product_id + catalog_listing).
 *
 * Fotos, titulo e ficha tecnica vem do proprio catalogo do Mercado Livre
 * - nada e copiado do anuncio de outro vendedor (isso o Mercado Livre
 * bloqueia e viola a politica de propriedade intelectual). O vendedor
 * so define o que e dele: preco, estoque, prazo de preparo, frete,
 * garantia, SKU etc.
 *
 * So usa endpoints oficiais: /products/search, /products/{id},
 * /sites/{site}/domain_discovery/search, /categories/{id},
 * /sites/{site}/listing_prices, /items/validate e /items.
 */
final class AnuncioCatalogo
{
    public const TIPOS = [
        'gold_special' => 'Clássico',
        'gold_pro' => 'Premium',
    ];

    public const CONDICOES = [
        'new' => 'Novo',
        'used' => 'Usado',
        'refurbished' => 'Recondicionado',
    ];

    /** value_id oficiais do WARRANTY_TYPE no MLB. */
    public const GARANTIAS = [
        'vendedor' => ['Garantia do vendedor', '2230280'],
        'fabrica' => ['Garantia de fábrica', '2230279'],
        'nenhuma' => ['Sem garantia', '6150835'],
    ];

    public const PRAZO_MAXIMO = 45;
    public const ESTOQUE_MAXIMO = 99999;
    private const LIMITE_BUSCA = 12;

    public function __construct(private readonly MercadoLivreClient $api, private readonly string $siteId = 'MLB')
    {
    }

    /**
     * Le o que foi digitado (nome, codigo de barras, link de produto do
     * catalogo ou link de anuncio) e procura produtos no catalogo.
     *
     * $nomeAlternativo: titulo ja conhecido do anuncio (ex.: o card do
     * concorrente), usado quando o link nao pode ser lido.
     *
     * @return array{produtos: array<int, array>, termo: string, aviso: ?string, ir_para: ?string, erro: ?string}
     */
    public function buscar(string $entrada, string $nomeAlternativo = ''): array
    {
        $entrada = trim($entrada);
        $resultado = ['produtos' => [], 'termo' => $entrada, 'aviso' => null, 'ir_para' => null, 'erro' => null];

        if ($entrada === '') {
            return $resultado;
        }

        $codigos = ComparadorConcorrentes::interpretarEntrada($entrada);

        // Link de produto do catalogo (/p/MLB...) ou codigo de produto: abre direto.
        if ($codigos !== null && $codigos['produto'] !== null) {
            $resultado['ir_para'] = $codigos['produto'];

            return $resultado;
        }

        $digitos = preg_replace('/[\s.-]/', '', $entrada) ?? '';

        if ($codigos === null && preg_match('/^\d{8,14}$/', $digitos)) {
            $resposta = $this->api->buscarProdutosPorCodigo($this->siteId, $digitos, self::LIMITE_BUSCA);
            $resultado['termo'] = $digitos;

            return $this->resultadoDaBusca($resultado, $resposta, 'Nenhum produto do catálogo com o código de barras ' . $digitos . '.');
        }

        $texto = $entrada;

        // Link ou codigo de anuncio de outro vendedor: o Mercado Livre so
        // libera ler o anuncio quando ele e publico pra este aplicativo.
        // Se liberar e ele estiver no catalogo, abre o mesmo produto; se
        // nao, procura pelo nome que vem no proprio link.
        if ($codigos !== null && $codigos['item'] !== null) {
            $item = $this->api->buscarItem($codigos['item']);

            if ($item['status'] === 200 && !empty($item['body']['catalog_product_id'])) {
                $resultado['ir_para'] = (string) $item['body']['catalog_product_id'];

                return $resultado;
            }

            // Codigo solto (sem link) pode ser de produto do catalogo:
            // MLB123... vale tanto pra anuncio quanto pra produto.
            if ($item['status'] !== 200 && preg_match('/^ML[A-Z]-?\d+$/i', $entrada)) {
                $produto = $this->api->produtoCatalogo($codigos['item']);

                if ($produto['status'] === 200 && !empty($produto['body']['id'])) {
                    $resultado['ir_para'] = (string) $produto['body']['id'];

                    return $resultado;
                }
            }

            $titulo = $item['status'] === 200 ? (string) ($item['body']['title'] ?? '') : (ComparadorConcorrentes::tituloDoLink($entrada) ?? '');
            $titulo = $titulo !== '' ? $titulo : trim($nomeAlternativo);

            if ($titulo === '') {
                $resultado['erro'] = 'O Mercado Livre não libera ler esse anúncio por este aplicativo e o link não traz o nome do produto. Digite o nome, a marca/modelo ou o código de barras.';

                return $resultado;
            }

            $texto = $titulo;
            $resultado['aviso'] = 'Procurando no catálogo pelo nome do anúncio: "' . $titulo . '". Escolha o mesmo produto abaixo.';
        }

        $resultado['termo'] = $texto;
        $resposta = $this->api->buscarProdutosCatalogo($this->siteId, mb_substr($texto, 0, 120, 'UTF-8'), self::LIMITE_BUSCA);

        return $this->resultadoDaBusca($resultado, $resposta, 'Nenhum produto do catálogo encontrado para "' . $texto . '". Tente marca + modelo ou o código de barras.');
    }

    /**
     * Produto do catalogo pronto pra tela de anunciar.
     *
     * @return array{ok: bool, erro?: string, produto?: array}
     */
    public function produto(string $produtoId): array
    {
        if (!preg_match('/^ML[A-Z]\d{4,}$/', $produtoId)) {
            return ['ok' => false, 'erro' => 'Código de produto inválido.'];
        }

        $resposta = $this->api->produtoCatalogo($produtoId);

        if ($resposta['status'] !== 200 || !is_array($resposta['body']) || empty($resposta['body']['id'])) {
            return ['ok' => false, 'erro' => 'Não foi possível abrir o produto ' . $produtoId . ' no catálogo: ' . MercadoLivreClient::mensagemErro($resposta)];
        }

        $produto = $this->resumoProduto($resposta['body'], true);
        $produto['categoria'] = $this->categoriaDoProduto($resposta['body'], $produto['nome'], $produto['dominio']);

        return ['ok' => true, 'produto' => $produto];
    }

    /** Nome/caminho de uma categoria (pra confirmar a que o vendedor digitou). */
    public function nomeCategoria(string $categoriaId): ?string
    {
        $resposta = $this->api->categoria($categoriaId);

        if ($resposta['status'] !== 200 || empty($resposta['body']['name'])) {
            return null;
        }

        $caminho = array_map(static fn ($c) => (string) ($c['name'] ?? ''), $resposta['body']['path_from_root'] ?? []);

        return $caminho !== [] ? implode(' › ', array_filter($caminho)) : (string) $resposta['body']['name'];
    }

    /**
     * Tarifa de venda oficial do Mercado Livre pra um preco/categoria
     * (GET /sites/{site}/listing_prices).
     *
     * @return array{ok: bool, erro?: string, tarifas?: array<string, array{tarifa: float, percentual: ?float, fixa: ?float}>}
     */
    public function tarifas(float $preco, string $categoriaId): array
    {
        $resposta = $this->api->consultar('/sites/' . rawurlencode($this->siteId) . '/listing_prices?' . http_build_query([
            'price' => number_format($preco, 2, '.', ''),
            'category_id' => $categoriaId,
            'currency_id' => 'BRL',
        ]));

        if ($resposta['status'] !== 200 || !is_array($resposta['body'])) {
            return ['ok' => false, 'erro' => 'Tarifa indisponível: ' . MercadoLivreClient::mensagemErro($resposta)];
        }

        $lista = array_is_list($resposta['body']) ? $resposta['body'] : [$resposta['body']];
        $tarifas = [];

        foreach ($lista as $linha) {
            $tipo = (string) ($linha['listing_type_id'] ?? '');

            if (!isset(self::TIPOS[$tipo]) || !isset($linha['sale_fee_amount'])) {
                continue;
            }

            $detalhes = is_array($linha['sale_fee_details'] ?? null) ? $linha['sale_fee_details'] : [];
            $tarifas[$tipo] = [
                'tarifa' => round((float) $linha['sale_fee_amount'], 2),
                'percentual' => isset($detalhes['percentage_fee']) ? (float) $detalhes['percentage_fee'] : null,
                'fixa' => isset($detalhes['fixed_fee']) ? (float) $detalhes['fixed_fee'] : null,
            ];
        }

        return $tarifas !== [] ? ['ok' => true, 'tarifas' => $tarifas] : ['ok' => false, 'erro' => 'Tarifa indisponível para esta categoria.'];
    }

    /**
     * Le e confere o formulario.
     *
     * @return array{dados: array, erros: array<string, string>}
     */
    public static function lerFormulario(array $entrada): array
    {
        $erros = [];
        $texto = static fn (string $campo, int $max): string => mb_substr(trim((string) ($entrada[$campo] ?? '')), 0, $max, 'UTF-8');

        $preco = self::lerPreco($texto('preco', 20));
        $custo = $texto('custo', 20) === '' ? null : self::lerPreco($texto('custo', 20));
        $estoque = filter_var($entrada['estoque'] ?? '', FILTER_VALIDATE_INT);
        $prazo = $texto('prazo', 3) === '' ? 0 : filter_var($entrada['prazo'], FILTER_VALIDATE_INT);
        $tempoGarantia = $texto('garantia_tempo', 4) === '' ? 0 : filter_var($entrada['garantia_tempo'], FILTER_VALIDATE_INT);

        $dados = [
            'categoria_id' => strtoupper($texto('categoria_id', 20)),
            'preco' => $preco ?: null,
            'custo' => $custo ?: null,
            'estoque' => $estoque === false ? null : $estoque,
            'condicao' => $texto('condicao', 20),
            'tipo' => $texto('tipo', 20),
            'prazo' => $prazo === false ? null : $prazo,
            'frete_gratis' => !empty($entrada['frete_gratis']),
            'garantia' => $texto('garantia', 20),
            'garantia_tempo' => $tempoGarantia === false ? null : $tempoGarantia,
            'garantia_unidade' => $texto('garantia_unidade', 10) === 'meses' ? 'meses' : 'dias',
            'sku' => $texto('sku', 60),
            'descricao' => mb_substr(trim(str_replace("\r\n", "\n", (string) ($entrada['descricao'] ?? ''))), 0, 50000, 'UTF-8'),
        ];

        if (!preg_match('/^ML[A-Z]\d{3,}$/', $dados['categoria_id'])) {
            $erros['categoria_id'] = 'Informe a categoria (ex.: MLB1234).';
        }

        if ($dados['preco'] === null) {
            $erros['preco'] = 'Informe um preço válido (ex.: 129,90).';
        }

        if ($custo === false) {
            $erros['custo'] = 'Custo inválido (ex.: 80,00) - ou deixe em branco.';
        }

        if ($dados['estoque'] === null || $dados['estoque'] < 1 || $dados['estoque'] > self::ESTOQUE_MAXIMO) {
            $erros['estoque'] = 'Estoque entre 1 e ' . self::ESTOQUE_MAXIMO . '.';
        }

        if (!isset(self::CONDICOES[$dados['condicao']])) {
            $erros['condicao'] = 'Escolha a condição.';
        }

        if (!isset(self::TIPOS[$dados['tipo']])) {
            $erros['tipo'] = 'Escolha o tipo de anúncio.';
        }

        if ($dados['prazo'] === null || $dados['prazo'] < 0 || $dados['prazo'] > self::PRAZO_MAXIMO) {
            $erros['prazo'] = 'Prazo de preparo entre 0 e ' . self::PRAZO_MAXIMO . ' dias.';
        }

        if (!isset(self::GARANTIAS[$dados['garantia']])) {
            $erros['garantia'] = 'Escolha a garantia.';
        } elseif ($dados['garantia'] !== 'nenhuma' && ($dados['garantia_tempo'] === null || $dados['garantia_tempo'] < 1 || $dados['garantia_tempo'] > 9999)) {
            $erros['garantia_tempo'] = 'Informe o tempo de garantia.';
        }

        return ['dados' => $dados, 'erros' => $erros];
    }

    /**
     * Corpo do POST /items. Com $nomeDaFamilia o nome vai em
     * "family_name" (modelo "User Products" exigido em algumas
     * categorias) em vez de "title".
     */
    public static function montarItem(array $produto, array $dados, bool $nomeDaFamilia = false): array
    {
        [$garantiaNome, $garantiaId] = self::GARANTIAS[$dados['garantia']];
        $termos = [['id' => 'WARRANTY_TYPE', 'value_id' => $garantiaId, 'value_name' => $garantiaNome]];

        if ($dados['garantia'] !== 'nenhuma') {
            $termos[] = ['id' => 'WARRANTY_TIME', 'value_name' => $dados['garantia_tempo'] . ' ' . $dados['garantia_unidade']];
        }

        if ($dados['prazo'] > 0) {
            $termos[] = ['id' => 'MANUFACTURING_TIME', 'value_name' => $dados['prazo'] . ' dias'];
        }

        $item = [
            'site_id' => substr((string) $produto['id'], 0, 3),
            'category_id' => $dados['categoria_id'],
            'price' => $dados['preco'],
            'currency_id' => 'BRL',
            'available_quantity' => $dados['estoque'],
            'buying_mode' => 'buy_it_now',
            'listing_type_id' => $dados['tipo'],
            'condition' => $dados['condicao'],
            'catalog_product_id' => (string) $produto['id'],
            'catalog_listing' => true,
            'sale_terms' => $termos,
            'shipping' => ['mode' => 'me2', 'local_pick_up' => false, 'free_shipping' => (bool) $dados['frete_gratis']],
        ];

        $nome = mb_substr((string) $produto['nome'], 0, 60, 'UTF-8');
        $item[$nomeDaFamilia ? 'family_name' : 'title'] = $nome;

        if ($dados['sku'] !== '') {
            $item['attributes'] = [['id' => 'SELLER_SKU', 'value_name' => $dados['sku']]];
        }

        return $item;
    }

    /** O Mercado Livre pediu family_name no lugar de title? */
    public static function pedeNomeDaFamilia(array $resposta): bool
    {
        return str_contains(strtolower(json_encode($resposta['body'] ?? [], JSON_UNESCAPED_UNICODE) ?: ''), 'family_name');
    }

    /**
     * Problemas devolvidos pelo /items/validate ou /items, um por linha
     * (erros primeiro, avisos depois).
     *
     * @return array{erros: array<int, string>, avisos: array<int, string>}
     */
    public static function problemas(array $resposta): array
    {
        $erros = [];
        $avisos = [];

        foreach (self::causas($resposta) as $causa) {
            $codigo = (string) ($causa['code'] ?? $causa['cause_id'] ?? '');

            // Aviso que nao impede a publicacao e so confunde: a conta nao
            // usa o Mercado Envios 1 (o Hub publica em me2).
            if ($codigo === 'shipping.lost_me1_by_user') {
                continue;
            }

            $texto = trim((string) ($causa['message'] ?? ''));
            $texto = $texto !== '' ? $texto : ($codigo !== '' ? 'Código ' . $codigo : json_encode($causa, JSON_UNESCAPED_UNICODE));
            $referencias = is_array($causa['references'] ?? null) ? implode(', ', array_map('strval', $causa['references'])) : '';
            $linha = self::traduzir($codigo, $texto)
                . ($codigo !== '' && !str_contains($texto, $codigo) ? ' [' . $codigo . ']' : '')
                . ($referencias !== '' ? ' (campo: ' . $referencias . ')' : '');

            if (($causa['type'] ?? 'error') === 'warning') {
                $avisos[] = $linha;
            } else {
                $erros[] = $linha;
            }
        }

        if ($erros === [] && $resposta['status'] >= 400) {
            $corpo = is_array($resposta['body'] ?? null) ? $resposta['body'] : [];
            $partes = [];

            foreach (['message', 'error'] as $campo) {
                if (is_string($corpo[$campo] ?? null) && trim($corpo[$campo]) !== '' && !in_array(trim($corpo[$campo]), $partes, true)) {
                    $partes[] = trim($corpo[$campo]);
                }
            }

            $erros[] = ($partes !== [] ? mb_substr(implode(' - ', $partes), 0, 600, 'UTF-8') : 'Erro inesperado na API do Mercado Livre.')
                . ' (HTTP ' . (int) $resposta['status'] . ') - o Mercado Livre não disse o motivo; veja a resposta completa abaixo.';
        }

        $bruto = json_encode($resposta['body'] ?? null, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '';

        return [
            'erros' => array_values(array_unique($erros)),
            'avisos' => array_values(array_unique($avisos)),
            'bruto' => mb_substr($bruto, 0, 6000, 'UTF-8'),
        ];
    }

    /**
     * Erro 400 sem nenhum motivo claro (so avisos, ou causas vazias)?
     * Nesse caso vale conferir de novo sem as partes dispensaveis.
     */
    public static function semMotivoClaro(array $resposta): bool
    {
        if ($resposta['status'] < 400 || $resposta['status'] >= 500) {
            return false;
        }

        foreach (self::causas($resposta) as $causa) {
            if (($causa['type'] ?? 'error') !== 'warning' && trim((string) ($causa['message'] ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }

    /** @return array<int, array> */
    private static function causas(array $resposta): array
    {
        $causas = $resposta['body']['cause'] ?? [];

        return is_array($causas) ? array_values(array_filter($causas, 'is_array')) : [];
    }

    /** Explicacao em portugues pros erros mais comuns de publicacao. */
    private static function traduzir(string $codigo, string $texto): string
    {
        $dicas = [
            'item.attributes.missing_required' => 'Falta um atributo obrigatório da categoria',
            'item.attributes.missing_conditional_required' => 'Falta um atributo obrigatório da categoria',
            'item.listing_type_id.invalid' => 'Tipo de anúncio não permitido para esta conta/categoria - troque Clássico/Premium',
            'item.listing_type_id.unavailable' => 'Tipo de anúncio indisponível para esta conta - troque Clássico/Premium',
            'item.price.invalid' => 'Preço fora do permitido para esta categoria',
            'item.category_id.invalid' => 'Categoria inválida para este produto - escolha outra sugestão',
            'item.catalog_product_id.invalid' => 'Este produto do catálogo não aceita anúncios agora',
            'item.catalog_listing.not_eligible' => 'Este produto não pode receber anúncio de catálogo',
            'seller.unable_to_list' => 'A conta não pode publicar agora (verifique pendências na conta do Mercado Livre)',
            'shipping.mode.invalid' => 'Forma de envio não aceita para esta conta',
        ];

        foreach ($dicas as $prefixo => $dica) {
            if ($codigo !== '' && str_starts_with($codigo, $prefixo)) {
                return $dica . ': ' . $texto;
            }
        }

        return $texto;
    }

    // ------------------------------------------------------------------

    private function resultadoDaBusca(array $resultado, array $resposta, string $semResultado): array
    {
        if ($resposta['status'] !== 200) {
            $resultado['erro'] = 'O catálogo do Mercado Livre não respondeu: ' . MercadoLivreClient::mensagemErro($resposta);

            return $resultado;
        }

        foreach (($resposta['body']['results'] ?? []) as $produto) {
            if (is_array($produto) && !empty($produto['id'])) {
                $resultado['produtos'][] = $this->resumoProduto($produto, false);
            }
        }

        if ($resultado['produtos'] === []) {
            $resultado['erro'] = $semResultado;
        }

        return $resultado;
    }

    private function resumoProduto(array $p, bool $completo): array
    {
        $atributos = [];
        $valores = [];

        foreach (($p['attributes'] ?? []) as $a) {
            if (!is_array($a) || empty($a['id'])) {
                continue;
            }

            $valor = trim((string) ($a['value_name'] ?? ''));

            if ($valor === '' && is_array($a['values'] ?? null)) {
                $valor = trim((string) ($a['values'][0]['name'] ?? ''));
            }

            if ($valor === '') {
                continue;
            }

            $valores[(string) $a['id']] = $valor;
            $atributos[] = ['nome' => (string) ($a['name'] ?? $a['id']), 'valor' => $valor];
        }

        $fotos = [];

        foreach (($p['pictures'] ?? []) as $foto) {
            $url = (string) ($foto['secure_url'] ?? $foto['url'] ?? '');

            if ($url !== '') {
                $fotos[] = preg_replace('#^http://#', 'https://', $url);
            }
        }

        $filhos = array_values(array_filter(array_map('strval', is_array($p['children_ids'] ?? null) ? $p['children_ids'] : [])));
        $resumo = [
            'id' => (string) $p['id'],
            'nome' => (string) ($p['name'] ?? $p['id']),
            'status' => (string) ($p['status'] ?? 'active'),
            'dominio' => (string) ($p['domain_id'] ?? ''),
            'marca' => $valores['BRAND'] ?? null,
            'modelo' => $valores['MODEL'] ?? null,
            'gtin' => $valores['GTIN'] ?? null,
            'fotos' => $completo ? array_slice($fotos, 0, 10) : array_slice($fotos, 0, 1),
            'atributos' => $completo ? array_slice($atributos, 0, 40) : [],
            'pai' => $filhos !== [],
            'filhos' => $filhos,
            'link' => (string) ($p['permalink'] ?? ('https://www.mercadolivre.com.br/p/' . $p['id'])),
            'medidas' => self::medidasDosAtributos($valores),
        ];

        if (!$completo) {
            return $resumo;
        }

        $resumo['variacoes'] = [];

        foreach (($p['pickers'] ?? []) as $picker) {
            $opcoes = [];

            foreach (($picker['products'] ?? []) as $opcao) {
                if (!empty($opcao['product_id'])) {
                    $opcoes[] = [
                        'id' => (string) $opcao['product_id'],
                        'nome' => (string) ($opcao['picker_label'] ?? $opcao['product_id']),
                        'atual' => (string) $opcao['product_id'] === $resumo['id'],
                    ];
                }
            }

            if ($opcoes !== []) {
                $resumo['variacoes'][] = ['nome' => (string) ($picker['picker_name'] ?? 'Variação'), 'opcoes' => $opcoes];
            }
        }

        $destaques = [];

        foreach (($p['main_features'] ?? []) as $f) {
            if (!empty($f['text'])) {
                $destaques[] = (string) $f['text'];
            }
        }

        $resumo['destaques'] = array_slice($destaques, 0, 8);
        $resumo['descricao'] = trim((string) ($p['short_description']['content'] ?? ''));

        $vencedor = is_array($p['buy_box_winner'] ?? null) ? $p['buy_box_winner'] : null;
        $resumo['preco_vencedor'] = $vencedor !== null && isset($vencedor['price']) ? (float) $vencedor['price'] : null;

        return $resumo;
    }

    /** @return array{id: ?string, nome: ?string, sugestoes: array<int, array{id: string, nome: string}>} */
    private function categoriaDoProduto(array $produto, string $nome, string $dominio): array
    {
        $categoria = ['id' => null, 'nome' => null, 'sugestoes' => []];

        if (!empty($produto['category_id'])) {
            $categoria['id'] = (string) $produto['category_id'];
        }

        $resposta = $this->api->preverCategoria($this->siteId, mb_substr($nome, 0, 120, 'UTF-8'));

        if ($resposta['status'] === 200 && is_array($resposta['body'])) {
            foreach ($resposta['body'] as $s) {
                if (!is_array($s) || empty($s['category_id'])) {
                    continue;
                }

                $sugestao = ['id' => (string) $s['category_id'], 'nome' => (string) ($s['category_name'] ?? $s['category_id'])];
                $categoria['sugestoes'][] = $sugestao;

                // Prefere a sugestao do mesmo dominio do produto.
                if ($categoria['id'] === null && $dominio !== '' && ($s['domain_id'] ?? '') === $dominio) {
                    $categoria['id'] = $sugestao['id'];
                }
            }
        }

        $categoria['id'] ??= $categoria['sugestoes'][0]['id'] ?? null;

        foreach ($categoria['sugestoes'] as $s) {
            if ($s['id'] === $categoria['id']) {
                $categoria['nome'] = $s['nome'];
            }
        }

        if ($categoria['id'] !== null && $categoria['nome'] === null) {
            $categoria['nome'] = $this->nomeCategoria($categoria['id']);
        }

        return $categoria;
    }

    /** Campo de corpo invalido (body.invalid_fields)? */
    public static function camposInvalidos(array $resposta): bool
    {
        return str_contains(strtolower(json_encode($resposta['body'] ?? [], JSON_UNESCAPED_UNICODE) ?: ''), 'invalid_fields');
    }

    /**
     * Medidas do pacote (cm e g) que o catalogo informa
     * (PACKAGE_HEIGHT/WIDTH/LENGTH/WEIGHT).
     *
     * @param array<string, string> $valores
     * @return array{0: int, 1: int, 2: int, 3: int}|null
     */
    public static function medidasDosAtributos(array $valores): ?array
    {
        $medidas = [];

        foreach (['PACKAGE_HEIGHT', 'PACKAGE_WIDTH', 'PACKAGE_LENGTH'] as $id) {
            $medidas[] = self::converter($valores[$id] ?? '', ['mm' => 0.1, 'cm' => 1, 'm' => 100], 'cm');
        }

        $medidas[] = self::converter($valores['PACKAGE_WEIGHT'] ?? '', ['mg' => 0.001, 'g' => 1, 'kg' => 1000], 'g');

        return in_array(null, $medidas, true) ? null : array_map(static fn ($v) => max(1, (int) ceil($v)), $medidas);
    }

    /**
     * Medidas padrao do pacote da categoria
     * (/categories/{id}/shipping_preferences).
     *
     * @return array{0: int, 1: int, 2: int, 3: int}|null
     */
    public function medidasDaCategoria(string $categoriaId): ?array
    {
        $resposta = $this->api->preferenciasEnvioCategoria($categoriaId);
        $d = $resposta['status'] === 200 && is_array($resposta['body']['dimensions'] ?? null) ? $resposta['body']['dimensions'] : null;

        if ($d === null) {
            return null;
        }

        $medidas = [$d['height'] ?? null, $d['width'] ?? null, $d['length'] ?? null, $d['weight'] ?? null];

        foreach ($medidas as $m) {
            if (!is_numeric($m) || $m <= 0) {
                return null;
            }
        }

        return array_map(static fn ($v) => (int) ceil((float) $v), $medidas);
    }

    /** "12 cm", "1,5 kg", "350 g" -> numero na unidade base; null se nao der. */
    private static function converter(string $valor, array $fatores, string $padrao): ?float
    {
        if (!preg_match('/^\s*([\d.,]+)\s*([a-z]*)\s*$/i', $valor, $m)) {
            return null;
        }

        $numero = (float) str_replace(',', '.', $m[1]);
        $unidade = strtolower($m[2] !== '' ? $m[2] : $padrao);

        return isset($fatores[$unidade]) && $numero > 0 ? $numero * $fatores[$unidade] : null;
    }

    /** "129,90", "1.299,90", "129.90", "R$ 129" -> float; false se invalido. */
    public static function lerPreco(string $valor): float|false
    {
        $valor = trim(str_replace(['R$', ' '], '', $valor));

        if (str_contains($valor, ',')) {
            $valor = str_replace(['.', ','], ['', '.'], $valor);
        }

        if (!preg_match('/^\d{1,9}(\.\d{1,2})?$/', $valor)) {
            return false;
        }

        $preco = round((float) $valor, 2);

        return $preco > 0 ? $preco : false;
    }
}
