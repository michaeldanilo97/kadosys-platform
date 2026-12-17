<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Formato;

/**
 * Textos gerenciais da Inteligencia Comercial, montados so com os numeros
 * calculados (Inteligencia). Descrevem o que mudou, entre quais periodos e
 * em qual base - sem atribuir causas (nada de "perdeu mercado", "demanda
 * caiu" etc.). Texto puro: a view escapa.
 */
final class ResumoGerencial
{
    public static function unidade(?string $u): string
    {
        return $u === 'MT' ? 'm' : ($u === 'KG' ? 'kg' : '');
    }

    private static function vol(?string $v, ?string $u): string
    {
        return Formato::valor($v ?? '0', 0) . ' ' . self::unidade($u);
    }

    private static function pct(?string $v): string
    {
        return Formato::valor(ltrim((string) $v, '-')) . '%';
    }

    private static function reais(?string $v): string
    {
        return 'R$ ' . Formato::valor($v ?? '0');
    }

    private static function quem(string $alvo, array $l): string
    {
        $nome = $l['nome'] ?? ('#' . $l['alvo']);

        return $alvo === 'grupo' ? 'O grupo ' . $nome : $nome;
    }

    /** "nos produtos A (-1.200 m) e B (-800 m)" */
    private static function produtos(array $produtos, ?string $u): string
    {
        $partes = array_map(static fn (array $p) => $p['produto'] . ' (' . (str_starts_with((string) $p['dif'], '-') ? '' : '+') . Formato::valor($p['dif'], 0) . ' ' . self::unidade($u) . ')', $produtos);

        return count($partes) > 1 ? 'nos produtos ' . implode(' e ', $partes) : 'no produto ' . $partes[0];
    }

    public static function queda(string $alvo, array $l): string
    {
        $fam = 'da família ' . $l['familia_nome'];

        $texto = (float) $l['atual'] == 0.0
            ? self::quem($alvo, $l) . ' não teve volume ' . $fam . ' no período atual (' . self::vol($l['anterior'], $l['unidade']) . ' no período de comparação).'
            : self::quem($alvo, $l) . ' apresentou redução de ' . self::pct($l['pct']) . ' no volume adquirido ' . $fam . ': '
                . self::vol($l['anterior'], $l['unidade']) . ' no período de comparação e ' . self::vol($l['atual'], $l['unidade']) . ' no período atual.';

        if (!empty($l['produtos'])) {
            $texto .= ' A maior redução ocorreu ' . self::produtos($l['produtos'], $l['unidade']) . '.';
        }

        return $texto;
    }

    public static function crescimento(string $alvo, array $l): string
    {
        $texto = self::quem($alvo, $l) . ' aumentou em ' . self::pct($l['pct']) . ' o volume adquirido da família ' . $l['familia_nome'] . ': de '
            . self::vol($l['anterior'], $l['unidade']) . ' para ' . self::vol($l['atual'], $l['unidade']) . '.';

        if (!empty($l['produtos'])) {
            $texto .= ' O maior aumento ocorreu ' . self::produtos($l['produtos'], $l['unidade']) . '.';
        }

        return $texto;
    }

    public static function novo(string $alvo, array $l): string
    {
        return self::quem($alvo, $l) . ' adquiriu ' . self::vol($l['atual'], $l['unidade']) . ' da família ' . $l['familia_nome']
            . ' (' . self::reais($l['valor_atual']) . ') no período atual, sem volume dessa família no período de comparação.';
    }

    public static function familia(array $l, bool $queda): string
    {
        return 'A família ' . $l['familia_nome'] . ' teve ' . ($queda ? 'redução' : 'aumento') . ' de ' . self::pct($l['pct']) . ' no volume total: de '
            . self::vol($l['anterior'], $l['unidade']) . ' para ' . self::vol($l['atual'], $l['unidade']) . '.'
            . (!empty($l['produtos']) ? ' A maior ' . ($queda ? 'redução' : 'variação') . ' ocorreu ' . self::produtos($l['produtos'], $l['unidade']) . '.' : '');
    }

    public static function estado(array $l, string $base): string
    {
        $o = $base === 'faturamento' ? 'no valor faturado' : 'no valor vendido';

        return (float) $l['atual'] == 0.0
            ? $l['uf'] . ' (' . $l['regiao'] . ') não teve movimento no período atual (' . self::reais($l['anterior']) . ' no período de comparação).'
            : $l['uf'] . ' (' . $l['regiao'] . ') teve redução de ' . self::pct($l['pct']) . ' ' . $o . ': de ' . self::reais($l['anterior']) . ' para ' . self::reais($l['atual']) . '.';
    }

    public static function participacao(array $l): string
    {
        return 'O produto ' . $l['produto'] . ' passou de ' . Formato::valor($l['part_anterior']) . '% para ' . Formato::valor($l['part_atual'])
            . '% do valor total (+' . Formato::valor($l['pontos']) . ' ponto(s) percentual(is)).';
    }

    public static function preco(array $l): string
    {
        $subiu = !str_starts_with((string) $l['pct'], '-');

        return 'O preço médio do produto ' . $l['produto'] . ' ' . ($subiu ? 'subiu' : 'caiu') . ' ' . self::pct($l['pct']) . ': de '
            . 'R$ ' . Formato::valor($l['preco_anterior'], 4) . ' para R$ ' . Formato::valor($l['preco_atual'], 4) . ' por ' . self::unidade($l['unidade']) . '.';
    }

    public static function pedidosFaturados(array $r): string
    {
        if ((int) $r['pedidos'] === 0) {
            return 'Nenhum pedido aberto no período atual.';
        }

        return 'Dos ' . number_format((int) $r['pedidos'], 0, ',', '.') . ' pedidos abertos no período atual (' . self::reais($r['pedido']) . '), '
            . self::reais($r['faturado']) . ($r['percentual'] !== null ? ' (' . Formato::valor($r['percentual']) . '%)' : '') . ' constam como faturados nas notas importadas; '
            . number_format((int) $r['sem_nota'], 0, ',', '.') . ' pedido(s) sem nota e ' . number_format((int) $r['parciais'], 0, ',', '.') . ' faturado(s) em parte.';
    }
}
