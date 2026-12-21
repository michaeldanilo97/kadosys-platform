<?php

declare(strict_types=1);

namespace Neo\Core;

/**
 * Catalogo tecnico Neocable: fichas das linhas (texto do site neocable.com.br)
 * e tabelas por bitola (Catalogo Tecnico 2.2), em resources/catalogo/neocable.json.
 *
 * A linha de cada produto e identificada SO pelo que esta escrito na descricao
 * cadastrada (ex.: "XLPE + HDPE + SMC", "Neutro Isol", "CABO DRAKE ... CAA").
 * Quando a descricao nao diz a construcao, nao se escolhe uma linha: o motivo
 * aparece para o vendedor. A linha da tabela so e mostrada com casamento exato
 * (formacao, secao, codigo, kV); nada de bitola "mais proxima".
 */
final class CatalogoNeo
{
    public const ARQUIVO = 'resources/catalogo/neocable.json';

    private static ?array $dados = null;

    public static function dados(): array
    {
        if (self::$dados === null) {
            $json = (string) file_get_contents(dirname(__DIR__, 2) . '/' . self::ARQUIVO);
            self::$dados = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        }

        return self::$dados;
    }

    public static function fonte(): array
    {
        return self::dados()['fonte'];
    }

    /** @return array<string, string> grupo => titulo */
    public static function grupos(): array
    {
        return self::dados()['grupos'];
    }

    /** @return array<string, array> slug => ficha */
    public static function linhas(): array
    {
        return self::dados()['linhas'];
    }

    public static function linha(string $slug): ?array
    {
        return self::linhas()[$slug] ?? null;
    }

    public static function glossario(): array
    {
        return self::dados()['glossario'];
    }

    /** Resumo curto da linha para cartoes (tensao, isolacao/cobertura, secoes). */
    public static function resumo(array $l): array
    {
        $constr = [];

        foreach ($l['construcao'] ?? [] as $c) {
            if (preg_match('/^(Isolação|Cobertura[^:]*|Camada semicondutora):\s*([^–(,.;]+)/u', $c, $m)) {
                $constr[] = trim($m[1]) . ': ' . trim($m[2]);
            }
        }

        return [
            'tensao' => implode(' / ', $l['tensao'] ?? []),
            'secoes' => implode(' ', $l['secoes'] ?? []),
            'construcao' => $constr,
        ];
    }

    public static function normalizar(string $t): string
    {
        $t = str_replace(['_x000D_', "\r", "\n", "\t", '²'], [' ', ' ', ' ', ' ', '2'], $t);
        $t = strtr(mb_strtoupper($t), [
            'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'É' => 'E', 'Ê' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ô' => 'O',
            'Õ' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ç' => 'C',
        ]);

        return trim((string) preg_replace('/\s+/', ' ', $t));
    }

