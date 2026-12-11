<?php

declare(strict_types=1);

namespace Hub\Controllers;

use Hub\Core\Auth;
use Hub\Core\Controller;
use Hub\Models\Plano;

/**
 * Pagina publica de vendas - unico "site institucional" do Hub (nao ha
 * landing por loja/subdominio como no KADOSYS Igrejas, ja que
 * aqui todas as lojas compartilham o mesmo dominio).
 */
final class LandingController extends Controller
{
    public function index(): void
    {
        if ((new Auth($this->config))->check()) {
            $this->redirect('/dashboard');
        }

        echo $this->view('landing.home', [
            'pageTitle' => 'KADOSYS Hub - Gestão de anúncios do Mercado Livre',
            'planos' => [Plano::ESSENCIAL, Plano::PREMIUM, Plano::ENTERPRISE],
            'trialDias' => Plano::TRIAL_DIAS,
        ], 'site');
    }
}
