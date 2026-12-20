<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;

/**
 * Campanhas do marketing: o "briefing" que o comercial recebe (mensagem,
 * argumentos de venda, publico, periodo e familias de cabos), com banner e
 * materiais. O marketing acompanha quem do time ja viu (prontidao) e o
 * resultado nas vendas das familias da campanha.
 */
final class MktCampanha
{
    public const SITUACOES = ['rascunho' => 'Rascunho', 'publicada' => 'Publicada', 'arquivada' => 'Arquivada'];
    public const CORES = ['#0D9488' => 'Turquesa', '#0284C7' => 'Azul', '#7C3AED' => 'Violeta', '#DB2777' => 'Magenta', '#EA580C' => 'Laranja', '#CA8A04' => 'Cobre', '#16A34A' => 'Verde', '#0F172A' => 'Grafite'];

    public static function buscar(int $id): ?array
    {
        $s = Database::connection()->prepare('SELECT c.*, u.nome AS autor FROM mkt_campanhas c LEFT JOIN usuarios u ON u.id = c.criado_por WHERE c.id = ?');
        $s->execute([$id]);
        $c = $s->fetch();

        return $c ? self::normalizar($c) : null;
    }

    public static function podeVer(array $c, Usuario $u): bool
    {
        return $u->pode('marketing.gerenciar') || ($u->pode('marketing.vitrine') && $c['situacao'] === 'publicada');
    }

