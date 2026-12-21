<?php

declare(strict_types=1);

use Neo\Core\CatalogoNeo;
use Neo\Core\Database;
use Neo\Models\Concessionaria;
use Neo\Models\GuiaCabos;

// Catalogo tecnico Neocable (site + Catalogo Tecnico 2.2): integridade do JSON, identificacao
// pela descricao sem chute e casamento exato com as tabelas. Padroes das concessionarias.

function catTabela(string $descricao): array
{
    $e = CatalogoNeo::especificacao(CatalogoNeo::identificar($descricao));

    return ['chaves' => array_merge(...array_map(static fn ($t) => array_map(static fn ($r) => ($r['codigo'] ?? '') . '|' . $r['chave'], $t['linhas']), $e['tabelas'] ?: [['linhas' => []]])), 'avisos' => $e['avisos']];
}

Teste::caso('catálogo: JSON íntegro (cada linha da tabela tem um valor por coluna)', function (): void {
    $linhas = CatalogoNeo::linhas();
    Teste::igual(18, count($linhas), '18 linhas de produto');
    Teste::verdade(CatalogoNeo::fonte()['catalogo_versao'] !== '', 'fonte registrada');

    foreach ($linhas as $slug => $l) {
        Teste::igual($slug, $l['slug'], "$slug: slug");
        Teste::verdade(isset(CatalogoNeo::grupos()[$l['grupo']]), "$slug: grupo conhecido");
        Teste::verdade(str_starts_with($l['url'], 'https://neocable.com.br/'), "$slug: página do site");
        foreach ($l['tabelas'] ?? [] as $t) {
            Teste::verdade(in_array($t['chave'], ['formacao', 'secao', 'codigo'], true), "$slug: chave da tabela");
            foreach ($t['linhas'] as $r) {
                Teste::igual(count($t['colunas']), count($r['valores']), "$slug / {$t['titulo']} / {$r['chave']}");
            }
        }
    }

    foreach (CatalogoNeo::glossario() as $g) {
        Teste::verdade($g['termo'] !== '' && $g['texto'] !== '' && in_array($g['fonte'], ['site', 'geral'], true), 'glossário: ' . $g['termo']);
    }
});

Teste::caso('catálogo: identifica a linha só quando a descrição informa a construção', function (): void {
    $casos = [
        'Cabo Duplex 1x1x25+25mm² AL - XLPE - Neutro Nú 1350 - Bobina 2.500m' => 'multiplexados',
        'Cabo Singelo Preto 10 mm² AL - XLPE + PVC - 1 KV - NBR 7287' => 'singelo-xlpe-pvc',
        'Cabo Singelo Azul 70 mm² AL - XLPE' => 'singelo-xlpe',
        'Cabo Singelo Azul 240 mm² AL - HEPR + ST8 (LIVRE DE HALOGÊNEO) - 1 KV' => 'singelo-hepr-st8',
        'Cabo Singelo Preto 400 mm² AL - HEPR + PVC - 1 KV' => null,
        'Cabo Singelo Verde 35 mm² AL - XLPE + ST8 (LIVRE DE HALOGÊNEO) - 1 KV' => null,
        'Cabo Unipolar 50 mm CA - Coberto 15 kV - Cinza - BLOQUEADO' => null,
        'Cabo Unipolar 35 mm - Coberto 15 kV - XLPE + HDPE + SMC - Cinza' => 'protegido-tripla-camada',
        'Cabo Unipolar 70 mm - Coberto 15 kV SMC + XLPE - BLOQUEADO' => null,
        'Cabo Unipolar 185 mm - Coberto 35 kV -  Semi Condutora - XLPE - Cinza' => 'protegido-dupla-semicondutora-35kv',
        'Cabo Unipolar 70 mm - Coberto 25 kV - XLPE + HDPE - Cinza' => 'protegido-dupla-xlpe-hdpe',
        'Seção 50 mm² - Coberto com XLPE Anti Tracking - tensão até 25 kV' => 'protegido-camada-simples',
        'CABO SULFUR  - 1329,6 MCM - LIGA 1120 CAL' => 'nu-cal-1120',
        'CABO HAWK - 477,0 MCM CAA - 4% ICMS' => 'nu-caa',
        'CABO ALUMINIO - 2250 MCM - ACAR - MANAUS' => 'nu-acar',
        'Cabo Aluminio Singelo PRETO NEOFLEX ATOX 120 mm² - 0,6/1kV - HEPR + SHF1' => 'flexivel-neoflex-atox',
        'Cabo Aluminio SOLAR VERMELHO NEOFLEX 10 mm² - 1,8 kV CC' => 'flexivel-solar',
        'Cabo Singelo Fotovoltaico Preto 06 mm² AL - Classe 5 - 1 kV - HALOGEN FREE' => null,
        'Corda 50 mm - Semi Acabado - Redondo Compacto - Nu - 1350' => null,
        'Conector perfurante' => null,
    ];

    foreach ($casos as $d => $esperado) {
        $i = CatalogoNeo::identificar($d);
        Teste::igual($esperado, $i['linha'], $d);
        Teste::verdade($esperado !== null || $i['motivo'] !== null, "$d: diz por que não identificou");
    }

    $mx = CatalogoNeo::identificar('Cabo Triplex Color. 2x1x16+16mm2. AL - XLPE -Neutro Isol Az 1350');
    Teste::igual('Triplex Neutro Isolado', $mx['variante'], 'triplex de neutro isolado');
    Teste::igual('XLPE', $mx['isolacao'], 'isolação lida');
});

