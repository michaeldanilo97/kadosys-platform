<?php
use Neo\Core\Icone;
use Neo\Core\View;
use Neo\Models\Tv;

$b = $config['base_path'] ?? '';
$f = $form ?? [];
$online = count(array_filter($telas, static fn ($t) => $t['online']));
$noAr = array_values(array_filter($slides, static fn ($s) => $s['no_ar']));
$av = $identidade['aviso'];
$ciclo = array_sum(array_map(static fn ($s) => $s['duracao'], $noAr)) + $av['duracao'] * count($avisosTv);
$sel = static function (string $nome, array $lista, string $atual): string {
    $h = '<select id="id-' . $nome . '" name="' . $nome . '" data-tvv="' . $nome . '">';
    foreach ($lista as $k => $r) {
        $h .= '<option value="' . View::e((string) $k) . '"' . ((string) $k === $atual ? ' selected' : '') . '>' . View::e($r) . '</option>';
    }
    return $h . '</select>';
};
$nomesTelas = array_column($telas, 'nome', 'id');
$quando = static fn (?string $d) => $d === null ? '' : date('d/m H:i', (int) strtotime($d));
$agenda = static function (array $s) use ($quando): array {
    $c = [];
    if ($s['inicio'] !== null || $s['fim'] !== null) {
        $c[] = ($s['inicio'] !== null ? 'de ' . $quando($s['inicio']) : '') . ($s['fim'] !== null ? ' até ' . $quando($s['fim']) : '');
    }
    if ($s['dias_lista'] !== []) {
        $c[] = implode(' · ', array_map(static fn ($d) => Tv::DIAS[$d], $s['dias_lista']));
    }
    if ($s['hora_ini'] !== null) {
        $c[] = substr((string) $s['hora_ini'], 0, 5) . '–' . substr((string) $s['hora_fim'], 0, 5);
    }
    return $c;
};
?>
<link rel="stylesheet" href="<?= $b ?>/assets/css/tv.css?v=<?= View::assetVersion('assets/css/tv.css') ?>">
<div class="tvp">
<section class="tvp-topo">
    <div>
        <span class="mkt-enviar-selo"><?= Icone::svg('tv') ?> Painel das TVs</span>
        <h2>O que está passando nas TVs da empresa</h2>
        <p class="sub">Imagens, vídeos, textos, avisos e metas do mês em ciclo. Mudou aqui, as TVs atualizam em até 1 minuto.</p>
    </div>
    <div class="tvp-numeros">
        <div><b><?= $online ?><small>/<?= count($telas) ?></small></b><span>TVs ligadas agora</span></div>
        <div><b><?= count($noAr) + count($avisosTv) ?></b><span>slides no ar</span></div>
        <div><b><?= View::e(Tv::tempoTexto($ciclo)) ?></b><span>por volta</span></div>
    </div>
</section>

