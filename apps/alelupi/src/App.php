<?php

declare(strict_types=1);

namespace Alelupi;

/** Configuracao, caminhos e utilidades comuns do site. */
final class App
{
    private static ?array $config = null;
    private static ?array $conteudo = null;
    private static ?string $storageRaiz = null;

    /** Usado pelos testes para gravar numa pasta temporaria. */
    public static function usarStorage(string $dir): void
    {
        self::$storageRaiz = $dir;
    }

    public static function raiz(string $caminho = ''): string
    {
        return dirname(__DIR__) . ($caminho !== '' ? '/' . ltrim($caminho, '/') : '');
    }

    public static function config(?string $chave = null): mixed
    {
        if (self::$config === null) {
            $c = require self::raiz('config/app.php');
            $local = self::raiz('config/app.local.php');

            if (is_file($local)) {
                $extra = require $local;

                if (is_array($extra)) {
                    $c = array_replace_recursive($c, $extra);
                }
            }

            self::$config = $c;
        }

        if ($chave === null) {
            return self::$config;
        }

        $v = self::$config;

        foreach (explode('.', $chave) as $parte) {
            if (!is_array($v) || !array_key_exists($parte, $v)) {
                return null;
            }

            $v = $v[$parte];
        }

        return $v;
    }

    /** Turma, videos do canal e quizzes (resources/conteudo.php). */
    public static function conteudo(?string $chave = null): array
    {
        self::$conteudo ??= require self::raiz('resources/conteudo.php');

        return $chave === null ? self::$conteudo : (self::$conteudo[$chave] ?? []);
    }

    /** Pasta gravavel fora do public (banco, cache, sessoes). */
    public static function storage(string $sub = ''): string
    {
        $dir = (self::$storageRaiz ?? self::raiz('storage')) . ($sub !== '' ? '/' . $sub : '');

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }

    public static function e(mixed $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Versao do arquivo para o navegador nao usar copia antiga depois do deploy. */
    public static function asset(string $caminho): string
    {
        $arq = self::raiz('public/' . ltrim($caminho, '/'));
        $v = is_file($arq) ? substr(md5((string) filemtime($arq) . filesize($arq)), 0, 8) : '0';

        return '/' . ltrim($caminho, '/') . '?v=' . $v;
    }

    /** Titulo com cada letra de uma cor do arco-iris (como no logo). */
    public static function arcoiris(string $texto): string
    {
        $cores = ['#FF3B5C', '#FF8A00', '#FFD400', '#2ECC52', '#1FA8FF', '#A24BFF', '#FF5CC0'];
        $h = '';
        $i = 0;

        foreach (preg_split('/\s+/u', trim($texto)) as $n => $palavra) {
            $h .= ($n > 0 ? ' ' : '') . '<span class="palavra">';

            foreach (mb_str_split($palavra, 1, 'UTF-8') as $letra) {
                $h .= '<span style="--c:' . $cores[$i % 7] . ';--i:' . $i . '">' . self::e($letra) . '</span>';
                $i++;
            }

            $h .= '</span>';
        }

        return '<span class="arcoiris"><span class="sr">' . self::e($texto) . '</span><span aria-hidden="true">' . $h . '</span></span>';
    }

    /** Remove acentos e deixa minusculo (para comparar titulos). */
    public static function normalizar(string $t): string
    {
        $t = mb_strtolower(trim($t), 'UTF-8');
        $t = strtr($t, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c']);

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $t));
    }
}
