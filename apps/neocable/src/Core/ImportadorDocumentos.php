<?php

declare(strict_types=1);

namespace Neo\Core;

use InvalidArgumentException;
use Neo\Models\Alteracao;
use Neo\Models\LogOperacao;
use Neo\Models\Pendencia;
use PDO;

/**
 * Base dos relatorios do UNO com um documento (pedido ou nota) em varias
 * linhas: cabecalho repetido em cada linha + um item por linha.
 *
 * Fluxo: analisar() le e valida o arquivo sem gravar nada; comparar()
 * confronta com o banco (novos, iguais, divergentes, clientes e produtos
 * desconhecidos); aplicar() grava so apos a confirmacao, com trava e
 * transacao, comparando de novo no momento da gravacao.
 *
 * Duplicidade sem depender da ordem das linhas: cada item tem uma
 * assinatura (SHA-256 dos campos gravados) + ocorrencia (1, 2... para
 * linhas 100% iguais no mesmo documento). Documento igual ao do banco
 * (cabecalho e conjunto de itens) = ignorado. Diferente = divergencia
 * mostrada campo a campo; so e atualizado se o usuario marcar, com
 * historico; senao vira pendencia.
 *
 * Um documento com qualquer linha invalida nao e gravado (evita gravar
 * pedido/nota pela metade) e aparece nos erros.
 */
abstract class ImportadorDocumentos
{
    /** 'vendas' ou 'notas' (importacoes.tipo). */
    abstract public static function tipo(): string;

    abstract public static function nomeDocumento(): string;

    /**
     * Campos do relatorio: campo => [nomes aceitos (normalizados), conversao, nivel].
     * conversao: 'texto:N', 'num:CASAS', 'int', 'data', 'datahora'.
     * nivel: 'documento' (chave), 'cliente', 'cliente_nome', 'cliente_uf', 'cabecalho', 'item'.
     * @return array<string, array{0: array<int,string>, 1: string, 2: string}>
     */
    abstract protected static function campos(): array;

    /** @return array<int, string> campos obrigatorios */
    abstract protected static function obrigatorios(): array;

    /** Coluna que identifica a linha de cabecalho. */
    abstract protected static function marcador(): string;

    /** Tabela e coluna-chave do documento no banco. */
    abstract protected static function tabela(): string;

    abstract protected static function tabelaItens(): string;

    abstract protected static function colunaItemDocumento(): string;

    /** Campo de regras_indicadores (situacao do pedido / NOP) e seu tipo. @return array{0:string, 1:string} */
    abstract protected static function regra(): array;

    /** Busca os documentos do banco pelos codigos. @return array<string, array> codigo => linha (com cliente_codigo) */
    abstract protected static function documentosNoBanco(array $codigos): array;

    /** Insere o documento e devolve o id. */
    abstract protected static function inserirDocumento(PDO $pdo, string $codigo, array $doc, int $clienteId, ?int $grupoId, int $importacaoId): int;

    /** Ajustes depois da gravacao (ex.: ligar notas aos pedidos). */
    protected static function depoisDeGravar(PDO $pdo): void
    {
    }

    /** Calculos por item feitos na analise (ex.: aliquota de ICMS). */
    protected static function enriquecerItem(array $item): array
    {
        return $item;
    }

    /** Alertas por item que dependem do cadastro do produto. */
    protected static function alertaUnidade(array $item, ?array $produto): ?string
    {
        return null;
    }

    // -------------------------------------------------------------------

