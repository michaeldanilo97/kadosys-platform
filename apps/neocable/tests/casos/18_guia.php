<?php

declare(strict_types=1);

use Neo\Core\Database;
use Neo\Core\GuiaCenas;
use Neo\Models\GuiaCabos;

// Guia de aplicacao: sugestao so pelo nome, vinculo gravado por pessoa, busca e coerencia das cenas.

function guiaSvg(string $cena): string
{
    $cenaId = $cena;
    $classes = '';
    $rotuloSvg = '';
    ob_start();
    require dirname(__DIR__, 2) . '/resources/views/guia/partes-svg.php';

    return (string) ob_get_clean();
}

Teste::caso('guia: sugestão pela família, sem chutar o que não reconhece', function (): void {
    $casos = [
        [['subgrupo' => 'MULTIPLEXADO', 'subgrupo_02' => 'MULTIPLEXADO FINO', 'secao' => ''], 'ramal'],
        [['subgrupo' => 'MULTIPLEXADO', 'subgrupo_02' => 'MULTIPLEXADO GROSSO', 'secao' => ''], 'rede_secundaria'],
        [['subgrupo' => 'NU', 'subgrupo_02' => 'NU', 'secao' => 'CAA'], 'rede_nua'],
        [['subgrupo' => 'NU', 'subgrupo_02' => 'NU', 'secao' => 'ACAR'], 'rede_nua'],
        [['subgrupo' => 'NU', 'subgrupo_02' => 'NU', 'secao' => '16'], null],
        [['subgrupo' => 'PROTEGIDO - 25 KV', 'subgrupo_02' => 'PROTEGIDO - 25 KV', 'secao' => ''], 'compacta'],
        [['subgrupo' => 'FLEXIVEL SOLAR', 'subgrupo_02' => 'FLEXIVEL SOLAR', 'secao' => ''], 'solar'],
        [['subgrupo' => 'FLEXIVEL', 'subgrupo_02' => 'FLEXIVEL', 'secao' => ''], 'bt_isolado'],
        [['subgrupo' => 'SINGELO', 'subgrupo_02' => 'SINGELO', 'secao' => ''], 'bt_isolado'],
        [['subgrupo' => 'ACESSORIOS', 'subgrupo_02' => 'CONECTOR', 'secao' => ''], null],
    ];

    foreach ($casos as [$f, $esperado]) {
        Teste::igual($esperado, GuiaCabos::sugestao($f), 'sugestão de ' . $f['subgrupo_02'] . ' ' . $f['secao']);
    }
});

Teste::caso('guia: vínculo só vale depois de salvo e só com categoria válida', function (): void {
    $mult = Fx::familia('MULTIPLEXADO', 'MULTIPLEXADO FINO', '');
    $nu = Fx::familia('NU', 'NU', 'CAA');
    $outra = Fx::familia('ACESSORIOS', 'CONECTOR', '');
    $p1 = Fx::produto('TRIPLEX-001', 'MT', $mult);
    Fx::produto('CAA-COCHIN', 'KG', $nu);

    Teste::igual([], GuiaCabos::vinculos(), 'sugestão não grava nada sozinha');
    $r = GuiaCabos::buscar('TRIPLEX-001');
    Teste::igual(null, $r['produtos'][0]['categoria'], 'sem vínculo a busca não inventa a aplicação');

    $total = GuiaCabos::salvar([
        $mult => ['categoria' => 'ramal', 'observacao' => '  Confira duplex/triplex/quadruplex na descrição  '],
        $nu => ['categoria' => 'rede_nua', 'observacao' => ''],
        $outra => ['categoria' => 'inventada', 'observacao' => 'x'],
        999999 => ['categoria' => 'ramal'],
    ], Fx::$gestor);
    Teste::igual(2, $total, 'grava só as válidas de famílias existentes');
    $v = GuiaCabos::vinculos();
    Teste::igual('ramal', $v[$mult]['categoria'], 'multiplexado vinculado');
    Teste::igual('Confira duplex/triplex/quadruplex na descrição', $v[$mult]['observacao'], 'observação sem espaços nas pontas');
    Teste::igual(null, $v[$nu]['observacao'], 'observação vazia vira nula');
    Teste::verdade(!isset($v[$outra]), 'categoria inexistente não grava');

    $r = GuiaCabos::buscar('triplex-001');
    Teste::igual($p1, $r['produtos'][0]['id'], 'acha pelo código (sem diferenciar maiúsculas)');
    Teste::igual('ramal', $r['produtos'][0]['categoria'], 'produto leva à aplicação da família');
    Teste::igual('Confira duplex/triplex/quadruplex na descrição', $r['produtos'][0]['observacao'], 'com a observação');
    Teste::igual('rede_nua', GuiaCabos::buscar('CAA')['familias'][0]['categoria'] ?? null, 'acha pela família');
    Teste::igual(['produtos' => [], 'familias' => []], GuiaCabos::buscar('x'), 'menos de 2 letras não busca');
    Teste::igual([], GuiaCabos::buscar('%')['produtos'], 'curinga do LIKE é texto');

    GuiaCabos::salvar([$mult => ['categoria' => '']], Fx::$gestor);
    Teste::verdade(!isset(GuiaCabos::vinculos()[$mult]), 'categoria vazia remove o vínculo');
    Teste::igual(['rede_nua'], array_keys(array_filter(GuiaCabos::porCategoria(), static fn ($l) => $l !== [])), 'por categoria só com vínculos');

    Database::connection()->prepare('DELETE FROM familias WHERE id = ?')->execute([$nu]);
    Teste::igual([], GuiaCabos::vinculos(), 'família excluída leva o vínculo junto');
});

