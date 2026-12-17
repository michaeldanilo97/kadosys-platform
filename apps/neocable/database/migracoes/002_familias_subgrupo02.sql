-- Regra de familia definida pela Neocable (Fase 3):
--   familia = SUBGRUPO 02;
--   quando o SUBGRUPO e NU, familia = NU + SECAO (CA, CAA, CAL, ACAR...).
-- Na tabela familias: secao = '' para as familias que nao sao NU.
-- A SECAO (bitola) continua guardada no proprio produto.

ALTER TABLE produtos
    ADD secao VARCHAR(60) NULL AFTER tabela_preco_grupo;

UPDATE produtos p JOIN familias f ON f.id = p.familia_id
SET p.secao = f.secao;

INSERT IGNORE INTO familias (secao, subgrupo, subgrupo_02)
SELECT DISTINCT CASE WHEN UPPER(subgrupo) = 'NU' THEN secao ELSE '' END, subgrupo, subgrupo_02
FROM familias;

UPDATE produtos p
JOIN familias f ON f.id = p.familia_id
JOIN familias n ON n.subgrupo = f.subgrupo AND n.subgrupo_02 = f.subgrupo_02
    AND n.secao = CASE WHEN UPPER(f.subgrupo) = 'NU' THEN f.secao ELSE '' END
SET p.familia_id = n.id
WHERE n.id <> f.id;

-- Foto enviada para uma familia antiga passa para a familia nova (se a
-- nova ainda nao tiver foto propria).
UPDATE IGNORE familia_fotos ff
JOIN familias f ON ff.nivel = 'familia' AND ff.chave = f.id
JOIN familias n ON n.subgrupo = f.subgrupo AND n.subgrupo_02 = f.subgrupo_02 AND n.secao = ''
SET ff.chave = n.id
WHERE UPPER(f.subgrupo) <> 'NU' AND f.secao <> '';

DELETE ff FROM familia_fotos ff
JOIN familias f ON ff.nivel = 'familia' AND ff.chave = f.id
WHERE UPPER(f.subgrupo) <> 'NU' AND f.secao <> '';

DELETE FROM familias
WHERE UPPER(subgrupo) <> 'NU' AND secao <> ''
