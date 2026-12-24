<?php

declare(strict_types=1);

namespace Alelupi;

/** Frase do dia e contagem para a proxima data especial. */
final class Datas
{
    /** @return array{0: string, 1: string} texto e referencia; a mesma o dia inteiro */
    public static function fraseDoDia(?int $agora = null): array
    {
        $frases = App::conteudo('frases');

        return $frases[(int) floor(self::dia($agora) / 86400) % count($frases)];
    }

    /** @return array{nome: string, emoji: string, dias: int} a data mais perto (0 = hoje) */
    public static function proxima(?int $agora = null): array
    {
        $hoje = self::dia($agora);
        $melhor = null;

        foreach ([(int) date('Y', $agora ?? time()), (int) date('Y', $agora ?? time()) + 1] as $ano) {
            foreach (self::doAno($ano) as [$data, $nome, $emoji]) {
                $dias = (int) round((self::utc($data) - $hoje) / 86400);

                if ($dias >= 0 && ($melhor === null || $dias < $melhor['dias'])) {
                    $melhor = ['nome' => $nome, 'emoji' => $emoji, 'dias' => $dias];
                }
            }
        }

        return $melhor;
    }

    /** @return list<array{0: string, 1: string, 2: string}> */
    private static function doAno(int $ano): array
    {
        return [
            ["$ano-01-01", 'o Ano Novo', '🎆'],
            [self::pascoa($ano), 'a Páscoa', '🌅'],
            [self::domingo($ano, 5, 2), 'o Dia das Mães', '💐'],
            [self::domingo($ano, 8, 2), 'o Dia dos Pais', '👔'],
            ["$ano-10-12", 'o Dia das Crianças', '🧸'],
            ["$ano-12-25", 'o Natal', '🎄'],
        ];
    }

    /** Domingo de Pascoa (calendario gregoriano), sem depender da extensao calendar. */
    public static function pascoa(int $ano): string
    {
        $a = $ano % 19;
        $b = intdiv($ano, 100);
        $c = $ano % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $g = intdiv(8 * $b + 13, 25);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $n = $h + $l - 7 * $m + 114;

        return sprintf('%04d-%02d-%02d', $ano, intdiv($n, 31), $n % 31 + 1);
    }

    private static function domingo(int $ano, int $mes, int $qual): string
    {
        $semana = (int) gmdate('w', gmmktime(0, 0, 0, $mes, 1, $ano));

        return sprintf('%04d-%02d-%02d', $ano, $mes, 1 + (7 - $semana) % 7 + ($qual - 1) * 7);
    }

    /** Meia-noite UTC do dia local, para contar dias inteiros sem horario de verao. */
    private static function dia(?int $agora): int
    {
        return self::utc(date('Y-m-d', $agora ?? time()));
    }

    private static function utc(string $data): int
    {
        return (int) strtotime($data . ' 00:00:00 UTC');
    }
}
