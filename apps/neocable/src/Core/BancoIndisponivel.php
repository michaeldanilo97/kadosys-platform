<?php

declare(strict_types=1);

namespace Neo\Core;

/**
 * Falha ao conectar no banco. Traz uma orientacao segura (sem senha)
 * a partir do codigo de erro do MySQL, para o gestor corrigir a
 * configuracao no cPanel.
 */
final class BancoIndisponivel extends \RuntimeException
{
    public static function de(\PDOException $erro, string $banco, string $usuario): self
    {
        $codigo = (int) ($erro->errorInfo[1] ?? 0);

        if ($codigo === 0 && preg_match('/\[(\d{4})\]/', $erro->getMessage(), $m)) {
            $codigo = (int) $m[1];
        }

        $orientacao = match ($codigo) {
            1045 => "Usuário ou senha do banco recusados (MySQL 1045). Confira 'username' e 'password' em config/database.local.php. O usuário atual é '{$usuario}'.",
            1044 => "O usuário '{$usuario}' não tem acesso ao banco '{$banco}' (MySQL 1044). No cPanel, em Bancos de dados MySQL, use \"Adicionar usuário ao banco de dados\" e marque todos os privilégios.",
            1049 => "O banco '{$banco}' não existe (MySQL 1049). Crie o banco no cPanel ou ajuste 'database' em config/database.local.php.",
            2002, 2003, 2005 => "Servidor MySQL inacessível (MySQL {$codigo}). Confira 'host' em config/database.local.php (normalmente 'localhost').",
            default => "Falha ao conectar no banco '{$banco}' com o usuário '{$usuario}'" . ($codigo > 0 ? " (MySQL {$codigo})" : '') . '. Confira config/database.local.php.',
        };

        return new self($orientacao, $codigo, $erro);
    }
}
