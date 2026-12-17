<?php

declare(strict_types=1);

namespace Neo\Core;

use Neo\Models\Alteracao;
use Neo\Models\Familia;
use Neo\Models\LogOperacao;
use Neo\Models\Produto;
use PDO;

/**
 * Cadastro de produtos a partir da planilha "TABELA E PRODUTOS" (aba
 * "TABELA DE PREÇOS"). So o cadastro: codigo, descricao, unidade,
 * agrupamento, secao e familia. Os PRECOS tem importacao propria
 * (ImportadorTabelaPrecos, por competencia).
 *
 * Familia (regra da Neocable): SUBGRUPO 02; quando o SUBGRUPO e NU,
 * SUBGRUPO 02 + SECAO (Familia::chaveDe).
 *
 * Fluxo: analisar() le e valida, sem gravar nada, e guarda a analise
 * para a previa; aplicar() grava so depois da confirmacao, numa
 * transacao, comparando de novo com o banco no momento da gravacao.
 *
 * Regras:
 * - colunas obrigatorias por nome (sem adivinhar posicao);
 * - unidade so MT ou KG; outra unidade = linha recusada;
 * - codigo repetido no arquivo com dados IGUAIS = entra uma vez;
 *   com dados DIFERENTES = conflito, o codigo nao e gravado;
 * - produto ja cadastrado com dados diferentes = alteracao mostrada
 *   campo a campo, aplicada so se o usuario marcar;
 * - produto cadastrado que nao esta no arquivo = apenas informado
 *   (nada e excluido ou inativado).
 */
final class ImportadorCadastroProdutos
{
    public const ABA = 'TABELA DE PREÇOS';

    /** campo => nomes aceitos no cabecalho (normalizados, sem acento). */
    private const COLUNAS = [
        'codigo_uno' => ['codigo uno'],
        'descricao_tecnica' => ['descricao tecnica', 'descricao tenica'],
        'unidade' => ['unidade de medida', 'unidade'],
        'secao' => ['secao'],
        'subgrupo' => ['subgrupo'],
        'subgrupo_02' => ['subgrupo 02'],
    ];

    private const OPCIONAIS = ['tabela_preco_grupo' => ['tabela preco']];

    /** Campos do cadastro vindos do arquivo, como aparecem na previa. */
    public const ROTULOS = [
        'descricao_tecnica' => 'Descrição técnica',
        'unidade' => 'Unidade',
        'tabela_preco_grupo' => 'Tabela preço (agrupamento)',
        'secao' => 'Seção (bitola)',
        'familia' => 'Família',
    ];

    public static function pasta(): string
    {
        $pasta = dirname(__DIR__, 2) . '/storage/importacoes';

        if (!is_dir($pasta)) {
            mkdir($pasta, 0750, true);
        }

        return $pasta;
    }

