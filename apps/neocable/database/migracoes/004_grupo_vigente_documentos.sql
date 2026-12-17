-- Fase 5: grupo economico de cada pedido e nota = grupo do cliente vigente
-- na data do documento (abertura do pedido / faturamento da nota), pelo
-- historico. Antes da primeira ligacao a um grupo vale o primeiro grupo.
-- So dados: nao muda a estrutura. Mesma regra de Cliente::grupoDosDocumentos.

UPDATE pedidos d SET d.grupo_economico_id = CASE
    WHEN EXISTS (SELECT 1 FROM cliente_grupo_historico h WHERE h.cliente_id = d.cliente_id AND h.vigente_desde <= d.data_abertura AND h.grupo_economico_id IS NOT NULL)
        THEN (SELECT h.grupo_economico_id FROM cliente_grupo_historico h WHERE h.cliente_id = d.cliente_id AND h.vigente_desde <= d.data_abertura
              ORDER BY h.vigente_desde DESC, h.id DESC LIMIT 1)
    ELSE COALESCE(
        (SELECT h.grupo_economico_id FROM cliente_grupo_historico h WHERE h.cliente_id = d.cliente_id AND h.grupo_economico_id IS NOT NULL
         ORDER BY h.vigente_desde, h.id LIMIT 1),
        (SELECT c.grupo_economico_id FROM clientes c WHERE c.id = d.cliente_id))
    END;

UPDATE notas d SET d.grupo_economico_id = CASE
    WHEN EXISTS (SELECT 1 FROM cliente_grupo_historico h WHERE h.cliente_id = d.cliente_id AND h.vigente_desde <= d.data_faturamento AND h.grupo_economico_id IS NOT NULL)
        THEN (SELECT h.grupo_economico_id FROM cliente_grupo_historico h WHERE h.cliente_id = d.cliente_id AND h.vigente_desde <= d.data_faturamento
              ORDER BY h.vigente_desde DESC, h.id DESC LIMIT 1)
    ELSE COALESCE(
        (SELECT h.grupo_economico_id FROM cliente_grupo_historico h WHERE h.cliente_id = d.cliente_id AND h.grupo_economico_id IS NOT NULL
         ORDER BY h.vigente_desde, h.id LIMIT 1),
        (SELECT c.grupo_economico_id FROM clientes c WHERE c.id = d.cliente_id))
    END;
