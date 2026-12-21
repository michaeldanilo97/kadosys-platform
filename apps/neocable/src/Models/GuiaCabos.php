<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\CatalogoNeo;
use Neo\Core\Database;
use Neo\Core\GuiaCategorias;

/**
 * Guia de aplicacao: vinculo familia -> categoria de aplicacao, busca por
 * codigo/descricao/familia e ficha tecnica de cada produto.
 * O vinculo e sempre gravado por uma pessoa; a sugestao pelo nome so
 * preenche o formulario do gestor. (A coluna guia_familias.cena guarda o id
 * da categoria; os ids antigos das cenas continuam validos.)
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
            $sg === 'MULTIPLEXADO' && str_contains($sg2, 'GROSSO') => 'rede_secundaria',
            $sg === 'MULTIPLEXADO' && str_contains($sg2, 'FINO') => 'ramal',
            $sg === 'NU' && in_array($secao, ['CA', 'CAA', 'CAL', 'ACAR'], true) => 'rede_nua',
            str_starts_with($sg, 'PROTEGIDO') => 'compacta',
            in_array($sg, ['FLEXIVEL', 'SINGELO'], true) => 'bt_isolado',
            default => null,
        };
    }

    /** @return array<int, array{categoria:string, observacao:?string}> familia_id => vinculo */
    public static function vinculos(): array
    {
        $saida = [];

        foreach (Database::connection()->query('SELECT familia_id, cena, observacao FROM guia_familias') as $r) {
            if (GuiaCategorias::existe($r['cena'])) {
                $saida[(int) $r['familia_id']] = ['categoria' => (string) $r['cena'], 'observacao' => $r['observacao']];
            }
        }

        return $saida;
    }

    /** Familias com produtos, vinculo atual e sugestao (tela do gestor e listas por categoria). */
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
                'categoria' => $vinc[$id]['categoria'] ?? null,
                'observacao' => $vinc[$id]['observacao'] ?? null,
                'sugestao' => self::sugestao($f),
            ];
        }

        return $saida;
    }

    /** @return array<string, array<int, array>> categoria => familias vinculadas */
    public static function porCategoria(): array
    {
        $saida = array_fill_keys(array_keys(GuiaCategorias::CATEGORIAS), []);

        foreach (self::familias() as $f) {
            if ($f['categoria'] !== null) {
                $saida[$f['categoria']][] = $f;
            }
        }

        return $saida;
    }

    /**
     * Grava os vinculos. $dados: familia_id => [categoria, observacao]. Categoria vazia remove o vinculo.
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

                if (!in_array($id, $existentes, true) || !is_array($d)) {
                    continue;
                }

                $cat = (string) ($d['categoria'] ?? '');
                $obs = trim((string) ($d['observacao'] ?? ''));
                $obs = $obs === '' ? null : mb_substr($obs, 0, 500);

                if (!GuiaCategorias::existe($cat)) {
                    $del->execute([$id]);
                    continue;
                }

                $ins->execute([$id, $cat, $obs, $usuarioId]);
                $total++;
            }

            LogOperacao::registrar($usuarioId, 'guia_familias', 'guia', ['vinculadas' => $total]);

            return $total;
        });
    }

    private const CAMPOS = 'p.id, p.codigo_uno, p.descricao_tecnica, p.descricao_comercial, p.unidade, p.familia_id,
        f.secao AS familia_secao, f.subgrupo, f.subgrupo_02, f.nome_exibicao';

    /** Texto usado para identificar a linha: a descricao tecnica (a do cadastro de produtos). */
    private static function textoTecnico(array $p): string
    {
        return (string) ($p['descricao_tecnica'] ?: $p['descricao_comercial']);
    }

    /** Resumo do produto (busca e listas). */
    private static function montar(array $p, array $vinc, ?array $ident = null): array
    {
        $fid = $p['familia_id'] === null ? null : (int) $p['familia_id'];
        $ident ??= CatalogoNeo::identificar(self::textoTecnico($p));
        $linha = $ident['linha'] !== null ? CatalogoNeo::linha($ident['linha']) : null;

        return [
            'id' => (int) $p['id'],
            'codigo' => (string) $p['codigo_uno'],
            'descricao' => (string) ($p['descricao_comercial'] ?: $p['descricao_tecnica']),
            'unidade' => $p['unidade'],
            'familia_id' => $fid,
            'familia' => $fid === null ? null : Familia::nome($p),
            'categoria' => $fid !== null ? ($vinc[$fid]['categoria'] ?? null) : null,
            'observacao' => $fid !== null ? ($vinc[$fid]['observacao'] ?? null) : null,
            'linha' => $ident['linha'],
            'linha_nome' => $linha['nome'] ?? null,
            'tensao' => $linha !== null ? implode(' / ', $linha['tensao'] ?? []) : null,
            'atributos' => $ident['atributos'],
        ];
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
        $s = $pdo->prepare('SELECT ' . self::CAMPOS . '
            FROM produtos p LEFT JOIN familias f ON f.id = p.familia_id
            WHERE p.ativo = 1 AND (p.codigo_uno = ? OR p.codigo_uno LIKE ? OR p.descricao_tecnica LIKE ? OR p.descricao_comercial LIKE ?)
            ORDER BY (p.codigo_uno = ?) DESC, (p.codigo_uno LIKE ?) DESC, p.codigo_uno LIMIT 12');
        $s->execute([$q, $like, $like, $like, $q, addcslashes($q, '%_\\') . '%']);
        $produtos = array_map(static fn ($p) => self::montar($p, $vinc), $s->fetchAll());

        $familias = [];
        $qn = mb_strtoupper($q);

        foreach (self::familias() as $f) {
            if (str_contains(mb_strtoupper($f['nome']), $qn) || str_contains(mb_strtoupper((string) $f['subgrupo']), $qn)) {
                $familias[] = $f;
            }
        }

        return ['produtos' => $produtos, 'familias' => array_slice($familias, 0, 8)];
    }

    /** Ficha de um produto: identificacao pela descricao, linha, linhas da tabela e aplicacao. */
    public static function produto(int $id): ?array
    {
        $s = Database::connection()->prepare('SELECT ' . self::CAMPOS . ' FROM produtos p LEFT JOIN familias f ON f.id = p.familia_id WHERE p.id = ?');
        $s->execute([$id]);
        $p = $s->fetch();

        if (!$p) {
            return null;
        }

        $ident = CatalogoNeo::identificar(self::textoTecnico($p));
        $base = self::montar($p, self::vinculos(), $ident);
        $base['descricao_tecnica'] = (string) $p['descricao_tecnica'];
        $base['motivo'] = $ident['motivo'];
        $base['especificacao'] = CatalogoNeo::especificacao($ident);

        return $base;
    }

    /**
     * Produtos ativos cuja descricao aponta para a linha.
     * @return array<int, array> cada um com 'tabela' = casou com uma linha da tabela do catalogo
     */
    public static function produtosDaLinha(string $slug, int $limite = 400): array
    {
        $vinc = self::vinculos();
        $saida = [];

        foreach (Database::connection()->query('SELECT ' . self::CAMPOS . ' FROM produtos p LEFT JOIN familias f ON f.id = p.familia_id WHERE p.ativo = 1 ORDER BY p.codigo_uno') as $p) {
            $ident = CatalogoNeo::identificar(self::textoTecnico($p));

            if ($ident['linha'] !== $slug) {
                continue;
            }

            $item = self::montar($p, $vinc, $ident);
            $item['tabela'] = CatalogoNeo::especificacao($ident)['tabelas'] !== [];
            $saida[] = $item;

            if (count($saida) >= $limite) {
                break;
            }
        }

        return $saida;
    }
}
