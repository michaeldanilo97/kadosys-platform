<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;

/**
 * Bate-papo interno: canal "Geral" (todos os usuarios ativos), equipes
 * (membros escolhidos) e conversas diretas entre duas pessoas.
 * As mensagens chegam por consulta periodica da tela (sem servidor de
 * websocket, para funcionar na hospedagem compartilhada).
 */
final class Chat
{
    public const TEXTO_MAXIMO = 4000;

    public static function geralId(): int
    {
        $pdo = Database::connection();
        $id = $pdo->query("SELECT id FROM chat_conversas WHERE tipo = 'geral' ORDER BY id LIMIT 1")->fetchColumn();

        if ($id === false) {
            $pdo->exec("INSERT INTO chat_conversas (tipo, nome) VALUES ('geral', 'Geral')");
            $id = $pdo->lastInsertId();
        }

        return (int) $id;
    }

    /** Entra no Geral sem herdar o historico como "nao lido". */
    private static function entrarNoGeral(int $usuarioId): int
    {
        $geral = self::geralId();
        Database::connection()->prepare('INSERT IGNORE INTO chat_membros (conversa_id, usuario_id, lido_ate)
            SELECT ?, ?, COALESCE(MAX(id), 0) FROM chat_mensagens WHERE conversa_id = ?')->execute([$geral, $usuarioId, $geral]);

        return $geral;
    }

    public static function conversa(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM chat_conversas WHERE id = ?');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    public static function podeAcessar(array $conversa, int $usuarioId): bool
    {
        if ($conversa['tipo'] === 'geral') {
            self::entrarNoGeral($usuarioId);

            return true;
        }

        $stmt = Database::connection()->prepare('SELECT 1 FROM chat_membros WHERE conversa_id = ? AND usuario_id = ?');
        $stmt->execute([(int) $conversa['id'], $usuarioId]);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * Conversas do usuario, mais recentes primeiro, com nao lidas e ultima mensagem.
     * @return array<int, array{id:int, tipo:string, nome:string, foto:?string, online:bool, outro_id:?int, membros:int, ultima:?string, ultima_de:?string, ultima_em:?string, nao_lidas:int}>
     */
    public static function conversas(int $usuarioId): array
    {
        self::entrarNoGeral($usuarioId);
        $stmt = Database::connection()->prepare(
            "SELECT c.id, c.tipo, c.nome, c.ultima_em, m.lido_ate,
                    o.id AS outro_id, o.nome AS outro_nome, o.foto_arquivo AS outro_foto,
                    (o.visto_em IS NOT NULL AND o.visto_em >= NOW() - INTERVAL 90 SECOND) AS outro_online,
                    (SELECT COUNT(*) FROM chat_membros x WHERE x.conversa_id = c.id) AS membros,
                    (SELECT COUNT(*) FROM chat_mensagens n WHERE n.conversa_id = c.id AND n.id > m.lido_ate AND (n.usuario_id IS NULL OR n.usuario_id <> ?)) AS nao_lidas,
                    u.texto AS ultima, uu.nome AS ultima_de
             FROM chat_membros m
             JOIN chat_conversas c ON c.id = m.conversa_id
             LEFT JOIN chat_membros om ON c.tipo = 'direta' AND om.conversa_id = c.id AND om.usuario_id <> m.usuario_id
             LEFT JOIN usuarios o ON o.id = om.usuario_id
             LEFT JOIN chat_mensagens u ON u.id = (SELECT MAX(id) FROM chat_mensagens WHERE conversa_id = c.id)
             LEFT JOIN usuarios uu ON uu.id = u.usuario_id
             WHERE m.usuario_id = ?
             ORDER BY c.tipo = 'geral' DESC, COALESCE(c.ultima_em, c.created_at) DESC"
        );
        $stmt->execute([$usuarioId, $usuarioId]);
        $saida = [];

        foreach ($stmt->fetchAll() as $r) {
            $direta = $r['tipo'] === 'direta';
            $saida[] = [
                'id' => (int) $r['id'],
                'tipo' => (string) $r['tipo'],
                'nome' => $direta ? (string) ($r['outro_nome'] ?? 'Usuário removido') : (string) $r['nome'],
                'foto' => $direta ? $r['outro_foto'] : null,
                'online' => $direta && (bool) $r['outro_online'],
                'outro_id' => $direta && $r['outro_id'] !== null ? (int) $r['outro_id'] : null,
                'membros' => (int) $r['membros'],
                'ultima' => $r['ultima'] === null ? null : mb_strimwidth((string) $r['ultima'], 0, 90, '…'),
                'ultima_de' => $r['ultima_de'],
                'ultima_em' => $r['ultima_em'],
                'nao_lidas' => (int) $r['nao_lidas'],
            ];
        }

        return $saida;
    }

    public static function totalNaoLidas(int $usuarioId): int
    {
        self::entrarNoGeral($usuarioId);
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM chat_membros m JOIN chat_mensagens n ON n.conversa_id = m.conversa_id
            WHERE m.usuario_id = ? AND n.id > m.lido_ate AND (n.usuario_id IS NULL OR n.usuario_id <> ?)');
        $stmt->execute([$usuarioId, $usuarioId]);

        return (int) $stmt->fetchColumn();
    }

    /** Conversa direta entre os dois (cria se nao existir). */
    public static function direta(int $a, int $b): int
    {
        if ($a === $b) {
            throw new \InvalidArgumentException('Escolha outra pessoa.');
        }

        $chave = min($a, $b) . ':' . max($a, $b);

        return Database::transacao(static function (\PDO $pdo) use ($a, $b, $chave): int {
            $stmt = $pdo->prepare('SELECT id FROM chat_conversas WHERE chave_direta = ? FOR UPDATE');
            $stmt->execute([$chave]);
            $id = $stmt->fetchColumn();

            if ($id === false) {
                $pdo->prepare("INSERT INTO chat_conversas (tipo, chave_direta, criado_por) VALUES ('direta', ?, ?)")->execute([$chave, $a]);
                $id = $pdo->lastInsertId();
            }

            $add = $pdo->prepare('INSERT IGNORE INTO chat_membros (conversa_id, usuario_id) VALUES (?, ?)');
            $add->execute([$id, $a]);
            $add->execute([$id, $b]);

            return (int) $id;
        });
    }

    /** @param array<int, int> $membros */
    public static function criarEquipe(string $nome, int $criadorId, array $membros): int
    {
        return Database::transacao(static function (\PDO $pdo) use ($nome, $criadorId, $membros): int {
            $pdo->prepare("INSERT INTO chat_conversas (tipo, nome, criado_por, ultima_em) VALUES ('equipe', ?, ?, NOW())")->execute([$nome, $criadorId]);
            $id = (int) $pdo->lastInsertId();
            self::adicionar($id, array_merge([$criadorId], $membros));

            return $id;
        });
    }

    /** @param array<int, int> $ids so usuarios ativos entram */
    public static function adicionar(int $conversaId, array $ids): int
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if ($ids === []) {
            return 0;
        }

        $stmt = Database::connection()->prepare('INSERT IGNORE INTO chat_membros (conversa_id, usuario_id) SELECT ?, id FROM usuarios WHERE id = ? AND ativo = 1');
        $n = 0;

        foreach ($ids as $id) {
            $stmt->execute([$conversaId, $id]);
            $n += $stmt->rowCount();
        }

        return $n;
    }

    public static function sair(int $conversaId, int $usuarioId): void
    {
        Database::connection()->prepare('DELETE FROM chat_membros WHERE conversa_id = ? AND usuario_id = ?')->execute([$conversaId, $usuarioId]);
    }

    /** @return array<int, array{id:int, nome:string, foto:?string}> */
    public static function membros(int $conversaId): array
    {
        $stmt = Database::connection()->prepare('SELECT u.id, u.nome, u.foto_arquivo AS foto, u.setor FROM chat_membros m JOIN usuarios u ON u.id = m.usuario_id WHERE m.conversa_id = ? ORDER BY u.nome');
        $stmt->execute([$conversaId]);

        return $stmt->fetchAll();
    }

    /**
     * Mensagens depois de um id (novas) ou as ultimas (depois = 0), ou antes de um id (historico).
     * @return array<int, array{id:int, usuario_id:?int, nome:string, foto:?string, texto:string, em:string}>
     */
    public static function mensagens(int $conversaId, int $depois = 0, int $antes = 0, int $limite = 60): array
    {
        $limite = max(1, min(200, $limite));
        $base = 'SELECT n.id, n.usuario_id, COALESCE(u.nome, \'Usuário removido\') AS nome, u.foto_arquivo AS foto, n.texto, n.created_at AS em
                 FROM chat_mensagens n LEFT JOIN usuarios u ON u.id = n.usuario_id WHERE n.conversa_id = ?';

        if ($depois > 0) {
            $stmt = Database::connection()->prepare($base . ' AND n.id > ? ORDER BY n.id LIMIT ' . $limite);
            $stmt->execute([$conversaId, $depois]);
            $linhas = $stmt->fetchAll();
        } else {
            $stmt = Database::connection()->prepare($base . ($antes > 0 ? ' AND n.id < ?' : '') . ' ORDER BY n.id DESC LIMIT ' . $limite);
            $stmt->execute($antes > 0 ? [$conversaId, $antes] : [$conversaId]);
            $linhas = array_reverse($stmt->fetchAll());
        }

        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'usuario_id' => $r['usuario_id'] === null ? null : (int) $r['usuario_id'],
            'nome' => (string) $r['nome'], 'foto' => $r['foto'], 'texto' => (string) $r['texto'], 'em' => (string) $r['em']], $linhas);
    }