    /** @return array<string, mixed> */
    public static function analisar(string $caminho, string $nomeOriginal): array
    {
        $planilha = Planilha::ler($caminho, $nomeOriginal);
        $colunas = array_map(static fn ($c) => $c[0], static::campos());
        [$linhaCabecalho, $mapa, $faltando, $opcionais] = LeitorRelatorio::cabecalho($planilha['linhas'], $colunas, static::obrigatorios(), static::marcador());

        // Arquivo com varias abas (ex. FATURAMENTO e RELATORIO DE VENDAS):
        // usa a primeira aba que tem todas as colunas obrigatorias deste relatorio.
        if ($faltando !== [] && count($planilha['abas']) > 1) {
            foreach (array_slice($planilha['abas'], 1) as $outraAba) {
                $outra = Planilha::ler($caminho, $nomeOriginal, $outraAba);
                $achado = LeitorRelatorio::cabecalho($outra['linhas'], $colunas, static::obrigatorios(), static::marcador());

                if ($achado[2] === []) {
                    $planilha = $outra;
                    [$linhaCabecalho, $mapa, $faltando, $opcionais] = $achado;
                    break;
                }
            }
        }

        $analise = [
            'tipo' => static::tipo(),
            'arquivo' => $nomeOriginal,
            'hash' => hash_file('sha256', $caminho),
            'aba' => $planilha['aba'],
            'erro_estrutura' => null,
            'opcionais_ausentes' => $opcionais,
            'linhas_analisadas' => 0,
            'documentos' => [],
            'recusados' => [],
            'linhas_sem_documento' => [],
        ];

        if ($faltando !== []) {
            $analise['erro_estrutura'] = 'Colunas obrigatórias não encontradas: ' . implode(', ', $faltando)
                . '. Confira se é o ' . (static::tipo() === 'vendas' ? 'Relatório de Venda' : 'Relatório de Notas') . ' do UNO e se o cabeçalho não foi alterado.';

            return $analise;
        }

        $docs = [];
        $erros = [];

        foreach ($planilha['linhas'] as $numero => $celulas) {
            if ($numero <= $linhaCabecalho || trim(implode('', $celulas)) === '') {
                continue; // linhas vazias separam documentos no relatorio
            }

            $analise['linhas_analisadas']++;
            [$valores, $problemas] = self::lerLinha($celulas, $mapa, $planilha['numericas'][$numero] ?? [], $planilha['data1904']);
            $codigo = $valores['documento'] ?? null;

            if ($codigo === null) {
                $analise['linhas_sem_documento'][] = ['linha' => $numero, 'motivo' => 'sem ' . static::nomeDocumento()];
                continue;
            }

            $docs[$codigo][] = ['linha' => $numero, 'valores' => $valores];

            if ($problemas !== []) {
                $erros[$codigo][] = 'linha ' . $numero . ': ' . implode('; ', $problemas);
            }
        }

        foreach ($docs as $codigo => $linhas) {
            $codigo = (string) $codigo;
            $motivos = $erros[$codigo] ?? [];
            $primeira = $linhas[0]['valores'];
            $cab = self::parte($primeira, ['cliente', 'cliente_nome', 'cliente_uf', 'cabecalho']);

            foreach (array_slice($linhas, 1) as $l) {
                foreach (self::parte($l['valores'], ['cliente', 'cliente_nome', 'cliente_uf', 'cabecalho']) as $campo => $valor) {
                    if ($valor !== $cab[$campo]) {
                        $motivos[] = 'campo "' . $campo . '" diferente entre as linhas (linha ' . $linhas[0]['linha'] . ': "' . ($cab[$campo] ?? '') . '", linha ' . $l['linha'] . ': "' . ($valor ?? '') . '")';
                    }
                }
            }

            if (($primeira['cliente'] ?? null) === null) {
                $motivos[] = 'sem código do cliente';
            }

            if ($motivos !== []) {
                $analise['recusados'][] = ['documento' => $codigo, 'linhas' => array_column($linhas, 'linha'), 'motivos' => array_values(array_unique($motivos))];
                continue;
            }

            $itens = [];
            $ocorrencias = [];

            foreach ($linhas as $l) {
                $item = self::parte($l['valores'], ['item']);
                $assinatura = hash('sha256', json_encode(array_values($item), JSON_UNESCAPED_UNICODE));
                $ocorrencias[$assinatura] = ($ocorrencias[$assinatura] ?? 0) + 1;
                $itens[] = static::enriquecerItem($item + ['assinatura' => $assinatura, 'ocorrencia' => $ocorrencias[$assinatura], 'linha' => $l['linha']]);
            }

            $analise['documentos'][$codigo] = [
                'cliente' => ['codigo' => $primeira['cliente'], 'nome' => $primeira['cliente_nome'] ?? null, 'uf' => $primeira['cliente_uf'] ?? ($primeira['uf_cliente'] ?? null)],
                'cabecalho' => self::parte($primeira, ['cabecalho']),
                'itens' => $itens,
            ];
        }

        return $analise;
    }

