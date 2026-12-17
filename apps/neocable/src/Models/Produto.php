<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;
use PDO;

/**
 * Produto identificado pelo Codigo UNO. A unidade (MT ou KG) e a do
 * cadastro e sera usada para validar a quantidade dos relatorios.
 */
final class Produto
{
    public const UNIDADES = ['MT' => 'Metro (MT)', 'KG' => 'Quilo (KG)'];

    /** Campos comparados/registrados no historico. */
    public const CAMPOS = ['codigo_uno', 'descricao_tecnica', 'descricao_comercial', 'unidade', 'tabela_preco_grupo', 'secao', 'familia_id', 'ativo'];

    /**
     * @param array{q?:string, unidade?:string, familia?:string, subgrupo?:string, subgrupo_02?:string, situacao?:string} $f
     * @return array{itens: array<int, array>, total: int}
     */
    public static function buscar(array $f, int $pagina, int $porPagina = 50): array
    {
        $cond = [];
        $params = [];
        $q = trim((string) ($f['q'] ?? ''));

        if ($q !== '') {
            $cond[] = '(p.codigo_uno LIKE ? OR p.descricao_tecnica LIKE ? OR p.descricao_comercial LIKE ? OR p.tabela_preco_grupo LIKE ?)';
            array_push($params, "%{$q}%", "%{$q}%", "%{$q}%", "%{$q}%");
        }

        if (isset(self::UNIDADES[$f['unidade'] ?? ''])) {
            $cond[] = 'p.unidade = ?';
            $params[] = $f['unidade'];
        }

        if (ctype_digit((string) ($f['familia'] ?? ''))) {
            $cond[] = 'p.familia_id = ?';
            $params[] = $f['familia'];
        }

        foreach (['subgrupo', 'subgrupo_02'] as $nivel) {
            if (($f[$nivel] ?? '') !== '') {
                $cond[] = "f.{$nivel} = ?";
                $params[] = (string) $f[$nivel];
            }
        }

        $cond = array_merge($cond, match ((string) ($f['situacao'] ?? '')) {
            'provisorio' => ["p.cadastro_status = 'provisorio'"],
            'sem_familia' => ['p.familia_id IS NULL'],
            'inativo' => ['p.ativo = 0'],
            default => [],
        });

        $where = $cond === [] ? '' : 'WHERE ' . implode(' AND ', $cond);
        $pdo = Database::connection();
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM produtos p LEFT JOIN familias f ON f.id = p.familia_id {$where}");
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare(
            "SELECT p.*, f.secao AS familia_secao, f.subgrupo, f.subgrupo_02, f.nome_exibicao FROM produtos p LEFT JOIN familias f ON f.id = p.familia_id
             {$where} ORDER BY p.ativo DESC, p.codigo_uno LIMIT " . $porPagina . ' OFFSET ' . (max(1, $pagina) - 1) * $porPagina
        );
        $stmt->execute($params);

        return ['itens' => $stmt->fetchAll(), 'total' => $total];
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.*, f.secao AS familia_secao, f.subgrupo, f.subgrupo_02, f.nome_exibicao FROM produtos p LEFT JOIN familias f ON f.id = p.familia_id WHERE p.id = ?'
        );
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    public static function idPorCodigo(string $codigo): ?int
    {
        $stmt = Database::connection()->prepare('SELECT id FROM produtos WHERE codigo_uno = ?');
        $stmt->execute([$codigo]);
        $id = $stmt->fetchColumn();

        return $id !== false ? (int) $id : null;
    }

    /** @return array<string, array> codigo => produto (para a importacao) */
    public static function todosPorCodigo(): array
    {
        $saida = [];

        foreach (Database::connection()->query(
            'SELECT p.*, f.secao AS familia_secao, f.subgrupo, f.subgrupo_02 FROM produtos p LEFT JOIN familias f ON f.id = p.familia_id'
        )->fetchAll() as $p) {
            $saida[$p['codigo_uno']] = $p;
        }

        return $saida;
    }

    /** @return array<string, int> */
    public static function resumo(): array
    {
        $r = Database::connection()->query(
            "SELECT COUNT(*) total, SUM(unidade = 'MT') mt, SUM(unidade = 'KG') kg, SUM(familia_id IS NULL) sem_familia,
                    SUM(cadastro_status = 'provisorio') provisorios FROM produtos WHERE ativo = 1"
        )->fetch();

        return array_map('intval', $r ?: []);
    }

    public static function statusCadastro(array $d): string
    {
        return ($d['unidade'] ?? null) !== null && ($d['familia_id'] ?? null) !== null && ($d['descricao_tecnica'] ?? null) !== null
            ? 'completo' : 'provisorio';
    }

