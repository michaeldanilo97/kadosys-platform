<?php

declare(strict_types=1);

use Neo\Core\Database;

/** Registro e execucao dos testes, com verificacoes simples. */
final class Teste
{
    /** @var array<string, callable> */
    private static array $casos = [];

    private static int $verificacoes = 0;

    public static function caso(string $nome, callable $fn): void
    {
        self::$casos[$nome] = $fn;
    }

    public static function rodar(string $filtro): int
    {
        $falhas = 0;
        $rodados = 0;
        $inicio = microtime(true);

        foreach (self::$casos as $nome => $fn) {
            if ($filtro !== '' && !str_contains($nome, $filtro)) {
                continue;
            }

            $rodados++;
            Fx::limpar();
            $antes = self::$verificacoes;

            try {
                $fn();
                echo 'OK     ' . $nome . ' (' . (self::$verificacoes - $antes) . " verificações)\n";
            } catch (Throwable $e) {
                $falhas++;
                $onde = $e instanceof FalhaTeste ? $e->onde : basename($e->getFile()) . ':' . $e->getLine();
                echo 'FALHA  ' . $nome . "\n       " . $e->getMessage() . ' [' . $onde . "]\n";
            }
        }

        printf("\n%d teste(s), %d falha(s), %d verificações, %.1f s\n", $rodados, $falhas, self::$verificacoes, microtime(true) - $inicio);

        return $falhas === 0 && $rodados > 0 ? 0 : 1;
    }

    public static function igual(mixed $esperado, mixed $obtido, string $msg = ''): void
    {
        self::$verificacoes++;

        if ($esperado !== $obtido) {
            throw new FalhaTeste(($msg !== '' ? $msg . ': ' : '') . 'esperado ' . var_export($esperado, true) . ', obtido ' . var_export($obtido, true));
        }
    }

    public static function verdade(bool $condicao, string $msg): void
    {
        self::$verificacoes++;

        if (!$condicao) {
            throw new FalhaTeste($msg);
        }
    }

    /** Executa e exige uma excecao cuja mensagem contenha $trecho. */
    public static function lanca(callable $fn, string $trecho, string $msg): void
    {
        self::$verificacoes++;

        try {
            $fn();
        } catch (Throwable $e) {
            if (!str_contains($e->getMessage(), $trecho)) {
                throw new FalhaTeste($msg . ': mensagem inesperada "' . $e->getMessage() . '"');
            }

            return;
        }

        throw new FalhaTeste($msg . ': nenhuma exceção');
    }
}

final class FalhaTeste extends RuntimeException
{
    public string $onde;

    public function __construct(string $mensagem)
    {
        parent::__construct($mensagem);
        // primeira linha fora deste arquivo = onde a verificacao falhou
        foreach ($this->getTrace() as $t) {
            if (isset($t['file']) && $t['file'] !== __FILE__) {
                $this->onde = basename($t['file']) . ':' . $t['line'];

                return;
            }
        }

        $this->onde = '?';
    }
}

/** Dados ficticios e arquivos no formato dos relatorios do UNO. */
final class Fx
{
    public static int $gestor = 0;

    public const CABECALHO_VENDAS = ['Cod Pedido', 'Cod Cliente', 'Nome Cliente', 'UF Cliente', 'Cod Produto', 'Desc Comercial', 'Desc Técnica', 'Qtd',
        'Preço Sem(IPI)', 'Preço com IPI', 'Total (sem IPI)', 'Total com IPI', 'Desconto', '% Desconto', 'Valor ICMS', 'Valor IPI', 'Valor PIS',
        'Valor COFINS', 'Vendedor', 'Dt Abertura', 'Situação', 'Custo Produto', 'Rentabilidade Bruta', 'Rentabilidade Líquida', 'Tp Frete'];

    public const CABECALHO_NOTAS = ['Nota Fiscal', 'Cod Pedido', 'NOP', 'Cod Cliente', 'Nome Cliente', 'Cod Produto', 'Desc Comercial', 'Qtd',
        'Tabela de Preços', 'Valor Tabela de Preços', 'Rentabilidade', 'Preço Venda', 'Preço Sem(IPI)', 'VL Total da NF', 'Frete', 'Frete Incluso',
        'Vendedor', 'Grupo Cliente', 'Cidade', 'Estado', 'Região', 'Dt Abertura', 'Dt Faturamento', 'Comissão'];

    public const CABECALHO_TABELA = ['Código UNO', 'Descriçao Ténica', 'Unidade de medida', 'TABELA PRECO', '0.18', '0.12', '0.07', '0.04', 'EXP', 'SECAO', 'SUBGRUPO', 'SUBGRUPO 02'];

