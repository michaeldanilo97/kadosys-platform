<?php
use Neo\Core\Icone;
use Neo\Core\Permissoes;
use Neo\Core\Setores;
use Neo\Core\View;

$base = $config['base_path'] ?? '';
$configSetores = $setoresConfig;
?>
<form class="cartao setores-matriz" method="post" action="<?= $base ?>/usuarios/setores">
    <?= $csrf ?>
    <div class="cabecalho-acoes">
        <div>
            <h2>Setores e acessos</h2>
            <p class="sub" style="margin:0">O setor limita o que pode ser liberado para cada pessoa. <b>Pode</b>: o gestor pode marcar para quem é do setor. <b>Padrão</b>: já vem marcado ao escolher o setor. <b>—</b>: bloqueado para o setor, mesmo que esteja marcado no usuário.</p>
        </div>
        <a class="btn" href="<?= $base ?>/usuarios">Voltar</a>
    </div>
    <div class="tabela-wrap">
        <table class="tabela matriz">
            <thead><tr><th>Permissão</th><?php foreach (Setores::LISTA as $s): ?><th class="centro"><?= View::e($s) ?><small><?= (int) ($contagem[$s] ?? 0) ?> pessoa(s)</small></th><?php endforeach; ?></tr></thead>
            <tbody>
            <?php foreach (Permissoes::CATALOGO as $grupo => $itens): ?>
                <tr class="matriz-grupo"><th colspan="<?= count(Setores::LISTA) + 1 ?>"><?= View::e($grupo) ?></th></tr>
                <?php foreach ($itens as $chave => $descricao): ?>
                    <tr>
                        <td><?= View::e($descricao) ?><small><?= View::e($chave) ?></small></td>
                        <?php foreach (Setores::LISTA as $i => $s):
                            $c = $configSetores[$s];
                            $nivel = in_array($chave, $c['pacote'], true) ? 2 : (in_array($chave, $c['permitidas'], true) ? 1 : 0); ?>
                            <td class="centro"><select class="nivel nivel-<?= $nivel ?>" name="acesso[<?= $i ?>][<?= View::e($chave) ?>]" aria-label="<?= View::e($s . ': ' . $descricao) ?>" data-nivel>
                                <option value="0"<?= $nivel === 0 ? ' selected' : '' ?>>—</option>
                                <option value="1"<?= $nivel === 1 ? ' selected' : '' ?>>Pode</option>
                                <option value="2"<?= $nivel === 2 ? ' selected' : '' ?>>Padrão</option>
                            </select></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="form-acoes">
        <button class="btn" name="restaurar" value="1" data-confirmar="Voltar todos os setores para o padrão de fábrica?"><?= Icone::svg('recarregar') ?> Restaurar padrão</button>
        <button class="btn btn-primario" type="submit"><?= Icone::svg('check') ?> Salvar acessos</button>
    </div>
</form>
