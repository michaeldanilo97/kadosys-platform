<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;

/**
 * Familia = combinacao SECAO / SUBGRUPO / SUBGRUPO 02 da tabela de
 * produtos. Na planilha, SECAO e a bitola (10, 16, 35...) na maioria dos
 * produtos e o tipo do cabo nu (CA, CAA, CAL, ACAR) quando SUBGRUPO =
 * NU. Por isso a navegacao e hierarquica (SUBGRUPO > SUBGRUPO 02 >
 * SECAO) e nenhum nivel e tratado como "a" familia sem confirmacao.
 */
final class Familia
{
    public const NIVEIS = ['subgrupo' => 'Subgrupo', 'subgrupo_02' => 'Subgrupo 02', 'familia' => 'Seção'];

    /** Id da familia, criando se nao existir. */
    public static function garantir(string $secao, string $subgrupo, string $subgrupo02): int
    {
        $pdo = Database::connection();
        $pdo->prepare('INSERT IGNORE INTO familias (secao, subgrupo, subgrupo_02) VALUES (?, ?, ?)')->execute([$secao, $subgrupo, $subgrupo02]);
        $stmt = $pdo->prepare('SELECT id FROM familias WHERE secao = ? AND subgrupo = ? AND subgrupo_02 = ?');
        $stmt->execute([$secao, $subgrupo, $subgrupo02]);

        return (int) $stmt->fetchColumn();
    }

    public static function idExistente(string $secao, string $subgrupo, string $subgrupo02): ?int
    {
        $stmt = Database::connection()->prepare('SELECT id FROM familias WHERE secao = ? AND subgrupo = ? AND subgrupo_02 = ?');
        $stmt->execute([$secao, $subgrupo, $subgrupo02]);
        $id = $stmt->fetchColumn();

        return $id !== false ? (int) $id : null;
    }

