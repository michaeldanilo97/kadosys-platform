<?php

declare(strict_types=1);

namespace Alelupi;

use SimpleXMLElement;

/**
 * Videos do canal pelo feed publico oficial do YouTube
 * (youtube.com/feeds/videos.xml?channel_id=...), sem chave de API.
 * A lista fica guardada em storage/cache e e renovada de tempos em tempos;
 * se o YouTube nao responder, o site usa a ultima lista boa ou, na falta
 * dela, os videos cadastrados em resources/conteudo.php.
 */
final class Youtube
{
    private const NS_YT = 'http://www.youtube.com/xml/schemas/2015';
    private const NS_MEDIA = 'http://search.yahoo.com/mrss/';
    private const NOVA_TENTATIVA_MIN = 10;

    /** @var (callable(string): ?string)|null para os testes trocarem o download */
    public static $baixar = null;

    public static function urlCanal(): string
    {
        $id = (string) App::config('youtube.canal_id');

        return $id !== '' ? 'https://www.youtube.com/channel/' . rawurlencode($id) : 'https://www.youtube.com/' . self::handle();
    }

    public static function urlInscrever(): string
    {
        return self::urlCanal() . '?sub_confirmation=1';
    }

    /**
     * @return array{origem: string, videos: list<array>, shorts: list<array>}
     * origem: youtube | guardado | local
     */
    public static function videos(): array
    {
        $cache = App::storage('cache') . '/youtube.json';
        $dados = is_file($cache) ? json_decode((string) file_get_contents($cache), true) : null;
        $validade = max(5, (int) App::config('youtube.cache_minutos')) * 60;
        $lista = null;

        if (is_array($dados) && isset($dados['videos']) && ($dados['em'] ?? 0) > time() - $validade) {
            $lista = $dados['videos'];
            $origem = 'youtube';
        } elseif (!is_array($dados) || ($dados['tentou'] ?? 0) < time() - self::NOVA_TENTATIVA_MIN * 60) {
            $novos = self::buscar();

            if ($novos !== null) {
                $dados = ['em' => time(), 'tentou' => time(), 'videos' => $novos];
                $lista = $novos;
                $origem = 'youtube';
            } else {
                $dados = is_array($dados) ? $dados : [];
                $dados['tentou'] = time();
            }

            @file_put_contents($cache, json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        }

        if ($lista === null && is_array($dados) && !empty($dados['videos'])) {
            $lista = $dados['videos'];
            $origem = 'guardado';
        }

        if ($lista === null || $lista === []) {
            return ['origem' => 'local', 'videos' => self::locais(), 'shorts' => []];
        }

        $videos = $shorts = [];

        foreach ($lista as $v) {
            $v = self::enriquecer($v);

            if ($v['short']) {
                $shorts[] = $v;
            } else {
                $videos[] = $v;
            }
        }

        return ['origem' => $origem ?? 'youtube', 'videos' => $videos, 'shorts' => $shorts];
    }

    /** Videos cadastrados no conteudo, para quando o YouTube nao responde. */
    public static function locais(): array
    {
        $r = [];

        foreach (array_reverse(App::conteudo('videos'), true) as $n => $c) {
            $r[] = ['id' => $c['youtube'] ?? null, 'titulo' => $c['musica'], 'publicado' => null, 'short' => false,
                'url' => !empty($c['youtube']) ? 'https://www.youtube.com/watch?v=' . $c['youtube'] : self::urlCanal(),
                'thumb' => '/assets/img/videos/' . $c['imagem'], 'numero' => $n, 'historia' => $c['historia'], 'biblia' => $c['biblia'], 'duracao' => $c['duracao']];
        }

        return $r;
    }

    /** Liga o video do YouTube a historia cadastrada pelo nome da musica. */
    public static function enriquecer(array $v): array
    {
        $v += ['numero' => null, 'historia' => null, 'biblia' => null, 'duracao' => null];
        $titulo = ' ' . App::normalizar((string) $v['titulo']) . ' ';

        foreach (App::conteudo('videos') as $n => $c) {
            if (str_contains($titulo, ' ' . App::normalizar($c['musica']) . ' ')) {
                $v['numero'] = $n;
                $v['historia'] = $c['historia'];
                $v['biblia'] = $c['biblia'];
                $v['duracao'] = $v['short'] ? null : $c['duracao'];
                break;
            }
        }

        return $v;
    }

    /** @return list<array>|null null quando nao deu para consultar */
    public static function buscar(): ?array
    {
        $canal = self::canalId();

        if ($canal === null) {
            return null;
        }

        $xml = self::baixar('https://www.youtube.com/feeds/videos.xml?channel_id=' . rawurlencode($canal));

        return $xml === null ? null : self::lerFeed($xml);
    }

    /** @return list<array>|null */
    public static function lerFeed(string $xml): ?array
    {
        $anterior = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_use_internal_errors($anterior);

        if ($doc === false || !isset($doc->entry) && $doc->getName() !== 'feed') {
            return null;
        }

        $r = [];

        foreach ($doc->entry as $e) {
            $id = (string) $e->children(self::NS_YT)->videoId;

            if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
                continue;
            }

            $link = '';

            foreach ($e->link as $l) {
                $link = (string) $l['href'];
            }

            $r[] = [
                'id' => $id,
                'titulo' => mb_substr(trim((string) $e->title), 0, 150),
                'publicado' => substr((string) $e->published, 0, 10),
                'short' => str_contains($link, '/shorts/'),
                'url' => str_contains($link, '/shorts/') ? 'https://www.youtube.com/shorts/' . $id : 'https://www.youtube.com/watch?v=' . $id,
                'thumb' => 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg',
            ];
        }

        return $r;
    }

    /** ID do canal: o da configuracao ou o descoberto pelo @ (guardado depois). */
    public static function canalId(): ?string
    {
        $id = (string) App::config('youtube.canal_id');

        if (preg_match('/^UC[A-Za-z0-9_-]{22}$/', $id)) {
            return $id;
        }

        $arq = App::storage('cache') . '/youtube-canal.txt';
        $guardado = is_file($arq) ? trim((string) file_get_contents($arq)) : '';

        if (preg_match('/^UC[A-Za-z0-9_-]{22}$/', $guardado)) {
            return $guardado;
        }

        $html = self::baixar('https://www.youtube.com/' . self::handle());

        if ($html !== null && preg_match('~<link rel="canonical" href="https://www\.youtube\.com/channel/(UC[A-Za-z0-9_-]{22})"~', $html, $m)) {
            @file_put_contents($arq, $m[1], LOCK_EX);

            return $m[1];
        }

        return null;
    }

    private static function handle(): string
    {
        return '@' . rawurlencode(ltrim((string) App::config('youtube.handle'), '@'));
    }

    private static function baixar(string $url): ?string
    {
        if (self::$baixar !== null) {
            return (self::$baixar)($url);
        }

        if (!function_exists('curl_init')) {
            return null;
        }

        $c = curl_init($url);
        curl_setopt_array($c, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => ['Accept-Language: pt-BR,pt;q=0.9'],
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; AlelupiSite/1.0)',
        ]);
        $corpo = curl_exec($c);
        $status = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        curl_close($c);

        return is_string($corpo) && $status === 200 && strlen($corpo) < 3_000_000 ? $corpo : null;
    }
}
