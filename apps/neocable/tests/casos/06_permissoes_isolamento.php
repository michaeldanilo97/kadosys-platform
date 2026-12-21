<?php

declare(strict_types=1);

use Neo\Core\Menu;
use Neo\Core\Permissoes;
use Neo\Core\Request;
use Neo\Core\Router;
use Neo\Core\Middleware\AuthMiddleware;
use Neo\Models\Usuario;

// Permissoes checadas no backend (rotas) e isolamento da aplicacao.

/** Rotas registradas em routes/web.php: [metodo, caminho, middlewares]. */
function rotasDaAplicacao(): array
{
    $router = new Router(Request::capture(), '', []);
    require dirname(__DIR__, 2) . '/routes/web.php';
    $prop = new ReflectionProperty(Router::class, 'routes');
    $saida = [];

    foreach ($prop->getValue($router) as $r) {
        $caminho = str_replace(['#^', '$#'], '', $r['regex']);
        $caminho = preg_replace('/\(\?P<(\w+)>\[\^\/\]\+\)/', '{$1}', $caminho);
        $saida[] = [$r['method'], $caminho, $r['middlewares']];
    }

    return $saida;
}

Teste::caso('permissões: toda rota interna exige login e permissão no backend', function (): void {
    $publicas = ['/', '/login', '/logout', '/esqueci-senha', '/redefinir-senha/{token}', '/instalacao', '/m/{token}', '/m/{token}/arquivo', '/m/{token}/previa',
        // TVs da empresa: o player abre so com o link secreto da tela (128 bits)
        '/tv', '/tv/conectar/{segredo}', '/tv/{token}', '/tv/{token}/dados', '/tv/{token}/midia/{id}', '/tv/{token}/logo', '/tv/{token}/visual/{id}/{qual}'];
    $rotas = rotasDaAplicacao();
    Teste::verdade(count($rotas) > 50, 'rotas carregadas (' . count($rotas) . ')');

    foreach ($rotas as [$metodo, $caminho, $mw]) {
        if (in_array($caminho, $publicas, true)) {
            continue;
        }

        Teste::verdade(in_array(AuthMiddleware::class, $mw, true), "$metodo $caminho exige login");

        // /logistica: so login (modulo "em desenvolvimento", sem dados)
        if (preg_match('#^/(comercial|usuarios|log|marketing)(/|$)#', $caminho)) {
            $perm = array_values(array_filter($mw, static fn ($m) => is_string($m) && ($m === 'gestor' || str_starts_with($m, 'perm:'))));
            Teste::verdade($perm !== [], "$metodo $caminho exige permissão");

            foreach ($perm as $p) {
                foreach ($p === 'gestor' ? [] : explode('|', substr($p, 5)) as $chave) {
                    Teste::verdade(Permissoes::existe($chave), "$metodo $caminho: permissão $chave existe no catálogo");
                }
            }
        }
    }
});

Teste::caso('permissões: alterações exigem permissão de edição, não só de leitura', function (): void {
    foreach (rotasDaAplicacao() as [$metodo, $caminho, $mw]) {
        if ($metodo !== 'POST' || !str_starts_with($caminho, '/comercial')) {
            continue;
        }

        foreach ($mw as $m) {
            if (is_string($m) && str_starts_with($m, 'perm:')) {
                Teste::verdade(!str_ends_with($m, '.ver'), "POST $caminho não pode ser liberado só com $m");
            }
        }
    }
});

Teste::caso('permissões: telas de gestor (usuários, regras, critérios, log) só para o gestor', function (): void {
    $somenteGestor = ['/usuarios', '/comercial/regras', '/comercial/inteligencia/criterios', '/log'];

    foreach (rotasDaAplicacao() as [$metodo, $caminho, $mw]) {
        foreach ($somenteGestor as $prefixo) {
            if ($caminho === $prefixo || str_starts_with($caminho, $prefixo . '/')) {
                Teste::verdade(in_array('gestor', $mw, true), "$metodo $caminho exige gestor");
            }
        }
    }
});