    /** @return array{0: array<string, mixed>, 1: array<int, string>} valores convertidos e problemas */
    private static function lerLinha(array $celulas, array $mapa, array $numericas = [], bool $data1904 = false): array
    {
        $valores = [];
        $problemas = [];

        foreach (static::campos() as $campo => [, $conversao]) {
            $falhou = false;
            $bruto = isset($mapa[$campo]) ? (string) ($celulas[$mapa[$campo]] ?? '') : '';

            try {
                [$tipo, $arg] = array_pad(explode(':', $conversao), 2, '0');

                // Celula numerica do Excel (numero ou data): passa para o padrao do relatorio.
                if (isset($mapa[$campo], $numericas[$mapa[$campo]]) && $bruto !== '') {
                    $bruto = match ($tipo) {
                        'num', 'int' => LeitorRelatorio::numeroExcel($bruto),
                        'data', 'datahora' => LeitorRelatorio::dataExcel($bruto, $data1904),
                        default => LeitorRelatorio::textoExcel($bruto),
                    };
                }

                $valores[$campo] = match ($tipo) {
                    'texto' => LeitorRelatorio::texto($bruto, (int) $arg),
                    'num' => LeitorRelatorio::numero($bruto, (int) $arg),
                    'int' => LeitorRelatorio::inteiro($bruto),
                    'data' => LeitorRelatorio::data($bruto, false),
                    'datahora' => LeitorRelatorio::data($bruto, true),
                    'uf' => self::uf($bruto),
                };
            } catch (InvalidArgumentException $e) {
                $valores[$campo] = null;
                $falhou = true;
                $problemas[] = static::campos()[$campo][0][0] . ': ' . $e->getMessage();
            }

            if (!$falhou && $valores[$campo] === null && in_array($campo, static::obrigatorios(), true)) {
                $problemas[] = static::campos()[$campo][0][0] . ' vazio';
            }
        }

        return [$valores, array_values(array_unique($problemas))];
    }

    private static function uf(string $valor): ?string
    {
        $valor = mb_strtoupper(trim($valor));

        if ($valor === '') {
            return null;
        }

        if (!in_array($valor, Formato::UFS, true)) {
            throw new InvalidArgumentException('UF "' . $valor . '" não reconhecida');
        }

        return $valor;
    }

    /** @return array<string, mixed> campos dos niveis pedidos (na ordem de campos()) */
    private static function parte(array $valores, array $niveis): array
    {
        $saida = [];

        foreach (static::campos() as $campo => [, , $nivel]) {
            if (in_array($nivel, $niveis, true)) {
                $saida[$campo] = $valores[$campo] ?? null;
            }
        }

        return $saida;
    }

    // -------------------------------------------------------------------

