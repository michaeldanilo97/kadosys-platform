<?php

use Hub\Models\Plano;

/**
 * @var array $config
 * @var array<int, string> $planos
 * @var int $trialDias
 */
$basePath = $config['base_path'] ?? '';

$recursos = [
    ['icone' => 'bi-plug-fill', 'titulo' => 'Conexão oficial', 'texto' => 'Conecte sua conta de vendedor pela autorização oficial do Mercado Livre (OAuth) - sem passar sua senha pra ninguém.'],
    ['icone' => 'bi-arrow-repeat', 'titulo' => 'Sincronização completa', 'texto' => 'Todos os seus anúncios trazidos pro painel, de 10 a 10 mil, com barra de progresso e atualização automática diária.'],
    ['icone' => 'bi-lightning-charge-fill', 'titulo' => 'Edição rápida', 'texto' => 'Preço e estoque editados direto na lista e enviados na hora pro Mercado Livre - sem abrir anúncio por anúncio.'],
    ['icone' => 'bi-pause-circle-fill', 'titulo' => 'Pausar e reativar', 'texto' => 'Acabou o estoque ou vai viajar? Pause e reative anúncios em 1 clique.'],
];

$sobre = [
    ['icone' => 'bi-speedometer2', 'titulo' => 'Visão geral num olhar', 'texto' => 'Ativos, pausados, sem estoque, estoque baixo, mais vendidos e valor em estoque - tudo no painel inicial.'],
    ['icone' => 'bi-diagram-3', 'titulo' => 'Várias contas, um painel', 'texto' => 'Vende em mais de uma conta do Mercado Livre? Gerencie todas no mesmo lugar, com filtro por conta.'],
    ['icone' => 'bi-shield-lock', 'titulo' => 'Seguro de verdade', 'texto' => 'Autorização oficial do Mercado Livre, tokens criptografados e acesso revogável a qualquer momento.'],
];

$funcionalidades = [
    ['icone' => 'bi-search', 'titulo' => 'Busca e filtros', 'texto' => 'Encontre qualquer anúncio por título, código MLB ou SKU, filtrando por conta, status e estoque.'],
    ['icone' => 'bi-exclamation-diamond', 'titulo' => 'Alerta de estoque', 'texto' => 'Anúncios ativos sem estoque ou com estoque baixo aparecem em destaque - nada de perder venda por descuido.'],
    ['icone' => 'bi-clock-history', 'titulo' => 'Histórico de alterações', 'texto' => 'Cada mudança de preço, estoque ou status feita pelo painel fica registrada: quem, quando e de quanto pra quanto.'],
    ['icone' => 'bi-trophy', 'titulo' => 'Ranking de vendas', 'texto' => 'Veja seus anúncios mais vendidos e ordene a lista por vendas, preço ou estoque.'],
    ['icone' => 'bi-layers', 'titulo' => 'Variações, Full e catálogo', 'texto' => 'O painel entende anúncios com variações, no Mercado Envios Full e de catálogo - e só deixa editar o que o Mercado Livre permite.'],
    ['icone' => 'bi-phone', 'titulo' => 'Funciona no celular', 'texto' => 'Painel responsivo e instalável como app (PWA) - ajuste um preço de qualquer lugar.'],
];

$beneficios = [
    'Comece a usar em minutos, sem instalar nada',
    'Não pedimos sua senha do Mercado Livre - só a autorização oficial',
    'Suporte por WhatsApp direto com quem construiu o sistema',
    'Sem contrato de fidelidade',
];