<section class="cartao">
    <div class="cartao-cabecalho">
        <div><h2>TVs</h2><p class="sub">Cada TV tem um link secreto. O jeito mais fácil: abra <b><?= View::e($urlTv) ?></b> no navegador da TV e digite aqui o código que aparecer.</p></div>
        <div class="form-acoes" style="margin:0">
            <button type="button" class="btn btn-primario btn-energia" data-abrir-dialogo="tv-conectar"><?= Icone::svg('mais') ?> Conectar TV</button>
        </div>
    </div>

    <?php if ($telas === []): ?>
        <div class="tvp-vazio">
            <div class="tvp-passos">
                <div><b>1</b><p>Na TV (Smart TV, TV box ou mini PC), abra o navegador em <code><?= View::e($urlTv) ?></code>.</p></div>
                <div><b>2</b><p>Aparecem 6 números na tela.</p></div>
                <div><b>3</b><p>Clique em <b>Conectar TV</b>, dê um nome (ex.: Recepção) e digite o código. Pronto.</p></div>
            </div>
        </div>
    <?php else: ?>
        <div class="tvp-telas">
            <?php foreach ($telas as $t): $link = $b . '/tv/' . $t['token']; ?>
                <article class="tvp-tela<?= $t['ativo'] ? '' : ' desligada' ?>" id="tela-<?= $t['id'] ?>">
                    <div class="tvp-monitor<?= $t['orientacao'] === 'vertical' ? ' vertical' : '' ?>">
                        <?php if ($t['ativo']): ?>
                            <iframe src="<?= View::e($link) ?>?previa=1" title="Prévia ao vivo: <?= View::e($t['nome']) ?>" loading="lazy" tabindex="-1"></iframe>
                        <?php else: ?>
                            <div class="tvp-monitor-off">Desligada no painel</div>
                        <?php endif; ?>
                    </div>
                    <div class="tvp-tela-info">
                        <h3><?= View::e($t['nome']) ?></h3>
                        <p class="sub"><?= View::e($t['local'] ?? '') ?><?= $t['local'] ? ' · ' : '' ?><?= $t['orientacao'] === 'vertical' ? 'Em pé' : 'Deitada' ?></p>
                        <span class="tvp-status<?= $t['online'] ? ' on' : '' ?>"><?= $t['online'] ? 'Ao vivo' : ($t['visto_em'] ? 'Desligada · vista ' . $quando($t['visto_em']) : 'Ainda não conectada') ?></span>
                    </div>
                    <div class="tvp-tela-acoes">
                        <button type="button" class="btn btn-pequeno" data-copiar-link="<?= View::e($link) ?>" title="Copiar o link desta TV"><?= Icone::svg('copiar') ?> Link</button>
                        <a class="btn btn-pequeno" href="<?= View::e($link) ?>" target="_blank" rel="noopener"><?= Icone::svg('olho') ?> Abrir</a>
                        <form method="post" action="<?= $b ?>/marketing/tv/telas/<?= $t['id'] ?>/recarregar"><?= $csrf ?><button class="btn btn-pequeno" title="Recarregar a página na TV"><?= Icone::svg('recarregar') ?></button></form>
                        <details class="tvp-mais">
                            <summary class="btn btn-pequeno" aria-label="Configurar <?= View::e($t['nome']) ?>"><?= Icone::svg('editar') ?></summary>
                            <div class="tvp-mais-caixa">
                                <form method="post" action="<?= $b ?>/marketing/tv/telas/<?= $t['id'] ?>">
                                    <?= $csrf ?>
                                    <div class="campo"><label>Nome</label><input name="nome" maxlength="80" required value="<?= View::e($t['nome']) ?>"></div>
                                    <div class="campo"><label>Onde fica</label><input name="local" maxlength="120" value="<?= View::e($t['local'] ?? '') ?>" placeholder="Ex.: 1º andar, ao lado do café"></div>
                                    <div class="campo"><label>Posição</label><select name="orientacao"><option value="horizontal">Deitada (normal)</option><option value="vertical"<?= $t['orientacao'] === 'vertical' ? ' selected' : '' ?>>Em pé (gira a imagem)</option></select></div>
                                    <div class="campo"><label>Letreiro (rodapé correndo)</label><input name="letreiro" maxlength="500" value="<?= View::e($t['letreiro'] ?? '') ?>" placeholder="Ex.: Bem-vindos! · Segurança em primeiro lugar"></div>
                                    <label class="check"><input type="hidden" name="mostrar_relogio" value="0"><input type="checkbox" name="mostrar_relogio" value="1"<?= $t['mostrar_relogio'] ? ' checked' : '' ?>> <span>Mostrar relógio e data</span></label>
                                    <label class="check"><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1"<?= $t['ativo'] ? ' checked' : '' ?>> <span>TV ativa (desmarcada, o link para de funcionar)</span></label>
                                    <div class="form-acoes"><button class="btn btn-primario btn-pequeno">Salvar</button></div>
                                </form>
                                <div class="tvp-perigo">
                                    <form method="post" action="<?= $b ?>/marketing/tv/telas/<?= $t['id'] ?>/novo-link" data-confirmar="Trocar o link? A TV para de funcionar até ser conectada de novo."><?= $csrf ?><button class="btn btn-pequeno">Trocar link</button></form>
                                    <form method="post" action="<?= $b ?>/marketing/tv/telas/<?= $t['id'] ?>/excluir" data-confirmar="Remover a TV &quot;<?= View::e($t['nome']) ?>&quot;?"><?= $csrf ?><button class="btn btn-pequeno btn-perigo">Remover</button></form>
                                </div>
                            </div>
                        </details>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="cartao tvp-identidade" id="identidade">
    <div class="cartao-cabecalho">
        <div><h2>Identidade das TVs</h2><p class="sub">O logo da empresa pode aparecer em qualquer slide (escolha em “Visual” de cada slide). Aqui também fica o visual dos avisos que passam nas TVs.</p></div>
    </div>
    <form method="post" action="<?= $b ?>/marketing/tv/identidade" enctype="multipart/form-data">
        <?= $csrf ?>
        <div class="campo"><label for="id-logo">Logo da empresa</label>
            <div class="tvp-identidade-logo">
                <img src="<?= $b ?>/marketing/tv/logo?v=<?= View::e(substr((string) ($identidade['logo'] ?? 'padrao'), 0, 8)) ?>" alt="Logo atual">
                <div>
                    <input type="file" id="id-logo" name="logo_empresa" accept=".png,.jpg,.jpeg,.webp">
                    <small class="sub"><?= $identidade['logo'] === null ? 'Sem logo enviado: aparece o símbolo NeoCable.' : 'PNG com fundo transparente fica melhor · até 5 MB.' ?></small>
                    <?php if ($identidade['logo'] !== null): ?><label class="check"><input type="checkbox" name="remover_logo" value="1"> <span>Voltar ao símbolo NeoCable</span></label><?php endif; ?>
                </div>
            </div></div>

        <h3 style="margin:1rem 0 .4rem">Avisos nas TVs</h3>
        <label class="check"><input type="hidden" name="a_autor" value="0"><input type="checkbox" name="a_autor" value="1"<?= $av['autor'] ? ' checked' : '' ?>> <span>Mostrar “Aviso de [nome de quem enviou]” no rodapé</span></label>
        <div class="campos-3">
            <div class="campo"><label for="id-a_logo">Logo</label><?= $sel('a_logo', ['nenhum' => 'Sem logo', 'empresa' => 'Logo da empresa'], $av['logo']) ?></div>
            <div class="campo" data-tvv-se="a_logo=empresa"><label for="id-a_logo_pos">Posição</label><?= $sel('a_logo_pos', Tv::LOGO_POS, $av['logo_pos']) ?></div>
            <div class="campo" data-tvv-se="a_logo=empresa"><label for="id-a_logo_tam">Tamanho</label><?= $sel('a_logo_tam', Tv::TAMANHOS, $av['logo_tam']) ?></div>
        </div>
        <div class="campos-3">
            <div class="campo"><label for="id-a_transicao">Transição</label><?= $sel('a_transicao', Tv::TRANSICOES, $av['transicao']) ?></div>
            <div class="campo"><label for="id-a_tseg">Duração da transição (s)</label><input type="number" id="id-a_tseg" name="a_transicao_seg" min="0.3" max="3" step="0.1" value="<?= View::e((string) $av['transicao_seg']) ?>"></div>
            <div class="campo"><label for="id-a_dur">Tempo na tela (s)</label><input type="number" id="id-a_dur" name="a_duracao" min="<?= Tv::DURACAO_MIN ?>" max="120" step="1" value="<?= (int) $av['duracao'] ?>"></div>
        </div>
        <p class="sub">A cor do aviso segue o nível: informativo, importante (amarelo) ou urgente (vermelho).</p>
        <div class="form-acoes"><button class="btn btn-primario" type="submit"><?= Icone::svg('check') ?> Salvar identidade</button></div>
    </form>
