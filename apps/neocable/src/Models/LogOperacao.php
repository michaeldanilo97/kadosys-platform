<?php

declare(strict_types=1);

namespace Neo\Models;

use Neo\Core\Database;

/** Log de operacoes (rastreabilidade). Falha no log nunca derruba a operacao. */
final class LogOperacao
{
    public static function registrar(?int $usuarioId, string $acao, ?string $alvo = null, array $detalhes = [], string $ip = ''): void
    {
        try {
            Database::connection()->prepare('INSERT INTO log_operacoes (usuario_id, acao, alvo, detalhes, ip) VALUES (?, ?, ?, ?, ?)')
                ->execute([$usuarioId, $acao, $alvo, $detalhes === [] ? null : json_encode($detalhes, JSON_UNESCAPED_UNICODE), $ip !== '' ? substr($ip, 0, 45) : null]);
        } catch (\Throwable $erro) {
            error_log('[neo] log_operacoes: ' . $erro->getMessage());
        }
    }

    /** @return array<int, array> */
    public static function recentes(int $limite = 100): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT l.*, u.nome AS usuario_nome FROM log_operacoes l LEFT JOIN usuarios u ON u.id = l.usuario_id ORDER BY l.id DESC LIMIT ' . max(1, min(500, $limite))
        );
        $stmt->execute();

        return $stmt->fetchAll();
    }
}