    /**
     * Confronta a analise com o banco agora (sem gravar).
     * @return array<string, mixed>
     */
    public static function comparar(array $analise): array
    {
        $codigos = array_map('strval', array_keys($analise['documentos']));
        $banco = static::documentosNoBanco($codigos);
        $itensBanco = self::itensNoBanco(array_column($banco, 'id'));
        $clientes = self::clientesPorCodigo(array_values(array_unique(array_map(static fn ($d) => (string) $d['cliente']['codigo'], $analise['documentos']))));
        $produtos = self::produtosPorCodigo();
        [$campoRegra, $tipoRegra] = static::regra();
        $regras = self::regras($tipoRegra);

        $saida = [
            'novos' => [], 'iguais' => [], 'divergentes' => [],
            'clientes_novos' => [], 'produtos_nao_localizados' => [], 'unidade_alertas' => [],
            'icms' => ['identificada' => 0, 'nao_identificada' => []], 'regras' => [],
            'itens_novos' => 0,
        ];

        foreach ($analise['documentos'] as $codigo => $doc) {
            $codigo = (string) $codigo;
            $clienteCodigo = (string) $doc['cliente']['codigo'];

            if (!isset($clientes[$clienteCodigo])) {
                $saida['clientes_novos'][$clienteCodigo] = ['nome' => $doc['cliente']['nome'], 'uf' => $doc['cliente']['uf']];
            }

            $valorRegra = (string) ($doc['cabecalho'][$campoRegra] ?? '');

            if ($valorRegra !== '') {
                $saida['regras'][$valorRegra] ??= ['documentos' => 0, 'configurada' => isset($regras[$valorRegra]), 'conta' => (bool) ($regras[$valorRegra] ?? false)];
                $saida['regras'][$valorRegra]['documentos']++;
            }

            $verificarItens = !isset($banco[$codigo]);

            if (isset($banco[$codigo])) {
                $diff = self::diferenca($banco[$codigo], $doc, $itensBanco[(int) $banco[$codigo]['id']] ?? []);

                if ($diff === null) {
                    $saida['iguais'][] = $codigo;
                } else {
                    $saida['divergentes'][$codigo] = $diff;
                    $verificarItens = true;
                }
            } else {
                $saida['novos'][] = $codigo;
                $saida['itens_novos'] += count($doc['itens']);
            }

            if (!$verificarItens) {
                continue;
            }

            foreach ($doc['itens'] as $item) {
                $produto = $produtos[$item['produto_codigo']] ?? null;

                if ($produto === null) {
                    $saida['produtos_nao_localizados'][$item['produto_codigo']] = ($saida['produtos_nao_localizados'][$item['produto_codigo']] ?? 0) + 1;
                }

                $alerta = static::alertaUnidade($item, $produto);

                if ($alerta !== null) {
                    $saida['unidade_alertas'][] = ['documento' => $codigo, 'linha' => $item['linha'], 'produto' => $item['produto_codigo'], 'motivo' => $alerta];
                }

                if (isset($item['aliquota_status'])) {
                    if ($item['aliquota_status'] === 'identificada') {
                        $saida['icms']['identificada']++;
                    } else {
                        $saida['icms']['nao_identificada'][] = ['documento' => $codigo, 'linha' => $item['linha'], 'produto' => $item['produto_codigo'], 'total' => $item['total_sem_ipi'], 'icms' => $item['valor_icms'], 'motivo' => $item['aliquota_motivo'] ?? ''];
                    }
                }
            }
        }

        ksort($saida['regras'], SORT_STRING);

        return $saida;
    }

    /** null = igual. @return array{cabecalho: array, adicionados: array, removidos: array}|null */
    private static function diferenca(array $noBanco, array $doc, array $itensBanco): ?array
    {
        $cabecalho = [];
        $atual = ['cliente' => $noBanco['cliente_codigo']] + array_intersect_key($noBanco, $doc['cabecalho']);
        $novo = ['cliente' => (string) $doc['cliente']['codigo']] + $doc['cabecalho'];

        foreach ($novo as $campo => $valor) {
            if (self::normalizar($atual[$campo] ?? null) !== self::normalizar($valor)) {
                $cabecalho[$campo] = ['de' => $atual[$campo] ?? null, 'para' => $valor];
            }
        }

        $chave = static fn (array $i): string => $i['assinatura'] . '#' . $i['ocorrencia'];
        $banco = [];

        foreach ($itensBanco as $i) {
            $banco[$chave($i)] = $i;
        }

        $arquivo = [];

        foreach ($doc['itens'] as $i) {
            $arquivo[$chave($i)] = $i;
        }

        $resumo = static fn (array $i): array => ['produto' => $i['produto_codigo'], 'quantidade' => $i['quantidade'], 'total' => $i['total_sem_ipi'] ?? null, 'assinatura' => $i['assinatura'], 'ocorrencia' => (int) $i['ocorrencia']];
        $adicionados = array_values(array_map($resumo, array_diff_key($arquivo, $banco)));
        $removidos = array_values(array_map($resumo, array_diff_key($banco, $arquivo)));

        if ($cabecalho === [] && $adicionados === [] && $removidos === []) {
            return null;
        }

        return ['cabecalho' => $cabecalho, 'adicionados' => $adicionados, 'removidos' => $removidos];
    }

    private static function normalizar(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }

        $v = (string) $v;

        if (preg_match('/^\d+\.\d+$/', $v)) {
            $v = rtrim(rtrim($v, '0'), '.');
        }

