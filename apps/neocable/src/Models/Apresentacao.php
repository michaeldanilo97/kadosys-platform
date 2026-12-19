<?php

declare(strict_types=1);

namespace Neo\Models;

use DateTimeImmutable;
use Neo\Core\Database;
use Neo\Core\Formato;
use Neo\Core\Pptx;
use Neo\Core\PptxSlide;
use Neo\Core\Regioes;

/**
 * Apresentacao executiva em PowerPoint (para a diretoria), montada com os
 * mesmos calculos do sistema (Indicadores, Inteligencia, Analise de precos):
 * valores sem IPI, so as situacoes/NOPs marcadas nas regras, numeros exatos.
 * Cada secao so entra se o usuario tem permissao para ver aqueles dados.
 */
final class Apresentacao
{
    /** chave => [titulo, descricao, icone] */
    public const SECOES = [
        'resumo' => ['Resumo executivo', 'Vendas, faturamento, volume e clientes, com variação sobre o mesmo período do ano anterior e os destaques.', 'grafico'],
        'evolucao' => ['Evolução mensal', 'Mês a mês do período contra o mesmo mês do ano anterior (gráfico editável).', 'grafico'],
        'clientes' => ['Maiores clientes', 'Ranking com valor, participação, volume e variação sobre o ano anterior.', 'predio'],
        'grupos' => ['Grupos econômicos', 'Equatorial, Energisa, Neoenergia, CPFL… somando as distribuidoras de cada grupo.', 'rede'],
        'produtos' => ['Cabos mais vendidos', 'Produtos (código UNO) com valor, volume e participação.', 'cabo'],
        'familias' => ['Famílias de produto', 'Participação de cada família (gráfico de rosca) com valor e volume.', 'caixa'],
        'regioes' => ['Regiões e estados', 'Participação por região e ranking dos estados.', 'pin'],
        'vendedores' => ['Vendedores', 'Ranking por vendedor com variação sobre o ano anterior.', 'usuarios'],
        'comparativo' => ['Quedas e crescimentos', 'Clientes que mais caíram e mais cresceram em volume (critérios da Inteligência Comercial).', 'lampada'],
        'precos' => ['Preço praticado x tabela', 'Venda x tabela vigente no mês do pedido: desvio geral e maiores descontos.', 'balanca'],
        'carteira' => ['Pedidos x faturamento', 'Quanto dos pedidos do período já foi faturado e os maiores saldos.', 'nota'],
    ];

    public const TOPS = [5, 8, 10];

    // paleta
    private const NAVY = '0B1F2A';
    private const NAVY2 = '0E3140';
    private const TEAL = '0D9488';
    private const TEAL_L = '2DD4BF';
    private const SKY = '0284C7';
    private const COBRE = 'D97706';
    private const AMBAR = 'F59E0B';
    private const TINTA = '0F172A';
    private const TEXTO = '334155';
    private const SUAVE = '64748B';
    private const CLARO = '94A3B8';
    private const FUNDO = 'F4F7FA';
    private const LINHA = 'E2E8F0';
    private const VERMELHO = 'DC2626';
    private const VERDE = '059669';
    private const CATEGORICAS = ['0D9488', '0284C7', 'D97706', '7C3AED', 'E11D48', '059669', '94A3B8'];

    private Pptx $pptx;
    private array $f;
    private ?array $fAnt;
    private string $base;
    private int $top;
    private string $periodoTexto;
    private string $titulo;
    /** @var array<int, string> rodape: numero da pagina */
    private int $pagina = 0;

    /**
     * @param array{de:string, ate:string, base:string, secoes:array<int,string>, top:int, uf?:string, grupo?:string, familia?:string, titulo?:string, publico?:string} $op
     */
    public function __construct(private readonly Usuario $usuario, private readonly array $op)
    {
        $this->base = $op['base'] === 'faturamento' ? 'faturamento' : 'vendas';
        $this->top = in_array((int) $op['top'], self::TOPS, true) ? (int) $op['top'] : 10;
        $this->f = array_filter([
            'de' => $op['de'], 'ate' => $op['ate'],
            'uf' => $op['uf'] ?? '', 'grupo' => $op['grupo'] ?? '', 'familia' => $op['familia'] ?? '',
        ], static fn ($v) => $v !== '' && $v !== null);
        $ant = Indicadores::anoAnterior($this->f);
        $this->fAnt = $ant !== null ? array_merge($this->f, $ant) : null;
        $this->periodoTexto = self::periodoTexto($op['de'], $op['ate']);
        $this->titulo = trim((string) ($op['titulo'] ?? '')) !== '' ? trim((string) $op['titulo']) : 'Resultados comerciais';
    }

    // --- permissoes ------------------------------------------------------------

    public static function podeBase(Usuario $u, string $base): bool
    {
        return $u->pode('comercial.dashboard') || $u->pode('comercial.' . $base);
    }

    /** Secoes que o usuario pode incluir. @return array<string, array> */
    public static function secoesDoUsuario(Usuario $u): array
    {
        $pode = static fn (string $s): bool => match ($s) {
            'precos' => $u->pode('comercial.precos'),
            'carteira' => self::podeBase($u, 'vendas') && self::podeBase($u, 'faturamento'),
            'comparativo' => $u->pode('comercial.inteligencia'),
            default => self::podeBase($u, 'vendas') || self::podeBase($u, 'faturamento'),
        };

        $secoes = array_filter(self::SECOES, $pode, ARRAY_FILTER_USE_KEY);

        if ((int) Database::connection()->query('SELECT COUNT(*) FROM grupos_economicos')->fetchColumn() === 0) {
            unset($secoes['grupos']);
        }

        return $secoes;
    }

    // --- geracao ---------------------------------------------------------------

    /** Gera o .pptx em $caminho. @return int quantidade de slides */
    public function gerar(string $caminho): int
    {
        if (!self::podeBase($this->usuario, $this->base)) {
            throw new \InvalidArgumentException('Seu usuário não tem acesso a ' . ($this->base === 'vendas' ? 'vendas (pedidos)' : 'faturamento (notas)') . '.');
        }

        if (!Indicadores::temDocumentos($this->base)) {
            throw new \InvalidArgumentException('Ainda não há ' . ($this->base === 'vendas' ? 'pedidos' : 'notas') . ' importados para montar a apresentação.');
        }

        if (!Indicadores::temRegra($this->base)) {
            throw new \InvalidArgumentException('Nenhuma ' . ($this->base === 'vendas' ? 'situação de pedido' : 'NOP de nota') . ' está marcada para contar nos indicadores (Regras dos indicadores).');
        }

        $permitidas = self::secoesDoUsuario($this->usuario);
        $secoes = array_values(array_filter(array_keys(self::SECOES), fn ($s) => in_array($s, $this->op['secoes'], true) && isset($permitidas[$s])));

        if ($secoes === []) {
            throw new \InvalidArgumentException('Escolha pelo menos um assunto para a apresentação.');
        }

        $this->pptx = new Pptx($this->titulo . ' · ' . $this->periodoTexto, $this->usuario->nome);
        $this->capa();
        $this->pauta($secoes);

        foreach ($secoes as $s) {
            match ($s) {
                'resumo' => $this->resumo(),
                'evolucao' => $this->evolucao(),
                'clientes' => $this->ranking('cliente', 'Maiores clientes', 'Clientes'),
                'grupos' => $this->ranking('grupo', 'Grupos econômicos', 'Grupos econômicos'),
                'produtos' => $this->ranking('produto', 'Cabos mais vendidos', 'Produtos'),
                'familias' => $this->familias(),
                'regioes' => $this->regioes(),
                'vendedores' => $this->ranking('vendedor', 'Vendedores', 'Vendedores'),
                'comparativo' => $this->comparativo(),
                'precos' => $this->precos(),
                'carteira' => $this->carteira(),
            };
        }

        $this->encerramento();
        $this->pptx->salvar($caminho);

        return $this->pptx->quantidade();
    }

    public function nomeArquivo(): string
    {
        $limpo = static fn (string $t): string => trim((string) preg_replace('/[^A-Za-z0-9 ._-]+/', '', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t) ?: ''));

