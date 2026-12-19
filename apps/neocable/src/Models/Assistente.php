<?php

declare(strict_types=1);

namespace Neo\Models;

use DateTimeImmutable;
use Neo\Core\Database;
use Neo\Core\Formato;
use Neo\Core\Linguagem;
use Neo\Core\Menu;
use Neo\Core\Regioes;

/**
 * Neozin - assistente do sistema. Entende a pergunta escrita de varios
 * jeitos (sinonimos, erros de digitacao, datas em portugues) e responde
 * SOMENTE com consultas prontas do sistema: os numeros vem do banco, com
 * as mesmas regras do dashboard e da analise de precos. Nada e enviado
 * para fora do servidor.
 *
 * Cada resposta respeita as permissoes do usuario (quem nao ve o
 * faturamento nao recebe resposta sobre faturamento).
 *
 * Desconto (regra do gestor): duas leituras, mostradas juntas -
 *  1. "% Desconto" informado no item do pedido;
 *  2. preco da venda x tabela de precos vigente no mes de abertura do
 *     pedido (mesma conta da tela Analise de precos > Tabela x Venda:
 *     coluna do ICMS, frete CIF do cliente e PIS/COFINS).
 */
final class Assistente
{
    private const DIMENSOES = [
        'cliente' => ['cliente', 'clientes'],
        'produto' => ['produto', 'produtos'],
        'familia' => ['família', 'famílias'],
        'grupo' => ['grupo econômico', 'grupos econômicos'],
        'uf' => ['estado', 'estados'],
        'regiao' => ['região', 'regiões'],
        'vendedor' => ['vendedor', 'vendedores'],
    ];

    private const UF_NOMES = [
        'rio grande do sul' => 'RS', 'rio grande do norte' => 'RN', 'mato grosso do sul' => 'MS', 'mato grosso' => 'MT',
        'sao paulo' => 'SP', 'rio de janeiro' => 'RJ', 'minas gerais' => 'MG', 'espirito santo' => 'ES', 'parana' => 'PR',
        'santa catarina' => 'SC', 'goias' => 'GO', 'distrito federal' => 'DF', 'brasilia' => 'DF', 'bahia' => 'BA',
        'sergipe' => 'SE', 'alagoas' => 'AL', 'pernambuco' => 'PE', 'paraiba' => 'PB', 'ceara' => 'CE', 'piaui' => 'PI',
        'maranhao' => 'MA', 'tocantins' => 'TO', 'estado do para' => 'PA', 'amapa' => 'AP', 'amazonas' => 'AM',
        'roraima' => 'RR', 'rondonia' => 'RO', 'acre' => 'AC',
    ];

    /** Siglas que tambem sao palavras: so contam depois de "estado"/"uf" (ou em maiusculas). */
    private const UF_AMBIGUAS = ['SE', 'ES', 'TO', 'MA', 'PA', 'AL', 'PE', 'CE', 'AM', 'AC', 'PI', 'GO'];

    /** Palavras que nunca sao nome de cliente. */
    private const NAO_NOME = [
        'que', 'comprou', 'compra', 'compram', 'compraram', 'comprava', 'mais', 'menos', 'com', 'tem', 'teve', 'foi', 'e', 'esta',
        'ficou', 'faturou', 'faturado', 'maior', 'menor', 'top', 'ranking', 'novo', 'novos', 'ativo', 'ativos', 'quem', 'qual',
        'quais', 'por', 'cabo', 'cabos', 'produto', 'produtos', 'familia', 'familias', 'vendas', 'venda', 'faturamento',
        'pedido', 'pedidos', 'nota', 'notas', 'desconto', 'descontos', 'metros', 'kg', 'valor', 'total', 'hoje', 'ontem',
        'ele', 'ela', 'eles', 'elas', 'isso', 'esse', 'essa', 'este', 'esta', 'nosso', 'nossa', 'nossos', 'mes', 'ano', 'semana',
        'todos', 'todas', 'cada', 'um', 'uma', 'o', 'a', 'os', 'as', 'do', 'da', 'de', 'no', 'na', 'em', 'para', 'sem',
        'grupo', 'estado', 'regiao', 'vendedor', 'tabela', 'preco', 'precos', 'mais vendido', 'proposta', 'propostas',
        'campeao', 'campea', 'campeoes', 'lider', 'destaque', 'principal', 'principais', 'melhor', 'melhores', 'pior', 'piores',
        'caiu', 'cairam', 'cresceu', 'cresceram', 'subiu', 'subiram', 'aumentou', 'diminuiu', 'perdemos', 'perdeu', 'sumiu', 'sumiram',
        'compraram', 'compram', 'deixou', 'deixaram', 'parou', 'pararam', 'voltou', 'novos', 'inativo', 'inativos', 'sem',
    ];

    private DateTimeImmutable $hoje;

    /** @var array<string, string> rotulos dos filtros usados (para dizer na resposta) */
    private array $rotulosFiltro = [];

    /** @var array<int, string> avisos para mostrar junto da resposta */
    private array $avisos = [];

    public function __construct(private readonly Usuario $usuario, ?string $hoje = null)
    {
        $this->hoje = new DateTimeImmutable($hoje ?? date('Y-m-d'));
    }

    /**
     * Responde uma pergunta. $contexto = o que veio da resposta anterior
     * (permite "e no ano passado?").
     * @return array{blocos: array<int, array>, sugestoes: array<int, string>, acao: ?string, contexto: array}
     */
    public function responder(string $pergunta, array $contexto = []): array
    {
        $pergunta = mb_substr(trim($pergunta), 0, 300);
        $original = Linguagem::semAcentos($pergunta);
        $n = Linguagem::normalizar($pergunta);
        $t = Linguagem::corrigir($n);

        if ($t === '') {
            return $this->resposta([$this->texto('Pode perguntar! Por exemplo: **qual o maior cliente do mês?**')], $this->sugestoesIniciais());
        }

        // conversa
        if (preg_match('/^(oi+|ola|opa|eai|e ai|bom dia|boa tarde|boa noite|hello|hey|salve|fala|alo)( neozin)?$/', $t)) {
            $hora = (int) date('G');
            $saudacao = $hora < 12 ? 'Bom dia' : ($hora < 18 ? 'Boa tarde' : 'Boa noite');

            return $this->resposta([$this->texto($saudacao . ', ' . $this->primeiroNome() . '! Eu sou o **Neozin**, o assistente da NeoCable. Pergunte sobre vendas, faturamento, clientes, cabos, descontos, preços ou como usar o sistema.')], $this->sugestoesIniciais());
        }

        if (preg_match('/^(muito )?(obrigad[oa]|valeu|brigad[oa]|show|perfeito|otimo|top|beleza|blz|ok|certo|entendi|massa|legal)( (neozin|demais|mesmo))?$/', $t)) {
            return $this->resposta([$this->texto('Por nada! Se precisar, é só chamar. ⚡')], $this->sugestoesIniciais());
        }

        if (preg_match('/\b(tutorial|tour|passo a passo|apresenta(cao|r)? o sistema|me (mostra|mostre|apresenta) o sistema|guia do sistema|como funciona o sistema)\b/', $t)) {
            return $this->resposta([$this->texto('Bora lá! Vou te mostrar o sistema passo a passo. 🔌')], [], 'tutorial');
        }

        if (preg_match('/\b(o que (voce|vcs?) (sabe|faz|pode|consegue|responde)|^ajuda$|^help$|comandos|exemplos?( de perguntas?)?$|quem (e|eh) (voce|o neozin)|seu nome|^neozin$)\b/', $t)) {
            return $this->capacidades();
        }

        // "como faço...", "onde vejo..." (mas "como foi o faturamento" e pergunta de numero)
        if (preg_match('/^(como|onde|aonde|em que tela|qual tela|o que (e|eh|significa)|pra que serve|para que serve|cade|da pra|tem como|consigo)\b/', $t)
            && !preg_match('/^como (foi|esta|estao|anda|andam|ficou|ficaram|vai|vao|estamos)\b/', $t)
            && !preg_match('/\b(maior|maiores|quanto|quantos|quantas|top|ranking|mais vendid)/', $t)) {
            $r = $this->comoFazer($t);

            if ($r !== null) {
                return $r;
            }
        }

        // mercado: dolar, aluminio/cobre e noticias (nao dependem das vendas)
        $mercado = $this->mercado($t);

        if ($mercado !== null) {
            return $mercado;
        }

        if (preg_match('/\b(ger\w*|montar?|fazer?|cria\w*|quero)\b.*\b(apresentac\w*|powerpoint|pptx|slides?)\b|\b(powerpoint|pptx)\b/', $t)) {
            $r = $this->comoFazer('apresentacao');

            if ($r !== null) {
                return $r;
            }
        }

        $slots = $this->extrair($t, $n, $original);
        $intencao = $this->intencao($t, $slots);

        // pergunta de continuacao: "e no ano passado?", "e em metros?", "e os 10 maiores?"
        $continuacao = preg_match('/^(e|agora|e se|entao|tambem)\b/', $t)
            || ($slots['tem_algo'] && $slots['dimensao'] === null && count(explode(' ', $t)) <= 6);

        if ($intencao === null && $contexto !== [] && isset($contexto['intencao']) && $continuacao) {
            $intencao = (string) $contexto['intencao'];
            $slots = $this->juntar((array) ($contexto['slots'] ?? []), $slots);
        }

        if ($intencao === null) {
            return $this->naoEntendi($t);
        }

        try {
            return $this->executar($intencao, $slots);
        } catch (\PDOException) {
            return $this->resposta([$this->texto('Não consegui consultar o banco agora. Tente de novo em instantes.')], []);
        }
    }

    // --- leitura da pergunta -------------------------------------------------

