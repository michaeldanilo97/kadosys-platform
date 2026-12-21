-- TVs: visual de cada slide (fundo, cor do texto, logo, transicao, video em repeticao).
-- JSON normalizado por Tv::visual(); sem valor = visual padrao.
-- A identidade das TVs (logo da empresa e visual dos avisos) fica em configuracoes.
ALTER TABLE tv_slides
    ADD visual TEXT NULL AFTER config;