        return 'NeoCable - ' . ($limpo($this->titulo) ?: 'Apresentacao') . ' - ' . $this->op['de'] . ' a ' . $this->op['ate'] . '.pptx';
    }

    // --- slides ------------------------------------------------------------------

    private function capa(): void
    {
        $s = $this->pptx->slide(self::NAVY)->fundoGradiente('061219', '0B2A36', 120);
        $this->cabos($s, 0.9);

        // corte do cabo (capa, isolacao, condutor e fios)
        $cx = 1010;
        $cy = 330;
        $s->elipse($cx - 190, $cy - 190, 380, 380, self::TEAL_L . '@6');
        $s->elipse($cx - 150, $cy - 150, 300, 300, '0A2530', ['borda' => self::TEAL_L . '@40', 'bordaLargura' => 1.5]);
        $s->elipse($cx - 122, $cy - 122, 244, 244, null, ['gradiente' => ['0D9488', '0E7490', 45]]);
        $s->elipse($cx - 92, $cy - 92, 184, 184, '082029');
        $s->elipse($cx - 76, $cy - 76, 152, 152, null, ['gradiente' => ['F59E0B', 'B45309', 60]]);

        foreach ([[0, 0], [0, -46], [40, -23], [40, 23], [0, 46], [-40, 23], [-40, -23]] as [$dx, $dy]) {
            $s->elipse($cx + $dx - 22, $cy + $dy - 22, 44, 44, null, ['gradiente' => ['FCD34D', 'C2410C', 45], 'borda' => '7C2D12@45', 'bordaLargura' => 1]);
        }

        $s->texto($cx - 230, $cy + 200, 460, 22, 'CONDUTOR  ·  ISOLAÇÃO  ·  COBERTURA', ['tam' => 9, 'cor' => '5FB8AE', 'alinha' => 'ctr', 'espaco' => 1.5]);

        // marca
        $s->forma(72, 64, 36, 36, null, ['raio' => 22, 'gradiente' => [self::TEAL, self::SKY, 45]]);
        $s->texto(72, 64, 36, 36, 'N', ['tam' => 18, 'negrito' => true, 'cor' => 'FFFFFF', 'alinha' => 'ctr', 'vertical' => 'ctr']);
        $s->texto(120, 62, 400, 22, 'NeoCable', ['tam' => 16, 'negrito' => true, 'cor' => 'FFFFFF']);
        $s->texto(120, 84, 400, 18, 'INTELLIGENCE', ['tam' => 9, 'cor' => self::TEAL_L, 'espaco' => 4]);

        $publico = trim((string) ($this->op['publico'] ?? ''));
        $s->texto(72, 214, 640, 24, 'APRESENTAÇÃO ' . ($publico !== '' ? '· ' . mb_strtoupper($publico) : 'EXECUTIVA'), ['tam' => 12, 'cor' => self::AMBAR, 'negrito' => true, 'espaco' => 3]);
        $s->texto(72, 244, 700, 150, $this->titulo, ['tam' => 44, 'negrito' => true, 'cor' => 'FFFFFF', 'fonte' => 'Segoe UI Semibold', 'entrelinhas' => 92, 'vertical' => 'b']);
        $s->forma(72, 408, 88, 4, null, ['gradiente' => [self::TEAL_L, self::AMBAR, 0]]);
        $s->texto(72, 426, 700, 30, $this->periodoTexto, ['tam' => 20, 'cor' => self::TEAL_L]);
        $s->texto(72, 462, 700, 26, $this->escopoTexto(), ['tam' => 12, 'cor' => self::CLARO]);

        $s->reta(72, 612, 1208, 612, 'FFFFFF@12');
        $s->texto(72, 626, 600, 40, [
            [['Preparado por ', ['cor' => self::CLARO]], [$this->usuario->nome, ['cor' => 'FFFFFF', 'negrito' => true]]],
            [['Gerado em ' . date('d/m/Y \à\s H:i') . ' · dados importados do UNO', ['cor' => self::CLARO, 'tam' => 10]]],
        ], ['tam' => 11]);
        $s->texto(708, 632, 500, 24, 'CONFIDENCIAL  ·  USO INTERNO', ['tam' => 9, 'cor' => '5FB8AE', 'alinha' => 'r', 'espaco' => 1.5]);
    }

    /** @param array<int, string> $secoes */
    private function pauta(array $secoes): void
    {
        $s = $this->novoSlide('Pauta', 'O que vamos ver');
        $colunas = count($secoes) > 6 ? 2 : 1;
        $porColuna = (int) ceil(count($secoes) / $colunas);
        $larg = $colunas === 2 ? 560 : 760;
        $alt = min(76, (int) floor(500 / max(1, $porColuna)));

        foreach ($secoes as $i => $chave) {
            [$titulo, $descricao] = self::SECOES[$chave];
            $col = intdiv($i, $porColuna);
            $lin = $i % $porColuna;
            $x = 72 + $col * ($larg + 40);
            $y = 140 + $lin * $alt;
            $s->forma($x, $y, 46, 46, null, ['raio' => 30, 'gradiente' => [$i === 0 ? self::TEAL : self::NAVY2, $i === 0 ? self::SKY : self::NAVY, 45]]);
            $s->texto($x, $y, 46, 46, sprintf('%02d', $i + 1), ['tam' => 14, 'negrito' => true, 'cor' => 'FFFFFF', 'alinha' => 'ctr', 'vertical' => 'ctr']);
            $s->texto($x + 62, $y - 1, $larg - 70, 24, $titulo, ['tam' => 16, 'negrito' => true, 'cor' => self::TINTA]);
            $s->texto($x + 62, $y + 23, $larg - 70, 36, $descricao, ['tam' => 10.5, 'cor' => self::SUAVE]);
        }

        if ($colunas === 1) {
            $this->cartaoEscuro($s, 900, 140, 308, 500, 'Como ler', [
                'Valores **sem IPI**, exatos, como no sistema.',
                'Vendas pela data de abertura do pedido; faturamento pela data da nota.',
                'Só contam as situações de pedido e NOPs marcadas nas regras dos indicadores.',
                'Variações comparam com o **mesmo período do ano anterior**.',
            ]);
        }
    }

    private function resumo(): void
    {
        $s = $this->novoSlide('Resumo executivo', 'Os números do período');
        $cartoes = [];
        $tot = [];

        foreach (['vendas', 'faturamento'] as $b) {
            if (!self::podeBase($this->usuario, $b) || !Indicadores::temDocumentos($b) || !Indicadores::temRegra($b)) {
                continue;
            }

            $tot[$b] = Indicadores::totais($b, $this->f);
            $ant = $this->fAnt !== null ? Indicadores::totais($b, $this->fAnt) : null;
            $var = $ant !== null ? Indicadores::variacao($tot[$b]['valor'], $ant['valor']) : null;
            $cartoes[] = [$b === 'vendas' ? 'Vendas (pedidos)' : 'Faturamento (notas)', $this->reais($tot[$b]['valor']),
                $this->num($tot[$b]['docs']) . ($b === 'vendas' ? ' pedidos' : ' notas'), $var, $ant !== null ? 'vs ' . $this->reais($ant['valor']) : null];
        }

        $t = $tot[$this->base] ?? Indicadores::totais($this->base, $this->f);
        $tAnt = $this->fAnt !== null ? Indicadores::totais($this->base, $this->fAnt) : null;
        $volume = $this->volume($t['mt'], $t['kg']);
        $varMt = $tAnt !== null && $t['mt'] !== null ? Indicadores::variacao($t['mt'], $tAnt['mt']) : null;
        $cartoes[] = ['Volume ' . ($this->base === 'vendas' ? 'vendido' : 'faturado'), $volume !== '' ? $volume : '—', $this->km($t['mt']) ?? 'sem itens em metros', $varMt, $varMt !== null ? 'metros vs ano anterior' : null];
        $cartoes[] = ['Clientes atendidos', $this->num($t['clientes']), 'ticket médio ' . $this->reais($t['ticket']) . ' por ' . ($this->base === 'vendas' ? 'pedido' : 'nota'), null, null];

        $cartoes = array_slice($cartoes, 0, 4);
        $larg = (1136 - 24 * (count($cartoes) - 1)) / count($cartoes);

        foreach ($cartoes as $i => [$rotulo, $valor, $extra, $var, $base]) {
            $x = 72 + $i * ($larg + 24);
            $destaque = $i === 0;
            $s->forma($x, 132, $larg, 168, $destaque ? null : 'FFFFFF', ['raio' => 8, 'sombra' => true] + ($destaque ? ['gradiente' => [self::NAVY2, self::NAVY, 45]] : ['borda' => self::LINHA]));
            $s->forma($x + 20, 152, 28, 4, $destaque ? self::TEAL_L : self::TEAL, ['raio' => 50]);
            $s->texto($x + 20, 164, $larg - 40, 20, mb_strtoupper($rotulo), ['tam' => 9.5, 'negrito' => true, 'cor' => $destaque ? self::TEAL_L : self::SUAVE, 'espaco' => 1.5]);
            $s->texto($x + 20, 188, $larg - 40, 44, $valor, ['tam' => mb_strlen($valor) > 17 ? 19 : 23, 'negrito' => true, 'cor' => $destaque ? 'FFFFFF' : self::TINTA, 'fonte' => 'Segoe UI Semibold', 'vertical' => 'ctr', 'encolher' => true]);
            $s->texto($x + 20, 234, $larg - 40, 20, (string) $extra, ['tam' => 10, 'cor' => $destaque ? self::CLARO : self::SUAVE]);

            if ($var !== null) {
                $this->chip($s, $x + 20, 262, $var, $destaque);
                if ($base !== null) {
                    $s->texto($x + 104, 262, $larg - 124, 22, $base, ['tam' => 9, 'cor' => $destaque ? self::CLARO : self::CLARO, 'vertical' => 'ctr']);
                }
            }
        }

        // destaques
        $destaques = $this->destaques($t);
        $s->texto(72, 324, 600, 26, 'Destaques do período', ['tam' => 15, 'negrito' => true, 'cor' => self::TINTA]);
        $y = 360;

        foreach (array_slice($destaques, 0, 6) as $i => [$icone, $titulo, $texto]) {
            $col = $i % 2;
            $lin = intdiv($i, 2);
            $x = 72 + $col * 580;
            $yy = $y + $lin * 92;
            $s->forma($x, $yy, 556, 78, 'FFFFFF', ['raio' => 10, 'borda' => self::LINHA]);
            $s->forma($x, $yy + 14, 4, 50, self::CATEGORICAS[$i % 6], ['raio' => 50]);
            $s->texto($x + 22, $yy + 10, 520, 20, mb_strtoupper($titulo), ['tam' => 9, 'negrito' => true, 'cor' => self::CATEGORICAS[$i % 6], 'espaco' => 1.5]);
            $s->texto($x + 22, $yy + 30, 520, 44, [$this->negritos($texto)], ['tam' => 11.5, 'cor' => self::TEXTO, 'entrelinhas' => 95]);
        }
    }

    /** @return array<int, array{0:string, 1:string, 2:string}> */
    private function destaques(array $t): array
    {
        $saida = [];
        $base = $this->base;
        $nomeBase = $base === 'vendas' ? 'das vendas' : 'do faturamento';

        if ($this->fAnt !== null) {
            $ant = Indicadores::totais($base, $this->fAnt);
            $var = Indicadores::variacao($t['valor'], $ant['valor']);

            if ($var !== null) {
                $saida[] = ['', 'Comparação anual', ($base === 'vendas' ? 'Vendas' : 'Faturamento') . ' **' . $this->pct($var, true) . '** sobre o mesmo período do ano anterior (' . $this->reais($ant['valor']) . ' → ' . $this->reais($t['valor']) . ').'];
            }
        }

        $cli = Indicadores::ranking($base, 'cliente', $this->f, 1);
        if ($cli !== []) {
            $saida[] = ['', 'Maior cliente', '**' . $cli[0]['nome'] . '**: ' . $this->reais($cli[0]['valor']) . ' (' . $this->pct($cli[0]['participacao']) . ' ' . $nomeBase . ').'];
        }

        $prod = Indicadores::ranking($base, 'produto', $this->f, 1);
        if ($prod !== []) {
            [$cod] = explode(' · ', (string) $prod[0]['nome'], 2);
            $saida[] = ['', 'Cabo mais vendido em valor', '**' . $cod . '**: ' . $this->reais($prod[0]['valor']) . ($this->volume($prod[0]['mt'], $prod[0]['kg']) !== '' ? ' · ' . $this->volume($prod[0]['mt'], $prod[0]['kg']) : '') . '.'];
        }

        $fam = Indicadores::ranking($base, 'familia', $this->f, 1);
        if ($fam !== []) {
            $saida[] = ['', 'Família líder', '**' . $fam[0]['nome'] . '**: ' . $this->pct($fam[0]['participacao']) . ' ' . $nomeBase . ' (' . $this->reais($fam[0]['valor']) . ').'];
        }

        $meses = Indicadores::mensal($base, $this->f);
        if (count($meses) > 1) {
            $melhor = null;
            foreach ($meses as $m => $r) {
                if ($melhor === null || (float) $r['valor'] > (float) $meses[$melhor]['valor']) {
                    $melhor = $m;
                }
            }
            $saida[] = ['', 'Melhor mês', '**' . self::mesTexto((string) $melhor, true) . '**: ' . $this->reais($meses[$melhor]['valor']) . '.'];
        }

        if (self::podeBase($this->usuario, 'vendas') && self::podeBase($this->usuario, 'faturamento') && Indicadores::temDocumentos('faturamento') && Indicadores::temRegra('faturamento') && Indicadores::temDocumentos('vendas')) {
            $pf = Indicadores::pedidosFaturados($this->f, 1)['resumo'];
            if ((int) $pf['pedidos'] > 0) {
                $saida[] = ['', 'Pedidos já faturados', '**' . $this->pct($pf['percentual']) . '** dos pedidos do período ' . '(' . $this->reais($pf['faturado']) . ' de ' . $this->reais($pf['pedido']) . ').'];
            }
        } else {
            $reg = Indicadores::ranking($base, 'regiao', $this->f, 1);
            if ($reg !== []) {
                $saida[] = ['', 'Região líder', '**' . $reg[0]['nome'] . '**: ' . $this->pct($reg[0]['participacao']) . ' ' . $nomeBase . '.'];
            }
        }

        return $saida;
    }

    private function evolucao(): void
    {
        $s = $this->novoSlide('Evolução mensal', ($this->base === 'vendas' ? 'Vendas' : 'Faturamento') . ' mês a mês');
        $meses = $this->mesesDoPeriodo();
        $atual = Indicadores::mensal($this->base, $this->f);
        $anterior = $this->fAnt !== null ? Indicadores::mensal($this->base, $this->fAnt) : [];

        if ($atual === []) {
            $this->semDados($s);

            return;
        }

        $cat = [];
        $vA = [];
        $vB = [];
        $linhas = [];

        foreach ($meses as $m) {
            $mAnt = (new DateTimeImmutable($m . '-01'))->modify('-1 year')->format('Y-m');
            $a = $atual[$m]['valor'] ?? null;
            $b = $anterior[$mAnt]['valor'] ?? null;
            $cat[] = self::mesTexto($m);
            $vA[] = $a;
            $vB[] = $b;
            $linhas[] = [self::mesTexto($m), [$this->reais($a), ['alinha' => 'r', 'negrito' => true, 'cor' => self::TINTA]], [$this->reais($b), ['alinha' => 'r', 'cor' => self::SUAVE]], $this->celulaVar(Indicadores::variacao($a, $b))];
        }

        $anoA = substr($this->op['de'], 0, 4) === substr($this->op['ate'], 0, 4) ? substr($this->op['de'], 0, 4) : 'Período';
        $anoB = $anoA !== 'Período' ? (string) ((int) $anoA - 1) : 'Ano anterior';
        $series = [[$anoA, $vA, self::TEAL]];
        if (array_filter($vB, static fn ($v) => $v !== null) !== []) {
            $series[] = [$anoB, $vB, 'CBD5E1'];
        }

        $poucos = count($meses) <= 13;
        $largGrafico = $poucos ? 660 : 1136;
        $s->forma(72, 128, $largGrafico, 520, 'FFFFFF', ['raio' => 3, 'borda' => self::LINHA]);
        $s->texto(96, 142, 400, 22, 'Valor sem IPI (R$)', ['tam' => 10, 'cor' => self::SUAVE]);
        $s->grafico(84, 164, $largGrafico - 24, 476, ['tipo' => 'coluna', 'categorias' => $cat, 'series' => $series, 'legenda' => count($series) > 1, 'posLegenda' => 't', 'espaco' => 45, 'formatoEixo' => '#,##0', 'tamEixo' => 9]);

        if ($poucos) {
            $s->tabela(756, 128, [['Mês', 104, 'l'], [$anoA, 128, 'r'], [$anoB, 124, 'r'], ['Var.', 96, 'r']], $linhas, ['altura' => min(36, 520 / (count($linhas) + 1)), 'tam' => count($linhas) > 9 ? 9 : 10, 'zebra' => true, 'margem' => 6]);
        }

        $tot = Indicadores::totais($this->base, $this->f);
        $nota = 'Total do período: ' . $this->reais($tot['valor']) . '.';
        if ($this->fAnt !== null) {
            $var = Indicadores::variacao($tot['valor'], Indicadores::totais($this->base, $this->fAnt)['valor']);
            $nota .= $var !== null ? ' Variação sobre o mesmo período do ano anterior: ' . $this->pct($var, true) . '.' : '';
        }
        $s->texto(72, 654, 1136, 20, $nota, ['tam' => 10, 'cor' => self::SUAVE]);
    }

    private function ranking(string $dim, string $titulo, string $kicker): void
    {
        $s = $this->novoSlide($kicker, $titulo . ' · top ' . $this->top);
        $linhas = Indicadores::ranking($this->base, $dim, $this->f, $this->top);

        if ($dim === 'grupo') {
            $linhas = array_values(array_filter($linhas, static fn ($l) => (string) $l['chave'] !== '0'));
        }

        if ($linhas === []) {
            $this->semDados($s, $dim === 'grupo' ? 'Nenhum cliente do período está associado a um grupo econômico.' : null);

            return;
        }

        $antes = $this->fAnt !== null ? Indicadores::porChave($this->base, $dim, $this->fAnt) : [];
        $total = Indicadores::totais($this->base, $this->f)['valor'];
        $max = max(array_map(static fn ($l) => (float) $l['valor'], $linhas)) ?: 1.0;
        $n = count($linhas);
        $alt = min(54, 516 / $n);
        $y0 = 132;

        $s->texto(88, $y0 - 6, 300, 16, mb_strtoupper(rtrim($kicker, 's')), ['tam' => 8.5, 'negrito' => true, 'cor' => self::CLARO, 'espaco' => 1.5]);
        $s->texto(626, $y0 - 6, 150, 16, 'VALOR · PART.', ['tam' => 8.5, 'negrito' => true, 'cor' => self::CLARO, 'espaco' => 1.5, 'alinha' => 'r']);
        $s->texto(780, $y0 - 6, 88, 16, 'VS ANO ANT.', ['tam' => 8.5, 'negrito' => true, 'cor' => self::CLARO, 'espaco' => 1, 'alinha' => 'ctr']);

        foreach ($linhas as $i => $l) {
            $y = $y0 + 14 + $i * $alt;
            [$nome, $sub] = array_pad(explode(' · ', (string) $l['nome'], 2), 2, '');
            if ($dim === 'cliente' || $dim === 'grupo' || $dim === 'vendedor' || $dim === 'familia' || $dim === 'uf') {
                [$nome, $sub] = [$sub !== '' ? $sub : $nome, $sub !== '' ? 'Código ' . $nome : ''];
            }
            $nome = mb_strimwidth($nome, 0, $n > 8 ? 40 : 44, '…');
            $detalhe = mb_strimwidth(trim(implode(' · ', array_filter([mb_strimwidth($sub, 0, 34, '…'), $this->volume($l['mt'], $l['kg']), $this->num((int) $l['docs']) . ($this->base === 'vendas' ? ' pedidos' : ' notas')]))), 0, 66, '…');
            $primeiro = $i === 0;

            if ($primeiro) {
                $s->forma(60, $y - 4, 812, $alt - 4, 'E6F6F4', ['raio' => 12]);
            } elseif ($i > 0) {
                $s->reta(88, $y - 4, 860, $y - 4, self::LINHA);
            }

            $circ = min(30, $alt - 16);
            $s->forma(68, $y + ($alt - 8 - $circ) / 2, $circ, $circ, null, ['forma' => 'ellipse', 'gradiente' => $primeiro ? [self::TEAL, self::SKY, 45] : [self::NAVY2, self::NAVY, 45]]);
            $s->texto(68, $y + ($alt - 8 - $circ) / 2, $circ, $circ, (string) ($i + 1), ['tam' => 10.5, 'negrito' => true, 'cor' => 'FFFFFF', 'alinha' => 'ctr', 'vertical' => 'ctr']);
            $s->texto(108, $y, 330, $alt * 0.5, $nome, ['tam' => $n > 8 ? 11 : 12, 'negrito' => true, 'cor' => self::TINTA, 'vertical' => 'b']);
            $s->texto(108, $y + $alt * 0.5 - 2, 330, $alt * 0.42, $detalhe, ['tam' => 8.5, 'cor' => self::SUAVE]);

            $larg = 170 * ((float) $l['valor'] / $max);
            $by = $y + ($alt - 8) / 2 - 4;
            $s->forma(448, $by, 170, 8, 'EEF2F6', ['raio' => 50]);
            $s->forma(448, $by, max(4, $larg), 8, null, ['raio' => 50, 'gradiente' => $primeiro ? [self::TEAL, self::TEAL_L, 0] : [self::SKY, '38BDF8', 0]]);

            $s->texto(626, $y, 150, $alt * 0.5, $this->reais($l['valor']), ['tam' => $n > 8 ? 11 : 12, 'negrito' => true, 'cor' => self::TINTA, 'alinha' => 'r', 'vertical' => 'b']);
            $s->texto(626, $y + $alt * 0.5 - 2, 150, $alt * 0.42, $this->pct($l['participacao']) . ' do total', ['tam' => 8.5, 'cor' => self::SUAVE, 'alinha' => 'r']);

            $ant = $antes[(string) $l['chave']]['valor'] ?? null;
            $var = $this->fAnt !== null ? ($ant === null ? 'novo' : Indicadores::variacao($l['valor'], $ant)) : null;
            if ($var !== null) {
                $this->chip($s, 780, $y + ($alt - 8) / 2 - 11, $var, false, 88);
            }
        }

        // painel lateral
        $soma = $this->soma(array_column($linhas, 'valor'));
        $partTop = Indicadores::percentual($soma, $total);
        $itens = [
            'Os **' . $n . ' maiores** somam **' . $this->pct($partTop) . '** ' . ($this->base === 'vendas' ? 'das vendas' : 'do faturamento') . ' do período.',
            'Total do período: **' . $this->reais($total) . '**.',
            'Líder: **' . $this->primeiroNome($linhas[0], $dim) . '**, com ' . $this->pct($linhas[0]['participacao']) . '.',
        ];
        if ($this->fAnt !== null) {
            $itens[] = '“Vs ano ant.” compara cada linha com o mesmo período do ano anterior; “novo” = sem valor no ano anterior.';
        }
        $this->cartaoEscuro($s, 900, 128, 308, 520, 'Leitura', $itens);
    }

    private function familias(): void
    {
        $s = $this->novoSlide('Famílias de produto', 'Participação por família');
        $todas = Indicadores::ranking($this->base, 'familia', $this->f, 500);

        if ($todas === []) {
            $this->semDados($s);

            return;
        }

        $total = Indicadores::totais($this->base, $this->f)['valor'];
        $principais = array_slice($todas, 0, 6);
        $resto = array_slice($todas, 6);
        $cat = array_map(static fn ($l) => (string) $l['nome'], $principais);
        $val = array_column($principais, 'valor');
        $cores = array_slice(self::CATEGORICAS, 0, count($principais));

        if ($resto !== []) {
            $outras = $this->soma(array_column($resto, 'valor'));
            $cat[] = 'Outras (' . count($resto) . ')';
            $val[] = $outras;
            $cores[] = 'CBD5E1';
        }

        $s->forma(72, 128, 440, 520, 'FFFFFF', ['raio' => 3, 'borda' => self::LINHA]);
        $s->grafico(92, 150, 400, 400, ['tipo' => 'rosca', 'categorias' => $cat, 'series' => [['Valor', $val]], 'cores' => $cores, 'furo' => 66]);
        $s->texto(192, 312, 200, 20, 'TOTAL', ['tam' => 9, 'negrito' => true, 'cor' => self::CLARO, 'alinha' => 'ctr', 'espaco' => 2]);
        $s->texto(162, 332, 260, 30, $this->reais($total), ['tam' => 15, 'negrito' => true, 'cor' => self::TINTA, 'alinha' => 'ctr', 'encolher' => true]);
        $s->texto(92, 566, 400, 70, 'Participação em valor (sem IPI). ' . ($resto !== [] ? 'As demais ' . count($resto) . ' famílias estão somadas em “Outras”.' : ''), ['tam' => 9.5, 'cor' => self::SUAVE, 'alinha' => 'ctr']);

        $linhas = [];
        foreach ($principais as $i => $l) {
            $linhas[] = [['      ' . $l['nome'], ['cor' => self::TINTA, 'negrito' => true]], [$this->reais($l['valor']), ['alinha' => 'r']], [$this->pct($l['participacao']), ['alinha' => 'r', 'negrito' => true, 'cor' => $cores[$i]]], [$this->volume($l['mt'], $l['kg']) ?: '—', ['alinha' => 'r', 'cor' => self::SUAVE]]];
        }
        if ($resto !== []) {
            $linhas[] = [['      Outras (' . count($resto) . ')', ['cor' => self::SUAVE]], [$this->reais($outras), ['alinha' => 'r']], [$this->pct(Indicadores::percentual($outras, $total)), ['alinha' => 'r', 'cor' => self::SUAVE]], ['—', ['alinha' => 'r', 'cor' => self::SUAVE]]];
        }

        $s->tabela(540, 128, [['Família', 250, 'l'], ['Valor', 170, 'r'], ['Part.', 80, 'r'], ['Volume', 168, 'r']], $linhas, ['altura' => 42, 'tam' => 11]);

        foreach ($cores as $i => $c) {
            $s->forma(552, 128 + 42 * ($i + 1) + 15, 12, 12, $c, ['raio' => 30]);
        }
    }

    private function regioes(): void
    {
        $s = $this->novoSlide('Regiões e estados', 'Onde vendemos');
        $regioes = array_values(array_filter(Indicadores::ranking($this->base, 'regiao', $this->f, 10), static fn ($l) => (string) $l['nome'] !== ''));
        $estados = Indicadores::ranking($this->base, 'uf', $this->f, $this->top);

        if ($estados === []) {
            $this->semDados($s);

            return;
        }

        $cores = array_slice(self::CATEGORICAS, 0, count($regioes));
        $s->forma(72, 128, 440, 520, 'FFFFFF', ['raio' => 3, 'borda' => self::LINHA]);
        $s->texto(96, 142, 400, 20, 'Participação por região (valor sem IPI)', ['tam' => 10, 'cor' => self::SUAVE]);

        if ($regioes !== []) {
            $s->grafico(112, 170, 360, 300, ['tipo' => 'rosca', 'categorias' => array_column($regioes, 'nome'), 'series' => [['Valor', array_column($regioes, 'valor')]], 'cores' => $cores, 'furo' => 62]);

            foreach ($regioes as $i => $r) {
                $y = 486 + $i * 30;
                $s->forma(104, $y + 7, 12, 12, $cores[$i], ['raio' => 30]);
                $s->texto(126, $y, 180, 26, (string) $r['nome'], ['tam' => 11, 'cor' => self::TINTA, 'vertical' => 'ctr']);
                $s->texto(300, $y, 190, 26, $this->pct($r['participacao']) . '  ·  ' . $this->reais($r['valor']), ['tam' => 10, 'cor' => self::TEXTO, 'alinha' => 'r', 'vertical' => 'ctr', 'encolher' => true]);
            }
        }

        $antes = $this->fAnt !== null ? Indicadores::porChave($this->base, 'uf', $this->fAnt) : [];
        $linhas = [];
        foreach ($estados as $i => $e) {
            $ant = $antes[(string) $e['chave']]['valor'] ?? null;
            $linhas[] = [[($i + 1) . 'º', ['cor' => self::CLARO]], [(string) $e['nome'], ['negrito' => true, 'cor' => self::TINTA]], (string) (Regioes::POR_UF[(string) $e['chave']] ?? '—'),
                [$this->reais($e['valor']), ['alinha' => 'r', 'negrito' => true, 'cor' => self::TINTA]], [$this->pct($e['participacao']), ['alinha' => 'r']],
                $this->fAnt !== null ? ($ant === null ? ['novo', ['alinha' => 'r', 'cor' => self::SKY]] : $this->celulaVar(Indicadores::variacao($e['valor'], $ant))) : ['—', ['alinha' => 'r']]];
        }

        $s->tabela(540, 128, [['#', 48, 'l'], ['UF', 70, 'l'], ['Região', 140, 'l'], ['Valor', 190, 'r'], ['Part.', 90, 'r'], ['Vs ano ant.', 130, 'r']], $linhas, ['altura' => min(42, 520 / (count($linhas) + 1)), 'tam' => 11, 'destaque' => 0, 'zebra' => true]);
    }

    private function comparativo(): void
    {
        $s = $this->novoSlide('Quedas e crescimentos', 'Clientes que mais mudaram de volume');

        if ($this->fAnt === null) {
            $this->semDados($s);

            return;
        }

        $p = ['atual' => [$this->f['de'], $this->f['ate']], 'anterior' => [$this->fAnt['de'], $this->fAnt['ate']]];
        $cfg = Inteligencia::config();
        $filtro = array_diff_key($this->f, ['de' => 1, 'ate' => 1]);
        $quedas = Inteligencia::consumo($this->base, 'cliente', 'queda', $filtro, $p, $cfg, 6);
        $cresc = Inteligencia::consumo($this->base, 'cliente', 'crescimento', $filtro, $p, $cfg, 6);

        foreach ([[$quedas, 'Maiores quedas', self::VERMELHO, 'FEF2F2', 72], [$cresc, 'Maiores crescimentos', self::VERDE, 'ECFDF5', 652]] as [$r, $titulo, $cor, $fundo, $x]) {
            $s->forma($x, 128, 556, 520, 'FFFFFF', ['raio' => 3, 'borda' => self::LINHA]);
            $s->forma($x, 128, 556, 52, $fundo, ['raio' => 3]);
            $s->forma($x, 128, 6, 52, $cor);
            $s->texto($x + 24, 128, 380, 52, $titulo, ['tam' => 15, 'negrito' => true, 'cor' => $cor, 'vertical' => 'ctr']);
            $s->texto($x + 330, 128, 206, 52, $r['total'] . ' no total', ['tam' => 10, 'cor' => self::SUAVE, 'alinha' => 'r', 'vertical' => 'ctr']);

            if ($r['linhas'] === []) {
                $s->texto($x + 24, 200, 508, 60, 'Nenhum cliente dentro dos critérios no período.', ['tam' => 12, 'cor' => self::SUAVE]);
                continue;
            }

            foreach ($r['linhas'] as $i => $l) {
                $y = 192 + $i * 74;
                if ($i > 0) {
                    $s->reta($x + 24, $y - 6, $x + 532, $y - 6, self::LINHA);
                }
                $un = ResumoGerencial::unidade($l['unidade']);
                $s->texto($x + 24, $y, 410, 24, mb_strimwidth((string) ($l['nome'] ?? '—'), 0, 40, '…'), ['tam' => 11.5, 'negrito' => true, 'cor' => self::TINTA]);
                $s->texto($x + 24, $y + 24, 400, 40, [
                    [[(string) $l['familia_nome'], ['negrito' => true, 'cor' => self::TEXTO]], [' · ' . $this->qtd($l['anterior']) . ' ' . $un . '  →  ' . $this->qtd($l['atual']) . ' ' . $un, ['cor' => self::SUAVE]]],
                    [['Diferença: ' . ($l['dif'] !== null && !str_starts_with((string) $l['dif'], '-') ? '+' : '') . $this->qtd($l['dif']) . ' ' . $un, ['cor' => self::CLARO]]],
                ], ['tam' => 9.5]);
                $this->chip($s, $x + 440, $y + 14, (string) $l['pct'], false, 96);
            }
        }

        $s->texto(72, 654, 1136, 20, 'Volume na mesma unidade, por cliente e família, ' . self::periodoTexto($p['atual'][0], $p['atual'][1]) . ' x ' . self::periodoTexto($p['anterior'][0], $p['anterior'][1])
            . '. Critérios da Inteligência Comercial: variação a partir de ' . Formato::valor($cfg['variacao_minima']) . '% e pelo menos R$ ' . Formato::valor($cfg['valor_minimo']) . ' no período de comparação.', ['tam' => 9, 'cor' => self::SUAVE]);
    }

    private function precos(): void
    {
        $s = $this->novoSlide('Preço praticado x tabela', 'Venda x tabela vigente no mês do pedido');

        if (!Indicadores::temDocumentos('vendas')) {
            $this->semDados($s, 'Ainda não há pedidos importados para comparar com a tabela.');

            return;
        }

        $sql = AnalisePrecos::linhas('vendas');
        $w = ' AND y.data_ref BETWEEN ? AND ?';
        $p = [$this->f['de'], $this->f['ate']];

        if (Indicadores::temRegra('vendas')) {
            $w .= " AND y.situacao IN (SELECT valor FROM regras_indicadores WHERE tipo = 'situacao_pedido' AND conta_nos_indicadores = 1)";
        }
        if (isset($this->f['uf'])) {
            $w .= ' AND y.uf = ?';
            $p[] = $this->f['uf'];
        }
        if (isset($this->f['grupo'])) {
            $w .= ' AND y.grupo_id = ?';
            $p[] = (int) $this->f['grupo'];
        }
        if (isset($this->f['familia'])) {
            $w .= ' AND y.familia_id = ?';
            $p[] = (int) $this->f['familia'];
        }

        $r = Indicadores::consultar("SELECT COUNT(*) AS itens, SUM(y.pct < 0) AS abaixo, SUM(y.pct > 0) AS acima, ROUND(SUM(y.valor), 2) AS valor, ROUND(SUM(y.valor_ref), 2) AS valor_ref,
                ROUND(SUM(y.valor) - SUM(y.valor_ref), 2) AS dif, ROUND((SUM(y.valor) - SUM(y.valor_ref)) / SUM(y.valor_ref) * 100, 2) AS pct
            FROM ($sql) y WHERE y.motivo IS NULL$w", $p)[0];
        $sem = (int) Indicadores::consultar("SELECT COUNT(*) AS n FROM ($sql) y WHERE y.motivo IS NOT NULL$w", $p)[0]['n'];

        if ((int) $r['itens'] === 0) {
            $this->semDados($s, 'Nenhum item do período pôde ser comparado com a tabela (por exemplo, sem tabela do mês ou ICMS não identificado).');

            return;
        }

        $cartoes = [
            ['Desvio geral sobre a tabela', $this->pct($r['pct'], true), $this->reais($r['dif']) . ' no período', true],
            ['Vendido', $this->reais($r['valor']), 'itens comparáveis', false],
            ['Pela tabela vigente', $this->reais($r['valor_ref']), 'com frete e PIS/COFINS quando se aplicam', false],
            ['Itens comparados', $this->num((int) $r['itens']), $r['abaixo'] . ' abaixo · ' . $r['acima'] . ' acima · ' . $sem . ' sem comparação', false],
        ];

        foreach ($cartoes as $i => [$rotulo, $valor, $extra, $escuro]) {
            $x = 72 + $i * 290;
            $s->forma($x, 128, 266, 118, $escuro ? null : 'FFFFFF', ['raio' => 8, 'sombra' => true] + ($escuro ? ['gradiente' => [self::NAVY2, self::NAVY, 45]] : ['borda' => self::LINHA]));
            $s->texto($x + 18, 142, 230, 18, mb_strtoupper($rotulo), ['tam' => 8.5, 'negrito' => true, 'cor' => $escuro ? self::TEAL_L : self::SUAVE, 'espaco' => 1]);
            $s->texto($x + 18, 162, 230, 40, $valor, ['tam' => 21, 'negrito' => true, 'cor' => $escuro ? (str_starts_with((string) $r['pct'], '-') ? 'FCA5A5' : '6EE7B7') : self::TINTA, 'vertical' => 'ctr', 'encolher' => true]);
            $s->texto($x + 18, 206, 230, 32, $extra, ['tam' => 9, 'cor' => $escuro ? self::CLARO : self::SUAVE]);
        }

        $itens = Indicadores::consultar("SELECT y.documento, DATE_FORMAT(y.data_ref, '%d/%m/%Y') AS data, y.cliente_codigo, y.cliente_nome, y.produto_codigo, y.competencia,
                ROUND(y.preco, 4) AS preco, ROUND(y.preco_ref, 4) AS preco_ref, ROUND(y.pct, 2) AS pct
            FROM ($sql) y WHERE y.motivo IS NULL AND y.pct < 0$w ORDER BY y.pct ASC, y.id LIMIT 8", $p);
        $s->texto(72, 266, 700, 24, 'Maiores descontos sobre a tabela', ['tam' => 14, 'negrito' => true, 'cor' => self::TINTA]);

        if ($itens === []) {
            $s->texto(72, 296, 1136, 30, 'Nenhum item do período saiu abaixo da tabela.', ['tam' => 12, 'cor' => self::SUAVE]);
        } else {
            $linhas = array_map(fn ($l) => [(string) $l['documento'], $l['data'], mb_strimwidth($l['cliente_codigo'] . ' · ' . $l['cliente_nome'], 0, 46, '…'), (string) $l['produto_codigo'],
                ['R$ ' . Formato::valor($l['preco'], 4), ['alinha' => 'r']], ['R$ ' . Formato::valor($l['preco_ref'], 4), ['alinha' => 'r', 'cor' => self::SUAVE]], TabelaPreco::competenciaTexto((string) $l['competencia']),
                [$this->pct($l['pct'], true), ['alinha' => 'r', 'negrito' => true, 'cor' => self::VERMELHO]]], $itens);
            $s->tabela(72, 298, [['Pedido', 90, 'l'], ['Data', 96, 'l'], ['Cliente', 330, 'l'], ['Produto', 170, 'l'], ['Vendido', 130, 'r'], ['Tabela', 130, 'r'], ['Tab.', 90, 'l'], ['%', 100, 'r']], $linhas, ['altura' => 36, 'tam' => 10, 'zebra' => true]);
        }

        $pedido = Indicadores::consultar("SELECT y.documento, pi.percentual_desconto AS pct FROM ($sql) y JOIN pedido_itens pi ON pi.id = y.id WHERE pi.percentual_desconto > 0$w ORDER BY pi.percentual_desconto DESC LIMIT 1", $p);
        $s->texto(72, 640, 1136, 34, 'Comparação item a item com a tabela da competência do pedido, na coluna do ICMS do item. ' . ($pedido !== []
            ? 'Maior % de desconto lançado no próprio pedido: ' . $this->pct($pedido[0]['pct']) . ' (pedido ' . $pedido[0]['documento'] . ').'
            : 'Nenhum item veio com % de desconto lançado no pedido.'), ['tam' => 9, 'cor' => self::SUAVE]);
    }

    private function carteira(): void
    {
        $s = $this->novoSlide('Pedidos x faturamento', 'O que já virou nota');

        if (!Indicadores::temDocumentos('vendas') || !Indicadores::temRegra('faturamento')) {
            $this->semDados($s, 'É preciso ter pedidos e notas importados, com as regras dos indicadores marcadas.');

            return;
        }

        $pf = Indicadores::pedidosFaturados($this->f, 7);
        $r = $pf['resumo'];

        if ((int) $r['pedidos'] === 0) {
            $this->semDados($s);

            return;
        }

        $saldoPositivo = (float) $r['saldo'] > 0 ? $r['saldo'] : '0';
        $s->forma(72, 128, 420, 520, 'FFFFFF', ['raio' => 3, 'borda' => self::LINHA]);
        $s->grafico(112, 150, 340, 300, ['tipo' => 'rosca', 'categorias' => ['Faturado', 'Saldo a faturar'], 'series' => [['Valor', [$r['faturado'], $saldoPositivo]]], 'cores' => [self::TEAL, self::AMBAR], 'furo' => 70]);
        $s->texto(162, 268, 240, 34, $this->pct($r['percentual']), ['tam' => 24, 'negrito' => true, 'cor' => self::TINTA, 'alinha' => 'ctr']);
        $s->texto(162, 302, 240, 20, 'FATURADO', ['tam' => 9, 'negrito' => true, 'cor' => self::CLARO, 'alinha' => 'ctr', 'espaco' => 2]);

        $lista = [
            ['Pedidos do período', $this->reais($r['pedido']), $this->num((int) $r['pedidos']) . ' pedidos', self::NAVY],
            ['Já faturado', $this->reais($r['faturado']), 'notas ligadas aos pedidos', self::TEAL],
            ['Saldo a faturar', $this->reais($r['saldo']), $r['sem_nota'] . ' sem nota · ' . $r['parciais'] . ' parciais · ' . $r['completos'] . ' completos', self::AMBAR],
        ];

        foreach ($lista as $i => [$rot, $val, $ext, $cor]) {
            $y = 466 + $i * 58;
            $s->forma(96, $y + 6, 4, 40, $cor, ['raio' => 50]);
            $s->texto(112, $y, 200, 18, mb_strtoupper($rot), ['tam' => 8.5, 'negrito' => true, 'cor' => self::SUAVE, 'espaco' => 1]);
            $s->texto(112, $y + 16, 360, 24, $val, ['tam' => 14, 'negrito' => true, 'cor' => self::TINTA]);
            $s->texto(112, $y + 38, 360, 16, $ext, ['tam' => 8.5, 'cor' => self::CLARO]);
        }

        $s->texto(524, 128, 680, 24, 'Maiores saldos a faturar', ['tam' => 14, 'negrito' => true, 'cor' => self::TINTA]);
        $linhas = array_map(fn ($l) => [(string) $l['doc'], date('d/m/Y', (int) strtotime((string) $l['data'])), mb_strimwidth($l['cliente_codigo'] . ' · ' . $l['cliente_nome'], 0, 24, '…'),
            [$this->reais($l['pedido']), ['alinha' => 'r']], [$this->reais($l['faturado']), ['alinha' => 'r', 'cor' => self::SUAVE]], [$this->reais($l['saldo']), ['alinha' => 'r', 'negrito' => true, 'cor' => self::COBRE]]], $pf['pedidos']);

        if ($linhas === []) {
            $s->texto(524, 160, 680, 30, 'Todos os pedidos do período já foram faturados.', ['tam' => 12, 'cor' => self::SUAVE]);
        } else {
            $s->tabela(524, 162, [['Pedido', 62, 'l'], ['Data', 84, 'l'], ['Cliente', 180, 'l'], ['Pedido R$', 124, 'r'], ['Faturado', 112, 'r'], ['Saldo', 122, 'r']], $linhas, ['altura' => 40, 'tam' => 9, 'zebra' => true, 'margem' => 6]);
        }

        $s->texto(524, 640, 684, 34, 'Faturado = notas (NOPs que contam) ligadas aos pedidos do período, em qualquer data.', ['tam' => 9, 'cor' => self::SUAVE]);
    }

    private function encerramento(): void
    {
        $s = $this->pptx->slide(self::NAVY)->fundoGradiente('061219', '0B2A36', 60);
        $this->cabos($s, 0.6);
        $s->texto(72, 200, 800, 30, 'NEOCABLE INTELLIGENCE', ['tam' => 12, 'negrito' => true, 'cor' => self::TEAL_L, 'espaco' => 4]);
        $s->texto(72, 232, 900, 90, 'Obrigado.', ['tam' => 54, 'negrito' => true, 'cor' => 'FFFFFF', 'fonte' => 'Segoe UI Semibold']);
        $s->forma(72, 334, 88, 4, null, ['gradiente' => [self::TEAL_L, self::AMBAR, 0]]);
        $s->texto(72, 356, 700, 30, $this->titulo . ' · ' . $this->periodoTexto, ['tam' => 16, 'cor' => self::CLARO]);

        $s->forma(72, 470, 1136, 168, 'FFFFFF@5', ['raio' => 6, 'borda' => 'FFFFFF@12']);
        $s->texto(96, 486, 400, 20, 'NOTAS SOBRE OS NÚMEROS', ['tam' => 9, 'negrito' => true, 'cor' => self::AMBAR, 'espaco' => 2]);
        $s->texto(96, 510, 1090, 120, [
            'Valores sem IPI, exatos, calculados no NeoCable Intelligence a partir dos relatórios importados do UNO.',
            'Vendas = pedidos pela data de abertura; faturamento = notas pela data de faturamento. Contam só as situações de pedido e NOPs marcadas nas Regras dos indicadores.',
            'Comparações com o mesmo período do ano anterior. ' . $this->escopoTexto() . '.',
            'Gerado em ' . date('d/m/Y \à\s H:i') . ' por ' . $this->usuario->nome . '.',
        ], ['tam' => 10.5, 'cor' => 'CBD5E1', 'marcador' => true, 'corMarcador' => self::TEAL_L, 'antes' => 3]);
    }

    // --- pecas de layout -----------------------------------------------------------

    private function novoSlide(string $kicker, string $titulo): PptxSlide
    {
        $this->pagina++;
        $s = $this->pptx->slide(self::FUNDO);

        // faixa de cabos discreta no topo direito
        $s->curva([[860, 0], [960, 40, 1060, 10, 1280, 70]], self::TEAL . '@18', 2);
        $s->curva([[940, 0], [1020, 30, 1140, 0, 1280, 36]], self::AMBAR . '@20', 1.5);

        $s->forma(48, 46, 6, 54, null, ['raio' => 50, 'gradiente' => [self::TEAL_L, self::SKY, 90]]);
        $s->texto(68, 40, 700, 20, mb_strtoupper($kicker), ['tam' => 10, 'negrito' => true, 'cor' => self::TEAL, 'espaco' => 2]);
        $s->texto(68, 60, 820, 46, $titulo, ['tam' => 26, 'negrito' => true, 'cor' => self::TINTA, 'fonte' => 'Segoe UI Semibold']);
        $s->texto(912, 52, 296, 32, $this->periodoTexto, ['tam' => 10.5, 'cor' => self::TEXTO, 'alinha' => 'ctr', 'vertical' => 'ctr', 'fundo' => 'FFFFFF', 'borda' => self::LINHA, 'raio' => 50]);

        $s->reta(48, 686, 1232, 686, self::LINHA);
        $s->texto(48, 692, 600, 20, 'NeoCable Intelligence  ·  ' . $this->titulo . '  ·  Confidencial', ['tam' => 8.5, 'cor' => self::CLARO]);
        $s->texto(1132, 692, 100, 20, sprintf('%02d', $this->pagina + 1), ['tam' => 9, 'negrito' => true, 'cor' => self::TEAL, 'alinha' => 'r']);

        return $s;
    }

    /** Cabos estilizados (curvas) para capa e encerramento. */
    private function cabos(PptxSlide $s, float $forca): void
    {
        $a = static fn (int $v): string => (string) max(4, (int) round($v * $forca));
        $s->curva([[-20, 560], [260, 470, 420, 700, 760, 600], [1000, 530, 1120, 640, 1300, 560]], self::TEAL_L . '@' . $a(30), 3);
        $s->curva([[-20, 600], [300, 520, 460, 730, 800, 640], [1040, 570, 1160, 680, 1300, 610]], self::SKY . '@' . $a(26), 2);
        $s->curva([[-20, 640], [320, 600, 520, 740, 860, 680], [1080, 630, 1180, 700, 1300, 660]], self::AMBAR . '@' . $a(30), 2);
        $s->curva([[-20, 120], [240, 60, 520, 200, 820, 110], [1000, 60, 1140, 100, 1300, 60]], self::TEAL_L . '@' . $a(12), 1.5);
    }

    /** Cartao escuro com titulo e itens (aceita **negrito**). */
    private function cartaoEscuro(PptxSlide $s, float $x, float $y, float $w, float $h, string $titulo, array $itens): void
    {
        $s->forma($x, $y, $w, $h, null, ['raio' => 4, 'gradiente' => [self::NAVY2, self::NAVY, 60], 'sombra' => true, 'sombraAlfa' => 18]);
        $s->curva([[$x, $y + $h - 70], [$x + $w * 0.3, $y + $h - 120, $x + $w * 0.6, $y + $h - 10, $x + $w, $y + $h - 60]], self::TEAL_L . '@25', 2);
        $s->curva([[$x, $y + $h - 50], [$x + $w * 0.35, $y + $h - 95, $x + $w * 0.65, $y + $h, $x + $w, $y + $h - 40]], self::AMBAR . '@25', 1.5);
        $s->texto($x + 24, $y + 22, $w - 48, 20, mb_strtoupper($titulo), ['tam' => 9.5, 'negrito' => true, 'cor' => self::TEAL_L, 'espaco' => 2]);
        $pars = [];

        foreach ($itens as $t) {
            $pars[] = $this->negritos($t, 'FFFFFF') + ['_p' => ['marcador' => true]];
        }

        $s->texto($x + 24, $y + 52, $w - 48, $h - 140, $pars, ['tam' => 11.5, 'cor' => 'CBD5E1', 'corMarcador' => self::TEAL_L, 'antes' => 9, 'entrelinhas' => 105]);
    }

    /** Selo de variacao: verde/vermelho com seta; "novo" em azul. */
    private function chip(PptxSlide $s, float $x, float $y, string $var, bool $escuro = false, float $w = 76): void
    {
        if ($var === 'novo') {
            $s->texto($x, $y, $w, 22, 'novo', ['tam' => 9, 'negrito' => true, 'cor' => self::SKY, 'fundo' => 'E0F2FE', 'raio' => 50, 'alinha' => 'ctr', 'vertical' => 'ctr']);

            return;
        }

        $neg = str_starts_with($var, '-');
        $zero = (float) $var == 0.0;
        $cor = $zero ? self::SUAVE : ($neg ? self::VERMELHO : self::VERDE);
        $fundo = $zero ? 'F1F5F9' : ($neg ? 'FEE2E2' : 'D1FAE5');

        if ($escuro) {
            $cor = $zero ? 'CBD5E1' : ($neg ? 'FCA5A5' : '6EE7B7');
            $fundo = 'FFFFFF@10';
        }

        $s->texto($x, $y, $w, 22, ($zero ? '' : ($neg ? '▼ ' : '▲ ')) . $this->pct($var, true), ['tam' => mb_strlen($var) > 7 ? 8 : 8.5, 'negrito' => true, 'cor' => $cor, 'fundo' => $fundo, 'raio' => 50, 'alinha' => 'ctr', 'vertical' => 'ctr']);
    }

    private function celulaVar(?string $v): array
    {
        if ($v === null) {
            return ['—', ['alinha' => 'r', 'cor' => self::CLARO]];
        }

        return [$this->pct($v, true), ['alinha' => 'r', 'negrito' => true, 'cor' => str_starts_with($v, '-') ? self::VERMELHO : ((float) $v == 0.0 ? self::SUAVE : self::VERDE)]];
    }

    private function semDados(PptxSlide $s, ?string $texto = null): void
    {
        $s->forma(72, 128, 1136, 520, 'FFFFFF', ['raio' => 3, 'borda' => self::LINHA, 'tracejada' => true]);
        $s->texto(72, 330, 1136, 30, 'Sem dados para mostrar', ['tam' => 18, 'negrito' => true, 'cor' => self::SUAVE, 'alinha' => 'ctr']);
        $s->texto(172, 366, 936, 50, $texto ?? 'Não há movimento no período e nos filtros escolhidos.', ['tam' => 12, 'cor' => self::CLARO, 'alinha' => 'ctr']);
    }

    /** "texto com **negrito**" -> trechos. */
    private function negritos(string $t, string $corNegrito = self::TINTA): array
    {
        $trechos = [];

        foreach (explode('**', $t) as $i => $parte) {
            if ($parte !== '') {
                $trechos[] = [$parte, $i % 2 === 1 ? ['negrito' => true, 'cor' => $corNegrito] : []];
            }
        }

        return $trechos;
    }

    private function primeiroNome(array $l, string $dim): string
    {
        [$a, $b] = array_pad(explode(' · ', (string) $l['nome'], 2), 2, '');

        return in_array($dim, ['cliente'], true) && $b !== '' ? $b : $a;
    }

    // --- numeros e textos ------------------------------------------------------------

    private function reais(?string $v): string
    {
        return $v === null ? '—' : 'R$ ' . Formato::valor($v);
    }

    private function pct(?string $v, bool $sinal = false): string
    {
        if ($v === null) {
            return '—';
        }

        return ($sinal && !str_starts_with($v, '-') && (float) $v != 0.0 ? '+' : '') . Formato::valor($v) . '%';
    }

    private function num(int $n): string
    {
        return number_format($n, 0, ',', '.');
    }

    /** Quantidade exata sem zeros a direita. */
    private function qtd(?string $v): string
    {
        if ($v === null) {
            return '0';
        }

        $f = Formato::valor(ltrim($v, '+'), 3);

        return str_contains($f, ',') ? rtrim(rtrim($f, '0'), ',') : $f;
    }

    private function volume(?string $mt, ?string $kg): string
    {
        $partes = [];

        if ($mt !== null && (float) $mt != 0.0) {
            $partes[] = $this->qtd($mt) . ' m';
        }

        if ($kg !== null && (float) $kg != 0.0) {
            $partes[] = $this->qtd($kg) . ' kg';
        }

        return implode(' + ', $partes);
    }

    private function km(?string $mt): ?string
    {
        if ($mt === null || (float) $mt == 0.0) {
            return null;
        }

        $km = (string) Indicadores::consultar('SELECT CAST(? AS DECIMAL(30,6)) / 1000 AS km', [$mt])[0]['km'];

        return '= ' . $this->qtd($km) . ' km de cabo';
    }

    /** Soma exata (DECIMAL no banco). */
    private function soma(array $valores): string
    {
        $valores = array_values(array_map(static fn ($v) => (string) ($v ?? '0'), $valores));

        if ($valores === []) {
            return '0.00';
        }

        $stmt = Database::connection()->prepare('SELECT ROUND(' . implode(' + ', array_fill(0, count($valores), 'CAST(? AS DECIMAL(30,6))')) . ', 2)');
        $stmt->execute($valores);

        return (string) $stmt->fetchColumn();
    }

    /** @return array<int, string> 'YYYY-MM' de cada mes do periodo */
    private function mesesDoPeriodo(): array
    {
        $m = new DateTimeImmutable(substr($this->op['de'], 0, 7) . '-01');
        $fim = substr($this->op['ate'], 0, 7);
        $saida = [];

        while ($m->format('Y-m') <= $fim && count($saida) < 60) {
            $saida[] = $m->format('Y-m');
            $m = $m->modify('+1 month');
        }

        return $saida;
    }

    private const MESES = [1 => 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
    private const MESES_LONGOS = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    private static function mesTexto(string $ym, bool $longo = false): string
    {
        $m = (int) substr($ym, 5, 2);

        return $longo ? ucfirst(self::MESES_LONGOS[$m]) . '/' . substr($ym, 0, 4) : self::MESES[$m] . '/' . substr($ym, 2, 2);
    }

    /** "Ano de 2026", "Novembro de 2026", "1º trimestre de 2026" ou "01/03/2026 a 19/12/2026". */
    public static function periodoTexto(string $de, string $ate): string
    {
        $d = new DateTimeImmutable($de);
        $a = new DateTimeImmutable($ate);
        $fimMes = $a->format('Y-m-t') === $a->format('Y-m-d');

        if ($d->format('d') === '01' && $fimMes && $d->format('Y') === $a->format('Y')) {
            $md = (int) $d->format('n');
            $ma = (int) $a->format('n');

            if ($md === 1 && $ma === 12) {
                return 'Ano de ' . $d->format('Y');
            }
            if ($md === $ma) {
                return ucfirst(self::MESES_LONGOS[$md]) . ' de ' . $d->format('Y');
            }
            if ($ma - $md === 2 && $md % 3 === 1) {
                return intdiv($ma, 3) . 'º trimestre de ' . $d->format('Y');
            }
            if ($ma - $md === 5 && ($md === 1 || $md === 7)) {
                return ($md === 1 ? '1º' : '2º') . ' semestre de ' . $d->format('Y');
            }

            return ucfirst(self::MESES_LONGOS[$md]) . ' a ' . self::MESES_LONGOS[$ma] . ' de ' . $d->format('Y');
        }

        return $d->format('d/m/Y') . ' a ' . $a->format('d/m/Y');
    }

    private function escopoTexto(): string
    {
        $partes = [$this->base === 'vendas' ? 'Base: vendas (pedidos)' : 'Base: faturamento (notas)'];

        if (isset($this->f['uf'])) {
            $partes[] = 'UF ' . $this->f['uf'];
        }

        if (isset($this->f['grupo'])) {
            $nome = Indicadores::consultar('SELECT nome FROM grupos_economicos WHERE id = ?', [(int) $this->f['grupo']])[0]['nome'] ?? null;
            $partes[] = 'grupo ' . ($nome ?? $this->f['grupo']);
        }

        if (isset($this->f['familia'])) {
            $nome = Indicadores::consultar("SELECT COALESCE(nome_exibicao, TRIM(CONCAT(subgrupo_02, ' ', secao))) AS nome FROM familias WHERE id = ?", [(int) $this->f['familia']])[0]['nome'] ?? null;
            $partes[] = 'família ' . ($nome ?? $this->f['familia']);
        }

        return implode(' · ', $partes) . ' · valores sem IPI';
    }
}
