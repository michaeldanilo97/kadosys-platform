<?php

declare(strict_types=1);

namespace Neo\Core;

use DateTimeImmutable;

/**
 * Leitura de perguntas em portugues para o assistente (Neozin), sem IA
 * externa: tudo roda no servidor.
 *
 *  - normalizar(): minusculas, sem acentos, sem pontuacao, abreviacoes
 *    comuns ("vc", "qto", "nf") expandidas;
 *  - corrigir(): erros de digitacao das palavras que o assistente usa
 *    ("cliete" -> "cliente", "fatramento" -> "faturamento");
 *  - periodo(): datas ditas de varios jeitos ("mes passado", "em marco",
 *    "1o trimestre de 2025", "ultimos 90 dias", "de 01/03 a 15/03").
 */
final class Linguagem
{
    private const ACENTOS = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n', 'º' => 'o', 'ª' => 'a', '°' => 'o',
        'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'É' => 'E', 'Ê' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ô' => 'O',
        'Õ' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ç' => 'C',
    ];

    private const ABREVIACOES = [
        'vc' => 'voce', 'vcs' => 'voces', 'q' => 'que', 'oq' => 'o que', 'qto' => 'quanto', 'qtos' => 'quantos', 'qtas' => 'quantas',
        'qnto' => 'quanto', 'qnt' => 'quanto', 'qnts' => 'quantos', 'qtd' => 'quantidade', 'qtde' => 'quantidade',
        'fat' => 'faturamento', 'nf' => 'nota', 'nfs' => 'notas', 'nfe' => 'nota', 'p' => 'para', 'pra' => 'para', 'pro' => 'para o',
        'tb' => 'tambem', 'tbm' => 'tambem', 'hj' => 'hoje', 'obg' => 'obrigado', 'vlw' => 'valeu',
        'mts' => 'metros', 'km' => 'quilometros', 'kgs' => 'kg', 'msm' => 'mesmo', 'td' => 'tudo',
        'ped' => 'pedido', 'peds' => 'pedidos', 'cli' => 'cliente', 'prod' => 'produto', 'desc' => 'desconto', 'ult' => 'ultimo',
    ];

    /** Palavras que o assistente entende (para corrigir erros de digitacao). */
    private const VOCABULARIO = [
        'dolar', 'aluminio', 'noticias', 'noticia', 'cotacao', 'cambio', 'metais',
        'cliente', 'clientes', 'comprador', 'compradores', 'comprou', 'compraram', 'compra', 'compras', 'vendido', 'vendida',
        'vendidos', 'vendidas', 'vendas', 'venda', 'vendemos', 'vendeu', 'faturamento', 'faturado', 'faturados', 'faturou',
        'faturamos', 'faturar', 'desconto', 'descontos', 'acrescimo', 'produto', 'produtos', 'familia', 'familias', 'vendedor',
        'vendedores', 'representante', 'representantes', 'estado', 'estados', 'regiao', 'regioes', 'pedido', 'pedidos',
        'proposta', 'propostas', 'pendencia', 'pendencias', 'importacao', 'importacoes', 'importado', 'tabela', 'tabelas',
        'preco', 'precos', 'maior', 'maiores', 'menor', 'menores', 'melhor', 'melhores', 'quantos', 'quantas', 'quanto',
        'janeiro', 'fevereiro', 'marco', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro',
        'dezembro', 'semana', 'semanas', 'trimestre', 'semestre', 'passado', 'passada', 'anterior', 'ultimo', 'ultimos',
        'ultima', 'ultimas', 'metros', 'metragem', 'quilos', 'comparado', 'comparar', 'comparacao', 'cresceu', 'crescimento',
        'queda', 'quedas', 'caiu', 'cairam', 'tutorial', 'ajuda', 'grupo', 'grupos', 'economico', 'ranking', 'ticket', 'medio',
        'carteira', 'saldo', 'obrigado', 'notas', 'nota', 'vigente', 'mensal', 'principal', 'principais', 'concessionaria',
        'concessionarias', 'quilometros', 'hoje', 'ontem', 'mes', 'meses', 'ano', 'anos', 'cabos', 'cabo', 'total', 'valor',
        'abaixo', 'acima', 'faturar', 'aberto', 'evolucao', 'resumo', 'neozin', 'sistema', 'importar', 'cadastrar',
        'dashboard', 'indicadores', 'desempenho', 'primeiro', 'segundo', 'terceiro', 'quarto',
    ];

    private const MESES = [
        'janeiro' => 1, 'fevereiro' => 2, 'marco' => 3, 'abril' => 4, 'maio' => 5, 'junho' => 6, 'julho' => 7,
        'agosto' => 8, 'setembro' => 9, 'outubro' => 10, 'novembro' => 11, 'dezembro' => 12,
        'jan' => 1, 'fev' => 2, 'abr' => 4, 'mai' => 5, 'jun' => 6, 'jul' => 7, 'ago' => 8, 'set' => 9, 'out' => 10, 'nov' => 11, 'dez' => 12,
    ];

    public const NOMES_MESES = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    private const NUMEROS = [
        'um' => 1, 'uma' => 1, 'dois' => 2, 'duas' => 2, 'tres' => 3, 'quatro' => 4, 'cinco' => 5, 'seis' => 6, 'sete' => 7,
        'oito' => 8, 'nove' => 9, 'dez' => 10, 'doze' => 12, 'quinze' => 15, 'vinte' => 20, 'trinta' => 30, 'sessenta' => 60, 'noventa' => 90,
    ];

    /** Sem acentos, mantendo maiusculas (para siglas e codigos). */
    public static function semAcentos(string $t): string
    {
        return strtr($t, self::ACENTOS);
    }

    public static function normalizar(string $t): string
    {
        $t = mb_strtolower(self::semAcentos($t), 'UTF-8');
        $t = preg_replace('/(\d)[.,](\d)/', '$1#$2', $t) ?? $t; // mantem "9,25" e "1.000" juntos
        $t = preg_replace('/[^a-z0-9\/%#$\s]+/', ' ', $t) ?? $t;
        $t = str_replace('#', '.', $t);
        $t = trim(preg_replace('/\s+/', ' ', $t) ?? $t);
        $palavras = explode(' ', $t);

        foreach ($palavras as &$p) {
            if (isset(self::ABREVIACOES[$p])) {
                $p = self::ABREVIACOES[$p];
            }
        }

        return implode(' ', $palavras);
    }

    /** Corrige erros de digitacao das palavras do vocabulario do assistente. */
    public static function corrigir(string $normalizado): string
    {
        static $indice = null;
        $indice ??= array_flip(self::VOCABULARIO);
        $palavras = explode(' ', $normalizado);

        foreach ($palavras as &$p) {
            $n = strlen($p);

            if ($n < 5 || isset($indice[$p]) || !ctype_alpha($p)) {
                continue;
            }

            $limite = $n >= 8 ? 2 : 1;
            $melhor = null;
            $menor = $limite + 1;

            foreach (self::VOCABULARIO as $v) {
                if (abs(strlen($v) - $n) > $limite || $v[0] !== $p[0] && $limite === 1) {
                    continue;
                }

                $d = levenshtein($p, $v);

                // letras trocadas de lugar ("maoir" -> "maior") contam como um erro so
                if ($d === 2 && strlen($v) === $n && count_chars($v, 1) === count_chars($p, 1)) {
                    $dif = array_keys(array_diff_assoc(str_split($p), str_split($v)));

                    if (count($dif) === 2 && $dif[1] === $dif[0] + 1) {
                        $d = 1;
                    }
                }

                if ($d < $menor) {
                    $menor = $d;
                    $melhor = $v;
                }
            }

            if ($melhor !== null) {
                $p = $melhor;
            }
        }

        return implode(' ', $palavras);
    }

    /** "cinco" -> 5, "12" -> 12. */
    public static function numero(string $palavra): ?int
    {
        if (ctype_digit($palavra)) {
            return (int) $palavra;
        }

        return self::NUMEROS[$palavra] ?? null;
    }

    /**
     * Periodo citado no texto (normalizado).
     * @return array{de:?string, ate:?string, rotulo:string, tudo:bool, trechos:array<int,string>}|null
     */
    public static function periodo(string $t, DateTimeImmutable $hoje): ?array
    {
        $hojeTxt = $hoje->format('Y-m-d');
        // "dez" e "mar" so contam como mes com o ano junto ("dez 2025"), para nao confundir com dez (10) e mar
        $mesRe = implode('|', array_diff(array_keys(self::MESES), ['dez'])) . '|dez(?= (?:de )?\\d{4})';
        $numRe = '\d+|' . implode('|', array_keys(self::NUMEROS));
        $ate = static fn (DateTimeImmutable $fim): string => min($fim->format('Y-m-d'), $hojeTxt);
        $faixa = static function (DateTimeImmutable $de, DateTimeImmutable $fim, string $rotulo, string $trecho) use ($ate): array {
            return ['de' => $de->format('Y-m-d'), 'ate' => $ate($fim), 'rotulo' => $rotulo, 'tudo' => false, 'trechos' => [$trecho]];
        };

        // de dd/mm[/aaaa] a dd/mm[/aaaa]
        if (preg_match('/\b(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?\s*(?:a|ate|e)\s*(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?\b/', $t, $m)) {
            $anoFim = self::ano($m[6] ?? '', (int) $hoje->format('Y'));
            $anoIni = self::ano($m[3] ?? '', $anoFim);
            $de = self::data($anoIni, (int) $m[2], (int) $m[1]);
            $fim = self::data($anoFim, (int) $m[5], (int) $m[4]);

            if ($de !== null && $fim !== null && $de <= $fim) {
                return $faixa($de, $fim, 'de ' . $de->format('d/m/Y') . ' a ' . $fim->format('d/m/Y'), $m[0]);
            }
        }

        // um dia: dd/mm[/aaaa]
        if (preg_match('/\b(\d{1,2})\/(\d{1,2})\/(\d{2,4})\b|\bdia (\d{1,2})\/(\d{1,2})\b/', $t, $m)) {
            $dia = (int) ($m[1] !== '' ? $m[1] : $m[4]);
            $mes = (int) ($m[2] !== '' ? $m[2] : $m[5]);
            $d = self::data(self::ano($m[3] ?? '', (int) $hoje->format('Y')), $mes, $dia);

            if ($d !== null) {
                return $faixa($d, $d, 'em ' . $d->format('d/m/Y'), $m[0]);
            }
        }

        if (preg_match('/\bhoje\b/', $t, $m)) {
            return $faixa($hoje, $hoje, 'hoje (' . $hoje->format('d/m/Y') . ')', $m[0]);
        }

        if (preg_match('/\bontem\b/', $t, $m)) {
            $o = $hoje->modify('-1 day');

            return $faixa($o, $o, 'ontem (' . $o->format('d/m/Y') . ')', $m[0]);
        }

        // ultimos N dias/semanas/meses/anos
        if (preg_match('/\b(?:nos |nas )?(?:ultim[oa]s|passad[oa]s) (' . $numRe . ') (dias?|semanas?|mes|meses|anos?)\b/', $t, $m)
            || preg_match('/\b(?:nos |nas )?(' . $numRe . ') (dias?|semanas?|meses|anos?) (?:atras|anteriores|passad[oa]s)\b/', $t, $m)) {
            $n = self::numero($m[1]);

            if ($n !== null && $n > 0 && $n <= 3650) {
                $unidade = str_starts_with($m[2], 'dia') ? 'day' : (str_starts_with($m[2], 'semana') ? 'week' : (str_starts_with($m[2], 'ano') ? 'year' : 'month'));
                $de = $hoje->modify('-' . $n . ' ' . $unidade . ' +1 day');
                $nomes = ['day' => [' dia', ' dias'], 'week' => [' semana', ' semanas'], 'month' => [' mês', ' meses'], 'year' => [' ano', ' anos']][$unidade];

                return $faixa($de, $hoje, 'nos últimos ' . $n . $nomes[$n === 1 ? 0 : 1] . ' (' . $de->format('d/m/Y') . ' a ' . $hoje->format('d/m/Y') . ')', $m[0]);
            }
        }

        if (preg_match('/\b(ultimo ano|ultimos doze meses|ultimos 12 meses|12 meses)\b/', $t, $m)) {
            $de = $hoje->modify('-12 months +1 day');

            return $faixa($de, $hoje, 'nos últimos 12 meses (' . $de->format('d/m/Y') . ' a ' . $hoje->format('d/m/Y') . ')', $m[0]);
        }

        // semanas
        if (preg_match('/\b(semana passada|ultima semana|semana anterior)\b/', $t, $m)) {
            $seg = $hoje->modify('monday this week')->modify('-7 days');

            return $faixa($seg, $seg->modify('+6 days'), 'na semana passada (' . $seg->format('d/m') . ' a ' . $seg->modify('+6 days')->format('d/m/Y') . ')', $m[0]);
        }

        if (preg_match('/\b(est[ae] semana|ess[ae] semana|nesta semana|nessa semana|semana atual|da semana|na semana)\b/', $t, $m)) {
            $seg = $hoje->modify('monday this week');

            return $faixa($seg, $hoje, 'nesta semana (' . $seg->format('d/m') . ' a ' . $hoje->format('d/m/Y') . ')', $m[0]);
        }

        // trimestre / semestre
        $ordinal = ['primeiro' => 1, '1o' => 1, '1' => 1, 'segundo' => 2, '2o' => 2, '2' => 2, 'terceiro' => 3, '3o' => 3, '3' => 3, 'quarto' => 4, '4o' => 4, '4' => 4];
        $ordRe = implode('|', array_keys($ordinal));

        foreach (['trimestre' => 3, 'semestre' => 6] as $nome => $meses) {
            $max = 12 / $meses;

            if (preg_match('/\b(' . $ordRe . ') ' . $nome . '(?: (?:de|do ano de|do ano|em)? ?(\d{4}|passado|anterior))?\b/', $t, $m) && $ordinal[$m[1]] <= $max) {
                $ano = (int) $hoje->format('Y');

                if (($m[2] ?? '') !== '') {
                    $ano = ctype_digit($m[2]) ? (int) $m[2] : $ano - 1;
                } elseif (($ordinal[$m[1]] - 1) * $meses + 1 > (int) $hoje->format('n')) {
                    $ano--; // ainda nao comecou este ano: o ultimo que ja aconteceu
                }

                $de = self::data($ano, ($ordinal[$m[1]] - 1) * $meses + 1, 1);

                return $faixa($de, $de->modify('+' . $meses . ' months -1 day'), 'no ' . $ordinal[$m[1]] . 'º ' . $nome . ' de ' . $ano, $m[0]);
            }

            $atual = intdiv((int) $hoje->format('n') - 1, $meses);
            $inicioAtual = self::data((int) $hoje->format('Y'), $atual * $meses + 1, 1);

            if (preg_match('/\b(' . $nome . ' passado|ultimo ' . $nome . '|' . $nome . ' anterior)\b/', $t, $m)) {
                $de = $inicioAtual->modify('-' . $meses . ' months');

                return $faixa($de, $inicioAtual->modify('-1 day'), 'no ' . $nome . ' passado (' . $de->format('d/m/Y') . ' a ' . $inicioAtual->modify('-1 day')->format('d/m/Y') . ')', $m[0]);
            }

            if (preg_match('/\b(est[ea] ' . $nome . '|ess[ea] ' . $nome . '|neste ' . $nome . '|nesse ' . $nome . '|' . $nome . ' atual|no ' . $nome . '|do ' . $nome . ')\b/', $t, $m)) {
                return $faixa($inicioAtual, $hoje, 'neste ' . $nome . ' (' . $inicioAtual->format('d/m') . ' a ' . $hoje->format('d/m/Y') . ')', $m[0]);
            }
        }

        // de <mes> a <mes> [de aaaa]
        if (preg_match('/\b(?:de |entre )?(' . $mesRe . ') (?:a|ate|e) (' . $mesRe . ')(?: (?:de |do )?(\d{4}))?\b/', $t, $m)) {
            $ano = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : (int) $hoje->format('Y');
            $mi = self::MESES[$m[1]];
            $mf = self::MESES[$m[2]];
            $de = self::data($mi <= $mf ? $ano : $ano - 1, $mi, 1);
            $fim = self::data($ano, $mf, 1)->modify('last day of this month');

            return $faixa($de, $fim, 'de ' . self::NOMES_MESES[$mi] . ' a ' . self::NOMES_MESES[$mf] . ' de ' . $ano, $m[0]);
        }

        // mm/aaaa
        if (preg_match('/\b(\d{1,2})\/(\d{4})\b/', $t, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 12) {
            $de = self::data((int) $m[2], (int) $m[1], 1);

            return $faixa($de, $de->modify('last day of this month'), 'em ' . self::NOMES_MESES[(int) $m[1]] . ' de ' . $m[2], $m[0]);
        }

        // <mes> [de aaaa] ("mar" so com ano, para nao confundir)
        if (preg_match('/\b(' . $mesRe . '|mar(?= (?:de )?\d{4}))(?:(?: de| do ano de| do)? (\d{4}|passado|anterior))?\b/', $t, $m)) {
            $mes = self::MESES[$m[1]] ?? 3;
            $ano = (int) $hoje->format('Y');

            if (($m[2] ?? '') !== '') {
                $ano = ctype_digit($m[2]) ? (int) $m[2] : $ano - 1;
            } elseif ($mes > (int) $hoje->format('n')) {
                $ano--; // "em outubro" em marco = outubro passado
            }

            $de = self::data($ano, $mes, 1);
            $fim = $de->modify('last day of this month');

            return $faixa($de, $fim, 'em ' . self::NOMES_MESES[$mes] . ' de ' . $ano . ($fim->format('Y-m-d') > $hojeTxt ? ' (até ' . $hoje->format('d/m') . ')' : ''), $m[0]);
        }

        // meses
        if (preg_match('/\b(mes passado|ultimo mes|mes anterior)\b/', $t, $m)) {
            $de = $hoje->modify('first day of last month');
            $nome = self::NOMES_MESES[(int) $de->format('n')];

            return $faixa($de, $de->modify('last day of this month'), 'no mês passado (' . $nome . ' de ' . $de->format('Y') . ')', $m[0]);
        }

        if (preg_match('/\b(est[e] mes|ess[e] mes|neste mes|nesse mes|deste mes|desse mes|mes atual|no mes|do mes|este mes|esse mes)\b/', $t, $m)) {
            $de = $hoje->modify('first day of this month');

            return $faixa($de, $hoje, 'neste mês (' . self::NOMES_MESES[(int) $hoje->format('n')] . ', até ' . $hoje->format('d/m') . ')', $m[0]);
        }

        // anos
        if (preg_match('/\b(ano passado|ano anterior)\b/', $t, $m)) {
            $ano = (int) $hoje->format('Y') - 1;

            return $faixa(self::data($ano, 1, 1), self::data($ano, 12, 31), 'em ' . $ano, $m[0]);
        }

        if (preg_match('/\b(?:em |de |no ano de |do ano de |ano de |ano )?(20\d{2})\b/', $t, $m)) {
            $ano = (int) $m[1];
            $de = self::data($ano, 1, 1);

            if ($de->format('Y-m-d') > $hojeTxt) {
                return null;
            }

            return $faixa($de, self::data($ano, 12, 31), 'em ' . $ano . ($ano === (int) $hoje->format('Y') ? ' (até ' . $hoje->format('d/m') . ')' : ''), $m[0]);
        }

        if (preg_match('/\b(est[e] ano|ess[e] ano|neste ano|nesse ano|deste ano|desse ano|ano atual|no ano|do ano|este ano|esse ano)\b/', $t, $m)) {
            $de = self::data((int) $hoje->format('Y'), 1, 1);

            return $faixa($de, $hoje, 'neste ano (01/01 a ' . $hoje->format('d/m/Y') . ')', $m[0]);
        }

        // todo o historico
        if (preg_match('/\b(desde sempre|desde o (inicio|comeco)|todo o? ?(periodo|historico)|todos os (tempos|anos|periodos)|historico (todo|completo|inteiro)|de todos os tempos|no geral|desde que comecou)\b/', $t, $m)) {
            return ['de' => null, 'ate' => null, 'rotulo' => 'em todo o histórico importado', 'tudo' => true, 'trechos' => [$m[0]]];
        }

        return null;
    }

    /** Este ano ate hoje: o periodo padrao quando a pergunta nao diz. */
    public static function anoCorrente(DateTimeImmutable $hoje): array
    {
        return ['de' => $hoje->format('Y-01-01'), 'ate' => $hoje->format('Y-m-d'), 'rotulo' => 'neste ano (01/01 a ' . $hoje->format('d/m/Y') . ')', 'tudo' => false, 'trechos' => []];
    }

    private static function ano(string $ano, int $padrao): int
    {
        if ($ano === '') {
            return $padrao;
        }

        return strlen($ano) === 2 ? 2000 + (int) $ano : (int) $ano;
    }

    private static function data(int $ano, int $mes, int $dia): ?DateTimeImmutable
    {
        if (!checkdate($mes, $dia, $ano)) {
            return null;
        }

        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $ano, $mes, $dia));
    }
}