    /** Base, ordem, limite, periodo e filtros citados. */
    private function extrair(string $t, string $n, string $original): array
    {
        $s = ['base' => null, 'ordem' => null, 'limite' => null, 'asc' => false, 'dimensao' => null, 'periodo' => null, 'filtros' => [], 'rotulos' => [], 'tem_algo' => false, 'nao_achou' => null];
        $resto = ' ' . preg_replace('/(\d) ?kv\b/', '$1kv', $n) . ' ';

        if (preg_match('/\b(fatur\w*|notas?|nota fiscal|notas fiscais)\b/', $t) && preg_match('/\b(vend\w*|pedidos?)\b/', $t) && preg_match('/\b(vendas|pedidos) e (o )?fatur|fatur\w* e (as )?vendas|\bambos\b|os dois/', $t)) {
            $s['base'] = 'ambos';
        } elseif (preg_match('/\b(fatur\w*|notas?|notas fiscais|nota fiscal|emitid[oa]s? nota)\b/', $t)) {
            $s['base'] = 'faturamento';
        } elseif (preg_match('/\b(vendas|venda|vendemos|vendeu|vendido|vendida|pedidos?|carteira)\b/', $t)) {
            $s['base'] = 'vendas';
            // "vendido"/"vendas" no sentido comum; so "pedido" fixa a base de pedidos
            $s['base_fixa'] = (bool) preg_match('/\bpedidos?\b|\bcarteira\b/', $t);
        }

        $periodo = Linguagem::periodo($t, $this->hoje);

        if ($periodo !== null) {
            $s['periodo'] = $periodo;

            foreach ($periodo['trechos'] as $tr) {
                $resto = str_replace(' ' . $tr . ' ', ' ', $resto);
            }
        }

        // cliente citado pelo nome completo ("equatorial goias"): antes de UF/regiao/grupo
        $clienteCedo = $this->clienteCitado($resto);

        if ($clienteCedo !== null && $clienteCedo['ids'] !== [] && !isset(self::UF_NOMES[$clienteCedo['nome']])
            && !in_array($clienteCedo['nome'], ['norte', 'nordeste', 'sul', 'sudeste', 'centro oeste', 'exterior'], true)) {
            $s['filtros']['clientes'] = $clienteCedo['ids'];
            $s['rotulos']['cliente'] = $this->rotuloClientes($clienteCedo['ids'], $clienteCedo['nome']);
            $resto = str_replace(' ' . $clienteCedo['nome'] . ' ', ' ', $resto);
        }

        // UF (nome por extenso, sigla em maiusculas ou depois de "estado"/"uf"/"em")
        foreach (self::UF_NOMES as $nome => $uf) {
            if (str_contains($resto, ' ' . $nome . ' ')) {
                $s['filtros']['uf'] = $uf;
                $resto = str_replace(' ' . $nome . ' ', ' ', $resto);
                break;
            }
        }

        if (!isset($s['filtros']['uf'])) {
            $siglas = implode('|', array_keys(Regioes::POR_UF));

            if (preg_match('/\b(?:estado|uf|estado de|estado do|estado da)\s+(' . strtolower($siglas) . ')\b/', $n, $m)
                || preg_match('/\b(?:em|no|na|do|da|de|para|pro|pra)\s+(' . $siglas . ')\b/', $original, $m)
                || preg_match('/\b(?:em|no|na|do|da|para|pro|pra)\s+(' . strtolower(implode('|', array_diff(array_keys(Regioes::POR_UF), self::UF_AMBIGUAS, ['EX']))) . ')\b/', $n, $m)) {
                $uf = strtoupper($m[1]);

                if (!($uf === 'MT' && preg_match('/\b(metros?|metragem)\b/', $t))) {
                    $s['filtros']['uf'] = $uf;
                    $resto = preg_replace('/\s' . strtolower($m[1]) . '\s/', ' ', $resto, 1) ?? $resto;
                }
            }
        }

        if (isset($s['filtros']['uf'])) {
            $s['rotulos']['uf'] = 'no estado ' . $s['filtros']['uf'];
        }

        // ordem: valor (padrao), metros ou quilos
        if (preg_match('/\b(metros?|metragem|mts?|quilometros?|km)\b/', $t) && !(isset($s['filtros']['uf']) && $s['filtros']['uf'] === 'MT' && !preg_match('/\b(metros?|metragem)\b/', $t))) {
            $s['ordem'] = 'mt';
        } elseif (preg_match('/\b(kg|kgs|quilos?|kilos?|peso|toneladas?)\b/', $t)) {
            $s['ordem'] = 'kg';
        } elseif (preg_match('/\b(valor|reais|faturamento em r|dinheiro|r\$)/', $t)) {
            $s['ordem'] = 'valor';
        }

        // regiao
        if (!isset($s['filtros']['uf']) && preg_match('/\b(norte|nordeste|centro oeste|centro-oeste|sudeste|sul|exterior)\b/', $resto, $m)) {
            $regiao = ['norte' => 'Norte', 'nordeste' => 'Nordeste', 'centro oeste' => 'Centro-Oeste', 'centro-oeste' => 'Centro-Oeste', 'sudeste' => 'Sudeste', 'sul' => 'Sul', 'exterior' => 'Exterior'][$m[1]];
            $s['filtros']['regiao'] = $regiao;
            $s['rotulos']['regiao'] = 'na região ' . $regiao;
            $resto = str_replace(' ' . $m[1] . ' ', ' ', $resto);
        }

        // grupo economico
        [$grupo, $trecho] = $this->acharGrupo($resto);

        if ($grupo !== null) {
            $s['filtros']['grupo'] = (string) $grupo['id'];
            $s['rotulos']['grupo'] = 'do grupo ' . $grupo['nome'];
            $resto = str_replace(' ' . $trecho . ' ', ' ', $resto);
        } elseif (preg_match('/\bgrupo(?: economico)?\s+(?:o |a |do |da )?([a-z0-9][a-z0-9 ]*?)(?=\s+(?:em|no|na|nos|nas|neste|nesse|este|esse|desde|ate|comprou|compra|tem|teve|foi|faturou|mais|menos)\b|\s*$)/', trim($resto), $m)
            && !in_array(explode(' ', $m[1])[0], self::NAO_NOME, true)) {
            $this->avisos[] = 'Não encontrei grupo econômico “' . mb_strtoupper($m[1]) . '”. Mostrei sem esse filtro.';
            $resto = str_replace($m[0], ' ', $resto);
        }

        // familia
        [$familias, $nomeFamilia, $trecho] = $this->acharFamilia($resto);

        if ($familias !== []) {
            $s['filtros']['familias'] = $familias;
            $s['rotulos']['familia'] = 'de ' . $nomeFamilia;
            $resto = str_replace(' ' . $trecho . ' ', ' ', $resto);
        }

        // vendedor ("do vendedor fulano")
        if (preg_match('/\b(?:vendedora?|representante|rep)\s+(?:o |a |do |da )?([a-z0-9_]+(?: [a-z0-9_]+)?)/', $resto, $m)) {
            $vend = $this->acharVendedor($m[1]);

            if ($vend !== null) {
                $s['filtros']['vendedor'] = $vend;
                $s['rotulos']['vendedor'] = 'do vendedor ' . $vend;
                $resto = str_replace($m[0], ' ', $resto);
            }
        }

        // produto pelo codigo (letras e numeros, como R102PSS101350I03, ou "produto 12345")
        if (preg_match('/\b([A-Za-z]{0,4}\d[A-Za-z0-9]{4,})\b/', $original, $m) && !preg_match('/^20\d{2}$/', $m[1]) || preg_match('/\b(?:produto|codigo|item|cabo)\s+(\d{3,})\b/', $n, $m)) {
            $codigo = strtoupper($m[1]);
            $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM produtos WHERE codigo_uno LIKE ?');
            $stmt->execute([$codigo . '%']);

            if ((int) $stmt->fetchColumn() > 0) {
                $s['filtros']['produto'] = $codigo;
                $s['rotulos']['produto'] = 'do produto ' . $codigo;
                $resto = str_ireplace(' ' . $m[1] . ' ', ' ', $resto);
            } else {
                $s['codigo_citado'] = $codigo;
            }
        }

        // cliente (segunda tentativa, depois de tirar UF, grupo, familia...)
        $filtrou = isset($s['filtros']['clientes']);
        $cit = $filtrou ? $clienteCedo : $this->clienteCitado($resto);
        $nome = $cit['nome'] ?? null;
        $explicito = $cit['explicito'] ?? false;

        if (!$filtrou && $cit !== null) {
            if ($cit['ids'] !== []) {
                $s['filtros']['clientes'] = $cit['ids'];
                $s['rotulos']['cliente'] = $this->rotuloClientes($cit['ids'], $cit['nome']);
                $filtrou = true;
            } elseif ($cit['explicito']) {
                $s['nao_achou'] = $cit['nome'];
            }
        }

        // limite: "top 5", "5 maiores", "os dez primeiros"
        if (preg_match('/\btop\s*(\d+|[a-z]+)\b/', $t, $m) || preg_match('/\b(\d+|[a-z]+)\s+(maiores|menores|primeiros|primeiras|melhores|piores|mais|principais|clientes|produtos|cabos|familias|estados|vendedores|grupos)\b/', $t, $m)) {
            $num = Linguagem::numero($m[1]);

            if ($num !== null && $num >= 1 && $num <= 50) {
                $s['limite'] = $num;
            }
        }

        $s['asc'] = (bool) preg_match('/\b(menos|menor|menores|pior|piores|ultimo colocado)\b/', $t) && !preg_match('/\b(pelo menos|menos de|ao menos)\b/', $t);

        // dimensao: a primeira citada
        $posicoes = [];
        $padroes = [
            'cliente' => '/\b(client\w*|comprador\w*|quem (mais |menos )?compr\w*|compr\w* mais)\b/',
            'vendedor' => '/\b(vendedor\w*|representante\w*|quem (mais |menos )?vend\w*)\b/',
            'grupo' => '/\b(grupos?( economicos?)?|concessionarias?|distribuidoras?)\b/',
            'familia' => '/\b(familias?|linhas? de (cabo|produto)s?|tipos? de cabos?|categorias?)\b/',
            'produto' => '/\b(produtos?|cabos?|itens|item|codigos?|skus?|mais vendid[oa]s?|menos vendid[oa]s?)\b/',
            'uf' => '/\b(estados?|ufs?)\b/',
            'regiao' => '/\b(regiao|regioes)\b/',
        ];
        $semFiltro = preg_replace('/\bclientes?\s+(?:(?:o|a|do|da|de)\s+)?' . preg_quote((string) $nome, '/') . '/', ' ', $t) ?? $t;

        foreach ($padroes as $dim => $re) {
            if (preg_match($re, $filtrou && $explicito ? $semFiltro : $t, $m, PREG_OFFSET_CAPTURE)) {
                $posicoes[$dim] = $m[0][1];
            }
        }

        if ($posicoes !== []) {
            asort($posicoes);
            $s['dimensao'] = array_key_first($posicoes);
        }

        $s['_texto'] = $t;
        $s['tem_algo'] = $s['periodo'] !== null || $s['filtros'] !== [] || $s['base'] !== null || $s['ordem'] !== null || $s['limite'] !== null || $s['dimensao'] !== null;

        return $s;
    }

    /** Qual pergunta e esta. */
    private function intencao(string $t, array $s): ?string
    {
        $regras = [
            'desconto' => '/\b(desconto\w*|abaixo da tabela|acima da tabela|acrescimo\w*|sobrepreco|mais barato|vend\w* barato|vend\w* caro|preco praticado|margem)\b/',
            'tabela_vigente' => '/\btabela\b.*\b(vigente|atual|valendo|em vigor|do mes)\b|\bqual (e )?a tabela\b|\btabela vigente\b/',
            'preco' => '/\b(preco|precos|custa|custo de tabela|valor de tabela|valor na tabela|valor da tabela)\b/',
            'pendencias' => '/\bpendenc\w*/',
            'propostas' => '/\bpropostas?\b|\borcamentos?\b/',
            'importacao' => '/\b(importa(cao|coes|do|da|dos|das|r|mos|ram)|atualizad[oa]s? (os dados|a base)|ultima carga|dados (sao|estao) de quando)\b/',
            'carteira' => '/\b(nao faturad\w*|a faturar|falta faturar|faltam faturar|saldo|carteira|em aberto|pendentes? de fatur\w*|ainda nao fatur\w*|sem nota)\b/',
            'mensal' => '/\b(mes a mes|por mes|mensal|mensalmente|cada mes|evolucao)\b/',
            'comparativo' => '/\b(caiu|cairam|cai|caindo|queda\w*|perde\w*|perdemos|diminu\w*|reduz\w*|redu[cç]ao|cresc\w*|aument\w*|subiu|subiram|compar\w*|versus|vs|em relacao|frente ao|contra o ano)\b/',
        ];

        foreach ($regras as $intencao => $re) {
            if (preg_match($re, $t)) {
                return $intencao;
            }
        }

        $superlativo = preg_match('/\b(maior|maiores|mais|top|melhor|melhores|principal|principais|ranking|lider|campeao|campeoes|menor|menores|menos|pior|piores|quem|destaque)\b/', $t);

        if ($superlativo && $s['dimensao'] !== null) {
            return 'ranking';
        }

        if (preg_match('/\bpor (cliente|produto|familia|grupo|estado|uf|regiao|vendedor|cabo)s?\b/', $t)) {
            return 'ranking';
        }

        if ($s['dimensao'] !== null && preg_match('/\b(clientes|produtos|cabos|familias|estados|vendedores|grupos|regioes)\b/', $t) && !preg_match('/\bquant/', $t)) {
            return 'ranking';
        }

        if (preg_match('/\b(quanto|quantos|quantas|total|totais|soma|volume|vendemos|faturamos|vendeu|faturou|ticket|resultado|como (foi|esta|estao|anda|ficou|estamos)|numeros|desempenho|resumo|vendas|faturamento|metragem|comprou|compraram|movimento)\b/', $t)) {
            return 'totais';
        }

        if ($superlativo && preg_match('/\b(vend\w*|compr\w*|fatur\w*)\b/', $t)) {
            return 'ranking';
        }

        // so um cliente/grupo/familia citado: mostra o total dele
        if (isset($s['filtros']['clientes']) || isset($s['filtros']['grupo']) || isset($s['filtros']['familias']) || isset($s['filtros']['produto'])) {
            return 'totais';
        }

        return null;
    }