    public static function criar(array $d, string $origem, ?int $usuarioId, ?int $importacaoId = null): int
    {
        Database::connection()->prepare(
            'INSERT INTO produtos (codigo_uno, descricao_tecnica, descricao_comercial, unidade, tabela_preco_grupo, secao, familia_id, ativo, cadastro_status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([...self::valores($d), self::statusCadastro($d)]);
        $id = (int) Database::connection()->lastInsertId();
        Alteracao::registrar('produto', $id, [], self::comparavel($d), $origem, $usuarioId, $importacaoId);
        self::ligarDocumentos($id, (string) $d['codigo_uno'], $usuarioId);

        return $id;
    }

    /** @return int campos alterados */
    public static function atualizar(array $atual, array $d, string $origem, ?int $usuarioId, ?int $importacaoId = null): int
    {
        Database::connection()->prepare(
            'UPDATE produtos SET codigo_uno = ?, descricao_tecnica = ?, descricao_comercial = ?, unidade = ?, tabela_preco_grupo = ?, secao = ?, familia_id = ?, ativo = ?, cadastro_status = ?
             WHERE id = ?'
        )->execute([...self::valores($d), self::statusCadastro($d), $atual['id']]);

        if ($atual['codigo_uno'] !== $d['codigo_uno']) {
            self::ligarDocumentos((int) $atual['id'], (string) $d['codigo_uno'], $usuarioId);
        }

        return Alteracao::registrar('produto', (int) $atual['id'], self::comparavel($atual), self::comparavel($d), $origem, $usuarioId, $importacaoId);
    }

    /**
     * Itens de pedidos, notas e tabelas importados antes do cadastro (so
     * com o codigo) passam a apontar para o produto; a pendencia fecha.
     */
    private static function ligarDocumentos(int $id, string $codigo, ?int $usuarioId): void
    {
        foreach (['pedido_itens', 'nota_itens', 'tabela_preco_itens'] as $tabela) {
            Database::connection()->prepare("UPDATE {$tabela} SET produto_id = ? WHERE produto_codigo = ? AND produto_id IS NULL")->execute([$id, $codigo]);
        }

        Pendencia::resolverAutomatico('produto_nao_localizado', 'produto:' . $codigo, 'Produto cadastrado: os itens foram ligados a ele automaticamente.', $usuarioId);
    }

    /** @return array<int, true> ids (dentre os informados) que aparecem em pedidos, notas ou tabelas */
    public static function emUso(array $ids): array
    {
        $saida = [];

        foreach (array_chunk(array_map('intval', $ids), 500) as $lote) {
            $in = implode(',', $lote);

            foreach (['pedido_itens', 'nota_itens', 'tabela_preco_itens'] as $tabela) {
                foreach (Database::connection()->query("SELECT DISTINCT produto_id FROM {$tabela} WHERE produto_id IN ({$in})")->fetchAll(PDO::FETCH_COLUMN) as $id) {
                    $saida[(int) $id] = true;
                }
            }
        }

        return $saida;
    }

    public static function podeExcluir(int $id): bool
    {
        foreach (['pedido_itens', 'nota_itens', 'tabela_preco_itens'] as $tabela) {
            $stmt = Database::connection()->prepare("SELECT 1 FROM {$tabela} WHERE produto_id = ? LIMIT 1");
            $stmt->execute([$id]);

            if ($stmt->fetchColumn()) {
                return false;
            }
        }

        return true;
    }

    public static function excluir(array $produto, int $usuarioId): void
    {
        Database::transacao(static function (PDO $pdo) use ($produto, $usuarioId): void {
            $pdo->prepare('DELETE FROM produtos WHERE id = ?')->execute([$produto['id']]);
            Alteracao::registrar('produto', (int) $produto['id'], ['codigo_uno' => $produto['codigo_uno']], ['codigo_uno' => '(excluído)'], 'manual', $usuarioId);
        });
    }

    /** @return array<int, mixed> */
    private static function valores(array $d): array
    {
        return [$d['codigo_uno'], $d['descricao_tecnica'], $d['descricao_comercial'], $d['unidade'], $d['tabela_preco_grupo'], $d['secao'] ?? null, $d['familia_id'], (int) $d['ativo']];
    }

    /** @return array<string, mixed> */
    public static function comparavel(array $d): array
    {
        $saida = [];

        foreach (self::CAMPOS as $campo) {
            $saida[$campo] = $campo === 'ativo' ? (bool) $d[$campo] : ($d[$campo] ?? null);
        }

        return $saida;
    }
}