Teste::caso('catálogo: casa com a tabela só quando os dados batem exatamente', function (): void {
    Teste::igual(['|Duplex 1x1x25+25'], array_map(static fn ($c) => substr($c, strpos($c, '|')), catTabela('Cabo Duplex 1x1x25+25mm² AL - XLPE - Neutro Nú 1350')['chaves']), 'duplex 25 neutro nu');
    Teste::igual(['Hawk|477,0 MCM'], catTabela('CABO HAWK - 477,0 MCM CAA')['chaves'], 'nu pelo código');

    $dup = catTabela('CABO ALUMINIO - 266,8 MCM - CAA');
    Teste::igual(2, count($dup['chaves']), 'duas construções com a mesma seção');
    Teste::verdade(str_contains(implode(' ', $dup['avisos']), 'Confirme pelo código'), 'e avisa');

    $pe = catTabela('Cabo Duplex 1x1x25+25mm² AL - PE - Neutro Isol Az 1350');
    Teste::igual([], $pe['chaves'], 'PE não usa tabela de XLPE');
    Teste::verdade(str_contains(implode(' ', $pe['avisos']), 'PE'), 'avisa sobre PE');

    $t35 = catTabela('Cabo Unipolar 150 mm - Coberto 35 kV - XLPE + HDPE + SMC - Cinza');
    Teste::igual([], $t35['chaves'], 'seção fora da tabela não aproxima');
    Teste::verdade($t35['avisos'] !== [], 'e avisa');

    Teste::verdade(catTabela('Cabo Aluminio Singelo NEOFLEX ATOX 120 mm² - HEPR + SHF1')['avisos'] !== [], 'Neoflex: tabela só em imagem, avisa');
    Teste::igual([], catTabela('CABO ALUMINIO 35 mm - CAL 6201')['chaves'], 'nu em mm² não casa com tabela em AWG/MCM');
});

Teste::caso('guia: ficha do produto liga descrição, linha e tabela', function (): void {
    $f = Fx::familia('MULTIPLEXADO', 'MULTIPLEXADO GROSSO', '');
    $id = Fx::produto('MX-70', 'MT', $f);
    Database::connection()->prepare('UPDATE produtos SET descricao_tecnica = ? WHERE id = ?')
        ->execute(['Cabo Quadr Color. 3x1x70+70mm² AL - XLPE - Neutro Isol Az 1350', $id]);
    $sem = Fx::produto('ACESS-1', 'MT', null);

    $p = GuiaCabos::produto($id);
    Teste::igual('multiplexados', $p['linha'], 'linha');
    Teste::verdade($p['especificacao']['tabelas'] !== [], 'com linha da tabela');
    Teste::igual('Quadruplex 3x1x70+70 mm²', $p['atributos']['Formação'] ?? null, 'formação lida');
    Teste::igual(null, GuiaCabos::produto($sem)['linha'], 'produto sem construção fica sem linha');
    Teste::igual(null, GuiaCabos::produto(999999), 'inexistente');
    Teste::igual([$id], array_column(GuiaCabos::produtosDaLinha('multiplexados'), 'id'), 'produtos da linha');
});

