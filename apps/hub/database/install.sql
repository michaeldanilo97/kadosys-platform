-- KADOSYS Hub - Schema inicial (Fase 1)
-- RODAR UMA UNICA VEZ no banco kadosys1_hub (banco UNICO e
-- compartilhado entre todas as lojas - diferente do KADOSYS
-- Igrejas, aqui NAO ha um banco por cliente). Toda tabela de negocio
-- (exceto a propria `lojas`) tem uma coluna loja_id que
-- isola os dados de cada loja - todo Model PRECISA filtrar por
-- ela em toda query, ja que o banco nao faz esse isolamento sozinho.
--
-- Esta Fase 1 traz o esqueleto (tenant + billing + login) + a conexao
-- com o Mercado Livre e o cadastro local dos anuncios (fim do arquivo). As
-- tabelas de perguntas/vendas/metricas entram nas fases
-- seguintes, cada uma com sua propria migration.

-- "status" comeca 'pendente' pra quem escolhe Pix/cartao (so vira
-- 'ativo' quando o webhook do Mercado Pago confirma o pagamento) e ja
-- nasce 'ativo' pra quem escolhe trial (sem cobranca nenhuma nos
-- primeiros dias, ver Hub\Models\Plano::TRIAL_DIAS). Diferente do
-- KADOSYS Igrejas, aqui NAO ha banco/subdominio pra provisionar -
-- "ativar" e so um UPDATE nesta mesma linha, sem infraestrutura
-- nenhuma de por meio.
CREATE TABLE IF NOT EXISTS lojas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(150) NOT NULL,
    slug VARCHAR(60) NOT NULL,
    telefone VARCHAR(20) NULL,
    documento_tipo ENUM('cpf', 'cnpj') NOT NULL DEFAULT 'cpf',
    documento VARCHAR(14) NOT NULL DEFAULT '',
    razao_social VARCHAR(190) NULL,
    logo_path VARCHAR(255) NULL,
    cor_primaria VARCHAR(7) NULL,
    plano ENUM('essencial', 'premium', 'enterprise') NOT NULL DEFAULT 'essencial',
    metodo_pagamento ENUM('cartao', 'pix', 'trial') NOT NULL DEFAULT 'trial',
    mp_preapproval_id VARCHAR(64) NULL,
    trial_expira_em DATETIME NULL,
    proximo_vencimento DATE NULL,
    plano_agendado VARCHAR(20) NULL,
    ultimo_acesso_em DATETIME NULL,
    status ENUM('pendente', 'ativo', 'suspenso') NOT NULL DEFAULT 'pendente',
    cancelado_em DATETIME NULL,
    pix_chave VARCHAR(140) NULL,
    pix_nome_beneficiario VARCHAR(25) NULL,
    pix_cidade VARCHAR(15) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY lojas_slug_unique (slug),
    KEY lojas_documento_index (documento)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cobranca Pix avulsa - cobre tanto o PRIMEIRO pagamento (cadastro
-- novo) quanto cada renovacao mensal seguinte (gerada por
-- cron/gerar_faturas_pix.php), sem distincao entre as duas. Cartao nao
-- gera linha aqui: a cobranca recorrente e feita pelo proprio Mercado
-- Pago via preapproval (ver lojas.mp_preapproval_id).
CREATE TABLE IF NOT EXISTS loja_faturas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    loja_id INT UNSIGNED NOT NULL,
    plano ENUM('essencial', 'premium', 'enterprise') NOT NULL,
    tipo ENUM('renovacao', 'upgrade_proporcional') NOT NULL DEFAULT 'renovacao',
    valor DECIMAL(10, 2) NOT NULL,
    mp_payment_id VARCHAR(64) NULL,
    pix_qr_code TEXT NULL,
    pix_qr_code_base64 MEDIUMTEXT NULL,
    status ENUM('pendente', 'paga', 'expirada', 'cancelada') NOT NULL DEFAULT 'pendente',
    vencimento DATETIME NOT NULL,
    pago_em DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY loja_faturas_mp_payment_id_unique (mp_payment_id),
    KEY loja_faturas_loja_id_index (loja_id),
    CONSTRAINT loja_faturas_loja_id_foreign
        FOREIGN KEY (loja_id) REFERENCES lojas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- users.email e unico GLOBALMENTE (nao por loja) - cada conta
-- de acesso pertence a exatamente uma loja, e o login resolve
-- direto pra qual sem precisar de uma etapa de selecao.
CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    loja_id INT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(150) NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'usuario') NOT NULL DEFAULT 'admin',
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY users_email_unique (email),
    KEY users_loja_id_index (loja_id),
    CONSTRAINT users_loja_id_foreign
        FOREIGN KEY (loja_id) REFERENCES lojas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Recuperacao de senha ("esqueci minha senha", ver Hub\Controllers\AuthController).
