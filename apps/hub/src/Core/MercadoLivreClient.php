<?php

declare(strict_types=1);

namespace Hub\Core;

/**
 * Cliente minimalista da API do Mercado Livre (OAuth 2.0 + Items), via
 * curl puro - sem SDK, mesmo padrao do Hub\Core\MercadoPagoClient.
 *
 * Esta classe so fala HTTP: nao sabe nada de banco. Quem guarda/renova
 * os tokens de cada conta conectada e o Hub\Models\ContaMl
 * (ver ContaMl::clienteAutenticado()).
 *
 * Documentacao: https://developers.mercadolivre.com.br/pt_br/autenticacao-e-autorizacao
 *               https://developers.mercadolivre.com.br/pt_br/itens-e-buscas
 */
final class MercadoLivreClient
{
    /**
     * Limite do proprio Mercado Livre pra consulta de varios itens de
     * uma vez (GET /items/bulk?ids=..., antigo /items?ids=...).
     */
    public const MULTIGET_MAX = 20;

    /** Esperas (segundos) antes de repetir uma leitura que voltou 429. */
    private const ESPERAS_LIMITE = [1.0, 2.0];

    private string $clientId;
    private string $clientSecret;
    private string $redirectUri;
    private string $authUrl;
    private string $apiUrl;

    /** /items/bulk nao respondeu neste servidor: usa o /items?ids= antigo. */
    private bool $semBulk = false;

    public function __construct(private ?string $accessToken = null)
    {
        $config = require dirname(__DIR__, 2) . '/config/mercadolivre.php';
        $this->clientId = $config['client_id'];
        $this->clientSecret = $config['client_secret'];
        $this->redirectUri = $config['redirect_uri'];
        $this->authUrl = $config['auth_url'];
        $this->apiUrl = $config['api_url'];
    }

    public function configurado(): bool
    {
        return $this->clientId !== '' && $this->clientSecret !== '' && $this->redirectUri !== '';
    }

    /** Segredo usado pra derivar a chave de criptografia dos tokens (ver Cripto). */
    public function segredo(): string
    {
        return $this->clientSecret;
    }

    public function comToken(string $accessToken): self
    {
        $clone = clone $this;
        $clone->accessToken = $accessToken;

        return $clone;
    }

    // ------------------------------------------------------------------
    // OAuth
    // ------------------------------------------------------------------

    /**
     * URL da tela de autorizacao do Mercado Livre, com PKCE (S256) -
     * o code_verifier correspondente fica na sessao ate o callback.
     */
    public function urlAutorizacao(string $state, string $codeVerifier): string
    {
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

        return $this->authUrl . '/authorization?' . http_build_query([
            'response_type' => 'code',
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]);
    }

