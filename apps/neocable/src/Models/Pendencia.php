<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;

/**
 * Central de pendencias. Cada pendencia tem uma chave (tipo + chave
 * unicos): reimportar o mesmo arquivo nao cria a pendencia de novo, e
 * uma pendencia resolvida ou descartada nao reabre sozinha.
 */
final class Pendencia
{
    public const TIPOS = [
        'cliente_nao_cadastrado' => 'Cliente não cadastrado',
        'produto_nao_localizado' => 'Produto não localizado',
        'icms_nao_identificado' => 'ICMS não identificado',
        'unidade_incompativel' => 'Unidade incompatível',
        'divergencia_reimportacao' => 'Divergência na reimportação',
        'dados_inconsistentes' => 'Dados inconsistentes',
        'erro_leitura' => 'Erro de leitura',
        'grupo_nao_associado' => 'Grupo não associado',
        'documento_sem_identificacao' => 'Documento sem identificação',
        'preco_referencia_ausente' => 'Preço de referência ausente',
    ];

    public const STATUS = [
        'pendente' => 'Pendente',
        'em_analise' => 'Em análise',
        'resolvido' => 'Resolvido',
        'descartado' => 'Descartado',
    ];

    /**
     * Cria a pendencia se ainda nao existir (mesmo tipo + chave).
     * @param array<string, mixed> $extra documento, cliente_id, produto_id, produto_codigo, valor, dados
     * @return bool true se criou
     */
    public static function abrir(string $tipo, string $chave, string $descricao, array $extra, ?int $importacaoId): bool
    {
        $stmt = Database::connection()->prepare(
            'INSERT IGNORE INTO pendencias (tipo, chave, documento, cliente_id, produto_id, produto_codigo, valor, descricao, dados, importacao_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $tipo, mb_substr($chave, 0, 190), isset($extra['documento']) ? mb_substr((string) $extra['documento'], 0, 60) : null,
            $extra['cliente_id'] ?? null, $extra['produto_id'] ?? null, $extra['produto_codigo'] ?? null, $extra['valor'] ?? null,
            $descricao, isset($extra['dados']) ? json_encode($extra['dados'], JSON_UNESCAPED_UNICODE) : null, $importacaoId,
        ]);

        return $stmt->rowCount() > 0;
    }

    /** Fecha sozinha as pendencias abertas de uma chave (ex.: produto cadastrado depois). */
    public static function resolverAutomatico(string $tipo, string $chave, string $justificativa, ?int $usuarioId): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare("SELECT id, status FROM pendencias WHERE tipo = ? AND chave = ? AND status IN ('pendente', 'em_analise')");
        $stmt->execute([$tipo, $chave]);

        foreach ($stmt->fetchAll() as $p) {
            $pdo->prepare("UPDATE pendencias SET status = 'resolvido', justificativa = ?, resolvido_em = NOW() WHERE id = ?")->execute([$justificativa, $p['id']]);
            Alteracao::registrar('pendencia', (int) $p['id'], ['status' => $p['status']], ['status' => 'resolvido', 'justificativa' => $justificativa], 'manual', $usuarioId);
        }
    }

    /**
     * @param array{tipo?:string, status?:string, importacao?:string, q?:string, responsavel?:string} $f
     * @return array{itens: array<int, array>, total: int}
     */
    public static function buscar(array $f, int $pagina, int $porPagina = 50): array
    {
        $cond = [];
        $params = [];

        if (isset(self::TIPOS[$f['tipo'] ?? ''])) {
            $cond[] = 'p.tipo = ?';
            $params[] = $f['tipo'];
        }

        $status = (string) ($f['status'] ?? '');

        if ($status === 'abertas') {
            $cond[] = "p.status IN ('pendente', 'em_analise')";
        } elseif (isset(self::STATUS[$status])) {
            $cond[] = 'p.status = ?';
            $params[] = $status;
        }

        if (ctype_digit((string) ($f['importacao'] ?? ''))) {
            $cond[] = 'p.importacao_id = ?';
            $params[] = $f['importacao'];
        }

        if (ctype_digit((string) ($f['responsavel'] ?? ''))) {
            $cond[] = 'p.responsavel_id = ?';
            $params[] = $f['responsavel'];
        }

        $q = trim((string) ($f['q'] ?? ''));

        if ($q !== '') {
            $cond[] = '(p.documento = ? OR p.produto_codigo = ? OR c.codigo_uno = ? OR p.descricao LIKE ? OR c.razao_social LIKE ?)';
            array_push($params, $q, $q, $q, "%{$q}%", "%{$q}%");
        }

        $where = $cond === [] ? '' : 'WHERE ' . implode(' AND ', $cond);
        $pdo = Database::connection();
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM pendencias p LEFT JOIN clientes c ON c.id = p.cliente_id {$where}");
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare(
            "SELECT p.*, c.codigo_uno AS cliente_codigo, c.razao_social AS cliente_nome, u.nome AS responsavel_nome
             FROM pendencias p LEFT JOIN clientes c ON c.id = p.cliente_id LEFT JOIN usuarios u ON u.id = p.responsavel_id
             {$where} ORDER BY FIELD(p.status, 'pendente', 'em_analise', 'resolvido', 'descartado'), p.id DESC
             LIMIT " . $porPagina . ' OFFSET ' . (max(1, $pagina) - 1) * $porPagina
        );
        $stmt->execute($params);

        return ['itens' => $stmt->fetchAll(), 'total' => $total];
    }

    /** @return array<string, array<string, int>> tipo => status => total */
    public static function contagem(): array
    {
        $saida = [];

        foreach (Database::connection()->query('SELECT tipo, status, COUNT(*) total FROM pendencias GROUP BY tipo, status')->fetchAll() as $r) {
            $saida[$r['tipo']][$r['status']] = (int) $r['total'];
        }

        return $saida;
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.*, c.codigo_uno AS cliente_codigo, c.razao_social AS cliente_nome, u.nome AS responsavel_nome,
                    i.tipo AS importacao_tipo, i.arquivo_nome AS importacao_arquivo
             FROM pendencias p LEFT JOIN clientes c ON c.id = p.cliente_id LEFT JOIN usuarios u ON u.id = p.responsavel_id
             LEFT JOIN importacoes i ON i.id = p.importacao_id WHERE p.id = ?'
        );
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    /** Muda status / responsavel / justificativa, com historico. @return int campos alterados */
    public static function tratar(array $atual, string $status, ?int $responsavelId, ?string $justificativa, int $usuarioId): int
    {
        $fechada = in_array($status, ['resolvido', 'descartado'], true);
        Database::connection()->prepare(
            'UPDATE pendencias SET status = ?, responsavel_id = ?, justificativa = ?, resolvido_em = ? WHERE id = ?'
        )->execute([$status, $responsavelId, $justificativa, $fechada ? ($atual['resolvido_em'] ?? date('Y-m-d H:i:s')) : null, $atual['id']]);

        return Alteracao::registrar(
            'pendencia',
            (int) $atual['id'],
            ['status' => $atual['status'], 'responsavel_id' => $atual['responsavel_id'], 'justificativa' => $atual['justificativa']],
            ['status' => $status, 'responsavel_id' => $responsavelId, 'justificativa' => $justificativa],
            'manual',
            $usuarioId
        );
    }
}