    /** @return array<string, mixed> analise (sem gravar nada) */
    public static function analisar(string $caminho, string $nomeOriginal): array
    {
        $planilha = Planilha::ler($caminho, $nomeOriginal, self::ABA);
        [$linhaCabecalho, $mapa, $faltando] = self::localizarCabecalho($planilha['linhas']);

        $analise = [
            'arquivo' => $nomeOriginal,
            'hash' => hash_file('sha256', $caminho),
            'aba' => $planilha['aba'],
            'abas' => $planilha['abas'],
            'erro_estrutura' => null,
            'linhas_analisadas' => 0,
            'produtos' => [],
            'recusadas' => [],
            'repetidos_iguais' => [],
            'conflitos' => [],
        ];

        if ($faltando !== []) {
            $analise['erro_estrutura'] = 'Colunas obrigatórias não encontradas na aba "' . $planilha['aba'] . '": ' . implode(', ', $faltando)
                . '. Confira se é a planilha de produtos do UNO e se o cabeçalho não foi alterado.';

            return $analise;
        }

        $porCodigo = [];

        foreach ($planilha['linhas'] as $numero => $celulas) {
            if ($numero <= $linhaCabecalho || implode('', $celulas) === '') {
                continue;
            }

            $analise['linhas_analisadas']++;
            $v = static fn (string $campo): string => isset($mapa[$campo]) ? trim(preg_replace('/\s+/u', ' ', $celulas[$mapa[$campo]] ?? '') ?? '') : '';
            $codigo = $v('codigo_uno');
            $unidade = mb_strtoupper($v('unidade'));

            $motivo = match (true) {
                $codigo === '' => 'sem Código UNO',
                mb_strlen($codigo) > 40 => 'Código UNO com mais de 40 caracteres',
                $unidade === '' => 'sem unidade de medida',
                !isset(Produto::UNIDADES[$unidade]) => 'unidade "' . $unidade . '" não reconhecida (aceitas: MT e KG)',
                default => null,
            };

            if ($motivo !== null) {
                $analise['recusadas'][] = ['linha' => $numero, 'codigo' => $codigo, 'motivo' => $motivo];
                continue;
            }

            $familia = Familia::chaveDe($v('secao'), $v('subgrupo'), $v('subgrupo_02'));
            $porCodigo[$codigo][] = [
                'linha' => $numero,
                'dados' => [
                    'descricao_tecnica' => mb_substr($v('descricao_tecnica'), 0, 500) ?: null,
                    'unidade' => $unidade,
                    'tabela_preco_grupo' => mb_substr($v('tabela_preco_grupo'), 0, 160) ?: null,
                    'secao' => mb_substr($v('secao'), 0, 60) ?: null,
                    // familia so quando os campos da regra vierem preenchidos
                    'familia' => $familia,
                ],
            ];
        }

        foreach ($porCodigo as $codigo => $ocorrencias) {
            $primeira = $ocorrencias[0]['dados'];
            $diferentes = [];

            foreach (array_slice($ocorrencias, 1) as $o) {
                foreach ($primeira as $campo => $valor) {
                    if ($o['dados'][$campo] !== $valor) {
                        $diferentes[$campo] = true;
                    }
                }
            }

            if ($diferentes !== []) {
                $analise['conflitos'][] = [
                    'codigo' => $codigo,
                    'campos' => array_keys($diferentes),
                    'ocorrencias' => $ocorrencias,
                ];
                continue;
            }

            if (count($ocorrencias) > 1) {
                $analise['repetidos_iguais'][] = ['codigo' => $codigo, 'linhas' => array_column($ocorrencias, 'linha')];
            }

            $analise['produtos'][$codigo] = $primeira + ['linha' => $ocorrencias[0]['linha']];
        }

        return $analise + self::comparar($analise['produtos']);
    }

    /**
     * Compara com o banco agora. @param array<string, array> $produtos
     * @return array{novos: array<int, string>, iguais: array<int, string>, alterados: array<string, array>, fora_do_arquivo: array<int, string>, familias_novas: array<int, array>}
     */
    public static function comparar(array $produtos): array
    {
        $banco = Produto::todosPorCodigo();
        $saida = ['novos' => [], 'iguais' => [], 'alterados' => [], 'fora_do_arquivo' => [], 'familias_novas' => []];
        $familiasNovas = [];
        $existentes = [];

        foreach (Familia::todas() as $f) {
            $existentes[$f['secao'] . '|' . $f['subgrupo'] . '|' . $f['subgrupo_02']] = true;
        }

        foreach ($produtos as $codigo => $p) {
            if ($p['familia'] !== null && !isset($existentes[implode('|', $p['familia'])])) {
                $familiasNovas[implode('|', $p['familia'])] = $p['familia'];
            }

            if (!isset($banco[$codigo])) {
                $saida['novos'][] = (string) $codigo;
                continue;
            }

            $atual = $banco[$codigo];
            $atualComparavel = [
                'descricao_tecnica' => $atual['descricao_tecnica'],
                'unidade' => $atual['unidade'],
                'tabela_preco_grupo' => $atual['tabela_preco_grupo'],
                'secao' => $atual['secao'],
                'familia' => $atual['familia_id'] !== null ? [$atual['familia_secao'], $atual['subgrupo'], $atual['subgrupo_02']] : null,
            ];
            $mudou = [];

            foreach ($atualComparavel as $campo => $valorAtual) {
                if ($valorAtual !== $p[$campo]) {
                    $mudou[$campo] = ['de' => $valorAtual, 'para' => $p[$campo]];
                }
            }

            if ($mudou === []) {
                $saida['iguais'][] = (string) $codigo;
            } else {
                $saida['alterados'][(string) $codigo] = $mudou;
            }
        }

        $saida['fora_do_arquivo'] = array_values(array_map('strval', array_diff(array_keys($banco), array_map('strval', array_keys($produtos)))));
        $saida['familias_novas'] = array_values($familiasNovas);

        return $saida;
    }