$faqs = [
    ['pergunta' => 'Preciso de cartão de crédito pra testar?', 'resposta' => 'Não. O teste de ' . (int) $trialDias . ' dias começa sem cartão nem qualquer cobrança - você só assina se quiser continuar depois.'],
    ['pergunta' => 'Vocês têm acesso à minha senha do Mercado Livre?', 'resposta' => 'Não. A conexão é feita pela autorização oficial do Mercado Livre (OAuth): você entra no próprio site do Mercado Livre e autoriza o KADOSYS Hub. Dá pra revogar esse acesso a qualquer momento, aqui ou no Mercado Livre.'],
    ['pergunta' => 'As alterações vão direto pro Mercado Livre?', 'resposta' => 'Sim. Ao salvar preço, estoque ou pausar um anúncio, a alteração é enviada na hora pela API oficial do Mercado Livre - e só é confirmada no painel depois que o Mercado Livre aceita.'],
    ['pergunta' => 'Funciona com anúncios com variações e no Full?', 'resposta' => 'Sim. Em anúncios com variações o preço é aplicado em todas as variações (o estoque, que é por variação, continua sendo ajustado no Mercado Livre). No Full, o estoque é o do armazém do Mercado Livre, então só o preço é editável.'],
    ['pergunta' => 'Como funciona o pagamento do plano?', 'resposta' => 'Você escolhe entre Pix (QR Code, sem taxa) ou cartão de crédito recorrente via Mercado Pago. Pra trocar de plano ou cancelar, é só chamar o suporte no WhatsApp.'],
    ['pergunta' => 'O que vem por aí?', 'resposta' => 'Responder perguntas de compradores, acompanhar vendas e métricas de visitas, calculadora de margem com as tarifas do Mercado Livre e edição em massa estão nas próximas atualizações.'],
];

?>
<section class="hero">
    <div class="hero-inner">
        <div class="hero-copy reveal">
            <span class="hero-eyebrow">Feito para quem vende no Mercado Livre</span>
            <h1>Seus anúncios do Mercado Livre <span class="text-gradient">sob controle</span>, num só painel</h1>
            <p class="lead">Preço, estoque e status de todos os anúncios - de uma ou várias contas - editados em segundos. Comece grátis por <?= (int) $trialDias ?> dias, sem cartão de crédito.</p>
            <div class="hero-cta">
                <a href="<?= $basePath ?>/cadastro?metodo_pagamento=trial" class="btn-k btn-k-grad">Testar grátis por <?= (int) $trialDias ?> dias</a>
                <a href="#planos" class="btn-k btn-k-outline">Ver planos</a>
            </div>
            <div class="hero-meta">
                <div><strong data-counter="10">0</strong> contas por painel</div>
                <div><strong data-counter="100">0</strong><span class="unit">%</span> API oficial</div>
                <div><strong>Sem senha</strong>, só autorização oficial</div>
            </div>
        </div>

        <div class="hero-panel-wrapper reveal">
            <div class="hero-panel glass-card">
                <div class="hero-panel-header">
                    <span><i class="bi bi-activity"></i> seus anúncios agora</span>
                    <div class="hero-panel-dots"><span></span><span></span><span></span></div>
                </div>
                <div class="hero-panel-body">
                    <div class="hero-row">
                        <span><i class="bi bi-broadcast"></i> Anúncios ativos</span>
                        <span class="tag glow">248</span>
                    </div>
                    <div class="hero-row">
                        <span><i class="bi bi-arrow-repeat"></i> Sincronização</span>
                        <span class="tag">concluída</span>
                    </div>
                    <div class="hero-row">
                        <span><i class="bi bi-tag"></i> Preço atualizado no ML</span>
                        <span class="tag glow">R$ 129,90</span>
                    </div>
                    <div class="hero-row">
                        <span><i class="bi bi-pause-circle"></i> Anúncio pausado</span>
                        <span class="tag">1 clique</span>
                    </div>
                    <div class="hero-row">
                        <span><i class="bi bi-box-seam"></i> Estoque baixo</span>
                        <span class="tag ai">3 anúncios</span>
                    </div>
                </div>
            </div>
            <div class="floating-badge badge-1"><i class="bi bi-lightning-charge"></i> Edição em segundos</div>
            <div class="floating-badge badge-2"><i class="bi bi-diagram-3"></i> Várias contas</div>
        </div>
    </div>
</section>