    /** Banco vazio (mantem o esquema) + um gestor. */
    public static function limpar(): void
    {
        $pdo = Database::connection();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tabela) {
            if ($tabela !== 'migracoes') {
                $pdo->exec('TRUNCATE TABLE `' . $tabela . '`');
            }
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        \Neo\Core\Setores::limparCache();
        $pdo->prepare("INSERT INTO usuarios (nome, login, email, senha_hash, perfil) VALUES ('Gestor', 'gestor', 'gestor@teste.invalid', ?, 'gestor')")
            ->execute([password_hash('x', PASSWORD_DEFAULT)]);
        self::$gestor = (int) $pdo->lastInsertId();
    }

    public static function usuario(string $login, array $permissoes): int
    {
        $pdo = Database::connection();
        $pdo->prepare("INSERT INTO usuarios (nome, login, email, senha_hash, perfil) VALUES (?, ?, ?, ?, 'usuario')")
            ->execute([$login, $login, $login . '@teste.invalid', password_hash('x', PASSWORD_DEFAULT)]);
        $id = (int) $pdo->lastInsertId();

        foreach ($permissoes as $p) {
            $pdo->prepare('INSERT INTO usuario_permissoes (usuario_id, permissao) VALUES (?, ?)')->execute([$id, $p]);
        }

        return $id;
    }

    public static function familia(string $subgrupo, string $subgrupo02, string $secao = 'AL'): int
    {
        $pdo = Database::connection();
        $pdo->prepare('INSERT INTO familias (secao, subgrupo, subgrupo_02) VALUES (?, ?, ?)')->execute([$secao, $subgrupo, $subgrupo02]);

        return (int) $pdo->lastInsertId();
    }

    public static function produto(string $codigo, string $unidade, ?int $familiaId): int
    {
        $pdo = Database::connection();
        $pdo->prepare("INSERT INTO produtos (codigo_uno, descricao_tecnica, unidade, familia_id, cadastro_status) VALUES (?, ?, ?, ?, 'completo')")
            ->execute([$codigo, 'Produto ' . $codigo, $unidade, $familiaId]);

        return (int) $pdo->lastInsertId();
    }

    public static function grupo(string $nome): int
    {
        $pdo = Database::connection();
        $pdo->prepare('INSERT INTO grupos_economicos (nome) VALUES (?)')->execute([$nome]);

        return (int) $pdo->lastInsertId();
    }

    /** Cliente pelo cadastro do sistema (com historico de grupo e frete). */
    public static function cliente(string $codigo, string $uf, ?int $grupoId = null, ?string $frete = null): int
    {
        return Neo\Models\Cliente::criar([
            'codigo_uno' => $codigo, 'cnpj' => null, 'razao_social' => 'Cliente Teste ' . $codigo, 'nome_fantasia' => null,
            'grupo_economico_id' => $grupoId, 'cidade' => null, 'uf' => $uf, 'percentual_frete' => $frete,
            'aliquota_contingencia' => null, 'ativo' => 1,
        ], self::$gestor);
    }

    /** Marca todas as situacoes de pedido e NOPs vistas para contar nos indicadores. */
    public static function contarTudo(): void
    {
        Database::connection()->exec('UPDATE regras_indicadores SET conta_nos_indicadores = 1');
    }

    /** "1234.5" -> "1.234,50" (como o UNO exporta). */
    public static function br(string $valor, int $casas = 2): string
    {
        return Neo\Core\Formato::valor($valor, $casas);
    }

    /**
     * Linha do Relatorio de Venda. Obrigatorios: pedido, cliente, produto,
     * qtd, preco, total, icms. Demais com padrao.
     */
    public static function venda(array $v): array
    {
        return [
            'Cod Pedido' => $v['pedido'], 'Cod Cliente' => $v['cliente'], 'Nome Cliente' => $v['nome'] ?? 'Cliente Teste ' . $v['cliente'],
            'UF Cliente' => $v['uf'] ?? 'GO', 'Cod Produto' => $v['produto'], 'Desc Comercial' => '', 'Desc Técnica' => '',
            'Qtd' => self::br($v['qtd']), 'Preço Sem(IPI)' => self::br($v['preco']), 'Preço com IPI' => self::br($v['preco']),
            'Total (sem IPI)' => self::br($v['total']), 'Total com IPI' => self::br($v['total']), 'Desconto' => '0,00', '% Desconto' => $v['pct_desconto'] ?? '0,00',
            'Valor ICMS' => self::br($v['icms']), 'Valor IPI' => '0,00', 'Valor PIS' => $v['pis'] ?? '', 'Valor COFINS' => $v['cofins'] ?? '',
            'Vendedor' => $v['vendedor'] ?? 'VENDEDOR A', 'Dt Abertura' => $v['abertura'] ?? '10/03/2026 09:00', 'Situação' => $v['situacao'] ?? 'Faturado (NF)',
            'Custo Produto' => '', 'Rentabilidade Bruta' => '', 'Rentabilidade Líquida' => '', 'Tp Frete' => $v['frete'] ?? 'CIF (PAGO)',
        ];
    }

