# Testes automatizados - NeoCable Intelligence

Fase 7: testes das regras de importação, cálculo e acesso, com dados
fictícios montados pelos próprios testes. Nenhum relatório real fica no
repositório.

## Como rodar

Precisa de PHP 8.3 em linha de comando e de um banco MySQL/MariaDB **só de
testes**. O nome do banco tem de terminar em `_teste`, porque ele é apagado e
recriado a cada execução. Nunca use o banco de produção: o executor
recusa qualquer outro nome.

```bash
NEO_TESTE_DB=kadosys1_neo_teste NEO_TESTE_USUARIO=usuario NEO_TESTE_SENHA=senha php tests/rodar.php
```

- `NEO_TESTE_HOST` (padrão `127.0.0.1`) e `NEO_TESTE_PORTA` (padrão `3306`)
  são opcionais.
- Para rodar só uma parte, passe um trecho do nome: `php tests/rodar.php ICMS`.
- A saída lista `OK` ou `FALHA` por teste e termina com o total. O código de
  saída é 0 só quando tudo passa.

## O que é verificado (critérios de aceitação do projeto)

| Critério | Testes |
|---|---|
| Importar os relatórios do UNO; estrutura errada recusada | `01_importacao`: coluna ausente, relatório trocado, número inválido |
| Segunda importação sem duplicidade | `01_importacao`: mesmo arquivo, linhas em outra ordem, unicidade no banco, importações simultâneas |
| Pedidos e notas com vários itens | `01_importacao`: pedido com 3 linhas (inclusive linha repetida), nota com 2 itens ligada ao pedido |
| Atualização de pedidos | `02_atualizacao_icms`: divergência sem confirmação vira pendência; com confirmação atualiza o mesmo pedido e guarda o histórico |
| ICMS identificado e coluna correta | `02_atualizacao_icms` e `04_precos`: 18/12/7/4/0%, arredondamento, casos ambíguos, EX = coluna EXP |
| Dados não identificados geram alertas | ICMS, cliente, produto, competência sem tabela, tabela da nota divergente → Central de Pendências |
| Clientes e grupos econômicos | `03_cadastros`: cliente sem cadastro, sem grupo, grupo vigente na data |
| Frete na referência | `04_precos`: CIF com o % do cliente, FOB sem frete |
| Histórico das tabelas preservado | `04_precos`: competências separadas, última versão da competência, reimportação recusada |
| Dashboards consistentes | `05_bi_inteligencia`: regras dos indicadores, totais, MT e KG separados, região, períodos |
| Cliente e grupo; comparação entre períodos | `05_bi_inteligencia`: comparativo de consumo, quedas e crescimentos |
| Resumos baseados só nos dados | `05_bi_inteligencia`: números exatos e textos sem causas |
| Permissões | `06_permissoes_isolamento`: toda rota interna exige login e permissão; edição não fica liberada só com "ver"; telas exclusivas do gestor |
| Isolamento | `06_permissoes_isolamento`: banco, sessão e código separados das outras aplicações |
| Propostas | `07_propostas`: tabela vigente, preço final com desconto e frete compostos (4 casas) e total (2 casas), edição na mesma tabela, validações, cada usuário vê só as suas |
| Planilha Excel | `08_planilha_excel`: arquivo com abas FATURAMENTO e RELATÓRIO DE VENDAS, números e datas gravados como número no Excel (valor exato, sem arredondar), cabeçalhos "Nome do Cliente." e "Preço Sem IPI", NOP em texto |
| Notícias do segmento | `09_noticias`: leitura do RSS (manchete, fonte, link, data), links não http ignorados, entidade externa não é lida |
| Resumo semanal | `10_resumo_semanal`: semana fechada (seg-dom), vendas x semana anterior, quedas por família na mesma unidade, propostas da semana e em vigor, destinatários, cron desligado e sem repetir a semana |
| Assistente Neozin | `11_assistente`: períodos em português (com erros de digitação), maior cliente e cabo mais vendido com valores exatos, continuação de pergunta, maior desconto nas duas leituras (% do pedido e venda x tabela vigente), permissões respeitadas, pergunta fora do assunto sem resposta inventada |
| Gerar apresentação | `12_apresentacao`: PowerPoint válido (todos os XML abrem), capa, pauta, assuntos e encerramento, gráficos nativos, números exatos (totais, variação anual, participação, venda x tabela), nomes de período, só as seções e bases que o usuário pode ver |
| Metas | `13_metas`: meta × realizado exato por família e por grupo econômico (no mês e acumulado no ano), % / falta / diferença em DECIMAL, vendido sem meta, validação, remoção com campo vazio, cópia sem sobrescrever |
| Equipe | `14_equipe`: quem vê e quem altera tarefas, lembrete do responsável, avisos uma vez só, conversa direta privada, não lidas, menções (só para quem vê a conversa), reações, recibo de leitura, #referências bloqueadas sem permissão, datas do /lembrar |
| Marketing | `15_marketing`: vitrine só com publicado e dentro da validade, nova versão no mesmo link, material interno não sai, robôs não contam abertura, aviso ao vendedor uma vez, pedidos avisam quem pediu, resultado da campanha exato contra o período anterior, prontidão do time, #material bloqueado sem permissão, vídeo só YouTube/Vimeo privado |
| Setores, avisos, e-mails e arquivos | `16_setores_avisos`: o setor limita o que vale mesmo marcado no usuário (também nas consultas), avisos chegam ao setor e às pessoas escolhidas e nunca ao autor, e-mails de aviso/tarefa/prazo/lembrete saem uma vez e respeitam o perfil, alerta de prazo uma vez, arquivos liberados por setor (vitrine só se marcado para o comercial, sem setor não vê nada) |
| TVs | `17_tv`: agenda do slide (período, dias, horário que cruza a meia-noite, TVs), link secreto e conexão por código de uso único, indicador de metas exato e só de quem pode ver, avisos marcados para a TV, visual do slide (fundo, logo, texto, transição, vídeo) só com valores conhecidos e identidade das TVs (logo da empresa, “Aviso de” opcional) |
| Guia de aplicação | `18_guia`: sugestão pela família sem chutar o que não reconhece (multiplexado grosso → rede secundária), vínculo só depois de salvo e só com categoria válida, busca por código e família, categorias apontam para linhas e cenas que existem, cada passo das cenas aponta para peças que existem no desenho, quiz com uma resposta certa |
| Catálogo técnico e concessionárias | `19_catalogo_concessionarias`: JSON do catálogo íntegro (um valor por coluna), identificação da linha só quando a descrição informa a construção, casamento exato com a tabela (sem aproximar seção, PE não usa tabela de XLPE, seção repetida avisa), ficha do produto; cadastro de concessionárias (UFs válidas, link, nome único, só ativas para o comercial), padrões (data, linhas do catálogo, troca e remoção do PDF, busca por linha e categoria) |

## Conferência com os arquivos reais

Os relatórios reais não entram no Git. Para conferir os cálculos com eles,
importe-os num banco de testes e compare o resultado com um recálculo feito
fora do sistema: quantidade de pedidos e itens, totais, alíquota de cada
item, totais do BI e cada comparação de preço.
