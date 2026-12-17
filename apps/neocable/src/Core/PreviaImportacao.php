<?php

declare(strict_types=1);

namespace Neo\Core;

/**
 * Analise guardada entre o envio do arquivo e a confirmacao (prévia).
 * Fica em storage/importacoes (fora da pasta publica), por 24 horas,
 * vinculada ao usuario e ao tipo de importacao.
 */
final class PreviaImportacao
{
    public static function guardar(string $tipo, array $analise, int $usuarioId): string
    {
        self::limparAntigas();
        $token = bin2hex(random_bytes(16));
        file_put_contents(
            ImportadorCadastroProdutos::pasta() . '/' . $token . '.json',
            json_encode($analise + ['usuario_id' => $usuarioId, 'tipo_previa' => $tipo], JSON_UNESCAPED_UNICODE)
        );

        return $token;
    }

    /** @param array<int, string> $tipos tipos aceitos */
    public static function carregar(string $token, array $tipos, int $usuarioId): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }

        $arquivo = ImportadorCadastroProdutos::pasta() . '/' . $token . '.json';
        $analise = is_file($arquivo) ? json_decode((string) file_get_contents($arquivo), true) : null;

        if (!is_array($analise) || (int) ($analise['usuario_id'] ?? 0) !== $usuarioId || !in_array($analise['tipo_previa'] ?? '', $tipos, true)) {
            return null;
        }

        return $analise;
    }

    public static function descartar(string $token): void
    {
        if (preg_match('/^[a-f0-9]{32}$/', $token)) {
            @unlink(ImportadorCadastroProdutos::pasta() . '/' . $token . '.json');
        }
    }

    /** Uma importacao (de qualquer tipo) gravando por vez. */
    public static function comTrava(callable $fn): mixed
    {
        $pdo = Database::connection();

        if ((int) $pdo->query("SELECT GET_LOCK('neo_importacao', 10)")->fetchColumn() !== 1) {
            throw new \RuntimeException('Já existe uma importação sendo gravada. Aguarde alguns segundos e confirme de novo.');
        }

        try {
            return $fn();
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('neo_importacao')");
        }
    }

    private static function limparAntigas(): void
    {
        foreach (glob(ImportadorCadastroProdutos::pasta() . '/*.json') ?: [] as $arquivo) {
            if (filemtime($arquivo) < time() - 86400) {
                @unlink($arquivo);
            }
        }
    }
}
