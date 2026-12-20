-- Setores que limitam acessos, avisos para setores/pessoas, e-mails de
-- tarefas e lembretes, e o painel das TVs da empresa.

-- Setor do usuario passa a ser uma lista fixa (o texto livre antigo e
-- convertido quando bate com um setor; o que nao bate fica sem setor e o
-- gestor escolhe - sem setor o usuario nao e limitado).
UPDATE usuarios SET setor = TRIM(setor) WHERE setor IS NOT NULL;
UPDATE usuarios SET setor = 'Comercial' WHERE setor IN ('comercial', 'vendas', 'venda', 'vendedor', 'vendedora');
UPDATE usuarios SET setor = 'Marketing' WHERE setor IN ('marketing', 'mkt');
UPDATE usuarios SET setor = 'Logística' WHERE setor IN ('logistica', 'expedição', 'expedicao');
UPDATE usuarios SET setor = 'Diretoria' WHERE setor IN ('diretoria', 'direção', 'direcao', 'diretor', 'diretora');
UPDATE usuarios SET setor = 'Financeiro' WHERE setor IN ('financeiro', 'finanças', 'financas');
UPDATE usuarios SET setor = 'Administrativo / RH' WHERE setor IN ('administrativo', 'rh', 'recursos humanos', 'administrativo/rh', 'administrativo / rh', 'adm');
UPDATE usuarios SET setor = 'Produção / Fábrica' WHERE setor IN ('produção', 'producao', 'fábrica', 'fabrica', 'produção / fábrica', 'producao/fabrica', 'pcp', 'qualidade');
UPDATE usuarios SET setor = NULL WHERE setor IS NOT NULL AND setor NOT IN ('Comercial', 'Marketing', 'Logística', 'Diretoria', 'Financeiro', 'Administrativo / RH', 'Produção / Fábrica');

ALTER TABLE usuarios
    MODIFY setor VARCHAR(40) NULL,
    ADD COLUMN email_lembretes TINYINT(1) NOT NULL DEFAULT 1 AFTER sobre;

