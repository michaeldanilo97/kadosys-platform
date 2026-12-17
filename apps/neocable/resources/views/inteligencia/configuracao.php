<?php
use Neo\Core\Formato;
use Neo\Core\View;
use Neo\Models\Inteligencia;

$b = $config['base_path'] ?? '';
?>
<p><a href="<?= $b ?>/comercial/inteligencia">‹ Inteligência Comercial</a></p>
<section class="cartao">
    <h2>Critérios da Inteligência Comercial</h2>
    <p class="sub">Definem quando uma variação é relevante para aparecer nos alertas e nos textos. Valem para todos os usuários. Os números continuam calculados dos registros importados; só muda o que é destacado.</p>
    <form method="post" action="<?= $b ?>/comercial/inteligencia/criterios" style="max-width:620px">
        <?= $csrf ?>
        <?php foreach (Inteligencia::CONFIG as $chave => $c): ?>
            <div class="campo">
                <label for="<?= $chave ?>"><?= View::e($c['rotulo']) ?> (<?= $c['unidade'] ?>)</label>
                <input id="<?= $chave ?>" name="<?= $chave ?>" value="<?= View::e(Formato::numero($cfg[$chave])) ?>" inputmode="decimal" required>
                <small><?= View::e($c['ajuda']) ?> Padrão: <?= View::e(Formato::numero($c['padrao'])) ?>.</small>
            </div>
        <?php endforeach; ?>
        <div><button type="submit" class="btn btn-primario">Salvar critérios</button></div>
    </form>
</section>
