-- =====================================================================
-- NeoCable Intelligence - estrutura do banco (kadosys1_neo)
-- =====================================================================
-- Banco PROPRIO da Neocable, separado das demais aplicacoes Kadosys.
-- Pode ser executado mais de uma vez (CREATE TABLE IF NOT EXISTS).
-- A tela /instalacao executa este arquivo e cria o primeiro gestor.
--
-- FASE 1 (implementada): usuarios, permissoes, recuperacao de senha,
-- tentativas de login e log de operacoes.
--
-- FASE 2 (implementada): clientes, grupos economicos, produtos e
-- familias, com historico de grupo e de frete do cliente.
--
-- Mudancas em banco ja instalado: database/migracoes/*.sql, aplicadas
-- sozinhas (Neo\Core\Migrador). Este arquivo tem sempre o esquema final.
--
-- FASE 3 (implementada): importacao de pedidos, notas e tabelas de
-- precos, duplicidade, historico de importacoes e pendencias.
--
-- FASE 4 (estrutura preparada): regras comerciais ainda nao
-- confirmadas nao foram assumidas; colunas que dependem delas sao
-- opcionais (NULL) e estao comentadas.
-- =====================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- FASE 1 - Acesso
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    login VARCHAR(60) NOT NULL,
    email VARCHAR(190) NOT NULL,
    setor VARCHAR(40) NULL,
    cargo VARCHAR(80) NULL,
    telefone VARCHAR(30) NULL,
    foto_arquivo VARCHAR(80) NULL,
    ramal VARCHAR(20) NULL,
    sobre VARCHAR(500) NULL,
    email_lembretes TINYINT(1) NOT NULL DEFAULT 1,
    senha_hash VARCHAR(255) NOT NULL,
    perfil ENUM('gestor', 'usuario') NOT NULL DEFAULT 'usuario',
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    ultimo_acesso_em DATETIME NULL,
    tutorial_visto_em DATETIME NULL,
    visto_em DATETIME NULL,
    criado_por INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY usuarios_login_unique (login),
    UNIQUE KEY usuarios_email_unique (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Permissoes liberadas para cada USUARIO (o gestor tem todas). As chaves
-- validas estao em Neo\Core\Permissoes::CATALOGO.
CREATE TABLE IF NOT EXISTS usuario_permissoes (
    usuario_id INT UNSIGNED NOT NULL,
    permissao VARCHAR(60) NOT NULL,
    concedida_por INT UNSIGNED NULL,
    concedida_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (usuario_id, permissao),
    CONSTRAINT usuario_permissoes_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recuperacoes_senha (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expira_em DATETIME NOT NULL,
    usado_em DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY recuperacoes_senha_token_unique (token_hash),
    CONSTRAINT recuperacoes_senha_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Protecao contra tentativa de senha (bloqueio temporario). A chave e
-- 'u:<id>' quando o usuario existe (usuario e e-mail contam juntos) ou
-- o texto digitado quando nao existe.
CREATE TABLE IF NOT EXISTS tentativas_login (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    chave VARCHAR(190) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    sucesso TINYINT(1) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY tentativas_login_chave_index (chave, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rastreabilidade: quem fez o que e quando (login, usuarios,
-- permissoes, acessos negados; nas proximas fases: importacoes,
-- cadastros e tratamento de pendencias).
CREATE TABLE IF NOT EXISTS log_operacoes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NULL,
    acao VARCHAR(60) NOT NULL,
    alvo VARCHAR(120) NULL,
    detalhes JSON NULL,
    ip VARCHAR(45) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY log_operacoes_usuario_index (usuario_id, created_at),
    KEY log_operacoes_acao_index (acao, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- FASE 2 - Cadastros
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS grupos_economicos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY grupos_economicos_nome_unique (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cliente identificado pelo Codigo UNO. Clientes vindos de uma
-- importacao entram como cadastro_status = 'provisorio' (sem grupo,
-- CNPJ ou frete atribuidos automaticamente) e geram pendencia para o
-- gestor completar.
CREATE TABLE IF NOT EXISTS clientes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo_uno VARCHAR(30) NOT NULL,
    cnpj CHAR(14) NULL,
    razao_social VARCHAR(190) NOT NULL,
    nome_fantasia VARCHAR(190) NULL,
    cep CHAR(8) NULL,
    logradouro VARCHAR(190) NULL,
    numero VARCHAR(20) NULL,
    complemento VARCHAR(120) NULL,
    bairro VARCHAR(120) NULL,
    grupo_economico_id INT UNSIGNED NULL,
    cidade VARCHAR(120) NULL,
    uf CHAR(2) NULL,
    -- % de frete do cliente (ex.: 5.0000 = 5%). NULL = nao informado.
    -- Fase 4: entra na referencia de preco so quando o pedido e CIF.
    percentual_frete DECIMAL(7,4) NULL,
    aliquota_contingencia DECIMAL(5,2) NULL,
    cadastro_status ENUM('provisorio', 'completo') NOT NULL DEFAULT 'provisorio',
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY clientes_codigo_uno_unique (codigo_uno),
    KEY clientes_grupo_index (grupo_economico_id),
    CONSTRAINT clientes_grupo_fk FOREIGN KEY (grupo_economico_id) REFERENCES grupos_economicos (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historico de associacao cliente x grupo: trocar o grupo nao muda
-- o grupo da epoca dos documentos antigos.
CREATE TABLE IF NOT EXISTS cliente_grupo_historico (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cliente_id INT UNSIGNED NOT NULL,
    grupo_economico_id INT UNSIGNED NULL,
    vigente_desde DATETIME NOT NULL,
    vigente_ate DATETIME NULL,
    alterado_por INT UNSIGNED NULL,
    KEY cliente_grupo_historico_cliente_index (cliente_id, vigente_desde),
    CONSTRAINT cliente_grupo_historico_cliente_fk FOREIGN KEY (cliente_id) REFERENCES clientes (id) ON DELETE CASCADE,
    CONSTRAINT cliente_grupo_historico_grupo_fk FOREIGN KEY (grupo_economico_id) REFERENCES grupos_economicos (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- Familia (regra da Neocable): SUBGRUPO 02; quando o SUBGRUPO e NU,
-- SUBGRUPO 02 + SECAO (NU CA, NU CAA...). secao = '' nas demais.
-- A SECAO (bitola) de cada produto fica em produtos.secao.
-- A foto e enviada pela Neocable (imagem propria).
CREATE TABLE IF NOT EXISTS familias (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    secao VARCHAR(60) NOT NULL,
    subgrupo VARCHAR(120) NOT NULL,
    subgrupo_02 VARCHAR(120) NOT NULL,
    nome_exibicao VARCHAR(160) NULL,
    foto_arquivo VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY familias_unique (secao, subgrupo, subgrupo_02)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Produto identificado pelo Codigo UNO. A unidade (MT ou KG) vem da
-- tabela de produtos e e usada para validar a quantidade dos relatorios.
CREATE TABLE IF NOT EXISTS produtos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo_uno VARCHAR(40) NOT NULL,
    descricao_tecnica VARCHAR(500) NULL,
    descricao_comercial VARCHAR(500) NULL,
    unidade ENUM('MT', 'KG') NULL,
    tabela_preco_grupo VARCHAR(160) NULL,
    secao VARCHAR(60) NULL,
    familia_id INT UNSIGNED NULL,
    cadastro_status ENUM('provisorio', 'completo') NOT NULL DEFAULT 'provisorio',
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY produtos_codigo_uno_unique (codigo_uno),
    KEY produtos_familia_index (familia_id),
    CONSTRAINT produtos_familia_fk FOREIGN KEY (familia_id) REFERENCES familias (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- FASE 3 - Importacoes
-- ---------------------------------------------------------------------

-- Cada envio de arquivo. arquivo_hash (SHA-256 do arquivo) identifica
-- reenvio do mesmo arquivo; nao e UNIQUE de proposito: reimportar e
-- permitido e mostra o que foi ignorado como duplicado.
CREATE TABLE IF NOT EXISTS importacoes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo ENUM('vendas', 'notas', 'tabela_precos', 'cadastro_produtos') NOT NULL,
    arquivo_nome VARCHAR(255) NOT NULL,
    arquivo_hash CHAR(64) NOT NULL,
    status ENUM('analisando', 'aguardando_confirmacao', 'gravando', 'concluida', 'cancelada', 'erro') NOT NULL DEFAULT 'analisando',
    linhas_analisadas INT UNSIGNED NOT NULL DEFAULT 0,
    novos INT UNSIGNED NOT NULL DEFAULT 0,
    duplicados_ignorados INT UNSIGNED NOT NULL DEFAULT 0,
    atualizados INT UNSIGNED NOT NULL DEFAULT 0,
    com_pendencia INT UNSIGNED NOT NULL DEFAULT 0,
    erros INT UNSIGNED NOT NULL DEFAULT 0,
    resumo JSON NULL,
    usuario_id INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    concluida_em DATETIME NULL,
    KEY importacoes_hash_index (arquivo_hash),
    KEY importacoes_tipo_index (tipo, created_at),
    CONSTRAINT importacoes_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Situacoes de pedido e NOPs que contam nos indicadores: configuraveis
-- pelo gestor. Nada entra por padrao (conta = 0 ate o gestor marcar).
CREATE TABLE IF NOT EXISTS regras_indicadores (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo ENUM('situacao_pedido', 'nop') NOT NULL,
    valor VARCHAR(60) NOT NULL,
    conta_nos_indicadores TINYINT(1) NOT NULL DEFAULT 0,
    descricao VARCHAR(190) NULL,
    atualizado_por INT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY regras_indicadores_unique (tipo, valor)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pedido (Relatorio de Venda), identificado pelo Cod Pedido do UNO.
-- Cabecalho repetido em todas as linhas do relatorio: cliente, datas,
-- situacao, vendedor, frete e condicao de pagamento.
-- Nao guardamos nome/e-mail do contato do comprador nem a coluna
-- Revenda (dados pessoais que os indicadores nao usam).
CREATE TABLE IF NOT EXISTS pedidos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo_uno VARCHAR(30) NOT NULL,
    cliente_id INT UNSIGNED NOT NULL,
    -- grupo do cliente no momento da importacao (historico preservado)
    grupo_economico_id INT UNSIGNED NULL,
    uf_cliente CHAR(2) NULL,
    pedido_comprador VARCHAR(60) NULL,
    vendedor VARCHAR(120) NULL,
    situacao VARCHAR(60) NULL,
    tipo_frete VARCHAR(30) NULL,
    condicao_pagamento VARCHAR(60) NULL,
    transportadora VARCHAR(190) NULL,
    data_abertura DATETIME NULL,
    data_comprometida DATETIME NULL,
    importacao_id INT UNSIGNED NULL,
    atualizado_por_importacao_id INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY pedidos_codigo_uno_unique (codigo_uno),
    KEY pedidos_cliente_index (cliente_id, data_abertura),
    KEY pedidos_abertura_index (data_abertura),
    CONSTRAINT pedidos_cliente_fk FOREIGN KEY (cliente_id) REFERENCES clientes (id),
    CONSTRAINT pedidos_grupo_fk FOREIGN KEY (grupo_economico_id) REFERENCES grupos_economicos (id) ON DELETE SET NULL,
    CONSTRAINT pedidos_importacao_fk FOREIGN KEY (importacao_id) REFERENCES importacoes (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Linha do pedido. O relatorio nao traz numero do item e o mesmo
-- produto aparece varias vezes no mesmo pedido (1.007 casos no arquivo
-- analisado). Identificacao SEM depender da ordem do arquivo:
--   assinatura = SHA-256 dos campos normalizados da linha;
--   ocorrencia = 1, 2, ... para linhas com a mesma assinatura no
--                mesmo pedido (linhas 100% iguais).
-- Na reimportacao, o conjunto de assinaturas do pedido no arquivo e
-- comparado com o do banco: igual = ignorado; diferente = divergencia
-- apresentada para revisao (nada e sobrescrito sem confirmacao).
-- aliquota_icms: identificada na importacao pela regra exata
--   arredondar(total_sem_ipi x aliquota / 100, 2) = valor_icms,
--   com aliquota em 0, 4, 7, 12 ou 18 e UMA unica aliquota batendo;
--   senao 'nao_identificada' + pendencia (sem aproximacao).
CREATE TABLE IF NOT EXISTS pedido_itens (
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

-- Nota fiscal. Chave documental: estabelecimento emissor + serie +
-- numero. O relatorio atual nao traz CNPJ emissor nem serie: ficam
-- vazios ('' = nao informado), sem inventar valor, e a chave ja esta
-- pronta para quando vierem.
CREATE TABLE IF NOT EXISTS notas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    emitente_cnpj VARCHAR(14) NOT NULL DEFAULT '',
    serie VARCHAR(5) NOT NULL DEFAULT '',
    numero VARCHAR(20) NOT NULL,
    pedido_codigo_uno VARCHAR(30) NULL,
    pedido_id INT UNSIGNED NULL,
    cliente_id INT UNSIGNED NOT NULL,
    grupo_economico_id INT UNSIGNED NULL,
    nop VARCHAR(60) NULL,
    tabela_precos_informada VARCHAR(60) NULL,
    vendedor VARCHAR(190) NULL,
    cidade VARCHAR(120) NULL,
    uf CHAR(2) NULL,
    data_abertura DATE NULL,
    data_faturamento DATE NULL,
    transportadora VARCHAR(190) NULL,
    importacao_id INT UNSIGNED NULL,
    atualizado_por_importacao_id INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY notas_chave_documental_unique (emitente_cnpj, serie, numero),
    KEY notas_pedido_index (pedido_id),
    KEY notas_cliente_index (cliente_id, data_faturamento),
    KEY notas_faturamento_index (data_faturamento),
    CONSTRAINT notas_pedido_fk FOREIGN KEY (pedido_id) REFERENCES pedidos (id) ON DELETE SET NULL,
    CONSTRAINT notas_cliente_fk FOREIGN KEY (cliente_id) REFERENCES clientes (id),
    CONSTRAINT notas_grupo_fk FOREIGN KEY (grupo_economico_id) REFERENCES grupos_economicos (id) ON DELETE SET NULL,
    CONSTRAINT notas_importacao_fk FOREIGN KEY (importacao_id) REFERENCES importacoes (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Linha da nota: mesma estrategia de assinatura + ocorrencia.
-- No relatorio analisado: "Preco Venda" = preco unitario (preco_unitario);
-- "Preco Sem(IPI)" = qtd x preco unitario, total da linha sem IPI
-- (total_sem_ipi); "VL Total da NF" e gravado a parte (valor_total_nf):
-- em 59 de 112 linhas ele e maior que o total sem IPI (aparentemente com
-- IPI): nao e usado nas comparacoes, que sao sempre sem IPI.
-- aliquota_*: herdada do item do pedido e conferida com a coluna
-- "Tabela de Precos" da nota (Fase 4; origem em aliquota_origem).
-- produto_id fica NULL se o codigo nao estiver cadastrado (pendencia);
-- e ligado sozinho quando o produto for cadastrado.
CREATE TABLE IF NOT EXISTS nota_itens (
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

-- Tabela de precos mensal: cada importacao vira uma versao preservada
-- (competencia + data de importacao). Vigencia (Fase 4): pedidos e notas
-- usam a tabela da competencia do mes de abertura do pedido (a ultima
-- versao importada dessa competencia). vigencia_inicio nao e usado.
CREATE TABLE IF NOT EXISTS tabelas_preco (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    competencia CHAR(7) NOT NULL,
    vigencia_inicio DATE NULL,
    importacao_id INT UNSIGNED NULL,
    observacao VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY tabelas_preco_competencia_index (competencia),
    CONSTRAINT tabelas_preco_importacao_fk FOREIGN KEY (importacao_id) REFERENCES importacoes (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Um preco por produto e coluna. coluna: '18', '12', '7', '4' ou 'EXP'
-- (EXP: cliente de UF EX com ICMS 0%). Preco 0 ou vazio na
-- planilha = sem preco: nao e gravado. preco_original guarda o valor
-- exatamente como veio no arquivo (preco tem 20 casas: sem arredondar).
CREATE TABLE IF NOT EXISTS tabela_preco_itens (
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

-- Historico de alteracoes de registros (antes x depois de cada campo),
-- inclusive atualizacoes controladas vindas de reimportacao.
CREATE TABLE IF NOT EXISTS alteracoes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    entidade VARCHAR(40) NOT NULL,
    entidade_id INT UNSIGNED NOT NULL,
    campo VARCHAR(60) NOT NULL,
    valor_anterior TEXT NULL,
    valor_novo TEXT NULL,
    origem ENUM('manual', 'importacao') NOT NULL,
    importacao_id INT UNSIGNED NULL,
    usuario_id INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY alteracoes_entidade_index (entidade, entidade_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Central de Pendencias.
CREATE TABLE IF NOT EXISTS pendencias (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo ENUM(
        'icms_nao_identificado', 'produto_nao_localizado', 'cliente_nao_cadastrado',
        'grupo_nao_associado', 'dados_inconsistentes', 'documento_sem_identificacao',
        'preco_referencia_ausente', 'erro_leitura', 'unidade_incompativel', 'divergencia_reimportacao'
    ) NOT NULL,
    -- identifica a ocorrencia (ex.: 'cliente:4761'): a mesma pendencia
    -- nao e criada de novo a cada reimportacao.
    chave VARCHAR(190) NULL,
    status ENUM('pendente', 'em_analise', 'resolvido', 'descartado') NOT NULL DEFAULT 'pendente',
    documento VARCHAR(60) NULL,
    cliente_id INT UNSIGNED NULL,
    produto_id INT UNSIGNED NULL,
    produto_codigo VARCHAR(40) NULL,
    valor DECIMAL(15,2) NULL,
    descricao TEXT NOT NULL,
    dados JSON NULL,
    importacao_id INT UNSIGNED NULL,
    responsavel_id INT UNSIGNED NULL,
    justificativa TEXT NULL,
    resolvido_em DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY pendencias_chave_unique (tipo, chave),
    KEY pendencias_status_index (status, tipo),
    KEY pendencias_importacao_index (importacao_id),
    CONSTRAINT pendencias_cliente_fk FOREIGN KEY (cliente_id) REFERENCES clientes (id) ON DELETE SET NULL,
    CONSTRAINT pendencias_produto_fk FOREIGN KEY (produto_id) REFERENCES produtos (id) ON DELETE SET NULL,
    CONSTRAINT pendencias_importacao_fk FOREIGN KEY (importacao_id) REFERENCES importacoes (id) ON DELETE SET NULL,
    CONSTRAINT pendencias_responsavel_fk FOREIGN KEY (responsavel_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Configuracoes do gestor (Fase 6: criterios da Inteligencia Comercial).
-- Sem linha = vale o padrao definido no codigo (Inteligencia::CONFIG).
CREATE TABLE IF NOT EXISTS configuracoes (
    chave VARCHAR(60) NOT NULL PRIMARY KEY,
    valor VARCHAR(190) NOT NULL,
    atualizado_por INT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT configuracoes_usuario_fk FOREIGN KEY (atualizado_por) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
    email_em DATETIME NULL,
    prazo_avisado TINYINT(1) NOT NULL DEFAULT 0,
    prazo_email_em DATETIME NULL,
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
    email_em DATETIME NULL,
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
    para_comercial TINYINT(1) NOT NULL DEFAULT 1,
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

-- Setores, avisos e TVs (012).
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
    visual TEXT NULL,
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

CREATE TABLE IF NOT EXISTS mkt_material_setores (
    material_id INT UNSIGNED NOT NULL,
    setor VARCHAR(40) NOT NULL,
    PRIMARY KEY (material_id, setor),
    KEY mkt_material_setores_setor_index (setor),
    CONSTRAINT mkt_material_setores_material_fk FOREIGN KEY (material_id) REFERENCES mkt_materiais (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Guia de aplicacao dos cabos (Ajuste 254)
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

-- Padroes das concessionarias (Ajuste 255)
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
