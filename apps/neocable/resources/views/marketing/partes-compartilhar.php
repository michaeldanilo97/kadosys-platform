<?php
/** Janela "Enviar ao cliente": gera o link rastreavel e o texto pronto. Espera $b, $csrf, $usuario. */
use Neo\Core\Icone;
?>
<dialog class="mkt-enviar" data-mkt-dialogo data-base="<?= $b ?>" data-clientes="<?= $usuario->pode('comercial.clientes.ver') ? '1' : '0' ?>">
    <form method="dialog" class="mkt-enviar-topo">
        <div><span class="mkt-enviar-selo"><?= Icone::svg('compartilhar') ?> Link rastreável</span><h2 data-mkt-titulo>Enviar material</h2></div>
        <button class="botao-icone" value="fechar" aria-label="Fechar">✕</button>
    </form>
    <form class="mkt-enviar-passo" data-mkt-gerar>
        <?= $csrf ?>
        <div class="campo">
            <label for="mkt-para">Para quem?</label>
            <input id="mkt-para" name="para" maxlength="80" autocomplete="off" placeholder="<?= $usuario->pode('comercial.clientes.ver') ? 'Digite o cliente (código ou nome) ou um apelido' : 'Ex.: Engenharia da distribuidora' ?>" data-mkt-para>
            <input type="hidden" name="cliente_id" data-mkt-cliente>
            <div class="mkt-sugestoes" data-mkt-sugestoes hidden></div>
            <small class="sub">Você vê quando ele abrir. Nada de quem abre é guardado além do horário.</small>
        </div>
        <button class="btn btn-primario btn-energia" type="submit"><?= Icone::svg('compartilhar') ?> Gerar link</button>
    </form>
    <div class="mkt-enviar-passo" data-mkt-pronto hidden>
        <div class="mkt-link-caixa"><input readonly data-mkt-url aria-label="Link"><button type="button" class="btn btn-pequeno" data-mkt-copiar="url"><?= Icone::svg('copiar') ?> Copiar</button></div>
        <label class="sub" for="mkt-texto">Mensagem (pode ajustar antes de enviar)</label>
        <textarea id="mkt-texto" rows="6" data-mkt-texto></textarea>
        <div class="mkt-canais">
            <a class="mkt-canal whatsapp" data-mkt-whatsapp target="_blank" rel="noopener"><span>💬</span> WhatsApp</a>
            <a class="mkt-canal email" data-mkt-email><span>✉️</span> E-mail</a>
            <button type="button" class="mkt-canal copiar" data-mkt-copiar="texto"><span>📋</span> Copiar texto</button>
            <a class="mkt-canal previa" data-mkt-previa target="_blank" rel="noopener"><span>👁️</span> Ver como o cliente</a>
        </div>
    </div>
</dialog>