<section class="site-section reveal" id="sobre">
    <div class="site-section-header">
        <h2>Por que usar o KADOSYS</h2>
        <p>Pensado pra rotina real de quem vende no Mercado Livre - não só pra bonito.</p>
    </div>
    <div class="sobre-grid">
        <?php foreach ($sobre as $item): ?>
            <div class="sobre-item">
                <div class="icone"><i class="bi <?= $item['icone'] ?>"></i></div>
                <h3><?= htmlspecialchars($item['titulo'], ENT_QUOTES, 'UTF-8') ?></h3>
                <p><?= htmlspecialchars($item['texto'], ENT_QUOTES, 'UTF-8') ?></p>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="site-section reveal" id="recursos">
    <div class="site-section-header">
        <h2>O que você vai encontrar</h2>
        <p>O essencial pra gerenciar seus anúncios sem abrir o Mercado Livre a toda hora.</p>
    </div>
    <div class="recursos-grid">
        <?php foreach ($recursos as $recurso): ?>
            <div class="glass-card recurso-card">
                <div class="icone"><i class="bi <?= $recurso['icone'] ?>"></i></div>
                <h3><?= htmlspecialchars($recurso['titulo'], ENT_QUOTES, 'UTF-8') ?></h3>
                <p><?= htmlspecialchars($recurso['texto'], ENT_QUOTES, 'UTF-8') ?></p>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="site-section reveal" id="funcionalidades">
    <div class="site-section-header">
        <h2>Funcionalidades que fazem diferença</h2>
        <p>Recursos além do básico, em todos os planos.</p>
    </div>
    <div class="funcionalidades-grid">
        <?php foreach ($funcionalidades as $item): ?>
            <div class="funcionalidade-card">
                <div class="icone"><i class="bi <?= $item['icone'] ?>"></i></div>
                <div>
                    <h3><?= htmlspecialchars($item['titulo'], ENT_QUOTES, 'UTF-8') ?></h3>
                    <p><?= htmlspecialchars($item['texto'], ENT_QUOTES, 'UTF-8') ?></p>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="site-section reveal" id="beneficios">
    <div class="beneficios-card glass-card">
        <div class="site-section-header" style="margin-bottom: 1.5rem;">
            <h2>Sem letra miúda</h2>
        </div>
        <ul class="beneficios-list">
            <?php foreach ($beneficios as $beneficio): ?>
                <li><i class="bi bi-check-circle-fill"></i> <?= htmlspecialchars($beneficio, ENT_QUOTES, 'UTF-8') ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>

<section class="site-section reveal" id="planos">
    <div class="site-section-header">
        <h2>Planos que cabem no seu bolso</h2>
        <p>Todos com <?= (int) $trialDias ?> dias grátis pra testar antes de decidir. Sem fidelidade.</p>
    </div>
    <div class="planos-grid">
        <?php foreach ($planos as $plano): ?>
            <?php $destaque = $plano === Plano::PREMIUM; ?>
            <div class="glass-card plano-card<?= $destaque ? ' destaque' : '' ?>">
                <?php if ($destaque): ?><span class="selo-destaque">Mais escolhido</span><?php endif; ?>
                <h3><?= htmlspecialchars(Plano::label($plano), ENT_QUOTES, 'UTF-8') ?></h3>
                <p class="plano-preco">
                    R$ <?= number_format(Plano::valorMensal($plano), 2, ',', '.') ?>
                    <small>/mês</small>
                </p>
                <p class="plano-trial-nota"><?= (int) $trialDias ?> dias grátis, depois cobrança mensal</p>
                <ul class="plano-features">
                    <?php foreach (Plano::features($plano) as $feature): ?>
                        <li><i class="bi bi-check-lg"></i> <?= htmlspecialchars($feature, ENT_QUOTES, 'UTF-8') ?></li>
                    <?php endforeach; ?>
                </ul>
                <a href="<?= $basePath ?>/cadastro?plano=<?= urlencode($plano) ?>" class="btn-k btn-k-grad">Começar agora</a>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="site-section reveal" id="faq">
    <div class="site-section-header">
        <h2>Perguntas frequentes</h2>
        <p>Não achou a sua? Chama no WhatsApp que a gente responde.</p>
    </div>
    <div class="faq-list">
        <?php foreach ($faqs as $faq): ?>
            <div class="faq-item glass-card" data-faq-item>
                <button type="button" class="faq-question">
                    <?= htmlspecialchars($faq['pergunta'], ENT_QUOTES, 'UTF-8') ?>
                    <i class="bi bi-chevron-down"></i>
                </button>
                <div class="faq-answer">
                    <p><?= htmlspecialchars($faq['resposta'], ENT_QUOTES, 'UTF-8') ?></p>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<div class="cta-final reveal">
    <h2>Pronto pra cuidar dos seus anúncios em minutos?</h2>
    <p>Comece grátis hoje - sem cartão, sem compromisso.</p>
    <a href="<?= $basePath ?>/cadastro?metodo_pagamento=trial" class="btn-k btn-k-grad">Testar grátis por <?= (int) $trialDias ?> dias</a>
</div>
