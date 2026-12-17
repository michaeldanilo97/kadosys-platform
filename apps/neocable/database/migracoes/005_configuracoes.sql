-- Fase 6: configuracoes do gestor (criterios da Inteligencia Comercial).
-- Sem linha = vale o padrao definido no codigo (Inteligencia::CONFIG).
CREATE TABLE IF NOT EXISTS configuracoes (
    chave VARCHAR(60) NOT NULL PRIMARY KEY,
    valor VARCHAR(190) NOT NULL,
    atualizado_por INT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT configuracoes_usuario_fk FOREIGN KEY (atualizado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
