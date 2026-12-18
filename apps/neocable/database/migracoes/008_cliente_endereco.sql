-- Endereco do cliente, preenchido pela consulta do CNPJ (dados publicos da
-- Receita Federal via BrasilAPI) ou digitado. Socios, telefone e e-mail
-- da consulta nao sao gravados.
ALTER TABLE clientes
    ADD COLUMN cep CHAR(8) NULL AFTER nome_fantasia,
    ADD COLUMN logradouro VARCHAR(190) NULL AFTER cep,
    ADD COLUMN numero VARCHAR(20) NULL AFTER logradouro,
    ADD COLUMN complemento VARCHAR(120) NULL AFTER numero,
    ADD COLUMN bairro VARCHAR(120) NULL AFTER complemento;
