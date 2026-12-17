<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;
use Neo\Core\Formato;

/**
 * Propostas comerciais montadas com a tabela de precos vigente.
 *
 * Calculo (exato, em DECIMAL no MySQL):
 *   preco_final = ROUND(preco_tabela x (1 - desconto/100) x (1 + frete/100), 4)
 *   total       = ROUND(quantidade x preco_final, 2)
 *   diferenca para o target (%) = (preco_final - target) / target x 100
 * A coluna de ICMS e escolhida por quem lanca a proposta. Os precos ficam
 * congelados: ao editar, a proposta continua usando a mesma versao da tabela.
 */
final class Proposta
{
    public const MAX_LINHAS = 200;

    private const BASE = "SELECT p.*, u.nome AS usuario_nome, c.codigo_uno AS cliente_codigo,
            (SELECT COUNT(*) FROM proposta_itens i WHERE i.proposta_id = p.id) AS linhas
        FROM propostas p LEFT JOIN usuarios u ON u.id = p.usuario_id LEFT JOIN clientes c ON c.id = p.cliente_id";

    public static function numero(int $id): string
    {
        return str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }

    /**
     * @param ?int $usuarioId null = todas (gestor)
     * @return array{itens: array<int, array>, total: int}
     */
    public static function listar(?int $usuarioId, string $q, int $pagina, int $porPagina = 30): array
    {
        $where = [];
        $params = [];

        if ($usuarioId !== null) {
            $where[] = 'p.usuario_id = ?';
            $params[] = $usuarioId;
        }

        $q = trim($q);

        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $where[] = '(p.cliente_nome LIKE ? OR c.codigo_uno LIKE ? OR LPAD(p.id, 5, \'0\') LIKE ? OR EXISTS (SELECT 1 FROM proposta_itens i WHERE i.proposta_id = p.id AND i.produto_codigo LIKE ?))';
            array_push($params, $like, $like, $like, $like);
        }

        $sqlWhere = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM propostas p LEFT JOIN clientes c ON c.id = p.cliente_id' . $sqlWhere);
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();
        $stmt = $pdo->prepare(self::BASE . $sqlWhere . ' ORDER BY p.id DESC LIMIT ' . $porPagina . ' OFFSET ' . (($pagina - 1) * $porPagina));
        $stmt->execute($params);

