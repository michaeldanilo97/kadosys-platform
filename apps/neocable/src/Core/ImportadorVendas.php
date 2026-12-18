<?php

declare(strict_types=1);

namespace Neo\Core;

use PDO;

/**
 * Relatorio de Venda do UNO (pedidos). Um pedido = Cod Pedido.
 *
 * Nao sao lidos/gravados: Revenda, Nome do Contato e Email Contato
 * (dados pessoais), nem colunas vazias ou de custo/rentabilidade.
 *
 * ICMS: identificado pela regra exata
 *   arredondar(Total sem IPI x aliquota / 100, 2) = Valor ICMS
 * com aliquota 0, 4, 7, 12 ou 18 - em centavos inteiros, sem float.
 * Se nenhuma ou mais de uma aliquota bater: nao identificada + pendencia.
 */
final class ImportadorVendas extends ImportadorDocumentos
{
    public const ALIQUOTAS = [0, 4, 7, 12, 18];

    public static function tipo(): string
    {
        return 'vendas';
    }

    public static function nomeDocumento(): string
    {
        return 'Pedido';
    }

    protected static function campos(): array
    {
        return [
            'documento' => [['cod pedido'], 'texto:30', 'documento'],
            'cliente' => [['cod cliente'], 'texto:30', 'cliente'],
            'cliente_nome' => [['nome cliente', 'nome do cliente', 'nome do cliente.'], 'texto:190', 'cliente_nome'],
            'uf_cliente' => [['uf cliente'], 'uf', 'cabecalho'],
            'pedido_comprador' => [['pedido comprador'], 'texto:60', 'cabecalho'],
            'vendedor' => [['vendedor'], 'texto:120', 'cabecalho'],
            'situacao' => [['situacao'], 'texto:60', 'cabecalho'],
            'tipo_frete' => [['tp frete', 'tipo frete'], 'texto:30', 'cabecalho'],
            'condicao_pagamento' => [['desc cond pagto'], 'texto:60', 'cabecalho'],
            'transportadora' => [['razao social transportadora'], 'texto:190', 'cabecalho'],
            'data_abertura' => [['dt abertura'], 'datahora', 'cabecalho'],
            'data_comprometida' => [['dt comprometida'], 'datahora', 'cabecalho'],
            'produto_codigo' => [['cod produto'], 'texto:40', 'item'],
            'quantidade' => [['qtd'], 'num:3', 'item'],
            'preco_sem_ipi' => [['preco sem(ipi)', 'preco sem (ipi)', 'preco sem ipi'], 'num:4', 'item'],
            'preco_com_ipi' => [['preco com ipi'], 'num:4', 'item'],
            'total_sem_ipi' => [['total (sem ipi)', 'total sem ipi'], 'num:2', 'item'],
            'total_com_ipi' => [['total com ipi'], 'num:2', 'item'],
            'desconto' => [['desconto'], 'num:2', 'item'],
            'percentual_desconto' => [['% desconto'], 'num:4', 'item'],
            'valor_icms' => [['valor icms'], 'num:2', 'item'],
            'valor_ipi' => [['valor ipi'], 'num:2', 'item'],
            'valor_pis' => [['valor pis'], 'num:2', 'item'],
            'valor_cofins' => [['valor cofins'], 'num:2', 'item'],
            'comissao' => [['comissao'], 'num:2', 'item'],
            'peso_liquido' => [['peso liquido'], 'num:3', 'item'],
            'data_entrega_solicitada' => [['dt entrega solicitada'], 'data', 'item'],
            'observacao' => [['observacao'], 'texto:500', 'item'],
        ];
    }

    protected static function obrigatorios(): array
    {
        return ['documento', 'cliente', 'cliente_nome', 'uf_cliente', 'situacao', 'data_abertura', 'produto_codigo', 'quantidade', 'preco_sem_ipi', 'total_sem_ipi', 'valor_icms'];
    }

    protected static function marcador(): string
    {
        return 'cod pedido';
    }

    protected static function tabela(): string
    {
        return 'pedidos';
    }

    protected static function tabelaItens(): string
    {
        return 'pedido_itens';
    }

    protected static function colunaItemDocumento(): string
    {
        return 'pedido_id';
    }

    protected static function regra(): array
    {
        return ['situacao', 'situacao_pedido'];
    }

