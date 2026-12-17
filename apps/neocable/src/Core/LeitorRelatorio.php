<?php

declare(strict_types=1);

namespace Neo\Core;

use InvalidArgumentException;

/**
 * Conversao EXATA dos valores dos relatorios do UNO (padrao brasileiro),
 * sem passar por float: numeros viram texto com ponto ("100000.5"),
 * datas viram "Y-m-d" / "Y-m-d H:i:s". Qualquer valor fora do padrao
 * lanca InvalidArgumentException (a linha e recusada, nada e adivinhado).
 */
final class LeitorRelatorio
{
    /** "100.000,00" -> "100000"; "9,02" -> "9.02"; "15" -> "15". null = vazio. */
    public static function numero(string $valor, int $casas): ?string
    {
        $original = $valor;
        $valor = trim($valor);

        if ($valor === '') {
            return null;
        }

        if (str_starts_with($valor, '-')) {
            throw new InvalidArgumentException('valor negativo "' . $original . '"');
        }

        if (str_contains($valor, ',')) {
            if (!preg_match('/^(\d{1,3}(\.\d{3})*|\d+),\d+$/', $valor)) {
                throw new InvalidArgumentException('número inválido "' . $original . '"');
            }

            $valor = str_replace(['.', ','], ['', '.'], $valor);
        } elseif (str_contains($valor, '.')) {
            // "1.000" pode ser mil ou um: nao adivinhamos.
            throw new InvalidArgumentException('número ambíguo "' . $original . '" (ponto sem vírgula decimal)');
        } elseif (!ctype_digit($valor)) {
            throw new InvalidArgumentException('número inválido "' . $original . '"');
        }

        [$inteiro, $fracao] = array_pad(explode('.', $valor), 2, '');
        $fracao = rtrim($fracao, '0');

        if (strlen($fracao) > $casas) {
            throw new InvalidArgumentException('"' . $original . '" tem mais de ' . $casas . ' casas decimais');
        }

        $inteiro = ltrim($inteiro, '0');

        if (strlen($inteiro) > 13) {
            throw new InvalidArgumentException('número grande demais "' . $original . '"');
        }

        return ($inteiro === '' ? '0' : $inteiro) . ($fracao !== '' ? '.' . $fracao : '');
    }

    /** Inteiro sem casas ("23"). */
    public static function inteiro(string $valor): ?int
    {
        $n = self::numero($valor, 0);

        return $n === null ? null : (int) $n;
    }

    /** "16/09/2024" ou "16/09/2024 14:07" -> "2024-09-16" (sem hora) ou "2024-09-16 14:07:00". */
    public static function data(string $valor, bool $comHora): ?string
    {
        $valor = trim($valor);

        if ($valor === '') {
            return null;
        }

        if (!preg_match('/^(\d{2})\/(\d{2})\/(\d{4})(?: (\d{2}):(\d{2})(?::(\d{2}))?)?$/', $valor, $m)) {
            throw new InvalidArgumentException('data inválida "' . $valor . '"');
        }

        [$dia, $mes, $ano] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        $h = (int) ($m[4] ?? 0);
        $min = (int) ($m[5] ?? 0);
        $s = (int) ($m[6] ?? 0);

        if (!checkdate($mes, $dia, $ano) || $h > 23 || $min > 59 || $s > 59) {
            throw new InvalidArgumentException('data inválida "' . $valor . '"');
        }

        if (!$comHora && ($h !== 0 || $min !== 0 || $s !== 0)) {
            throw new InvalidArgumentException('data com hora inesperada "' . $valor . '"');
        }

        return sprintf('%04d-%02d-%02d', $ano, $mes, $dia) . ($comHora ? sprintf(' %02d:%02d:%02d', $h, $min, $s) : '');
    }

    /** Texto com espacos normalizados (null = vazio). */
    public static function texto(string $valor, int $max): ?string
    {
        $valor = trim(preg_replace('/\s+/u', ' ', $valor) ?? '');

        if ($valor === '') {
            return null;
        }

        if (mb_strlen($valor) > $max) {
            throw new InvalidArgumentException('texto com mais de ' . $max . ' caracteres');
        }

        return $valor;
    }

    /** "902000.5" (ate 2 casas) -> 90200050 centavos. */
    public static function centavos(string $valor): int
    {
        [$inteiro, $fracao] = array_pad(explode('.', $valor), 2, '');

        if (strlen($fracao) > 2) {
            throw new InvalidArgumentException('valor com mais de 2 casas');
        }

        return (int) $inteiro * 100 + (int) str_pad($fracao, 2, '0');
    }

    /**
     * Localiza o cabecalho (nas 20 primeiras linhas) pela coluna marcadora.
     * @param array<string, array<int, string>> $colunas campo => nomes aceitos (normalizados)
     * @param array<int, string> $obrigatorias campos obrigatorios
     * @return array{0:int, 1:array<string,int>, 2:array<int,string>, 3:array<int,string>} linha, campo => indice, obrigatorias faltando, opcionais faltando
     */
    public static function cabecalho(array $linhas, array $colunas, array $obrigatorias, string $marcador): array
    {
        foreach (array_slice($linhas, 0, 20, true) as $numero => $celulas) {
            $normalizadas = array_map([Planilha::class, 'normalizarCabecalho'], $celulas);

            if (!in_array($marcador, $normalizadas, true)) {
                continue;
            }

            $mapa = [];

            foreach ($colunas as $campo => $aceitos) {
                foreach ($normalizadas as $indice => $nome) {
                    if (in_array($nome, $aceitos, true)) {
                        $mapa[$campo] = $indice;
                        break;
                    }
                }
            }

            $faltando = [];
            $opcionais = [];

            foreach ($colunas as $campo => $aceitos) {
                if (!isset($mapa[$campo])) {
                    if (in_array($campo, $obrigatorias, true)) {
                        $faltando[] = $aceitos[0];
                    } else {
                        $opcionais[] = $aceitos[0];
                    }
                }
            }

            return [$numero, $mapa, $faltando, $opcionais];
        }

        return [0, [], array_map(static fn ($c) => $colunas[$c][0], $obrigatorias), []];
    }
}
