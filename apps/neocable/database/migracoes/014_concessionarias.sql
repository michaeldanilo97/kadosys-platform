-- Padroes de construcao das concessionarias (Ajuste 255).
-- Cadastro feito pela equipe: nenhum padrao tecnico e preenchido pelo sistema.
CREATE TABLE IF NOT EXISTS concessionarias (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    sigla VARCHAR(30) NULL,
    ufs VARCHAR(120) NULL,
    site VARCHAR(255) NULL,
    homologacao ENUM('nao_informado', 'sim', 'em_processo', 'nao') NOT NULL DEFAULT 'nao_informado',
    observacao TEXT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    atualizado_por INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY concessionarias_nome_unique (nome),
    CONSTRAINT concessionarias_usuario_fk FOREIGN KEY (atualizado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS concessionaria_padroes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    concessionaria_id INT UNSIGNED NOT NULL,
    categoria VARCHAR(30) NULL,
    titulo VARCHAR(160) NOT NULL,
    documento VARCHAR(80) NULL,
    revisao VARCHAR(40) NULL,
    publicado_em DATE NULL,
    link VARCHAR(255) NULL,
    arquivo CHAR(32) NULL,
    arquivo_nome VARCHAR(190) NULL,
    arquivo_tamanho INT UNSIGNED NULL,
    especificacao TEXT NULL,
    linhas VARCHAR(500) NULL,
    atualizado_por INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY concessionaria_padroes_conc_index (concessionaria_id),
    KEY concessionaria_padroes_categoria_index (categoria),
    CONSTRAINT concessionaria_padroes_conc_fk FOREIGN KEY (concessionaria_id) REFERENCES concessionarias (id) ON DELETE CASCADE,
    CONSTRAINT concessionaria_padroes_usuario_fk FOREIGN KEY (atualizado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
