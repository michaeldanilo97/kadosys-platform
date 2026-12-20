<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;
use Neo\Core\Setores;
use PDO;

/**
 * Avisos para todos, para setores e/ou para pessoas escolhidas. Quem recebe
 * ve o aviso na tela (o alerta so some quando a pessoa confirma "Entendi")
 * e o autor acompanha quem ja viu e quem confirmou.
 */
final class Aviso
{
    public const NIVEIS = [
        'info' => ['Informativo', '💬'],
        'importante' => ['Importante', '📣'],
        'urgente' => ['Urgente', '🚨'],
    ];

    /** Condicao SQL: o usuario $u e destinatario do aviso $a (sem o autor). */
    private const DESTINO = "u.ativo = 1 AND u.id <> COALESCE(a.criado_por, 0) AND (a.para_todos = 1
        OR EXISTS (SELECT 1 FROM aviso_setores s WHERE s.aviso_id = a.id AND s.setor = u.setor)
        OR EXISTS (SELECT 1 FROM aviso_usuarios au WHERE au.aviso_id = a.id AND au.usuario_id = u.id))";

    /** Condicao SQL: o aviso $a esta no ar. */
    private const NO_AR = 'a.cancelado_em IS NULL AND a.inicio <= NOW() AND (a.fim IS NULL OR a.fim > NOW())';

    /**
     * @param array{titulo:string, mensagem:string, nivel:string, link:?string, para_todos:bool, enviar_email:bool, na_tv:bool, inicio:string, fim:?string} $d
     * @param array<int, string> $setores
     * @param array<int, int> $usuarios
     */
    public static function criar(array $d, array $setores, array $usuarios, int $criadorId): int
    {
        return Database::transacao(static function (PDO $pdo) use ($d, $setores, $usuarios, $criadorId): int {
            $pdo->prepare('INSERT INTO avisos (titulo, mensagem, nivel, link, para_todos, enviar_email, na_tv, inicio, fim, criado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$d['titulo'], $d['mensagem'], $d['nivel'], $d['link'], (int) $d['para_todos'], (int) $d['enviar_email'], (int) $d['na_tv'], $d['inicio'], $d['fim'], $criadorId]);
            $id = (int) $pdo->lastInsertId();
            $s = $pdo->prepare('INSERT IGNORE INTO aviso_setores (aviso_id, setor) VALUES (?, ?)');

            foreach (array_unique($setores) as $setor) {
                if (Setores::existe($setor)) {
                    $s->execute([$id, $setor]);
                }
            }

            $u = $pdo->prepare('INSERT IGNORE INTO aviso_usuarios (aviso_id, usuario_id) SELECT ?, id FROM usuarios WHERE id = ? AND ativo = 1');

            foreach (array_unique(array_map('intval', $usuarios)) as $uid) {
                $u->execute([$id, $uid]);
            }

            return $id;
        });
    }

    public static function buscar(int $id): ?array
    {
        $s = Database::connection()->prepare('SELECT a.*, u.nome AS autor, u.foto_arquivo AS autor_foto, u.setor AS autor_setor FROM avisos a LEFT JOIN usuarios u ON u.id = a.criado_por WHERE a.id = ?');
        $s->execute([$id]);
        $a = $s->fetch();

        if (!$a) {
            return null;
        }

        $a['setores'] = self::setoresDe($id);
        $a['usuarios'] = self::usuariosDe($id);

        return $a;
    }

    /** @return array<int, string> */
    public static function setoresDe(int $id): array
    {
        $s = Database::connection()->prepare('SELECT setor FROM aviso_setores WHERE aviso_id = ? ORDER BY setor');
        $s->execute([$id]);

        return $s->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return array<int, string> id => nome */
    public static function usuariosDe(int $id): array
    {
        $s = Database::connection()->prepare('SELECT u.id, u.nome FROM aviso_usuarios au JOIN usuarios u ON u.id = au.usuario_id WHERE au.aviso_id = ? ORDER BY u.nome');
        $s->execute([$id]);

        return array_column($s->fetchAll(), 'nome', 'id');
    }

    public static function ehDestinatario(int $avisoId, int $usuarioId): bool
    {
        $s = Database::connection()->prepare('SELECT 1 FROM avisos a JOIN usuarios u ON u.id = ? WHERE a.id = ? AND ' . self::DESTINO);
        $s->execute([$usuarioId, $avisoId]);

        return (bool) $s->fetchColumn();
    }

    public static function podeVer(array $a, Usuario $u): bool
    {
        return $u->ehGestor() || (int) $a['criado_por'] === $u->id || self::ehDestinatario((int) $a['id'], $u->id);
    }

    public static function podeAcompanhar(array $a, Usuario $u): bool
    {
        return $u->ehGestor() || (int) $a['criado_por'] === $u->id;
    }

    /**
     * Avisos no ar que o usuario ainda nao confirmou. Marca a primeira exibicao.
     * @return array<int, array<string, mixed>>
     */
    public static function pendentes(int $usuarioId): array
    {
        $pdo = Database::connection();
        $s = $pdo->prepare("SELECT a.id, a.titulo, a.mensagem, a.nivel, a.link, a.inicio, COALESCE(c.nome, 'Equipe') AS autor, c.foto_arquivo AS autor_foto
            FROM avisos a JOIN usuarios u ON u.id = ? LEFT JOIN usuarios c ON c.id = a.criado_por
            LEFT JOIN aviso_leituras l ON l.aviso_id = a.id AND l.usuario_id = u.id
            WHERE " . self::NO_AR . ' AND ' . self::DESTINO . " AND l.confirmado_em IS NULL
            ORDER BY FIELD(a.nivel, 'urgente', 'importante', 'info'), a.inicio LIMIT 10");
        $s->execute([$usuarioId]);
        $linhas = $s->fetchAll();

        if ($linhas !== []) {
            $ins = $pdo->prepare('INSERT INTO aviso_leituras (aviso_id, usuario_id, exibido_em) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE exibido_em = COALESCE(exibido_em, NOW())');

            foreach ($linhas as $l) {
                $ins->execute([$l['id'], $usuarioId]);
            }
        }

        return array_map(static fn ($l) => ['id' => (int) $l['id'], 'titulo' => (string) $l['titulo'], 'mensagem' => (string) $l['mensagem'], 'nivel' => (string) $l['nivel'],
            'link' => $l['link'], 'autor' => (string) $l['autor'], 'autor_foto' => $l['autor_foto'], 'quando' => (string) $l['inicio']], $linhas);
    }

    public static function contarPendentes(int $usuarioId): int
    {
        $s = Database::connection()->prepare('SELECT COUNT(*) FROM avisos a JOIN usuarios u ON u.id = ? LEFT JOIN aviso_leituras l ON l.aviso_id = a.id AND l.usuario_id = u.id
            WHERE ' . self::NO_AR . ' AND ' . self::DESTINO . ' AND l.confirmado_em IS NULL');
        $s->execute([$usuarioId]);

        return (int) $s->fetchColumn();
    }

    /** "Entendi": so quem recebeu. */
    public static function confirmar(int $avisoId, int $usuarioId): bool
    {
        if (!self::ehDestinatario($avisoId, $usuarioId)) {
            return false;
        }

        Database::connection()->prepare('INSERT INTO aviso_leituras (aviso_id, usuario_id, exibido_em, confirmado_em) VALUES (?, ?, NOW(), NOW())
            ON DUPLICATE KEY UPDATE exibido_em = COALESCE(exibido_em, NOW()), confirmado_em = COALESCE(confirmado_em, NOW())')->execute([$avisoId, $usuarioId]);

        return true;
    }

    /** Historico de quem recebe (no ar, encerrados e cancelados ja iniciados). */
    public static function recebidos(int $usuarioId, int $limite = 100): array
    {
        $s = Database::connection()->prepare("SELECT a.*, COALESCE(c.nome, 'Equipe') AS autor, l.exibido_em, l.confirmado_em,
                (" . self::NO_AR . ') AS no_ar
            FROM avisos a JOIN usuarios u ON u.id = ? LEFT JOIN usuarios c ON c.id = a.criado_por
            LEFT JOIN aviso_leituras l ON l.aviso_id = a.id AND l.usuario_id = u.id
            WHERE a.inicio <= NOW() AND ' . self::DESTINO . ' ORDER BY a.inicio DESC LIMIT ' . $limite);
        $s->execute([$usuarioId]);

        return $s->fetchAll();
    }

    /** Avisos criados (gestor: todos), com total de destinatarios e confirmacoes. */
    public static function enviados(?int $autorId, int $limite = 100): array
    {
        $s = Database::connection()->prepare("SELECT a.*, COALESCE(c.nome, '—') AS autor, (" . self::NO_AR . ') AS no_ar,
                (SELECT COUNT(*) FROM usuarios u WHERE ' . self::DESTINO . ') AS total,
                (SELECT COUNT(*) FROM usuarios u JOIN aviso_leituras l ON l.usuario_id = u.id AND l.aviso_id = a.id WHERE l.confirmado_em IS NOT NULL AND ' . self::DESTINO . ') AS confirmados,
                (SELECT COUNT(*) FROM usuarios u JOIN aviso_leituras l ON l.usuario_id = u.id AND l.aviso_id = a.id WHERE l.exibido_em IS NOT NULL AND ' . self::DESTINO . ') AS viram
            FROM avisos a LEFT JOIN usuarios c ON c.id = a.criado_por'
            . ($autorId === null ? '' : ' WHERE a.criado_por = ?') . ' ORDER BY a.inicio DESC, a.id DESC LIMIT ' . $limite);
        $s->execute($autorId === null ? [] : [$autorId]);

        return $s->fetchAll();
    }

    /** Destinatarios com a situacao de cada um (quem nao confirmou primeiro). */
    public static function destinatarios(int $avisoId): array
    {
        $s = Database::connection()->prepare('SELECT u.id, u.nome, u.setor, u.foto_arquivo, l.exibido_em, l.confirmado_em
            FROM avisos a JOIN usuarios u LEFT JOIN aviso_leituras l ON l.aviso_id = a.id AND l.usuario_id = u.id
            WHERE a.id = ? AND ' . self::DESTINO . ' ORDER BY l.confirmado_em IS NOT NULL, l.exibido_em IS NOT NULL, u.nome');
        $s->execute([$avisoId]);

        return $s->fetchAll();
    }

    public static function cancelar(int $id): void
    {
        Database::connection()->prepare('UPDATE avisos SET cancelado_em = COALESCE(cancelado_em, NOW()) WHERE id = ?')->execute([$id]);
    }

    /** Avisos no ar marcados para passar nas TVs. */
    public static function naTv(): array
    {
        return Database::connection()->query("SELECT a.id, a.titulo, a.mensagem, a.nivel, COALESCE(c.nome, 'Equipe') AS autor FROM avisos a LEFT JOIN usuarios c ON c.id = a.criado_por
            WHERE a.na_tv = 1 AND " . self::NO_AR . ' ORDER BY a.inicio DESC LIMIT 5')->fetchAll();
    }

    /**
     * Avisos com e-mail ainda nao enviado que ja entraram no ar; marca como enviados.
     * @return array<int, array{aviso: array, para: array<int, array{email:string, nome:string}>}>
     */
    public static function paraEmail(): array
    {
        return Database::transacao(static function (PDO $pdo): array {
            $avisos = $pdo->query("SELECT a.*, COALESCE(c.nome, 'Equipe') AS autor FROM avisos a LEFT JOIN usuarios c ON c.id = a.criado_por
                WHERE a.enviar_email = 1 AND a.email_em IS NULL AND " . self::NO_AR . ' LIMIT 10 FOR UPDATE')->fetchAll();
            $saida = [];

            foreach ($avisos as $a) {
                $s = $pdo->prepare("SELECT u.email, u.nome FROM avisos a JOIN usuarios u WHERE a.id = ? AND u.email <> '' AND " . self::DESTINO);
                $s->execute([$a['id']]);
                $saida[] = ['aviso' => $a, 'para' => $s->fetchAll()];
                $pdo->prepare('UPDATE avisos SET email_em = NOW() WHERE id = ?')->execute([$a['id']]);
            }

            return $saida;
        });
    }
}
