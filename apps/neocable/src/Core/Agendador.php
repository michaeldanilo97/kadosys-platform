<?php

declare(strict_types=1);

namespace Neo\Core;

use Neo\Models\Aviso;
use PDO;

/**
 * Envios por e-mail que dependem da hora: avisos da equipe, tarefas recebidas,
 * prazos vencendo e lembretes. Roda pelo cron (bin/agendador.php) e tambem,
 * no maximo uma vez por minuto, depois do pulso de quem esta com o sistema
 * aberto. Cada item e marcado antes de enviar, entao nunca sai duas vezes.
 */
final class Agendador
{
    public const INTERVALO = 60;

    /** @return array{avisos:int, tarefas:int, prazos:int, lembretes:int}|null null = outro agendador rodando ou rodou ha pouco */
    public static function rodar(string $urlBase, bool $forcar = false): ?array
    {
        $pdo = Database::connection();

        if ((int) $pdo->query("SELECT GET_LOCK('neo_agendador', 0)")->fetchColumn() !== 1) {
            return null;
        }

        try {
            if (!$forcar) {
                $ultimo = $pdo->query("SELECT valor FROM configuracoes WHERE chave = 'agendador_ultimo'")->fetchColumn();

                if ($ultimo !== false && time() - (int) $ultimo < self::INTERVALO) {
                    return null;
                }
            }

            $pdo->prepare("INSERT INTO configuracoes (chave, valor) VALUES ('agendador_ultimo', ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)")->execute([(string) time()]);
            $url = rtrim($urlBase, '/');

            return [
                'avisos' => self::avisos($url),
                'tarefas' => self::tarefas($pdo, $url),
                'prazos' => self::prazos($pdo, $url),
                'lembretes' => self::lembretes($pdo, $url),
            ];
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('neo_agendador')");
        }
    }

    private static function avisos(string $url): int
    {
        $n = 0;

        foreach (Aviso::paraEmail() as $item) {
            $a = $item['aviso'];
            [$rotulo] = Aviso::NIVEIS[$a['nivel']] ?? Aviso::NIVEIS['info'];
            $cor = ['urgente' => '#DC2626', 'importante' => '#D97706'][$a['nivel']] ?? '#0D9488';
            $html = EmailModelo::html('Aviso ' . mb_strtolower($rotulo) . ' · ' . $a['autor'], (string) $a['titulo'], [(string) $a['mensagem']],
                'Abrir e confirmar', $url . '/equipe/avisos/' . (int) $a['id'], $cor);

            foreach ($item['para'] as $p) {
                $n += (int) Mailer::enviar((string) $p['email'], (string) $p['nome'], ($a['nivel'] === 'urgente' ? '🚨 ' : '') . 'Aviso: ' . $a['titulo'], $html);
            }
        }

        return $n;
    }

    /** Seleciona e marca na mesma transacao; devolve as linhas marcadas. */
    private static function marcar(PDO $pdo, string $select, string $update): array
    {
        return Database::transacao(static function (PDO $pdo) use ($select, $update): array {
            $linhas = $pdo->query($select . ' LIMIT 50 FOR UPDATE')->fetchAll();

            if ($linhas !== []) {
                $pdo->exec(sprintf($update, implode(',', array_map(static fn ($l) => (int) $l['id'], $linhas))));
            }

            return $linhas;
        });
    }

    /** Quem recebe: ativo, com e-mail e com a opcao ligada no perfil. */
    private const PODE_RECEBER = "r.ativo = 1 AND r.email <> '' AND r.email_lembretes = 1";

