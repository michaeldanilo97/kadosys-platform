<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;

/**
 * Tarefas da equipe. Quem ve: quem criou, o responsavel e o gestor.
 * Quem edita/exclui: quem criou e o gestor. Quem muda a situacao e comenta:
 * os tres. Anexos ficam em storage/anexos (fora da pasta publica) e so
 * saem pelo controlador, com a mesma checagem.
 */
final class Tarefa
{
    public const PRIORIDADES = ['baixa' => 'Baixa', 'normal' => 'Normal', 'alta' => 'Alta', 'urgente' => 'Urgente'];
    public const SITUACOES = ['aberta' => 'A fazer', 'andamento' => 'Em andamento', 'concluida' => 'Concluída', 'cancelada' => 'Cancelada'];

    /** Extensoes aceitas nos anexos (o tipo real tambem e conferido no envio). */
    public const EXTENSOES = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'ppt', 'pptx', 'txt', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'zip', 'xml', 'dwg', 'msg', 'eml'];
    public const ANEXO_MAXIMO = 20 * 1024 * 1024;
    public const PASTA = 'storage/anexos';

    private const SELECT = 'SELECT t.*, c.nome AS criador_nome, c.foto_arquivo AS criador_foto, r.nome AS responsavel_nome, r.foto_arquivo AS responsavel_foto,
            (SELECT COUNT(*) FROM tarefa_anexos a WHERE a.tarefa_id = t.id) AS anexos,
            (SELECT COUNT(*) FROM tarefa_comentarios k WHERE k.tarefa_id = t.id) AS comentarios,
            (t.prazo IS NOT NULL AND t.prazo < NOW() AND t.situacao IN (\'aberta\', \'andamento\')) AS atrasada
        FROM tarefas t LEFT JOIN usuarios c ON c.id = t.criado_por LEFT JOIN usuarios r ON r.id = t.responsavel_id';

    public static function pasta(): string
    {
        return dirname(__DIR__, 2) . '/' . self::PASTA;
    }

    /**
     * @param array{titulo:string, descricao:?string, responsavel_id:int, prazo:?string, prioridade:string} $d
     */
    public static function criar(array $d, int $criadorId, ?string $lembrete = null): int
    {
        return Database::transacao(static function (\PDO $pdo) use ($d, $criadorId, $lembrete): int {
            $pdo->prepare('INSERT INTO tarefas (titulo, descricao, criado_por, responsavel_id, prazo, prioridade, avisada, email_em) VALUES (?, ?, ?, ?, ?, ?, ?, IF(? = 1, NOW(), NULL))')
                ->execute([$d['titulo'], $d['descricao'], $criadorId, $d['responsavel_id'], $d['prazo'], $d['prioridade'], (int) ($d['responsavel_id'] === $criadorId), (int) ($d['responsavel_id'] === $criadorId)]);
            $id = (int) $pdo->lastInsertId();

            if ($lembrete !== null) {
                Lembrete::criar($d['responsavel_id'], 'Tarefa: ' . $d['titulo'], $lembrete, null, $id);
            }

            return $id;
        });
    }

    /** @param array{titulo:string, descricao:?string, responsavel_id:int, prazo:?string, prioridade:string} $d */
    public static function atualizar(int $id, array $d): void
    {
        // novo responsavel: avisa ele de novo (tela e e-mail); novo prazo: o alerta de prazo volta a valer.
        // As colunas de controle vem antes das que mudam, porque o MySQL aplica o SET da esquerda para a direita.
        Database::connection()->prepare('UPDATE tarefas SET
                avisada = IF(responsavel_id <=> ?, avisada, 0),
                email_em = IF(responsavel_id <=> ?, email_em, NULL),
                prazo_avisado = IF(prazo <=> ? AND responsavel_id <=> ?, prazo_avisado, 0),
                prazo_email_em = IF(prazo <=> ? AND responsavel_id <=> ?, prazo_email_em, NULL),
                titulo = ?, descricao = ?, responsavel_id = ?, prazo = ?, prioridade = ? WHERE id = ?')
            ->execute([$d['responsavel_id'], $d['responsavel_id'], $d['prazo'], $d['responsavel_id'], $d['prazo'], $d['responsavel_id'],
                $d['titulo'], $d['descricao'], $d['responsavel_id'], $d['prazo'], $d['prioridade'], $id]);
    }

    public static function mudarSituacao(int $id, string $situacao): void
    {
        Database::connection()->prepare('UPDATE tarefas SET situacao = ?, concluida_em = IF(? = \'concluida\', COALESCE(concluida_em, NOW()), NULL) WHERE id = ?')
            ->execute([$situacao, $situacao, $id]);
    }

    /** @return array<int, string> arquivos dos anexos (para apagar do disco) */
    public static function excluir(int $id): array
    {
        $stmt = Database::connection()->prepare('SELECT arquivo FROM tarefa_anexos WHERE tarefa_id = ?');
        $stmt->execute([$id]);
        $arquivos = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        Database::connection()->prepare('DELETE FROM tarefas WHERE id = ?')->execute([$id]);

        return $arquivos;
    }

    public static function buscar(int $id): ?array
    {
        $stmt = Database::connection()->prepare(self::SELECT . ' WHERE t.id = ?');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    public static function podeVer(array $t, Usuario $u): bool
    {
        return $u->ehGestor() || (int) $t['criado_por'] === $u->id || (int) $t['responsavel_id'] === $u->id;
    }

    public static function podeEditar(array $t, Usuario $u): bool
    {
        return $u->ehGestor() || (int) $t['criado_por'] === $u->id;
    }

    /**
     * @param string $quem minhas | criadas | todas
     * @param string $situacao abertas | concluidas | todas
     * @return array<int, array>
     */
    public static function lista(Usuario $u, string $quem, string $situacao, string $busca = ''): array
    {
        $cond = [];
        $p = [];

        if ($quem === 'minhas') {
            $cond[] = 't.responsavel_id = ?';
            $p[] = $u->id;
        } elseif ($quem === 'criadas') {
            $cond[] = 't.criado_por = ?';
            $p[] = $u->id;
        } elseif (!$u->ehGestor()) {
            $cond[] = '(t.responsavel_id = ? OR t.criado_por = ?)';
            array_push($p, $u->id, $u->id);
        }

        $cond[] = match ($situacao) {
            'concluidas' => "t.situacao IN ('concluida', 'cancelada')",
            'todas' => '1 = 1',
            default => "t.situacao IN ('aberta', 'andamento')",
        };

        if ($busca !== '') {
            $cond[] = '(t.titulo LIKE ? OR t.descricao LIKE ?)';
            array_push($p, '%' . $busca . '%', '%' . $busca . '%');
        }

        $stmt = Database::connection()->prepare(self::SELECT . ' WHERE ' . implode(' AND ', $cond) . "
            ORDER BY t.situacao IN ('concluida', 'cancelada'), FIELD(t.prioridade, 'urgente', 'alta', 'normal', 'baixa'), t.prazo IS NULL, t.prazo, t.id DESC LIMIT 300");
        $stmt->execute($p);

        return $stmt->fetchAll();
    }

    public static function contarAbertas(int $usuarioId): int
    {
        $stmt = Database::connection()->prepare("SELECT COUNT(*) FROM tarefas WHERE responsavel_id = ? AND situacao IN ('aberta', 'andamento')");
        $stmt->execute([$usuarioId]);

        return (int) $stmt->fetchColumn();
    }

    /** Prazos do usuario (responsavel) no periodo, para o calendario. @return array<int, array> */
    public static function prazos(int $usuarioId, string $de, string $ate): array
    {
        $stmt = Database::connection()->prepare("SELECT id, titulo, prazo, prioridade, situacao FROM tarefas
            WHERE responsavel_id = ? AND situacao <> 'cancelada' AND prazo >= ? AND prazo < ? + INTERVAL 1 DAY ORDER BY prazo");
        $stmt->execute([$usuarioId, $de, $ate]);

        return $stmt->fetchAll();
    }

    /** Tarefas novas para o responsavel avisar na tela (uma vez). @return array<int, array{id:int, titulo:string, de:string}> */
    public static function novasParaAvisar(int $usuarioId): array
    {
        return Database::transacao(static function (\PDO $pdo) use ($usuarioId): array {
            $stmt = $pdo->prepare("SELECT t.id, t.titulo, COALESCE(u.nome, '') AS de FROM tarefas t LEFT JOIN usuarios u ON u.id = t.criado_por
                WHERE t.responsavel_id = ? AND t.avisada = 0 AND t.situacao IN ('aberta', 'andamento') ORDER BY t.id LIMIT 5 FOR UPDATE");
            $stmt->execute([$usuarioId]);
            $linhas = $stmt->fetchAll();

            if ($linhas !== []) {
                $pdo->exec('UPDATE tarefas SET avisada = 1 WHERE id IN (' . implode(',', array_map(static fn ($l) => (int) $l['id'], $linhas)) . ')');
            }

            return array_map(static fn ($l) => ['id' => (int) $l['id'], 'titulo' => (string) $l['titulo'], 'de' => (string) $l['de']], $linhas);
        });
    }

    /**
     * Tarefas do responsavel com prazo nas proximas 24 h (ou ja vencido) ainda
     * nao avisadas na tela: marca e devolve (aparece uma vez).
     * @return array<int, array{id:int, titulo:string, prazo:string, atrasada:bool}>
     */
    public static function prazosParaAvisar(int $usuarioId): array
    {
        return Database::transacao(static function (\PDO $pdo) use ($usuarioId): array {
            $stmt = $pdo->prepare("SELECT id, titulo, prazo, prazo < NOW() AS atrasada FROM tarefas
                WHERE responsavel_id = ? AND prazo_avisado = 0 AND prazo IS NOT NULL AND prazo <= NOW() + INTERVAL 1 DAY
                AND situacao IN ('aberta', 'andamento') ORDER BY prazo LIMIT 5 FOR UPDATE");
            $stmt->execute([$usuarioId]);
            $linhas = $stmt->fetchAll();

            if ($linhas !== []) {
                $pdo->exec('UPDATE tarefas SET prazo_avisado = 1 WHERE id IN (' . implode(',', array_map(static fn ($l) => (int) $l['id'], $linhas)) . ')');
            }

            return array_map(static fn ($l) => ['id' => (int) $l['id'], 'titulo' => (string) $l['titulo'], 'prazo' => date('d/m H:i', (int) strtotime($l['prazo'])),
                'atrasada' => (bool) $l['atrasada']], $linhas);
        });
    }

    public static function comentar(int $id, int $usuarioId, string $texto): void
    {
        Database::connection()->prepare('INSERT INTO tarefa_comentarios (tarefa_id, usuario_id, texto) VALUES (?, ?, ?)')->execute([$id, $usuarioId, $texto]);
        Database::connection()->prepare('UPDATE tarefas SET updated_at = NOW() WHERE id = ?')->execute([$id]);
    }

    /** @return array<int, array> */
    public static function comentarios(int $id): array
    {
        $stmt = Database::connection()->prepare('SELECT k.*, u.nome, u.foto_arquivo FROM tarefa_comentarios k LEFT JOIN usuarios u ON u.id = k.usuario_id WHERE k.tarefa_id = ? ORDER BY k.id');
        $stmt->execute([$id]);

        return $stmt->fetchAll();
    }

    /** @return array<int, array> */
    public static function anexos(int $id): array
    {
        $stmt = Database::connection()->prepare('SELECT a.*, u.nome AS enviado_por_nome FROM tarefa_anexos a LEFT JOIN usuarios u ON u.id = a.enviado_por WHERE a.tarefa_id = ? ORDER BY a.id');
        $stmt->execute([$id]);

        return $stmt->fetchAll();
    }

    public static function anexo(int $tarefaId, int $anexoId): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM tarefa_anexos WHERE id = ? AND tarefa_id = ?');
        $stmt->execute([$anexoId, $tarefaId]);

        return $stmt->fetch() ?: null;
    }

    public static function adicionarAnexo(int $tarefaId, string $nomeOriginal, string $arquivo, int $tamanho, string $mime, int $usuarioId): void
    {
        Database::connection()->prepare('INSERT INTO tarefa_anexos (tarefa_id, nome_original, arquivo, tamanho, mime, enviado_por) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$tarefaId, $nomeOriginal, $arquivo, $tamanho, $mime, $usuarioId]);
    }

    public static function removerAnexo(int $anexoId): void
    {
        Database::connection()->prepare('DELETE FROM tarefa_anexos WHERE id = ?')->execute([$anexoId]);
    }

    /** "12,4 MB" */
    public static function tamanhoTexto(int $bytes): string
    {
        return match (true) {
            $bytes >= 1048576 => str_replace('.', ',', (string) round($bytes / 1048576, 1)) . ' MB',
            $bytes >= 1024 => (string) (int) round($bytes / 1024) . ' KB',
            default => $bytes . ' B',
        };
    }
}