Teste::caso('permissões: cada item do menu abre com a mesma permissão da rota', function (): void {
    $porCaminho = [];

    foreach (rotasDaAplicacao() as [$metodo, $caminho, $mw]) {
        if ($metodo === 'GET' && !isset($porCaminho[$caminho])) {
            $porCaminho[$caminho] = $mw;
        }
    }

    foreach (Menu::MODULOS['comercial']['itens'] as $chave => $item) {
        Teste::verdade(isset($porCaminho[$item['url']]), "menu $chave tem rota");
        Teste::verdade(in_array('perm:' . $item['perm'], $porCaminho[$item['url']], true), "menu $chave: rota exige " . $item['perm']);
    }
});

Teste::caso('permissões: usuário só pode o que foi liberado; gestor pode tudo', function (): void {
    $id = Fx::usuario('leitor', ['comercial.dashboard', 'permissao.inexistente']);
    $u = Usuario::find($id);
    $g = Usuario::find(Fx::$gestor);

    Teste::igual(true, $u->pode('comercial.dashboard'), 'permissão liberada');
    Teste::igual(false, $u->pode('comercial.importar'), 'permissão não liberada');
    Teste::igual(false, $u->pode('permissao.inexistente'), 'permissão fora do catálogo ignorada');
    Teste::igual(false, $u->ehGestor(), 'não é gestor');

    foreach (array_keys(Permissoes::CATALOGO) as $p) {
        Teste::igual(true, $g->pode($p), "gestor: $p");
    }
});

Teste::caso('isolamento: banco, sessão e código da Neocable separados das outras aplicações', function (): void {
    $raiz = dirname(__DIR__, 3); // pasta apps/
    $config = (string) file_get_contents(dirname(__DIR__, 2) . '/config/database.php');

    Teste::verdade(str_contains($config, "'kadosys1_neo'"), 'banco padrão próprio (kadosys1_neo)');
    Teste::igual(0, preg_match_all('/kadosys1_(?!neo\b)\w+/', $config), 'nenhum outro banco citado na configuração');

    $sessao = (require dirname(__DIR__, 2) . '/config/config.php')['session_name'] ?? '';
    Teste::igual('neocable_session', $sessao, 'cookie de sessão próprio');

    foreach (glob($raiz . '/*/config/config.php') ?: [] as $arquivo) {
        if (!str_contains($arquivo, '/neocable/')) {
            Teste::verdade(!str_contains((string) file_get_contents($arquivo), "'neocable_session'"), 'sessão não compartilhada com ' . basename(dirname($arquivo, 2)));
        }
    }

    // codigo da Neocable nao le arquivos nem bancos das outras aplicacoes
    $outras = array_map('basename', array_filter(glob($raiz . '/*') ?: [], static fn ($d) => is_dir($d) && basename($d) !== 'neocable'));
    $iterador = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2), FilesystemIterator::SKIP_DOTS));

    foreach ($iterador as $f) {
        $caminho = (string) $f;

        if (!str_ends_with($caminho, '.php') || str_contains($caminho, '/vendor/') || str_contains($caminho, '/tests/')) {
            continue;
        }

        $codigo = (string) file_get_contents($caminho);
        Teste::verdade(preg_match('/kadosys1_(?!neo\b)\w+/', $codigo) === 0, 'sem banco de outra aplicação em ' . basename($caminho));

        foreach ($outras as $app) {
            Teste::verdade(!preg_match('#apps/' . preg_quote($app, '#') . '\b|\.\./' . preg_quote($app, '#') . '/#', $codigo), "sem caminho da aplicação $app em " . basename($caminho));
        }
    }

    // e as outras aplicacoes nao usam o banco nem o codigo da Neocable
    foreach ($outras as $app) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz . '/' . $app, FilesystemIterator::SKIP_DOTS));

        foreach ($it as $f) {
            if (str_ends_with((string) $f, '.php') && !str_contains((string) $f, '/vendor/')) {
                $codigo = (string) file_get_contents((string) $f);
                Teste::verdade(!str_contains($codigo, 'kadosys1_neo') && !str_contains($codigo, 'Neo\\Core') && !str_contains($codigo, 'apps/neocable'), "$app não usa a Neocable (" . basename((string) $f) . ')');
            }
        }
    }
});

Teste::caso('isolamento: testes recusam banco que não seja de teste', function (): void {
    $saida = [];
    $codigo = 0;
    exec('NEO_TESTE_DB=kadosys1_neo ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/rodar.php') . ' 2>&1', $saida, $codigo);

    Teste::igual(2, $codigo, 'saída com erro');
    Teste::verdade(str_contains(implode("\n", $saida), '_teste'), 'mensagem explica a trava');
});
