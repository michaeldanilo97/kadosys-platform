<?php

declare(strict_types=1);

namespace Hub\Core;

/**
 * Criptografia simetrica dos tokens OAuth do Mercado Livre antes de ir
 * pro banco (ml_contas.access_token/refresh_token) - quem tiver acesso
 * a um dump do banco nao consegue operar as contas dos vendedores.
 *
 * Usa OpenSSL (AES-256-GCM, autenticado), disponivel em praticamente
 * toda hospedagem compartilhada - a primeira versao usava libsodium, que
 * NAO vem habilitada no PHP do servidor de producao (Fatal error
 * "Undefined constant SODIUM_CRYPTO_SECRETBOX_NONCEBYTES" ao conectar a
 * primeira conta). Pacotes "v1:" (sodium) continuam sendo lidos onde a
 * extensao existir; tudo que e gravado agora sai como "v2:" (OpenSSL).
 *
 * A chave e derivada do client_secret do aplicativo Kadosys no Mercado
 * Livre (config/mercadolivre.php), que ja e um segredo que fica fora do
 * Git - assim nao existe mais uma credencial nova pra configurar no
 * servidor. Se o client_secret for trocado no portal do Mercado Livre,
 * os tokens antigos deixam de abrir (abrir() devolve null) e a conta
 * simplesmente aparece como "reconectar" - o comportamento certo, ja que
 * o Mercado Livre tambem invalida os tokens nesse caso.
 */
final class Cripto
{
    private const PREFIXO_SODIUM = 'v1:';
    private const PREFIXO_OPENSSL = 'v2:';
    private const CIFRA = 'aes-256-gcm';
    private const IV_BYTES = 12;
    private const TAG_BYTES = 16;

    public static function fechar(string $texto, string $segredo): string
    {
        if (!function_exists('openssl_encrypt')) {
            throw new \RuntimeException('A extensão OpenSSL do PHP é necessária para guardar os tokens do Mercado Livre.');
        }

        $iv = random_bytes(self::IV_BYTES);
        $tag = '';
        $cifrado = openssl_encrypt($texto, self::CIFRA, self::chave($segredo), OPENSSL_RAW_DATA, $iv, $tag, '', self::TAG_BYTES);

        if ($cifrado === false) {
            throw new \RuntimeException('Falha ao criptografar o token do Mercado Livre.');
        }

        return self::PREFIXO_OPENSSL . base64_encode($iv . $tag . $cifrado);
    }

    public static function abrir(?string $pacote, string $segredo): ?string
    {
        if ($pacote === null) {
            return null;
        }

        if (str_starts_with($pacote, self::PREFIXO_OPENSSL)) {
            return self::abrirOpenssl(substr($pacote, strlen(self::PREFIXO_OPENSSL)), $segredo);
        }

        if (str_starts_with($pacote, self::PREFIXO_SODIUM)) {
            return self::abrirSodium(substr($pacote, strlen(self::PREFIXO_SODIUM)), $segredo);
        }

        return null;
    }

    private static function abrirOpenssl(string $base64, string $segredo): ?string
    {
        $bruto = base64_decode($base64, true);

        if ($bruto === false || strlen($bruto) <= self::IV_BYTES + self::TAG_BYTES || !function_exists('openssl_decrypt')) {
            return null;
        }

        $iv = substr($bruto, 0, self::IV_BYTES);
        $tag = substr($bruto, self::IV_BYTES, self::TAG_BYTES);
        $cifrado = substr($bruto, self::IV_BYTES + self::TAG_BYTES);
        $texto = openssl_decrypt($cifrado, self::CIFRA, self::chave($segredo), OPENSSL_RAW_DATA, $iv, $tag);

        return $texto === false ? null : $texto;
    }

    private static function abrirSodium(string $base64, string $segredo): ?string
    {
        if (!function_exists('sodium_crypto_secretbox_open')) {
            return null;
        }

        $nonceBytes = \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        $bruto = base64_decode($base64, true);

        if ($bruto === false || strlen($bruto) <= $nonceBytes) {
            return null;
        }

        $texto = sodium_crypto_secretbox_open(substr($bruto, $nonceBytes), substr($bruto, 0, $nonceBytes), self::chave($segredo));

        return $texto === false ? null : $texto;
    }

    private static function chave(string $segredo): string
    {
        return hash('sha256', 'kadosys-hub|ml-tokens|' . $segredo, true);
    }
}
