<?php
use Neo\Core\View;
use Neo\Models\ResumoSemanal;

$b = $config['base_path'] ?? '';
$semana = $dados['semana'];
?>
<div class="grade-resumo">
    <section class="cartao">
        <h2>Resumo semanal por e-mail</h2>
        <p class="sub">Toda semana o sistema envia aos gestores as vendas e o faturamento da semana anterior (segunda a domingo) comparados com a semana antes dela, as maiores quedas de volume por família, as propostas, o dólar e as principais notícias do segmento.</p>

        <form method="post" action="<?= $b ?>/resumo-semanal">
            <?= $csrf ?>
            <label class="check"><input type="checkbox" name="ativo" value="1"<?= $cfg['ativo'] ? ' checked' : '' ?>> <span>Enviar o resumo automaticamente toda semana</span></label>
            <div class="campo">
                <label for="destinatarios">Destinatários</label>
                <textarea id="destinatarios" name="destinatarios" rows="3" placeholder="Em branco: todos os gestores ativos com e-mail"><?= View::e(implode(', ', $cfg['destinatarios'])) ?></textarea>
                <small>Separe os e-mails por vírgula. Em branco, recebem os gestores ativos com e-mail cadastrado.</small>
            </div>
            <p class="sub">Recebem hoje: <?= $destinos === [] ? '<b>ninguém</b> (nenhum gestor ativo com e-mail)' : View::e(implode(', ', array_column($destinos, 'email'))) ?></p>
            <div class="acoes-form"><button type="submit" class="btn btn-primario">Salvar</button></div>
        </form>

        <hr>
        <h3>Enviar agora</h3>
        <p class="sub">Semana de <?= View::e(ResumoSemanal::rotuloSemana($semana['atual'])) ?><?= $cfg['ultima'] === $semana['chave'] ? ' · <b>já enviada automaticamente</b>' : '' ?>.</p>
        <div class="acoes-form">
            <form method="post" action="<?= $b ?>/resumo-semanal/enviar"><?= $csrf ?><input type="hidden" name="para" value="mim"><button type="submit" class="btn">Enviar um teste para mim</button></form>
            <form method="post" action="<?= $b ?>/resumo-semanal/enviar" data-confirmar="Enviar o resumo desta semana para todos os destinatários?"><?= $csrf ?><input type="hidden" name="para" value="todos"><button type="submit" class="btn btn-primario">Enviar para todos</button></form>
        </div>

        <hr>
        <h3>Agendamento (Cron do cPanel)</h3>
        <p class="sub">Para o envio automático, crie uma tarefa em cPanel › Cron Jobs, por exemplo toda segunda-feira às 7h, com o comando:</p>
        <pre class="codigo-bloco">php <?= View::e($script) ?></pre>
        <p class="sub">Se o cron rodar mais de uma vez na mesma semana, o resumo não é repetido.</p>
    </section>

    <section class="cartao">
        <h2>Prévia do e-mail</h2>
        <iframe class="previa-email" title="Prévia do e-mail do resumo semanal" sandbox srcdoc="<?= View::e($previa) ?>"></iframe>
    </section>
</div>
