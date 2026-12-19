<?php

declare(strict_types=1);

namespace Neo\Core;

/**
 * Noticias do segmento para a faixa do cabecalho: busca do Google Noticias
 * (RSS publico, em portugues, ultimos 7 dias) por assunto, guardada em
 * cache por 30 minutos em storage/cache. Se a busca falhar, continua
 * mostrando o ultimo cache e so tenta de novo depois de 5 minutos.
 *
 * Titulo, fonte e link vem de fora: a tela mostra como texto, sem HTML.
 */
final class Noticias
{
    /** assunto => [rotulo, busca] */
    public const ASSUNTOS = [
        'metais' => ['Metais', '(alumínio OR cobre) (LME OR preço OR cotação)'],
        'eletrico' => ['Setor elétrico', 'ANEEL OR "distribuidora de energia" OR "leilão de transmissão" OR Equatorial OR Energisa OR Neoenergia OR CPFL'],
        'cabos' => ['Cabos', '"cabos elétricos" OR "fios e cabos" OR Abinee OR "condutores elétricos"'],
        'economia' => ['Economia', 'dólar OR câmbio OR Copom OR Selic OR inflação'],
    ];

    private const VALIDADE = 600;      // 10 min
    private const NOVA_TENTATIVA = 180; // 3 min depois de uma falha
    private const POR_ASSUNTO = 6;

    /** @return array{atualizado: ?int, itens: array<int, array{assunto:string, rotulo:string, titulo:string, fonte:string, link:string, data:int}>} */
    public static function ultimas(): array
    {
        $arquivo = self::arquivo();
        $cache = is_file($arquivo) ? json_decode((string) file_get_contents($arquivo), true) : null;
        $cache = is_array($cache) ? $cache : ['atualizado' => null, 'tentativa' => 0, 'itens' => []];
        $agora = time();

        $velho = ($cache['atualizado'] ?? 0) < $agora - self::VALIDADE;
        $podeTentar = ($cache['tentativa'] ?? 0) < $agora - self::NOVA_TENTATIVA;

        if ($velho && $podeTentar) {
            $trava = fopen($arquivo . '.lock', 'c');

            if ($trava !== false && flock($trava, LOCK_EX | LOCK_NB)) {
                $cache['tentativa'] = $agora;
                $itens = self::buscarTodas();

                if ($itens !== []) {
                    $cache['itens'] = $itens;
                    $cache['atualizado'] = $agora;
                }

                file_put_contents($arquivo, json_encode($cache, JSON_UNESCAPED_UNICODE), LOCK_EX);
                flock($trava, LOCK_UN);
            }

            if ($trava !== false) {
                fclose($trava);
            }
        }

        return ['atualizado' => $cache['atualizado'] ?? null, 'itens' => $cache['itens'] ?? []];
    }

    /** @return array<int, array> mais recentes primeiro, sem repetir manchete */
    private static function buscarTodas(): array
    {
        $todas = [];

        foreach (self::ASSUNTOS as $assunto => [$rotulo, $busca]) {
            $xml = self::baixar('https://news.google.com/rss/search?q=' . rawurlencode($busca . ' when:7d') . '&hl=pt-BR&gl=BR&ceid=BR:pt-419');

            if ($xml !== null) {
                foreach (array_slice(self::lerRss($xml), 0, self::POR_ASSUNTO) as $n) {
                    $todas[] = ['assunto' => $assunto, 'rotulo' => $rotulo] + $n;
                }
            }
        }

        $vistos = [];
        $unicas = [];

        foreach ($todas as $n) {
            $chave = mb_strtolower($n['titulo']);

            if (!isset($vistos[$chave])) {
                $vistos[$chave] = true;
                $unicas[] = $n;
            }
        }

        usort($unicas, static fn ($a, $b) => $b['data'] <=> $a['data']);

        return $unicas;
    }

    /**
     * Le o RSS (sem baixar entidades externas). Titulo do Google vem como
     * "Manchete - Fonte": a fonte sai do titulo e vai para o campo proprio.
     * @return array<int, array{titulo:string, fonte:string, link:string, data:int}>
     */
    public static function lerRss(string $xml): array
    {
        $anterior = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        libxml_use_internal_errors($anterior);

        if ($doc === false || !isset($doc->channel->item)) {
            return [];
        }

        $saida = [];

        foreach ($doc->channel->item as $item) {
            $titulo = trim(html_entity_decode(strip_tags((string) $item->title), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $fonte = trim((string) $item->source);
            $link = trim((string) $item->link);
            $data = strtotime((string) $item->pubDate) ?: 0;

            if ($fonte !== '' && str_ends_with($titulo, ' - ' . $fonte)) {
                $titulo = trim(substr($titulo, 0, -strlen(' - ' . $fonte)));
            }

            if ($titulo === '' || !preg_match('#^https?://#i', $link)) {
                continue;
            }

            $saida[] = ['titulo' => mb_substr($titulo, 0, 220), 'fonte' => mb_substr($fonte, 0, 80), 'link' => $link, 'data' => $data];
        }

        return $saida;
    }

    private static function baixar(string $url): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_USERAGENT => 'NeoCable-Intelligence/1.0 (+RSS)',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        $corpo = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

        return is_string($corpo) && $status === 200 && strlen($corpo) < 5_000_000 ? $corpo : null;
    }

    private static function arquivo(): string
    {
        $pasta = dirname(__DIR__, 2) . '/storage/cache';

        if (!is_dir($pasta)) {
            mkdir($pasta, 0775, true);
        }

        return $pasta . '/noticias.json';
    }
}
