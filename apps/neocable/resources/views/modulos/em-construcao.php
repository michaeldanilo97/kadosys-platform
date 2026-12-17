<?php use Neo\Core\Icone; use Neo\Core\View; ?>
<section class="cartao vazio">
    <div class="ic"><?= Icone::svg($item['icone']) ?></div>
    <span class="etiqueta etiqueta-cobre">Previsto para a Fase <?= (int) $item['fase'] ?></span>
    <h2 style="margin-top:0.8rem"><?= View::e($item['rotulo']) ?></h2>
    <p><?= View::e($item['descricao']) ?></p>
    <p>Esta tela ainda não tem dados: ela será liberada na Fase <?= (int) $item['fase'] ?>, depois da validação das fases anteriores. Nenhum número é exibido antes de existir importação real.</p>
</section>
