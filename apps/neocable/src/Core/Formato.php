<?php

declare(strict_types=1);

namespace Neo\Core;

/** Validacao e formatacao de dados brasileiros. */
final class Formato
{
    /** UFs + EX (exterior), como aparece em "UF Cliente" do relatorio de venda. */
    public const UFS = [
        'AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA',
        'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO', 'EX',
    ];

    public static function somenteDigitos(string $valor): string
    {
        return preg_replace('/\D/', '', $valor) ?? '';
    }

    /** CNPJ com digitos verificadores validos (14 digitos). */
    public static function cnpjValido(string $cnpj): bool
    {
        $c = self::somenteDigitos($cnpj);

        if (strlen($c) !== 14 || preg_match('/^(\d)\1{13}$/', $c)) {
            return false;
        }

        foreach ([12, 13] as $tamanho) {
            $soma = 0;
            $peso = $tamanho - 7;

            for ($i = 0; $i < $tamanho; $i++) {
                $soma += (int) $c[$i] * $peso;
                $peso = $peso === 2 ? 9 : $peso - 1;
            }

            $digito = $soma % 11 < 2 ? 0 : 11 - $soma % 11;

            if ((int) $c[$tamanho] !== $digito) {
                return false;
            }
        }

        return true;
    }

    public static function cnpj(?string $cnpj): string
    {
        $c = self::somenteDigitos((string) $cnpj);

        return strlen($c) === 14
            ? substr($c, 0, 2) . '.' . substr($c, 2, 3) . '.' . substr($c, 5, 3) . '/' . substr($c, 8, 4) . '-' . substr($c, 12, 2)
            : (string) $cnpj;
    }

    /**
     * Decimal digitado no padrao brasileiro ("5", "5,25", "1.234,5")
     * para texto com ponto ("5.25"), sem passar por float. null = vazio.
     * Lanca \InvalidArgumentException se nao for numero.
     */
    public static function decimal(string $valor, int $casas): ?string
    {
        $valor = trim(str_replace(['%', ' '], '', $valor));

        if ($valor === '') {
            return null;
        }

        if (str_contains($valor, ',')) {
            $valor = str_replace(['.', ','], ['', '.'], $valor);
        }

        if (!preg_match('/^\d+(\.\d+)?$/', $valor)) {
            throw new \InvalidArgumentException('número inválido');
        }

        [$inteiro, $fracao] = array_pad(explode('.', $valor), 2, '');

        if (strlen($fracao) > $casas) {
            throw new \InvalidArgumentException('use no máximo ' . $casas . ' casas decimais');
        }

        return ltrim($inteiro, '0') === '' ? '0' . ($fracao !== '' ? '.' . $fracao : '') : ltrim($inteiro, '0') . ($fracao !== '' ? '.' . $fracao : '');
    }

    /** "5.2500" -> "5,25" (sem zeros a direita). */
    public static function numero(?string $valor): string
    {
        if ($valor === null || $valor === '') {
            return '';
        }

        if (str_contains($valor, '.')) {
            $valor = rtrim(rtrim($valor, '0'), '.');
        }

        return str_replace('.', ',', $valor);
    }

    /**
     * Decimal do banco ("-2232574.04", ja arredondado na consulta) para
     * "-2.232.574,04", sem passar por float. null = "—".
     */
    public static function valor(?string $valor, int $casas = 2): string
    {
        if ($valor === null || $valor === '') {
            return '—';
        }

        $negativo = str_starts_with($valor, '-');
        [$inteiro, $fracao] = array_pad(explode('.', ltrim($valor, '-')), 2, '');
        $inteiro = ltrim($inteiro, '0') === '' ? '0' : ltrim($inteiro, '0');
        $grupos = strrev(implode('.', str_split(strrev($inteiro), 3)));
        $fracao = substr(str_pad($fracao, $casas, '0'), 0, $casas);
        $zero = trim($inteiro . $fracao, '0') === '';

        return ($negativo && !$zero ? '-' : '') . $grupos . ($casas > 0 ? ',' . $fracao : '');
    }

    public static function dataHora(?string $valor): string
    {
        return $valor ? date('d/m/Y H:i', strtotime($valor)) : '—';
    }
}