    /** Guarda a analise para a previa; devolve o token. */
    public static function guardar(array $analise, int $usuarioId): string
    {
        self::limparAntigas();
        $token = bin2hex(random_bytes(16));
        file_put_contents(self::pasta() . '/' . $token . '.json', json_encode($analise + ['usuario_id' => $usuarioId], JSON_UNESCAPED_UNICODE));

        return $token;
    }

    public static function carregar(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }

        $arquivo = self::pasta() . '/' . $token . '.json';

        return is_file($arquivo) ? json_decode((string) file_get_contents($arquivo), true) : null;
    }

    public static function descartar(string $token): void
    {
        if (preg_match('/^[a-f0-9]{32}$/', $token)) {
            @unlink(self::pasta() . '/' . $token . '.json');
        }
    }

    /** Ultima importacao concluida do mesmo arquivo (mesmo SHA-256). */
    public static function importadoAntes(string $hash): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT i.*, u.nome AS usuario_nome FROM importacoes i LEFT JOIN usuarios u ON u.id = i.usuario_id
             WHERE i.tipo = 'cadastro_produtos' AND i.arquivo_hash = ? AND i.status = 'concluida' ORDER BY i.id DESC LIMIT 1"
        );
        $stmt->execute([$hash]);

        return $stmt->fetch() ?: null;
    }

    /**
     * Grava. Compara de novo com o banco (pode ter mudado desde a previa).
     * @return array<string, int> totais gravados
     */
    public static function aplicar(array $analise, bool $atualizarAlterados, int $usuarioId, string $ip): array
    {
        $pdo = Database::connection();

        if ((int) $pdo->query("SELECT GET_LOCK('neo_importacao_produtos', 5)")->fetchColumn() !== 1) {
            throw new \RuntimeException('Já existe uma importação de produtos sendo gravada. Aguarde e tente de novo.');
        }

        try {
            $comparacao = self::comparar($analise['produtos']);

            $totais = Database::transacao(static function (PDO $pdo) use ($analise, $comparacao, $atualizarAlterados, $usuarioId): array {
                $pdo->prepare("INSERT INTO importacoes (tipo, arquivo_nome, arquivo_hash, status, usuario_id) VALUES ('cadastro_produtos', ?, ?, 'gravando', ?)")
                    ->execute([mb_substr($analise['arquivo'], 0, 255), $analise['hash'], $usuarioId]);
                $importacaoId = (int) $pdo->lastInsertId();
                $atuais = Produto::todosPorCodigo();
                $novos = 0;
                $atualizados = 0;

                foreach ($comparacao['novos'] as $codigo) {
                    Produto::criar(self::dadosProduto($codigo, $analise['produtos'][$codigo], null), 'importacao', $usuarioId, $importacaoId);
                    $novos++;
                }

                if ($atualizarAlterados) {
                    foreach (array_keys($comparacao['alterados']) as $codigo) {
                        $atual = $atuais[$codigo];
                        Produto::atualizar($atual, self::dadosProduto((string) $codigo, $analise['produtos'][$codigo], $atual), 'importacao', $usuarioId, $importacaoId);
                        $atualizados++;
                    }
                }

                $resumo = [
                    'aba' => $analise['aba'],
                    'recusadas' => $analise['recusadas'],
                    'conflitos' => array_map(static fn ($c) => ['codigo' => $c['codigo'], 'campos' => $c['campos'], 'linhas' => array_column($c['ocorrencias'], 'linha')], $analise['conflitos']),
                    'repetidos_iguais' => $analise['repetidos_iguais'],
                    'alterados_nao_aplicados' => $atualizarAlterados ? [] : array_keys($comparacao['alterados']),
                    'fora_do_arquivo' => count($comparacao['fora_do_arquivo']),
                    'familias_novas' => count($comparacao['familias_novas']),
                ];

                $pdo->prepare(
                    "UPDATE importacoes SET status = 'concluida', linhas_analisadas = ?, novos = ?, duplicados_ignorados = ?, atualizados = ?, com_pendencia = ?, erros = ?, resumo = ?, concluida_em = NOW() WHERE id = ?"
                )->execute([
                    $analise['linhas_analisadas'], $novos, count($comparacao['iguais']) + count($analise['repetidos_iguais']), $atualizados,
                    count($analise['conflitos']), count($analise['recusadas']), json_encode($resumo, JSON_UNESCAPED_UNICODE), $importacaoId,
                ]);

                return ['importacao_id' => $importacaoId, 'novos' => $novos, 'atualizados' => $atualizados, 'iguais' => count($comparacao['iguais'])];
            });

            LogOperacao::registrar($usuarioId, 'importacao_cadastro_produtos', 'importacao:' . $totais['importacao_id'], $totais + ['arquivo' => $analise['arquivo']], $ip);

            return $totais;
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('neo_importacao_produtos')");
        }
    }

    /** @return array<int, array> importacoes de cadastro de produtos */
    public static function historico(int $limite = 20): array
    {
        return Database::connection()->query(
            "SELECT i.*, u.nome AS usuario_nome FROM importacoes i LEFT JOIN usuarios u ON u.id = i.usuario_id
             WHERE i.tipo = 'cadastro_produtos' ORDER BY i.id DESC LIMIT " . max(1, $limite)
        )->fetchAll();
    }

    /** Dados do produto: do arquivo, mantendo o que o arquivo nao traz (descricao comercial, ativo). */
    private static function dadosProduto(string $codigo, array $p, ?array $atual): array
    {
        return [
            'codigo_uno' => $codigo,
            'descricao_tecnica' => $p['descricao_tecnica'],
            'descricao_comercial' => $atual['descricao_comercial'] ?? null,
            'unidade' => $p['unidade'],
            'tabela_preco_grupo' => $p['tabela_preco_grupo'],
            'secao' => $p['secao'],
            'familia_id' => $p['familia'] !== null ? Familia::garantir(...$p['familia']) : null,
            'ativo' => $atual !== null ? (bool) $atual['ativo'] : true,
        ];
    }

    /** @return array{0:int, 1:array<string,int>, 2:array<int,string>} linha do cabecalho, campo => indice, faltando */
    private static function localizarCabecalho(array $linhas): array
    {
        $todos = self::COLUNAS + self::OPCIONAIS;

        foreach (array_slice($linhas, 0, 20, true) as $numero => $celulas) {
            $normalizadas = array_map([Planilha::class, 'normalizarCabecalho'], $celulas);

            if (!in_array('codigo uno', $normalizadas, true)) {
                continue;
            }

            $mapa = [];

            foreach ($todos as $campo => $aceitos) {
                foreach ($normalizadas as $indice => $nome) {
                    if (in_array($nome, $aceitos, true)) {
                        $mapa[$campo] = $indice;
                        break;
                    }
                }
            }

            $faltando = [];

            foreach (self::COLUNAS as $campo => $aceitos) {
                if (!isset($mapa[$campo])) {
                    $faltando[] = $aceitos[0];
                }
            }

            return [$numero, $mapa, $faltando];
        }

        return [0, [], array_map(static fn ($a) => $a[0], array_values(self::COLUNAS))];
    }

    private static function limparAntigas(): void
    {
        foreach (glob(self::pasta() . '/*.json') ?: [] as $arquivo) {
            if (filemtime($arquivo) < time() - 86400) {
                @unlink($arquivo);
            }
        }
    }
}
