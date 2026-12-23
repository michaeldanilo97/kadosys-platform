<?php

use Alelupi\App;
use Alelupi\Sessao;
use Alelupi\Youtube;

$c = App::config('contato');
$wa = preg_replace('/\D+/', '', (string) $c['whatsapp']);
$v = ($v ?? []) + ['assunto' => '', 'nome' => '', 'empresa' => '', 'email' => '', 'telefone' => '', 'mensagem' => ''];
$err = static fn (string $k): string => isset($erros[$k]) ? '<span class="campo-erro" id="e-' . $k . '">' . App::e($erros[$k]) . '</span>' : '';
$inv = static fn (string $k): string => isset($erros[$k]) ? ' aria-invalid="true" aria-describedby="e-' . $k . '"' : '';
$publicos = [
    ['🤝', 'Empresas e marcas', 'Patrocínio de episódios, ações especiais e produtos com a Turma do Alelupi.', 'parceria', '#FF3B5C'],
    ['⛪', 'Igrejas e escolas', 'Use os vídeos no ministério infantil e na escola dominical. Fale com a gente sobre eventos e materiais.', 'igreja', '#2ECC52'],
    ['🧸', 'Licenciamento', 'Livros, brinquedos, roupas e materiais com os personagens.', 'licenciamento', '#1FA8FF'],
    ['📰', 'Imprensa', 'Entrevistas, matérias e informações sobre o canal.', 'imprensa', '#A24BFF'],
];
?>
<section class="secao cabeca">
    <h1 class="titulo-secao"><?= App::arcoiris('Contato e parcerias') ?></h1>
    <p class="secao-sub">Vamos levar a Bíblia em música para mais crianças juntos!</p>
</section>

<section class="secao">
    <div class="grade-publicos">
        <?php foreach ($publicos as [$em, $tit, $txt, $ass, $cor]): ?>
            <a class="publico" href="/contato?assunto=<?= $ass ?>#formulario" style="--cor:<?= $cor ?>">
                <span class="publico-emoji" aria-hidden="true"><?= $em ?></span>
                <b><?= App::e($tit) ?></b>
                <span><?= App::e($txt) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</section>

<section class="secao secao-branca" id="formulario">
    <div class="contato-grade">
        <div>
            <?php if ($enviado): ?>
                <div class="enviado" role="status">
                    <div class="confete" data-confete aria-hidden="true"></div>
                    <img class="pula" src="/assets/img/turma/pipo-acenando.webp" alt="" width="160" height="238">
                    <h2>Mensagem enviada!</h2>
                    <p>Obrigado pelo contato. Vamos responder pelo e-mail que você informou.</p>
                    <a class="botao botao-roxo" href="/">🏠 Voltar ao início</a>
                </div>
            <?php else: ?>
                <h2 class="sub-secao">Envie uma mensagem</h2>
                <?php if (!empty($erros['geral'])): ?><p class="erro-balao" role="alert"><?= App::e($erros['geral']) ?></p><?php endif; ?>
                <?php if ($erros && empty($erros['geral'])): ?><p class="erro-balao" role="alert">Confira os campos marcados.</p><?php endif; ?>
                <form method="post" action="/contato#formulario" class="form-contato" novalidate>
                    <?= Sessao::campoCsrf() ?>
                    <div class="campo-escondido" aria-hidden="true"><label>Não preencha <input name="site" tabindex="-1" autocomplete="off"></label></div>
                    <div class="campo">
                        <label for="c-assunto">Assunto *</label>
                        <select id="c-assunto" name="assunto" required<?= $inv('assunto') ?>>
                            <option value="">Escolha…</option>
                            <?php foreach (App::conteudo('assuntos') as $k => $rot): ?><option value="<?= $k ?>"<?= $v['assunto'] === $k ? ' selected' : '' ?>><?= App::e($rot) ?></option><?php endforeach; ?>
                        </select><?= $err('assunto') ?>
                    </div>
                    <div class="campos-2">
                        <div class="campo"><label for="c-nome">Seu nome *</label><input id="c-nome" name="nome" maxlength="100" autocomplete="name" required value="<?= App::e($v['nome']) ?>"<?= $inv('nome') ?>><?= $err('nome') ?></div>
                        <div class="campo"><label for="c-empresa">Empresa, igreja ou instituição</label><input id="c-empresa" name="empresa" maxlength="120" autocomplete="organization" value="<?= App::e($v['empresa']) ?>"></div>
                    </div>
                    <div class="campos-2">
                        <div class="campo"><label for="c-email">E-mail *</label><input id="c-email" name="email" type="email" maxlength="160" autocomplete="email" required value="<?= App::e($v['email']) ?>"<?= $inv('email') ?>><?= $err('email') ?></div>
                        <div class="campo"><label for="c-tel">WhatsApp ou telefone</label><input id="c-tel" name="telefone" type="tel" maxlength="30" autocomplete="tel" value="<?= App::e($v['telefone']) ?>"<?= $inv('telefone') ?>><?= $err('telefone') ?></div>
                    </div>
                    <div class="campo"><label for="c-msg">Mensagem *</label><textarea id="c-msg" name="mensagem" rows="6" maxlength="3000" required<?= $inv('mensagem') ?>><?= App::e($v['mensagem']) ?></textarea><?= $err('mensagem') ?></div>
                    <label class="check-adulto">
                        <input type="checkbox" name="aceite" value="1"<?= ($v['aceite'] ?? '') === '1' ? ' checked' : '' ?><?= $inv('aceite') ?>>
                        <span>Autorizo o Alelupi a usar estes dados só para responder este contato. Veja a <a href="/privacidade" target="_blank">política de privacidade</a>.</span>
                    </label><?= $err('aceite') ?>
                    <button class="botao botao-grande botao-verde" type="submit">✉️ Enviar mensagem</button>
                </form>
            <?php endif; ?>
        </div>
        <aside class="contato-lado">
            <img src="/assets/img/logo/logo-vertical.webp" alt="" width="200" height="200" loading="lazy">
            <p><b><?= App::e(App::config('frase')) ?></b><br><?= App::e(App::config('slogan')) ?></p>
            <div class="contato-diretos">
                <?php if ($c['email'] !== ''): ?><a class="botao botao-roxo" href="mailto:<?= App::e($c['email']) ?>">✉️ <?= App::e($c['email']) ?></a><?php endif; ?>
                <?php if ($wa !== ''): ?><a class="botao botao-verde" href="https://wa.me/<?= $wa ?>" target="_blank" rel="noopener">💬 WhatsApp</a><?php endif; ?>
                <?php if ($c['instagram'] !== ''): ?><a class="botao botao-rosa" href="<?= App::e($c['instagram']) ?>" target="_blank" rel="noopener">📸 Instagram</a><?php endif; ?>
                <?php if ($c['tiktok'] !== ''): ?><a class="botao botao-azul" href="<?= App::e($c['tiktok']) ?>" target="_blank" rel="noopener">🎵 TikTok</a><?php endif; ?>
                <a class="botao botao-yt" href="<?= App::e(Youtube::urlCanal()) ?>" target="_blank" rel="noopener">▶ YouTube</a>
            </div>
            <p class="contato-aviso">Este formulário é para adultos. Crianças: peçam ajuda ao papai, à mamãe ou a um responsável. 💜</p>
        </aside>
    </div>
</section>