</section>

<section class="cartao">
    <div class="cartao-cabecalho">
        <div><h2>Programação</h2><p class="sub">Arraste para mudar a ordem. Cada slide pode ter período, dias, horário e TVs próprias.</p></div>
    </div>
    <div class="tvp-novos">
        <?php foreach (Tv::TIPOS as $k => [$r, $ic]): ?>
            <a class="tvp-novo" href="<?= $b ?>/marketing/tv/slides/novo?tipo=<?= $k ?>"><span><?= $ic ?></span><b><?= View::e($r) ?></b><small><?= ['imagem' => 'Banner, foto, arte do Criador', 'video' => 'Institucional, treinamento', 'texto' => 'Recado, boas-vindas, frase', 'youtube' => 'Cole o link do vídeo', 'indicador' => 'Metas do mês ao vivo'][$k] ?></small></a>
        <?php endforeach; ?>
        <a class="tvp-novo" href="<?= $b ?>/equipe/avisos/novo"><span>📣</span><b>Aviso</b><small>Também passa nas TVs</small></a>
    </div>

    <?php if ($slides === [] && $avisosTv === []): ?>
        <p class="tvp-lista-vazia">Nenhum slide ainda. Comece por uma imagem ou um texto de boas-vindas.</p>
    <?php else: ?>
        <ol class="tvp-slides" data-tv-ordem data-url="<?= $b ?>/marketing/tv/ordem">
            <?php foreach ($slides as $s): [$tr, $ti] = Tv::TIPOS[$s['tipo']]; ?>
                <li class="tvp-slide<?= $s['ativo'] ? '' : ' pausado' ?>" id="slide-<?= $s['id'] ?>" data-id="<?= $s['id'] ?>" draggable="true">
                    <span class="tvp-alca" aria-hidden="true">⋮⋮</span>
                    <a class="tvp-thumb tipo-<?= $s['tipo'] ?>" href="<?= $b ?>/marketing/tv/slides/<?= $s['id'] ?>" style="--cor: <?= View::e($s['cor']) ?>">
                        <?php if ($s['tipo'] === 'imagem'): ?><img src="<?= $b ?>/marketing/tv/slides/<?= $s['id'] ?>/midia" alt="" loading="lazy">
                        <?php else: ?><span><?= $ti ?></span><?php endif; ?>
                    </a>
                    <div class="tvp-slide-info">
                        <a href="<?= $b ?>/marketing/tv/slides/<?= $s['id'] ?>"><strong><?= View::e($s['titulo']) ?></strong></a>
                        <div class="tvp-chips">
                            <span><?= $ti ?> <?= View::e($tr) ?></span>
                            <span>⏱ <?= $s['tipo'] === 'video' ? 'até ' : '' ?><?= View::e(Tv::tempoTexto($s['duracao'])) ?></span>
                            <?php foreach ($agenda($s) as $c): ?><span>🗓 <?= View::e(trim($c)) ?></span><?php endforeach; ?>
                            <span>📺 <?= $s['todas_telas'] ? 'Todas as TVs' : View::e(implode(', ', array_map(static fn ($id) => $nomesTelas[$id] ?? '?', $s['telas']))) ?></span>
                        </div>
                    </div>
                    <span class="tvp-estado <?= !$s['ativo'] ? 'pausado' : ($s['no_ar'] ? 'no-ar' : 'fora') ?>"><?= !$s['ativo'] ? 'Pausado' : ($s['no_ar'] ? '● No ar' : 'Fora do horário') ?></span>
                    <div class="tvp-slide-acoes">
                        <form method="post" action="<?= $b ?>/marketing/tv/slides/<?= $s['id'] ?>/alternar"><?= $csrf ?><button class="btn btn-pequeno" title="<?= $s['ativo'] ? 'Pausar' : 'Voltar a passar' ?>"><?= $s['ativo'] ? '⏸' : '▶' ?></button></form>
                        <a class="btn btn-pequeno" href="<?= $b ?>/marketing/tv/slides/<?= $s['id'] ?>" title="Editar"><?= Icone::svg('editar') ?></a>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php foreach ($avisosTv as $a): ?>
            <div class="tvp-slide tvp-slide-aviso">
                <span class="tvp-alca"></span>
                <span class="tvp-thumb tipo-texto"><span>📣</span></span>
                <div class="tvp-slide-info"><a href="<?= $b ?>/equipe/avisos/<?= (int) $a['id'] ?>"><strong><?= View::e($a['titulo']) ?></strong></a>
                    <div class="tvp-chips"><span><?= $av['autor'] ? 'Mostra “Aviso de ' . View::e($a['autor']) . '”' : 'Sem o nome de quem enviou' ?></span><span>⏱ <?= View::e(Tv::tempoTexto($av['duracao'])) ?></span><span>📺 Todas as TVs, enquanto estiver no ar</span></div></div>
                <span class="tvp-estado no-ar">● No ar</span>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
