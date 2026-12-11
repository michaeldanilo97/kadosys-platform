<?php

declare(strict_types=1);

namespace Hub\Core;

use DOMDocument;
use DOMXPath;

/**
 * Le a pagina publica de um anuncio do Mercado Livre (a mesma que o
 * comprador ve) - usada so quando a API recusa os dados de um anuncio de
 * outro vendedor (GET /items/{id} -> 403).
 *
 * A URL e sempre montada a partir do codigo do anuncio (nunca de um link
 * colado pelo usuario), entao so acessa o dominio do Mercado Livre.
 *
 * Le, quando a pagina tem: titulo, preco (e preco "de"), fotos, ficha
 * tecnica (tabela de caracteristicas), tamanho da descricao, condicao,
 * vendidos, frete gratis e Full. O que nao achar fica de fora (= "n/d").
 */
final class PaginaPublicaMl
{
    private const AGENTE = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36';

    public function __construct(
        private readonly string $base = 'https://produto.mercadolivre.com.br/',
        private readonly int $timeout = 8,
        private readonly string $baseSite = 'https://www.mercadolivre.com.br/',
    ) {
    }

    /**
     * Anuncios (MLB...) que disputam um produto do catalogo, lidos da
     * pagina "Outras opcoes de compra" (/p/{id}/s) ou, sem ela, da pagina
     * do produto (/p/{id}) - em ordem de aparicao.
     *
     * @return array{ok:bool, motivo?:string, bloqueio?:bool, ids?:array<int,string>}
     */
    public function anunciosDoProduto(string $produtoId): array
    {
        if (!preg_match('/^ML[A-Z]\d{5,}$/', strtoupper($produtoId))) {
            return ['ok' => false, 'motivo' => 'código inválido', 'bloqueio' => false];
        }

        $produtoId = strtoupper($produtoId);
        $ultima = ['ok' => false, 'motivo' => 'sem anúncios na página', 'bloqueio' => false];

        foreach (['/s', ''] as $sufixo) {
            $r = $this->baixar(rtrim($this->baseSite, '/') . '/p/' . $produtoId . $sufixo);

            if (!$r['ok']) {
                if ($r['bloqueio'] ?? true) {
                    return $r;
                }

                $ultima = $ultima['motivo'] === 'sem anúncios na página' ? $r : $ultima;
                continue;
            }

            $ids = self::idsDeAnuncios($r['html'], $produtoId);

            if ($ids !== []) {
                return ['ok' => true, 'ids' => $ids];
            }

            if (!str_contains(strtoupper($r['html']), $produtoId)) {
                return ['ok' => false, 'motivo' => 'a página veio sem os dados do produto - ' . self::resumo($r)];
            }

            $ultima = ['ok' => false, 'motivo' => 'sem anúncios na página - ' . self::resumo($r), 'bloqueio' => false];
        }

        return $ultima;
    }