    /** Continuacao: o que a nova pergunta trouxe substitui o da anterior. */
    private function juntar(array $anterior, array $novo): array
    {
        $saida = $anterior + $novo;

        $saida['_texto'] = $novo['_texto'] ?? '';
        unset($saida['codigo_citado']);

        if (isset($novo['codigo_citado'])) {
            $saida['codigo_citado'] = $novo['codigo_citado'];
        }

        foreach (['base', 'ordem', 'limite', 'dimensao', 'periodo'] as $k) {
            if (($novo[$k] ?? null) !== null) {
                $saida[$k] = $novo[$k];
            }
        }

        if ($novo['asc'] ?? false) {
            $saida['asc'] = true;
        }

        if (($novo['filtros'] ?? []) !== []) {
            $saida['filtros'] = $novo['filtros'] + (array) ($anterior['filtros'] ?? []);
            $saida['rotulos'] = ($novo['rotulos'] ?? []) + (array) ($anterior['rotulos'] ?? []);
        }

        $saida['nao_achou'] = $novo['nao_achou'] ?? null;

        return $saida;
    }

    // --- respostas -----------------------------------------------------------

    private function executar(string $intencao, array $s): array
    {
        if (($s['nao_achou'] ?? null) !== null) {
            $this->avisos[] = 'Não encontrei cliente com “' . mb_strtoupper((string) $s['nao_achou']) . '” no código, razão social ou nome fantasia. Mostrei sem esse filtro.';
        }

        $this->rotulosFiltro = (array) ($s['rotulos'] ?? []);

        $r = match ($intencao) {
            'desconto' => $this->desconto($s),
            'tabela_vigente' => $this->tabelaVigente(),
            'preco' => $this->preco($s),
            'pendencias' => $this->pendencias(),
            'propostas' => $this->propostas($s),
            'importacao' => $this->ultimaImportacao(),
            'carteira' => $this->carteira($s),
            'mensal' => $this->mensal($s),
            'comparativo' => $this->comparativo($s),
            'ranking' => $this->ranking($s),
            default => $this->totais($s),
        };
        unset($s['tem_algo']);
        $r['contexto'] = ['intencao' => $intencao, 'slots' => $s];

        return $r;
    }

    private function totais(array $s): array
    {
        $bases = $s['base'] === 'ambos' ? ['vendas', 'faturamento'] : [$this->baseAuto($s)];

        $periodo = $this->periodo($s);
        $blocos = [];
        $numeros = [];
        $f = $this->filtros($s, $periodo);

        foreach ($bases as $base) {
            if (($bloqueio = $this->bloqueio($base)) !== null) {
                $blocos[] = $bloqueio;
                continue;
            }

            $tot = Indicadores::totais($base, $f);
            $doc = $base === 'vendas' ? 'pedidos' : 'notas';

            if ($tot['docs'] === 0) {
                $blocos[] = $this->texto('Não há ' . ($base === 'vendas' ? 'vendas (pedidos)' : 'faturamento (notas)') . ' ' . $this->onde($periodo) . '.');
                continue;
            }

            $antes = Indicadores::anoAnterior($f);
            $variacao = null;

            if ($antes !== null && !$periodo['tudo']) {
                $ant = Indicadores::totais($base, ['de' => $antes['de'], 'ate' => $antes['ate']] + $f);
                $variacao = Indicadores::variacao($tot['valor'], $ant['valor']);
            }

            $numeros[] = ['rotulo' => $base === 'vendas' ? 'Vendas (pedidos)' : 'Faturamento (notas)', 'valor' => $this->reais($tot['valor']),
                'extra' => $tot['docs'] . ' ' . $doc . ' · ' . $tot['clientes'] . ' cliente' . ($tot['clientes'] === 1 ? '' : 's'),
                'variacao' => $variacao !== null ? $this->pct($variacao, true) . ' vs. mesmo período do ano anterior' : null,
                'tendencia' => $variacao === null ? null : (str_starts_with($variacao, '-') ? 'baixa' : 'alta')];

            $volume = $this->volume($tot['mt'], $tot['kg']);

            if ($volume !== '') {
                $numeros[] = ['rotulo' => 'Volume ' . ($base === 'vendas' ? 'vendido' : 'faturado'), 'valor' => $volume, 'extra' => $this->kmTexto($tot['mt'])];
            }

            $numeros[] = ['rotulo' => 'Ticket médio por ' . ($base === 'vendas' ? 'pedido' : 'nota'), 'valor' => $this->reais($tot['ticket']), 'extra' => null];
        }

        if ($numeros !== []) {
            array_unshift($blocos, $this->texto('Aqui está o resumo ' . $this->onde($periodo) . ':'));
            $blocos[] = ['tipo' => 'numeros', 'itens' => $numeros];
        }

        if ($numeros !== []) {
            $blocos[] = $this->link($bases[0] === 'faturamento' ? '/comercial/faturamento' : '/comercial/vendas', 'Abrir a análise completa', $bases[0] === 'faturamento' ? 'comercial.faturamento' : 'comercial.vendas');
        }

        return $this->resposta($blocos, ['Qual o maior cliente ' . $this->periodoCurto($periodo) . '?', 'Qual cabo mais vendido ' . $this->periodoCurto($periodo) . '?', 'E no ano passado?', 'Vendas mês a mês']);
    }

    private function ranking(array $s): array
    {
        $base = $this->baseAuto($s);

        if (($bloqueio = $this->bloqueio($base)) !== null) {
            return $this->resposta([$bloqueio], []);
        }

        $dim = $s['dimensao'] ?? 'cliente';
        $periodo = $this->periodo($s);
        $f = $this->filtros($s, $periodo);
        $ordem = $s['ordem'] ?? 'valor';
        $plural = $s['limite'] !== null || preg_match('/\b(maiores|menores|melhores|piores|principais|ranking|top|quais|por)\b/', (string) ($s['_texto'] ?? '')) === 1;
        $limite = $s['limite'] ?? 10;
        $linhas = Indicadores::ranking($base, $dim, $f, $s['asc'] ? 500 : max($limite, 5), $ordem);

        if ($s['asc']) {
            $linhas = array_slice(array_reverse($linhas), 0, max($limite, 5));
        }

        if ($ordem !== 'valor') {
            $linhas = array_values(array_filter($linhas, static fn ($l) => $l[$ordem] !== null));
        }

        [$singular, $pluralNome] = self::DIMENSOES[$dim];
        $comoMedir = ['valor' => 'em valor (R$, sem IPI)', 'mt' => 'em metros', 'kg' => 'em quilos'][$ordem];
        $acao = $base === 'vendas' ? 'vendas (pedidos)' : 'faturamento (notas)';

        if ($linhas === []) {
            return $this->resposta([$this->texto('Não há ' . $acao . ' ' . $this->onde($periodo) . ($ordem !== 'valor' ? ' com produtos ' . ($ordem === 'mt' ? 'em metros' : 'em quilos') : '') . '.')], ['Qual o maior cliente no ano?', 'Quanto vendemos no ano?']);
        }

        $primeiro = $linhas[0];
        $medida = $this->medida($primeiro, $ordem);
        $verbo = $s['asc'] ? 'com menor resultado' : 'líder';
        $tituloDim = $dim === 'produto' ? ($s['asc'] ? 'O produto menos vendido' : 'O produto mais vendido') : ($dim === 'familia' ? ($s['asc'] ? 'A família menos vendida' : 'A família mais vendida') : ucfirst($singular) . ' ' . $verbo);
        $blocos = [];

        if (!$plural || $limite === 1) {
            $blocos[] = $this->texto($tituloDim . ' em ' . $acao . ' ' . $this->onde($periodo) . ', ' . $comoMedir . ', foi **' . $primeiro['nome'] . '**: **' . $medida . '**'
                . ($primeiro['participacao'] !== null && $ordem === 'valor' ? ' (' . $this->pct($primeiro['participacao']) . ' do total)' : '') . '.');
            $linhas = array_slice($linhas, 0, 5);
            $blocos[] = $this->texto($s['asc'] ? 'Os ' . count($linhas) . ' com menor resultado:' : 'Os ' . count($linhas) . ' primeiros:');
        } else {
            $linhas = array_slice($linhas, 0, $limite);
            $blocos[] = $this->texto(($s['asc'] ? 'Os ' . count($linhas) . ' ' . $pluralNome . ' com menor resultado' : 'Top ' . count($linhas) . ' ' . $pluralNome) . ' em ' . $acao . ' ' . $this->onde($periodo) . ', ' . $comoMedir . ':');
        }

        $tabela = [];

        foreach ($linhas as $i => $l) {
            $tabela[] = [(string) ($i + 1) . 'º', (string) $l['nome'], $this->reais($l['valor']), $this->volume($l['mt'], $l['kg']) ?: '—', $l['participacao'] !== null ? $this->pct($l['participacao']) : '—'];
        }

        $blocos[] = ['tipo' => 'tabela', 'colunas' => ['#', ucfirst($singular), 'Valor', 'Volume', '% do total'], 'linhas' => $tabela, 'destaque' => 0];
        $blocos[] = $this->link($base === 'faturamento' ? '/comercial/faturamento' : '/comercial/vendas', 'Ver na análise de ' . ($base === 'faturamento' ? 'faturamento' : 'vendas'), $base === 'faturamento' ? 'comercial.faturamento' : 'comercial.vendas');

        $sug = $periodo['tudo'] ? ['E neste ano?'] : ['E no ano passado?'];
        $sug[] = $ordem === 'valor' ? 'E em metros?' : 'E em valor?';
        $sug[] = $dim === 'cliente' ? 'Qual cabo mais vendido ' . $this->periodoCurto($periodo) . '?' : 'Qual o maior cliente ' . $this->periodoCurto($periodo) . '?';
        $sug[] = 'Top 10 ' . ($dim === 'cliente' ? 'famílias' : 'clientes') . ' ' . $this->periodoCurto($periodo);

        return $this->resposta($blocos, $sug);
    }

    private function mensal(array $s): array
    {
        $base = $this->baseAuto($s);

        if (($bloqueio = $this->bloqueio($base)) !== null) {
            return $this->resposta([$bloqueio], []);
        }

        $periodo = $s['periodo'] ?? ['de' => $this->hoje->modify('-11 months')->format('Y-m-01'), 'ate' => $this->hoje->format('Y-m-d'), 'rotulo' => 'nos últimos 12 meses', 'tudo' => false];
        $serie = Indicadores::mensal($base, $this->filtros($s, $periodo));

        if ($serie === []) {
            return $this->resposta([$this->texto('Não há ' . ($base === 'vendas' ? 'vendas' : 'faturamento') . ' ' . $this->onde($periodo) . '.')], []);
        }

        $linhas = [];

        foreach ($serie as $mes => $r) {
            $linhas[] = [ucfirst(Linguagem::NOMES_MESES[(int) substr($mes, 5, 2)]) . '/' . substr($mes, 0, 4), $this->reais($r['valor']), (string) $r['docs'], $this->volume($r['mt'], $r['kg']) ?: '—'];
        }

        $melhor = null;

        foreach ($serie as $mes => $r) {
            if ($melhor === null || (float) $r['valor'] > (float) $serie[$melhor]['valor']) {
                $melhor = $mes;
            }
        }

        return $this->resposta([
            $this->texto(($base === 'vendas' ? 'Vendas' : 'Faturamento') . ' mês a mês ' . $this->onde($periodo) . '. O melhor mês foi **' . Linguagem::NOMES_MESES[(int) substr((string) $melhor, 5, 2)] . '/' . substr((string) $melhor, 0, 4) . '**.'),
            ['tipo' => 'tabela', 'colunas' => ['Mês', 'Valor', $base === 'vendas' ? 'Pedidos' : 'Notas', 'Volume'], 'linhas' => $linhas, 'destaque' => array_search($melhor, array_keys($serie), true)],
            $this->link('/comercial/dashboard', 'Ver o gráfico no dashboard', 'comercial.dashboard'),
        ], ['Qual o maior cliente no ano?', 'Comparar com o ano passado']);
    }