    /**
     * Chave da familia pela regra da Neocable: SUBGRUPO 02; quando o
     * SUBGRUPO e NU, SUBGRUPO 02 + SECAO. null = dados insuficientes.
     * @return array{0:string, 1:string, 2:string}|null [secao, subgrupo, subgrupo_02]
     */
    public static function chaveDe(string $secao, string $subgrupo, string $subgrupo02): ?array
    {
        if ($subgrupo === '' || $subgrupo02 === '') {
            return null;
        }

        if (mb_strtoupper($subgrupo) === 'NU') {
            return $secao === '' ? null : [$secao, $subgrupo, $subgrupo02];
        }

        return ['', $subgrupo, $subgrupo02];
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM familias WHERE id = ?');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    /** @return array<int, array> todas, com contagem de produtos ativos */
    public static function todas(): array
    {
        return Database::connection()->query(
            'SELECT f.*, COUNT(p.id) AS produtos FROM familias f LEFT JOIN produtos p ON p.familia_id = f.id AND p.ativo = 1
             GROUP BY f.id ORDER BY f.subgrupo, f.subgrupo_02, f.secao'
        )->fetchAll();
    }

    /**
     * Arvore SUBGRUPO > SUBGRUPO 02 > familias, com totais e fotos.
     * @return array<string, array{produtos:int, foto:?string, itens: array<string, array{produtos:int, foto:?string, familias: array<int, array>}>}>
     */
    public static function arvore(): array
    {
        $fotos = self::fotos();
        $arvore = [];

        foreach (self::todas() as $f) {
            $sg = $f['subgrupo'];
            $sg2 = $f['subgrupo_02'];
            $arvore[$sg] ??= ['produtos' => 0, 'foto' => $fotos['subgrupo'][$sg] ?? null, 'itens' => []];
            $arvore[$sg]['itens'][$sg2] ??= ['produtos' => 0, 'foto' => $fotos['subgrupo_02'][$sg . '|' . $sg2] ?? null, 'familias' => []];
            $f['foto'] = self::fotoDe($f, $fotos);
            $arvore[$sg]['itens'][$sg2]['familias'][] = $f;
            $arvore[$sg]['itens'][$sg2]['produtos'] += (int) $f['produtos'];
            $arvore[$sg]['produtos'] += (int) $f['produtos'];
        }

        return $arvore;
    }

    /** @return array<string, array<string, string>> nivel => chave => arquivo */
    public static function fotos(): array
    {
        $saida = ['subgrupo' => [], 'subgrupo_02' => [], 'familia' => []];

        foreach (Database::connection()->query('SELECT nivel, chave, arquivo FROM familia_fotos')->fetchAll() as $r) {
            $saida[$r['nivel']][$r['chave']] = $r['arquivo'];
        }

        return $saida;
    }

    /** Foto mais especifica: da familia, senao do subgrupo 02, senao do subgrupo. */
    public static function fotoDe(array $familia, ?array $fotos = null): ?string
    {
        $fotos ??= self::fotos();

        return $fotos['familia'][(string) $familia['id']]
            ?? $fotos['subgrupo_02'][$familia['subgrupo'] . '|' . $familia['subgrupo_02']]
            ?? $fotos['subgrupo'][$familia['subgrupo']]
            ?? null;
    }

    public static function chaveFoto(string $nivel, array $familia): string
    {
        return match ($nivel) {
            'subgrupo' => $familia['subgrupo'],
            'subgrupo_02' => $familia['subgrupo'] . '|' . $familia['subgrupo_02'],
            default => (string) $familia['id'],
        };
    }

    /** Grava a foto do nivel e devolve o arquivo anterior (para apagar), se havia. */
    public static function definirFoto(string $nivel, string $chave, string $arquivo, int $usuarioId): ?string
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT arquivo FROM familia_fotos WHERE nivel = ? AND chave = ?');
        $stmt->execute([$nivel, $chave]);
        $anterior = $stmt->fetchColumn();
        $pdo->prepare('INSERT INTO familia_fotos (nivel, chave, arquivo, enviado_por) VALUES (?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE arquivo = VALUES(arquivo), enviado_por = VALUES(enviado_por), created_at = NOW()')
            ->execute([$nivel, $chave, $arquivo, $usuarioId]);
        LogOperacao::registrar($usuarioId, 'familia_foto', $nivel . ':' . $chave, ['arquivo' => $arquivo]);

        return $anterior !== false ? (string) $anterior : null;
    }

    public static function removerFoto(string $nivel, string $chave, int $usuarioId): ?string
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT arquivo FROM familia_fotos WHERE nivel = ? AND chave = ?');
        $stmt->execute([$nivel, $chave]);
        $anterior = $stmt->fetchColumn();
        $pdo->prepare('DELETE FROM familia_fotos WHERE nivel = ? AND chave = ?')->execute([$nivel, $chave]);
        LogOperacao::registrar($usuarioId, 'familia_foto_removida', $nivel . ':' . $chave);

        return $anterior !== false ? (string) $anterior : null;
    }

    public static function renomear(array $familia, ?string $nome, int $usuarioId): void
    {
        Database::connection()->prepare('UPDATE familias SET nome_exibicao = ? WHERE id = ?')->execute([$nome, $familia['id']]);
        Alteracao::registrar('familia', (int) $familia['id'], ['nome_exibicao' => $familia['nome_exibicao']], ['nome_exibicao' => $nome], 'manual', $usuarioId);
    }

    /** Nome para exibir: o definido pelo gestor ou a composicao dos campos. */
    public static function nome(array $f): string
    {
        if (!empty($f['nome_exibicao'])) {
            return (string) $f['nome_exibicao'];
        }

        // Regra da Neocable: familia = SUBGRUPO 02; no NU, + SECAO.
        // Linhas de produto trazem a secao da familia como familia_secao.
        $secao = array_key_exists('familia_secao', $f) ? $f['familia_secao'] : $f['secao'];

        return trim($f['subgrupo_02'] . ' ' . $secao);
    }
}