Teste::caso('guia: cada passo aponta para o que existe na cena', function (): void {
    foreach (GuiaCenas::CENAS as $id => $c) {
        $svg = guiaSvg($id);
        Teste::verdade(str_contains($svg, '<svg') && substr_count($svg, '<g') > 5, "$id: cena desenhada");
        $dom = new DOMDocument();
        Teste::verdade(@$dom->loadXML($svg) !== false, "$id: SVG bem formado");

        foreach ($c['passos'] as $n => $p) {
            $rot = "$id passo " . ($n + 1);
            Teste::verdade(in_array($p['tipo'], ['info', 'clique', 'escolha', 'explorar'], true), "$rot: tipo conhecido");
            Teste::igual(4, count($p['camera']), "$rot: câmera");
            foreach ($p['foco'] as $f) {
                Teste::verdade(str_contains($svg, 'id="' . $f . '"'), "$rot: foco $f existe");
            }
            if ($p['tipo'] === 'clique') {
                Teste::verdade(str_contains($svg, 'data-alvo="' . $p['alvo'] . '"'), "$rot: alvo {$p['alvo']} existe");
                foreach (array_keys($p['erros'] ?? []) as $e) {
                    Teste::verdade(str_contains($svg, 'data-alvo="' . $e . '"'), "$rot: alvo errado $e existe");
                }
            }
            if ($p['tipo'] === 'explorar') {
                foreach ($p['alvos'] as $a) {
                    Teste::verdade(str_contains($svg, 'data-alvo="' . $a . '"') && isset($p['textos'][$a]), "$rot: $a existe e tem texto");
                }
            }
            if ($p['tipo'] === 'escolha') {
                Teste::igual(1, count(array_filter($p['opcoes'], static fn ($o) => $o['certo'])), "$rot: uma resposta certa");
            }
        }

        foreach ($c['quiz'] as $k => $q) {
            Teste::verdade(isset($q['o'][$q['c']]) && $q['e'] !== '', "$id quiz " . ($k + 1) . ': resposta e explicação');
        }
    }

    Teste::igual(array_sum(array_map(static fn ($c) => count($c['quiz']), GuiaCenas::CENAS)), count(GuiaCenas::desafio()), 'desafio usa todas as perguntas');
    Teste::verdade(str_contains(GuiaCenas::estadoFinal('ramal'), 'fases-2') && !str_contains(GuiaCenas::estadoFinal('ramal'), 'mostra-corte'), 'miniatura com o estado final');
});

Teste::caso('guia: categorias apontam para linhas e cenas que existem', function (): void {
    foreach (\Neo\Core\GuiaCategorias::CATEGORIAS as $id => $c) {
        Teste::verdade($c['cena'] === null || GuiaCenas::existe($c['cena']), "$id: cena existe");
        Teste::verdade($c['cena'] === null || $c['cena'] === $id, "$id: id igual ao da cena (vínculos antigos)");
        foreach ($c['linhas'] as $l) {
            Teste::verdade(\Neo\Core\CatalogoNeo::linha($l) !== null, "$id: linha $l existe");
        }
    }
    foreach (array_keys(GuiaCenas::CENAS) as $cena) {
        Teste::verdade(\Neo\Core\GuiaCategorias::existe($cena), "cena $cena tem categoria");
    }
    Teste::igual(['rede_secundaria', 'ramal'], \Neo\Core\GuiaCategorias::daLinha('multiplexados'), 'multiplexado atende rede secundária e ramal');
});