</div>

<dialog class="tvp-dialogo" id="tv-conectar" aria-labelledby="tv-conectar-t">
    <form method="post" action="<?= $b ?>/marketing/tv/telas" class="tvp-conectar">
        <?= $csrf ?>
        <h2 id="tv-conectar-t">Conectar TV</h2>
        <p class="sub">Na TV, abra <code><?= View::e($urlTv) ?></code> e digite os 6 números que aparecerem.</p>
        <div class="campo"><label for="tv-codigo">Código da TV</label><input id="tv-codigo" class="tvp-codigo-input" name="codigo" inputmode="numeric" pattern="\d{3}\s?\d{3}" maxlength="7" autocomplete="off" placeholder="000 000"></div>
        <?php if ($telas !== []): ?>
            <div class="campo"><label for="tv-qual">Qual TV é essa?</label>
                <select id="tv-qual" name="tela_id" data-tv-qual data-acao-nova="<?= $b ?>/marketing/tv/telas" data-acao-existente="<?= $b ?>/marketing/tv/conectar">
                    <option value="">+ Uma TV nova</option>
                    <?php foreach ($telas as $t): ?><option value="<?= $t['id'] ?>"><?= View::e($t['nome']) ?> (substituir)</option><?php endforeach; ?>
                </select></div>
        <?php endif; ?>
        <div data-tv-nova>
            <div class="campo"><label for="tv-nome">Nome da TV</label><input id="tv-nome" name="nome" maxlength="80" placeholder="Ex.: Recepção" value="<?= View::e(is_string($f['nome'] ?? null) ? $f['nome'] : '') ?>"></div>
            <div class="campo"><label for="tv-local">Onde fica <span class="sub">(opcional)</span></label><input id="tv-local" name="local" maxlength="120" placeholder="Ex.: térreo, entrada"></div>
            <input type="hidden" name="mostrar_relogio" value="1">
        </div>
        <p class="sub">Sem código? Deixe em branco: a TV é criada e você copia o link dela depois.</p>
        <div class="form-acoes">
            <button type="button" class="btn" data-fechar-dialogo>Cancelar</button>
            <button class="btn btn-primario" type="submit">Conectar</button>
        </div>
    </form>
</dialog>
