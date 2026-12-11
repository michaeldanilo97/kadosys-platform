<?php

declare(strict_types=1);

namespace Hub\Core;

/**
 * Criptografia simetrica dos tokens OAuth do Mercado Livre antes de ir
 * pro banco (ml_contas.access_token/refresh_token) - quem tiver acesso
 * a um dump do banco nao consegue operar as contas dos vendedores.
 *
 * Usa libsodium (secretbox: XSalsa20-Poly1305), nativo no PHP 8. A
 * chave e derivada do client_secret do aplicativo Kadosys no Mercado
 * Livre (config/mercadolivre.php), que ja e um segredo que fica fora do
 * Git - assim nao existe mais uma credencial nova pra configurar no
 * servidor. Se o client_secret for trocado no portal do Mercado Livre,
 * os tokens antigos deixam de abrir (abrir() devolve null) e a conta
 * simplesmente aparece como "reconectar" - o que e o comportamento
 * certo, ja que o Mercado Livre tambem invalida os tokens nesse caso.
 */
final class Cripto
{
    private const PREFIXO = 'v1:';

    public static function fechar(string $texto, string $segredo): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cifrado = sodium_crypto_secretbox($texto, $nonce, self::chave($segredo));

        return self::PREFIXO . base64_encode($nonce . $cifrado);
    }

    public static function abrir(?string $pacote, string $segredo): ?string
    {
        if ($pacote === null || !str_starts_with($pacote, self::PREFIXO)) {
            return null;
        }

        $bruto = base64_decode(substr($pacote, strlen(self::PREFIXO)), true);

        if ($bruto === false || strlen($bruto) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }

        $nonce = substr($bruto, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cifrado = substr($bruto, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $texto = sodium_crypto_secretbox_open($cifrado, $nonce, self::chave($segredo));

        return $texto === false ? null : $texto;
    }

    private static function chave(string $segredo): string
    {
        return hash('sha256', 'kadosys-hub|ml-tokens|' . $segredo, true);
    }
}
