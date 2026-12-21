<?php

declare(strict_types=1);

namespace Neo\Core;

use Neo\Models\Usuario;

/**
 * Menu lateral. Cada item declara a permissao exigida (a mesma checada
 * na rota) e a fase do projeto em que sera entregue. Itens ainda nao
 * entregues abrem uma pagina "em construcao" (sem dados ficticios).
 */
final class Menu
{
    /** @var array<string, array{titulo:string, itens:array<string, array{rotulo:string, url:string, perm:?string, icone:string, fase:int, descricao:string}>, em_desenvolvimento?:bool}> */
    public const MODULOS = [
        'comercial' => [
            'titulo' => 'Comercial',
            'itens' => [
                'dashboard' => ['rotulo' => 'Dashboard gerencial', 'url' => '/comercial/dashboard', 'perm' => 'comercial.dashboard', 'icone' => 'grafico', 'fase' => 5, 'descricao' => 'Indicadores de vendas e faturamento, evolução mensal, comparação anual e mapa por estado.'],
                'vendas' => ['rotulo' => 'Análise de vendas', 'url' => '/comercial/vendas', 'perm' => 'comercial.vendas', 'icone' => 'carrinho', 'fase' => 5, 'descricao' => 'Pedidos emitidos por período, cliente, grupo, estado, produto e vendedor.'],
                'faturamento' => ['rotulo' => 'Análise de faturamento', 'url' => '/comercial/faturamento', 'perm' => 'comercial.faturamento', 'icone' => 'nota', 'fase' => 5, 'descricao' => 'Notas fiscais faturadas e diferença entre pedidos emitidos e faturados.'],
                'metas' => ['rotulo' => 'Metas', 'url' => '/comercial/metas', 'perm' => 'comercial.metas', 'icone' => 'trofeu', 'fase' => 7, 'descricao' => 'Metas mensais em R$ de vendas e de faturamento por grupo econômico e por família de cabos, com meta × realizado.'],
                'vitrine' => ['rotulo' => 'Materiais e campanhas', 'url' => '/comercial/vitrine', 'perm' => 'marketing.vitrine', 'icone' => 'vitrine', 'fase' => 7, 'descricao' => 'Catálogos, banners, fichas e campanhas do marketing, prontos para enviar ao cliente por link rastreável.'],
                'precos' => ['rotulo' => 'Análise de preços', 'url' => '/comercial/precos', 'perm' => 'comercial.precos', 'icone' => 'balanca', 'fase' => 4, 'descricao' => 'Tabela x Venda, Tabela x Faturamento e Venda x Faturamento, com ICMS identificado e frete do cliente.'],
                'propostas' => ['rotulo' => 'Propostas', 'url' => '/comercial/propostas', 'perm' => 'comercial.propostas', 'icone' => 'proposta', 'fase' => 7, 'descricao' => 'Monte propostas com a tabela vigente: ICMS, desconto, frete, preço target, quantidade e PDF.'],
                'inteligencia' => ['rotulo' => 'Inteligência Comercial', 'url' => '/comercial/inteligencia', 'perm' => 'comercial.inteligencia', 'icone' => 'lampada', 'fase' => 6, 'descricao' => 'Resumos gerenciais calculados dos dados reais: quedas, crescimentos e alertas.'],
                'apresentacao' => ['rotulo' => 'Gerar apresentação', 'url' => '/comercial/apresentacao', 'perm' => 'comercial.apresentacao', 'icone' => 'apresentacao', 'fase' => 7, 'descricao' => 'PowerPoint para a diretoria com os assuntos e o período que você escolher: gráficos editáveis e números exatos.'],
                'clientes' => ['rotulo' => 'Clientes', 'url' => '/comercial/clientes', 'perm' => 'comercial.clientes.ver', 'icone' => 'predio', 'fase' => 2, 'descricao' => 'Cadastro de clientes pelo código UNO: CNPJ, grupo econômico, cidade, UF e percentual de frete.'],
                'grupos' => ['rotulo' => 'Grupos econômicos', 'url' => '/comercial/grupos', 'perm' => 'comercial.grupos.ver', 'icone' => 'rede', 'fase' => 2, 'descricao' => 'Grupos como Equatorial, Energisa, Neoenergia e CPFL, com as distribuidoras de cada um.'],
                'guia' => ['rotulo' => 'Guia de aplicação', 'url' => '/comercial/guia', 'perm' => 'comercial.produtos.ver', 'icone' => 'lampada', 'fase' => 7, 'descricao' => 'Digite o código ou a família e veja a ficha técnica do cabo, a construção, onde ele é aplicado e o glossário do vendedor.'],
                'concessionarias' => ['rotulo' => 'Padrões das concessionárias', 'url' => '/comercial/concessionarias', 'perm' => 'comercial.produtos.ver', 'icone' => 'predio', 'fase' => 7, 'descricao' => 'Normas e padrões de construção de cada distribuidora: PDF, revisão e cabos exigidos em cada aplicação.'],
                'produtos' => ['rotulo' => 'Produtos e famílias', 'url' => '/comercial/produtos', 'perm' => 'comercial.produtos.ver', 'icone' => 'cabo', 'fase' => 2, 'descricao' => 'Produtos pelo código UNO, unidade (MT/KG) e famílias por Seção, Subgrupo e Subgrupo 02.'],
                'tabelas' => ['rotulo' => 'Tabelas de preços', 'url' => '/comercial/tabelas', 'perm' => 'comercial.tabelas.ver', 'icone' => 'tabela', 'fase' => 3, 'descricao' => 'Tabelas mensais por alíquota (18, 12, 7, 4 e EXP), com histórico preservado por competência.'],
                'importacao' => ['rotulo' => 'Importação de dados', 'url' => '/comercial/importacao', 'perm' => 'comercial.importar', 'icone' => 'upload', 'fase' => 3, 'descricao' => 'Relatórios de Venda e de Notas do UNO, com validação, prévia e controle de duplicidade.'],
                'pendencias' => ['rotulo' => 'Central de pendências', 'url' => '/comercial/pendencias', 'perm' => 'comercial.pendencias.ver', 'icone' => 'alerta', 'fase' => 3, 'descricao' => 'ICMS não identificado, cliente ou produto não cadastrado, divergências de reimportação e outros.'],
                'historico' => ['rotulo' => 'Histórico de importações', 'url' => '/comercial/importacoes', 'perm' => 'comercial.importacoes.ver', 'icone' => 'relogio', 'fase' => 3, 'descricao' => 'Todas as importações com novos, duplicados ignorados, atualizados e pendências.'],
            ],
        ],
        'marketing' => [
            'titulo' => 'Marketing',
            'itens' => [
                'estudio' => ['rotulo' => 'Estúdio', 'url' => '/marketing/estudio', 'perm' => 'marketing.gerenciar', 'icone' => 'pincel', 'fase' => 7, 'descricao' => 'Biblioteca de materiais: publique catálogos, banners, fichas e vídeos, com versões e validade.'],
                'mkt_campanhas' => ['rotulo' => 'Campanhas', 'url' => '/marketing/campanhas', 'perm' => 'marketing.gerenciar', 'icone' => 'megafone', 'fase' => 7, 'descricao' => 'Campanhas com briefing para o comercial, prontidão do time e resultado nas vendas.'],
                'mkt_criador' => ['rotulo' => 'Criador de artes', 'url' => '/marketing/criador', 'perm' => 'marketing.gerenciar', 'icone' => 'estrela', 'fase' => 7, 'descricao' => 'Monte posts, stories e banners com a identidade NeoCable em segundos.'],
                'mkt_pedidos' => ['rotulo' => 'Pedidos do comercial', 'url' => '/marketing/pedidos', 'perm' => 'marketing.gerenciar', 'icone' => 'tarefa', 'fase' => 7, 'descricao' => 'Quadro com os materiais que o comercial pediu: novo, em produção e entregue.'],
                'mkt_tv' => ['rotulo' => 'TVs da empresa', 'url' => '/marketing/tv', 'perm' => 'marketing.tv', 'icone' => 'tv', 'fase' => 7, 'descricao' => 'Painel de controle das TVs: slides, imagens, vídeos, textos, avisos e metas, com agenda.'],
                'mkt_desempenho' => ['rotulo' => 'Desempenho', 'url' => '/marketing/desempenho', 'perm' => 'marketing.gerenciar', 'icone' => 'grafico', 'fase' => 7, 'descricao' => 'Uso dos materiais, envios a clientes, taxa de abertura e quem mais usa.'],
            ],
        ],
        'equipe' => [
            'titulo' => 'Equipe',
            'itens' => [
                'avisos' => ['rotulo' => 'Avisos', 'url' => '/equipe/avisos', 'perm' => null, 'icone' => 'sino', 'fase' => 7, 'descricao' => 'Comunicados para setores e pessoas: aparecem na tela e pedem confirmação de leitura.'],
                'arquivos' => ['rotulo' => 'Arquivos', 'url' => '/equipe/arquivos', 'perm' => null, 'icone' => 'download', 'fase' => 7, 'descricao' => 'Arquivos que o marketing liberou para o seu setor: ver e baixar.'],
                'chat' => ['rotulo' => 'Bate-papo', 'url' => '/equipe/chat', 'perm' => null, 'icone' => 'chat', 'fase' => 7, 'descricao' => 'Converse com a equipe: canal geral, equipes e conversas diretas.'],
                'tarefas' => ['rotulo' => 'Tarefas', 'url' => '/equipe/tarefas', 'perm' => null, 'icone' => 'tarefa', 'fase' => 7, 'descricao' => 'Crie e acompanhe tarefas com responsável, prazo, prioridade, arquivos e lembretes.'],
                'calendario' => ['rotulo' => 'Calendário', 'url' => '/equipe/calendario', 'perm' => null, 'icone' => 'calendario', 'fase' => 7, 'descricao' => 'Seus lembretes e os prazos das suas tarefas, mês a mês.'],
                'pessoas' => ['rotulo' => 'Pessoas', 'url' => '/equipe/pessoas', 'perm' => null, 'icone' => 'usuarios', 'fase' => 7, 'descricao' => 'Quem é quem: foto, setor, cargo, ramal e quem está online.'],
            ],
        ],
        'logistica' => [
            'titulo' => 'Logística',
            'em_desenvolvimento' => true,
            'itens' => [
                'logistica' => ['rotulo' => 'Logística', 'url' => '/logistica', 'perm' => null, 'icone' => 'caminhao', 'fase' => 0, 'descricao' => 'Módulo previsto para depois do Comercial.'],
            ],
        ],
    ];

    /** Fase entregue: itens com fase ate esta ja funcionam (sem selo "Fase N"). */
    public const FASE_ATUAL = 7;

    public static function entregue(array $item): bool
    {
        return $item['fase'] <= self::FASE_ATUAL;
    }

    /** Item do menu pela chave. @return array{rotulo:string, url:string, perm:?string, icone:string, fase:int, descricao:string}|null */
    public static function item(string $chave): ?array
    {
        foreach (self::MODULOS as $modulo) {
            if (isset($modulo['itens'][$chave])) {
                return $modulo['itens'][$chave];
            }
        }

        return null;
    }

    /** Modulos com apenas os itens que o usuario pode abrir. */
    public static function doUsuario(Usuario $usuario): array
    {
        $saida = [];

        foreach (self::MODULOS as $chave => $modulo) {
            $itens = array_filter($modulo['itens'], static fn (array $i) => $i['perm'] === null || $usuario->pode($i['perm']));

            // Logistica aparece desde o inicio (marcada "em desenvolvimento").
            if ($itens !== [] || !empty($modulo['em_desenvolvimento'])) {
                $saida[$chave] = ['itens' => $itens] + $modulo;
            }
        }

        return $saida;
    }
}
