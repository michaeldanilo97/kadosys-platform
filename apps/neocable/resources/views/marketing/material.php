<?php
use Neo\Core\Icone;
use Neo\Core\MktArquivos;
use Neo\Core\View;
use Neo\Models\MktMaterial;

$b = $config['base_path'] ?? '';
[$tipoRot, $tipoIc, $tipoCor] = MktMaterial::TIPOS[$m['tipo']] ?? MktMaterial::TIPOS['outro'];
$arq = $b . '/comercial/vitrine/' . $m['id'] . '/arquivo';
$video = MktMaterial::videoEmbutido($m['link_externo']);
$validade = MktMaterial::validadeTexto($m['validade']);
$quando = static fn (?string $d) => $d === null ? '—' : date('d/m H:i', (int) strtotime($d));
?>
<div class="mkt mkt-detalhe" style="--tipo: <?= View::e($tipoCor) ?>">
    <section class="mkt-detalhe-palco">
        <div class="mkt-visor">
            <?php if ($video !== null): ?>
                <iframe src="<?= View::e($video) ?>" title="<?= View::e($m['titulo']) ?>" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>
            <?php elseif ($m['mime'] === 'application/pdf'): ?>
                <iframe src="<?= $arq ?>?ver=1#view=FitH" title="<?= View::e($m['titulo']) ?>"></iframe>
            <?php elseif ($m['mime'] !== null && str_starts_with((string) $m['mime'], 'image/')): ?>
                <a href="<?= $arq ?>?ver=1" target="_blank" rel="noopener"><img src="<?= $arq ?>?ver=1" alt="<?= View::e($m['titulo']) ?>"></a>
            <?php elseif ($m['mime'] === 'video/mp4'): ?>
                <video src="<?= $arq ?>?ver=1" controls preload="metadata"<?= $m['previa'] ? ' poster="' . $b . '/comercial/vitrine/' . $m['id'] . '/previa"' : '' ?>></video>
            <?php elseif ($m['previa'] !== null): ?>
                <img src="<?= $b ?>/comercial/vitrine/<?= $m['id'] ?>/previa" alt="<?= View::e($m['titulo']) ?>">
            <?php else: ?>
                <div class="mkt-thumb-arte grande"><span class="mkt-thumb-ic"><?= $tipoIc ?></span><span class="mkt-thumb-ext"><?= View::e(strtoupper(pathinfo((string) $m['nome_original'], PATHINFO_EXTENSION))) ?></span><small>Baixe para abrir no seu computador</small></div>
            <?php endif; ?>
        </div>
        <aside class="mkt-ficha">
            <span class="mkt-tipo estatico"><?= $tipoIc ?> <?= View::e($tipoRot) ?></span>
            <h2><?= View::e($m['titulo']) ?></h2>
            <?php if ($campanha !== null): ?><a class="mkt-campanha-tag" style="--c: <?= View::e($campanha['cor']) ?>" href="<?= $b ?>/comercial/vitrine/campanhas/<?= $campanha['id'] ?>"><?= Icone::svg('megafone') ?> <?= View::e($campanha['titulo']) ?></a><?php endif; ?>
            <?php if ($m['descricao']): ?><p class="mkt-descricao"><?= nl2br(View::e($m['descricao'])) ?></p><?php endif; ?>
            <dl class="mkt-dados">
                <div><dt>Versão</dt><dd>v<?= (int) $m['versao'] ?></dd></div>
                <?php if ($m['tamanho']): ?><div><dt>Arquivo</dt><dd><?= View::e(strtoupper(pathinfo((string) $m['nome_original'], PATHINFO_EXTENSION))) ?> · <?= MktArquivos::tamanhoTexto($m['tamanho']) ?></dd></div><?php endif; ?>
                <?php if ($validade !== null): ?><div><dt>Validade</dt><dd><?= View::e($validade) ?></dd></div><?php endif; ?>
                <div><dt>Uso</dt><dd><?= $m['compartilhavel'] ? 'Pode enviar ao cliente' : '🔒 Só uso interno' ?></dd></div>
            </dl>
            <?php if ($familias !== []): ?><p class="mkt-familias"><?php foreach ($familias as $fn): ?><span><?= View::e($fn) ?></span><?php endforeach; ?></p><?php endif; ?>
            <div class="mkt-ficha-acoes">
                <?php if (MktMaterial::compartilhavel($m)): ?>
                    <button type="button" class="btn btn-primario btn-energia" data-mkt-enviar="<?= $m['id'] ?>" data-titulo="<?= View::e($m['titulo']) ?>"><?= Icone::svg('compartilhar') ?> Enviar ao cliente</button>
                <?php endif; ?>
                <?php if ($m['arquivo'] !== null): ?><a class="btn" href="<?= $arq ?>"><?= Icone::svg('download') ?> Baixar</a><?php endif; ?>
                <?php if ($m['link_externo'] !== null): ?><a class="btn" href="<?= View::e($m['link_externo']) ?>" target="_blank" rel="noopener noreferrer"><?= Icone::svg('olho') ?> Abrir vídeo</a><?php endif; ?>
                <form method="post" action="<?= $b ?>/comercial/vitrine/<?= $m['id'] ?>/favorito"><?= $csrf ?><button class="btn"><?= Icone::svg('estrela') ?> Favorito</button></form>
                <a class="btn btn-pequeno" href="<?= $b ?>/comercial/vitrine/pedidos?titulo=<?= rawurlencode('Variação de: ' . $m['titulo']) ?>">Pedir variação</a>
                <?php if ($gerenciar): ?><a class="btn btn-pequeno" href="<?= $b ?>/marketing/materiais/<?= $m['id'] ?>"><?= Icone::svg('editar') ?> Editar no estúdio</a><?php endif; ?>
            </div>
        </aside>
    </section>

    <?php if ($m['mensagem']): ?>
        <section class="cartao mkt-mensagem">
            <div class="cartao-cabecalho"><div><h2>💬 Mensagem pronta</h2><p class="sub">Texto sugerido pelo marketing. Ao enviar, {cliente}, {vendedor} e {link} são preenchidos.</p></div>
                <button type="button" class="btn btn-pequeno" data-copiar-texto="#mkt-msg"><?= Icone::svg('copiar') ?> Copiar</button></div>
            <p id="mkt-msg" class="mkt-balao"><?= nl2br(View::e($m['mensagem'])) ?></p>
        </section>
    <?php endif; ?>

    <?php if ($meusEnvios !== []): ?>
        <section class="cartao">
            <h2>Você já enviou este material</h2>
            <ul class="mkt-envios-lista">
                <?php foreach ($meusEnvios as $e): ?>
                    <li><strong><?= View::e($e['cliente'] ?: ($e['rotulo'] ?: 'Sem destinatário')) ?></strong>
                        <span class="sub">enviado <?= $quando($e['created_at']) ?></span>
                        <span class="mkt-aberturas<?= (int) $e['aberturas'] > 0 ? ' sim' : '' ?>"><?= (int) $e['aberturas'] > 0 ? '👀 abriu ' . (int) $e['aberturas'] . 'x · última ' . $quando($e['ultima_abertura']) : 'ainda não abriu' ?></span></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if ($relacionados !== []): ?>
        <section class="mkt-relacionados">
            <h2>Combina com</h2>
            <div class="mkt-mini-grade">
                <?php foreach ($relacionados as $r): [$rr, $ri, $rc] = MktMaterial::TIPOS[$r['tipo']] ?? MktMaterial::TIPOS['outro']; ?>
                    <a class="mkt-mini" href="<?= $b ?>/comercial/vitrine/<?= $r['id'] ?>" style="--tipo: <?= $rc ?>">
                        <?php if ($r['previa']): ?><img src="<?= $b ?>/comercial/vitrine/<?= $r['id'] ?>/previa" alt="" loading="lazy"><?php else: ?><span class="mkt-thumb-ic"><?= $ri ?></span><?php endif; ?>
                        <span><small><?= View::e($rr) ?></small><?= View::e($r['titulo']) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/partes-compartilhar.php'; ?>
