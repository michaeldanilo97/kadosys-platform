-- Fase 2 - Cadastros. Ajusta o banco ja instalado na Fase 1.
-- Idempotente: pode rodar mais de uma vez.

-- Descricao tecnica da tabela de produtos chega a 389 caracteres.
ALTER TABLE produtos
    MODIFY descricao_tecnica VARCHAR(500) NULL,
    MODIFY descricao_comercial VARCHAR(500) NULL;

-- Importacao do cadastro de produtos (sem precos; precos na Fase 3).
ALTER TABLE importacoes
    MODIFY tipo ENUM('vendas', 'notas', 'tabela_precos', 'cadastro_produtos') NOT NULL;

-- Historico do % de frete do cliente (a regra de qual percentual vale
-- para cada documento sera definida na Fase 4).
CREATE TABLE IF NOT EXISTS cliente_frete_historico (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cliente_id INT UNSIGNED NOT NULL,
    percentual_frete DECIMAL(7,4) NULL,
    vigente_desde DATETIME NOT NULL,
    vigente_ate DATETIME NULL,
    alterado_por INT UNSIGNED NULL,
    KEY cliente_frete_historico_cliente_index (cliente_id, vigente_desde),
    CONSTRAINT cliente_frete_historico_cliente_fk FOREIGN KEY (cliente_id) REFERENCES clientes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fotos proprias da Neocable, em qualquer nivel da hierarquia:
--   subgrupo     chave = SUBGRUPO
--   subgrupo_02  chave = SUBGRUPO|SUBGRUPO 02
--   familia      chave = id da familia (SECAO/SUBGRUPO/SUBGRUPO 02)
-- A tela usa a foto mais especifica que existir.
CREATE TABLE IF NOT EXISTS familia_fotos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nivel ENUM('subgrupo', 'subgrupo_02', 'familia') NOT NULL,
    chave VARCHAR(255) NOT NULL,
    arquivo VARCHAR(255) NOT NULL,
    enviado_por INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY familia_fotos_unique (nivel, chave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
