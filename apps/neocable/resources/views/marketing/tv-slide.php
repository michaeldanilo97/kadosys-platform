<?php
use Neo\Core\Icone;
use Neo\Core\MktArquivos;
use Neo\Core\View;
use Neo\Models\Meta;
use Neo\Models\MktMaterial;
use Neo\Models\Tv;

$b = $config['base_path'] ?? '';
$f = $form ?? [];
$editando = $s !== null;
[$tipoRot, $tipoIc] = Tv::TIPOS[$tipo];
// valor: o que voltou do formulario (erro) > o slide salvo > padrao
$v = static function (string $c, string $padrao = '') use ($f, $s): string {
    if (array_key_exists($c, $f) && is_string($f[$c])) {
        return $f[$c];
    }
    return $s !== null && isset($s[$c]) && !is_array($s[$c]) ? (string) $s[$c] : $padrao;
};
$dt = static fn (?string $d) => $d === null || $d === '' ? '' : (str_contains($d, 'T') ? $d : date('Y-m-d\TH:i', (int) strtotime($d)));
$cfg = $s['config_dados'] ?? [];
$vis = $s['visual_dados'] ?? Tv::VISUAL_PADRAO;
$vv = static fn (string $k) => is_string($f['v_' . $k] ?? null) ? $f['v_' . $k] : (string) $vis[$k];
$comTexto = in_array($tipo, ['texto', 'indicador'], true);
$opcoes = static function (string $nome, array $lista, string $atual, string $extra = ''): string {
    $h = '<select id="tv-v-' . $nome . '" name="v_' . $nome . '" data-tvv="' . $nome . '"' . $extra . '>';
    foreach ($lista as $k => $r) {
        $h .= '<option value="' . View::e((string) $k) . '"' . ((string) $k === $atual ? ' selected' : '') . '>' . View::e($r) . '</option>';
    }
    return $h . '</select>';
};
$urlFundo = $editando && $vis['fundo_img'] !== null ? $b . '/marketing/tv/slides/' . $s['id'] . '/visual/fundo' : '';
$urlLogo = $editando && $vis['logo_img'] !== null ? $b . '/marketing/tv/slides/' . $s['id'] . '/visual/logo' : '';
$cfgV = static fn (string $c, string $padrao) => is_string($f[$c] ?? null) ? $f[$c] : (string) ($cfg[$c === 'tipo_meta' ? 'tipo' : $c] ?? $padrao);
$diasSel = isset($f['dias']) && is_array($f['dias']) ? array_map('intval', $f['dias']) : ($s['dias_lista'] ?? []);
$todas = isset($f['todas_telas']) ? $f['todas_telas'] === '1' : ($s['todas_telas'] ?? true);
$telasSel = isset($f['telas']) && is_array($f['telas']) ? array_map('intval', $f['telas']) : ($s['telas'] ?? []);
$origem = is_string($f['origem'] ?? null) ? $f['origem'] : (($s['material_id'] ?? null) !== null ? 'biblioteca' : 'upload');
$materialSel = (int) ($f['material_id'] ?? ($s['material_id'] ?? 0));
$duracaoPadrao = ['imagem' => '10', 'video' => '120', 'texto' => '12', 'youtube' => '60', 'indicador' => '20'][$tipo];
$midiaAtual = $editando && in_array($tipo, ['imagem', 'video'], true) && ($s['arquivo'] !== null || $s['material_id'] !== null) ? $b . '/marketing/tv/slides/' . $s['id'] . '/midia' : '';
$embed = $tipo === 'youtube' ? (MktMaterial::videoEmbutido($v('link')) ?? '') : '';
?>
<link rel="stylesheet" href="<?= $b ?>/assets/css/tv.css?v=<?= View::assetVersion('assets/css/tv.css') ?>">
<form class="tvp-editor" method="post" enctype="multipart/form-data" action="<?= $b ?>/marketing/tv/slides<?= $editando ? '/' . $s['id'] : '' ?>" data-tv-editor data-tipo="<?= $tipo ?>" data-midia="<?= View::e($midiaAtual) ?>" data-base="<?= $b ?>"
    data-logo-empresa="<?= $b ?>/marketing/tv/logo" data-fundo-atual="<?= View::e($urlFundo) ?>" data-logo-atual="<?= View::e($urlLogo) ?>">
    <?= $csrf ?>
    <input type="hidden" name="tipo" value="<?= $tipo ?>">
    <section class="cartao">
        <div class="cabecalho-acoes">
            <div><span class="mkt-enviar-selo"><?= $tipoIc ?> <?= View::e($tipoRot) ?></span><h2 style="margin:.4rem 0 0"><?= $editando ? 'Editar slide' : 'Novo slide' ?></h2></div>
            <a class="btn" href="<?= $b ?>/marketing/tv">Voltar</a>
        </div>

        <div class="campo"><label for="tv-titulo"><?= $tipo === 'texto' ? 'Título (grande na TV)' : 'Título' ?></label>
            <input id="tv-titulo" name="titulo" maxlength="150" required value="<?= View::e($v('titulo')) ?>" data-tvc="titulo" placeholder="<?= ['imagem' => 'Ex.: Campanha Cabos Solares', 'video' => 'Ex.: Vídeo institucional', 'texto' => 'Ex.: Bem-vindos, parceiros!', 'youtube' => 'Ex.: Treinamento de segurança', 'indicador' => 'Ex.: Meta de vendas do mês'][$tipo] ?>">
            <?php if (in_array($tipo, ['imagem', 'video', 'youtube'], true)): ?><small>Aparece só no painel, para você achar o slide.</small><?php endif; ?></div>

        <?php if ($tipo === 'imagem' || $tipo === 'video'): ?>
            <div class="campo"><label>De onde vem</label>
                <nav class="segmentado aviso-publico" role="radiogroup">
                    <label><input type="radio" name="origem" value="upload"<?= $origem === 'upload' ? ' checked' : '' ?> data-tv-origem><span>Enviar arquivo</span></label>
                    <label><input type="radio" name="origem" value="biblioteca"<?= $origem === 'biblioteca' ? ' checked' : '' ?> data-tv-origem><span>Da biblioteca do marketing</span></label>
                </nav></div>
            <div class="campo" data-tv-bloco="upload">
                <label class="tvp-drop" data-tv-drop>
                    <input type="file" name="arquivo" accept="<?= $tipo === 'imagem' ? '.jpg,.jpeg,.png,.webp' : '.mp4' ?>" data-tv-arquivo>
                    <span class="tvp-drop-ic"><?= Icone::svg('upload') ?></span>
                    <strong data-tv-arquivo-nome><?= $editando && $s['arquivo'] !== null ? View::e((string) $s['nome_original']) . ' · troque arrastando outro' : ($tipo === 'imagem' ? 'Arraste a imagem ou clique (JPG, PNG, WEBP)' : 'Arraste o vídeo MP4 ou clique') ?></strong>
                    <small><?= $tipo === 'imagem' ? 'Ideal 1920 × 1080 (deitada) ou 1080 × 1920 (em pé). A imagem é otimizada para a TV.' : 'Até ' . intdiv(MktArquivos::MAXIMO, 1048576) . ' MB. Toca sem som. Limite do servidor: ' . View::e((string) ini_get('upload_max_filesize')) . '.' ?></small>
                </label>
            </div>
            <div class="campo" data-tv-bloco="biblioteca">
                <?php
                $lista = array_values(array_filter($materiais, static fn ($m) => $tipo === 'imagem' ? ($m['previa'] !== null || str_starts_with((string) $m['mime'], 'image/')) : $m['mime'] === 'video/mp4'));
                ?>
                <?php if ($lista === []): ?>
                    <p class="sub">Nenhum material publicado com <?= $tipo === 'imagem' ? 'imagem' : 'vídeo MP4' ?> na biblioteca.</p>
                <?php else: ?>
                    <label class="busca-campo"><?= Icone::svg('busca') ?><input type="search" placeholder="Buscar material" data-filtrar-linhas=".tvp-materiais label"></label>
                    <div class="tvp-materiais">
                        <?php foreach ($lista as $m): $thumb = $m['previa'] !== null || str_starts_with((string) $m['mime'], 'image/') ? $b . '/marketing/tv/materiais/' . (int) $m['id'] . '/previa' : ''; ?>
                            <label><input type="radio" name="material_id" value="<?= (int) $m['id'] ?>"<?= $materialSel === (int) $m['id'] ? ' checked' : '' ?> data-tv-material data-thumb="<?= View::e($thumb) ?>">
                                <span class="tvp-material-capa"><?php if ($thumb !== ''): ?><img src="<?= View::e($thumb) ?>" alt="" loading="lazy"><?php else: ?><b><?= (MktMaterial::TIPOS[$m['tipo']] ?? MktMaterial::TIPOS['outro'])[1] ?></b><?php endif; ?></span>
                                <small><?= View::e($m['titulo']) ?></small></label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php elseif ($tipo === 'youtube'): ?>
            <div class="campo"><label for="tv-link">Link do vídeo</label><input id="tv-link" name="link" maxlength="500" required value="<?= View::e($v('link')) ?>" placeholder="https://www.youtube.com/watch?v=… ou https://vimeo.com/…" data-tvc="link"><small>Toca sem som, em repetição, enquanto o slide estiver na tela. A TV precisa ter acesso à internet.</small></div>
        <?php elseif ($tipo === 'indicador'): ?>
            <?php if ($basesIndicador === []): ?>
                <div class="alerta alerta-aviso">Para mostrar metas na TV, você precisa ter acesso às metas e a vendas ou faturamento. Peça ao gestor para liberar.</div>
            <?php else: ?>
                <div class="campos-2">
                    <div class="campo"><label for="tv-base">Base</label><select id="tv-base" name="base" data-tvc="base"><?php foreach ($basesIndicador as $k => $r): ?><option value="<?= $k ?>"<?= $cfgV('base', 'vendas') === $k ? ' selected' : '' ?>><?= View::e($r) ?></option><?php endforeach; ?></select></div>
                    <div class="campo"><label for="tv-tmeta">Metas por</label><select id="tv-tmeta" name="tipo_meta" data-tvc="tipo_meta"><?php foreach (Meta::TIPOS as $k => $r): ?><option value="<?= $k ?>"<?= $cfgV('tipo_meta', 'grupo') === $k ? ' selected' : '' ?>><?= View::e($r) ?></option><?php endforeach; ?></select></div>
                    <div class="campo"><label for="tv-per">Período</label><select id="tv-per" name="periodo" data-tvc="periodo"><option value="mes">Mês atual</option><option value="ano"<?= $cfgV('periodo', 'mes') === 'ano' ? ' selected' : '' ?>>Acumulado do ano</option></select></div>
                    <div class="campo"><label for="tv-lim">Ranking na tela</label><select id="tv-lim" name="limite" data-tvc="limite"><?php foreach ([3, 5, 8] as $n): ?><option value="<?= $n ?>"<?= (int) $cfgV('limite', '5') === $n ? ' selected' : '' ?>><?= $n ?> primeiros</option><?php endforeach; ?></select></div>
                </div>
                <p class="sub">Os números são os mesmos da tela de Metas, calculados na hora em que a TV mostra o slide. Atenção: quem estiver perto da TV vê os valores.</p>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($tipo === 'texto'): ?>
            <div class="campo"><label for="tv-texto">Texto</label><textarea id="tv-texto" name="texto" rows="4" maxlength="800" data-tvc="texto" placeholder="O recado. Quebras de linha aparecem na TV."><?= View::e($v('texto')) ?></textarea></div>
            <div class="campo"><label for="tv-rodape">Rodapé <span class="sub">(opcional)</span></label><input id="tv-rodape" name="rodape" maxlength="150" value="<?= View::e($v('rodape')) ?>" data-tvc="rodape" placeholder="Ex.: Equipe de Marketing"></div>
            <div class="campo" data-tvv-se="fundo=estilo"><label>Modelo</label>
                <div class="tvp-estilos">
                    <?php foreach (Tv::ESTILOS as $k => $r): ?><label><input type="radio" name="estilo" value="<?= $k ?>"<?= $v('estilo', 'energia') === $k ? ' checked' : '' ?> data-tvc="estilo"><span class="tvp-estilo-amostra estilo-<?= $k ?>"><i>Aa</i></span><small><?= View::e($r) ?></small></label><?php endforeach; ?>
                    <label class="tvp-cor"><input type="color" name="cor" value="<?= View::e($v('cor', '#0D9488')) ?>" data-tvc="cor"><small>Cor</small></label>
                </div></div>
        <?php elseif ($tipo === 'indicador'): ?>
            <div class="campo"><label for="tv-rodape">Rodapé <span class="sub">(opcional)</span></label><input id="tv-rodape" name="rodape" maxlength="150" value="<?= View::e($v('rodape')) ?>" data-tvc="rodape" placeholder="Ex.: Vamos juntos!"></div>
        <?php endif; ?>

        <div class="campo"><label for="tv-dur">Tempo na tela <span class="sub" data-tv-dur-texto></span></label>
            <input id="tv-dur" type="range" name="duracao" min="<?= Tv::DURACAO_MIN ?>" max="<?= $tipo === 'video' || $tipo === 'youtube' ? Tv::DURACAO_MAX : 120 ?>" step="1" value="<?= View::e($v('duracao', $duracaoPadrao)) ?>" data-tvc="duracao">
            <?php if ($tipo === 'video'): ?><small>Com “passar para o próximo”, o vídeo toca até o fim e este é o tempo máximo. Com “repetir”, é o tempo que ele fica na tela.</small><?php endif; ?></div>
    </section>

    <section class="cartao tvp-visual">
        <h2>Visual</h2>
        <?php if ($comTexto): ?>
            <div class="campo"><label>Fundo</label>
                <nav class="segmentado aviso-publico" role="radiogroup">
                    <?php foreach (Tv::FUNDOS as $k => $r): ?><label><input type="radio" name="v_fundo" value="<?= $k ?>"<?= $vv('fundo') === $k ? ' checked' : '' ?> data-tvv="fundo"><span><?= View::e($k === 'estilo' && $tipo === 'indicador' ? 'Padrão' : $r) ?></span></label><?php endforeach; ?>
                </nav></div>
            <div class="campos-2" data-tvv-se="fundo=cor,gradiente">
                <div class="campo"><label for="tv-v-cor1"><span data-tvv-se="fundo=gradiente">Cor inicial</span><span data-tvv-se="fundo=cor">Cor do fundo</span></label><input type="color" id="tv-v-cor1"<?= $tipo === 'texto' ? ' data-espelho="cor"' : ' name="cor" data-tvc="cor"' ?> value="<?= View::e($v('cor', '#0D9488')) ?>"></div>
                <div class="campo" data-tvv-se="fundo=gradiente"><label for="tv-v-cor2">Cor final</label><input type="color" id="tv-v-cor2" name="v_cor2" value="<?= View::e($vv('cor2')) ?>" data-tvv="cor2"></div>
            </div>
            <div class="campos-2" data-tvv-se="fundo=imagem">
                <div class="campo"><label for="tv-v-fundo-arq">Imagem de fundo <span class="sub">(JPG, PNG ou WEBP)</span></label><input type="file" id="tv-v-fundo-arq" name="v_fundo_arquivo" accept=".jpg,.jpeg,.png,.webp" data-tvv-arquivo="fundo">
                    <?php if ($urlFundo !== ''): ?><small class="sub">Já tem uma imagem; escolha outra só para trocar.</small><?php endif; ?></div>
                <div class="campo"><label for="tv-v-esc">Escurecer a imagem <span class="sub" data-tvv-mostra="escurecer"></span></label><input type="range" id="tv-v-esc" name="v_escurecer" min="0" max="80" step="5" value="<?= View::e($vv('escurecer')) ?>" data-tvv="escurecer"><small>Ajuda a ler o texto por cima da foto.</small></div>
            </div>
            <div class="campos-2">
                <div class="campo"><label for="tv-v-texto_cor">Cor do texto</label><?= $opcoes('texto_cor', Tv::TEXTO_CORES, $vv('texto_cor')) ?></div>
                <div class="campo" data-tvv-se="texto_cor=cor"><label for="tv-v-texto-hex">Cor escolhida</label><input type="color" id="tv-v-texto-hex" name="v_texto_hex" value="<?= View::e($vv('texto_hex')) ?>" data-tvv="texto_hex"></div>
            </div>
            <?php if ($tipo === 'texto'): ?>
                <div class="campos-2">
                    <div class="campo"><label for="tv-v-alinhar">Alinhamento</label><?= $opcoes('alinhar', ['esquerda' => 'À esquerda', 'centro' => 'Centralizado'], $vv('alinhar')) ?></div>
                    <div class="campo"><label for="tv-v-letra">Tamanho da letra</label><?= $opcoes('letra', Tv::TAMANHOS, $vv('letra')) ?></div>
                </div>
            <?php endif; ?>
        <?php elseif ($tipo === 'imagem' || $tipo === 'video'): ?>
            <div class="campos-2">
                <div class="campo"><label for="tv-v-ajuste">Enquadramento</label><?= $opcoes('ajuste', Tv::AJUSTES, $vv('ajuste')) ?></div>
                <div class="campo" data-tvv-se="ajuste=inteira"><label for="tv-v-bordas">Fundo nas sobras</label><?= $opcoes('bordas', $tipo === 'video' ? ['desfocado' => 'Preto', 'cor' => 'Cor'] : Tv::BORDAS, $vv('bordas')) ?></div>
                <div class="campo" data-tvv-se="bordas=cor"><label for="tv-v-bcor">Cor das sobras</label><input type="color" id="tv-v-bcor" name="v_bordas_cor" value="<?= View::e($vv('bordas_cor')) ?>" data-tvv="bordas_cor"></div>
            </div>
        <?php endif; ?>
        <?php if ($tipo === 'video'): ?>
            <div class="campo"><label for="tv-v-video_fim">Quando o vídeo acabar</label><?= $opcoes('video_fim', Tv::VIDEO_FIM, $vv('video_fim')) ?></div>
        <?php endif; ?>

        <div class="campos-3">
            <div class="campo"><label for="tv-v-logo">Logo</label><?= $opcoes('logo', Tv::LOGOS, $vv('logo')) ?></div>
            <div class="campo" data-tvv-se="logo=empresa,proprio"><label for="tv-v-logo_pos">Posição</label><?= $opcoes('logo_pos', Tv::LOGO_POS, $vv('logo_pos')) ?></div>
            <div class="campo" data-tvv-se="logo=empresa,proprio"><label for="tv-v-logo_tam">Tamanho</label><?= $opcoes('logo_tam', Tv::TAMANHOS, $vv('logo_tam')) ?></div>
        </div>
        <div class="campo" data-tvv-se="logo=proprio"><label for="tv-v-logo-arq">Imagem do logo <span class="sub">(PNG com fundo transparente fica melhor · até 5 MB)</span></label><input type="file" id="tv-v-logo-arq" name="v_logo_arquivo" accept=".png,.jpg,.jpeg,.webp" data-tvv-arquivo="logo">
            <?php if ($urlLogo !== ''): ?><small class="sub">Já tem um logo; escolha outro só para trocar.</small><?php endif; ?></div>
        <p class="sub" data-tvv-se="logo=empresa">O logo da empresa é configurado no painel das TVs, em “Identidade das TVs”<?= $temLogoEmpresa ? '' : ' (enquanto não tiver um, aparece o símbolo NeoCable)' ?>. O relógio fica em cima, à direita.</p>

        <div class="campos-2">
            <div class="campo"><label for="tv-v-transicao">Transição de entrada</label><?= $opcoes('transicao', Tv::TRANSICOES, $vv('transicao')) ?></div>
            <div class="campo" data-tvv-se="transicao=suave,deslizar,subir,zoom"><label for="tv-v-tseg">Duração da transição <span class="sub" data-tvv-mostra="transicao_seg"></span></label><input type="range" id="tv-v-tseg" name="v_transicao_seg" min="0.3" max="3" step="0.1" value="<?= View::e($vv('transicao_seg')) ?>" data-tvv="transicao_seg"></div>
        </div>
        <button type="button" class="btn btn-pequeno" data-tvv-testar>▶ Ver a transição na prévia</button>
    </section>

    <section class="cartao">
        <h2>Quando e onde passa</h2>
        <div class="campos-2">
            <div class="campo"><label for="tv-ini">Começa em <span class="sub">(vazio = já)</span></label><input type="datetime-local" id="tv-ini" name="inicio" value="<?= View::e($dt($v('inicio'))) ?>"></div>
            <div class="campo"><label for="tv-fim">Sai do ar em <span class="sub">(opcional)</span></label><input type="datetime-local" id="tv-fim" name="fim" value="<?= View::e($dt($v('fim'))) ?>"></div>
        </div>
        <div class="campo"><label>Dias da semana <span class="sub">(nenhum marcado = todos)</span></label>
            <div class="tvp-dias"><?php foreach (Tv::DIAS as $n => $r): ?><label><input type="checkbox" name="dias[]" value="<?= $n ?>"<?= in_array($n, $diasSel, true) ? ' checked' : '' ?>><span><?= $r ?></span></label><?php endforeach; ?></div></div>
        <div class="campos-2">
            <div class="campo"><label for="tv-hi">Das <span class="sub">(opcional)</span></label><input type="time" id="tv-hi" name="hora_ini" value="<?= View::e(substr($v('hora_ini'), 0, 5)) ?>"></div>
            <div class="campo"><label for="tv-hf">Até</label><input type="time" id="tv-hf" name="hora_fim" value="<?= View::e(substr($v('hora_fim'), 0, 5)) ?>"></div>
        </div>
        <div class="campo"><label>Em quais TVs</label>
            <label class="check"><input type="hidden" name="todas_telas" value="0"><input type="checkbox" name="todas_telas" value="1"<?= $todas ? ' checked' : '' ?> data-tv-todas> <span>Todas as TVs (inclusive as que forem conectadas depois)</span></label>
            <div class="tvp-telas-escolha" data-tv-telas>
                <?php foreach ($telas as $t): ?><label class="check"><input type="checkbox" name="telas[]" value="<?= $t['id'] ?>"<?= in_array($t['id'], $telasSel, true) ? ' checked' : '' ?>> <span><?= View::e($t['nome']) ?><?= $t['local'] ? ' · ' . View::e($t['local']) : '' ?></span></label><?php endforeach; ?>
                <?php if ($telas === []): ?><p class="sub">Nenhuma TV conectada ainda.</p><?php endif; ?>
            </div></div>
        <label class="check"><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1"<?= $v('ativo', '1') === '1' ? ' checked' : '' ?>> <span>Slide ativo</span></label>
        <div class="form-acoes">
            <a class="btn" href="<?= $b ?>/marketing/tv">Cancelar</a>
            <button class="btn btn-primario btn-energia" type="submit"<?= $tipo === 'indicador' && $basesIndicador === [] ? ' disabled' : '' ?>><?= Icone::svg('check') ?> <?= $editando ? 'Salvar slide' : 'Colocar no ar' ?></button>
        </div>
    </section>

    <aside class="tvp-previa">
        <div class="mkt-previa-rotulo">Prévia na TV</div>
        <div class="tvp-previa-tv"><div class="tvp-previa-palco" data-tv-previa></div></div>
        <p class="sub" data-tv-previa-nota><?= $tipo === 'indicador' ? 'Na TV aparecem os números reais das metas, calculados na hora.' : ($tipo === 'youtube' ? 'Na TV o vídeo toca sozinho, sem som.' : '') ?></p>
    </aside>
</form>
<?php if ($editando): ?>
    <form method="post" action="<?= $b ?>/marketing/tv/slides/<?= $s['id'] ?>/excluir" class="tvp-excluir" data-confirmar="Excluir o slide &quot;<?= View::e($s['titulo']) ?>&quot;?"><?= $csrf ?><button class="btn btn-perigo"><?= Icone::svg('lixeira') ?> Excluir slide</button></form>
<?php endif; ?>
<script src="<?= $b ?>/assets/js/tv.js?v=<?= View::assetVersion('assets/js/tv.js') ?>"></script>