    /** @param ?string $situacao null = todas menos arquivadas */
    public static function lista(?string $situacao = null, int $usuarioId = 0): array
    {
        $onde = $situacao === null ? "c.situacao <> 'arquivada'" : 'c.situacao = ?';
        $s = Database::connection()->prepare("SELECT c.*, u.nome AS autor,
                (SELECT COUNT(*) FROM mkt_materiais m WHERE m.campanha_id = c.id AND m.situacao = 'publicado') AS materiais,
                (SELECT COUNT(*) FROM mkt_campanha_leituras l WHERE l.campanha_id = c.id) AS leituras,
                EXISTS (SELECT 1 FROM mkt_campanha_leituras l WHERE l.campanha_id = c.id AND l.usuario_id = ?) AS lida
            FROM mkt_campanhas c LEFT JOIN usuarios u ON u.id = c.criado_por WHERE $onde
            ORDER BY (c.fim >= CURDATE()) DESC, c.inicio DESC, c.id DESC");
        $s->execute($situacao === null ? [$usuarioId] : [$usuarioId, $situacao]);

        return array_map([self::class, 'normalizar'], $s->fetchAll());
    }

    /** Publicadas e no periodo (para a vitrine e a tela inicial). */
    public static function ativas(int $usuarioId, bool $soDestaque = false): array
    {
        $s = Database::connection()->prepare("SELECT c.*, EXISTS (SELECT 1 FROM mkt_campanha_leituras l WHERE l.campanha_id = c.id AND l.usuario_id = ?) AS lida
            FROM mkt_campanhas c WHERE c.situacao = 'publicada' AND CURDATE() BETWEEN c.inicio AND c.fim" . ($soDestaque ? ' AND c.destaque = 1' : '') . '
            ORDER BY c.inicio DESC, c.id DESC LIMIT 8');
        $s->execute([$usuarioId]);

        return array_map([self::class, 'normalizar'], $s->fetchAll());
    }

    public static function naoLidas(int $usuarioId): int
    {
        $s = Database::connection()->prepare("SELECT COUNT(*) FROM mkt_campanhas c WHERE c.situacao = 'publicada' AND CURDATE() BETWEEN c.inicio AND c.fim
            AND NOT EXISTS (SELECT 1 FROM mkt_campanha_leituras l WHERE l.campanha_id = c.id AND l.usuario_id = ?)");
        $s->execute([$usuarioId]);

        return (int) $s->fetchColumn();
    }

    /** @param array{titulo:string, slogan:?string, briefing:?string, argumentos:?string, publico:?string, inicio:string, fim:string, cor:string, situacao:string, destaque:bool, familias:array} $d */
    public static function criar(array $d, ?string $banner, int $usuarioId): int
    {
        return Database::transacao(static function (\PDO $pdo) use ($d, $banner, $usuarioId): int {
            $pdo->prepare('INSERT INTO mkt_campanhas (titulo, slogan, briefing, argumentos, publico, inicio, fim, cor, banner_arquivo, situacao, destaque, publicada_em, criado_por)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$d['titulo'], $d['slogan'], $d['briefing'], $d['argumentos'], $d['publico'], $d['inicio'], $d['fim'], $d['cor'], $banner, $d['situacao'],
                    (int) $d['destaque'], $d['situacao'] === 'publicada' ? date('Y-m-d H:i:s') : null, $usuarioId]);
            $id = (int) $pdo->lastInsertId();
            self::definirFamilias($pdo, $id, $d['familias']);

            return $id;
        });
    }

    /** @return ?string banner antigo, quando trocado */
    public static function atualizar(int $id, array $d, ?string $banner): ?string
    {
        return Database::transacao(static function (\PDO $pdo) use ($id, $d, $banner): ?string {
            $s = $pdo->prepare('SELECT banner_arquivo FROM mkt_campanhas WHERE id = ? FOR UPDATE');
            $s->execute([$id]);
            $antigo = $s->fetchColumn() ?: null;
            $pdo->prepare("UPDATE mkt_campanhas SET titulo = ?, slogan = ?, briefing = ?, argumentos = ?, publico = ?, inicio = ?, fim = ?, cor = ?, situacao = ?, destaque = ?,
                    banner_arquivo = COALESCE(?, banner_arquivo), publicada_em = IF(? = 'publicada' AND publicada_em IS NULL, NOW(), publicada_em) WHERE id = ?")
                ->execute([$d['titulo'], $d['slogan'], $d['briefing'], $d['argumentos'], $d['publico'], $d['inicio'], $d['fim'], $d['cor'], $d['situacao'], (int) $d['destaque'],
                    $banner, $d['situacao'], $id]);
            self::definirFamilias($pdo, $id, $d['familias']);

            return $banner !== null ? $antigo : null;
        });
    }

    public static function removerBanner(int $id): ?string
    {
        $c = self::buscar($id);
        Database::connection()->prepare('UPDATE mkt_campanhas SET banner_arquivo = NULL WHERE id = ?')->execute([$id]);

        return $c['banner_arquivo'] ?? null;
    }

    public static function mudarSituacao(int $id, string $situacao): void
    {
        Database::connection()->prepare("UPDATE mkt_campanhas SET situacao = ?, publicada_em = IF(? = 'publicada' AND publicada_em IS NULL, NOW(), publicada_em) WHERE id = ?")
            ->execute([$situacao, $situacao, $id]);
    }

    /** Exclui a campanha; os materiais ficam (sem campanha). @return ?string banner */
    public static function excluir(int $id): ?string
    {
        $c = self::buscar($id);
        Database::connection()->prepare('DELETE FROM mkt_campanhas WHERE id = ?')->execute([$id]);

        return $c['banner_arquivo'] ?? null;
    }

    private static function definirFamilias(\PDO $pdo, int $id, array $familias): void
    {
        $pdo->prepare('DELETE FROM mkt_campanha_familias WHERE campanha_id = ?')->execute([$id]);
        $ins = $pdo->prepare('INSERT IGNORE INTO mkt_campanha_familias (campanha_id, familia_id) SELECT ?, id FROM familias WHERE id = ?');

        foreach (array_unique(array_map('intval', $familias)) as $f) {
            $ins->execute([$id, $f]);
        }
    }

    /** @return array<int, string> familia_id => nome */
    public static function familias(int $id): array
    {
        $s = Database::connection()->prepare("SELECT f.id, COALESCE(f.nome_exibicao, TRIM(CONCAT(f.subgrupo_02, ' ', f.secao))) AS nome
            FROM mkt_campanha_familias cf JOIN familias f ON f.id = cf.familia_id WHERE cf.campanha_id = ? ORDER BY nome");
        $s->execute([$id]);

        return array_map('strval', array_column($s->fetchAll(), 'nome', 'id'));
    }

    public static function marcarLida(int $id, int $usuarioId): void
    {
        Database::connection()->prepare('INSERT IGNORE INTO mkt_campanha_leituras (campanha_id, usuario_id, lido_em) VALUES (?, ?, NOW())')->execute([$id, $usuarioId]);
    }

    /**
     * Prontidao: quem do comercial (usuarios ativos com a vitrine) ja viu.
     * @return array{total:int, viram:int, pessoas:array<int, array{nome:string, lido_em:?string}>}
     */
    public static function prontidao(int $id): array
    {
        $s = Database::connection()->prepare("SELECT u.nome, l.lido_em FROM usuarios u
            LEFT JOIN mkt_campanha_leituras l ON l.usuario_id = u.id AND l.campanha_id = ?
            WHERE u.ativo = 1 AND (u.perfil = 'gestor' OR EXISTS (SELECT 1 FROM usuario_permissoes p WHERE p.usuario_id = u.id AND p.permissao = 'marketing.vitrine'))
            ORDER BY l.lido_em IS NULL, l.lido_em, u.nome");
        $s->execute([$id]);
        $pessoas = $s->fetchAll();

        return ['total' => count($pessoas), 'viram' => count(array_filter($pessoas, static fn ($p) => $p['lido_em'] !== null)), 'pessoas' => $pessoas];
    }

    /**
     * Vendas (ou faturamento) das familias da campanha no periodo da campanha
     * (ate hoje) contra o mesmo numero de dias imediatamente antes. Exato.
     * @return ?array{de:string, ate:string, antes_de:string, antes_ate:string, valor:string, anterior:string, variacao:?string, por_familia:array}
     */
    public static function resultado(array $c, string $base = 'vendas'): ?array
    {
        $familias = self::familias((int) $c['id']);

        if ($familias === [] || $c['inicio'] > date('Y-m-d')) {
            return null;
        }

        $de = $c['inicio'];
        $ate = min($c['fim'], date('Y-m-d'));
        $dias = (int) round((strtotime($ate) - strtotime($de)) / 86400) + 1;
        $antesAte = date('Y-m-d', (int) strtotime($de . ' -1 day'));
        $antesDe = date('Y-m-d', (int) strtotime($de . ' -' . $dias . ' day'));
        $agora = Indicadores::porChave($base, 'familia', ['de' => $de, 'ate' => $ate]);
        $antes = Indicadores::porChave($base, 'familia', ['de' => $antesDe, 'ate' => $antesAte]);
        $porFamilia = [];

        foreach ($familias as $id => $nome) {
            $porFamilia[] = ['nome' => $nome, 'valor' => (string) ($agora[(string) $id]['valor'] ?? '0.00'), 'anterior' => (string) ($antes[(string) $id]['valor'] ?? '0.00')];
        }

        usort($porFamilia, static fn ($a, $b) => (float) $b['valor'] <=> (float) $a['valor']);
        $valor = Meta::soma(array_column($porFamilia, 'valor'));
        $anterior = Meta::soma(array_column($porFamilia, 'anterior'));
        $s = Database::connection()->prepare('SELECT IF(CAST(? AS DECIMAL(30,2)) = 0, NULL, ROUND((CAST(? AS DECIMAL(30,2)) - CAST(? AS DECIMAL(30,2))) / CAST(? AS DECIMAL(30,2)) * 100, 2))');
        $s->execute([$anterior, $valor, $anterior, $anterior]);
        $var = $s->fetchColumn();

        return ['de' => $de, 'ate' => $ate, 'antes_de' => $antesDe, 'antes_ate' => $antesAte, 'valor' => $valor, 'anterior' => $anterior,
            'variacao' => $var === null ? null : (string) $var, 'por_familia' => $porFamilia, 'dias' => $dias];
    }

    /** "termina em 5 dias", "começa em 2 dias", "encerrada". */
    public static function prazoTexto(array $c): string
    {
        $hoje = strtotime(date('Y-m-d'));
        $ini = (int) floor((strtotime($c['inicio']) - $hoje) / 86400);
        $fim = (int) floor((strtotime($c['fim']) - $hoje) / 86400);

        return match (true) {
            $ini > 0 => 'Começa em ' . $ini . ' dia' . ($ini > 1 ? 's' : ''),
            $fim < 0 => 'Encerrada em ' . date('d/m', (int) strtotime($c['fim'])),
            $fim === 0 => 'Último dia',
            default => 'Termina em ' . $fim . ' dia' . ($fim > 1 ? 's' : ''),
        };
    }

    private static function normalizar(array $c): array
    {
        $c['id'] = (int) $c['id'];
        $c['destaque'] = (bool) $c['destaque'];

        foreach (['materiais', 'leituras'] as $k) {
            if (isset($c[$k])) {
                $c[$k] = (int) $c[$k];
            }
        }

        if (isset($c['lida'])) {
            $c['lida'] = (bool) $c['lida'];
        }

        $c['cor'] = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $c['cor']) ? $c['cor'] : '#0D9488';

        return $c;
    }
}
