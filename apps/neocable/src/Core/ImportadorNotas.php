<?php

declare(strict_types=1);

namespace Neo\Core;

use PDO;

/**
 * Relatorio de Notas do UNO. Chave documental: CNPJ emissor + serie +
 * numero. O relatorio nao traz CNPJ emissor nem serie: ficam '' (nao
 * informado), sem inventar valor - a chave ja esta pronta para eles.
 *
 * Valores gravados como vieram, sem reinterpretar:
 *   Preco Venda     -> preco_unitario
 *   Preco Sem(IPI) / PRECO SEM IPI -> total_sem_ipi (= qtd x preco)
 *   VL Total da NF  -> valor_total_nf (em parte das linhas e maior que o
 *                      total sem IPI; nao usado nas comparacoes)
 * O relatorio de notas nao tem Valor ICMS: a aliquota e herdada do
 * pedido depois da importacao (AnalisePrecos::sincronizar).
 */
final class ImportadorNotas extends ImportadorDocumentos
{
    public static function tipo(): string
    {
        return 'notas';
    }

    public static function nomeDocumento(): string
    {
        return 'Nota';
    }

    protected static function campos(): array
    {
        return [
            'documento' => [['nota fiscal'], 'texto:20', 'documento'],
            'cliente' => [['cod cliente'], 'texto:30', 'cliente'],
            'cliente_nome' => [['nome cliente', 'nome do cliente', 'nome do cliente.'], 'texto:190', 'cliente_nome'],
            'pedido_codigo_uno' => [['cod pedido'], 'texto:30', 'cabecalho'],
            'nop' => [['nop'], 'texto:60', 'cabecalho'],
            'tabela_precos_informada' => [['tabela de precos'], 'texto:60', 'cabecalho'],
            'vendedor' => [['vendedor'], 'texto:190', 'cabecalho'],
            'cidade' => [['cidade'], 'texto:120', 'cabecalho'],
            'uf' => [['estado'], 'uf', 'cabecalho'],
            'data_abertura' => [['dt abertura'], 'data', 'cabecalho'],
            'data_faturamento' => [['dt faturamento'], 'data', 'cabecalho'],
            'transportadora' => [['razao social transportadora'], 'texto:190', 'cabecalho'],
            'produto_codigo' => [['cod produto'], 'texto:40', 'item'],
            'quantidade' => [['qtd'], 'num:3', 'item'],
            'preco_unitario' => [['preco venda'], 'num:4', 'item'],
            'total_sem_ipi' => [['preco sem(ipi)', 'preco sem (ipi)', 'preco sem ipi'], 'num:2', 'item'],
            'valor_total_nf' => [['vl total da nf'], 'num:2', 'item'],
            'valor_tabela_informado' => [['valor tabela de precos'], 'num:4', 'item'],
            'frete' => [['frete'], 'num:2', 'item'],
            'frete_incluso' => [['frete incluso'], 'texto:20', 'item'],
            'especie' => [['especie'], 'texto:30', 'item'],
            'volumes' => [['volume'], 'int', 'item'],
            'peso_bruto' => [['peso bruto'], 'num:3', 'item'],
            'comissao' => [['comissao'], 'num:2', 'item'],
        ];
    }

    protected static function obrigatorios(): array
    {
        return ['documento', 'cliente', 'nop', 'data_faturamento', 'produto_codigo', 'quantidade', 'total_sem_ipi'];
    }

    protected static function marcador(): string
    {
        return 'nota fiscal';
    }

    protected static function tabela(): string
    {
        return 'notas';
    }

    protected static function tabelaItens(): string
    {
        return 'nota_itens';
    }

    protected static function colunaItemDocumento(): string
    {
        return 'nota_id';
    }

    protected static function regra(): array
    {
        return ['nop', 'nop'];
    }

    protected static function documentosNoBanco(array $codigos): array
    {
        $saida = [];

        foreach (array_chunk($codigos, 500) as $lote) {
            $stmt = Database::connection()->prepare(
                "SELECT n.*, c.codigo_uno AS cliente_codigo FROM notas n JOIN clientes c ON c.id = n.cliente_id
                 WHERE n.emitente_cnpj = '' AND n.serie = '' AND n.numero IN (" . implode(',', array_fill(0, count($lote), '?')) . ')'
            );
            $stmt->execute($lote);

            foreach ($stmt->fetchAll() as $n) {
                $saida[(string) $n['numero']] = $n;
            }
        }

        return $saida;
    }

    protected static function inserirDocumento(PDO $pdo, string $codigo, array $doc, int $clienteId, ?int $grupoId, int $importacaoId): int
    {
        $c = $doc['cabecalho'];
        $pedidoId = null;

        if ($c['pedido_codigo_uno'] !== null) {
            $stmt = $pdo->prepare('SELECT id FROM pedidos WHERE codigo_uno = ?');
            $stmt->execute([$c['pedido_codigo_uno']]);
            $pedidoId = $stmt->fetchColumn() ?: null;
        }

        $pdo->prepare(
            "INSERT INTO notas (emitente_cnpj, serie, numero, pedido_codigo_uno, pedido_id, cliente_id, grupo_economico_id, nop, tabela_precos_informada,
                                vendedor, cidade, uf, data_abertura, data_faturamento, transportadora, importacao_id)
             VALUES ('', '', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $codigo, $c['pedido_codigo_uno'], $pedidoId, $clienteId, $grupoId, $c['nop'], $c['tabela_precos_informada'],
            $c['vendedor'], $c['cidade'], $c['uf'], $c['data_abertura'], $c['data_faturamento'], $c['transportadora'], $importacaoId,
        ]);

        return (int) $pdo->lastInsertId();
    }
}
