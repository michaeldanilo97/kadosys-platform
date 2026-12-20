<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;
use Neo\Core\GuiaCenas;

/**
 * Guia de aplicacao: vinculo familia -> cena e busca por codigo/descricao/familia.
 * O vinculo e sempre gravado por uma pessoa; a sugestao pelo nome so
 * preenche o formulario do gestor.
 */
final class GuiaCabos
{
    /** Sugestao pelo nome da familia (Subgrupo / Subgrupo 02 / Secao). Null = sem sugestao. */
    public static function sugestao(array $f): ?string
    {
        $n = static fn ($v) => strtoupper(strtr(trim((string) $v), ['Í' => 'I', 'í' => 'I', 'É' => 'E', 'é' => 'E']));
        $sg = $n($f['subgrupo'] ?? '');
        $sg2 = $n($f['subgrupo_02'] ?? '');
        $secao = $n($f['secao'] ?? '');

        return match (true) {
            str_contains($sg2, 'SOLAR') => 'solar',
            $sg === 'MULTIPLEXADO' => 'ramal',
            $sg === 'NU' && in_array($secao, ['CA', 'CAA', 'CAL', 'ACAR'], true) => 'rede_nua',
            str_starts_with($sg, 'PROTEGIDO') => 'compacta',
            in_array($sg, ['FLEXIVEL', 'SINGELO'], true) => 'bt_isolado',
            default => null,
        };
    }

    /** @return array<int, array{cena:string, observacao:?string}> familia_id => vinculo */
    public static function vinculos(): array
    {
        $saida = [];

        foreach (Database::connection()->query('SELECT familia_id, cena, observacao FROM guia_familias') as $r) {
            if (GuiaCenas::existe($r['cena'])) {
                $saida[(int) $r['familia_id']] = ['cena' => (string) $r['cena'], 'observacao' => $r['observacao']];
            }
        }

        return $saida;
    }

    /** Familias com produtos, vinculo atual e sugestao (tela do gestor e lista por cena). */
    public static function familias(): array
    {
        $vinc = self::vinculos();
        $saida = [];

        foreach (Familia::todas() as $f) {
            $id = (int) $f['id'];
            $saida[] = [
                'id' => $id,
                'nome' => Familia::nome($f),
                'subgrupo' => $f['subgrupo'],
                'produtos' => (int) $f['produtos'],
                'cena' => $vinc[$id]['cena'] ?? null,
                'observacao' => $vinc[$id]['observacao'] ?? null,
                'sugestao' => self::sugestao($f),
            ];
        }

        return $saida;
    }

    /** @return array<string, array<int, array>> cena => familias vinculadas */
    public static function porCena(): array
    {
        $saida = array_fill_keys(array_keys(GuiaCenas::CENAS), []);

        foreach (self::familias() as $f) {
            if ($f['cena'] !== null) {
                $saida[$f['cena']][] = $f;
            }
        }

        return $saida;
    }

    /**
     * Grava os vinculos. $dados: familia_id => [cena, observacao]. Cena vazia remove o vinculo.
     * @return int quantas familias ficaram vinculadas
     */
    public static function salvar(array $dados, int $usuarioId): int
    {
        $existentes = array_map('intval', array_column(Familia::todas(), 'id'));

        return Database::transacao(static function (\PDO $pdo) use ($dados, $usuarioId, $existentes): int {
            $del = $pdo->prepare('DELETE FROM guia_familias WHERE familia_id = ?');
            $ins = $pdo->prepare('INSERT INTO guia_familias (familia_id, cena, observacao, atualizado_por) VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE cena = VALUES(cena), observacao = VALUES(observacao), atualizado_por = VALUES(atualizado_por)');
            $total = 0;

            foreach ($dados as $id => $d) {
                $id = (int) $id;

                if (!in_array($id, $existentes, true)) {
                    continue;
                }

                $cena = (string) ($d['cena'] ?? '');
                $obs = trim((string) ($d['observacao'] ?? ''));
                $obs = $obs === '' ? null : mb_substr($obs, 0, 500);

                if (!GuiaCenas::existe($cena)) {
                    $del->execute([$id]);
                    continue;
                }

                $ins->execute([$id, $cena, $obs, $usuarioId]);
                $total++;
            }

            LogOperacao::registrar($usuarioId, 'guia_familias', 'guia', ['vinculadas' => $total]);

            return $total;
        });
    }

    /**
     * Busca por codigo UNO, descricao ou familia.
     * @return array{produtos: array<int, array>, familias: array<int, array>}
     */
    public static function buscar(string $q): array
    {
        $q = trim($q);

        if (mb_strlen($q) < 2) {
            return ['produtos' => [], 'familias' => []];
        }

        $pdo = Database::connection();
        $vinc = self::vinculos();
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $s = $pdo->prepare("SELECT p.id, p.codigo_uno, p.descricao_tecnica, p.descricao_comercial, p.unidade, p.secao AS bitola, p.familia_id,
                f.secao AS familia_secao, f.subgrupo, f.subgrupo_02, f.nome_exibicao
            FROM produtos p LEFT JOIN familias f ON f.id = p.familia_id
            WHERE p.ativo = 1 AND (p.codigo_uno = ? OR p.codigo_uno LIKE ? OR p.descricao_tecnica LIKE ? OR p.descricao_comercial LIKE ?)
            ORDER BY (p.codigo_uno = ?) DESC, (p.codigo_uno LIKE ?) DESC, p.codigo_uno LIMIT 12");
        $s->execute([$q, $like, $like, $like, $q, addcslashes($q, '%_\\') . '%']);
        $produtos = [];

        foreach ($s->fetchAll() as $p) {
            $fid = $p['familia_id'] === null ? null : (int) $p['familia_id'];
            $produtos[] = [
                'id' => (int) $p['id'],
                'codigo' => (string) $p['codigo_uno'],
                'descricao' => (string) ($p['descricao_comercial'] ?: $p['descricao_tecnica']),
                'unidade' => $p['unidade'],
                'familia_id' => $fid,
                'familia' => $fid === null ? null : Familia::nome($p),
                'cena' => $fid !== null ? ($vinc[$fid]['cena'] ?? null) : null,
                'observacao' => $fid !== null ? ($vinc[$fid]['observacao'] ?? null) : null,
            ];
        }

        $familias = [];
        $qn = mb_strtoupper($q);

        foreach (self::familias() as $f) {
            if (str_contains(mb_strtoupper($f['nome']), $qn) || str_contains(mb_strtoupper((string) $f['subgrupo']), $qn)) {
                $familias[] = $f;
            }
        }

        return ['produtos' => $produtos, 'familias' => array_slice($familias, 0, 8)];
    }
}