        return ['itens' => $stmt->fetchAll(), 'total' => $total];
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(self::BASE . ' WHERE p.id = ?');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    /** @return array<int, array> linhas com a diferenca para o target */
    public static function itens(int $id): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT i.*, CASE WHEN i.preco_target IS NOT NULL AND i.preco_target <> 0
                    THEN ROUND((i.preco_final - i.preco_target) * 100 / i.preco_target, 2) END AS dif_target
             FROM proposta_itens i WHERE i.proposta_id = ? ORDER BY i.ordem, i.id'
        );
        $stmt->execute([$id]);

        return $stmt->fetchAll();
    }

    /** Gestor ve todas; o usuario, as que ele criou. */
    public static function podeAcessar(array $proposta, Usuario $usuario): bool
    {
        return $usuario->ehGestor() || (int) $proposta['usuario_id'] === $usuario->id;
    }

    /** Clientes para escolher na proposta (codigo, nome e % de frete do cadastro). @return array<int, array> */
    public static function clientes(): array
    {
        return Database::connection()->query(
            'SELECT id, codigo_uno, razao_social, percentual_frete FROM clientes WHERE ativo = 1 ORDER BY razao_social'
        )->fetchAll();
    }

    /**
     * Valida, calcula e grava. Lanca \InvalidArgumentException com a mensagem
     * para o usuario. @return int id da proposta
     * @param array{cliente:string, coluna:string, validade:string, condicao:string, observacoes:string} $cab
     * @param array<int, array{codigo:string, quantidade:string, desconto:string, frete:string, target:string}> $linhas
     */
    public static function salvar(?array $existente, array $cab, array $linhas, int $usuarioId): int
    {
        $pdo = Database::connection();

        // cabecalho
        $clienteTexto = trim(preg_replace('/\s+/', ' ', $cab['cliente']) ?? '');

        if ($clienteTexto === '') {
            throw new \InvalidArgumentException('Informe o cliente.');
        }

        $clienteId = null;
        $clienteNome = mb_substr($clienteTexto, 0, 200);

        // "4761 · COPEL ..." (escolhido na lista) liga ao cadastro do cliente
        if (preg_match('/^(\S+) · (.+)$/u', $clienteTexto, $m)) {
            $stmt = $pdo->prepare('SELECT id, razao_social FROM clientes WHERE codigo_uno = ?');
            $stmt->execute([$m[1]]);

            if ($c = $stmt->fetch()) {
                $clienteId = (int) $c['id'];
                $clienteNome = mb_substr((string) $c['razao_social'], 0, 200);
            }
        }

        if (!isset(TabelaPreco::COLUNAS[$cab['coluna']])) {
            throw new \InvalidArgumentException('Escolha a coluna de ICMS da tabela.');
        }

        $validade = trim($cab['validade']);

        if ($validade !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $validade) || strtotime($validade) === false)) {
            throw new \InvalidArgumentException('Validade inválida.');
        }

        if ($existente !== null) {
            if ($existente['tabela_preco_id'] === null) {
                throw new \InvalidArgumentException('A versão da tabela usada nesta proposta não existe mais. Duplique a proposta para montar com a tabela vigente.');
            }

            $tabela = ['id' => (int) $existente['tabela_preco_id'], 'competencia' => (string) $existente['tabela_competencia']];
        } else {
            $tabela = TabelaPreco::vigente();

            if ($tabela === null) {
                throw new \InvalidArgumentException('Nenhuma tabela de preços vigente importada.');
            }
        }

        // linhas
        $validas = [];
        $erros = [];

        foreach (array_values($linhas) as $n => $l) {
            $codigo = mb_strtoupper(trim($l['codigo']));
            $rotulo = 'Linha ' . ($n + 1);

            if ($codigo === '' && trim($l['quantidade'] . $l['desconto'] . $l['frete'] . $l['target']) === '') {
                continue; // linha vazia
            }

            if ($codigo === '') {
                $erros[] = $rotulo . ': informe o código.';
                continue;
            }

            // "1.000" sem virgula e ambiguo (mil ou um): pede o formato claro
            foreach (['quantidade', 'desconto', 'frete', 'target'] as $campo) {
                if (preg_match('/^\d{1,3}(\.\d{3})+$/', trim($l[$campo]))) {
                    $erros[] = $rotulo . ' (' . $codigo . '): "' . trim($l[$campo]) . '" é ambíguo; escreva sem ponto (1000) ou com vírgula (1.000,00).';
                    continue 2;
                }
            }

            try {
                $qtd = Formato::decimal($l['quantidade'], 3);
                $desc = Formato::decimal($l['desconto'], 4) ?? '0';
                $frete = Formato::decimal($l['frete'], 4) ?? '0';
                $target = Formato::decimal($l['target'], 4);
            } catch (\InvalidArgumentException $e) {
                $erros[] = $rotulo . ' (' . $codigo . '): número inválido — ' . $e->getMessage() . '.';
                continue;
            }

            if ($qtd === null || (float) $qtd <= 0) {
                $erros[] = $rotulo . ' (' . $codigo . '): informe a quantidade.';
                continue;
            }

            if ((float) $desc > 100) {
                $erros[] = $rotulo . ' (' . $codigo . '): desconto acima de 100%.';
                continue;
            }

            if ((float) $frete >= 1000 || strlen(explode('.', $qtd)[0]) > 12) {
                $erros[] = $rotulo . ' (' . $codigo . '): valor fora do limite.';
                continue;
            }

            if ($target !== null && strlen(explode('.', $target)[0]) > 11) {
                $erros[] = $rotulo . ' (' . $codigo . '): preço target fora do limite.';
                continue;
            }

            $validas[] = compact('codigo', 'qtd', 'desc', 'frete', 'target');
        }

        if ($erros === [] && $validas === []) {
            throw new \InvalidArgumentException('Inclua pelo menos uma linha com código e quantidade.');
        }

        if (count($validas) > self::MAX_LINHAS) {
            throw new \InvalidArgumentException('No máximo ' . self::MAX_LINHAS . ' linhas por proposta.');
        }

        // preco da tabela e calculo exato de cada linha
        $preco = $pdo->prepare(
            'SELECT i.preco, COALESCE(i.unidade, p.unidade) AS unidade, COALESCE(p.descricao_tecnica, p.descricao_comercial) AS descricao
             FROM tabela_preco_itens i LEFT JOIN produtos p ON p.codigo_uno = i.produto_codigo
             WHERE i.tabela_preco_id = ? AND i.produto_codigo = ? AND i.coluna = ?'
        );
        $calculo = $pdo->prepare(
            'SELECT x.final, ROUND(CAST(? AS DECIMAL(15,3)) * x.final, 2) AS total FROM (
                SELECT ROUND(CAST(? AS DECIMAL(30,20)) * (1 - CAST(? AS DECIMAL(9,4)) / 100) * (1 + CAST(? AS DECIMAL(9,4)) / 100), 4) AS final
             ) x'
        );
        $coluna = TabelaPreco::COLUNAS[$cab['coluna']];

        foreach ($validas as $i => $v) {
            $preco->execute([$tabela['id'], $v['codigo'], $cab['coluna']]);
            $p = $preco->fetch();

            if (!$p) {
                $erros[] = 'Código ' . $v['codigo'] . ': sem preço na coluna ' . $coluna . ' da tabela ' . TabelaPreco::competenciaTexto($tabela['competencia']) . '.';
                continue;
            }

            $calculo->execute([$v['qtd'], $p['preco'], $v['desc'], $v['frete']]);
            $r = $calculo->fetch();
            $validas[$i] += ['preco' => (string) $p['preco'], 'unidade' => $p['unidade'], 'descricao' => $p['descricao'], 'final' => (string) $r['final'], 'total' => (string) $r['total']];
        }

        if ($erros !== []) {
            throw new \InvalidArgumentException(implode(' ', array_slice($erros, 0, 8)) . (count($erros) > 8 ? ' (+' . (count($erros) - 8) . ' erros)' : ''));
        }

        $pdo->beginTransaction();

        try {
            $dados = [$clienteId, $clienteNome, $cab['coluna'], $validade !== '' ? $validade : null,
                mb_substr(trim($cab['condicao']), 0, 160) ?: null, mb_substr(trim($cab['observacoes']), 0, 2000) ?: null];

            if ($existente === null) {
                $pdo->prepare('INSERT INTO propostas (cliente_id, cliente_nome, coluna_icms, validade, condicao_pagamento, observacoes, tabela_preco_id, tabela_competencia, usuario_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([...$dados, $tabela['id'], $tabela['competencia'], $usuarioId]);
                $id = (int) $pdo->lastInsertId();
            } else {
                $id = (int) $existente['id'];
                $pdo->prepare('UPDATE propostas SET cliente_id = ?, cliente_nome = ?, coluna_icms = ?, validade = ?, condicao_pagamento = ?, observacoes = ? WHERE id = ?')
                    ->execute([...$dados, $id]);
                $pdo->prepare('DELETE FROM proposta_itens WHERE proposta_id = ?')->execute([$id]);
            }

            $ins = $pdo->prepare('INSERT INTO proposta_itens (proposta_id, ordem, produto_codigo, descricao, unidade, quantidade, preco_tabela, desconto, frete, preco_final, preco_target, total) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');

            foreach (array_values($validas) as $ordem => $v) {
                $ins->execute([$id, $ordem + 1, $v['codigo'], $v['descricao'], $v['unidade'], $v['qtd'], $v['preco'], $v['desc'], $v['frete'], $v['final'], $v['target'], $v['total']]);
            }

            $pdo->prepare('UPDATE propostas SET total = (SELECT COALESCE(SUM(total), 0) FROM proposta_itens WHERE proposta_id = ?), updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$id, $id]);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        return $id;
    }

    public static function excluir(int $id): void
    {
        Database::connection()->prepare('DELETE FROM propostas WHERE id = ?')->execute([$id]);
    }
}