    /** @return array<int, string> codigos MLB de anuncios citados no HTML (publico pra testar sem rede) */
    public static function idsDeAnuncios(string $html, string $produtoId = ''): array
    {
        $html = str_replace(['\\u002F', '\\/', '&amp;'], ['/', '/', '&'], $html);
        $padroes = [
            '/[?&#]wid=(ML[A-Z])-?(\d{6,})/i',
            '/"(?:item_id|itemId|winner_item_id)"\s*:\s*"(ML[A-Z])-?(\d{6,})"/',
            '#produto\.mercadolivre\.com\.br/(ML[A-Z])-(\d{6,})#i',
            '/name=["\']item_?id["\'][^>]*value=["\'](ML[A-Z])-?(\d{6,})/i',
        ];
        $achados = [];

        foreach ($padroes as $padrao) {
            if (preg_match_all($padrao, $html, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                foreach ($m as $x) {
                    $id = strtoupper($x[1][0]) . $x[2][0];

                    if ($id !== $produtoId && !isset($achados[$id])) {
                        $achados[$id] = $x[0][1];
                    }
                }
            }
        }

        // Sem nenhum dos formatos conhecidos: qualquer codigo com cara de
        // anuncio (9 a 11 digitos - produtos do catalogo tem 7 ou 8).
        if ($achados === [] && preg_match_all('/(?<![A-Z0-9])(ML[A-Z])-?(\d{9,11})(?!\d)/', $html, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($m as $x) {
                $id = $x[1][0] . $x[2][0];

                if ($id !== $produtoId && !isset($achados[$id])) {
                    $achados[$id] = $x[0][1];
                }
            }
        }

        asort($achados);

        return array_keys($achados);
    }

    /**
     * @return array{ok:bool, motivo?:string, bloqueio?:bool, dados?:array}
     *         bloqueio=false: falhou so este anuncio (nao e bloqueio da pagina) dados no formato de /items
     *         (title, price, original_price, pictures, attributes, condition,
     *         sold_quantity, shipping, _descricao_len)
     */
    public function ler(string $itemId): array
    {
        if (!preg_match('/^(ML[A-Z])(\d{6,})$/', strtoupper($itemId), $m)) {
            return ['ok' => false, 'motivo' => 'código inválido'];
        }

        $r = $this->baixar(rtrim($this->base, '/') . '/' . $m[1] . '-' . $m[2]);

        if (!$r['ok']) {
            return $r;
        }

        $dados = self::interpretar($r['html']);

        if (!isset($dados['title']) && !isset($dados['price'])) {
            return ['ok' => false, 'motivo' => 'a página veio sem os dados do anúncio (verificação/captcha do Mercado Livre)'];
        }

        return ['ok' => true, 'dados' => $dados];
    }

    /** @return array{ok:bool, html?:string, motivo?:string, bloqueio?:bool} */
    private function baixar(string $url): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 4,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => self::AGENTE,
            CURLOPT_HTTPHEADER => ['Accept: text/html', 'Accept-Language: pt-BR,pt;q=0.9'],
        ]);
        $html = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $final = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        $erro = curl_error($ch);
        curl_close($ch);

        // Redirecionou pra verificacao de conta/login/captcha: bloqueio.
        $caminhoFinal = (string) parse_url($final, PHP_URL_PATH);

        if ($final !== '' && $final !== $url && preg_match('#account-verification|/gz/|/login|captcha|suspicious|/jms/#i', $caminhoFinal)) {
            return ['ok' => false, 'motivo' => 'o Mercado Livre pediu verificação (mandou para ' . parse_url($final, PHP_URL_HOST) . $caminhoFinal . ')'];
        }

        if ($html === false || $html === '' && $status === 200) {
            return ['ok' => false, 'motivo' => 'sem resposta (' . ($erro !== '' ? $erro : 'vazia') . ')'];
        }

        if (in_array($status, [404, 410], true)) {
            return ['ok' => false, 'motivo' => 'página não encontrada (anúncio encerrado?)', 'bloqueio' => false];
        }

        if ($status !== 200) {
            return ['ok' => false, 'motivo' => "HTTP {$status}"];
        }

