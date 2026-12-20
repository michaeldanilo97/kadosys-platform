<?php

declare(strict_types=1);

namespace Neo\Core;

/**
 * Catalogo das permissoes que o gestor pode liberar para cada usuario.
 *
 * O GESTOR tem todas, sempre. O USUARIO tem so as marcadas para ele
 * (tabela usuario_permissoes). A checagem e feita no backend em cada
 * rota (Router -> PermissaoMiddleware) e o menu so mostra o que o
 * usuario pode abrir - esconder o botao nao e a protecao.
 *
 * O setor do usuario limita o que vale (ver Setores).
 *
 * Gerenciar usuarios, permissoes e configuracoes e exclusivo do gestor
 * (nao aparece aqui para ser liberado).
 */
final class Permissoes
{
    /** @var array<string, array<string, string>> grupo => [chave => descricao] */
    public const CATALOGO = [
        'Comercial - consulta' => [
            'comercial.dashboard' => 'Ver o dashboard gerencial',
            'comercial.vendas' => 'Ver a análise de vendas (pedidos)',
            'comercial.faturamento' => 'Ver a análise de faturamento (notas)',
            'comercial.clientes.ver' => 'Consultar clientes',
            'comercial.grupos.ver' => 'Consultar grupos econômicos',
            'comercial.produtos.ver' => 'Consultar produtos e famílias',
            'comercial.tabelas.ver' => 'Consultar tabelas de preços',
            'comercial.precos' => 'Ver a análise comercial de preços',
            'comercial.inteligencia' => 'Ver a Inteligência Comercial (resumos)',
            'comercial.metas' => 'Ver as metas e o acompanhamento meta × realizado (os números exigem também o dashboard ou a análise da base)',
            'comercial.apresentacao' => 'Gerar apresentações em PowerPoint (só com os dados que já pode ver)',
            'comercial.pendencias.ver' => 'Consultar a Central de Pendências',
            'comercial.importacoes.ver' => 'Consultar o histórico de importações',
        ],
        'Comercial - alteração' => [
            'comercial.clientes.editar' => 'Cadastrar e editar clientes (inclui % de frete)',
            'comercial.grupos.editar' => 'Cadastrar grupos e associar clientes',
            'comercial.produtos.editar' => 'Editar produtos e famílias',
            'comercial.importar' => 'Importar relatórios do UNO (vendas e notas)',
            'comercial.tabelas.importar' => 'Importar tabelas de preços',
            'comercial.pendencias.tratar' => 'Tratar pendências (analisar, resolver, descartar)',
            'comercial.propostas' => 'Montar propostas comerciais (pesquisa de preço, propostas e PDF)',
            'comercial.metas.editar' => 'Cadastrar e alterar metas de vendas e faturamento',
        ],
        'Marketing' => [
            'marketing.vitrine' => 'Ver a vitrine de marketing (campanhas, catálogos, banners), baixar, enviar ao cliente por link rastreável e pedir materiais',
            'marketing.gerenciar' => 'Estúdio de marketing: publicar campanhas e materiais, atender pedidos do comercial e ver o desempenho',
            'marketing.tv' => 'Controlar as TVs da empresa: slides, imagens, vídeos, textos e agenda de exibição',
        ],
        'Equipe' => [
            'equipe.avisos' => 'Criar avisos para setores ou pessoas (aparecem na tela de quem recebe e pedem confirmação)',
        ],
    ];

    /** Todas as chaves validas. @return array<int, string> */
    public static function chaves(): array
    {
        return array_merge(...array_map('array_keys', array_values(self::CATALOGO)));
    }

    public static function existe(string $chave): bool
    {
        return in_array($chave, self::chaves(), true);
    }

    public static function descricao(string $chave): string
    {
        foreach (self::CATALOGO as $itens) {
            if (isset($itens[$chave])) {
                return $itens[$chave];
            }
        }

        return $chave;
    }
}
