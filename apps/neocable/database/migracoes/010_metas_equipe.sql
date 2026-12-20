-- Metas de vendas e faturamento, perfil com foto, bate-papo, tarefas e lembretes.
ALTER TABLE usuarios
    ADD COLUMN foto_arquivo VARCHAR(80) NULL AFTER telefone,
    ADD COLUMN ramal VARCHAR(20) NULL AFTER foto_arquivo,
    ADD COLUMN sobre VARCHAR(500) NULL AFTER ramal,
    ADD COLUMN visto_em DATETIME NULL AFTER tutorial_visto_em;

-- Metas mensais em R$ (definidas pela NeoCable): para VENDAS (pedidos) e
-- FATURAMENTO (notas), cadastradas SEPARADAS por grupo economico e por
-- familia de cabos. O realizado vem dos mesmos indicadores do dashboard.
CREATE TABLE IF NOT EXISTS metas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    base ENUM('vendas', 'faturamento') NOT NULL,
    tipo ENUM('grupo', 'familia') NOT NULL,
    alvo_id INT UNSIGNED NOT NULL,
    competencia CHAR(7) NOT NULL,
    valor DECIMAL(15,2) NOT NULL,
    atualizado_por INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY metas_unique (base, tipo, alvo_id, competencia),
    KEY metas_competencia_index (competencia),
    CONSTRAINT metas_usuario_fk FOREIGN KEY (atualizado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bate-papo: canal geral (todos), equipes (membros escolhidos) e conversas diretas.
CREATE TABLE IF NOT EXISTS chat_conversas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo ENUM('geral', 'equipe', 'direta') NOT NULL,
    nome VARCHAR(80) NULL,
    chave_direta VARCHAR(40) NULL,
    criado_por INT UNSIGNED NULL,
    ultima_em DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY chat_conversas_direta_unique (chave_direta),
    CONSTRAINT chat_conversas_usuario_fk FOREIGN KEY (criado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_membros (
    conversa_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    lido_ate BIGINT UNSIGNED NOT NULL DEFAULT 0,
    digitando_em DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (conversa_id, usuario_id),
    KEY chat_membros_usuario_index (usuario_id),
    CONSTRAINT chat_membros_conversa_fk FOREIGN KEY (conversa_id) REFERENCES chat_conversas (id) ON DELETE CASCADE,
    CONSTRAINT chat_membros_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_mensagens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    conversa_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NULL,
    texto TEXT NOT NULL,
    created_at DATETIME NOT NULL,
    KEY chat_mensagens_conversa_index (conversa_id, id),
    CONSTRAINT chat_mensagens_conversa_fk FOREIGN KEY (conversa_id) REFERENCES chat_conversas (id) ON DELETE CASCADE,
    CONSTRAINT chat_mensagens_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tarefas: quem criou, responsavel, prazo, prioridade, situacao, comentarios e anexos
-- (arquivos ficam em storage/anexos, fora da pasta publica).
CREATE TABLE IF NOT EXISTS tarefas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titulo VARCHAR(160) NOT NULL,
    descricao TEXT NULL,
    criado_por INT UNSIGNED NULL,
    responsavel_id INT UNSIGNED NULL,
    prazo DATETIME NULL,
    prioridade ENUM('baixa', 'normal', 'alta', 'urgente') NOT NULL DEFAULT 'normal',
    situacao ENUM('aberta', 'andamento', 'concluida', 'cancelada') NOT NULL DEFAULT 'aberta',
    concluida_em DATETIME NULL,
    avisada TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY tarefas_responsavel_index (responsavel_id, situacao),
    KEY tarefas_criador_index (criado_por),
    CONSTRAINT tarefas_criador_fk FOREIGN KEY (criado_por) REFERENCES usuarios (id) ON DELETE SET NULL,
    CONSTRAINT tarefas_responsavel_fk FOREIGN KEY (responsavel_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tarefa_comentarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tarefa_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NULL,
    texto TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY tarefa_comentarios_tarefa_index (tarefa_id),
    CONSTRAINT tarefa_comentarios_tarefa_fk FOREIGN KEY (tarefa_id) REFERENCES tarefas (id) ON DELETE CASCADE,
    CONSTRAINT tarefa_comentarios_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tarefa_anexos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tarefa_id INT UNSIGNED NOT NULL,
    nome_original VARCHAR(200) NOT NULL,
    arquivo VARCHAR(80) NOT NULL,
    tamanho INT UNSIGNED NOT NULL,
    mime VARCHAR(120) NOT NULL,
    enviado_por INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY tarefa_anexos_tarefa_index (tarefa_id),
    CONSTRAINT tarefa_anexos_tarefa_fk FOREIGN KEY (tarefa_id) REFERENCES tarefas (id) ON DELETE CASCADE,
    CONSTRAINT tarefa_anexos_usuario_fk FOREIGN KEY (enviado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lembretes de cada usuario (aparecem no calendario e avisam na tela na hora).
CREATE TABLE IF NOT EXISTS lembretes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    titulo VARCHAR(160) NOT NULL,
    notas VARCHAR(1000) NULL,
    quando DATETIME NOT NULL,
    tarefa_id INT UNSIGNED NULL,
    avisado_em DATETIME NULL,
    feito TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY lembretes_usuario_index (usuario_id, quando),
    CONSTRAINT lembretes_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
    CONSTRAINT lembretes_tarefa_fk FOREIGN KEY (tarefa_id) REFERENCES tarefas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "Manter conectado": um registro por aparelho (o cookie leva seletor +
-- validador; aqui fica so o hash SHA-256 do validador). Vale 30 dias.
CREATE TABLE IF NOT EXISTS sessoes_lembradas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    seletor CHAR(24) NOT NULL,
    validador_hash CHAR(64) NOT NULL,
    expira_em DATETIME NOT NULL,
    ultimo_uso_em DATETIME NULL,
    user_agent VARCHAR(190) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY sessoes_lembradas_seletor_unique (seletor),
    KEY sessoes_lembradas_usuario_index (usuario_id),
    CONSTRAINT sessoes_lembradas_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bate-papo: reacoes com emoji e mencoes (@pessoa avisa quem foi citado).
CREATE TABLE IF NOT EXISTS chat_reacoes (
    mensagem_id BIGINT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    emoji VARCHAR(16) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (mensagem_id, usuario_id, emoji),
    CONSTRAINT chat_reacoes_mensagem_fk FOREIGN KEY (mensagem_id) REFERENCES chat_mensagens (id) ON DELETE CASCADE,
    CONSTRAINT chat_reacoes_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_mencoes (
    mensagem_id BIGINT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    avisado TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (mensagem_id, usuario_id),
    KEY chat_mencoes_usuario_index (usuario_id, avisado),
    CONSTRAINT chat_mencoes_mensagem_fk FOREIGN KEY (mensagem_id) REFERENCES chat_mensagens (id) ON DELETE CASCADE,
    CONSTRAINT chat_mencoes_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
