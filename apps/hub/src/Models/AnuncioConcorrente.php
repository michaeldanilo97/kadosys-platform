<?php

declare(strict_types=1);

namespace Hub\Models;

use Hub\Core\Database;
use PDO;

/**
 * Concorrentes acompanhados de cada anuncio (tabela anuncio_concorrentes).
 *
 * Sao gravados sozinhos a cada comparacao (o lojista nao cadastra nada)
 * e o cron cron/acompanhar_concorrentes.php atualiza o preco deles pela
 * API oficial, guardando o preco anterior pra mostrar quem baixou ou
 * subiu o preco.
 */
final class AnuncioConcorrente
{
    /** Concorrente que some das comparacoes por este tempo deixa de ser acompanhado. */
    private const DIAS_SEM_APARECER = 15;

    private static bool $tabelaPronta = false;

    /**
     * Cria a tabela na primeira vez (mesmo SQL de database/install.sql),
     * pra nao precisar rodar nada a mao no servidor.
     */
    public static function garantirTabela(): void
    {
        if (self::$tabelaPronta) {
            return;
        }

        Database::connection()->exec(
            "CREATE TABLE IF NOT EXISTS anuncio_concorrentes (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                loja_id INT UNSIGNED NOT NULL,
                anuncio_id INT UNSIGNED NOT NULL,
                ml_item_id VARCHAR(30) NOT NULL,
                produto_catalogo VARCHAR(30) NULL,
                titulo VARCHAR(255) NULL,
                permalink VARCHAR(500) NULL,
                thumbnail VARCHAR(500) NULL,
                vendedor VARCHAR(120) NULL,
                correspondencia TINYINT UNSIGNED NULL,
                rotulo VARCHAR(60) NULL,
                fonte VARCHAR(80) NULL,
                preco DECIMAL(12,2) NULL,
                preco_anterior DECIMAL(12,2) NULL,
                preco_mudou_em DATETIME NULL,
                frete_gratis TINYINT(1) NULL,
                visto_em DATETIME NOT NULL,
                preco_atualizado_em DATETIME NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY anuncio_concorrentes_unico (anuncio_id, ml_item_id),
                KEY anuncio_concorrentes_loja_index (loja_id),
                KEY anuncio_concorrentes_produto_index (produto_catalogo),
                CONSTRAINT anuncio_concorrentes_anuncio_foreign
                    FOREIGN KEY (anuncio_id) REFERENCES anuncios (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        self::$tabelaPronta = true;
    }

    /**
     * Grava (ou atualiza) os concorrentes de uma comparacao. O preco
     * anterior so muda quando o preco muda de verdade.
     *
     * @param array<int, array> $concorrentes formato de ComparadorConcorrentes (fichaPublica)
     */
    public static function salvarDaComparacao(int $lojaId, int $anuncioId, array $concorrentes): void
    {
        if ($concorrentes === []) {
            return;
        }

        self::garantirTabela();
        $sql = Database::connection()->prepare(
            'INSERT INTO anuncio_concorrentes
                (loja_id, anuncio_id, ml_item_id, produto_catalogo, titulo, permalink, thumbnail, vendedor,
                 correspondencia, rotulo, fonte, preco, frete_gratis, visto_em, preco_atualizado_em)
             VALUES (:loja, :anuncio, :item, :produto, :titulo, :permalink, :thumb, :vendedor,
                 :pontos, :rotulo, :fonte, :preco, :frete, NOW(), IF(:preco2 IS NULL, NULL, NOW()))
             ON DUPLICATE KEY UPDATE
                preco_anterior = IF(VALUES(preco) IS NOT NULL AND preco IS NOT NULL AND VALUES(preco) <> preco, preco, preco_anterior),
                preco_mudou_em = IF(VALUES(preco) IS NOT NULL AND preco IS NOT NULL AND VALUES(preco) <> preco, NOW(), preco_mudou_em),
                preco = COALESCE(VALUES(preco), preco),
                preco_atualizado_em = IF(VALUES(preco) IS NULL, preco_atualizado_em, NOW()),
                produto_catalogo = COALESCE(VALUES(produto_catalogo), produto_catalogo),
                titulo = COALESCE(VALUES(titulo), titulo),
                permalink = COALESCE(VALUES(permalink), permalink),
                thumbnail = COALESCE(VALUES(thumbnail), thumbnail),
                vendedor = COALESCE(VALUES(vendedor), vendedor),
                correspondencia = VALUES(correspondencia),
                rotulo = VALUES(rotulo),
                fonte = VALUES(fonte),
                frete_gratis = COALESCE(VALUES(frete_gratis), frete_gratis),
                visto_em = NOW()'
        );

        foreach ($concorrentes as $c) {
            $id = strtoupper((string) ($c['id'] ?? ''));

            if (!preg_match('/^ML[A-Z]\d{6,15}$/', $id)) {
                continue;
            }

            $preco = isset($c['preco']) && is_numeric($c['preco']) ? round((float) $c['preco'], 2) : null;
            $sql->execute([
                'loja' => $lojaId,
                'anuncio' => $anuncioId,
                'item' => $id,
                'produto' => self::texto($c['catalogo_id'] ?? null, 30),
                'titulo' => self::texto($c['titulo'] ?? null, 255),
                'permalink' => self::texto($c['permalink'] ?? null, 500),
                'thumb' => self::texto($c['thumbnail'] ?? null, 500),
                'vendedor' => self::texto($c['vendedor'] ?? null, 120),
                'pontos' => isset($c['correspondencia']['pontos']) ? max(0, min(100, (int) $c['correspondencia']['pontos'])) : null,
                'rotulo' => self::texto($c['correspondencia']['rotulo'] ?? null, 60),
                'fonte' => self::texto($c['fonte'] ?? null, 80),
                'preco' => $preco,
                'preco2' => $preco,
                'frete' => isset($c['frete_gratis']) ? (int) (bool) $c['frete_gratis'] : null,
            ]);
        }
    }

    /**
     * Acompanhados de um anuncio, mais semelhantes primeiro.
     *
     * @return array<int, array>
     */
    public static function doAnuncio(int $anuncioId, int $lojaId): array
    {
        self::garantirTabela();
        $stmt = Database::connection()->prepare(
            'SELECT * FROM anuncio_concorrentes
             WHERE anuncio_id = :anuncio AND loja_id = :loja AND visto_em >= DATE_SUB(NOW(), INTERVAL ' . self::DIAS_SEM_APARECER . ' DAY)
             ORDER BY correspondencia DESC, preco IS NULL, preco ASC
             LIMIT 10'
        );
        $stmt->execute(['anuncio' => $anuncioId, 'loja' => $lojaId]);

        return array_map([self::class, 'publico'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Para o cron: concorrentes ainda acompanhados de uma conta, com o
     * produto do catalogo (pra atualizar o preco em lote).
     *
     * @return array<int, array{id:int, ml_item_id:string, produto_catalogo:?string, preco:?string}>
     */
    public static function daConta(int $contaId): array
    {
        self::garantirTabela();
        $stmt = Database::connection()->prepare(
            'SELECT c.id, c.ml_item_id, c.produto_catalogo, c.preco
             FROM anuncio_concorrentes c
             JOIN anuncios a ON a.id = c.anuncio_id
             WHERE a.ml_conta_id = :conta AND c.visto_em >= DATE_SUB(NOW(), INTERVAL ' . self::DIAS_SEM_APARECER . ' DAY)'
        );
        $stmt->execute(['conta' => $contaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Novo preco lido pelo cron (todas as linhas desse anuncio do ML na conta). */
    public static function atualizarPreco(int $id, float $preco, ?bool $freteGratis): void
    {
        Database::connection()->prepare(
            'UPDATE anuncio_concorrentes SET
                preco_anterior = IF(preco IS NOT NULL AND preco <> :p1, preco, preco_anterior),
                preco_mudou_em = IF(preco IS NOT NULL AND preco <> :p2, NOW(), preco_mudou_em),
                preco = :p3,
                frete_gratis = COALESCE(:frete, frete_gratis),
                preco_atualizado_em = NOW()
             WHERE id = :id'
        )->execute([
            'p1' => round($preco, 2),
            'p2' => round($preco, 2),
            'p3' => round($preco, 2),
            'frete' => $freteGratis === null ? null : (int) $freteGratis,
            'id' => $id,
        ]);
    }

    /** Linha do banco -> formato da tela. */
    private static function publico(array $r): array
    {
        $preco = $r['preco'] !== null ? (float) $r['preco'] : null;
        $anterior = $r['preco_anterior'] !== null ? (float) $r['preco_anterior'] : null;

        return [
            'id' => (string) $r['ml_item_id'],
            'titulo' => (string) ($r['titulo'] ?? $r['ml_item_id']),
            'permalink' => (string) ($r['permalink'] ?? ''),
            'thumbnail' => (string) ($r['thumbnail'] ?? ''),
            'vendedor' => (string) ($r['vendedor'] ?? ''),
            'correspondencia' => $r['correspondencia'] !== null ? (int) $r['correspondencia'] : null,
            'rotulo' => (string) ($r['rotulo'] ?? ''),
            'fonte' => (string) ($r['fonte'] ?? ''),
            'preco' => $preco,
            'preco_anterior' => $anterior,
            'variacao' => $preco !== null && $anterior !== null && $anterior > 0 ? round(($preco / $anterior - 1) * 100, 1) : null,
            'preco_mudou_em' => $r['preco_mudou_em'],
            'preco_atualizado_em' => $r['preco_atualizado_em'],
            'frete_gratis' => $r['frete_gratis'] !== null ? (bool) $r['frete_gratis'] : null,
        ];
    }

    private static function texto(mixed $valor, int $max): ?string
    {
        $valor = is_scalar($valor) ? trim((string) $valor) : '';

        return $valor !== '' ? mb_substr($valor, 0, $max, 'UTF-8') : null;
    }
}
