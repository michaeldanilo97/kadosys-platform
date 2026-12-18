-- NOP da nota pode vir como texto no relatorio (ex. "6.101 S IPI"):
-- guardada exatamente como veio, do mesmo tamanho que regras_indicadores.valor.
-- O gestor decide em Regras dos indicadores se cada NOP conta.
ALTER TABLE notas MODIFY nop VARCHAR(60) NULL;
