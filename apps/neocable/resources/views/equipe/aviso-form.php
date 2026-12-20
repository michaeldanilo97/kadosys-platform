<?php
use Neo\Core\Avatar;
use Neo\Core\Icone;
use Neo\Core\Setores;
use Neo\Core\View;
use Neo\Models\Aviso;

$b = $config['base_path'] ?? '';
$f = $form ?? [];
$v = static fn (string $c, string $p = '') => View::e(is_string($f[$c] ?? null) ? $f[$c] : $p);
$publico = is_string($f['publico'] ?? null) ? $f['publico'] : 'setores';
$setSel = is_array($f['setores'] ?? null) ? $f['setores'] : [];
$usuSel = array_map('intval', is_array($f['usuarios'] ?? null) ? $f['usuarios'] : []);
$nivel = is_string($f['nivel'] ?? null) && isset(Aviso::NIVEIS[$f['nivel']]) ? $f['nivel'] : 'importante';
?>
<form class="aviso-editor" method="post" action="<?= $b ?>/equipe/avisos" data-aviso-editor data-total="<?= count($equipe) ?>">
    <?= $csrf ?>
    <section class="cartao">
        <h2>Novo aviso</h2>
        <p class="sub">Aparece na tela de quem recebe, com destaque, e só sai quando a pessoa clicar em “Entendi”.</p>

        <div class="campo"><label>Nível</label>
            <div class="aviso-niveis">
                <?php foreach (Aviso::NIVEIS as $k => [$r, $i]): ?>
                    <label class="nivel-<?= $k ?>"><input type="radio" name="nivel" value="<?= $k ?>"<?= $nivel === $k ? ' checked' : '' ?>><span><b><?= $i ?></b><?= $r ?><small><?= ['info' => 'Cartão discreto no canto', 'importante' => 'Janela no centro com som', 'urgente' => 'Tela cheia piscando com som'][$k] ?></small></span></label>
                <?php endforeach; ?>
            </div></div>
        <div class="campo"><label for="av-titulo">Título</label><input id="av-titulo" name="titulo" maxlength="150" required value="<?= $v('titulo') ?>" placeholder="Ex.: Nova tabela de preços a partir de segunda" data-av="titulo"></div>
        <div class="campo"><label for="av-msg">Mensagem</label><textarea id="av-msg" name="mensagem" rows="5" maxlength="4000" required placeholder="O que mudou, o que cada um precisa fazer e até quando." data-av="mensagem"><?= $v('mensagem') ?></textarea></div>
        <div class="campo"><label for="av-link">Link (opcional)</label><input id="av-link" name="link" maxlength="500" value="<?= $v('link') ?>" placeholder="https://… ou /comercial/vitrine/12"><small>Vira um botão “Abrir” no aviso.</small></div>

        <div class="campo"><label>Para quem</label>
            <nav class="segmentado aviso-publico" role="radiogroup">
                <?php foreach (['setores' => 'Setores', 'pessoas' => 'Pessoas', 'misto' => 'Setores + pessoas', 'todos' => 'Toda a empresa'] as $k => $r): ?>
                    <label><input type="radio" name="publico" value="<?= $k ?>"<?= $publico === $k ? ' checked' : '' ?> data-av-publico><span><?= $r ?></span></label>
                <?php endforeach; ?>
            </nav></div>
        <div class="campo" data-av-bloco="setores">
            <label>Setores</label>
            <div class="aviso-setores">
                <?php foreach (Setores::LISTA as $s): ?>
                    <label><input type="checkbox" name="setores[]" value="<?= View::e($s) ?>"<?= in_array($s, $setSel, true) ? ' checked' : '' ?> data-av-setor data-qtd="<?= (int) ($porSetor[$s] ?? 0) ?>"><span><?= View::e($s) ?><small><?= (int) ($porSetor[$s] ?? 0) ?> pessoa(s)</small></span></label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="campo" data-av-bloco="pessoas">
            <label>Pessoas</label>
            <label class="busca-campo"><?= Icone::svg('busca') ?><input type="search" placeholder="Buscar pessoa" data-filtrar-linhas=".aviso-pessoas label"></label>
            <div class="aviso-pessoas">
                <?php foreach ($equipe as $p): ?>
                    <label data-setor="<?= View::e((string) $p['setor']) ?>"><input type="checkbox" name="usuarios[]" value="<?= (int) $p['id'] ?>"<?= in_array((int) $p['id'], $usuSel, true) ? ' checked' : '' ?> data-av-pessoa>
                        <?= Avatar::html($b, $p['nome'], $p['foto_arquivo'], 'avatar avatar-sm') ?><span><?= View::e($p['nome']) ?><small><?= View::e((string) ($p['setor'] ?? 'Sem setor')) ?></small></span></label>
                <?php endforeach; ?>
            </div>
        </div>
        <p class="aviso-alcance" data-av-alcance></p>

        <div class="campos-2">
            <div class="campo"><label for="av-ini">Disparar em <span class="sub">(vazio = agora)</span></label><input type="datetime-local" id="av-ini" name="inicio" value="<?= $v('inicio') ?>"></div>
            <div class="campo"><label for="av-fim">Sai do ar em <span class="sub">(opcional)</span></label><input type="datetime-local" id="av-fim" name="fim" value="<?= $v('fim') ?>"></div>
        </div>
        <label class="check"><input type="checkbox" name="enviar_email" value="1"<?= ($f['enviar_email'] ?? '') === '1' ? ' checked' : '' ?>> <span>Enviar também por e-mail para quem recebe</span></label>
        <?php if ($usuario->pode('marketing.tv')): ?><label class="check"><input type="checkbox" name="na_tv" value="1"<?= ($f['na_tv'] ?? '') === '1' ? ' checked' : '' ?>> <span>Passar também nas TVs da empresa enquanto estiver no ar</span></label><?php endif; ?>
        <div class="form-acoes">
            <a class="btn" href="<?= $b ?>/equipe/avisos">Cancelar</a>
            <button type="button" class="btn" data-av-testar><?= Icone::svg('olho') ?> Ver como chega</button>
            <button class="btn btn-primario btn-energia" type="submit"><?= Icone::svg('enviar') ?> Disparar aviso</button>
        </div>
    </section>
    <aside class="aviso-previa">
        <div class="mkt-previa-rotulo">Como aparece na tela</div>
        <div class="aviso-alerta-demo" data-av-demo>
            <div class="alerta-aviso-caixa nivel-<?= $nivel ?>" data-av-caixa>
                <span class="alerta-aviso-selo" data-av-selo><?= Aviso::NIVEIS[$nivel][1] ?> <?= Aviso::NIVEIS[$nivel][0] ?></span>
                <h3 data-av-titulo>Título do aviso</h3>
                <p data-av-mensagem>A mensagem aparece aqui.</p>
                <small>De <?= View::e($usuario->nome) ?> · agora</small>
                <span class="btn btn-primario">Entendi</span>
            </div>
        </div>
    </aside>
</form>
