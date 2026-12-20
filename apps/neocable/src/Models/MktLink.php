<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;

/**
 * Link rastreavel: o vendedor envia o material ao cliente e ve quando ele
 * abriu. Guarda so contagem e data/hora (nada de IP ou dado de quem abriu).
 */
final class MktLink
{
    /** Robos de pre-visualizacao (WhatsApp, e-mail...) nao contam como abertura. */
    private const ROBOS = '/bot|crawl|spider|preview|facebookexternalhit|whatsapp|telegram|slack|discord|linkedin|skype|outlook|google-?(image|read)|headless|curl|wget|python|java\//i';

    public static function criar(int $materialId, int $usuarioId, ?int $clienteId, ?string $rotulo): array
    {
        $token = bin2hex(random_bytes(16));
        Database::connection()->prepare('INSERT INTO mkt_links (token, material_id, usuario_id, cliente_id, rotulo) VALUES (?, ?, ?, ?, ?)')
            ->execute([$token, $materialId, $usuarioId, $clienteId, $rotulo]);
        $id = (int) Database::connection()->lastInsertId();
        MktMaterial::evento($materialId, 'compartilhou', $usuarioId, $id);

        return ['id' => $id, 'token' => $token];
    }

    public static function porToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }

        $s = Database::connection()->prepare('SELECT l.*, u.nome AS vendedor FROM mkt_links l JOIN usuarios u ON u.id = l.usuario_id WHERE l.token = ? AND l.ativo = 1');
        $s->execute([$token]);
        $l = $s->fetch();

        return $l ?: null;
    }

    public static function ehRobo(string $userAgent): bool
    {
        return $userAgent === '' || preg_match(self::ROBOS, $userAgent) === 1;
    }

    public static function registrarAbertura(array $link): void
    {
        Database::connection()->prepare('UPDATE mkt_links SET aberturas = aberturas + 1, primeira_abertura = COALESCE(primeira_abertura, NOW()), ultima_abertura = NOW() WHERE id = ?')
            ->execute([$link['id']]);
        MktMaterial::evento((int) $link['material_id'], 'cliente_abriu', null, (int) $link['id']);
    }

    public static function registrarDownload(array $link): void
    {
        Database::connection()->prepare('UPDATE mkt_links SET downloads = downloads + 1 WHERE id = ?')->execute([$link['id']]);
        MktMaterial::evento((int) $link['material_id'], 'cliente_baixou', null, (int) $link['id']);
    }

    /** Envios do vendedor, com quantas vezes o cliente abriu. */
    public static function doUsuario(int $usuarioId, int $limite = 100): array
    {
        $s = Database::connection()->prepare('SELECT l.*, m.titulo, m.tipo, m.previa, c.codigo_uno, COALESCE(c.nome_fantasia, c.razao_social) AS cliente
            FROM mkt_links l JOIN mkt_materiais m ON m.id = l.material_id LEFT JOIN clientes c ON c.id = l.cliente_id
            WHERE l.usuario_id = ? ORDER BY COALESCE(l.ultima_abertura, l.created_at) DESC, l.id DESC LIMIT ' . max(1, $limite));
        $s->execute([$usuarioId]);

        return $s->fetchAll();
    }

    public static function buscar(int $id): ?array
    {
        $s = Database::connection()->prepare('SELECT * FROM mkt_links WHERE id = ?');
        $s->execute([$id]);

        return $s->fetch() ?: null;
    }

    public static function desativar(int $id, int $usuarioId): void
    {
        Database::connection()->prepare('UPDATE mkt_links SET ativo = 0 WHERE id = ? AND usuario_id = ?')->execute([$id, $usuarioId]);
    }

    /** Aberturas novas para avisar o vendedor (uma vez cada). */
    public static function aberturasParaAvisar(int $usuarioId): array
    {
        return Database::transacao(static function (\PDO $pdo) use ($usuarioId): array {
            $s = $pdo->prepare('SELECT l.id, l.rotulo, l.aberturas, m.titulo, COALESCE(c.nome_fantasia, c.razao_social) AS cliente
                FROM mkt_links l JOIN mkt_materiais m ON m.id = l.material_id LEFT JOIN clientes c ON c.id = l.cliente_id
                WHERE l.usuario_id = ? AND l.aberturas > l.aberturas_avisadas ORDER BY l.ultima_abertura DESC LIMIT 5 FOR UPDATE');
            $s->execute([$usuarioId]);
            $linhas = $s->fetchAll();
            $pdo->prepare('UPDATE mkt_links SET aberturas_avisadas = aberturas WHERE usuario_id = ? AND aberturas > aberturas_avisadas')->execute([$usuarioId]);

            return array_map(static fn ($l) => ['para' => (string) ($l['cliente'] ?: ($l['rotulo'] ?: 'Seu cliente')), 'titulo' => (string) $l['titulo'], 'vezes' => (int) $l['aberturas']], $linhas);
        });
    }
}