    private function comparativo(array $s): array
    {
        $base = $this->baseAuto($s);

        if (($bloqueio = $this->bloqueio($base)) !== null) {
            return $this->resposta([$bloqueio], []);
        }

        $periodo = $this->periodo($s);
        $txt = (string) ($s['_texto'] ?? '');
        $modo = 'ano';
        $alvo = '/\b(?:com|contra|x|vs|versus|relacao (?:a|ao)|frente (?:a|ao)|sobre|ao|a)\s+(?:o\s+)?(?:mesmo periodo d[oe]\s+)?(mes passado|mes anterior|ultimo mes|ano passado|ano anterior)\b/';

        // "comparado com o ano passado": o ano passado e a base, o periodo e o atual
        if (preg_match($alvo, $txt, $m)) {
            $modo = str_starts_with($m[1], 'ano') ? 'ano' : 'mes';
            $semAlvo = trim((string) preg_replace($alvo, ' ', $txt));
            $periodo = Linguagem::periodo($semAlvo, $this->hoje)
                ?? ($modo === 'mes'
                    ? ['de' => $this->hoje->format('Y-m-01'), 'ate' => $this->hoje->format('Y-m-d'), 'rotulo' => 'neste mês (até ' . $this->hoje->format('d/m') . ')', 'tudo' => false, 'trechos' => []]
                    : Linguagem::anoCorrente($this->hoje));
        }

        if ($periodo['tudo']) {
            $periodo = Linguagem::anoCorrente($this->hoje);
        }

        $f = $this->filtros($s, $periodo);
        $antes = $modo === 'mes' ? $this->mesAnterior($f['de'], $f['ate']) : Indicadores::anoAnterior($f);
        $nomeAntes = $modo === 'mes' ? 'no mesmo intervalo do mês anterior (' . (new DateTimeImmutable($antes['de']))->format('d/m') . ' a ' . (new DateTimeImmutable($antes['ate']))->format('d/m/Y') . ')' : 'no mesmo período do ano anterior';
        $comp = Indicadores::comparativo($base, array_diff_key($f, ['de' => 1, 'ate' => 1]), ['atual' => [$f['de'], $f['ate']], 'anterior' => [$antes['de'], $antes['ate']]]);
        $a = $comp['total']['atual'];
        $b = $comp['total']['anterior'];
        $var = Indicadores::variacao($a['valor'], $b['valor']);
        $nome = $base === 'vendas' ? 'As vendas' : 'O faturamento';
        $verbo = $base === 'vendas' ? 'somam' : 'soma';
        $blocos = [];
        $texto = $nome . ' ' . $this->onde($periodo) . ' ' . $verbo . ' **' . $this->reais($a['valor']) . '**, contra **' . $this->reais($b['valor']) . '** ' . $nomeAntes;
        $texto .= $var === null ? '.' : ' (**' . $this->pct($var, true) . '**).';
        $blocos[] = $this->texto($texto);
        $blocos[] = ['tipo' => 'numeros', 'itens' => [
            ['rotulo' => 'Atual', 'valor' => $this->reais($a['valor']), 'extra' => $this->volume($a['mt'], $a['kg']) ?: null, 'variacao' => $var !== null ? $this->pct($var, true) : null, 'tendencia' => $var === null ? null : (str_starts_with($var, '-') ? 'baixa' : 'alta')],
            ['rotulo' => $modo === 'mes' ? 'Mês anterior' : 'Ano anterior', 'valor' => $this->reais($b['valor']), 'extra' => $this->volume($b['mt'], $b['kg']) ?: null],
        ]];

        $dim = in_array($s['dimensao'], ['cliente', 'produto'], true) ? $s['dimensao'] : 'familia';

        if ($dim === 'cliente') {
            $atual = Indicadores::porChave($base, 'cliente', $f);
            $ant = Indicadores::porChave($base, 'cliente', ['de' => $antes['de'], 'ate' => $antes['ate']] + $f);
            $difs = [];

            foreach (array_keys($atual + $ant) as $k) {
                $va = $atual[$k]['valor'] ?? '0';
                $vb = $ant[$k]['valor'] ?? '0';
                $difs[] = ['nome' => $atual[$k]['nome'] ?? $ant[$k]['nome'], 'dif' => $this->subtrair($va, $vb), 'pct' => Indicadores::variacao($va, $vb), 'a' => $va, 'b' => $vb];
            }

            usort($difs, static fn ($x, $y) => (float) $x['dif'] <=> (float) $y['dif']);
            $quedas = array_values(array_filter($difs, static fn ($d) => str_starts_with($d['dif'], '-')));
            $altas = array_reverse(array_values(array_filter($difs, static fn ($d) => !str_starts_with($d['dif'], '-') && (float) $d['dif'] != 0.0)));
            $linha = fn (array $d): array => [$d['nome'], $this->reais($d['b']), $this->reais($d['a']), $this->reais($d['dif']), $d['pct'] !== null ? $this->pct($d['pct'], true) : 'novo'];
            $colunas = ['Cliente', 'Antes', 'Atual', 'Diferença', 'Variação'];
        } else {
            $lista = $comp[$dim . 's'];
            $quedas = array_values(array_filter($lista, static fn ($l) => str_starts_with((string) $l['dif'], '-')));
            $altas = array_reverse(array_values(array_filter($lista, static fn ($l) => !str_starts_with((string) $l['dif'], '-') && (float) $l['dif'] != 0.0)));
            $un = static fn (array $l): string => $l['unidade'] === 'MT' ? ' m' : ($l['unidade'] === 'KG' ? ' kg' : '');
            $linha = fn (array $l): array => [($dim === 'produto' ? $l['nome'] . ($l['descricao'] ? ' · ' . $l['descricao'] : '') : $l['nome']), $this->qtd($l['anterior']) . $un($l), $this->qtd($l['atual']) . $un($l), $this->qtd($l['dif']) . $un($l), $l['pct'] !== null ? $this->pct($l['pct'], true) : 'novo'];
            $colunas = [$dim === 'produto' ? 'Produto' : 'Família', 'Antes', 'Atual', 'Diferença', 'Variação'];
        }

        $querQueda = (bool) preg_match('/(cai|queda|perd|diminu|reduz)/', (string) ($s['_texto'] ?? ''));
        $querAlta = (bool) preg_match('/(cresc|aument|subiu|subiram)/', (string) ($s['_texto'] ?? ''));

        if ($quedas !== [] && !$querAlta) {
            $blocos[] = $this->texto('**Maiores quedas** de ' . ($dim === 'cliente' ? 'valor por cliente' : 'volume por ' . ($dim === 'produto' ? 'produto' : 'família')) . ':');
            $blocos[] = ['tipo' => 'tabela', 'colunas' => $colunas, 'linhas' => array_map($linha, array_slice($quedas, 0, 5)), 'tom' => 'baixa'];
        }

        if ($altas !== [] && !$querQueda) {
            $blocos[] = $this->texto('**Maiores crescimentos**:');
            $blocos[] = ['tipo' => 'tabela', 'colunas' => $colunas, 'linhas' => array_map($linha, array_slice($altas, 0, 5)), 'tom' => 'alta'];
        }

        $blocos[] = $this->link('/comercial/inteligencia', 'Ver a Inteligência Comercial', 'comercial.inteligencia');

        return $this->resposta($blocos, ['Quais clientes caíram?', 'Quais famílias cresceram?', 'Vendas mês a mês']);
    }

    private function carteira(array $s): array
    {
        if (($bloqueio = $this->bloqueio('vendas')) !== null || ($bloqueio = $this->bloqueio('faturamento')) !== null) {
            return $this->resposta([$bloqueio], []);
        }

        $periodo = $this->periodo($s);
        $r = Indicadores::pedidosFaturados($this->filtros($s, $periodo), 8);
        $res = $r['resumo'];

        if ((int) $res['pedidos'] === 0) {
            return $this->resposta([$this->texto('Não há pedidos ' . $this->onde($periodo) . '.')], []);
        }

        $blocos = [
            $this->texto('Dos **' . $res['pedidos'] . ' pedidos** ' . $this->onde($periodo) . ', **' . ($res['percentual'] !== null ? $this->pct($res['percentual']) : '—') . '** do valor já foi faturado. Falta faturar **' . $this->reais($res['saldo']) . '**.'),
            ['tipo' => 'numeros', 'itens' => [
                ['rotulo' => 'Pedidos', 'valor' => $this->reais($res['pedido']), 'extra' => $res['pedidos'] . ' pedidos'],
                ['rotulo' => 'Faturado', 'valor' => $this->reais($res['faturado']), 'extra' => $res['completos'] . ' completos · ' . $res['parciais'] . ' parciais'],
                ['rotulo' => 'Saldo a faturar', 'valor' => $this->reais($res['saldo']), 'extra' => $res['sem_nota'] . ' sem nota'],
            ]],
        ];

        if ($r['pedidos'] !== []) {
            $blocos[] = $this->texto('Maiores saldos:');
            $blocos[] = ['tipo' => 'tabela', 'colunas' => ['Pedido', 'Cliente', 'Pedido R$', 'Faturado', 'Saldo'],
                'linhas' => array_map(fn ($p) => [(string) $p['doc'], $p['cliente_codigo'] . ' · ' . $p['cliente_nome'], $this->reais($p['pedido']), $this->reais($p['faturado']), $this->reais($p['saldo'])], array_slice($r['pedidos'], 0, 8))];
        }

        $blocos[] = $this->link('/comercial/faturamento', 'Ver pedidos x faturados', 'comercial.faturamento');

        return $this->resposta($blocos, ['Quanto faturamos no mês?', 'Qual o maior cliente no ano?']);
    }

