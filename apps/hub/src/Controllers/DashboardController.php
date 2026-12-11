<?php

declare(strict_types=1);

namespace Hub\Controllers;

use Hub\Core\Auth;
use Hub\Core\Controller;
use Hub\Core\MercadoLivreClient;
use Hub\Models\Anuncio;
use Hub\Models\ContaMl;
use Hub\Models\Loja;

/**
 * Painel principal: numeros dos anuncios (a partir da copia local
 * sincronizada - sem bater na API do Mercado Livre a cada abertura),
 * anuncios que precisam de atencao (sem estoque/estoque baixo), os mais
 * vendidos e o estado das contas conectadas.
 */
final class DashboardController extends Controller
{
    public function index(): void
    {
        $user = (new Auth($this->config))->user();
        $loja = $user !== null ? Loja::find($user->lojaId) : null;

        if ($user === null || $loja === null) {
            $this->redirect('/login');
        }

        echo $this->view('dashboard.index', [
            'pageTitle' => 'Painel - KADOSYS Hub',
            'activeMenu' => 'painel',
            'user' => $user,
            'loja' => $loja,
            'contas' => ContaMl::daLoja($loja->id),
            'resumo' => Anuncio::resumo($loja->id),
            'atencao' => Anuncio::precisandoAtencao($loja->id),
            'maisVendidos' => Anuncio::maisVendidos($loja->id),
            'integracaoConfigurada' => (new MercadoLivreClient())->configurado(),
        ], 'dashboard');
    }
}