        return $v;
    }

    /** @return array<int, array<int, array>> documento_id => itens (assinatura, ocorrencia, produto, qtd, total) */
    private static function itensNoBanco(array $ids): array
    {
        $saida = [];
        $coluna = static::colunaItemDocumento();

        foreach (array_chunk($ids, 500) as $lote) {
            $stmt = Database::connection()->prepare(
                "SELECT id, {$coluna} AS doc, assinatura, ocorrencia, produto_codigo, quantidade, total_sem_ipi FROM " . static::tabelaItens()
                . " WHERE {$coluna} IN (" . implode(',', array_fill(0, count($lote), '?')) . ')'
            );
            $stmt->execute($lote);

            foreach ($stmt->fetchAll() as $i) {
                $saida[(int) $i['doc']][] = $i;
            }
        }

        return $saida;
    }

    /** @return array<string, array{id:int, grupo_economico_id:?int}> */
    private static function clientesPorCodigo(array $codigos): array
    {
        $saida = [];

        foreach (array_chunk($codigos, 500) as $lote) {
            $stmt = Database::connection()->prepare(
                'SELECT id, codigo_uno, grupo_economico_id FROM clientes WHERE codigo_uno IN (' . implode(',', array_fill(0, count($lote), '?')) . ')'
            );
            $stmt->execute($lote);

            foreach ($stmt->fetchAll() as $c) {
                $saida[(string) $c['codigo_uno']] = ['id' => (int) $c['id'], 'grupo_economico_id' => $c['grupo_economico_id'] !== null ? (int) $c['grupo_economico_id'] : null];
            }
        }

        return $saida;
    }

    /** @return array<string, array{id:int, unidade:?string}> */
    private static function produtosPorCodigo(): array
    {
        $saida = [];

        foreach (Database::connection()->query('SELECT id, codigo_uno, unidade FROM produtos')->fetchAll() as $p) {
            $saida[(string) $p['codigo_uno']] = ['id' => (int) $p['id'], 'unidade' => $p['unidade']];
        }

        return $saida;
    }

    /** @return array<string, int> valor => conta (0/1) */
    private static function regras(string $tipo): array
    {
        $stmt = Database::connection()->prepare('SELECT valor, conta_nos_indicadores FROM regras_indicadores WHERE tipo = ?');
        $stmt->execute([$tipo]);

        return array_map('intval', array_column($stmt->fetchAll(), 'conta_nos_indicadores', 'valor'));
    }

    // -------------------------------------------------------------------

    /** Ultima importacao concluida do mesmo arquivo (mesmo SHA-256). */
    public static function importadoAntes(string $hash): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT i.*, u.nome AS usuario_nome FROM importacoes i LEFT JOIN usuarios u ON u.id = i.usuario_id
             WHERE i.tipo = ? AND i.arquivo_hash = ? AND i.status = 'concluida' ORDER BY i.id DESC LIMIT 1"
        );
        $stmt->execute([static::tipo(), $hash]);

        return $stmt->fetch() ?: null;
    }

    /**
     * Grava (depois da confirmacao). @return array<string, int> totais
     */
    public static function aplicar(array $analise, bool $atualizarDivergentes, int $usuarioId, string $ip): array
    {
        return PreviaImportacao::comTrava(static function () use ($analise, $atualizarDivergentes, $usuarioId, $ip): array {
            $cmp = static::comparar($analise);
            $totais = Database::transacao(static fn (PDO $pdo): array => static::gravar($pdo, $analise, $cmp, $atualizarDivergentes, $usuarioId));
            LogOperacao::registrar($usuarioId, 'importacao_' . static::tipo(), 'importacao:' . $totais['importacao_id'], $totais + ['arquivo' => $analise['arquivo']], $ip);

            return $totais;
        });
    }

    private static function gravar(PDO $pdo, array $analise, array $cmp, bool $atualizar, int $usuarioId): array
    {
        $tipo = static::tipo();
        $pdo->prepare("INSERT INTO importacoes (tipo, arquivo_nome, arquivo_hash, status, usuario_id) VALUES (?, ?, ?, 'gravando', ?)")
            ->execute([$tipo, mb_substr($analise['arquivo'], 0, 255), $analise['hash'], $usuarioId]);
        $importacaoId = (int) $pdo->lastInsertId();
        $pendencias = 0;
        $abrir = static function (string $t, string $chave, string $descricao, array $extra) use (&$pendencias, $importacaoId): void {
            if (Pendencia::abrir($t, $chave, $descricao, $extra, $importacaoId)) {
                $pendencias++;
            }
        };

        // Clientes desconhecidos: cadastro provisorio (sem grupo, CNPJ ou frete).
        $clientesCriados = [];

        foreach ($cmp['clientes_novos'] as $codigo => $c) {
            $codigo = (string) $codigo;
            $nome = $c['nome'] ?? ('Cliente ' . $codigo);
            $pdo->prepare("INSERT INTO clientes (codigo_uno, razao_social, uf, cadastro_status) VALUES (?, ?, ?, 'provisorio')")
                ->execute([$codigo, mb_substr($nome, 0, 190), $c['uf']]);
            $id = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO cliente_grupo_historico (cliente_id, grupo_economico_id, vigente_desde, alterado_por) VALUES (?, NULL, NOW(), ?)')->execute([$id, $usuarioId]);
            $pdo->prepare('INSERT INTO cliente_frete_historico (cliente_id, percentual_frete, vigente_desde, alterado_por) VALUES (?, NULL, NOW(), ?)')->execute([$id, $usuarioId]);
            Alteracao::registrar('cliente', $id, [], ['codigo_uno' => $codigo, 'razao_social' => $nome, 'uf' => $c['uf']], 'importacao', $usuarioId, $importacaoId);
            $abrir('cliente_nao_cadastrado', 'cliente:' . $codigo, 'Cliente ' . $codigo . ' (' . $nome . ') veio no relatório e não estava cadastrado. Foi criado como provisório: complete CNPJ, grupo econômico e % de frete.', ['cliente_id' => $id, 'dados' => ['codigo' => $codigo, 'nome' => $nome, 'uf' => $c['uf']]]);
            $clientesCriados[] = $codigo;
        }

        $clientes = self::clientesPorCodigo(array_values(array_unique(array_map(static fn ($d) => (string) $d['cliente']['codigo'], $analise['documentos']))));
        $produtos = self::produtosPorCodigo();
        $inserirItem = self::preparaInsercaoItem($pdo);
        $itensGravados = 0;
        $gravarItens = static function (int $docId, string $codigo, array $itens, ?int $clienteId) use ($inserirItem, $produtos, $importacaoId, $abrir, &$itensGravados): void {
            foreach ($itens as $item) {
                $produto = $produtos[$item['produto_codigo']] ?? null;
                $inserirItem($docId, $item, $produto['id'] ?? null, $importacaoId);
                $itensGravados++;
                $ref = static::tipo() . ':' . $codigo . ':' . substr($item['assinatura'], 0, 16) . ':' . $item['ocorrencia'];

                if ($produto === null) {
                    $abrir('produto_nao_localizado', 'produto:' . $item['produto_codigo'], 'Produto ' . $item['produto_codigo'] . ' aparece nos relatórios e não está cadastrado. Os itens ficam gravados com o código e são ligados ao produto quando ele for cadastrado.', ['produto_codigo' => $item['produto_codigo'], 'documento' => $codigo]);
                }

                $alerta = static::alertaUnidade($item, $produto);

                if ($alerta !== null) {
                    $abrir('unidade_incompativel', 'unidade:' . $ref, $alerta, ['documento' => $codigo, 'cliente_id' => $clienteId, 'produto_id' => $produto['id'] ?? null, 'produto_codigo' => $item['produto_codigo'], 'dados' => ['linha' => $item['linha']]]);
                }

                if (($item['aliquota_status'] ?? null) === 'nao_identificada') {
                    $abrir('icms_nao_identificado', 'icms:' . $ref, 'ICMS do item ' . $item['produto_codigo'] . ' (' . static::nomeDocumento() . ' ' . $codigo . '): ' . ($item['aliquota_motivo'] ?? 'nenhuma alíquota bate exatamente') . '.', [
                        'documento' => $codigo, 'cliente_id' => $clienteId, 'produto_id' => $produto['id'] ?? null, 'produto_codigo' => $item['produto_codigo'],
                        'valor' => $item['total_sem_ipi'], 'dados' => ['linha' => $item['linha'], 'total_sem_ipi' => $item['total_sem_ipi'], 'valor_icms' => $item['valor_icms']],
                    ]);
                }
            }
        };

        $novos = 0;

        foreach ($cmp['novos'] as $codigo) {
            $doc = $analise['documentos'][$codigo];
            $cliente = $clientes[(string) $doc['cliente']['codigo']];
            $docId = static::inserirDocumento($pdo, (string) $codigo, $doc, $cliente['id'], $cliente['grupo_economico_id'], $importacaoId);
            $gravarItens($docId, (string) $codigo, $doc['itens'], $cliente['id']);
            $novos++;
        }

        $atualizados = 0;
        $naoAplicados = [];
        $banco = static::documentosNoBanco(array_map('strval', array_keys($cmp['divergentes'])));

        foreach ($cmp['divergentes'] as $codigo => $diff) {
            $codigo = (string) $codigo;
            $doc = $analise['documentos'][$codigo];
            $atual = $banco[$codigo];
            $cliente = $clientes[(string) $doc['cliente']['codigo']];

            if (!$atualizar) {
                $naoAplicados[] = $codigo;
                $abrir('divergencia_reimportacao', $tipo . ':' . $codigo . ':' . substr(hash('sha256', json_encode($diff)), 0, 16), static::nomeDocumento() . ' ' . $codigo . ' veio diferente do que está gravado e não foi atualizado. Reimporte marcando "atualizar" para aplicar, ou descarte com justificativa.', [
                    'documento' => $codigo, 'cliente_id' => $cliente['id'], 'dados' => $diff,
                ]);
                continue;
            }

            self::atualizarDocumento($pdo, $atual, $doc, $diff, $cliente, $importacaoId, $usuarioId);
            $adicionar = [];
            $chaves = array_flip(array_map(static fn ($i) => $i['assinatura'] . '#' . $i['ocorrencia'], $diff['adicionados']));

            foreach ($doc['itens'] as $item) {
                if (isset($chaves[$item['assinatura'] . '#' . $item['ocorrencia']])) {
                    $adicionar[] = $item;
                }
            }

            $apagar = $pdo->prepare('DELETE FROM ' . static::tabelaItens() . ' WHERE ' . static::colunaItemDocumento() . ' = ? AND assinatura = ? AND ocorrencia = ?');

            foreach ($diff['removidos'] as $r) {
                $apagar->execute([$atual['id'], $r['assinatura'], $r['ocorrencia']]);
            }

            $gravarItens((int) $atual['id'], $codigo, $adicionar, $cliente['id']);

            if ($diff['adicionados'] !== [] || $diff['removidos'] !== []) {
                $antes = count($doc['itens']) - count($diff['adicionados']) + count($diff['removidos']);
                Alteracao::registrar(self::entidade(), (int) $atual['id'], ['itens' => $antes . ' itens'], ['itens' => count($doc['itens']) . ' itens (' . count($diff['adicionados']) . ' incluídos, ' . count($diff['removidos']) . ' removidos)'], 'importacao', $usuarioId, $importacaoId);
            }

            $atualizados++;
        }

        // Erros de leitura ficam na central para acompanhamento.
        foreach ($analise['recusados'] as $r) {
            $abrir('erro_leitura', 'erro:' . $tipo . ':' . $r['documento'] . ':' . substr(hash('sha256', json_encode($r['motivos'])), 0, 16), static::nomeDocumento() . ' ' . $r['documento'] . ' não foi importado: ' . implode(' | ', array_slice($r['motivos'], 0, 5)), ['documento' => $r['documento'], 'dados' => $r]);
        }

        // Situacoes / NOPs vistas: entram na configuracao sem contar (o gestor decide).
        [, $tipoRegra] = static::regra();
        $regra = $pdo->prepare('INSERT IGNORE INTO regras_indicadores (tipo, valor, conta_nos_indicadores) VALUES (?, ?, 0)');

        foreach (array_keys($cmp['regras']) as $valor) {
            $regra->execute([$tipoRegra, mb_substr((string) $valor, 0, 60)]);
        }

        static::depoisDeGravar($pdo);

        $resumo = [
            'aba' => $analise['aba'],
            'itens_gravados' => $itensGravados,
            'iguais' => count($cmp['iguais']),
            'divergentes_nao_aplicados' => $naoAplicados,
            'atualizados' => $atualizar ? array_map('strval', array_keys($cmp['divergentes'])) : [],
            'clientes_criados' => $clientesCriados,
            'produtos_nao_localizados' => array_map('strval', array_keys($cmp['produtos_nao_localizados'])),
            'unidade_alertas' => count($cmp['unidade_alertas']),
            'icms_identificada' => $cmp['icms']['identificada'],
            'icms_nao_identificada' => count($cmp['icms']['nao_identificada']),
            'recusados' => array_slice($analise['recusados'], 0, 200),
            'linhas_sem_documento' => array_slice($analise['linhas_sem_documento'], 0, 200),
            'regras' => $cmp['regras'],
            'opcionais_ausentes' => $analise['opcionais_ausentes'],
        ];

        $pdo->prepare(
            "UPDATE importacoes SET status = 'concluida', linhas_analisadas = ?, novos = ?, duplicados_ignorados = ?, atualizados = ?, com_pendencia = ?, erros = ?, resumo = ?, concluida_em = NOW() WHERE id = ?"
        )->execute([
            $analise['linhas_analisadas'], $novos, count($cmp['iguais']), $atualizados, $pendencias,
            count($analise['recusados']) + count($analise['linhas_sem_documento']), json_encode($resumo, JSON_UNESCAPED_UNICODE), $importacaoId,
        ]);

        return ['importacao_id' => $importacaoId, 'novos' => $novos, 'iguais' => count($cmp['iguais']), 'atualizados' => $atualizados, 'nao_aplicados' => count($naoAplicados), 'pendencias' => $pendencias, 'itens' => $itensGravados, 'erros' => count($analise['recusados'])];
    }

    public static function entidade(): string
    {
        return static::tipo() === 'vendas' ? 'pedido' : 'nota';
    }

    /** Atualizacao controlada do cabecalho, com historico campo a campo. */
    private static function atualizarDocumento(PDO $pdo, array $atual, array $doc, array $diff, array $cliente, int $importacaoId, int $usuarioId): void
    {
        $sets = ['atualizado_por_importacao_id = ?'];
        $params = [$importacaoId];
        $antes = [];
        $depois = [];

        foreach ($diff['cabecalho'] as $campo => $mud) {
            if ($campo === 'pedido_codigo_uno') {
                $sets[] = 'pedido_id = (SELECT id FROM pedidos WHERE codigo_uno = ?)';
                $params[] = $mud['para'];
            }

            if ($campo === 'cliente') {
                $sets[] = 'cliente_id = ?';
                $sets[] = 'grupo_economico_id = ?';
                array_push($params, $cliente['id'], $cliente['grupo_economico_id']);
            } else {
                $sets[] = $campo . ' = ?';
                $params[] = $mud['para'];
            }

            $antes[$campo] = $mud['de'];
            $depois[$campo] = $mud['para'];
        }

        $params[] = $atual['id'];

        $pdo->prepare('UPDATE ' . static::tabela() . ' SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);
        Alteracao::registrar(self::entidade(), (int) $atual['id'], $antes, $depois, 'importacao', $usuarioId, $importacaoId);
    }

    /** @return callable(int, array, ?int, int): void */
    private static function preparaInsercaoItem(PDO $pdo): callable
    {
        $campos = array_keys(array_filter(static::campos(), static fn ($c) => $c[2] === 'item'));
        $extras = static::tipo() === 'vendas' ? ['aliquota_icms', 'aliquota_status'] : [];
        $colunas = array_merge([static::colunaItemDocumento(), 'produto_id', 'assinatura', 'ocorrencia', 'importacao_id'], $campos, $extras);
        $stmt = $pdo->prepare('INSERT INTO ' . static::tabelaItens() . ' (' . implode(', ', $colunas) . ') VALUES (' . implode(', ', array_fill(0, count($colunas), '?')) . ')');

        return static function (int $docId, array $item, ?int $produtoId, int $importacaoId) use ($stmt, $campos, $extras): void {
            $valores = [$docId, $produtoId, $item['assinatura'], $item['ocorrencia'], $importacaoId];

            foreach (array_merge($campos, $extras) as $c) {
                $valores[] = $item[$c] ?? null;
            }

            $stmt->execute($valores);
        };
    }
}