    /** Linha do Relatorio de Notas. */
    public static function nota(array $n): array
    {
        return [
            'Nota Fiscal' => $n['nota'], 'Cod Pedido' => $n['pedido'] ?? '', 'NOP' => $n['nop'] ?? '6.101', 'Cod Cliente' => $n['cliente'],
            'Nome Cliente' => $n['nome'] ?? 'Cliente Teste ' . $n['cliente'], 'Cod Produto' => $n['produto'], 'Desc Comercial' => '',
            'Qtd' => self::br($n['qtd']), 'Tabela de Preços' => $n['tabela'] ?? 'TAB CABOS 7', 'Valor Tabela de Preços' => '0',
            'Rentabilidade' => '', 'Preço Venda' => self::br($n['preco']), 'Preço Sem(IPI)' => self::br($n['total']), 'VL Total da NF' => self::br($n['total']),
            'Frete' => '0,00', 'Frete Incluso' => '', 'Vendedor' => 'VENDEDOR A', 'Grupo Cliente' => '', 'Cidade' => 'CIDADE', 'Estado' => $n['uf'] ?? 'GO',
            'Região' => '', 'Dt Abertura' => $n['abertura'] ?? '10/03/2026', 'Dt Faturamento' => $n['faturamento'] ?? '20/03/2026', 'Comissão' => '0,00',
        ];
    }

    /** Linha da tabela de precos (CSV): precos em formato brasileiro. */
    public static function precoTabela(string $codigo, string $unidade, array $precos): array
    {
        return [
            'Código UNO' => $codigo, 'Descriçao Ténica' => 'Produto ' . $codigo, 'Unidade de medida' => $unidade, 'TABELA PRECO' => 'TAB',
            '0.18' => $precos['18'] ?? '', '0.12' => $precos['12'] ?? '', '0.07' => $precos['7'] ?? '', '0.04' => $precos['4'] ?? '',
            'EXP' => $precos['EXP'] ?? '', 'SECAO' => 'AL', 'SUBGRUPO' => 'X', 'SUBGRUPO 02' => 'Y',
        ];
    }

    /**
     * Grava um CSV como o UNO exporta (UTF-8 com BOM, ";" e CRLF; documentos
     * separados por linha vazia). @param array<int, array|null> $linhas null = linha vazia
     */
    public static function csv(array $cabecalho, array $linhas, string $nome = 'arquivo.csv'): string
    {
        $caminho = self::pasta() . '/' . bin2hex(random_bytes(6)) . '-' . $nome;
        $saida = "\xEF\xBB\xBF" . implode(';', $cabecalho) . "\r\n";

        foreach ($linhas as $l) {
            $saida .= ($l === null ? str_repeat(';', count($cabecalho) - 1) : implode(';', array_map(static fn ($c) => (string) ($l[$c] ?? ''), $cabecalho))) . "\r\n";
        }

        file_put_contents($caminho, $saida);

        return $caminho;
    }

    /** Importa vendas (analisar + aplicar). @return array{0: array, 1: array} analise, totais */
    public static function importarVendas(array $linhas, bool $atualizar = false, string $nome = 'vendas.csv'): array
    {
        $arquivo = self::csv(self::CABECALHO_VENDAS, $linhas, $nome);
        $analise = Neo\Core\ImportadorVendas::analisar($arquivo, $nome);

        return [$analise, $analise['erro_estrutura'] === null ? Neo\Core\ImportadorVendas::aplicar($analise, $atualizar, self::$gestor, '127.0.0.1') : null];
    }

    public static function importarNotas(array $linhas, bool $atualizar = false, string $nome = 'notas.csv'): array
    {
        $arquivo = self::csv(self::CABECALHO_NOTAS, $linhas, $nome);
        $analise = Neo\Core\ImportadorNotas::analisar($arquivo, $nome);

        return [$analise, $analise['erro_estrutura'] === null ? Neo\Core\ImportadorNotas::aplicar($analise, $atualizar, self::$gestor, '127.0.0.1') : null];
    }

    public static function importarTabela(array $linhas, string $competencia, string $nome = 'tabela.csv'): array
    {
        $arquivo = self::csv(self::CABECALHO_TABELA, $linhas, $nome);
        $analise = Neo\Core\ImportadorTabelaPrecos::analisar($arquivo, $nome, $competencia);

        return [$analise, $analise['erro_estrutura'] === null ? Neo\Core\ImportadorTabelaPrecos::aplicar($analise, null, self::$gestor, '127.0.0.1') : null];
    }

    /** Valor unico de uma consulta. */
    public static function um(string $sql, array $params = []): mixed
    {
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchColumn();
    }

    public static function todos(string $sql, array $params = []): array
    {
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    private static function pasta(): string
    {
        static $pasta = null;

        if ($pasta === null) {
            $pasta = sys_get_temp_dir() . '/neo-testes-' . getmypid();
            @mkdir($pasta, 0700, true);
            register_shutdown_function(static function () use (&$pasta): void {
                array_map('unlink', glob($pasta . '/*') ?: []);
                @rmdir($pasta);
            });
        }

        return $pasta;
    }
}