    /** @return array{0:?int, 1:string, 2:string} aliquota, status, motivo */
    public static function aliquotaIcms(?string $totalSemIpi, ?string $valorIcms): array
    {
        if ($totalSemIpi === null || $valorIcms === null) {
            return [null, 'nao_identificada', 'sem Total (sem IPI) ou sem Valor ICMS'];
        }

        $total = LeitorRelatorio::centavos($totalSemIpi);
        $icms = LeitorRelatorio::centavos($valorIcms);
        $batem = [];

        foreach (self::ALIQUOTAS as $aliquota) {
            // centavos x aliquota / 100, arredondado (meio para cima), em inteiros
            if (intdiv($total * $aliquota + 50, 100) === $icms) {
                $batem[] = $aliquota;
            }
        }

        if (count($batem) === 1) {
            return [$batem[0], 'identificada', ''];
        }

        $valores = 'total sem IPI ' . Formato::numero($totalSemIpi) . ', ICMS ' . Formato::numero($valorIcms);

        return $batem === []
            ? [null, 'nao_identificada', 'nenhuma alíquota (0, 4, 7, 12 ou 18%) bate exatamente (' . $valores . ')']
            : [null, 'nao_identificada', 'mais de uma alíquota bate (' . implode('%, ', $batem) . '%) (' . $valores . ')'];
    }

    protected static function enriquecerItem(array $item): array
    {
        [$aliquota, $status, $motivo] = self::aliquotaIcms($item['total_sem_ipi'], $item['valor_icms']);

        return $item + ['aliquota_icms' => $aliquota, 'aliquota_status' => $status, 'aliquota_motivo' => $motivo];
    }

    /**
     * O relatorio nao tem coluna de unidade. Alerta so com evidencia: a
     * Observacao cita uma quantidade em MT (metros) e o produto e KG, ou
     * em KG e o produto e MT. (No arquivo analisado: nenhuma contradicao.)
     */
    protected static function alertaUnidade(array $item, ?array $produto): ?string
    {
        if ($produto === null || $produto['unidade'] === null || ($item['observacao'] ?? null) === null) {
            return null;
        }

        $obs = mb_strtoupper($item['observacao']);
        $metro = preg_match('/\d\s*(MT|MTS|METROS?)\b/u', $obs) === 1;
        $quilo = preg_match('/\d\s*(KG|KGS|QUILOS?)\b/u', $obs) === 1;

        if ($metro === $quilo) {
            return null;
        }

        $citada = $metro ? 'MT' : 'KG';

        return $citada !== $produto['unidade']
            ? 'A observação do item cita quantidade em ' . $citada . ' ("' . $item['observacao'] . '"), mas o produto ' . $item['produto_codigo'] . ' está cadastrado em ' . $produto['unidade'] . '.'
            : null;
    }

    protected static function documentosNoBanco(array $codigos): array
    {
        $saida = [];

        foreach (array_chunk($codigos, 500) as $lote) {
            $stmt = Database::connection()->prepare(
                'SELECT p.*, c.codigo_uno AS cliente_codigo FROM pedidos p JOIN clientes c ON c.id = p.cliente_id
                 WHERE p.codigo_uno IN (' . implode(',', array_fill(0, count($lote), '?')) . ')'
            );
            $stmt->execute($lote);

            foreach ($stmt->fetchAll() as $p) {
                $saida[(string) $p['codigo_uno']] = $p;
            }
        }

        return $saida;
    }

    protected static function inserirDocumento(PDO $pdo, string $codigo, array $doc, int $clienteId, ?int $grupoId, int $importacaoId): int
    {
        $c = $doc['cabecalho'];
        $pdo->prepare(
            'INSERT INTO pedidos (codigo_uno, cliente_id, grupo_economico_id, uf_cliente, pedido_comprador, vendedor, situacao, tipo_frete,
                                  condicao_pagamento, transportadora, data_abertura, data_comprometida, importacao_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $codigo, $clienteId, $grupoId, $c['uf_cliente'], $c['pedido_comprador'], $c['vendedor'], $c['situacao'], $c['tipo_frete'],
            $c['condicao_pagamento'], $c['transportadora'], $c['data_abertura'], $c['data_comprometida'], $importacaoId,
        ]);

        return (int) $pdo->lastInsertId();
    }

    /** Notas importadas antes do pedido passam a apontar para ele. */
    protected static function depoisDeGravar(PDO $pdo): void
    {
        $pdo->exec("UPDATE notas n JOIN pedidos p ON p.codigo_uno = n.pedido_codigo_uno SET n.pedido_id = p.id WHERE n.pedido_id IS NULL");
    }
}
