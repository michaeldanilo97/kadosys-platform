<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;

/**
 * Materiais de marketing: catalogos, banners, fichas tecnicas,
 * apresentacoes, videos, posts e certificados.
 *
 * O marketing publica (Estudio); o comercial ve so os publicados e dentro
 * da validade (Vitrine). Trocar o arquivo cria uma nova versao: o link que
 * o vendedor ja mandou ao cliente passa a abrir a versao nova.
 */
final class MktMaterial
{
    /** tipo => [rotulo, icone (emoji), cor] */
    public const TIPOS = [
        'catalogo' => ['Catálogo', '📘', '#0EA5E9'],
        'banner' => ['Banner', '🖼️', '#F59E0B'],
        'ficha' => ['Ficha técnica', '📐', '#14B8A6'],
        'apresentacao' => ['Apresentação', '📊', '#8B5CF6'],
        'video' => ['Vídeo', '🎬', '#EF4444'],
        'post' => ['Post para redes', '📱', '#EC4899'],
        'certificado' => ['Certificado / homologação', '🏅', '#22C55E'],
        'outro' => ['Outro', '📎', '#64748B'],
    ];

    public const SITUACOES = ['rascunho' => 'Rascunho', 'publicado' => 'Publicado', 'arquivado' => 'Arquivado'];

    private const SELECT = 'SELECT m.*, c.titulo AS campanha, c.cor AS campanha_cor, u.nome AS autor,
            (m.validade IS NOT NULL AND m.validade < CURDATE()) AS vencido
        FROM mkt_materiais m LEFT JOIN mkt_campanhas c ON c.id = m.campanha_id LEFT JOIN usuarios u ON u.id = m.criado_por';

    public static function buscar(int $id): ?array
    {
        $s = Database::connection()->prepare(self::SELECT . ' WHERE m.id = ?');
        $s->execute([$id]);
        $m = $s->fetch();

        return $m ? self::normalizar($m) : null;
    }

    /** O comercial ve: publicado e dentro da validade. O marketing ve tudo. */
    public static function podeVer(array $m, Usuario $u): bool
    {
        return $u->pode('marketing.gerenciar') || ($u->pode('marketing.vitrine') && self::naVitrine($m));
    }

    /** Na vitrine do comercial: publicado, dentro da validade e marcado para o comercial. */
    public static function naVitrine(array $m): bool
    {
        return self::publicadoValido($m) && $m['para_comercial'];
    }

    /** Publicado e dentro da validade (vale para qualquer publico). */
    public static function publicadoValido(array $m): bool
    {
        return $m['situacao'] === 'publicado' && !$m['vencido'];
    }

    /** Pode ir para o cliente por link? */
    public static function compartilhavel(array $m): bool
    {
        return self::naVitrine($m) && $m['compartilhavel'] && ($m['arquivo'] !== null || $m['link_externo'] !== null);
    }