    private function desconto(array $s): array
    {
        if (!$this->usuario->pode('comercial.precos')) {
            return $this->resposta([$this->texto('Descontos ficam na **Análise de preços**, e seu usuário não tem acesso a ela. Peça ao gestor, se precisar.')], $this->sugestoesIniciais());
        }

        if (!Indicadores::temDocumentos('vendas')) {
            return $this->resposta([$this->texto('Ainda não há pedidos importados para calcular descontos.'), $this->link('/comercial/importacao', 'Importar dados', 'comercial.importar')], []);
        }

        $periodo = $this->periodo($s);
        $acrescimo = (bool) preg_match('/acrescimo|acima|mais caro|caro|sobrepreco/', (string) ($s['_texto'] ?? ''));
        $emReais = $s['ordem'] === 'valor';
        $pdo = Database::connection();
        [$where, $params] = $this->filtrosItens($s, $periodo, 'y', 'data_ref');
        $contam = "y.situacao IN (SELECT valor FROM regras_indicadores WHERE tipo = 'situacao_pedido' AND conta_nos_indicadores = 1)";
        $semRegra = !Indicadores::temRegra('vendas');
        $condContam = $semRegra ? '' : ' AND ' . $contam;
        $sql = AnalisePrecos::linhas('vendas');
        $blocos = [];
        $dim = in_array($s['dimensao'], ['cliente', 'produto', 'familia', 'grupo', 'uf'], true) ? $s['dimensao'] : null;

        if ($semRegra) {
            $this->avisos[] = 'Nenhuma situação de pedido está marcada nas Regras dos indicadores: considerei todos os pedidos.';
        }

        if ($dim !== null) {
            [$chave, $nome] = match ($dim) {
                'cliente' => ['y.cliente_id', "CONCAT(y.cliente_codigo, ' · ', y.cliente_nome)"],
                'produto' => ['y.produto_codigo', "CONCAT(y.produto_codigo, COALESCE(CONCAT(' · ', y.descricao_tecnica), ''))"],
                'familia' => ['COALESCE(y.familia_id, 0)', "COALESCE(y.familia_nome, 'Sem família')"],
                'grupo' => ['COALESCE(y.grupo_id, 0)', "COALESCE(y.grupo_nome, 'Sem grupo econômico')"],
                default => ['y.uf', "IF(y.uf = '', 'Sem UF', y.uf)"],
            };
            $ordem = $emReais ? 'SUM(y.valor) - SUM(y.valor_ref)' : '(SUM(y.valor) - SUM(y.valor_ref)) / SUM(y.valor_ref)';
            $linhas = $this->consulta("SELECT $nome AS nome, COUNT(*) AS itens, ROUND(SUM(y.valor), 2) AS valor, ROUND(SUM(y.valor_ref), 2) AS valor_ref,
                    ROUND(SUM(y.valor) - SUM(y.valor_ref), 2) AS dif, ROUND((SUM(y.valor) - SUM(y.valor_ref)) / SUM(y.valor_ref) * 100, 2) AS pct
                FROM ($sql) y WHERE y.motivo IS NULL$condContam$where GROUP BY $chave, $nome
                HAVING " . ($acrescimo ? 'dif > 0' : 'dif < 0') . " ORDER BY $ordem " . ($acrescimo ? 'DESC' : 'ASC') . ' LIMIT ' . ($s['limite'] ?? 10), $params);
            [$singular] = self::DIMENSOES[$dim];

            if ($linhas === []) {
                $blocos[] = $this->texto('Nenhum ' . $singular . ' vendeu ' . ($acrescimo ? 'acima' : 'abaixo') . ' da tabela ' . $this->onde($periodo) . ' (entre os itens que têm tabela do mês para comparar).');
            } else {
                $blocos[] = $this->texto('O ' . $singular . ' com **maior ' . ($acrescimo ? 'acréscimo' : 'desconto') . '** sobre a tabela vigente no mês do pedido ' . $this->onde($periodo) . ' foi **' . $linhas[0]['nome'] . '**: '
                    . '**' . $this->pct($linhas[0]['pct'], true) . '** (' . $this->reais($linhas[0]['dif']) . ' ' . ($acrescimo ? 'acima' : 'abaixo') . ' da tabela).');
                $blocos[] = ['tipo' => 'tabela', 'colunas' => [ucfirst($singular), 'Itens', 'Vendido', 'Pela tabela', 'Diferença', '%'],
                    'linhas' => array_map(fn ($l) => [$l['nome'], (string) $l['itens'], $this->reais($l['valor']), $this->reais($l['valor_ref']), $this->reais($l['dif']), $this->pct($l['pct'], true)], $linhas), 'destaque' => 0, 'tom' => $acrescimo ? 'alta' : 'baixa'];
            }
        } else {
            // 1) % Desconto informado no pedido
            if (!$acrescimo) {
                [$wP, $pP] = $this->filtrosItens($s, $periodo, 'y', 'data_ref');
                $porPedido = $this->consulta("SELECT y.documento, y.cliente_codigo, y.cliente_nome, y.produto_codigo, DATE_FORMAT(y.data_ref, '%d/%m/%Y') AS data,
                        pi.percentual_desconto AS pct, pi.desconto AS valor_desconto
                    FROM ($sql) y JOIN pedido_itens pi ON pi.id = y.id
                    WHERE pi.percentual_desconto > 0$condContam$wP ORDER BY pi.percentual_desconto DESC, pi.desconto DESC LIMIT 5", $pP);

                if ($porPedido === []) {
                    $blocos[] = $this->texto('**% Desconto do pedido:** nenhum item ' . $this->onde($periodo) . ' veio com % de desconto informado no relatório de vendas.');
                } else {
                    $d = $porPedido[0];
                    $blocos[] = $this->texto('**% Desconto do pedido:** o maior foi **' . $this->pct($d['pct']) . '** no pedido **' . $d['documento'] . '** (' . $d['data'] . '), cliente **' . $d['cliente_codigo'] . ' · ' . $d['cliente_nome'] . '**, produto ' . $d['produto_codigo'] . '.');
                    $blocos[] = ['tipo' => 'tabela', 'colunas' => ['Pedido', 'Data', 'Cliente', 'Produto', '% Desc.', 'Desconto R$'],
                        'linhas' => array_map(fn ($l) => [(string) $l['documento'], $l['data'], $l['cliente_codigo'] . ' · ' . $l['cliente_nome'], (string) $l['produto_codigo'], $this->pct($l['pct']), $l['valor_desconto'] !== null ? $this->reais($l['valor_desconto']) : '—'], $porPedido), 'destaque' => 0];
                }
            }

            // 2) venda x tabela vigente no mes do pedido
            $ordem = $emReais ? '(y.valor - y.valor_ref)' : 'y.pct';
            $itens = $this->consulta("SELECT y.documento, y.cliente_codigo, y.cliente_nome, y.produto_codigo, DATE_FORMAT(y.data_ref, '%d/%m/%Y') AS data, y.competencia, y.coluna,
                    ROUND(y.preco, 4) AS preco, ROUND(y.preco_ref, 4) AS preco_ref, ROUND(y.pct, 2) AS pct, ROUND(y.valor - y.valor_ref, 2) AS dif
                FROM ($sql) y WHERE y.motivo IS NULL AND y.pct " . ($acrescimo ? '> 0' : '< 0') . "$condContam$where ORDER BY $ordem " . ($acrescimo ? 'DESC' : 'ASC') . ', y.id LIMIT ' . ($s['limite'] ?? 5), $params);
            $resumo = $this->consulta("SELECT COUNT(*) AS itens, SUM(y.pct < 0) AS abaixo, SUM(y.pct > 0) AS acima,
                    ROUND((SUM(y.valor) - SUM(y.valor_ref)) / SUM(y.valor_ref) * 100, 2) AS pct
                FROM ($sql) y WHERE y.motivo IS NULL$condContam$where", $params)[0];
            $sem = $this->consulta("SELECT COUNT(*) AS n FROM ($sql) y WHERE y.motivo IS NOT NULL$condContam$where", $params)[0]['n'];
            $tituloTabela = '**Venda x tabela vigente no mês do pedido:** ';

            if ($itens === []) {
                $blocos[] = $this->texto($tituloTabela . ((int) $resumo['itens'] === 0 ? 'nenhum item ' . $this->onde($periodo) . ' pôde ser comparado com a tabela.' : 'nenhum item ' . $this->onde($periodo) . ' saiu ' . ($acrescimo ? 'acima' : 'abaixo') . ' da tabela.'));
            } else {
                $d = $itens[0];
                $blocos[] = $this->texto($tituloTabela . 'o maior ' . ($acrescimo ? 'acréscimo' : 'desconto') . ' foi **' . $this->pct($d['pct'], true) . '** no pedido **' . $d['documento'] . '** (' . $d['data'] . '), cliente **' . $d['cliente_codigo'] . ' · ' . $d['cliente_nome'] . '**: vendido a R$ ' . Formato::valor($d['preco'], 4)
                    . ' contra R$ ' . Formato::valor($d['preco_ref'], 4) . ' da tabela ' . TabelaPreco::competenciaTexto((string) $d['competencia']) . ' (coluna ' . (TabelaPreco::COLUNAS[$d['coluna']] ?? $d['coluna']) . ', com frete e PIS/COFINS quando se aplicam).');
                $blocos[] = ['tipo' => 'tabela', 'colunas' => ['Pedido', 'Data', 'Cliente', 'Produto', 'Vendido', 'Tabela', '%'],
                    'linhas' => array_map(fn ($l) => [(string) $l['documento'], $l['data'], $l['cliente_codigo'] . ' · ' . $l['cliente_nome'], (string) $l['produto_codigo'], Formato::valor($l['preco'], 4), Formato::valor($l['preco_ref'], 4), $this->pct($l['pct'], true)], $itens), 'destaque' => 0, 'tom' => $acrescimo ? 'alta' : 'baixa'];
            }

            if ((int) $resumo['itens'] > 0) {
                $blocos[] = $this->texto('No geral, ' . $this->onde($periodo) . ', os ' . $resumo['itens'] . ' itens comparados saíram **' . $this->pct($resumo['pct'], true) . '** em relação à tabela (' . $resumo['abaixo'] . ' abaixo, ' . $resumo['acima'] . ' acima).'
                    . ((int) $sem > 0 ? ' ' . $sem . ' itens ficaram sem comparação (por exemplo, sem tabela do mês).' : ''));
            }
        }

        $blocos[] = $this->link('/comercial/precos?ordem=' . ($acrescimo ? 'acrescimo' : 'desconto'), 'Abrir a análise de preços', 'comercial.precos');

        return $this->resposta($blocos, ['Qual cliente teve mais desconto?', 'Qual produto teve mais desconto?', 'Maior desconto no ano passado', 'Quem comprou acima da tabela?']);
    }

    private function preco(array $s): array
    {
        if (!$this->usuario->pode('comercial.tabelas.ver') && !$this->usuario->pode('comercial.propostas')) {
            return $this->resposta([$this->texto('Seu usuário não tem acesso às tabelas de preço.')], $this->sugestoesIniciais());
        }

        $vigente = TabelaPreco::vigente($this->hoje->format('Y-m-d'));

        if ($vigente === null) {
            return $this->resposta([$this->texto('Ainda não há tabela de preços importada.')], []);
        }

        $termo = $s['filtros']['produto'] ?? ($s['codigo_citado'] ?? null);

        if ($termo === null && preg_match('/\b(?:preco|precos|custa|valor)\s+(?:do|da|de|dos|das)?\s*(?:produto|cabo|item|codigo)?\s*([a-z0-9][a-z0-9 ]{2,40})$/', Linguagem::normalizar((string) ($s['_texto'] ?? '')), $m)) {
            $termo = trim($m[1]);
        }

        if ($termo === null || $termo === '') {
            return $this->resposta([$this->texto('Me diga o código ou parte da descrição. Exemplo: **preço do R102PSS101350I01**. Você também pode usar a pesquisa de preço no topo da tela (tecla /).')], []);
        }

        $itens = TabelaPreco::consultar($vigente['id'], $termo, 6);

        if ($itens === []) {
            return $this->resposta([$this->texto('Não achei “' . mb_strtoupper($termo) . '” na tabela vigente (' . TabelaPreco::competenciaTexto($vigente['competencia']) . ').')], []);
        }

        $linhas = array_map(static fn ($i) => [
            $i['codigo'] . ($i['descricao'] ? ' · ' . $i['descricao'] : ''),
            (string) ($i['unidade'] ?? '—'),
            ...array_map(static fn ($col) => isset($i['precos'][$col]) ? Formato::valor($i['precos'][$col], 4) : '—', array_keys(TabelaPreco::COLUNAS)),
        ], $itens);

        return $this->resposta([
            $this->texto('Preços da tabela vigente (**' . TabelaPreco::competenciaTexto($vigente['competencia']) . '**), sem IPI, por unidade:'),
            ['tipo' => 'tabela', 'colunas' => ['Produto', 'Un.', ...array_values(TabelaPreco::COLUNAS)], 'linhas' => $linhas],
            $this->link('/comercial/tabelas/' . $vigente['id'], 'Abrir a tabela', 'comercial.tabelas.ver'),
        ], ['Qual a tabela vigente?']);
    }

    private function tabelaVigente(): array
    {
        if (!$this->usuario->pode('comercial.tabelas.ver') && !$this->usuario->pode('comercial.propostas')) {
            return $this->resposta([$this->texto('Seu usuário não tem acesso às tabelas de preço.')], []);
        }

        $v = TabelaPreco::vigente($this->hoje->format('Y-m-d'));

        return $this->resposta([
            $this->texto($v === null ? 'Ainda não há tabela de preços importada.' : 'A tabela vigente hoje é a de **' . TabelaPreco::competenciaTexto($v['competencia']) . '**' . ($v['versoes'] > 1 ? ' (versão ' . $v['versao'] . ' de ' . $v['versoes'] . ')' : '') . '.'),
            $v !== null ? $this->link('/comercial/tabelas/' . $v['id'], 'Abrir a tabela', 'comercial.tabelas.ver') : $this->link('/comercial/importacao', 'Importar tabela', 'comercial.importar'),
        ], ['Preço do produto…']);
    }

    private function pendencias(): array
    {
        if (!$this->usuario->pode('comercial.pendencias.ver')) {
            return $this->resposta([$this->texto('Seu usuário não tem acesso à Central de pendências.')], []);
        }

        $abertas = 0;
        $linhas = [];

        foreach (Pendencia::contagem() as $tipo => $porStatus) {
            $n = ($porStatus['pendente'] ?? 0) + ($porStatus['em_analise'] ?? 0);

            if ($n > 0) {
                $abertas += $n;
                $linhas[] = [Pendencia::TIPOS[$tipo] ?? $tipo, (string) ($porStatus['pendente'] ?? 0), (string) ($porStatus['em_analise'] ?? 0)];
            }
        }

        usort($linhas, static fn ($a, $b) => ((int) $b[1] + (int) $b[2]) <=> ((int) $a[1] + (int) $a[2]));

        if ($abertas === 0) {
            return $this->resposta([$this->texto('Nenhuma pendência aberta. Tudo em ordem! ✅')], []);
        }

        return $this->resposta([
            $this->texto('Há **' . $abertas . ' pendência' . ($abertas === 1 ? '' : 's') . '** em aberto:'),
            ['tipo' => 'tabela', 'colunas' => ['Tipo', 'Pendentes', 'Em análise'], 'linhas' => $linhas],
            $this->link('/comercial/pendencias', 'Abrir a Central de pendências', 'comercial.pendencias.ver'),
        ], []);
    }

    private function propostas(array $s): array
    {
        if (!$this->usuario->pode('comercial.propostas')) {
            return $this->resposta([$this->texto('Seu usuário não tem acesso a Propostas.')], []);
        }

        $periodo = $this->periodo($s);
        $doUsuario = $this->usuario->ehGestor() ? '' : ' AND usuario_id = ' . $this->usuario->id;
        $cond = $periodo['tudo'] ? '1=1' : 'DATE(created_at) BETWEEN ? AND ?';
        $params = $periodo['tudo'] ? [] : [$periodo['de'], $periodo['ate']];
        $r = $this->consulta("SELECT COUNT(*) AS n, ROUND(SUM(total), 2) AS total FROM propostas WHERE $cond$doUsuario", $params)[0];
        $vigentes = (int) $this->consulta("SELECT COUNT(*) AS n FROM propostas WHERE validade >= ?$doUsuario", [$this->hoje->format('Y-m-d')])[0]['n'];
        $ultimas = $this->consulta("SELECT id, cliente_nome, total, DATE_FORMAT(created_at, '%d/%m/%Y') AS data FROM propostas WHERE $cond$doUsuario ORDER BY id DESC LIMIT 5", $params);

        $blocos = [$this->texto(($this->usuario->ehGestor() ? '' : 'Suas propostas: ') . '**' . $r['n'] . '** criada' . ((int) $r['n'] === 1 ? '' : 's') . ' ' . $this->onde($periodo)
            . ((int) $r['n'] > 0 ? ', somando **' . $this->reais($r['total']) . '**' : '') . '. Com validade em vigor hoje: **' . $vigentes . '**.')];

        if ($ultimas !== []) {
            $blocos[] = ['tipo' => 'tabela', 'colunas' => ['Proposta', 'Cliente', 'Data', 'Total'],
                'linhas' => array_map(fn ($p) => [Proposta::numero((int) $p['id']), (string) $p['cliente_nome'], $p['data'], $this->reais($p['total'])], $ultimas)];
        }

        $blocos[] = $this->link('/comercial/propostas/nova', 'Nova proposta', 'comercial.propostas');

        return $this->resposta($blocos, ['Propostas do mês', 'Qual a tabela vigente?']);
    }

    private function ultimaImportacao(): array
    {
        if (!$this->usuario->pode('comercial.importar') && !$this->usuario->pode('comercial.importacoes.ver')) {
            return $this->resposta([$this->texto('Seu usuário não tem acesso ao histórico de importações.')], []);
        }

        $tipos = Importacao::TIPOS;
        $linhas = $this->consulta("SELECT i.tipo, DATE_FORMAT(MAX(i.concluida_em), '%d/%m/%Y %H:%i') AS quando FROM importacoes i WHERE i.status = 'concluida' GROUP BY i.tipo ORDER BY MAX(i.concluida_em) DESC", []);

        if ($linhas === []) {
            return $this->resposta([$this->texto('Ainda não há importação concluída.'), $this->link('/comercial/importacao', 'Importar dados', 'comercial.importar')], []);
        }

        $periodoVendas = $this->consulta('SELECT DATE_FORMAT(MIN(data_abertura), \'%d/%m/%Y\') AS de, DATE_FORMAT(MAX(data_abertura), \'%d/%m/%Y\') AS ate FROM pedidos', [])[0];
        $periodoNotas = $this->consulta('SELECT DATE_FORMAT(MIN(data_faturamento), \'%d/%m/%Y\') AS de, DATE_FORMAT(MAX(data_faturamento), \'%d/%m/%Y\') AS ate FROM notas', [])[0];
        $blocos = [$this->texto('Última importação de cada tipo:'),
            ['tipo' => 'tabela', 'colunas' => ['Tipo', 'Concluída em'], 'linhas' => array_map(static fn ($l) => [$tipos[$l['tipo']] ?? (string) $l['tipo'], (string) $l['quando']], $linhas)]];

        if ($periodoVendas['de'] !== null || $periodoNotas['de'] !== null) {
            $blocos[] = $this->texto('Os dados cobrem ' . ($periodoVendas['de'] !== null ? 'pedidos de **' . $periodoVendas['de'] . '** a **' . $periodoVendas['ate'] . '**' : 'nenhum pedido')
                . ($periodoNotas['de'] !== null ? ' e notas de **' . $periodoNotas['de'] . '** a **' . $periodoNotas['ate'] . '**' : '') . '.');
        }

        $blocos[] = $this->link('/comercial/importacoes', 'Ver o histórico', 'comercial.importacoes.ver');

        return $this->resposta($blocos, []);
    }

    /** Respostas de "como faco / onde vejo". */
    private function comoFazer(string $t): ?array
    {
        $topicos = [
            ['/apresentac|powerpoint|pptx|slides?\b|diretoria/', 'apresentacao', 'Em **Gerar apresentação** você escolhe o período (este mês, trimestre, ano…), os assuntos (resumo, evolução mensal, maiores clientes, cabos, famílias, regiões, vendedores, quedas e crescimentos, preços x tabela, pedidos x faturamento) e os filtros. O sistema baixa um **PowerPoint** pronto para a diretoria, com gráficos editáveis e os números exatos.'],
            ['/import|planilha|relatorio do uno|subir (os )?dados|carregar/', 'importacao', 'Para importar: abra **Importação de dados**, escolha o tipo (relatório de vendas, de notas, tabela de preços ou cadastro de produtos), envie o arquivo e confira a **prévia** antes de confirmar. Registros repetidos são ignorados e o que não bater vira pendência.'],
            ['/regra|situac|nop|indicador(es)? (nao|zerad)|marcar|o que conta/', 'regras', 'As **Regras dos indicadores** dizem quais situações de pedido e quais NOPs de nota entram em vendas e faturamento. Marque as que contam e salve; o dashboard recalcula na hora.'],
            ['/propost|orcament/', 'propostas', 'Em **Propostas > Nova proposta**: escolha o cliente e a coluna de ICMS, adicione os itens (código e quantidade), ajuste desconto, frete e preço target, salve e gere o PDF.'],
            ['/preco|tabela/', 'tabelas', 'Para ver preços: use a **pesquisa de preço no topo** (tecla /) ou abra **Tabelas de preços**. A tabela vigente aparece no cabeçalho.'],
            ['/desconto|analise de preco|tabela x venda/', 'precos', 'A **Análise de preços** compara Tabela x Venda, Tabela x Faturamento e Venda x Faturamento, com o ICMS do item e o frete do cliente. Ordene por “Maior desconto”.'],
            ['/dashboard|grafico|indicador|kpi/', 'dashboard', 'O **Dashboard gerencial** mostra vendas e faturamento, evolução mensal, comparação anual, mapa por estado e rankings. Use os filtros de ano, base, UF e vendedor.'],
            ['/cliente|cnpj|frete do cliente/', 'clientes', 'Em **Clientes** você consulta e edita o cadastro (CNPJ, grupo econômico, UF e % de frete). O botão de CNPJ preenche o endereço pela Receita.'],
            ['/grupo/', 'grupos', 'Em **Grupos econômicos** você cria grupos (Equatorial, Energisa…) e associa as distribuidoras de cada um.'],
            ['/produto|familia|cabo/', 'produtos', 'Em **Produtos e famílias** você vê cada produto pelo código UNO, a unidade (MT/KG) e a família; dá para editar ou juntar famílias.'],
            ['/pendenc/', 'pendencias', 'A **Central de pendências** lista o que precisa de atenção: ICMS não identificado, cliente/produto fora do cadastro, tabela do mês ausente etc. Trate e justifique cada uma.'],
            ['/inteligencia|queda|alerta/', 'inteligencia', 'A **Inteligência Comercial** traz resumos prontos: quedas e crescimentos por família e cliente, comparando períodos equivalentes.'],
            ['/senha|minha conta|perfil/', 'perfil', 'Em **Minha conta** (menu lateral, embaixo) você troca sua senha.'],
            ['/usuario|permiss|acesso/', 'usuarios', 'Em **Usuários e permissões** (só o gestor) você cria usuários e escolhe o que cada um pode ver.'],
            ['/resumo semanal|e-?mail/', 'resumo', 'O **Resumo semanal** (só o gestor) envia por e-mail as vendas e o faturamento da semana, as quedas e as notícias.'],
            ['/instalar|app|celular|aplicativo/', 'instalar', 'Para instalar como app: no Chrome/Edge, clique em **Instalar app** no topo (ou no menu do navegador, “Instalar”). No iPhone: Compartilhar > Adicionar à Tela de Início.'],
            ['/tema|escuro|claro/', 'tema', 'O botão de sol/lua no topo alterna entre o tema claro e o escuro.'],
        ];
        $urls = ['regras' => ['/comercial/regras', 'gestor'], 'perfil' => ['/perfil', null], 'usuarios' => ['/usuarios', 'gestor'], 'resumo' => ['/resumo-semanal', 'gestor'], 'instalar' => [null, null], 'tema' => [null, null]];

        foreach ($topicos as [$re, $chave, $texto]) {
            if (!preg_match($re, $t)) {
                continue;
            }

            $blocos = [$this->texto($texto)];

            if (isset($urls[$chave])) {
                [$url, $perm] = $urls[$chave];

                if ($url !== null && ($perm === null || $this->usuario->ehGestor())) {
                    $blocos[] = ['tipo' => 'link', 'url' => $url, 'rotulo' => 'Ir para lá'];
                } elseif ($perm === 'gestor' && !$this->usuario->ehGestor()) {
                    $blocos[] = $this->texto('Essa parte é só do gestor.');
                }
            } else {
                $item = Menu::item($chave);

                if ($item !== null && ($item['perm'] === null || $this->usuario->pode($item['perm']))) {
                    $blocos[] = ['tipo' => 'link', 'url' => $item['url'], 'rotulo' => 'Abrir ' . $item['rotulo']];
                } elseif ($item !== null) {
                    $blocos[] = $this->texto('Seu usuário ainda não tem acesso a essa tela; peça ao gestor.');
                }
            }

            return $this->resposta($blocos, ['Ver o tutorial do sistema', 'O que você sabe responder?']);
        }

        return null;
    }

    private function capacidades(): array
    {
        $exemplos = [];

        if ($this->pode('vendas')) {
            array_push($exemplos, 'Qual o maior cliente do mês?', 'Qual cabo mais vendido no ano?', 'Top 10 clientes em metros', 'Quanto vendemos em março?', 'Vendas mês a mês');
        }

        if ($this->pode('faturamento')) {
            array_push($exemplos, 'Quanto faturamos no mês passado?', 'Quais famílias caíram em relação ao ano passado?');
        }

        if ($this->pode('vendas') && $this->pode('faturamento')) {
            $exemplos[] = 'Quanto falta faturar dos pedidos?';
        }

        if ($this->usuario->pode('comercial.precos')) {
            array_push($exemplos, 'Qual o maior desconto?', 'Qual cliente teve mais desconto?');
        }

        if ($this->usuario->pode('comercial.tabelas.ver') || $this->usuario->pode('comercial.propostas')) {
            $exemplos[] = 'Qual a tabela vigente?';
        }

        if ($this->usuario->pode('comercial.pendencias.ver')) {
            $exemplos[] = 'Quantas pendências abertas?';
        }

        $exemplos[] = 'Como importo os relatórios?';

        return $this->resposta([
            $this->texto('Sou o **Neozin** ⚡, o assistente da NeoCable. Respondo com os números **exatos** do sistema, com as mesmas regras do dashboard, sem inventar nada. Pode escrever do seu jeito: entendo datas como “mês passado”, “em março”, “1º trimestre”, “últimos 90 dias”, e filtros como cliente, grupo, estado, família, vendedor ou código do produto.'),
            $this->texto('Também explico onde fica cada coisa no sistema e mostro o **tutorial** quando você quiser.'),
        ], array_slice($exemplos, 0, 8));
    }

    private function naoEntendi(string $t): array
    {
        return $this->resposta([
            $this->texto('Hmm, essa eu não peguei. 🤔 Tente com outras palavras, por exemplo: **maior cliente do mês**, **cabo mais vendido no ano**, **quanto faturamos em novembro** ou **maior desconto**.'),
        ], $this->sugestoesIniciais());
    }

    // --- consultas auxiliares --------------------------------------------------

    /** Filtros de Indicadores::de a partir dos slots e do periodo. */
    private function filtros(array $s, array $periodo): array
    {
        $f = [];

        if (!$periodo['tudo']) {
            $f['de'] = $periodo['de'];
            $f['ate'] = $periodo['ate'];
        }

        foreach (['uf', 'regiao', 'grupo', 'vendedor', 'produto'] as $k) {
            if (isset($s['filtros'][$k])) {
                $f[$k] = $s['filtros'][$k];
            }
        }

        foreach (['clientes', 'familias'] as $k) {
            if (isset($s['filtros'][$k])) {
                $f[$k] = array_map('intval', (array) $s['filtros'][$k]);
            }
        }

        return $f;
    }

    /** Mesmos filtros sobre as linhas da Analise de precos (alias y). @return array{0:string, 1:array} */
    private function filtrosItens(array $s, array $periodo, string $a, string $data): array
    {
        $w = '';
        $p = [];

        if (!$periodo['tudo']) {
            $w .= " AND $a.$data BETWEEN ? AND ?";
            array_push($p, $periodo['de'], $periodo['ate']);
        }

        $fl = $s['filtros'] ?? [];

        if (isset($fl['uf'])) {
            $w .= " AND $a.uf = ?";
            $p[] = $fl['uf'];
        }

        if (isset($fl['regiao'])) {
            $ufs = array_keys(array_filter(Regioes::POR_UF, static fn ($r) => $r === $fl['regiao'])) ?: ['--'];
            $w .= " AND $a.uf IN ('" . implode("','", $ufs) . "')";
        }

        if (isset($fl['grupo'])) {
            $w .= " AND $a.grupo_id = ?";
            $p[] = (int) $fl['grupo'];
        }

        if (isset($fl['produto'])) {
            $w .= " AND $a.produto_codigo LIKE ?";
            $p[] = $fl['produto'] . '%';
        }

        if (isset($fl['clientes'])) {
            $w .= " AND $a.cliente_id IN (" . implode(',', array_map('intval', (array) $fl['clientes'])) . ')';
        }

        if (isset($fl['familias'])) {
            $w .= " AND $a.familia_id IN (" . implode(',', array_map('intval', (array) $fl['familias'])) . ')';
        }

        if (isset($fl['vendedor'])) {
            $w .= " AND $a.documento IN (SELECT codigo_uno FROM pedidos WHERE vendedor = ?)";
            $p[] = $fl['vendedor'];
        }

        return [$w, $p];
    }

    /**
     * Cliente citado: "cliente X", "cliente 1234", "quanto a X comprou",
     * "vendas para a X". @return array{nome:string, explicito:bool, ids:array<int,int>}|null
     */
    private function clienteCitado(string $resto): ?array
    {
        $resto = trim($resto);
        $nome = null;
        $explicito = false;

        if (preg_match('/\bclientes?\s+(?:(?:o|a|do|da|de)\s+)?(?:codigo\s+)?([a-z0-9][a-z0-9 ]*?)(?=\s+(?:em|no|na|nos|nas|neste|nesse|este|esse|desde|ate|entre|comprou|compra|comprava|tem|teve|foi|faturou|ja|mais|menos|esta|ficou|vendeu|recebeu|pediu)\b|\s*$)/', $resto, $m)) {
            $nome = trim($m[1]);
            $explicito = true;
        } elseif (preg_match('/\b(?:quanto|o que|oque)\s+(?:o|a)\s+([a-z0-9][a-z0-9 ]*?)\s+(?:comprou|compra|comprava|faturou|pediu|levou|gastou)\b/', $resto, $m)
            || preg_match('/\b(?:vend\w*|fatur\w*|pedidos?|notas?|compras?|desconto\w*)\s+(?:para|pra|pro|ao|a|do|da|de|pela|pelo)\s+(?:o\s+|a\s+)?([a-z0-9][a-z0-9 ]*?)\s*$/', $resto, $m)) {
            $nome = trim($m[1]);
        }

        if ($nome === null || strlen($nome) < 3 || in_array(explode(' ', $nome)[0], self::NAO_NOME, true) || in_array($nome, self::NAO_NOME, true)) {
            return null;
        }

        return ['nome' => $nome, 'explicito' => $explicito, 'ids' => $this->acharClientes($nome)];
    }

    private function rotuloClientes(array $ids, string $nome): string
    {
        return count($ids) === 1 ? 'do cliente ' . $this->nomeCliente($ids[0]) : 'dos ' . count($ids) . ' clientes com “' . mb_strtoupper($nome) . '” no nome';
    }

    private function acharGrupo(string $texto): array
    {
        $grupos = $this->consulta('SELECT id, nome FROM grupos_economicos', []);
        $genericos = ['energia', 'distribuidora', 'grupo', 'eletrica', 'eletricidade', 'companhia', 'energetica', 'distribuicao', 'estadual', 'servicos', 'centrais', 'cooperativa', 'brasil', 'norte', 'nordeste', 'sul'];
        $porPalavra = [];

        foreach ($grupos as $g) {
            $nome = Linguagem::normalizar((string) $g['nome']);

            if ($nome !== '' && str_contains($texto, ' ' . $nome . ' ')) {
                return [$g, $nome];
            }

            foreach (explode(' ', $nome) as $p) {
                if (strlen($p) >= 4 && !in_array($p, $genericos, true)) {
                    $porPalavra[$p][] = $g;
                }
            }
        }

        foreach ($porPalavra as $p => $lista) {
            if (count($lista) === 1 && str_contains($texto, ' ' . $p . ' ')) {
                return [$lista[0], $p];
            }
        }

        return [null, ''];
    }

    /** Familias citadas (nome completo, ou o subgrupo: "multiplexado" = fino + grosso). @return array{0:array<int,int>, 1:string, 2:string} */
    private function acharFamilia(string $texto): array
    {
        $familias = $this->consulta("SELECT id, COALESCE(nome_exibicao, TRIM(CONCAT(subgrupo_02, ' ', secao))) AS nome, subgrupo FROM familias", []);
        $norm = static fn (string $x): string => preg_replace('/(\d) ?kv\b/', '$1kv', Linguagem::normalizar($x)) ?? '';
        usort($familias, static fn ($a, $b) => strlen((string) $b['nome']) <=> strlen((string) $a['nome']));

        foreach ($familias as $f) {
            $nome = $norm((string) $f['nome']);

            if (strlen($nome) >= 4 && str_contains($texto, ' ' . $nome . ' ')) {
                return [[(int) $f['id']], (string) $f['nome'], $nome];
            }
        }

        $subgrupos = [];

        foreach ($familias as $f) {
            $sub = $norm((string) $f['subgrupo']);

            if ($sub !== '') {
                $subgrupos[$sub][] = (int) $f['id'];
            }
        }

        uksort($subgrupos, static fn ($a, $b) => strlen($b) <=> strlen($a));

        foreach ($subgrupos as $sub => $ids) {
            $variantes = [$sub, $sub . 's', $sub === 'nu' ? 'nus' : $sub . 's'];

            foreach (array_unique($variantes) as $v) {
                $alvo = strlen($v) >= 4 ? ' ' . $v . ' ' : ' cabos? ' . $v . ' ';

                if (strlen($v) >= 4 ? str_contains($texto, $alvo) : (bool) preg_match('/ cabos? ' . preg_quote($v, '/') . ' /', $texto)) {
                    return [$ids, 'cabos ' . mb_strtoupper($sub === 'nu' ? 'nus' : $sub), strlen($v) >= 4 ? $v : 'cabo ' . $v];
                }
            }
        }

        return [[], '', ''];
    }

    private function acharVendedor(string $termo): ?string
    {
        foreach (Indicadores::vendedores() as $v) {
            $nv = Linguagem::normalizar($v);
            $nome = trim((string) preg_replace('/^\d+\s*/', '', $nv));

            if ($nv === $termo || ($nome !== '' && (str_starts_with($nome, explode(' ', $termo)[0]) || str_starts_with($termo, $nome))) || preg_match('/^' . preg_quote(explode(' ', $termo)[0], '/') . '\b/', $nv)) {
                return $v;
            }
        }

        return null;
    }

    /** @return array<int, int> */
    private function acharClientes(string $nome): array
    {
        // todas as palavras precisam aparecer (em qualquer ordem): "equatorial goias" acha "EQUATORIAL ENERGIA GOIAS"
        $palavras = array_values(array_filter(explode(' ', $nome), static fn ($p) => strlen($p) >= 2 && !in_array($p, ['de', 'do', 'da', 'dos', 'das', 'e', 'sa', 'ltda', 'cia'], true)));

        if ($palavras === []) {
            return [];
        }

        $esc = static fn (string $p): string => '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $p) . '%';
        $porColuna = static fn (string $col): string => '(' . implode(' AND ', array_fill(0, count($palavras), "$col LIKE ?")) . ')';
        $params = [$nome, ...array_map($esc, $palavras), ...array_map($esc, $palavras)];
        $ids = array_map('intval', array_column($this->consulta('SELECT id FROM clientes WHERE codigo_uno = ? OR ' . $porColuna('razao_social') . ' OR ' . $porColuna('nome_fantasia') . ' LIMIT 51', $params), 'id'));

        return count($ids) > 50 ? [] : $ids;
    }

    private function nomeCliente(int $id): string
    {
        $r = $this->consulta('SELECT codigo_uno, razao_social FROM clientes WHERE id = ?', [$id]);

        return $r === [] ? '' : $r[0]['codigo_uno'] . ' · ' . $r[0]['razao_social'];
    }

    /** O mesmo intervalo de dias um mes antes (dia 31 vira o ultimo dia do mes anterior). @return array{de:string, ate:string} */
    private function mesAnterior(string $de, string $ate): array
    {
        $um = static function (string $d): string {
            $x = new DateTimeImmutable($d);
            $inicio = $x->modify('first day of last month');

            return $inicio->modify('+' . (min((int) $x->format('j'), (int) $inicio->format('t')) - 1) . ' days')->format('Y-m-d');
        };

        return ['de' => $um($de), 'ate' => $um($ate)];
    }

    private function consulta(string $sql, array $params): array
    {
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    private function subtrair(string $a, string $b): string
    {
        return (string) $this->consulta('SELECT ROUND(CAST(? AS DECIMAL(30,6)) - CAST(? AS DECIMAL(30,6)), 2) AS d', [$a, $b])[0]['d'];
    }

    // --- permissoes e textos ---------------------------------------------------

    private function pode(string $base): bool
    {
        return $base === 'faturamento'
            ? $this->usuario->pode('comercial.dashboard') || $this->usuario->pode('comercial.faturamento')
            : $this->usuario->pode('comercial.dashboard') || $this->usuario->pode('comercial.vendas');
    }

    /** Bloco explicando por que nao da para responder (sem permissao, sem dados, sem regra). */
    private function bloqueio(string $base): ?array
    {
        $nome = $base === 'vendas' ? 'vendas (pedidos)' : 'faturamento (notas)';

        if (!$this->pode($base)) {
            return $this->texto('Seu usuário não tem acesso a ' . $nome . '. Peça ao gestor, se precisar.');
        }

        if (!Indicadores::temDocumentos($base)) {
            return $this->texto('Ainda não há ' . ($base === 'vendas' ? 'pedidos' : 'notas') . ' importados. Importe o relatório de ' . ($base === 'vendas' ? 'vendas' : 'notas') . ' em **Importação de dados**.');
        }

        if (!Indicadores::temRegra($base)) {
            return $this->texto('Nenhuma ' . ($base === 'vendas' ? 'situação de pedido' : 'NOP de nota') . ' está marcada para contar em ' . $nome . '. O gestor marca em **Regras dos indicadores**.');
        }

        return null;
    }

    private function periodo(array $s): array
    {
        return $s['periodo'] ?? Linguagem::anoCorrente($this->hoje);
    }

    /** "neste mês (…) no estado SP do grupo X" */
    private function onde(array $periodo): string
    {
        $partes = [$periodo['rotulo']];

        foreach ($this->rotulosFiltro as $r) {
            $partes[] = $r;
        }

        return implode(', ', $partes);
    }

    private function periodoCurto(array $periodo): string
    {
        $r = $periodo['rotulo'];

        return trim((string) preg_replace('/\s*\(.*\)$/', '', $r));
    }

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

    /** Quantidade exata, sem zeros a direita: "1.234,5". */
    private function qtd(?string $v): string
    {
        if ($v === null) {
            return '0';
        }

        $f = Formato::valor($v, 3);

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

    private function kmTexto(?string $mt): ?string
    {
        if ($mt === null || (float) $mt == 0.0) {
            return null;
        }

        $km = (string) $this->consulta('SELECT CAST(? AS DECIMAL(30,6)) / 1000 AS km', [$mt])[0]['km'];

        return '= ' . $this->qtd($km) . ' km de cabo';
    }

    private function medida(array $linha, string $ordem): string
    {
        return match ($ordem) {
            'mt' => $this->qtd($linha['mt']) . ' m',
            'kg' => $this->qtd($linha['kg']) . ' kg',
            default => $this->reais($linha['valor']),
        };
    }

    // --- mercado ---------------------------------------------------------------

    private function mercado(string $t): ?array
    {
        $metal = (bool) preg_match('/\b(aluminio|cobre|lme|metal|metais)\b/', $t);
        $dolar = (bool) preg_match('/\b(dolar|dolares|cambio|usd|moeda americana)\b/', $t)
            || (!$metal && (bool) preg_match('/^(qual (e )?a |como (esta|ta) a )?cotacao( de hoje| hoje| atual)?$/', $t));
        $noticia = (bool) preg_match('/\b(noticias?|novidades?|manchetes?|acontecendo no (mercado|setor)|o que ha de novo)\b/', $t);

        if ($noticia) {
            return $this->noticias($t);
        }

        if ($dolar) {
            return $this->dolar($metal);
        }

        if ($metal && !preg_match('/\b(vend\w*|fatur\w*|cliente\w*|pedido\w*|desconto\w*|tabela|preco do cabo|cabo\w*|nu|ca|caa|cal|familia\w*)\b/', $t)) {
            return $this->resposta([$this->metalPendente()], ['Quanto está o dólar?', 'Notícias de metais']);
        }

        return null;
    }

    private function dolar(bool $citouMetal): array
    {
        $d = ResumoSemanal::dolar();

        if ($d === null) {
            return $this->resposta([$this->texto('Não consegui buscar a cotação do dólar agora. Tente de novo em instantes; a cotação também aparece na faixa do topo da tela.')], ['Notícias de economia']);
        }

        $itens = [['rotulo' => 'Dólar comercial · compra', 'valor' => 'R$ ' . Formato::valor($d['valor'], 4), 'extra' => null]];

        if ($d['venda'] !== null) {
            $itens[] = ['rotulo' => 'Dólar comercial · venda', 'valor' => 'R$ ' . Formato::valor($d['venda'], 4), 'extra' => null];
        }

        if ($d['variacao'] !== null) {
            $v = number_format((float) $d['variacao'], 2, ',', '.');
            $itens[] = ['rotulo' => 'Variação no dia', 'valor' => (str_starts_with($d['variacao'], '-') ? '' : '+') . $v . '%', 'extra' => null,
                'tendencia' => str_starts_with($d['variacao'], '-') ? 'baixa' : 'alta'];
        }

        $hora = $d['hora'] !== null && strtotime($d['hora']) ? date('d/m/Y H:i', (int) strtotime($d['hora'])) : null;
        $blocos = [
            $this->texto('Cotação do **dólar comercial** agora' . ($hora !== null ? ' (atualizada em ' . $hora . ')' : '') . ':'),
            ['tipo' => 'numeros', 'itens' => $itens],
            $this->texto('Fonte: AwesomeAPI (mercado de câmbio). A faixa do topo da tela atualiza sozinha.'),
        ];

        if ($citouMetal) {
            $blocos[] = $this->metalPendente();
        }

        return $this->resposta($blocos, ['Notícias de economia', 'Notícias de metais', 'Qual o maior cliente do mês?']);
    }

    private function metalPendente(): array
    {
        return $this->texto('A cotação do **alumínio/cobre (LME)** ainda não está ligada no sistema: falta escolher a fonte oficial dos dados. Enquanto isso, posso mostrar as **notícias de metais**.');
    }

    private function noticias(string $t): array
    {
        $assunto = match (true) {
            (bool) preg_match('/\b(aluminio|cobre|lme|metal|metais)\b/', $t) => 'metais',
            (bool) preg_match('/\b(eletric\w*|energia|aneel|distribuidora\w*|concessionaria\w*|transmissao)\b/', $t) => 'eletrico',
            (bool) preg_match('/\b(cabo|cabos|fios|condutor\w*|abinee)\b/', $t) => 'cabos',
            (bool) preg_match('/\b(economia|dolar|cambio|selic|copom|inflacao|juros)\b/', $t) => 'economia',
            default => null,
        };

        try {
            $itens = \Neo\Core\Noticias::ultimas()['itens'];
        } catch (\Throwable) {
            $itens = [];
        }

        if ($assunto !== null) {
            $itens = array_values(array_filter($itens, static fn ($n) => ($n['assunto'] ?? '') === $assunto));
        }

        usort($itens, static fn ($a, $b) => (int) ($b['data'] ?? 0) <=> (int) ($a['data'] ?? 0));
        $itens = array_slice($itens, 0, 5);
        $rotulo = $assunto !== null ? \Neo\Core\Noticias::ASSUNTOS[$assunto][0] : null;

        if ($itens === []) {
            return $this->resposta([$this->texto('Não há notícias' . ($rotulo !== null ? ' de **' . $rotulo . '**' : '') . ' no momento. Elas são buscadas de novo sozinhas a cada poucos minutos.')], ['Quanto está o dólar?']);
        }

        $blocos = [$this->texto('Últimas notícias' . ($rotulo !== null ? ' de **' . $rotulo . '**' : ' do segmento') . ':')];

        foreach ($itens as $n) {
            $quando = !empty($n['data']) ? date('d/m H:i', (int) $n['data']) : '';
            $blocos[] = ['tipo' => 'link', 'url' => (string) $n['link'], 'externo' => true,
                'rotulo' => (string) $n['titulo'], 'detalhe' => trim(($n['rotulo'] ?? '') . ' · ' . ($n['fonte'] ?? '') . ($quando !== '' ? ' · ' . $quando : ''), ' ·')];
        }

        return $this->resposta($blocos, ['Notícias de metais', 'Notícias do setor elétrico', 'Notícias de cabos', 'Quanto está o dólar?']);
    }

    /**
     * Base quando a pergunta nao disse qual: vendas; sem pedidos importados mas
     * com notas, responde pelo faturamento e avisa.
     */
    private function baseAuto(array $s): string
    {
        $base = $s['base'] === 'faturamento' ? 'faturamento' : 'vendas';

        if ($s['base'] === null && $this->pode('faturamento') && !$this->pode('vendas')) {
            return 'faturamento';
        }

        $livre = $s['base'] === null || ($s['base'] === 'vendas' && empty($s['base_fixa']));

        if ($livre && $this->pode('faturamento') && !Indicadores::temDocumentos('vendas')
            && Indicadores::temDocumentos('faturamento') && Indicadores::temRegra('faturamento')) {
            $this->avisos[] = 'Ainda não há pedidos importados, então respondi pelo **faturamento (notas)**.';

            return 'faturamento';
        }

        return $base;
    }

    private function primeiroNome(): string
    {
        return explode(' ', trim($this->usuario->nome))[0];
    }

    private function texto(string $t): array
    {
        return ['tipo' => 'texto', 'texto' => $t];
    }

    /** Link so aparece se o usuario pode abrir a tela. */
    private function link(string $url, string $rotulo, ?string $perm): array
    {
        if ($perm !== null && !$this->usuario->pode($perm)) {
            return ['tipo' => 'nada'];
        }

        return ['tipo' => 'link', 'url' => $url, 'rotulo' => $rotulo];
    }

    /** Sugestoes de abertura, conforme as permissoes do usuario. */
    public function sugestoesIniciais(): array
    {
        $s = [];

        if ($this->pode('vendas')) {
            array_push($s, 'Qual o maior cliente do mês?', 'Qual cabo mais vendido no ano?');
        }

        if ($this->pode('faturamento')) {
            $s[] = 'Quanto faturamos no mês?';
        }

        if ($this->usuario->pode('comercial.precos')) {
            $s[] = 'Qual o maior desconto?';
        }

        $s[] = 'O que você sabe responder?';

        return $s;
    }

    private function resposta(array $blocos, array $sugestoes, ?string $acao = null): array
    {
        foreach ($this->avisos as $a) {
            array_unshift($blocos, ['tipo' => 'aviso', 'texto' => $a]);
        }

        $this->avisos = [];

        return [
            'blocos' => array_values(array_filter($blocos, static fn ($b) => $b['tipo'] !== 'nada')),
            'sugestoes' => array_values(array_unique($sugestoes)),
            'acao' => $acao,
            'contexto' => [],
        ];
    }
}