-- O que cada setor pode receber (permitida) e o que ja vem marcado (padrao).
CREATE TABLE IF NOT EXISTS setor_acessos (
    setor VARCHAR(40) NOT NULL,
    permissao VARCHAR(60) NOT NULL,
    padrao TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (setor, permissao)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO setor_acessos (setor, permissao, padrao) VALUES
    ('Comercial', 'comercial.dashboard', 0),
    ('Comercial', 'comercial.vendas', 0),
    ('Comercial', 'comercial.faturamento', 0),
    ('Comercial', 'comercial.clientes.ver', 1),
    ('Comercial', 'comercial.grupos.ver', 1),
    ('Comercial', 'comercial.produtos.ver', 1),
    ('Comercial', 'comercial.tabelas.ver', 1),
    ('Comercial', 'comercial.precos', 0),
    ('Comercial', 'comercial.inteligencia', 0),
    ('Comercial', 'comercial.metas', 1),
    ('Comercial', 'comercial.apresentacao', 0),
    ('Comercial', 'comercial.pendencias.ver', 0),
    ('Comercial', 'comercial.importacoes.ver', 0),
    ('Comercial', 'comercial.clientes.editar', 0),
    ('Comercial', 'comercial.grupos.editar', 0),
    ('Comercial', 'comercial.produtos.editar', 0),
    ('Comercial', 'comercial.importar', 0),
    ('Comercial', 'comercial.tabelas.importar', 0),
    ('Comercial', 'comercial.pendencias.tratar', 0),
    ('Comercial', 'comercial.propostas', 1),
    ('Comercial', 'comercial.metas.editar', 0),
    ('Comercial', 'marketing.vitrine', 1),
    ('Comercial', 'equipe.avisos', 0),
    ('Marketing', 'marketing.vitrine', 1),
    ('Marketing', 'marketing.gerenciar', 1),
    ('Marketing', 'marketing.tv', 1),
    ('Marketing', 'equipe.avisos', 1),
    ('Logística', 'equipe.avisos', 0),
    ('Diretoria', 'comercial.dashboard', 1),
    ('Diretoria', 'comercial.vendas', 1),
    ('Diretoria', 'comercial.faturamento', 1),
    ('Diretoria', 'comercial.clientes.ver', 1),
    ('Diretoria', 'comercial.grupos.ver', 1),
    ('Diretoria', 'comercial.produtos.ver', 1),
    ('Diretoria', 'comercial.tabelas.ver', 1),
    ('Diretoria', 'comercial.precos', 1),
    ('Diretoria', 'comercial.inteligencia', 1),
    ('Diretoria', 'comercial.metas', 1),
    ('Diretoria', 'comercial.apresentacao', 1),
    ('Diretoria', 'comercial.pendencias.ver', 0),
    ('Diretoria', 'comercial.importacoes.ver', 0),
    ('Diretoria', 'comercial.clientes.editar', 0),
    ('Diretoria', 'comercial.grupos.editar', 0),
    ('Diretoria', 'comercial.produtos.editar', 0),
    ('Diretoria', 'comercial.importar', 0),
    ('Diretoria', 'comercial.tabelas.importar', 0),
    ('Diretoria', 'comercial.pendencias.tratar', 0),
    ('Diretoria', 'comercial.propostas', 0),
    ('Diretoria', 'comercial.metas.editar', 0),
    ('Diretoria', 'marketing.vitrine', 1),
    ('Diretoria', 'marketing.gerenciar', 0),
    ('Diretoria', 'marketing.tv', 0),
    ('Diretoria', 'equipe.avisos', 1),
    ('Financeiro', 'comercial.dashboard', 0),
    ('Financeiro', 'comercial.vendas', 0),
    ('Financeiro', 'comercial.faturamento', 1),
    ('Financeiro', 'comercial.clientes.ver', 1),
    ('Financeiro', 'comercial.grupos.ver', 0),
    ('Financeiro', 'comercial.inteligencia', 0),
    ('Financeiro', 'comercial.metas', 0),
    ('Financeiro', 'comercial.apresentacao', 0),
    ('Financeiro', 'comercial.importacoes.ver', 0),
    ('Financeiro', 'equipe.avisos', 0),
    ('Administrativo / RH', 'equipe.avisos', 0),
    ('Administrativo / RH', 'marketing.tv', 0),
    ('Produção / Fábrica', 'comercial.produtos.ver', 1),
    ('Produção / Fábrica', 'comercial.tabelas.ver', 0),
    ('Produção / Fábrica', 'equipe.avisos', 0);

-- E-mails: controle de "ja enviado" (o que ja passou nao e enviado depois do deploy).
ALTER TABLE lembretes ADD COLUMN email_em DATETIME NULL AFTER avisado_em;
UPDATE lembretes SET email_em = NOW() WHERE quando <= NOW();
ALTER TABLE tarefas
    ADD COLUMN email_em DATETIME NULL AFTER avisada,
    ADD COLUMN prazo_avisado TINYINT(1) NOT NULL DEFAULT 0 AFTER email_em,
    ADD COLUMN prazo_email_em DATETIME NULL AFTER prazo_avisado;
UPDATE tarefas SET email_em = NOW();
UPDATE tarefas SET prazo_avisado = 1, prazo_email_em = NOW() WHERE prazo IS NOT NULL AND prazo <= NOW() + INTERVAL 1 DAY;

-- Avisos: para todos, para setores e/ou para pessoas escolhidas.
CREATE TABLE IF NOT EXISTS avisos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titulo VARCHAR(150) NOT NULL,
    mensagem TEXT NOT NULL,
    nivel ENUM('info', 'importante', 'urgente') NOT NULL DEFAULT 'importante',
    link VARCHAR(500) NULL,
    para_todos TINYINT(1) NOT NULL DEFAULT 0,
    enviar_email TINYINT(1) NOT NULL DEFAULT 0,
    email_em DATETIME NULL,
    na_tv TINYINT(1) NOT NULL DEFAULT 0,
    inicio DATETIME NOT NULL,
    fim DATETIME NULL,
    cancelado_em DATETIME NULL,
    criado_por INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY avisos_inicio_index (inicio),
    CONSTRAINT avisos_criador_fk FOREIGN KEY (criado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aviso_setores (
    aviso_id INT UNSIGNED NOT NULL,
    setor VARCHAR(40) NOT NULL,
    PRIMARY KEY (aviso_id, setor),
    CONSTRAINT aviso_setores_aviso_fk FOREIGN KEY (aviso_id) REFERENCES avisos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aviso_usuarios (
    aviso_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (aviso_id, usuario_id),
    CONSTRAINT aviso_usuarios_aviso_fk FOREIGN KEY (aviso_id) REFERENCES avisos (id) ON DELETE CASCADE,
    CONSTRAINT aviso_usuarios_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aviso_leituras (
    aviso_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    exibido_em DATETIME NULL,
    confirmado_em DATETIME NULL,
    PRIMARY KEY (aviso_id, usuario_id),
    KEY aviso_leituras_usuario_index (usuario_id),
    CONSTRAINT aviso_leituras_aviso_fk FOREIGN KEY (aviso_id) REFERENCES avisos (id) ON DELETE CASCADE,
    CONSTRAINT aviso_leituras_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- TVs da empresa: cada tela tem um link secreto (ou e conectada por codigo).
CREATE TABLE IF NOT EXISTS tv_telas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(80) NOT NULL,
    local VARCHAR(120) NULL,
    token CHAR(32) NOT NULL,
    orientacao ENUM('horizontal', 'vertical') NOT NULL DEFAULT 'horizontal',
    letreiro VARCHAR(500) NULL,
    mostrar_relogio TINYINT(1) NOT NULL DEFAULT 1,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    recarregar_em DATETIME NULL,
    visto_em DATETIME NULL,
    criado_por INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY tv_telas_token_unique (token),
    CONSTRAINT tv_telas_criador_fk FOREIGN KEY (criado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tv_slides (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo ENUM('imagem', 'video', 'texto', 'youtube', 'indicador') NOT NULL,
    titulo VARCHAR(150) NOT NULL,
    texto VARCHAR(800) NULL,
    rodape VARCHAR(150) NULL,
    estilo VARCHAR(20) NOT NULL DEFAULT 'energia',
    cor CHAR(7) NOT NULL DEFAULT '#0D9488',
    arquivo CHAR(36) NULL,
    nome_original VARCHAR(190) NULL,
    mime VARCHAR(100) NULL,
    tamanho INT UNSIGNED NULL,
    material_id INT UNSIGNED NULL,
    link VARCHAR(500) NULL,
    config VARCHAR(500) NULL,
    duracao SMALLINT UNSIGNED NOT NULL DEFAULT 12,
    todas_telas TINYINT(1) NOT NULL DEFAULT 1,
    inicio DATETIME NULL,
    fim DATETIME NULL,
    dias VARCHAR(20) NULL,
    hora_ini TIME NULL,
    hora_fim TIME NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    ordem INT NOT NULL DEFAULT 0,
    criado_por INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY tv_slides_ordem_index (ativo, ordem),
    CONSTRAINT tv_slides_material_fk FOREIGN KEY (material_id) REFERENCES mkt_materiais (id) ON DELETE SET NULL,
    CONSTRAINT tv_slides_criador_fk FOREIGN KEY (criado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tv_slide_telas (
    slide_id INT UNSIGNED NOT NULL,
    tela_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (slide_id, tela_id),
    CONSTRAINT tv_slide_telas_slide_fk FOREIGN KEY (slide_id) REFERENCES tv_slides (id) ON DELETE CASCADE,
    CONSTRAINT tv_slide_telas_tela_fk FOREIGN KEY (tela_id) REFERENCES tv_telas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Conectar uma TV por codigo: a TV mostra 6 numeros, o marketing digita no painel.
CREATE TABLE IF NOT EXISTS tv_pareamentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo CHAR(6) NOT NULL,
    segredo CHAR(64) NOT NULL,
    tela_id INT UNSIGNED NULL,
    expira_em DATETIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY tv_pareamentos_codigo_index (codigo),
    UNIQUE KEY tv_pareamentos_segredo_unique (segredo),
    CONSTRAINT tv_pareamentos_tela_fk FOREIGN KEY (tela_id) REFERENCES tv_telas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Marketing: arquivos para outros setores (alem da vitrine do comercial)
ALTER TABLE mkt_materiais ADD COLUMN para_comercial TINYINT(1) NOT NULL DEFAULT 1 AFTER compartilhavel;

CREATE TABLE IF NOT EXISTS mkt_material_setores (
    material_id INT UNSIGNED NOT NULL,
    setor VARCHAR(40) NOT NULL,
    PRIMARY KEY (material_id, setor),
    KEY mkt_material_setores_setor_index (setor),
    CONSTRAINT mkt_material_setores_material_fk FOREIGN KEY (material_id) REFERENCES mkt_materiais (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