Teste::caso('concessionárias: cadastro valida e limpa os campos', function (): void {
    Teste::lanca(static fn () => Concessionaria::salvar(['nome' => '  '], null, Fx::$gestor), 'nome', 'nome obrigatório');
    $id = Concessionaria::salvar(['nome' => 'Distribuidora Teste', 'ufs' => 'sp, mg, xx, SP, EX', 'site' => 'exemplo.invalid', 'homologacao' => 'inventada', 'ativo' => '1'], null, Fx::$gestor);
    $c = Concessionaria::buscar($id);
    Teste::igual('SP, MG', $c['ufs'], 'só UFs válidas, sem repetir');
    Teste::igual('https://exemplo.invalid', $c['site'], 'site com https');
    Teste::igual('nao_informado', $c['homologacao'], 'homologação desconhecida vira não informado');
    Teste::lanca(static fn () => Concessionaria::salvar(['nome' => 'Distribuidora Teste'], null, Fx::$gestor), 'Já existe', 'nome único');
    Teste::lanca(static fn () => Concessionaria::salvar(['nome' => 'Outra', 'site' => 'javascript:alert(1)'], null, Fx::$gestor), '', 'link inválido');

    $inativa = Concessionaria::salvar(['nome' => 'Inativa'], null, Fx::$gestor);
    Teste::igual(['Distribuidora Teste'], array_column(Concessionaria::lista(), 'nome'), 'comercial só vê as ativas');
    Teste::igual(2, count(Concessionaria::lista('', true)), 'gestor vê todas');
    Teste::igual(['Distribuidora Teste'], array_column(Concessionaria::lista('MG', true), 'nome'), 'busca por UF');
    Teste::igual([], Concessionaria::lista('%'), 'curinga é texto');

    Teste::lanca(static fn () => Concessionaria::salvarPadrao($id, ['titulo' => ''], null, null, Fx::$gestor), 'título', 'título obrigatório');
    Teste::lanca(static fn () => Concessionaria::salvarPadrao($id, ['titulo' => 'X', 'publicado_em' => '2026-02-30'], null, null, Fx::$gestor), 'Data', 'data inválida');

    $r = Concessionaria::salvarPadrao($id, ['titulo' => 'Rede secundária', 'categoria' => 'rede_secundaria', 'linhas' => ['multiplexados', 'inventada', 'multiplexados'], 'publicado_em' => '2026-01-15'],
        ['arquivo' => str_repeat('a', 32), 'nome_original' => 'norma.pdf', 'tamanho' => 10], null, Fx::$gestor);
    $p = Concessionaria::padrao($r['id']);
    Teste::igual(['multiplexados'], $p['linhas'], 'só linhas do catálogo, sem repetir');
    Teste::igual(null, $r['antigo'], 'primeiro arquivo não substitui nada');

    $r2 = Concessionaria::salvarPadrao($id, ['titulo' => 'Rede secundária', 'categoria' => 'inventada'], ['arquivo' => str_repeat('b', 32), 'nome_original' => 'v2.pdf', 'tamanho' => 20], $r['id'], Fx::$gestor);
    Teste::igual(str_repeat('a', 32), $r2['antigo'], 'troca devolve o arquivo antigo para apagar');
    Teste::igual(null, Concessionaria::padrao($r['id'])['categoria'], 'categoria inexistente não grava');
    $r3 = Concessionaria::salvarPadrao($id, ['titulo' => 'Rede secundária', 'categoria' => 'rede_secundaria', 'remover_arquivo' => '1'], null, $r['id'], Fx::$gestor);
    Teste::igual(str_repeat('b', 32), $r3['antigo'], 'remover devolve o arquivo');
    Teste::igual(null, Concessionaria::padrao($r['id'])['arquivo'], 'sem arquivo');

    Concessionaria::salvarPadrao($id, ['titulo' => 'Compacta', 'linhas' => ['protegido-tripla-camada', 'nu-caa']], null, null, Fx::$gestor);
    Concessionaria::salvarPadrao($inativa, ['titulo' => 'De inativa', 'categoria' => 'rede_secundaria'], null, null, Fx::$gestor);
    Teste::igual(['Rede secundária'], array_column(Concessionaria::padroesPara(null, 'rede_secundaria'), 'titulo'), 'por categoria, só de ativas');
    Teste::igual(['Compacta'], array_column(Concessionaria::padroesPara('nu-caa', 'compacta'), 'titulo'), 'por linha (FIND_IN_SET)');
    Teste::igual([], Concessionaria::padroesPara('nu-ca', null), 'linha parecida não casa');
    Teste::igual([], Concessionaria::padroesPara(null, null), 'sem linha nem categoria');

    Concessionaria::excluir($id, Fx::$gestor);
    Teste::igual(0, (int) Fx::um('SELECT COUNT(*) FROM concessionaria_padroes WHERE concessionaria_id = ?', [$id]), 'excluir leva os padrões');
});