        return ['ok' => true, 'html' => (string) $html, 'url' => $final];
    }

    /** Resumo da pagina baixada pro diagnostico: titulo, tamanho e endereco final. */
    private static function resumo(array $r): string
    {
        $titulo = '';

        if (preg_match('#<title[^>]*>(.*?)</title>#is', $r['html'], $m)) {
            $titulo = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        $caminho = (string) parse_url((string) ($r['url'] ?? ''), PHP_URL_PATH);

        return sprintf(
            'página "%s", %d KB, endereço %s',
            $titulo !== '' ? mb_substr($titulo, 0, 60, 'UTF-8') : 'sem título',
            (int) ceil(strlen($r['html']) / 1024),
            $caminho !== '' ? mb_substr($caminho, 0, 60, 'UTF-8') : '?'
        );
    }

    /** Extrai os dados do HTML (publico pra testar sem rede). */
    public static function interpretar(string $html): array
    {
        $dados = [];
        $produto = self::jsonLdProduto($html);

        if ($produto !== null) {
            $nome = trim((string) ($produto['name'] ?? ''));

            if ($nome !== '') {
                $dados['title'] = html_entity_decode($nome, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }

            $oferta = $produto['offers'] ?? null;
            $oferta = is_array($oferta) && array_is_list($oferta) ? ($oferta[0] ?? null) : $oferta;

            if (is_array($oferta) && isset($oferta['price']) && is_numeric($oferta['price'])) {
                $dados['price'] = (float) $oferta['price'];
            }

            $imagens = $produto['image'] ?? [];
            $imagens = is_string($imagens) ? [$imagens] : (is_array($imagens) ? $imagens : []);

            if ($imagens !== []) {
                $dados['thumbnail'] = (string) (is_array($imagens[0]) ? ($imagens[0]['url'] ?? '') : $imagens[0]);
            }

            foreach (['gtin13', 'gtin', 'gtin14', 'gtin12', 'gtin8'] as $campo) {
                if (!empty($produto[$campo]) && preg_match('/^\d{8,14}$/', (string) $produto[$campo])) {
                    $dados['_gtin'] = (string) $produto[$campo];
                    break;
                }
            }

            if (!empty($produto['brand'])) {
                $dados['_marca'] = (string) (is_array($produto['brand']) ? ($produto['brand']['name'] ?? '') : $produto['brand']);
            }
        }

        $documento = new DOMDocument();
        $anterior = libxml_use_internal_errors(true);
        $documento->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);
        $xp = new DOMXPath($documento);

        if (!isset($dados['title'])) {
            $titulo = self::texto($xp, "//h1[contains(@class,'ui-pdp-title')]")
                ?? self::atributo($xp, "//meta[@property='og:title']", 'content');

            if ($titulo !== null) {
                $dados['title'] = preg_replace('/\s*\|\s*Mercado Livre.*$/iu', '', $titulo) ?? $titulo;
            }
        }

        $dados['thumbnail'] ??= self::atributo($xp, "//meta[@property='og:image']", 'content');

        if (!isset($dados['price'])) {
            $preco = self::atributo($xp, "//meta[@itemprop='price']", 'content');

            if ($preco !== null && is_numeric($preco)) {
                $dados['price'] = (float) $preco;
            }
        }

        // Preco "de" (riscado).
        $original = self::preco($xp, "//s[contains(@class,'andes-money-amount--previous')]");

        if ($original !== null && isset($dados['price']) && $original > $dados['price']) {
            $dados['original_price'] = $original;
        } elseif (isset($dados['price'])) {
            $dados['original_price'] = 0.0; // pagina lida: sem preco "de"
        }

        // Fotos da galeria.
        $fotos = [];

        foreach ($xp->query("//figure[contains(@class,'ui-pdp-gallery__figure')]//img") ?: [] as $img) {
            $src = $img->getAttribute('data-zoom') ?: $img->getAttribute('data-src') ?: $img->getAttribute('src');

            if ($src !== '' && !str_starts_with($src, 'data:')) {
                $fotos[$src] = ['url' => $src];
            }
        }

        if ($fotos !== []) {
            $dados['pictures'] = array_values($fotos);
        }

        // Ficha tecnica: linhas "nome | valor" das tabelas de caracteristicas.
        $atributos = [];

        foreach ($xp->query('//tr[th and td]') ?: [] as $linha) {
            $nome = trim(preg_replace('/\s+/u', ' ', (string) $xp->evaluate('string(th)', $linha)) ?? '');
            $valor = trim(preg_replace('/\s+/u', ' ', (string) $xp->evaluate('string(td)', $linha)) ?? '');

            if ($nome !== '' && $valor !== '' && mb_strlen($nome, 'UTF-8') <= 80) {
                $atributos[$nome] = ['name' => $nome, 'value_name' => mb_substr($valor, 0, 200, 'UTF-8')];
            }
        }

        if ($atributos !== []) {
            $dados['attributes'] = array_values($atributos);
        }

        $descricao = self::texto($xp, "//*[contains(@class,'ui-pdp-description__content')]");

        if ($descricao !== null) {
            $dados['_descricao_len'] = mb_strlen($descricao, 'UTF-8');
        }

        // "Novo | +1000 vendidos"
        $subtitulo = self::texto($xp, "//*[contains(@class,'ui-pdp-subtitle')]") ?? '';

        if (preg_match('/\bnovo\b/iu', $subtitulo)) {
            $dados['condition'] = 'new';
        } elseif (preg_match('/\busado\b/iu', $subtitulo)) {
            $dados['condition'] = 'used';
        } elseif (preg_match('/recondicionado/iu', $subtitulo)) {
            $dados['condition'] = 'refurbished';
        }

        if (preg_match('/\+?\s*([\d.]+)\s*(mil)?\s*vendid/iu', $subtitulo, $v)) {
            $dados['sold_quantity'] = (int) str_replace('.', '', $v[1]) * (!empty($v[2]) ? 1000 : 1);
        }

        // Frete gratis / Full: so marca quando a pagina diz (senao fica n/d).
        $frete = [];

        if (preg_match('/(Frete|Envio|Chegar[aá])[^<]{0,40}gr[aá]tis/iu', $html)) {
            $frete['free_shipping'] = true;
        }

        if (preg_match('/ui-pdp-icon--full|Armazenado e enviado pelo|aria-label="FULL"|class="[^"]*full-icon/iu', $html)) {
            $frete['logistic_type'] = 'fulfillment';
        }

        if ($frete !== []) {
            $dados['shipping'] = $frete;
        }

        return array_filter($dados, static fn ($v) => $v !== null && $v !== '');
    }

    private static function jsonLdProduto(string $html): ?array
    {
        if (!preg_match_all('#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $blocos)) {
            return null;
        }

        foreach ($blocos[1] as $bloco) {
            $json = json_decode(trim($bloco), true);

            if (!is_array($json)) {
                continue;
            }

            $lista = array_is_list($json) ? $json : (isset($json['@graph']) && is_array($json['@graph']) ? $json['@graph'] : [$json]);

            foreach ($lista as $no) {
                if (is_array($no) && in_array('Product', (array) ($no['@type'] ?? []), true)) {
                    return $no;
                }
            }
        }

        return null;
    }

    private static function texto(DOMXPath $xp, string $consulta): ?string
    {
        $no = $xp->query($consulta)?->item(0);

        if ($no === null) {
            return null;
        }

        $texto = trim(preg_replace('/\s+/u', ' ', $no->textContent) ?? '');

        return $texto !== '' ? $texto : null;
    }

    private static function atributo(DOMXPath $xp, string $consulta, string $nome): ?string
    {
        $no = $xp->query($consulta)?->item(0);
        $valor = $no instanceof \DOMElement ? trim($no->getAttribute($nome)) : '';

        return $valor !== '' ? html_entity_decode($valor, ENT_QUOTES | ENT_HTML5, 'UTF-8') : null;
    }

    private static function preco(DOMXPath $xp, string $consulta): ?float
    {
        $no = $xp->query($consulta)?->item(0);

        if (!$no instanceof \DOMElement) {
            return null;
        }

        $inteiro = preg_replace('/\D+/', '', (string) $xp->evaluate("string(.//*[contains(@class,'andes-money-amount__fraction')])", $no)) ?? '';
        $centavos = preg_replace('/\D+/', '', (string) $xp->evaluate("string(.//*[contains(@class,'andes-money-amount__cents')])", $no)) ?? '';

        return $inteiro !== '' ? (float) ($inteiro . '.' . ($centavos !== '' ? $centavos : '0')) : null;
    }
}