    /**
     * @return array{status:int, body:array}
     */
    public function trocarCodigo(string $code, string $codeVerifier): array
    {
        return $this->requestForm('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'code' => $code,
            'redirect_uri' => $this->redirectUri,
            'code_verifier' => $codeVerifier,
        ]);
    }

    /**
     * O refresh_token do Mercado Livre e de USO UNICO - a resposta traz
     * um refresh_token novo, que precisa substituir o antigo.
     *
     * @return array{status:int, body:array}
     */
    public function renovarToken(string $refreshToken): array
    {
        return $this->requestForm('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'refresh_token' => $refreshToken,
        ]);
    }

    // ------------------------------------------------------------------
    // Usuario / Itens (exigem access_token)
    // ------------------------------------------------------------------

    /** @return array{status:int, body:array} */
    public function usuarioAtual(): array
    {
        return $this->request('GET', '/users/me');
    }

    /**
     * Lista os IDs dos anuncios do vendedor em modo "scan" (sem o
     * limite de 1000 resultados da busca paginada comum) - a primeira
     * chamada vai sem $scrollId, as seguintes com o scroll_id devolvido
     * pela anterior, ate "results" vir vazio.
     *
     * @return array{status:int, body:array}
     */
    public function listarIdsItens(int $mlUserId, ?string $scrollId = null, int $limite = 100): array
    {
        $query = ['search_type' => 'scan', 'limit' => $limite];

        if ($scrollId !== null && $scrollId !== '') {
            $query['scroll_id'] = $scrollId;
        }

        return $this->request('GET', '/users/' . $mlUserId . '/items/search?' . http_build_query($query));
    }

    /**
     * Lista os IDs dos anuncios do vendedor com paginacao comum
     * (offset/limit), filtrando por status. Alternativa ao modo "scan"
     * quando o Mercado Livre recusa o scan pra este aplicativo
     * (recursoDescontinuado()). A busca paginada do Mercado Livre so vai
     * ate offset 1000 por consulta - por isso a sincronizacao separa por
     * status (ativos e pausados em consultas diferentes).
     *
     * @return array{status:int, body:array}
     */
    public function listarIdsItensPaginado(int $mlUserId, string $status, int $offset, int $limite = 50): array
    {
        return $this->request('GET', '/users/' . $mlUserId . '/items/search?' . http_build_query([
            'status' => $status,
            'offset' => $offset,
            'limit' => $limite,
        ]));
    }

    /**
     * Detalhes de ate 20 itens numa chamada so. Devolve SEMPRE uma lista
     * de {code, body} - um por ID, na mesma ordem pedida.
     *
     * O Mercado Livre descontinuou /items?ids= (prazo 25/10/2026) em favor
     * de /items/bulk?ids=. Usa o novo e, se ele nao responder neste
     * servidor, cai no antigo. O formato da resposta e normalizado (lista
     * {code, body}, lista de itens ou {results: [...]}) e casado pelo ID.
     *
     * @param array<int, string> $ids
     * @return array{status:int, body:array}
     */
    public function buscarItens(array $ids): array
    {
        $ids = array_slice(array_values($ids), 0, self::MULTIGET_MAX);

        // IDs do Mercado Livre sao so letras/numeros - a virgula vai crua
        // (codificada como %2C a API pode nao separar os IDs).
        $lista = implode(',', array_map(static fn ($id) => rawurlencode((string) $id), $ids));

        if (!$this->semBulk) {
            $resposta = $this->request('GET', '/items/bulk?ids=' . $lista);

            if ($resposta['status'] === 200) {
                return ['status' => 200, 'body' => self::normalizarLote($resposta['body'], $ids)];
            }

            if (in_array($resposta['status'], [401, 429], true)) {
                return $resposta;
            }

            $this->semBulk = true;
        }

        $resposta = $this->request('GET', '/items?ids=' . $lista);

        return $resposta['status'] === 200
            ? ['status' => 200, 'body' => self::normalizarLote($resposta['body'], $ids)]
            : $resposta;
    }

    /**
     * @param array<int, string> $ids
     * @return array<int, array{code:int, body:array}>
     */
    public static function normalizarLote(array $corpo, array $ids): array
    {
        $lista = isset($corpo['results']) && is_array($corpo['results']) ? $corpo['results'] : $corpo;
        $porId = [];
        $porPosicao = [];

        foreach (array_values(array_is_list($lista) ? $lista : []) as $i => $entrada) {
            if (!is_array($entrada)) {
                continue;
            }

            // Formatos: {code, body} (/items?ids=), {id, status_code, body}
            // (/items/bulk) ou o proprio item.
            if (array_key_exists('code', $entrada) || array_key_exists('status_code', $entrada) || array_key_exists('body', $entrada)) {
                $corpoItem = is_array($entrada['body'] ?? null) ? $entrada['body'] : [];
                $codigo = $entrada['status_code'] ?? $entrada['code'] ?? $corpoItem['status'] ?? null;
                $item = ['code' => is_numeric($codigo) ? (int) $codigo : (!empty($corpoItem['id']) ? 200 : 0), 'body' => $corpoItem];
            } else {
                $item = ['code' => 200, 'body' => $entrada]; // o proprio item
            }

            $id = strtoupper((string) ($item['body']['id'] ?? (array_key_exists('body', $entrada) ? ($entrada['id'] ?? '') : '')));

            if ($id !== '' && preg_match('/^ML[A-Z]\d+$/', $id)) {
                $porId[$id] = $item;
            }

            $porPosicao[$i] = $item;
        }

        $saida = [];

        foreach (array_values($ids) as $i => $id) {
            $id = strtoupper((string) $id);
            $naPosicao = $porPosicao[$i] ?? null;

            // A posicao so vale se nao for de outro ID.
            if ($naPosicao !== null) {
                $idPosicao = strtoupper((string) ($naPosicao['body']['id'] ?? ''));
                $naPosicao = $idPosicao === '' || $idPosicao === $id || !preg_match('/^ML[A-Z]\d+$/', $idPosicao) ? $naPosicao : null;
            }

            $saida[] = $porId[$id] ?? $naPosicao ?? ['code' => 404, 'body' => ['message' => "Item {$id} não veio na resposta", 'status' => 404]];
        }

        return $saida;
    }

    /** @return array{status:int, body:array} */
    public function buscarItem(string $itemId): array
    {
        return $this->request('GET', '/items/' . rawurlencode($itemId));
    }

    /**
     * Detalhes de varios itens, na ordem pedida: tenta a consulta em lote
     * (20 por vez) e, se o Mercado Livre recusar o lote pra este app
     * (recursoDescontinuado()), busca item por item.
     *
     * @param array<int, string> $ids
     * @return array{itens: array<string, array>, falhas: array<string, array{status:int, body:array}>, erro: ?array}
     *         "itens": os encontrados (ID => corpo); "falhas": por ID, a
     *         resposta de quem nao veio (ex.: 403 de anuncio de outro
     *         vendedor); "erro": falha geral que impediu continuar.
     */
    public function detalhesDeItens(array $ids): array
    {
        $itens = [];
        $falhas = [];
        $loteRecusado = false;

        foreach (array_chunk(array_values(array_unique($ids)), self::MULTIGET_MAX) as $lote) {
            if (!$loteRecusado) {
                $resposta = $this->buscarItens($lote);

                if ($resposta['status'] === 200) {
                    foreach (array_values($resposta['body']) as $i => $entrada) {
                        if (!isset($lote[$i])) {
                            continue;
                        }

                        $codigo = (int) ($entrada['code'] ?? 0);
                        $corpo = is_array($entrada['body'] ?? null) ? $entrada['body'] : [];

                        if ($codigo === 200 && !empty($corpo['id'])) {
                            $itens[$lote[$i]] = $corpo;
                        } else {
                            $falhas[$lote[$i]] = ['status' => $codigo, 'body' => $corpo];
                        }
                    }
                    continue;
                }

                if (!self::recursoDescontinuado($resposta)) {
                    return ['itens' => $itens, 'falhas' => $falhas, 'erro' => $resposta];
                }

                $loteRecusado = true;
            }

            foreach ($lote as $id) {
                $resposta = $this->buscarItem($id);

                if ($resposta['status'] === 200 && !empty($resposta['body']['id'])) {
                    $itens[$id] = $resposta['body'];
                } else {
                    $falhas[$id] = $resposta;
                }
            }
        }

        return ['itens' => $itens, 'falhas' => $falhas, 'erro' => null];
    }

    /**
     * Disputa do "Comprar agora" de um anuncio MEU de catalogo: status
     * (winning/competing/sharing_first_place/listed), preco para ganhar,
     * vencedor (item_id, price) e "boosts" (frete gratis, Full, parcelas...).
     *
     * @return array{status:int, body:array}
     */
    public function precoParaGanhar(string $itemId, string $siteId = 'MLB'): array
    {
        return $this->request('GET', '/items/' . rawurlencode($itemId) . '/price_to_win?' . http_build_query(['siteId' => $siteId, 'version' => 'v2']));
    }

    /** Avaliacoes de um anuncio (rating_average, paging.total). @return array{status:int, body:array} */
    public function avaliacoesItem(string $itemId): array
    {
        return $this->request('GET', '/reviews/item/' . rawurlencode($itemId) . '?limit=1');
    }

    /** Produto do catalogo (nome, fotos, atributos, filhos, buy box). @return array{status:int, body:array} */
    public function produtoCatalogo(string $produtoId): array
    {
        return $this->request('GET', '/products/' . rawurlencode($produtoId));
    }

    /** "User product" (MLBU...): o produto do vendedor por tras do anuncio. @return array{status:int, body:array} */
    public function userProduct(string $id): array
    {
        return $this->request('GET', '/user-products/' . rawurlencode($id));
    }

    /** Busca produtos do catalogo pelo codigo de barras (EAN/GTIN). @return array{status:int, body:array} */
    public function buscarProdutosPorCodigo(string $siteId, string $codigo, int $limite = 5): array
    {
        return $this->request('GET', '/products/search?' . http_build_query([
            'status' => 'active',
            'site_id' => $siteId,
            'product_identifier' => $codigo,
            'limit' => $limite,
        ]));
    }

    /** Descricao do anuncio (texto puro em "plain_text"). @return array{status:int, body:array} */
    public function descricaoItem(string $itemId): array
    {
        return $this->request('GET', '/items/' . rawurlencode($itemId) . '/description');
    }

    /**
     * Anuncios de outros vendedores ligados ao mesmo produto do catalogo
     * (os que disputam o mesmo "buy box").
     *
     * @return array{status:int, body:array}
     */
    public function itensDoProdutoCatalogo(string $produtoId, int $limite = 20): array
    {
        return $this->request('GET', '/products/' . rawurlencode($produtoId) . '/items?' . http_build_query(['limit' => $limite]));
    }

    /**
     * "Referencias de precos" do MEU anuncio: preco sugerido, o menor preco
     * e o grafico com anuncios parecidos (de outros vendedores) e seus
     * precos. O Mercado Livre documenta dois caminhos: tenta os dois.
     *
     * @return array{status:int, body:array, caminho?:string}
     */
    public function referenciasDePreco(string $itemId): array
    {
        $primeira = null;

        foreach (['/suggestions/items/', '/marketplace/benchmarks/items/'] as $base) {
            $caminho = $base . rawurlencode($itemId) . '/details';
            $resposta = $this->request('GET', $caminho) + ['caminho' => $caminho];

            if ($resposta['status'] === 200 || in_array($resposta['status'], [401, 429], true)) {
                return $resposta;
            }

            $primeira ??= $resposta;
        }

        // A recusa do caminho principal explica mais que a do alternativo.
        return $primeira ?? ['status' => 0, 'body' => []];
    }

    /**
     * Anuncios parecidos de uma resposta de referencias de precos
     * (campo "graph" e variacoes do formato).
     *
     * @return array<int, array{id:string, price:?float, title:?string, sold_quantity:?int, permalink:?string, thumbnail:?string}>
     */
    public static function anunciosDasReferencias(array $corpo): array
    {
        $listas = [];

        foreach (['graph', 'items', 'comparables', 'similar_items', 'competitors'] as $campo) {
            if (is_array($corpo[$campo] ?? null)) {
                $listas[] = $corpo[$campo];
            }
        }

        $saida = [];

        foreach ($listas as $lista) {
            foreach ($lista as $e) {
                if (!is_array($e)) {
                    continue;
                }

                $info = is_array($e['info'] ?? null) ? $e['info'] : [];
                $id = strtoupper((string) ($e['id'] ?? $e['item_id'] ?? $info['id'] ?? $info['item_id'] ?? ''));

                if (!preg_match('/^ML[A-Z]\d{6,15}$/', $id) || isset($saida[$id])) {
                    continue;
                }

                $preco = $e['price']['amount'] ?? $e['price'] ?? $info['price'] ?? null;

                $saida[$id] = [
                    'id' => $id,
                    'price' => is_numeric($preco) ? (float) $preco : null,
                    'title' => isset($info['title']) || isset($e['title']) ? (string) ($info['title'] ?? $e['title']) : null,
                    'sold_quantity' => isset($info['sold_quantity']) || isset($e['sold_quantity']) ? (int) ($info['sold_quantity'] ?? $e['sold_quantity']) : null,
                    'permalink' => isset($info['permalink']) ? (string) $info['permalink'] : null,
                    'thumbnail' => isset($info['thumbnail']) ? (string) $info['thumbnail'] : null,
                ];
            }
        }

        return array_values($saida);
    }

    /**
     * "Mais vendidos" de uma categoria (/highlights/{site}/category/{id}):
     * ate 20 posicoes, cada uma um anuncio (ITEM), produto do catalogo
     * (PRODUCT) ou "user product" (USER_PRODUCT).
     *
     * @return array{status:int, body:array}
     */
    public function maisVendidos(string $siteId, string $categoriaId): array
    {
        return $this->request('GET', '/highlights/' . rawurlencode($siteId) . '/category/' . rawurlencode($categoriaId));
    }

    /** Busca produtos do catalogo por texto. @return array{status:int, body:array} */
    public function buscarProdutosCatalogo(string $siteId, string $texto, int $limite = 5): array
    {
        return $this->request('GET', '/products/search?' . http_build_query([
            'status' => 'active',
            'site_id' => $siteId,
            'q' => $texto,
            'limit' => $limite,
        ]));
    }

    /** Busca publica de anuncios no site (ex.: MLB). @return array{status:int, body:array} */
    public function buscarNoSite(string $siteId, string $texto, ?string $categoriaId, int $limite = 20): array
    {
        $query = ['q' => $texto, 'limit' => $limite];

        if ($categoriaId !== null && $categoriaId !== '') {
            $query['category'] = $categoriaId;
        }

        $caminho = '/sites/' . rawurlencode($siteId) . '/search?' . http_build_query($query);
        $resposta = $this->request('GET', $caminho);

        // Recusada com o token do app: tenta como busca publica (sem token).
        if ($resposta['status'] === 403 && $this->accessToken !== null) {
            $publica = $this->semToken()->request('GET', $caminho);

            if ($publica['status'] === 200) {
                return $publica;
            }
        }

        return $resposta;
    }

    /** O mesmo cliente sem access token (chamadas publicas). */
    public function semToken(): self
    {
        $clone = clone $this;
        $clone->accessToken = null;

        return $clone;
    }

    /** App ID (client_id) do aplicativo configurado. */
    public function appId(): string
    {
        return $this->clientId;
    }

    /** Dados do aplicativo (nome, escopos...). @return array{status:int, body:array} */
    public function aplicativo(): array
    {
        return $this->request('GET', '/applications/' . rawurlencode($this->clientId));
    }

    /**
     * GET livre - so pro diagnostico da API (Contas > Diagnostico).
     *
     * @return array{status:int, body:array}
     */
    public function consultar(string $caminho): array
    {
        return $this->request('GET', $caminho);
    }

    /** Ficha de atributos da categoria (nome, obrigatorio etc.). @return array{status:int, body:array} */
    public function atributosCategoria(string $categoriaId): array
    {
        return $this->request('GET', '/categories/' . rawurlencode($categoriaId) . '/attributes');
    }

    /** Dados publicos de um vendedor (apelido, reputacao). @return array{status:int, body:array} */
    public function usuario(int $userId): array
    {
        return $this->request('GET', '/users/' . $userId);
    }

    /**
     * Atualizacao parcial de um item (PUT /items/{id}) - ex.:
     * ['price' => 99.9], ['available_quantity' => 3],
     * ['status' => 'paused'] ou, pra anuncios com variacoes,
     * ['variations' => [['id' => ..., 'price' => ...], ...]].
     *
     * @return array{status:int, body:array}
     */
    public function atualizarItem(string $itemId, array $dados): array
    {
        return $this->request('PUT', '/items/' . rawurlencode($itemId), $dados);
    }

    /**
     * O Mercado Livre responde 403 "Resource deprecated - client no
     * longer allowed to consume this resource" quando um endpoint antigo
     * nao e mais liberado pra aplicativos novos - visto em producao na
     * sincronizacao. Nesses casos a sincronizacao cai pra um caminho
     * alternativo em vez de parar.
     */
    public static function recursoDescontinuado(array $resposta): bool
    {
        if ((int) ($resposta['status'] ?? 0) !== 403) {
            return false;
        }

        $texto = strtolower((string) ($resposta['body']['message'] ?? '') . ' ' . (string) ($resposta['body']['error'] ?? ''));

        return str_contains($texto, 'deprecated') || str_contains($texto, 'no longer allowed');
    }

    /**
     * Mensagem de erro legivel a partir de uma resposta de erro da API
     * (o Mercado Livre devolve "message" + uma lista "cause" com o
     * detalhe de cada validacao que falhou).
     */
    public static function mensagemErro(array $resposta): string
    {
        $body = $resposta['body'] ?? [];
        $partes = [];

        foreach (($body['cause'] ?? []) as $causa) {
            if (is_array($causa) && !empty($causa['message'])) {
                $partes[] = (string) $causa['message'];
            }
        }

        if ($partes === [] && !empty($body['message'])) {
            $partes[] = (string) $body['message'];
        }

        if ($partes === [] && !empty($body['error_description'])) {
            $partes[] = (string) $body['error_description'];
        }

        $texto = $partes !== [] ? implode(' ', $partes) : 'Erro inesperado na API do Mercado Livre.';

        return sprintf('%s (HTTP %d)', mb_substr($texto, 0, 200, 'UTF-8'), (int) ($resposta['status'] ?? 0));
    }

    // ------------------------------------------------------------------

    /**
     * @return array{status:int, body:array}
     */
    private function request(string $method, string $path, ?array $payload = null): array
    {
        $headers = ['Accept: application/json'];

        if ($this->accessToken !== null && $this->accessToken !== '') {
            $headers[] = 'Authorization: Bearer ' . $this->accessToken;
        }

        $body = null;

        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
            $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
        }

        return $this->executar($method, $path, $headers, $body);
    }

    /**
     * @return array{status:int, body:array}
     */
    private function requestForm(string $path, array $campos): array
    {
        return $this->executar('POST', $path, [
            'Accept: application/json',
            'Content-Type: application/x-www-form-urlencoded',
        ], http_build_query($campos));
    }

    /**
     * @param array<int, string> $headers
     * @return array{status:int, body:array}
     */
    private function executar(string $method, string $path, array $headers, ?string $body): array
    {
        // 429 (limite de requisicoes por minuto do Mercado Livre): espera
        // e tenta de novo - so em leituras (GET), que podem repetir sem
        // efeito colateral.
        $esperas = $method === 'GET' ? self::ESPERAS_LIMITE : [];

        while (true) {
            [$resposta, $retryAfter] = $this->executarUmaVez($method, $path, $headers, $body);

            if ($resposta['status'] !== 429 || $esperas === []) {
                return $resposta;
            }

            $espera = array_shift($esperas);
            usleep((int) (min(max($retryAfter ?? $espera, $espera), 3.0) * 1_000_000));
        }
    }

    /** @return array{0: array{status:int, body:array}, 1: ?float} resposta e o Retry-After (segundos) */
    private function executarUmaVez(string $method, string $path, array $headers, ?string $body): array
    {
        $retryAfter = null;
        $ch = curl_init($this->apiUrl . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $linha) use (&$retryAfter): int {
                if (stripos($linha, 'retry-after:') === 0 && is_numeric(trim(substr($linha, 12)))) {
                    $retryAfter = (float) trim(substr($linha, 12));
                }

                return strlen($linha);
            },
        ]);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $resposta = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $erroCurl = curl_error($ch);
        curl_close($ch);

        if ($resposta === false) {
            return [['status' => 0, 'body' => ['message' => 'Falha de conexão com o Mercado Livre: ' . $erroCurl]], null];
        }

        $decoded = json_decode((string) $resposta, true);

        return [[
            'status' => $status,
            'body' => is_array($decoded) ? $decoded : [],
        ], $retryAfter];
    }
}