    public static function enviar(int $conversaId, int $usuarioId, string $texto): int
    {
        $pdo = Database::connection();
        $pdo->prepare('INSERT INTO chat_mensagens (conversa_id, usuario_id, texto, created_at) VALUES (?, ?, ?, NOW())')->execute([$conversaId, $usuarioId, $texto]);
        $id = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE chat_conversas SET ultima_em = NOW() WHERE id = ?')->execute([$conversaId]);
        $pdo->prepare('UPDATE chat_membros SET digitando_em = NULL WHERE conversa_id = ? AND usuario_id = ?')->execute([$conversaId, $usuarioId]);
        self::marcarLido($conversaId, $usuarioId, $id);

        // @mencoes: avisa quem pode ver a conversa (no Geral, qualquer ativo)
        $mencionados = array_diff(ChatReferencias::mencionados($texto), [$usuarioId]);

        if ($mencionados !== []) {
            $geral = $pdo->prepare('SELECT tipo FROM chat_conversas WHERE id = ?');
            $geral->execute([$conversaId]);
            $sql = $geral->fetchColumn() === 'geral'
                ? 'INSERT IGNORE INTO chat_mencoes (mensagem_id, usuario_id) SELECT ?, id FROM usuarios WHERE id = ? AND ativo = 1'
                : 'INSERT IGNORE INTO chat_mencoes (mensagem_id, usuario_id) SELECT ?, usuario_id FROM chat_membros WHERE usuario_id = ? AND conversa_id = ' . $conversaId;
            $ins = $pdo->prepare($sql);

            foreach ($mencionados as $m) {
                $ins->execute([$id, $m]);
            }
        }

        return $id;
    }