    private static function tarefas(PDO $pdo, string $url): int
    {
        $linhas = self::marcar($pdo, "SELECT t.id, t.titulo, t.descricao, t.prazo, t.prioridade, r.email, r.nome, COALESCE(c.nome, 'Alguém') AS de,
                (" . self::PODE_RECEBER . ") AS envia
            FROM tarefas t JOIN usuarios r ON r.id = t.responsavel_id LEFT JOIN usuarios c ON c.id = t.criado_por
            WHERE t.email_em IS NULL AND t.situacao IN ('aberta', 'andamento')", 'UPDATE tarefas SET email_em = NOW() WHERE id IN (%s)');
        $n = 0;

        foreach ($linhas as $t) {
            if (!(int) $t['envia']) {
                continue;
            }

            $linhasEmail = [$t['de'] . ' passou esta tarefa para você.', (string) $t['descricao']];

            if ($t['prazo'] !== null) {
                $linhasEmail[] = 'Prazo: ' . date('d/m/Y H:i', (int) strtotime((string) $t['prazo'])) . ' · prioridade ' . (\Neo\Models\Tarefa::PRIORIDADES[$t['prioridade']] ?? $t['prioridade']);
            }

            $n += (int) Mailer::enviar((string) $t['email'], (string) $t['nome'], 'Nova tarefa: ' . $t['titulo'],
                EmailModelo::html('Nova tarefa', (string) $t['titulo'], $linhasEmail, 'Abrir a tarefa', $url . '/equipe/tarefas/' . (int) $t['id']));
        }

        return $n;
    }

    private static function prazos(PDO $pdo, string $url): int
    {
        $linhas = self::marcar($pdo, "SELECT t.id, t.titulo, t.prazo, t.prazo < NOW() AS atrasada, r.email, r.nome, (" . self::PODE_RECEBER . ") AS envia
            FROM tarefas t JOIN usuarios r ON r.id = t.responsavel_id
            WHERE t.prazo_email_em IS NULL AND t.prazo IS NOT NULL AND t.prazo <= NOW() + INTERVAL 1 DAY AND t.situacao IN ('aberta', 'andamento')",
            'UPDATE tarefas SET prazo_email_em = NOW() WHERE id IN (%s)');
        $n = 0;

        foreach ($linhas as $t) {
            if (!(int) $t['envia']) {
                continue;
            }

            $quando = date('d/m/Y \à\s H:i', (int) strtotime((string) $t['prazo']));
            $atrasada = (bool) (int) $t['atrasada'];
            $n += (int) Mailer::enviar((string) $t['email'], (string) $t['nome'], ($atrasada ? 'Prazo vencido: ' : 'Prazo vencendo: ') . $t['titulo'],
                EmailModelo::html($atrasada ? 'Prazo vencido' : 'Prazo vencendo', (string) $t['titulo'],
                    [$atrasada ? 'O prazo desta tarefa venceu em ' . $quando . '.' : 'O prazo desta tarefa vence em ' . $quando . '.'],
                    'Abrir a tarefa', $url . '/equipe/tarefas/' . (int) $t['id'], $atrasada ? '#DC2626' : '#D97706'));
        }

        return $n;
    }

    private static function lembretes(PDO $pdo, string $url): int
    {
        $linhas = self::marcar($pdo, 'SELECT l.id, l.titulo, l.notas, l.quando, l.tarefa_id, r.email, r.nome,
                (' . self::PODE_RECEBER . ' AND l.quando >= NOW() - INTERVAL 1 DAY) AS envia
            FROM lembretes l JOIN usuarios r ON r.id = l.usuario_id
            WHERE l.email_em IS NULL AND l.feito = 0 AND l.quando <= NOW()', 'UPDATE lembretes SET email_em = NOW() WHERE id IN (%s)');
        $n = 0;

        foreach ($linhas as $l) {
            if (!(int) $l['envia']) {
                continue;
            }

            $link = $l['tarefa_id'] !== null ? $url . '/equipe/tarefas/' . (int) $l['tarefa_id'] : $url . '/equipe/calendario';
            $n += (int) Mailer::enviar((string) $l['email'], (string) $l['nome'], '⏰ Lembrete: ' . $l['titulo'],
                EmailModelo::html('Lembrete · ' . date('d/m H:i', (int) strtotime((string) $l['quando'])), (string) $l['titulo'], [(string) $l['notas']], 'Abrir', $link, '#2563EB'));
        }

        return $n;
    }
}
