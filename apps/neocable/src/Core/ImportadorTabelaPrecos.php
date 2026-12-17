<?php

declare(strict_types=1);

namespace Neo\Core;

use InvalidArgumentException;
use Neo\Models\LogOperacao;
use Neo\Models\Pendencia;
use Neo\Models\TabelaPreco;
use PDO;

/**
 * Tabela de precos mensal (aba "TABELA DE PREÇOS"). Cada importacao vira
 * uma VERSAO preservada, com a competencia informada pelo usuario e a
 * data da importacao; nada de versoes anteriores e alterado.
 *
 * Colunas de preco: 18, 12, 7, 4 (aliquotas; no cabecalho aparecem como
 * 0.18, 0.12, 0.07...) e EXP. Preco 0 ou vazio = sem preco (nao gravado).
 * O preco e gravado exatamente como veio (texto original + DECIMAL com
 * 20 casas), sem arredondar. Celula de preco com erro (ex.: #REF!) nao e
 * gravada e vira pendencia.
 */
final class ImportadorTabelaPrecos
{
    public const ABA = 'TABELA DE PREÇOS';

    public const COLUNAS_PRECO = ['18', '12', '7', '4', 'EXP'];

    /** @return array<string, mixed> analise (sem gravar nada) */
    public static function analisar(string $caminho, string $nomeOriginal, string $competencia): array
    {
        $planilha = Planilha::ler($caminho, $nomeOriginal, self::ABA);
        $xlsx = strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION)) === 'xlsx';
        [$linhaCabecalho, $mapa, $faltando] = self::cabecalho($planilha['linhas']);

        $analise = [
            'tipo' => 'tabela_precos',
            'arquivo' => $nomeOriginal,
            'hash' => hash_file('sha256', $caminho),
            'aba' => $planilha['aba'],
            'competencia' => $competencia,
            'erro_estrutura' => null,
            'linhas_analisadas' => 0,
            'produtos' => [],
            'recusadas' => [],
            'celulas_invalidas' => [],
            'repetidos_iguais' => [],
            'conflitos' => [],
        ];

        if ($faltando !== []) {
            $analise['erro_estrutura'] = 'Colunas não encontradas na aba "' . $planilha['aba'] . '": ' . implode(', ', $faltando)
                . '. A tabela precisa ter Código UNO, Unidade de medida e as colunas de preço 18%, 12%, 7%, 4% e EXP.';

            return $analise;
        }

        $porCodigo = [];

        foreach ($planilha['linhas'] as $numero => $celulas) {
            if ($numero <= $linhaCabecalho || trim(implode('', $celulas)) === '') {
                continue;
            }

            $analise['linhas_analisadas']++;
            $codigo = trim((string) ($celulas[$mapa['codigo']] ?? ''));
            $unidade = mb_strtoupper(trim((string) ($celulas[$mapa['unidade']] ?? '')));

            if ($codigo === '' || mb_strlen($codigo) > 40) {
                $analise['recusadas'][] = ['linha' => $numero, 'codigo' => $codigo, 'motivo' => $codigo === '' ? 'sem Código UNO' : 'Código UNO com mais de 40 caracteres'];
                continue;
            }

            $precos = [];

            foreach (self::COLUNAS_PRECO as $coluna) {
                $bruto = trim((string) ($celulas[$mapa['preco_' . $coluna]] ?? ''));

                try {
                    $valor = $xlsx ? self::decimalPlanilha($bruto) : self::decimalCsv($bruto);
                } catch (InvalidArgumentException $e) {
                    $analise['celulas_invalidas'][] = ['linha' => $numero, 'codigo' => $codigo, 'coluna' => $coluna, 'valor' => $bruto, 'motivo' => $e->getMessage()];
                    continue;
                }

                if ($valor !== null && $valor !== '0') {
                    $precos[$coluna] = ['preco' => $valor, 'original' => mb_substr($bruto, 0, 60)];
                }
            }

            $porCodigo[$codigo][] = ['linha' => $numero, 'unidade' => $unidade !== '' ? mb_substr($unidade, 0, 10) : null, 'precos' => $precos];
        }

        foreach ($porCodigo as $codigo => $ocorrencias) {
            $codigo = (string) $codigo;
            $comparavel = static fn (array $o): string => json_encode([$o['unidade'], array_map(static fn ($p) => $p['preco'], $o['precos'])]);
            $assinaturas = array_unique(array_map($comparavel, $ocorrencias));

            if (count($assinaturas) > 1) {
                $analise['conflitos'][] = ['codigo' => $codigo, 'ocorrencias' => $ocorrencias];
                continue;
            }

            if (count($ocorrencias) > 1) {
                $analise['repetidos_iguais'][] = ['codigo' => $codigo, 'linhas' => array_column($ocorrencias, 'linha')];
            }

            $analise['produtos'][$codigo] = ['linha' => $ocorrencias[0]['linha'], 'unidade' => $ocorrencias[0]['unidade'], 'precos' => $ocorrencias[0]['precos']];
        }

        return $analise;
    }

    /**
     * Numero como gravado no XLSX ("2.9557725044225203", "7.0000000000000007E-2")
     * -> decimal em texto, deslocando o expoente sem float. null = vazio.
     */
    public static function decimalPlanilha(string $v): ?string
    {
        if ($v === '') {
            return null;
        }

        if (!preg_match('/^(\d+)(?:\.(\d+))?(?:[eE]([+-]?\d+))?$/', $v, $m)) {
            throw new InvalidArgumentException('valor não numérico "' . $v . '"');
        }

        $digitos = $m[1] . ($m[2] ?? '');
        $ponto = strlen($m[1]) + (int) ($m[3] ?? 0);

        if ($ponto <= 0) {
            $digitos = str_repeat('0', 1 - $ponto) . $digitos;
            $ponto = 1;
        } elseif ($ponto > strlen($digitos)) {
            $digitos = str_pad($digitos, $ponto, '0');
        }

        return self::canonico(substr($digitos, 0, $ponto), substr($digitos, $ponto));
    }

    /** CSV no padrao brasileiro ("2,95" / "1.234,5"). */
    public static function decimalCsv(string $v): ?string
    {
        if ($v === '') {
            return null;
        }

        $n = LeitorRelatorio::numero($v, 20);

        if ($n === null) {
            return null;
        }

        [$i, $f] = array_pad(explode('.', $n), 2, '');

        return self::canonico($i, $f);
    }

    private static function canonico(string $inteiro, string $fracao): string
    {
        $inteiro = ltrim($inteiro, '0') ?: '0';
        $fracao = rtrim($fracao, '0');

        if (strlen($fracao) > 20 || strlen($inteiro) > 10) {
            throw new InvalidArgumentException('valor fora do limite (até 10 dígitos inteiros e 20 casas)');
        }

        return $inteiro . ($fracao !== '' ? '.' . $fracao : '');
    }

    /** @return array{0:int, 1:array<string,int>, 2:array<int,string>} */
    private static function cabecalho(array $linhas): array
    {
        foreach (array_slice($linhas, 0, 20, true) as $numero => $celulas) {
            $mapa = [];

            foreach ($celulas as $indice => $nome) {
                $n = Planilha::normalizarCabecalho((string) $nome);
                $coluna = self::colunaPreco($n);

                match (true) {
                    $n === 'codigo uno' => $mapa['codigo'] ??= $indice,
                    in_array($n, ['unidade de medida', 'unidade'], true) => $mapa['unidade'] ??= $indice,
                    $coluna !== null => $mapa['preco_' . $coluna] ??= $indice,
                    default => null,
                };
            }

            if (!isset($mapa['codigo'])) {
                continue;
            }

            $faltando = [];

            foreach (['unidade' => 'Unidade de medida'] + array_combine(array_map(static fn ($c) => 'preco_' . $c, self::COLUNAS_PRECO), array_map(static fn ($c) => $c === 'EXP' ? 'EXP' : $c . '%', self::COLUNAS_PRECO)) as $campo => $rotulo) {
                if (!isset($mapa[$campo])) {
                    $faltando[] = $rotulo;
                }
            }

            return [$numero, $mapa, $faltando];
        }

        return [0, [], ['Código UNO']];
    }

    /**
     * Reconhece o cabecalho das colunas de preco: "0.18", "18", "18%",
     * "7.0000000000000007E-2" (0,07 gravado pelo Excel), "EXP".
     */
    private static function colunaPreco(string $nome): ?string
    {
        if ($nome === 'exp') {
            return 'EXP';
        }

        $nome = rtrim($nome, '%');

        if (!is_numeric($nome)) {
            return null;
        }

        $valor = (float) $nome;

        foreach (['18', '12', '7', '4'] as $aliquota) {
            // so identifica a coluna (rotulo), nao e calculo de preco
            if (abs($valor - (int) $aliquota / 100) < 1e-9 || abs($valor - (int) $aliquota) < 1e-9) {
                return $aliquota;
            }
        }

        return null;
    }

    /**
     * Confronta com o banco: produtos fora do cadastro, unidade diferente
     * do cadastro e diferencas para a versao vigente mais recente.
     * @return array<string, mixed>
     */
    public static function comparar(array $analise): array
    {
        $produtos = [];

        foreach (Database::connection()->query('SELECT id, codigo_uno, unidade FROM produtos')->fetchAll() as $p) {
            $produtos[(string) $p['codigo_uno']] = $p;
        }

        $saida = ['nao_cadastrados' => [], 'unidade_diferente' => [], 'sem_preco' => [], 'por_coluna' => array_fill_keys(self::COLUNAS_PRECO, 0)];

        foreach ($analise['produtos'] as $codigo => $p) {
            $codigo = (string) $codigo;
            $cad = $produtos[$codigo] ?? null;

            if ($cad === null) {
                $saida['nao_cadastrados'][] = $codigo;
            } elseif ($p['unidade'] !== null && $cad['unidade'] !== null && $p['unidade'] !== $cad['unidade']) {
                $saida['unidade_diferente'][] = ['codigo' => $codigo, 'tabela' => $p['unidade'], 'cadastro' => $cad['unidade']];
            }

            if ($p['precos'] === []) {
                $saida['sem_preco'][] = $codigo;
            }

            foreach (array_keys($p['precos']) as $coluna) {
                $saida['por_coluna'][$coluna]++;
            }
        }

        $saida['mesmo_arquivo'] = TabelaPreco::mesmoArquivo($analise['hash']);
        $saida['versoes_competencia'] = TabelaPreco::daCompetencia($analise['competencia']);
        $saida['comparacao'] = self::compararComVersao($analise);

        return $saida;
    }

    /** Diferencas para a versao mais recente ja gravada (resumo para a previa). */
    private static function compararComVersao(array $analise): ?array
    {
        $anterior = TabelaPreco::atual();

        if ($anterior === null) {
            return null;
        }

        $atuais = TabelaPreco::precosPorCodigo((int) $anterior['id']);
        $alterados = 0;
        $exemplos = [];

        foreach ($analise['produtos'] as $codigo => $p) {
            foreach ($p['precos'] as $coluna => $preco) {
                $antes = $atuais[(string) $codigo][$coluna] ?? null;

                if ($antes !== null && self::normalizar($antes) !== $preco['preco']) {
                    $alterados++;

                    if (count($exemplos) < 20) {
                        $exemplos[] = ['codigo' => (string) $codigo, 'coluna' => $coluna, 'de' => $antes, 'para' => $preco['preco']];
                    }
                }
            }
        }

        $codigosArquivo = array_map('strval', array_keys($analise['produtos']));

        return [
            'tabela' => $anterior,
            'precos_alterados' => $alterados,
            'exemplos' => $exemplos,
            'produtos_novos' => count(array_diff($codigosArquivo, array_map('strval', array_keys($atuais)))),
            'produtos_removidos' => count(array_diff(array_map('strval', array_keys($atuais)), $codigosArquivo)),
        ];
    }

    private static function normalizar(string $v): string
    {
        return str_contains($v, '.') ? rtrim(rtrim($v, '0'), '.') : $v;
    }

    /** @return array<string, int> totais */
    public static function aplicar(array $analise, ?string $observacao, int $usuarioId, string $ip): array
    {
        return PreviaImportacao::comTrava(static function () use ($analise, $observacao, $usuarioId, $ip): array {
            $cmp = self::comparar($analise);

            if ($cmp['mesmo_arquivo'] !== null && $cmp['mesmo_arquivo']['competencia'] === $analise['competencia']) {
                throw new \RuntimeException('Este mesmo arquivo já foi importado para a competência ' . TabelaPreco::competenciaTexto($analise['competencia']) . '. Nada foi gravado.');
            }

            $totais = Database::transacao(static function (PDO $pdo) use ($analise, $cmp, $observacao, $usuarioId): array {
                $pdo->prepare("INSERT INTO importacoes (tipo, arquivo_nome, arquivo_hash, status, usuario_id) VALUES ('tabela_precos', ?, ?, 'gravando', ?)")
                    ->execute([mb_substr($analise['arquivo'], 0, 255), $analise['hash'], $usuarioId]);
                $importacaoId = (int) $pdo->lastInsertId();
                $pdo->prepare('INSERT INTO tabelas_preco (competencia, importacao_id, observacao) VALUES (?, ?, ?)')
                    ->execute([$analise['competencia'], $importacaoId, $observacao]);
                $tabelaId = (int) $pdo->lastInsertId();

                $produtos = array_column($pdo->query('SELECT id, codigo_uno FROM produtos')->fetchAll(), 'id', 'codigo_uno');
                $ins = $pdo->prepare('INSERT INTO tabela_preco_itens (tabela_preco_id, produto_id, produto_codigo, unidade, coluna, preco, preco_original) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $precos = 0;

                foreach ($analise['produtos'] as $codigo => $p) {
                    foreach ($p['precos'] as $coluna => $preco) {
                        $ins->execute([$tabelaId, $produtos[(string) $codigo] ?? null, (string) $codigo, $p['unidade'], (string) $coluna, $preco['preco'], $preco['original']]);
                        $precos++;
                    }
                }

                $pendencias = 0;
                $abrir = static function (string $tipo, string $chave, string $descricao, array $extra) use (&$pendencias, $importacaoId): void {
                    if (Pendencia::abrir($tipo, $chave, $descricao, $extra, $importacaoId)) {
                        $pendencias++;
                    }
                };
                $comp = TabelaPreco::competenciaTexto($analise['competencia']);

                foreach ($cmp['nao_cadastrados'] as $codigo) {
                    $abrir('produto_nao_localizado', 'produto:' . $codigo, 'Produto ' . $codigo . ' está na tabela de preços ' . $comp . ' e não está cadastrado. O preço foi gravado com o código e é ligado ao produto quando ele for cadastrado.', ['produto_codigo' => $codigo]);
                }

                foreach ($cmp['unidade_diferente'] as $u) {
                    $abrir('unidade_incompativel', 'tabela:' . $tabelaId . ':' . $u['codigo'], 'Na tabela de preços ' . $comp . ' o produto ' . $u['codigo'] . ' está em ' . $u['tabela'] . ', mas no cadastro está em ' . $u['cadastro'] . '.', [
                        'produto_id' => $produtos[$u['codigo']] ?? null, 'produto_codigo' => $u['codigo'], 'documento' => 'Tabela ' . $analise['competencia'],
                    ]);
                }

                foreach ($analise['celulas_invalidas'] as $c) {
                    $abrir('erro_leitura', 'tabela:' . $tabelaId . ':' . $c['codigo'] . ':' . $c['coluna'], 'Tabela de preços ' . $comp . ', linha ' . $c['linha'] . ': preço da coluna ' . $c['coluna'] . ' do produto ' . $c['codigo'] . ' está inválido ("' . $c['valor'] . '") e não foi gravado.', [
                        'produto_id' => $produtos[$c['codigo']] ?? null, 'produto_codigo' => $c['codigo'], 'documento' => 'Tabela ' . $analise['competencia'], 'dados' => $c,
                    ]);
                }

                foreach ($analise['conflitos'] as $c) {
                    $abrir('dados_inconsistentes', 'tabela:' . $tabelaId . ':conflito:' . $c['codigo'], 'Tabela de preços ' . $comp . ': o produto ' . $c['codigo'] . ' aparece nas linhas ' . implode(', ', array_column($c['ocorrencias'], 'linha')) . ' com preços/unidade diferentes. Nenhum preço dele foi gravado nesta versão.', [
                        'produto_id' => $produtos[$c['codigo']] ?? null, 'produto_codigo' => $c['codigo'], 'documento' => 'Tabela ' . $analise['competencia'], 'dados' => $c,
                    ]);
                }

                $resumo = [
                    'aba' => $analise['aba'],
                    'competencia' => $analise['competencia'],
                    'tabela_preco_id' => $tabelaId,
                    'produtos' => count($analise['produtos']),
                    'precos' => $precos,
                    'por_coluna' => $cmp['por_coluna'],
                    'sem_preco' => count($cmp['sem_preco']),
                    'nao_cadastrados' => $cmp['nao_cadastrados'],
                    'unidade_diferente' => $cmp['unidade_diferente'],
                    'celulas_invalidas' => $analise['celulas_invalidas'],
                    'conflitos' => array_map(static fn ($c) => ['codigo' => $c['codigo'], 'linhas' => array_column($c['ocorrencias'], 'linha')], $analise['conflitos']),
                    'repetidos_iguais' => $analise['repetidos_iguais'],
                    'recusadas' => $analise['recusadas'],
                ];

                $pdo->prepare(
                    "UPDATE importacoes SET status = 'concluida', linhas_analisadas = ?, novos = ?, duplicados_ignorados = ?, atualizados = 0, com_pendencia = ?, erros = ?, resumo = ?, concluida_em = NOW() WHERE id = ?"
                )->execute([
                    $analise['linhas_analisadas'], count($analise['produtos']), count($analise['repetidos_iguais']), $pendencias,
                    count($analise['recusadas']) + count($analise['celulas_invalidas']) + count($analise['conflitos']), json_encode($resumo, JSON_UNESCAPED_UNICODE), $importacaoId,
                ]);

                return ['importacao_id' => $importacaoId, 'tabela_preco_id' => $tabelaId, 'produtos' => count($analise['produtos']), 'precos' => $precos, 'pendencias' => $pendencias];
            });

            LogOperacao::registrar($usuarioId, 'importacao_tabela_precos', 'tabela_preco:' . $totais['tabela_preco_id'], $totais + ['competencia' => $analise['competencia'], 'arquivo' => $analise['arquivo']], $ip);

            return $totais;
        });
    }
}