    public const EMOJIS = ['👍', '❤️', '😂', '🎉', '👀', '✅', '🔥', '🙏'];

    /** Liga/desliga a reacao do usuario. */
    public static function reagir(int $conversaId, int $mensagemId, int $usuarioId, string $emoji): void
    {
        if (!in_array($emoji, self::EMOJIS, true)) {
            throw new \InvalidArgumentException('Reação inválida.');
        }

        $pdo = Database::connection();
        $s = $pdo->prepare('SELECT 1 FROM chat_mensagens WHERE id = ? AND conversa_id = ?');
        $s->execute([$mensagemId, $conversaId]);

        if (!$s->fetchColumn()) {
            throw new \InvalidArgumentException('Mensagem não encontrada.');
        }

        $del = $pdo->prepare('DELETE FROM chat_reacoes WHERE mensagem_id = ? AND usuario_id = ? AND emoji = ?');
        $del->execute([$mensagemId, $usuarioId, $emoji]);

        if ($del->rowCount() === 0) {
            $pdo->prepare('INSERT INTO chat_reacoes (mensagem_id, usuario_id, emoji) VALUES (?, ?, ?)')->execute([$mensagemId, $usuarioId, $emoji]);
        }
    }

    /** Reacoes das mensagens a partir de um id. @return array<int, array<int, array{e:string, n:int, eu:bool, nomes:string}>> */
    public static function reacoes(int $conversaId, int $desde, int $usuarioId): array
    {
        $s = Database::connection()->prepare('SELECT r.mensagem_id, r.emoji, COUNT(*) AS n, MAX(r.usuario_id = ?) AS eu,
                GROUP_CONCAT(SUBSTRING_INDEX(u.nome, \' \', 1) ORDER BY r.created_at SEPARATOR \', \') AS nomes
            FROM chat_reacoes r JOIN chat_mensagens m ON m.id = r.mensagem_id JOIN usuarios u ON u.id = r.usuario_id
            WHERE m.conversa_id = ? AND m.id >= ? GROUP BY r.mensagem_id, r.emoji ORDER BY MIN(r.created_at)');
        $s->execute([$usuarioId, $conversaId, $desde]);
        $saida = [];

        foreach ($s->fetchAll() as $r) {
            $saida[(int) $r['mensagem_id']][] = ['e' => (string) $r['emoji'], 'n' => (int) $r['n'], 'eu' => (bool) $r['eu'], 'nomes' => (string) $r['nomes']];
        }

        return $saida;
    }

    public static function digitando(int $conversaId, int $usuarioId): void
    {
        Database::connection()->prepare('UPDATE chat_membros SET digitando_em = NOW() WHERE conversa_id = ? AND usuario_id = ?')->execute([$conversaId, $usuarioId]);
    }

    /** Primeiros nomes de quem esta digitando agora (menos o proprio). @return array<int, string> */
    public static function quemDigita(int $conversaId, int $usuarioId): array
    {
        $s = Database::connection()->prepare("SELECT SUBSTRING_INDEX(u.nome, ' ', 1) FROM chat_membros m JOIN usuarios u ON u.id = m.usuario_id
            WHERE m.conversa_id = ? AND m.usuario_id <> ? AND m.digitando_em >= NOW() - INTERVAL 6 SECOND ORDER BY u.nome LIMIT 3");
        $s->execute([$conversaId, $usuarioId]);

        return $s->fetchAll(\PDO::FETCH_COLUMN);
    }

    /** Conversa direta: ate que mensagem a outra pessoa ja leu (para o ✓✓). */
    public static function lidoPeloOutro(int $conversaId, int $usuarioId): int
    {
        $s = Database::connection()->prepare("SELECT MAX(m.lido_ate) FROM chat_membros m JOIN chat_conversas c ON c.id = m.conversa_id
            WHERE c.id = ? AND c.tipo = 'direta' AND m.usuario_id <> ?");
        $s->execute([$conversaId, $usuarioId]);

        return (int) $s->fetchColumn();
    }

    /** Mencoes novas para avisar (uma vez). @return array<int, array{conversa:int, de:string, onde:string}> */
    public static function mencoesParaAvisar(int $usuarioId): array
    {
        return Database::transacao(static function (\PDO $pdo) use ($usuarioId): array {
            $s = $pdo->prepare("SELECT mm.mensagem_id, n.conversa_id, COALESCE(u.nome, '') AS de, c.tipo, c.nome
                FROM chat_mencoes mm JOIN chat_mensagens n ON n.id = mm.mensagem_id JOIN chat_conversas c ON c.id = n.conversa_id LEFT JOIN usuarios u ON u.id = n.usuario_id
                WHERE mm.usuario_id = ? AND mm.avisado = 0 ORDER BY mm.mensagem_id LIMIT 5 FOR UPDATE");
            $s->execute([$usuarioId]);
            $linhas = $s->fetchAll();
            $pdo->prepare('UPDATE chat_mencoes SET avisado = 1 WHERE usuario_id = ? AND avisado = 0')->execute([$usuarioId]);

            return array_map(static fn ($l) => ['conversa' => (int) $l['conversa_id'], 'de' => (string) $l['de'], 'onde' => $l['tipo'] === 'direta' ? 'na conversa direta' : 'em ' . $l['nome']], $linhas);
        });
    }

    public static function marcarLido(int $conversaId, int $usuarioId, int $ateId): void
    {
        Database::connection()->prepare('UPDATE chat_membros SET lido_ate = GREATEST(lido_ate, ?) WHERE conversa_id = ? AND usuario_id = ?')
            ->execute([$ateId, $conversaId, $usuarioId]);
    }
}
