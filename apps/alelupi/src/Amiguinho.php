<?php

declare(strict_types=1);

namespace Alelupi;

/**
 * O bichinho de cada crianca. As vontades (0 a 100) caem devagar com o tempo e nunca
 * chegam a zero: o amiguinho sente saudade, mas nunca fica doente nem vai embora.
 */
final class Amiguinho
{
    /** Quanto cada vontade cai por hora. */
    private const POR_HORA = ['comida' => 4, 'banho' => 2.5, 'sono' => 3, 'alegria' => 3];
    private const MINIMO = 15;
    /** Carinhos que uma gravacao pode somar (evita pular niveis). */
    private const MAX_CARINHO = 30;

    public static function nomeValido(string $n): bool
    {
        return (bool) preg_match('/^[\p{L}\p{N}](?:[\p{L}\p{N} ]{0,12}[\p{L}\p{N}])$/u', $n);
    }

    public static function nivel(int $carinho): int
    {
        return 1 + (int) floor(sqrt($carinho / 4));
    }

    /** @return array<string, mixed>|null o amiguinho como esta agora */
    public static function buscar(int $perfil, ?int $agora = null): ?array
    {
        $st = Db::pdo()->prepare('SELECT dados, em FROM amiguinhos WHERE perfil_id = ?');
        $st->execute([$perfil]);
        $l = $st->fetch();
        $d = $l ? json_decode($l['dados'], true) : null;

        if (!is_array($d)) {
            return null;
        }

        $horas = max(0, (($agora ?? time()) - (int) $l['em']) / 3600);

        foreach (self::POR_HORA as $k => $cai) {
            $d[$k] = min($d[$k], max(self::MINIMO, (int) round($d[$k] - $cai * $horas)));
        }

        $d['nivel'] = self::nivel($d['carinho']);

        return $d;
    }

    /** @param array<mixed> $v  @return array<string, mixed>|string dados guardados ou mensagem de erro */
    public static function guardar(int $perfil, int $estrelas, array $v, ?int $agora = null): array|string
    {
        $c = App::conteudo('amiguinho');
        $antes = self::buscar($perfil, $agora);
        $nome = is_string($v['nome'] ?? null) ? Perfil::limparApelido($v['nome']) : '';

        if (!self::nomeValido($nome)) {
            return 'O nome precisa ter de 2 a 14 letras ou números.';
        }

        if (!is_string($v['especie'] ?? null) || !isset($c['especies'][$v['especie']]) || !is_int($v['cor'] ?? null) || !isset($c['cores'][$v['cor']])) {
            return 'Escolha um bichinho e uma cor.';
        }

        $d = ['nome' => $nome, 'especie' => $v['especie'], 'cor' => $v['cor'], 'roupa' => []];

        foreach (array_keys(self::POR_HORA) as $k) {
            $d[$k] = is_int($v[$k] ?? null) ? max(self::MINIMO, min(100, $v[$k])) : 70;
        }

        $base = $antes['carinho'] ?? 0;
        $d['carinho'] = is_int($v['carinho'] ?? null) ? max($base, min($base + self::MAX_CARINHO, $v['carinho'])) : $base;
        $nivel = self::nivel($d['carinho']);

        foreach ($c['roupas'] as $lugar => $itens) {
            $r = is_array($v['roupa'] ?? null) ? ($v['roupa'][$lugar] ?? null) : null;

            // So guarda roupa que existe e que ja foi liberada.
            if (!is_array($r) || !is_string($r[0] ?? null) || !is_int($r[1] ?? null) || !isset($itens[$r[0]], $c['cores'][$r[1]])) {
                continue;
            }

            [, $precisaEstrelas, $precisaNivel] = $itens[$r[0]];

            if ($estrelas >= $precisaEstrelas && $nivel >= $precisaNivel) {
                $d['roupa'][$lugar] = [$r[0], $r[1]];
            }
        }

        Db::pdo()->prepare('INSERT INTO amiguinhos (perfil_id, dados, em) VALUES (?, ?, ?)
            ON CONFLICT (perfil_id) DO UPDATE SET dados = excluded.dados, em = excluded.em')
            ->execute([$perfil, json_encode($d, JSON_UNESCAPED_UNICODE), $agora ?? time()]);

        return $d + ['nivel' => $nivel];
    }
}
