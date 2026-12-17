-- Propostas comerciais montadas a partir da tabela de precos vigente.
-- Os precos ficam congelados na proposta (tabela, coluna de ICMS e valores
-- do momento em que a linha foi gravada); a tabela original nunca muda.
-- preco_final = ROUND(preco_tabela x (1 - desconto/100) x (1 + frete/100), 4)
-- total       = ROUND(quantidade x preco_final, 2)
CREATE TABLE IF NOT EXISTS propostas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cliente_id INT UNSIGNED NULL,
    cliente_nome VARCHAR(200) NOT NULL,
    tabela_preco_id INT UNSIGNED NULL,
    tabela_competencia CHAR(7) NOT NULL,
    coluna_icms ENUM('18', '12', '7', '4', 'EXP') NOT NULL,
    validade DATE NULL,
    condicao_pagamento VARCHAR(160) NULL,
    observacoes TEXT NULL,
    total DECIMAL(17,2) NOT NULL DEFAULT 0,
    usuario_id INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY propostas_cliente_index (cliente_id),
    KEY propostas_usuario_index (usuario_id),
    CONSTRAINT propostas_cliente_fk FOREIGN KEY (cliente_id) REFERENCES clientes (id) ON DELETE SET NULL,
    CONSTRAINT propostas_tabela_fk FOREIGN KEY (tabela_preco_id) REFERENCES tabelas_preco (id) ON DELETE SET NULL,
    CONSTRAINT propostas_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS proposta_itens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    proposta_id INT UNSIGNED NOT NULL,
    ordem SMALLINT UNSIGNED NOT NULL,
    produto_codigo VARCHAR(40) NOT NULL,
    descricao VARCHAR(500) NULL,
    unidade VARCHAR(10) NULL,
    quantidade DECIMAL(15,3) NOT NULL,
    preco_tabela DECIMAL(30,20) NOT NULL,
    desconto DECIMAL(7,4) NOT NULL DEFAULT 0,
    frete DECIMAL(7,4) NOT NULL DEFAULT 0,
    preco_final DECIMAL(15,4) NOT NULL,
    preco_target DECIMAL(15,4) NULL,
    total DECIMAL(17,2) NOT NULL,
    KEY proposta_itens_proposta_index (proposta_id, ordem),
    CONSTRAINT proposta_itens_proposta_fk FOREIGN KEY (proposta_id) REFERENCES propostas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