    /**
     * Identifica a linha e os atributos lidos da descricao.
     * @return array{linha:?string, motivo:string, atributos:array<string,string>, chave:?string, variante:?string, kv:?int, isolacao:?string, codigo:?string, secao_nus:?string}
     */
    public static function identificar(string $descricao): array
    {
        $d = self::normalizar($descricao);
        $r = ['linha' => null, 'motivo' => '', 'atributos' => [], 'chave' => null, 'variante' => null, 'kv' => null, 'isolacao' => null, 'codigo' => null, 'secao_nus' => null];
        $secaoMm = static fn (): ?string => preg_match('/(?<![\d,.])0*(\d+)\s*MM/', $d, $m) ? $m[1] : null;

        // Multiplexados: "Cabo Triplex Color. 2x1x25+25mm² AL - XLPE - Neutro Nú 1350"
        if (preg_match('/\b(DUPLEX|TRIPLEX|QUADR\w*)\b/', $d)) {
            $r['linha'] = 'multiplexados';

            if (!preg_match('/\b([123])\s*X\s*1\s*X\s*(\d+)\s*\+\s*(\d+)/', $d, $m)) {
                $r['motivo'] = 'A descrição não traz a formação no padrão 3x1x70+70.';

                return $r;
            }

            $tipo = ['1' => 'Duplex', '2' => 'Triplex', '3' => 'Quadruplex'][$m[1]];
            $r['chave'] = $tipo . ' ' . $m[1] . 'x1x' . $m[2] . '+' . $m[3];
            $r['atributos']['Formação'] = $r['chave'] . ' mm²';
            $r['atributos']['Fases'] = $m[1] . ' fase(s) de ' . $m[2] . ' mm² + neutro de ' . $m[3] . ' mm²';
            $neutro = str_contains($d, 'NEUTRO ISOL') ? 'Isolado' : (preg_match('/NEUTRO NU\b/', $d) ? 'Nu' : null);
            $r['isolacao'] = str_contains($d, 'XLPE') ? 'XLPE' : (preg_match('/\bPE\b/', $d) ? 'PE' : null);

            if ($r['isolacao'] !== null) {
                $r['atributos']['Isolação das fases'] = $r['isolacao'];
            }

            if ($neutro !== null) {
                $liga = preg_match('/NEUTRO [^-]*\b(1350|6201)\b/', $d, $l) ? $l[1] : null;
                $r['atributos']['Neutro'] = $neutro . ($liga === '1350' ? ' – alumínio 1350 (CA)' : ($liga === '6201' ? ' – liga 6201 (CAL)' : ''));
                $r['variante'] = $tipo . ' Neutro ' . $neutro;
            } else {
                $r['motivo'] = 'A descrição não diz se o neutro é nu ou isolado.';
            }

            if (preg_match('/\bCOLOR\b/', $d)) {
                $r['atributos']['Identificação'] = 'Fases coloridas';
            } elseif (preg_match('/\b(DUPLEX|TRIPLEX|QUADR\w*) PRETO\b/', $d)) {
                $r['atributos']['Identificação'] = 'Fases pretas';
            }

            return $r;
        }

        // Flexiveis
        if (str_contains($d, 'NEOFLEX')) {
            $sec = $secaoMm();

            if (str_contains($d, 'SOLAR')) {
                $r['linha'] = 'flexivel-solar';
            } else {
                $r['linha'] = str_contains($d, 'ATOX') ? 'flexivel-neoflex-atox' : 'flexivel-neoflex';
            }

            if ($sec !== null) {
                $r['chave'] = $sec;
                $r['atributos']['Seção'] = $sec . ' mm²';
            }

            if (preg_match('/(HEPR \+ \w+)/', $d, $m)) {
                $r['atributos']['Isolação + cobertura'] = $m[1];
            }

            return $r;
        }

        if (str_contains($d, 'FOTOVOLTAICO')) {
            $r['motivo'] = 'A descrição não traz a isolação e a cobertura do cabo fotovoltaico, então não dá para ligar a uma linha do catálogo.';

            return $r;
        }

        // Singelos
        if (str_contains($d, 'SINGELO')) {
            $sec = $secaoMm();
            $mapa = ['HEPR + ST8' => 'singelo-hepr-st8', 'XLPE + PVC' => 'singelo-xlpe-pvc', 'XLPE + ST7' => 'singelo-fotovoltaico-st7'];

            if ($sec !== null) {
                $r['chave'] = $sec;
                $r['atributos']['Seção'] = $sec . ' mm²';
            }

            if (preg_match('/\b(XLPE|HEPR) \+ ([A-Z0-9]+)/', $d, $m)) {
                $constr = $m[1] . ' + ' . $m[2];
                $r['atributos']['Isolação + cobertura'] = $constr;
                $r['linha'] = $mapa[$constr] ?? null;

                if ($r['linha'] === null) {
                    $r['motivo'] = 'A construção ' . $constr . ' não está entre as linhas publicadas no site.';
                }
            } elseif (str_contains($d, 'XLPE')) {
                $r['linha'] = 'singelo-xlpe';
                $r['atributos']['Isolação'] = 'XLPE';
            } else {
                $r['motivo'] = 'A descrição não traz a isolação do cabo.';
            }

            return $r;
        }

        // Protegidos (cobertos)
        if (str_contains($d, 'COBERTO')) {
            $sec = preg_match('/UNIPOLAR 0*(\d+)\s*MM/', $d, $m) ? $m[1] : $secaoMm();
            $kv = preg_match('/COBERTO (\d+) ?KV/', $d, $m) ? (int) $m[1] : (preg_match('/(\d+) ?KV/', $d, $m) ? (int) $m[1] : null);
            $r['kv'] = $kv;

            if ($sec !== null) {
                $r['chave'] = $sec;
                $r['atributos']['Seção'] = $sec . ' mm²';
            }

            if ($kv !== null) {
                $r['atributos']['Classe de tensão'] = $kv . ' kV';
            }

            if (str_contains($d, 'XLPE + HDPE + SMC')) {
                $r['linha'] = 'protegido-tripla-camada';
                $r['atributos']['Construção'] = 'Semicondutora + XLPE + HDPE (tripla camada)';
            } elseif (str_contains($d, 'SMC + XLPE') || str_contains($d, 'SEMI CONDUTORA - XLPE')) {
                $r['atributos']['Construção'] = 'Semicondutora + XLPE (dupla camada)';

                if ($kv === 35) {
                    $r['linha'] = 'protegido-dupla-semicondutora-35kv';
                } else {
                    $r['motivo'] = 'A linha Semicondutora + XLPE publicada no site é de 35 kV; este produto é ' . ($kv !== null ? $kv . ' kV' : 'de outra classe') . '.';
                }
            } elseif (str_contains($d, 'XLPE + HDPE')) {
                $r['linha'] = 'protegido-dupla-xlpe-hdpe';
                $r['atributos']['Construção'] = 'XLPE + HDPE (dupla camada)';
            } elseif (str_contains($d, 'XLPE ANTI TRACKING')) {
                $r['linha'] = 'protegido-camada-simples';
                $r['atributos']['Construção'] = 'XLPE anti-tracking (camada simples)';
            } else {
                $r['motivo'] = 'A descrição não informa a construção (camada simples, dupla ou tripla), então não dá para escolher a linha e a tabela.';
            }

            return $r;
        }

        // Nus
        if (preg_match('/^(CABO|CORDA|ARAME)\b/', $d) && preg_match('/\b(CALA|ACAR|CAA|CAL|CA)\b/', $d, $t)) {
            if (!str_starts_with($d, 'CABO')) {
                $r['motivo'] = 'Arame e corda não têm ficha publicada no catálogo.';

                return $r;
            }

            $tipo = $t[1];

            if ($tipo === 'CAL') {
                $r['linha'] = str_contains($d, '1120') ? 'nu-cal-1120' : (str_contains($d, '6201') ? 'nu-cal-6201' : null);

                if ($r['linha'] === null) {
                    $r['motivo'] = 'A descrição não diz se o CAL é liga 6201 ou 1120.';

                    return $r;
                }
            } else {
                $r['linha'] = ['CALA' => 'nu-cala', 'ACAR' => 'nu-acar', 'CAA' => 'nu-caa', 'CA' => 'nu-ca'][$tipo];
            }

            if (preg_match('/(?<![\d,])(\d+(?:[,.]\d+)?(?:\/0)?) ?(AWG|MCM|KCMIL)\b/', $d, $m)) {
                $r['secao_nus'] = $m[1] . ' ' . ($m[2] === 'KCMIL' ? 'MCM' : $m[2]);
                $r['atributos']['Seção nominal'] = $r['secao_nus'];
            } elseif (($sec = $secaoMm()) !== null) {
                $r['atributos']['Seção'] = $sec . ' mm²';
            }

            // Codigo (nome) do cabo: qualquer codigo da tabela da linha escrito na descricao (sem o "CABO" inicial)
            $resto = ' ' . preg_replace('/^CABO\s+/', '', $d) . ' ';

            foreach (self::linhas()[$r['linha']]['tabelas'] as $tb) {
                foreach ($tb['linhas'] as $row) {
                    $cod = self::normalizar((string) ($row['codigo'] ?? '-'));

                    if ($cod !== '-' && $cod !== '' && preg_match('/[^A-Z0-9]' . preg_quote($cod, '/') . '[^A-Z0-9]/', $resto)) {
                        $r['codigo'] = (string) $row['codigo'];
                        break 2;
                    }
                }
            }

            if ($r['codigo'] !== null) {
                $r['atributos']['Código do cabo'] = $r['codigo'];
            }

            return $r;
        }

        $r['motivo'] = 'A descrição não corresponde a nenhuma linha publicada no catálogo.';

        return $r;
    }

