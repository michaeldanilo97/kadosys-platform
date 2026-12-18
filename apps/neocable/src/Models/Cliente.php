<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;
use PDO;

/**
 * Cliente identificado pelo Codigo UNO (chave dos cruzamentos com os
 * relatorios). O cadastro fica "completo" quando tem CNPJ, grupo
 * economico e % de frete; senao fica "provisorio" (pendente de
 * complemento pelo gestor).
 */
final class Cliente
{
    /** Campos editaveis (mesma ordem do formulario). */
    public const CAMPOS = [
        'codigo_uno', 'cnpj', 'razao_social', 'nome_fantasia', 'grupo_economico_id',
        'cep', 'logradouro', 'numero', 'complemento', 'bairro',
        'cidade', 'uf', 'percentual_frete', 'aliquota_contingencia', 'ativo',
    ];

    /**
     * ICMS sugerido pela UF de destino, saindo de SP: SP 18%; Sul e Sudeste
     * (menos ES) 12%; Norte, Nordeste, Centro-Oeste e ES 7%; exterior 0%.
     * O campo continua editavel (ex. 4% para importado).
     */
    public const ICMS_POR_UF = [
        'SP' => '18', 'PR' => '12', 'SC' => '12', 'RS' => '12', 'RJ' => '12', 'MG' => '12', 'EX' => '0',
    ];

    public static function icmsPorUf(?string $uf): ?string
    {
        if ($uf === null || $uf === '') {
            return null;
        }

        return self::ICMS_POR_UF[$uf] ?? '7';
    }

    public const ALIQUOTAS = ['0', '4', '7', '12', '18'];

    /**
     * @param array{q?:string, grupo?:string, uf?:string, situacao?:string} $f
     * @return array{itens: array<int, array>, total: int}
     */
    public static function buscar(array $f, int $pagina, int $porPagina = 50): array
    {
        [$where, $params] = self::filtros($f);
        $pdo = Database::connection();
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM clientes c {$where}");
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare(
            "SELECT c.*, g.nome AS grupo_nome FROM clientes c LEFT JOIN grupos_economicos g ON g.id = c.grupo_economico_id
             {$where} ORDER BY c.ativo DESC, c.razao_social LIMIT " . $porPagina . ' OFFSET ' . (max(1, $pagina) - 1) * $porPagina
        );
        $stmt->execute($params);

        return ['itens' => $stmt->fetchAll(), 'total' => $total];
    }

    /** @return array{0: string, 1: array<int, string>} */
    private static function filtros(array $f): array
    {
        $cond = [];
        $params = [];
        $q = trim((string) ($f['q'] ?? ''));

        if ($q !== '') {
            $cond[] = '(c.codigo_uno = ? OR c.razao_social LIKE ? OR c.nome_fantasia LIKE ? OR c.cidade LIKE ? OR c.cnpj LIKE ?)';
            $digitos = preg_replace('/\D/', '', $q);
            array_push($params, $q, "%{$q}%", "%{$q}%", "%{$q}%", $digitos !== '' ? "%{$digitos}%" : '#');
        }

        $grupo = (string) ($f['grupo'] ?? '');

        if ($grupo === 'sem') {
            $cond[] = 'c.grupo_economico_id IS NULL';
        } elseif (ctype_digit($grupo)) {
            $cond[] = 'c.grupo_economico_id = ?';
            $params[] = $grupo;
        }

        if (($f['uf'] ?? '') !== '') {
            $cond[] = 'c.uf = ?';
            $params[] = (string) $f['uf'];
        }

        $cond = array_merge($cond, match ((string) ($f['situacao'] ?? '')) {
            'provisorio' => ["c.cadastro_status = 'provisorio'"],
            'completo' => ["c.cadastro_status = 'completo'"],
            'sem_frete' => ['c.percentual_frete IS NULL'],
            'inativo' => ['c.ativo = 0'],
            default => [],
        });

        return [$cond === [] ? '' : 'WHERE ' . implode(' AND ', $cond), $params];
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.*, g.nome AS grupo_nome FROM clientes c LEFT JOIN grupos_economicos g ON g.id = c.grupo_economico_id WHERE c.id = ?'
        );
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    public static function idPorCodigo(string $codigo): ?int
    {
        $stmt = Database::connection()->prepare('SELECT id FROM clientes WHERE codigo_uno = ?');
        $stmt->execute([$codigo]);
        $id = $stmt->fetchColumn();

        return $id !== false ? (int) $id : null;
    }

    /** @return array<int, array> clientes do grupo */
    public static function doGrupo(int $grupoId): array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM clientes WHERE grupo_economico_id = ? ORDER BY ativo DESC, razao_social');
        $stmt->execute([$grupoId]);

