-- Guia de aplicacao dos cabos: qual cena (aplicacao) explica cada familia.
-- O vinculo e definido pelo gestor (sugestao pelo nome so preenche o formulario).
CREATE TABLE IF NOT EXISTS guia_familias (
    familia_id INT UNSIGNED NOT NULL PRIMARY KEY,
    cena VARCHAR(30) NOT NULL,
    observacao VARCHAR(500) NULL,
    atualizado_por INT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY guia_familias_cena_index (cena),
    CONSTRAINT guia_familias_familia_fk FOREIGN KEY (familia_id) REFERENCES familias (id) ON DELETE CASCADE,
    CONSTRAINT guia_familias_usuario_fk FOREIGN KEY (atualizado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
