-- Marketing: campanhas, materiais (catalogos, banners, fichas...), links
-- rastreaveis para clientes, pedidos de material do comercial e desempenho.

-- Campanha: briefing para o comercial (mensagem, argumentos, periodo, familias).
CREATE TABLE IF NOT EXISTS mkt_campanhas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titulo VARCHAR(120) NOT NULL,
    slogan VARCHAR(160) NULL,
    briefing TEXT NULL,
    argumentos TEXT NULL,
    publico VARCHAR(160) NULL,
    inicio DATE NOT NULL,
    fim DATE NOT NULL,
    cor CHAR(7) NOT NULL DEFAULT '#0D9488',
    banner_arquivo CHAR(36) NULL,
    situacao ENUM('rascunho', 'publicada', 'arquivada') NOT NULL DEFAULT 'rascunho',
    destaque TINYINT(1) NOT NULL DEFAULT 1,
    publicada_em DATETIME NULL,
    criado_por INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY mkt_campanhas_situacao_index (situacao, inicio, fim),
    CONSTRAINT mkt_campanhas_usuario_fk FOREIGN KEY (criado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mkt_campanha_familias (
    campanha_id INT UNSIGNED NOT NULL,
    familia_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (campanha_id, familia_id),
    CONSTRAINT mkt_cf_campanha_fk FOREIGN KEY (campanha_id) REFERENCES mkt_campanhas (id) ON DELETE CASCADE,
    CONSTRAINT mkt_cf_familia_fk FOREIGN KEY (familia_id) REFERENCES familias (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Quem do comercial ja viu a campanha (prontidao do time).
CREATE TABLE IF NOT EXISTS mkt_campanha_leituras (
    campanha_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    lido_em DATETIME NOT NULL,
    PRIMARY KEY (campanha_id, usuario_id),
    CONSTRAINT mkt_cl_campanha_fk FOREIGN KEY (campanha_id) REFERENCES mkt_campanhas (id) ON DELETE CASCADE,
    CONSTRAINT mkt_cl_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Material: o arquivo atual (ultima versao) e o texto pronto para enviar.
CREATE TABLE IF NOT EXISTS mkt_materiais (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    campanha_id INT UNSIGNED NULL,
    tipo ENUM('catalogo', 'banner', 'ficha', 'apresentacao', 'video', 'post', 'certificado', 'outro') NOT NULL,
    titulo VARCHAR(150) NOT NULL,
    descricao TEXT NULL,
    mensagem TEXT NULL,
    arquivo CHAR(32) NULL,
    nome_original VARCHAR(190) NULL,
    mime VARCHAR(120) NULL,
    tamanho INT UNSIGNED NULL,
    previa CHAR(32) NULL,
    link_externo VARCHAR(500) NULL,
    versao INT UNSIGNED NOT NULL DEFAULT 1,
    validade DATE NULL,
    compartilhavel TINYINT(1) NOT NULL DEFAULT 1,
    destaque TINYINT(1) NOT NULL DEFAULT 0,
    situacao ENUM('rascunho', 'publicado', 'arquivado') NOT NULL DEFAULT 'rascunho',
    publicado_em DATETIME NULL,
    criado_por INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY mkt_materiais_situacao_index (situacao, publicado_em),
    CONSTRAINT mkt_materiais_campanha_fk FOREIGN KEY (campanha_id) REFERENCES mkt_campanhas (id) ON DELETE SET NULL,
    CONSTRAINT mkt_materiais_usuario_fk FOREIGN KEY (criado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mkt_material_familias (
    material_id INT UNSIGNED NOT NULL,
    familia_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (material_id, familia_id),
    KEY mkt_mf_familia_index (familia_id),
    CONSTRAINT mkt_mf_material_fk FOREIGN KEY (material_id) REFERENCES mkt_materiais (id) ON DELETE CASCADE,
    CONSTRAINT mkt_mf_familia_fk FOREIGN KEY (familia_id) REFERENCES familias (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historico de versoes (o link enviado ao cliente abre sempre a atual).
CREATE TABLE IF NOT EXISTS mkt_material_versoes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    material_id INT UNSIGNED NOT NULL,
    versao INT UNSIGNED NOT NULL,
    arquivo CHAR(32) NOT NULL,
    nome_original VARCHAR(190) NOT NULL,
    mime VARCHAR(120) NOT NULL,
    tamanho INT UNSIGNED NOT NULL,
    nota VARCHAR(255) NULL,
    enviado_por INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY mkt_mv_material_index (material_id, versao),
    CONSTRAINT mkt_mv_material_fk FOREIGN KEY (material_id) REFERENCES mkt_materiais (id) ON DELETE CASCADE,
    CONSTRAINT mkt_mv_usuario_fk FOREIGN KEY (enviado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mkt_favoritos (
    usuario_id INT UNSIGNED NOT NULL,
    material_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (usuario_id, material_id),
    CONSTRAINT mkt_fav_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
    CONSTRAINT mkt_fav_material_fk FOREIGN KEY (material_id) REFERENCES mkt_materiais (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Link rastreavel que o vendedor envia ao cliente. Guarda so quantas vezes
-- e quando foi aberto (nada de IP ou dado de quem abriu).
CREATE TABLE IF NOT EXISTS mkt_links (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    token CHAR(32) NOT NULL,
    material_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    cliente_id INT UNSIGNED NULL,
    rotulo VARCHAR(80) NULL,
    aberturas INT UNSIGNED NOT NULL DEFAULT 0,
    aberturas_avisadas INT UNSIGNED NOT NULL DEFAULT 0,
    downloads INT UNSIGNED NOT NULL DEFAULT 0,
    primeira_abertura DATETIME NULL,
    ultima_abertura DATETIME NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY mkt_links_token_unique (token),
    KEY mkt_links_usuario_index (usuario_id, created_at),
    KEY mkt_links_material_index (material_id),
    CONSTRAINT mkt_links_material_fk FOREIGN KEY (material_id) REFERENCES mkt_materiais (id) ON DELETE CASCADE,
    CONSTRAINT mkt_links_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
    CONSTRAINT mkt_links_cliente_fk FOREIGN KEY (cliente_id) REFERENCES clientes (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Uso dos materiais (para o desempenho): visualizacao e download internos,
-- link criado e abertura/download pelo cliente.
CREATE TABLE IF NOT EXISTS mkt_eventos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    material_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NULL,
    link_id INT UNSIGNED NULL,
    tipo ENUM('visualizou', 'baixou', 'compartilhou', 'cliente_abriu', 'cliente_baixou') NOT NULL,
    created_at DATETIME NOT NULL,
    KEY mkt_eventos_material_index (material_id, tipo, created_at),
    KEY mkt_eventos_data_index (created_at),
    CONSTRAINT mkt_eventos_material_fk FOREIGN KEY (material_id) REFERENCES mkt_materiais (id) ON DELETE CASCADE,
    CONSTRAINT mkt_eventos_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL,
    CONSTRAINT mkt_eventos_link_fk FOREIGN KEY (link_id) REFERENCES mkt_links (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pedido de material do comercial para o marketing.
CREATE TABLE IF NOT EXISTS mkt_pedidos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    titulo VARCHAR(150) NOT NULL,
    detalhes TEXT NULL,
    tipo VARCHAR(20) NULL,
    para_quando DATE NULL,
    cliente_rotulo VARCHAR(120) NULL,
    situacao ENUM('novo', 'producao', 'entregue', 'recusado') NOT NULL DEFAULT 'novo',
    resposta TEXT NULL,
    material_id INT UNSIGNED NULL,
    atendido_por INT UNSIGNED NULL,
    avisado TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY mkt_pedidos_situacao_index (situacao),
    KEY mkt_pedidos_usuario_index (usuario_id, avisado),
    CONSTRAINT mkt_pedidos_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
    CONSTRAINT mkt_pedidos_material_fk FOREIGN KEY (material_id) REFERENCES mkt_materiais (id) ON DELETE SET NULL,
    CONSTRAINT mkt_pedidos_atendido_fk FOREIGN KEY (atendido_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ultima visita a vitrine (selo "novo" e contador no menu).
CREATE TABLE IF NOT EXISTS mkt_visitas (
    usuario_id INT UNSIGNED NOT NULL PRIMARY KEY,
    vitrine_em DATETIME NOT NULL,
    CONSTRAINT mkt_visitas_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