    private static function numeroSecao(string $s): ?array
    {
        if (!preg_match('/^(\d+(?:[,.]\d+)?(?:\/0)?) (AWG|MCM)$/', trim($s), $m)) {
            return null;
        }

        return [str_contains($m[1], '/') ? $m[1] : (float) str_replace(',', '.', $m[1]), $m[2]];
    }

    /**
     * Linhas das tabelas que casam exatamente com a identificacao.
     * @return array{tabelas: array<int, array{tabela:array, linhas:array}>, avisos: string[]}
     */
    public static function especificacao(array $ident): array
    {
        $saida = ['tabelas' => [], 'avisos' => []];
        $linha = $ident['linha'] !== null ? self::linha($ident['linha']) : null;

        if ($linha === null) {
            return $saida;
        }

        if ($linha['tabelas'] === []) {
            $saida['avisos'][] = 'O catálogo publica a tabela desta linha só como imagem no PDF; consulte o PDF da linha.';

            return $saida;
        }

        $add = static function (array $tb, array $rows) use (&$saida): void {
            $meta = $tb;
            unset($meta['linhas']);
            $saida['tabelas'][] = ['tabela' => $meta, 'linhas' => array_values($rows)];
        };

        if ($ident['linha'] === 'multiplexados') {
            if ($ident['chave'] === null || $ident['variante'] === null) {
                return $saida;
            }

            if ($ident['isolacao'] === 'PE') {
                $saida['avisos'][] = 'Este produto tem isolação PE; as tabelas do catálogo são de multiplexados com XLPE.';

                return $saida;
            }

            foreach ($linha['tabelas'] as $tb) {
                if (($tb['variante'] ?? '') === $ident['variante']) {
                    $rows = array_filter($tb['linhas'], static fn ($l) => $l['chave'] === $ident['chave']);

                    if ($rows !== []) {
                        $add($tb, $rows);
                    }
                }
            }

            if ($saida['tabelas'] === []) {
                $saida['avisos'][] = 'A formação ' . $ident['chave'] . ' (neutro ' . mb_strtolower(substr($ident['variante'], strrpos($ident['variante'], ' ') + 1)) . ') não está nas tabelas do catálogo.';
            }

            return $saida;
        }

        if (str_starts_with($ident['linha'], 'nu-')) {
            $alvo = $ident['secao_nus'] !== null ? self::numeroSecao($ident['secao_nus']) : null;
            $porCodigo = [];
            $porSecao = [];

            foreach ($linha['tabelas'] as $tb) {
                foreach ($tb['linhas'] as $row) {
                    $sec = self::numeroSecao((string) $row['chave']);
                    $mesmaSecao = $alvo !== null && $sec !== null && $sec[1] === $alvo[1] && $sec[0] === $alvo[0];

                    if ($ident['codigo'] !== null && self::normalizar((string) ($row['codigo'] ?? '')) === self::normalizar($ident['codigo'])) {
                        $porCodigo[] = $row;

                        if ($alvo !== null && !$mesmaSecao) {
                            $saida['avisos'][] = 'A seção escrita na descrição (' . $ident['secao_nus'] . ') não bate com a do código ' . $ident['codigo'] . ' no catálogo (' . $row['chave'] . ').';
                        }
                    } elseif ($mesmaSecao) {
                        $porSecao[] = $row;
                    }
                }
            }

            $rows = $porCodigo !== [] ? $porCodigo : $porSecao;

            if ($rows !== []) {
                $add($linha['tabelas'][0], $rows);

                if ($porCodigo === [] && count($porSecao) > 1) {
                    $saida['avisos'][] = 'Há ' . count($porSecao) . ' construções com a seção ' . $ident['secao_nus'] . ' no catálogo. Confirme pelo código do cabo.';
                }
            } else {
                $saida['avisos'][] = $alvo === null
                    ? 'A tabela do catálogo é por código do cabo e seção em AWG/MCM; a descrição não traz o código nem a seção nessas unidades.'
                    : 'A seção ' . $ident['secao_nus'] . ' não está na tabela do catálogo.';
            }

            return $saida;
        }

        if ($ident['chave'] === null) {
            return $saida;
        }

        foreach ($linha['tabelas'] as $tb) {
            if (!empty($tb['nao_identificar'])) {
                continue;
            }

            if (array_key_exists('kv', $tb) && $tb['kv'] !== null && $tb['kv'] !== $ident['kv']) {
                continue;
            }

            $rows = array_filter($tb['linhas'], static fn ($l) => $l['chave'] === $ident['chave']);

            if ($rows !== []) {
                $add($tb, $rows);
            }
        }

        if ($saida['tabelas'] === []) {
            $saida['avisos'][] = 'A seção ' . $ident['chave'] . ' mm²' . ($ident['kv'] !== null ? ' em ' . $ident['kv'] . ' kV' : '') . ' não está nas tabelas do catálogo para esta linha.';
        }

        return $saida;
    }
}