    /**
     * Lista com filtros. $vitrine = true: so publicados dentro da validade.
     * @param array{busca?:string, tipo?:string, familia?:int, campanha?:int, situacao?:string, favoritos?:bool} $f
     */
    public static function lista(array $f, bool $vitrine, int $usuarioId): array
    {
        $onde = [];
        $p = [$usuarioId];

        if ($vitrine) {
            $onde[] = "m.situacao = 'publicado' AND (m.validade IS NULL OR m.validade >= CURDATE()) AND m.para_comercial = 1";
        } elseif (!empty($f['situacao']) && isset(self::SITUACOES[$f['situacao']])) {
            $onde[] = 'm.situacao = ?';
            $p[] = $f['situacao'];
        } elseif (($f['situacao'] ?? '') !== 'todos') {
            $onde[] = "m.situacao <> 'arquivado'";
        }

        if (!empty($f['tipo']) && isset(self::TIPOS[$f['tipo']])) {
            $onde[] = 'm.tipo = ?';
            $p[] = $f['tipo'];
        }

        if (!empty($f['familia'])) {
            $onde[] = 'EXISTS (SELECT 1 FROM mkt_material_familias mf WHERE mf.material_id = m.id AND mf.familia_id = ?)';
            $p[] = (int) $f['familia'];
        }

        if (!empty($f['campanha'])) {
            $onde[] = 'm.campanha_id = ?';
            $p[] = (int) $f['campanha'];
        }

        if (!empty($f['favoritos'])) {
            $onde[] = 'fav.material_id IS NOT NULL';
        }

        if (($f['busca'] ?? '') !== '') {
            $onde[] = '(m.titulo LIKE ? OR m.descricao LIKE ? OR c.titulo LIKE ?)';
            $termo = '%' . addcslashes((string) $f['busca'], '%_\\') . '%';
            array_push($p, $termo, $termo, $termo);
        }

        $sql = 'SELECT m.*, c.titulo AS campanha, c.cor AS campanha_cor, u.nome AS autor, (m.validade IS NOT NULL AND m.validade < CURDATE()) AS vencido,
                fav.material_id IS NOT NULL AS favorito,
                (SELECT COUNT(*) FROM mkt_eventos e WHERE e.material_id = m.id AND e.tipo IN (\'baixou\', \'cliente_baixou\')) AS downloads,
                (SELECT COUNT(*) FROM mkt_links l WHERE l.material_id = m.id) AS envios
            FROM mkt_materiais m LEFT JOIN mkt_campanhas c ON c.id = m.campanha_id LEFT JOIN usuarios u ON u.id = m.criado_por
            LEFT JOIN mkt_favoritos fav ON fav.material_id = m.id AND fav.usuario_id = ?'
            . ($onde === [] ? '' : ' WHERE ' . implode(' AND ', $onde))
            . ' ORDER BY m.destaque DESC, COALESCE(m.publicado_em, m.created_at) DESC, m.id DESC LIMIT 300';
        $s = Database::connection()->prepare($sql);
        $s->execute($p);
        $linhas = array_map([self::class, 'normalizar'], $s->fetchAll());
        $familias = self::familiasDe(array_column($linhas, 'id'));

        foreach ($linhas as &$l) {
            $l['familias'] = $familias[$l['id']] ?? [];
        }

        return $linhas;
    }

    /** @param array<int, int> $ids @return array<int, array<int, string>> material => [familia_id => nome] */
    public static function familiasDe(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $s = Database::connection()->prepare("SELECT mf.material_id, f.id, COALESCE(f.nome_exibicao, TRIM(CONCAT(f.subgrupo_02, ' ', f.secao))) AS nome
            FROM mkt_material_familias mf JOIN familias f ON f.id = mf.familia_id WHERE mf.material_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY nome');
        $s->execute(array_values(array_map('intval', $ids)));
        $saida = [];

        foreach ($s->fetchAll() as $r) {
            $saida[(int) $r['material_id']][(int) $r['id']] = (string) $r['nome'];
        }

        return $saida;
    }

    /** @param array{titulo:string, tipo:string, descricao:?string, mensagem:?string, campanha_id:?int, link_externo:?string, validade:?string, compartilhavel:bool, destaque:bool, situacao:string, familias:array} $d */
    public static function criar(array $d, ?array $arquivo, int $usuarioId): int
    {
        return Database::transacao(static function (\PDO $pdo) use ($d, $arquivo, $usuarioId): int {
            $pdo->prepare('INSERT INTO mkt_materiais (campanha_id, tipo, titulo, descricao, mensagem, arquivo, nome_original, mime, tamanho, previa, link_externo,
                    validade, compartilhavel, para_comercial, destaque, situacao, publicado_em, criado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$d['campanha_id'], $d['tipo'], $d['titulo'], $d['descricao'], $d['mensagem'], $arquivo['arquivo'] ?? null, $arquivo['nome_original'] ?? null,
                    $arquivo['mime'] ?? null, $arquivo['tamanho'] ?? null, $arquivo['previa'] ?? null, $d['link_externo'], $d['validade'], (int) $d['compartilhavel'],
                    (int) ($d['para_comercial'] ?? true), (int) $d['destaque'], $d['situacao'], $d['situacao'] === 'publicado' ? date('Y-m-d H:i:s') : null, $usuarioId]);
            $id = (int) $pdo->lastInsertId();

            if (($arquivo['arquivo'] ?? null) !== null) {
                self::registrarVersao($pdo, $id, 1, $arquivo, 'Primeira versão', $usuarioId);
            }

            self::definirFamilias($pdo, $id, $d['familias']);
            self::definirSetores($pdo, $id, $d['setores'] ?? []);

            return $id;
        });
    }

    public static function atualizar(int $id, array $d): void
    {
        Database::transacao(static function (\PDO $pdo) use ($id, $d): void {
            $pdo->prepare("UPDATE mkt_materiais SET campanha_id = ?, tipo = ?, titulo = ?, descricao = ?, mensagem = ?, link_externo = ?, validade = ?, compartilhavel = ?,
                    para_comercial = ?, destaque = ?, situacao = ?, publicado_em = IF(? = 'publicado' AND publicado_em IS NULL, NOW(), publicado_em) WHERE id = ?")
                ->execute([$d['campanha_id'], $d['tipo'], $d['titulo'], $d['descricao'], $d['mensagem'], $d['link_externo'], $d['validade'], (int) $d['compartilhavel'],
                    (int) ($d['para_comercial'] ?? true), (int) $d['destaque'], $d['situacao'], $d['situacao'], $id]);
            self::definirFamilias($pdo, $id, $d['familias']);
            self::definirSetores($pdo, $id, $d['setores'] ?? []);
        });
    }

    /** Novo arquivo: vira a versao atual. @return ?string previa antiga (para apagar) */
    public static function novaVersao(int $id, array $arquivo, ?string $nota, int $usuarioId): ?string
    {
        return Database::transacao(static function (\PDO $pdo) use ($id, $arquivo, $nota, $usuarioId): ?string {
            $s = $pdo->prepare('SELECT versao, previa, arquivo FROM mkt_materiais WHERE id = ? FOR UPDATE');
            $s->execute([$id]);
            $atual = $s->fetch();
            $versao = $atual['arquivo'] === null ? (int) $atual['versao'] : (int) $atual['versao'] + 1;
            $pdo->prepare('UPDATE mkt_materiais SET arquivo = ?, nome_original = ?, mime = ?, tamanho = ?, previa = ?, versao = ? WHERE id = ?')
                ->execute([$arquivo['arquivo'], $arquivo['nome_original'], $arquivo['mime'], $arquivo['tamanho'], $arquivo['previa'], $versao, $id]);
            self::registrarVersao($pdo, $id, $versao, $arquivo, $nota, $usuarioId);

            return $atual['previa'];
        });
    }

    private static function registrarVersao(\PDO $pdo, int $id, int $versao, array $a, ?string $nota, int $usuarioId): void
    {
        $pdo->prepare('INSERT INTO mkt_material_versoes (material_id, versao, arquivo, nome_original, mime, tamanho, nota, enviado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$id, $versao, $a['arquivo'], $a['nome_original'], $a['mime'], $a['tamanho'], $nota, $usuarioId]);
    }

    public static function versoes(int $id): array
    {
        $s = Database::connection()->prepare('SELECT v.*, u.nome AS autor FROM mkt_material_versoes v LEFT JOIN usuarios u ON u.id = v.enviado_por WHERE v.material_id = ? ORDER BY v.versao DESC');
        $s->execute([$id]);

        return $s->fetchAll();
    }

    public static function versao(int $id, int $versaoId): ?array
    {
        $s = Database::connection()->prepare('SELECT * FROM mkt_material_versoes WHERE material_id = ? AND id = ?');
        $s->execute([$id, $versaoId]);

        return $s->fetch() ?: null;
    }

    private static function definirFamilias(\PDO $pdo, int $id, array $familias): void
    {
        $pdo->prepare('DELETE FROM mkt_material_familias WHERE material_id = ?')->execute([$id]);
        $ins = $pdo->prepare('INSERT IGNORE INTO mkt_material_familias (material_id, familia_id) SELECT ?, id FROM familias WHERE id = ?');

        foreach (array_unique(array_map('intval', $familias)) as $f) {
            $ins->execute([$id, $f]);
        }
    }

    public static function mudarSituacao(int $id, string $situacao): void
    {
        Database::connection()->prepare("UPDATE mkt_materiais SET situacao = ?, publicado_em = IF(? = 'publicado' AND publicado_em IS NULL, NOW(), publicado_em) WHERE id = ?")
            ->execute([$situacao, $situacao, $id]);
    }

    /** @return array<int, string> arquivos para apagar do disco */
    public static function excluir(int $id): array
    {
        return Database::transacao(static function (\PDO $pdo) use ($id): array {
            $s = $pdo->prepare('SELECT arquivo FROM mkt_material_versoes WHERE material_id = ? UNION SELECT arquivo FROM mkt_materiais WHERE id = ? UNION SELECT previa FROM mkt_materiais WHERE id = ?');
            $s->execute([$id, $id, $id]);
            $arquivos = array_values(array_filter($s->fetchAll(\PDO::FETCH_COLUMN)));
            $pdo->prepare('DELETE FROM mkt_materiais WHERE id = ?')->execute([$id]);

            return $arquivos;
        });
    }

    public static function evento(int $materialId, string $tipo, ?int $usuarioId, ?int $linkId = null): void
    {
        Database::connection()->prepare('INSERT INTO mkt_eventos (material_id, usuario_id, link_id, tipo, created_at) VALUES (?, ?, ?, ?, NOW())')
            ->execute([$materialId, $usuarioId, $linkId, $tipo]);
    }

    public static function favoritar(int $materialId, int $usuarioId): bool
    {
        $pdo = Database::connection();
        $del = $pdo->prepare('DELETE FROM mkt_favoritos WHERE usuario_id = ? AND material_id = ?');
        $del->execute([$usuarioId, $materialId]);

        if ($del->rowCount() > 0) {
            return false;
        }

        $pdo->prepare('INSERT IGNORE INTO mkt_favoritos (usuario_id, material_id) VALUES (?, ?)')->execute([$usuarioId, $materialId]);

        return true;
    }

    /** Materiais da vitrine para cabos destas familias (ex.: itens de uma proposta). */
    public static function paraFamilias(array $familiaIds, int $limite = 6): array
    {
        $familiaIds = array_values(array_unique(array_filter(array_map('intval', $familiaIds))));

        if ($familiaIds === []) {
            return [];
        }

        $s = Database::connection()->prepare("SELECT m.id, m.titulo, m.tipo, m.previa, m.compartilhavel, COUNT(*) AS acertos
            FROM mkt_materiais m JOIN mkt_material_familias mf ON mf.material_id = m.id
            WHERE mf.familia_id IN (" . implode(',', array_fill(0, count($familiaIds), '?')) . ") AND m.situacao = 'publicado' AND (m.validade IS NULL OR m.validade >= CURDATE()) AND m.para_comercial = 1
            GROUP BY m.id ORDER BY acertos DESC, m.destaque DESC, m.publicado_em DESC LIMIT " . max(1, $limite));
        $s->execute($familiaIds);

        return $s->fetchAll();
    }

    /** Outros materiais da mesma campanha ou das mesmas familias. */
    public static function relacionados(array $m, int $limite = 4): array
    {
        $s = Database::connection()->prepare("SELECT DISTINCT m.id, m.titulo, m.tipo, m.previa FROM mkt_materiais m
            LEFT JOIN mkt_material_familias mf ON mf.material_id = m.id
            WHERE m.id <> ? AND m.situacao = 'publicado' AND (m.validade IS NULL OR m.validade >= CURDATE()) AND m.para_comercial = 1
              AND ((? IS NOT NULL AND m.campanha_id = ?) OR mf.familia_id IN (SELECT familia_id FROM mkt_material_familias WHERE material_id = ?))
            ORDER BY m.id DESC LIMIT " . max(1, $limite));
        $s->execute([$m['id'], $m['campanha_id'], $m['campanha_id'], $m['id']]);

        return $s->fetchAll();
    }

    /** Publicados depois da ultima visita a vitrine. */
    public static function novosDesde(?string $quando): int
    {
        $s = Database::connection()->prepare("SELECT COUNT(*) FROM mkt_materiais WHERE situacao = 'publicado' AND (validade IS NULL OR validade >= CURDATE()) AND para_comercial = 1 AND publicado_em > ?");
        $s->execute([$quando ?? '1970-01-01']);

        return (int) $s->fetchColumn();
    }

    public static function ultimaVisita(int $usuarioId): ?string
    {
        $s = Database::connection()->prepare('SELECT vitrine_em FROM mkt_visitas WHERE usuario_id = ?');
        $s->execute([$usuarioId]);

        return $s->fetchColumn() ?: null;
    }

    public static function marcarVisita(int $usuarioId): void
    {
        Database::connection()->prepare('INSERT INTO mkt_visitas (usuario_id, vitrine_em) VALUES (?, NOW()) ON DUPLICATE KEY UPDATE vitrine_em = NOW()')->execute([$usuarioId]);
    }

    /** "vence em 3 dias", "vencido", null. */
    public static function validadeTexto(?string $validade): ?string
    {
        if ($validade === null) {
            return null;
        }

        $dias = (int) floor((strtotime($validade) - strtotime(date('Y-m-d'))) / 86400);

        return match (true) {
            $dias < 0 => 'Vencido em ' . date('d/m/Y', (int) strtotime($validade)),
            $dias === 0 => 'Vence hoje',
            $dias <= 30 => 'Vence em ' . $dias . ' dia' . ($dias > 1 ? 's' : ''),
            default => 'Válido até ' . date('d/m/Y', (int) strtotime($validade)),
        };
    }

    /** @param array<int, string> $setores */
    private static function definirSetores(\PDO $pdo, int $id, array $setores): void
    {
        $pdo->prepare('DELETE FROM mkt_material_setores WHERE material_id = ?')->execute([$id]);
        $ins = $pdo->prepare('INSERT IGNORE INTO mkt_material_setores (material_id, setor) VALUES (?, ?)');

        foreach (array_unique($setores) as $setor) {
            if (\Neo\Core\Setores::existe($setor)) {
                $ins->execute([$id, $setor]);
            }
        }
    }

    /** @return array<int, string> */
    public static function setoresDe(int $id): array
    {
        $s = Database::connection()->prepare('SELECT setor FROM mkt_material_setores WHERE material_id = ? ORDER BY setor');
        $s->execute([$id]);

        return $s->fetchAll(\PDO::FETCH_COLUMN);
    }

    /**
     * Arquivos que o marketing liberou para o setor da pessoa (tela Arquivos).
     * Gestor e marketing veem tudo o que foi liberado para algum setor.
     */
    public static function paraSetor(Usuario $u, string $busca = ''): array
    {
        $tudo = $u->ehGestor() || $u->pode('marketing.gerenciar');

        if (!$tudo && !\Neo\Core\Setores::existe($u->setor)) {
            return [];
        }

        $p = [];
        $onde = "m.situacao = 'publicado' AND (m.validade IS NULL OR m.validade >= CURDATE()) AND (m.arquivo IS NOT NULL OR m.link_externo IS NOT NULL)";

        if ($tudo) {
            $onde .= ' AND EXISTS (SELECT 1 FROM mkt_material_setores ms WHERE ms.material_id = m.id)';
        } else {
            $onde .= ' AND EXISTS (SELECT 1 FROM mkt_material_setores ms WHERE ms.material_id = m.id AND ms.setor = ?)';
            $p[] = $u->setor;
        }

        if ($busca !== '') {
            $onde .= ' AND (m.titulo LIKE ? OR m.descricao LIKE ?)';
            $t = '%' . addcslashes($busca, '%_\\') . '%';
            array_push($p, $t, $t);
        }

        $s = Database::connection()->prepare(self::SELECT . ' WHERE ' . $onde . ' ORDER BY m.destaque DESC, m.publicado_em DESC, m.id DESC LIMIT 300');
        $s->execute($p);
        $linhas = array_map([self::class, 'normalizar'], $s->fetchAll());
        $ids = array_column($linhas, 'id');
        $setores = [];

        if ($ids !== []) {
            foreach (Database::connection()->query('SELECT material_id, setor FROM mkt_material_setores WHERE material_id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY setor') as $r) {
                $setores[(int) $r['material_id']][] = (string) $r['setor'];
            }
        }

        foreach ($linhas as &$l) {
            $l['setores'] = $setores[$l['id']] ?? [];
        }

        return $linhas;
    }

    /** A pessoa pode baixar pela tela Arquivos? */
    public static function liberadoPara(array $m, Usuario $u): bool
    {
        if (!self::publicadoValido($m)) {
            return $u->pode('marketing.gerenciar');
        }

        $setores = self::setoresDe($m['id']);

        if ($setores === []) {
            return false;
        }

        return $u->ehGestor() || $u->pode('marketing.gerenciar') || in_array($u->setor, $setores, true);
    }

    /** Video do YouTube/Vimeo: endereco do player embutido (sem rastreio quando possivel). */
    public static function videoEmbutido(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        if (preg_match('~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $m)) {
            return 'https://www.youtube-nocookie.com/embed/' . $m[1];
        }

        if (preg_match('~^https?://(?:www\.)?vimeo\.com/(\d{6,12})~', $url, $m)) {
            return 'https://player.vimeo.com/video/' . $m[1] . '?dnt=1';
        }

        return null;
    }

    private static function normalizar(array $m): array
    {
        foreach (['id', 'versao', 'tamanho'] as $c) {
            $m[$c] = $m[$c] === null ? null : (int) $m[$c];
        }

        $m['campanha_id'] = $m['campanha_id'] === null ? null : (int) $m['campanha_id'];
        $m['compartilhavel'] = (bool) $m['compartilhavel'];
        $m['para_comercial'] = (bool) ($m['para_comercial'] ?? true);
        $m['destaque'] = (bool) $m['destaque'];
        $m['vencido'] = (bool) $m['vencido'];

        if (array_key_exists('favorito', $m)) {
            $m['favorito'] = (bool) $m['favorito'];
        }

        return $m;
    }
}