CREATE TABLE IF NOT EXISTS password_resets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY password_resets_email_index (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Integracao com o Mercado Livre
-- ---------------------------------------------------------------------

-- Cada conta de vendedor do Mercado Livre conectada pela loja (via
-- OAuth - ver Hub\Controllers\ContaMlController). Uma loja pode
-- ter mais de uma conta (limite por plano, ver
-- Hub\Models\Plano::LIMITE_CONTAS_ML). access_token/refresh_token
-- ficam CRIPTOGRAFADOS (Hub\Core\Cripto) - nunca em texto puro.
-- O refresh_token do Mercado Livre e de uso unico: cada renovacao
-- devolve um novo, que substitui o anterior nesta mesma linha.
CREATE TABLE IF NOT EXISTS ml_contas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    loja_id INT UNSIGNED NOT NULL,
    ml_user_id BIGINT UNSIGNED NOT NULL,
    nickname VARCHAR(120) NOT NULL,
    email VARCHAR(190) NULL,
    site_id VARCHAR(5) NOT NULL DEFAULT 'MLB',
    permalink VARCHAR(255) NULL,
    access_token TEXT NULL,
    refresh_token TEXT NULL,
    token_expira_em DATETIME NULL,
    status ENUM('conectada', 'expirada', 'desconectada') NOT NULL DEFAULT 'conectada',
    ultimo_erro VARCHAR(255) NULL,
    sincronizacao_iniciada_em DATETIME NULL,
    ultima_sincronizacao_em DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY ml_contas_loja_ml_user_unique (loja_id, ml_user_id),
    KEY ml_contas_loja_id_index (loja_id),
    CONSTRAINT ml_contas_loja_id_foreign
        FOREIGN KEY (loja_id) REFERENCES lojas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Copia local de cada anuncio (item) do Mercado Livre, atualizada pela
-- sincronizacao (Hub\Core\SincronizadorAnuncios). O Mercado Livre
-- continua sendo a fonte da verdade: toda edicao feita no painel vai
-- primeiro pra API e so depois atualiza esta linha.
-- status segue os valores do proprio Mercado Livre: active, paused,
-- closed, under_review, inactive.
CREATE TABLE IF NOT EXISTS anuncios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    loja_id INT UNSIGNED NOT NULL,
    ml_conta_id INT UNSIGNED NOT NULL,
    ml_item_id VARCHAR(30) NOT NULL,
    titulo VARCHAR(255) NOT NULL,
    preco DECIMAL(12, 2) NOT NULL DEFAULT 0,
    moeda VARCHAR(5) NOT NULL DEFAULT 'BRL',
    estoque INT NOT NULL DEFAULT 0,
    vendidos INT NOT NULL DEFAULT 0,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    sub_status VARCHAR(120) NULL,
    tipo_anuncio VARCHAR(30) NULL,
    condicao VARCHAR(20) NULL,
    categoria_id VARCHAR(30) NULL,
    sku VARCHAR(120) NULL,
    permalink VARCHAR(255) NULL,
    thumbnail VARCHAR(255) NULL,
    frete_gratis TINYINT(1) NOT NULL DEFAULT 0,
    logistica VARCHAR(30) NULL,
    catalogo TINYINT(1) NOT NULL DEFAULT 0,
    qtd_variacoes INT NOT NULL DEFAULT 0,
    ml_criado_em DATETIME NULL,
    ml_atualizado_em DATETIME NULL,
    sincronizado_em DATETIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY anuncios_conta_item_unique (ml_conta_id, ml_item_id),
    KEY anuncios_loja_status_index (loja_id, status),
    KEY anuncios_loja_estoque_index (loja_id, estoque),
    CONSTRAINT anuncios_loja_id_foreign
        FOREIGN KEY (loja_id) REFERENCES lojas (id) ON DELETE CASCADE,
    CONSTRAINT anuncios_ml_conta_id_foreign
        FOREIGN KEY (ml_conta_id) REFERENCES ml_contas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historico das alteracoes feitas PELO PAINEL (preco, estoque, status)
-- - quem mudou, quando, de quanto pra quanto. Alteracoes feitas direto
-- no site do Mercado Livre nao aparecem aqui (so chegam na proxima
-- sincronizacao, ja com o valor novo).
CREATE TABLE IF NOT EXISTS anuncio_alteracoes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    loja_id INT UNSIGNED NOT NULL,
    anuncio_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    campo ENUM('preco', 'estoque', 'status') NOT NULL,
    valor_anterior VARCHAR(60) NULL,
    valor_novo VARCHAR(60) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY anuncio_alteracoes_anuncio_index (anuncio_id),
    KEY anuncio_alteracoes_loja_index (loja_id),
    CONSTRAINT anuncio_alteracoes_anuncio_id_foreign
        FOREIGN KEY (anuncio_id) REFERENCES anuncios (id) ON DELETE CASCADE,
    CONSTRAINT anuncio_alteracoes_loja_id_foreign
        FOREIGN KEY (loja_id) REFERENCES lojas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Concorrentes acompanhados de cada anuncio: gravados sozinhos a cada
-- comparacao; o cron cron/acompanhar_concorrentes.php atualiza o preco
-- pela API oficial. (O Hub tambem cria esta tabela sozinho no primeiro
-- uso - Hub\Models\AnuncioConcorrente::garantirTabela.)
CREATE TABLE IF NOT EXISTS anuncio_concorrentes (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
