-- Tutorial do sistema com o Neozin: abre sozinho no primeiro acesso de
-- cada usuario; depois so quando o usuario pedir.
ALTER TABLE usuarios
    ADD COLUMN tutorial_visto_em DATETIME NULL AFTER ultimo_acesso_em;
