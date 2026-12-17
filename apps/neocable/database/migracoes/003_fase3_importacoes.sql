-- Fase 3 - Importacoes. Ajusta o banco instalado nas Fases 1 e 2.
-- As tabelas de itens (pedido_itens, nota_itens, tabela_preco_itens)
-- nunca receberam dados antes desta fase (nenhuma tela gravava nelas):
-- sao recriadas com o formato final. As demais recebem ALTER.

-- Data comprometida do relatorio vem com hora ("16/09/2024 00:00").
ALTER TABLE pedidos
    MODIFY data_comprometida DATETIME NULL;

-- Nota atualizada por reimportacao (controlada, com historico).
ALTER TABLE notas
    ADD atualizado_por_importacao_id INT UNSIGNED NULL AFTER importacao_id;

DROP TABLE IF EXISTS pedido_itens;

CREATE TABLE pedido_itens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pedido_id INT UNSIGNED NOT NULL,
    produto_id INT UNSIGNED NULL,
    produto_codigo VARCHAR(40) NOT NULL,
    assinatura CHAR(64) NOT NULL,
    ocorrencia SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    quantidade DECIMAL(15,3) NOT NULL,
    preco_sem_ipi DECIMAL(15,4) NOT NULL,
    preco_com_ipi DECIMAL(15,4) NULL,
    total_sem_ipi DECIMAL(15,2) NOT NULL,
    total_com_ipi DECIMAL(15,2) NULL,
    desconto DECIMAL(15,2) NULL,
    percentual_desconto DECIMAL(7,4) NULL,
    valor_icms DECIMAL(15,2) NULL,
    valor_ipi DECIMAL(15,2) NULL,
    valor_pis DECIMAL(15,2) NULL,
    valor_cofins DECIMAL(15,2) NULL,
    comissao DECIMAL(15,2) NULL,
    peso_liquido DECIMAL(15,3) NULL,
    data_entrega_solicitada DATE NULL,
    observacao VARCHAR(500) NULL,
    aliquota_icms DECIMAL(5,2) NULL,
    aliquota_status ENUM('nao_calculada', 'identificada', 'nao_identificada') NOT NULL DEFAULT 'nao_calculada',
    importacao_id INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY pedido_itens_unique (pedido_id, assinatura, ocorrencia),
    KEY pedido_itens_produto_index (produto_id),
    KEY pedido_itens_produto_codigo_index (produto_codigo),
    CONSTRAINT pedido_itens_pedido_fk FOREIGN KEY (pedido_id) REFERENCES pedidos (id) ON DELETE CASCADE,
    CONSTRAINT pedido_itens_produto_fk FOREIGN KEY (produto_id) REFERENCES produtos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS nota_itens;

CREATE TABLE nota_itens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nota_id INT UNSIGNED NOT NULL,
    produto_id INT UNSIGNED NULL,
    produto_codigo VARCHAR(40) NOT NULL,
    assinatura CHAR(64) NOT NULL,
    ocorrencia SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    quantidade DECIMAL(15,3) NOT NULL,
    preco_unitario DECIMAL(15,4) NULL,
    total_sem_ipi DECIMAL(15,2) NULL,
    valor_total_nf DECIMAL(15,2) NULL,
    valor_tabela_informado DECIMAL(15,4) NULL,
    frete DECIMAL(15,2) NULL,
    frete_incluso VARCHAR(20) NULL,
    especie VARCHAR(30) NULL,
    volumes INT UNSIGNED NULL,
    peso_bruto DECIMAL(15,3) NULL,
    comissao DECIMAL(15,2) NULL,
    aliquota_icms DECIMAL(5,2) NULL,
    aliquota_origem VARCHAR(30) NULL,
    aliquota_status ENUM('nao_calculada', 'identificada', 'nao_identificada') NOT NULL DEFAULT 'nao_calculada',
    importacao_id INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY nota_itens_unique (nota_id, assinatura, ocorrencia),
    KEY nota_itens_produto_index (produto_id),
    KEY nota_itens_produto_codigo_index (produto_codigo),
    CONSTRAINT nota_itens_nota_fk FOREIGN KEY (nota_id) REFERENCES notas (id) ON DELETE CASCADE,
    CONSTRAINT nota_itens_produto_fk FOREIGN KEY (produto_id) REFERENCES produtos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS tabela_preco_itens;

CREATE TABLE tabela_preco_itens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tabela_preco_id INT UNSIGNED NOT NULL,
    produto_id INT UNSIGNED NULL,
    produto_codigo VARCHAR(40) NOT NULL,
    unidade VARCHAR(10) NULL,
    coluna ENUM('18', '12', '7', '4', 'EXP') NOT NULL,
    preco DECIMAL(30,20) NOT NULL,
    preco_original VARCHAR(60) NOT NULL,
    UNIQUE KEY tabela_preco_itens_unique (tabela_preco_id, produto_codigo, coluna),
    KEY tabela_preco_itens_produto_index (produto_id),
    KEY tabela_preco_itens_codigo_index (produto_codigo),
    CONSTRAINT tabela_preco_itens_tabela_fk FOREIGN KEY (tabela_preco_id) REFERENCES tabelas_preco (id) ON DELETE CASCADE,
    CONSTRAINT tabela_preco_itens_produto_fk FOREIGN KEY (produto_id) REFERENCES produtos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pendencias: chave evita criar a mesma pendencia de novo a cada
-- reimportacao (uma pendencia resolvida nao reabre sozinha).
ALTER TABLE pendencias
    ADD chave VARCHAR(190) NULL AFTER tipo,
    ADD produto_codigo VARCHAR(40) NULL AFTER produto_id,
    ADD UNIQUE KEY pendencias_chave_unique (tipo, chave)
