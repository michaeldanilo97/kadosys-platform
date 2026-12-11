<?php

declare(strict_types=1);

namespace Hub\Models;

use Hub\Core\Database;

/**
 * Historico das alteracoes feitas pelo painel em cada anuncio (tabela
 * anuncio_alteracoes) - quem mudou o que, quando, de quanto pra quanto.
 */
final class AnuncioAlteracao
{
    /** @var array<string, string> */
    public const CAMPOS = [
        'preco' => 'Preço',
        'estoque' => 'Estoque',
        'status' => 'Status',
    ];

    public function __construct(
        public readonly int $id,
        public readonly string $campo,
        public readonly ?string $valorAnterior,
        public readonly ?string $valorNovo,
        public readonly ?string $usuarioNome,
        public readonly string $createdAt,
    ) {
    }

    public function campoLabel(): string
    {
        return self::CAMPOS[$this->campo] ?? $this->campo;
    }

    public static function registrar(int $lojaId, int $anuncioId, ?int $userId, string $campo, ?string $anterior, ?string $novo): void
    {
        Database::connection()->prepare(
            'INSERT INTO anuncio_alteracoes (loja_id, anuncio_id, user_id, campo, valor_anterior, valor_novo)
             VALUES (:loja_id, :anuncio_id, :user_id, :campo, :anterior, :novo)'
        )->execute([
            'loja_id' => $lojaId,
            'anuncio_id' => $anuncioId,
            'user_id' => $userId,
            'campo' => $campo,
            'anterior' => $anterior,
            'novo' => $novo,
        ]);
    }

    /** @return array<int, self> */
    public static function doAnuncio(int $anuncioId, int $lojaId, int $limite = 50): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT h.id, h.campo, h.valor_anterior, h.valor_novo, h.created_at, u.name AS usuario_nome
             FROM anuncio_alteracoes h
             LEFT JOIN users u ON u.id = h.user_id
             WHERE h.anuncio_id = :anuncio_id AND h.loja_id = :loja_id
             ORDER BY h.id DESC
             LIMIT ' . max(1, $limite)
        );
        $stmt->execute(['anuncio_id' => $anuncioId, 'loja_id' => $lojaId]);

        return array_map(static fn (array $row) => new self(
            id: (int) $row['id'],
            campo: (string) $row['campo'],
            valorAnterior: $row['valor_anterior'],
            valorNovo: $row['valor_novo'],
            usuarioNome: $row['usuario_nome'],
            createdAt: (string) $row['created_at'],
        ), $stmt->fetchAll());
    }
}