        return $stmt->fetchAll();
    }

    /** @return array<string, int> totais para o painel */
    public static function resumo(): array
    {
        $r = Database::connection()->query(
            "SELECT COUNT(*) total, SUM(cadastro_status = 'provisorio') provisorios, SUM(grupo_economico_id IS NULL) sem_grupo, SUM(percentual_frete IS NULL) sem_frete FROM clientes WHERE ativo = 1"
        )->fetch();

        return array_map('intval', $r ?: []);
    }

    public static function statusCadastro(array $d): string
    {
        return ($d['cnpj'] ?? null) !== null && ($d['grupo_economico_id'] ?? null) !== null && ($d['percentual_frete'] ?? null) !== null
            ? 'completo' : 'provisorio';
    }

    /** @param array<string, mixed> $d valores ja validados */
    public static function criar(array $d, int $usuarioId): int
    {
        return Database::transacao(static function (PDO $pdo) use ($d, $usuarioId): int {
            $pdo->prepare(
                'INSERT INTO clientes (codigo_uno, cnpj, razao_social, nome_fantasia, grupo_economico_id, cep, logradouro, numero, complemento, bairro, cidade, uf, percentual_frete, aliquota_contingencia, ativo, cadastro_status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([...self::valores($d), self::statusCadastro($d)]);
            $id = (int) $pdo->lastInsertId();

            $pdo->prepare('INSERT INTO cliente_grupo_historico (cliente_id, grupo_economico_id, vigente_desde, alterado_por) VALUES (?, ?, NOW(), ?)')
                ->execute([$id, $d['grupo_economico_id'], $usuarioId]);
            $pdo->prepare('INSERT INTO cliente_frete_historico (cliente_id, percentual_frete, vigente_desde, alterado_por) VALUES (?, ?, NOW(), ?)')
                ->execute([$id, $d['percentual_frete'], $usuarioId]);
            Alteracao::registrar('cliente', $id, [], self::comparavel($d), 'manual', $usuarioId);

            return $id;
        });
    }

    /** @return int campos alterados */
    public static function atualizar(array $atual, array $d, int $usuarioId): int
    {
        return Database::transacao(static function (PDO $pdo) use ($atual, $d, $usuarioId): int {
            $id = (int) $atual['id'];
            $pdo->prepare(
                'UPDATE clientes SET codigo_uno = ?, cnpj = ?, razao_social = ?, nome_fantasia = ?, grupo_economico_id = ?,
                 cep = ?, logradouro = ?, numero = ?, complemento = ?, bairro = ?, cidade = ?, uf = ?,
                 percentual_frete = ?, aliquota_contingencia = ?, ativo = ?, cadastro_status = ? WHERE id = ?'
            )->execute([...self::valores($d), self::statusCadastro($d), $id]);

            // Troca de grupo: fecha o periodo anterior e abre outro. Cada
            // documento fica com o grupo vigente na data dele (o passado nao
            // muda; antes da primeira ligacao vale o primeiro grupo).
            if ((string) $atual['grupo_economico_id'] !== (string) $d['grupo_economico_id']) {
                self::novoPeriodo($pdo, 'cliente_grupo_historico', 'grupo_economico_id', $id, $d['grupo_economico_id'], $usuarioId);
                self::grupoDosDocumentos($pdo, $id);
            }

            if (self::numero($atual['percentual_frete']) !== self::numero($d['percentual_frete'])) {
                self::novoPeriodo($pdo, 'cliente_frete_historico', 'percentual_frete', $id, $d['percentual_frete'], $usuarioId);
            }

            $alterados = Alteracao::registrar('cliente', $id, self::comparavel($atual), self::comparavel($d), 'manual', $usuarioId);

            // Cliente criado por importacao: a pendencia fecha quando o cadastro fica completo.
            if (self::statusCadastro($d) === 'completo') {
                Pendencia::resolverAutomatico('cliente_nao_cadastrado', 'cliente:' . $d['codigo_uno'], 'Cadastro do cliente completado (CNPJ, grupo econômico e % de frete).', $usuarioId);
            }

            return $alterados;
        });
    }

    /**
     * Grupo de cada pedido e nota = grupo do cliente vigente na data do
     * documento (abertura do pedido / faturamento da nota), pelo historico.
     * Antes da primeira ligacao a um grupo, vale o primeiro grupo; uma troca
     * depois nao muda os documentos anteriores. $clienteId null = todos.
     */
    public static function grupoDosDocumentos(PDO $pdo, ?int $clienteId = null): void
    {
        foreach (self::sqlGrupoDosDocumentos() as $sql) {
            $stmt = $pdo->prepare($sql . ($clienteId !== null ? ' WHERE d.cliente_id = ?' : ''));
            $stmt->execute($clienteId !== null ? [$clienteId] : []);
        }
    }

    /** @return array<int, string> UPDATE de pedidos e de notas (tambem usados na migracao 004) */
    public static function sqlGrupoDosDocumentos(): array
    {
        $expr = static fn (string $data): string => "CASE
            WHEN EXISTS (SELECT 1 FROM cliente_grupo_historico h WHERE h.cliente_id = d.cliente_id AND h.vigente_desde <= $data AND h.grupo_economico_id IS NOT NULL)
                THEN (SELECT h.grupo_economico_id FROM cliente_grupo_historico h WHERE h.cliente_id = d.cliente_id AND h.vigente_desde <= $data
                      ORDER BY h.vigente_desde DESC, h.id DESC LIMIT 1)
            ELSE COALESCE(
                (SELECT h.grupo_economico_id FROM cliente_grupo_historico h WHERE h.cliente_id = d.cliente_id AND h.grupo_economico_id IS NOT NULL
                 ORDER BY h.vigente_desde, h.id LIMIT 1),
                (SELECT c.grupo_economico_id FROM clientes c WHERE c.id = d.cliente_id))
            END";

        return [
            'UPDATE pedidos d SET d.grupo_economico_id = ' . $expr('d.data_abertura'),
            'UPDATE notas d SET d.grupo_economico_id = ' . $expr('d.data_faturamento'),
        ];
    }

    private static function novoPeriodo(PDO $pdo, string $tabela, string $coluna, int $clienteId, mixed $valor, int $usuarioId): void
    {
        $pdo->prepare("UPDATE {$tabela} SET vigente_ate = NOW() WHERE cliente_id = ? AND vigente_ate IS NULL")->execute([$clienteId]);
        $pdo->prepare("INSERT INTO {$tabela} (cliente_id, {$coluna}, vigente_desde, alterado_por) VALUES (?, ?, NOW(), ?)")
            ->execute([$clienteId, $valor, $usuarioId]);
    }

    /** @return array<int, array> */
    public static function historicoGrupo(int $id): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT h.*, g.nome AS grupo_nome, u.nome AS usuario_nome FROM cliente_grupo_historico h
             LEFT JOIN grupos_economicos g ON g.id = h.grupo_economico_id LEFT JOIN usuarios u ON u.id = h.alterado_por
             WHERE h.cliente_id = ? ORDER BY h.vigente_desde DESC, h.id DESC'
        );
        $stmt->execute([$id]);

        return $stmt->fetchAll();
    }

    /** @return array<int, array> */
    public static function historicoFrete(int $id): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT h.*, u.nome AS usuario_nome FROM cliente_frete_historico h LEFT JOIN usuarios u ON u.id = h.alterado_por
             WHERE h.cliente_id = ? ORDER BY h.vigente_desde DESC, h.id DESC'
        );
        $stmt->execute([$id]);

        return $stmt->fetchAll();
    }

    /** So exclui cliente sem pedidos e notas (o banco tambem impede). */
    public static function podeExcluir(int $id): bool
    {
        foreach (['pedidos', 'notas'] as $tabela) {
            $stmt = Database::connection()->prepare("SELECT 1 FROM {$tabela} WHERE cliente_id = ? LIMIT 1");
            $stmt->execute([$id]);

            if ($stmt->fetchColumn()) {
                return false;
            }
        }

        return true;
    }

    public static function excluir(array $cliente, int $usuarioId): void
    {
        Database::transacao(static function (PDO $pdo) use ($cliente, $usuarioId): void {
            $pdo->prepare('DELETE FROM clientes WHERE id = ?')->execute([$cliente['id']]);
            Alteracao::registrar('cliente', (int) $cliente['id'], ['codigo_uno' => $cliente['codigo_uno']], ['codigo_uno' => '(excluído)'], 'manual', $usuarioId);
        });
    }

    /** @return array<int, mixed> */
    private static function valores(array $d): array
    {
        return [
            $d['codigo_uno'], $d['cnpj'], $d['razao_social'], $d['nome_fantasia'], $d['grupo_economico_id'],
            $d['cep'] ?? null, $d['logradouro'] ?? null, $d['numero'] ?? null, $d['complemento'] ?? null, $d['bairro'] ?? null,
            $d['cidade'], $d['uf'], $d['percentual_frete'], $d['aliquota_contingencia'], (int) $d['ativo'],
        ];
    }

    /** @return array<string, mixed> */
    private static function comparavel(array $d): array
    {
        $saida = [];

        foreach (self::CAMPOS as $campo) {
            $saida[$campo] = $campo === 'ativo' ? (bool) $d[$campo] : ($d[$campo] ?? null);
        }

        return $saida;
    }

    private static function numero(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }

        $v = (string) $v;

        return str_contains($v, '.') ? rtrim(rtrim($v, '0'), '.') : $v;
    }
}
