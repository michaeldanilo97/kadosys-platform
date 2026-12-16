<?php

use Hub\Core\AnuncioCatalogo;
use Hub\Core\SimuladorLucro;
use Hub\Models\ContaMl;

/**
 * @var array $config
 * @var array<int, ContaMl> $contas
 * @var ContaMl $conta
 * @var array $produto
 * @var array $dados
 * @var array<string, string> $erros
 * @var array{erros: array, avisos: array, bruto?: string}|null $problemas
 * @var string $csrf
 * @var string $csrfToken
 * @var string|null $erro
 */
$basePath = $config['base_path'] ?? '';
$e = static fn (?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$valorPreco = static fn (?float $v): string => $v !== null ? number_format($v, 2, ',', '.') : '';
$erroCampo = static fn (string $campo): string => isset($erros[$campo]) ? '<span class="form-hint hub-anc-erro">' . htmlspecialchars($erros[$campo], ENT_QUOTES, 'UTF-8') . '</span>' : '';
$acao = $basePath . '/dashboard/anunciar/produto/' . rawurlencode($produto['id']);
$categoria = $produto['categoria'];
?>
<main class="dashboard-main">
    <p class="dashboard-eyebrow"><a href="<?= $basePath ?>/dashboard/anunciar?conta=<?= $conta->id ?>"><i class="bi bi-arrow-left"></i> Anunciar produto</a></p>

    <?php if ($erro): ?><div class="auth-alert error"><?= $e($erro) ?></div><?php endif; ?>

    <?php if ($problemas !== null): ?>
        <div class="auth-alert error">
            <strong>O Mercado Livre não aceitou o anúncio:</strong>
            <ul class="hub-anc-problemas">
                <?php foreach ($problemas['erros'] as $p): ?><li><?= $e($p) ?></li><?php endforeach; ?>
                <?php foreach ($problemas['avisos'] as $p): ?><li class="text-dim">Aviso: <?= $e($p) ?></li><?php endforeach; ?>
            </ul>
            <?php if (!empty($problemas['bruto'])): ?>
                <details class="hub-anc-bruto">
                    <summary>Ver resposta completa do Mercado Livre</summary>
                    <pre><?= $e($problemas['bruto']) ?></pre>
                </details>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="glass-card dash-panel hub-anc-produto">
        <div class="hub-anc-galeria" data-galeria>
            <?php if ($produto['fotos'] !== []): ?>
                <img src="<?= $e($produto['fotos'][0]) ?>" alt="" class="hub-anc-foto-grande" data-galeria-principal referrerpolicy="no-referrer">
                <?php if (count($produto['fotos']) > 1): ?>
                    <div class="hub-anc-miniaturas">
                        <?php foreach ($produto['fotos'] as $i => $foto): ?>
                            <button type="button" class="<?= $i === 0 ? 'ativa' : '' ?>" data-galeria-foto="<?= $e($foto) ?>"><img src="<?= $e($foto) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"></button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <span class="hub-anc-foto-grande anuncio-thumb-vazio"><i class="bi bi-image"></i></span>
            <?php endif; ?>
        </div>
        <div class="hub-detalhe-info">
            <h1 class="dashboard-title"><?= $e($produto['nome']) ?></h1>
            <p class="text-dim">
                Produto do catálogo <?= $e($produto['id']) ?>
                <?php if ($produto['marca']): ?> · <?= $e($produto['marca']) ?><?php endif; ?>
                <?php if ($produto['modelo']): ?> · <?= $e($produto['modelo']) ?><?php endif; ?>
                <?php if ($produto['gtin']): ?> · EAN <?= $e($produto['gtin']) ?><?php endif; ?>
            </p>
            <div class="hub-tags">
                <span class="hub-tag roxo">Catálogo oficial</span>
                <?php if ($produto['status'] !== 'active'): ?><span class="hub-tag">Inativo no catálogo</span><?php endif; ?>
                <?php if ($produto['preco_vencedor'] !== null): ?><span class="hub-tag verde">Preço ganhador hoje: R$ <?= $valorPreco($produto['preco_vencedor']) ?></span><?php endif; ?>
            </div>

            <?php foreach ($produto['variacoes'] as $v): ?>
                <div class="hub-anc-variacao">
                    <span class="text-dim"><?= $e($v['nome']) ?>:</span>
                    <?php foreach ($v['opcoes'] as $o): ?>
                        <a href="<?= $basePath ?>/dashboard/anunciar/produto/<?= $e(rawurlencode($o['id'])) ?>?conta=<?= $conta->id ?>" class="hub-anc-opcao <?= $o['atual'] ? 'ativa' : '' ?>"><?= $e($o['nome']) ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>

            <?php if ($produto['pai']): ?>
                <p class="hub-conta-erro"><i class="bi bi-info-circle"></i> Este produto tem variações: escolha a cor/tamanho acima (ou procure pela variação exata) para anunciar.</p>
            <?php endif; ?>

            <p class="form-hint">Título, fotos e ficha técnica são os oficiais do catálogo do Mercado Livre. Você define preço, estoque, prazo de preparo, frete e garantia.</p>
            <a href="<?= $e($produto['link']) ?>" target="_blank" rel="noopener" class="btn-k btn-k-outline btn-k-sm"><i class="bi bi-box-arrow-up-right"></i> Ver no Mercado Livre</a>
        </div>
    </div>

    <div class="hub-grid-2">
        <div class="glass-card dash-panel">
            <div class="dash-panel-head"><h2><i class="bi bi-megaphone"></i> Seu anúncio</h2></div>
            <?= $erroCampo('produto') ?>

            <form method="POST" action="<?= $e($acao) ?>" class="crud-form-grid" data-anunciar
                  data-produto="<?= $e(json_encode(['nome' => $produto['nome'], 'marca' => $produto['marca'], 'modelo' => $produto['modelo'], 'destaques' => $produto['destaques'], 'atributos' => $produto['atributos'], 'resumo' => $produto['descricao']], JSON_UNESCAPED_UNICODE)) ?>"
                  data-tarifa-url="<?= $basePath ?>/dashboard/anunciar/tarifa" data-csrf="<?= $e($csrfToken) ?>"
                  data-confirm="Publicar este anúncio na conta <?= $e($conta->nickname) ?> do Mercado Livre?">
                <?= $csrf ?>

                <?php if (count($contas) > 1): ?>
                    <div class="form-field crud-field-full">
                        <label for="conta">Conta do Mercado Livre</label>
                        <select id="conta" name="conta">
                            <?php foreach ($contas as $c): ?>
                                <option value="<?= $c->id ?>" <?= $c->id === $conta->id ? 'selected' : '' ?>><?= $e($c->nickname) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php else: ?>
                    <input type="hidden" name="conta" value="<?= $conta->id ?>">
                <?php endif; ?>

                <div class="form-field crud-field-full">
                    <label for="categoria_id">Categoria</label>
                    <?php if (count($categoria['sugestoes']) > 1): ?>
                        <select id="categoria_sugestao" data-categoria-sugestao aria-label="Categorias sugeridas">
                            <?php foreach ($categoria['sugestoes'] as $s): ?>
                                <option value="<?= $e($s['id']) ?>" <?= $s['id'] === $dados['categoria_id'] ? 'selected' : '' ?>><?= $e($s['nome']) ?> (<?= $e($s['id']) ?>)</option>
                            <?php endforeach; ?>
                            <option value="">Outra (digite o código)</option>
                        </select>
                    <?php endif; ?>
                    <input type="text" id="categoria_id" name="categoria_id" value="<?= $e($dados['categoria_id']) ?>" maxlength="20" placeholder="MLB1234" required>
                    <span class="form-hint"><?= $categoria['nome'] ? 'Sugerida pelo Mercado Livre: ' . $e($categoria['nome']) : 'O Mercado Livre não sugeriu categoria - informe o código (MLB...).' ?></span>
                    <?= $erroCampo('categoria_id') ?>
                </div>

                <div class="form-field">
                    <label for="preco">Preço de venda (R$)</label>
                    <input type="text" id="preco" name="preco" inputmode="decimal" value="<?= $e($valorPreco($dados['preco'])) ?>" placeholder="129,90" required>
                    <?= $erroCampo('preco') ?>
                </div>
                <div class="form-field">
                    <label for="custo">Seu custo (R$) <small class="text-dim">opcional</small></label>
                    <input type="text" id="custo" name="custo" inputmode="decimal" value="<?= $e($valorPreco($dados['custo'])) ?>" placeholder="Preço do fornecedor">
                    <span class="form-hint">Não é enviado ao Mercado Livre - só para calcular o lucro.</span>
                    <?= $erroCampo('custo') ?>
                </div>

                <fieldset class="crud-field-full hub-anc-grupo">
                    <legend><i class="bi bi-calculator"></i> Seus custos <small class="text-dim">(só para a conta - não vão para o Mercado Livre)</small></legend>
                    <div class="crud-form-grid">
                        <div class="form-field">
                            <label for="outros">Outros custos (R$)</label>
                            <input type="text" id="outros" inputmode="decimal" placeholder="Embalagem, etiqueta..." data-lembrar="outros">
                        </div>
                        <div class="form-field">
                            <label for="imposto">Impostos (% do preço)</label>
                            <input type="text" id="imposto" inputmode="decimal" placeholder="Ex.: 6" data-lembrar="imposto">
                        </div>
                        <div class="form-field">
                            <label for="margem">Lucro desejado (% do preço)</label>
                            <input type="text" id="margem" inputmode="decimal" placeholder="Ex.: 15" data-lembrar="margem">
                        </div>
                    </div>
                </fieldset>

                <fieldset class="crud-field-full hub-anc-grupo">
                    <legend><i class="bi bi-truck"></i> Envio <small class="text-dim">(para calcular o frete grátis)</small></legend>
                    <div class="crud-form-grid">
                        <div class="form-field crud-field-full">
                            <label for="logistica">Como você envia</label>
                            <select id="logistica" name="logistica" data-lembrar="logistica">
                                <?php foreach (SimuladorLucro::LOGISTICAS as $valor => $nome): ?>
                                    <option value="<?= $valor ?>" <?= $dados['logistica'] === $valor ? 'selected' : '' ?>><?= $nome ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-field">
                            <label>Pacote (cm): altura × largura × comprimento</label>
                            <div class="hub-anc-par">
                                <input type="number" name="altura" min="1" max="300" value="<?= $e((string) $dados['altura']) ?>" placeholder="A" aria-label="Altura (cm)">
                                <input type="number" name="largura" min="1" max="300" value="<?= $e((string) $dados['largura']) ?>" placeholder="L" aria-label="Largura (cm)">
                                <input type="number" name="comprimento" min="1" max="300" value="<?= $e((string) $dados['comprimento']) ?>" placeholder="C" aria-label="Comprimento (cm)">
                            </div>
                        </div>
                        <div class="form-field">
                            <label for="peso">Peso com embalagem (g)</label>
                            <input type="number" id="peso" name="peso" min="1" max="100000" value="<?= $e((string) $dados['peso']) ?>" placeholder="Ex.: 350">
                        </div>
                    </div>
                    <span class="form-hint"><?= $dados['peso'] !== null ? 'Medidas preenchidas pelo catálogo/categoria - confira com o seu pacote.' : 'Informe as medidas do pacote para o Hub calcular o frete grátis.' ?></span>
                </fieldset>

                <div class="crud-field-full hub-anc-lucro" data-lucro hidden></div>

                <div class="form-field">
                    <label for="estoque">Estoque</label>
                    <input type="number" id="estoque" name="estoque" min="1" max="<?= AnuncioCatalogo::ESTOQUE_MAXIMO ?>" value="<?= $e((string) $dados['estoque']) ?>" required>
                    <?= $erroCampo('estoque') ?>
                </div>
                <div class="form-field">
                    <label for="prazo">Prazo de preparo (dias)</label>
                    <input type="number" id="prazo" name="prazo" min="0" max="<?= AnuncioCatalogo::PRAZO_MAXIMO ?>" value="<?= $e((string) $dados['prazo']) ?>">
                    <span class="form-hint">Dias até postar, além do prazo de envio. 0 = envio imediato.</span>
                    <?= $erroCampo('prazo') ?>
                </div>

                <div class="form-field">
                    <label for="tipo">Tipo de anúncio</label>
                    <select id="tipo" name="tipo">
                        <?php foreach (AnuncioCatalogo::TIPOS as $valor => $nome): ?>
                            <option value="<?= $valor ?>" <?= $dados['tipo'] === $valor ? 'selected' : '' ?>><?= $nome ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $erroCampo('tipo') ?>
                </div>
                <div class="form-field">
                    <label for="condicao">Condição</label>
                    <select id="condicao" name="condicao">
                        <?php foreach (AnuncioCatalogo::CONDICOES as $valor => $nome): ?>
                            <option value="<?= $valor ?>" <?= $dados['condicao'] === $valor ? 'selected' : '' ?>><?= $nome ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $erroCampo('condicao') ?>
                </div>

                <div class="form-field">
                    <label for="garantia">Garantia</label>
                    <select id="garantia" name="garantia" data-garantia>
                        <?php foreach (AnuncioCatalogo::GARANTIAS as $valor => [$nome]): ?>
                            <option value="<?= $valor ?>" <?= $dados['garantia'] === $valor ? 'selected' : '' ?>><?= $nome ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $erroCampo('garantia') ?>
                </div>
                <div class="form-field" data-garantia-tempo>
                    <label for="garantia_tempo">Tempo de garantia</label>
                    <div class="hub-anc-par">
                        <input type="number" id="garantia_tempo" name="garantia_tempo" min="1" max="9999" value="<?= $e((string) $dados['garantia_tempo']) ?>">
                        <select name="garantia_unidade" aria-label="Unidade">
                            <option value="dias" <?= $dados['garantia_unidade'] === 'dias' ? 'selected' : '' ?>>dias</option>
                            <option value="meses" <?= $dados['garantia_unidade'] === 'meses' ? 'selected' : '' ?>>meses</option>
                        </select>
                    </div>
                    <?= $erroCampo('garantia_tempo') ?>
                </div>

                <div class="form-field">
                    <label for="sku">SKU <small class="text-dim">opcional</small></label>
                    <input type="text" id="sku" name="sku" maxlength="60" value="<?= $e($dados['sku']) ?>" placeholder="Seu código interno">
                </div>
                <div class="form-field hub-anc-check">
                    <label><input type="checkbox" name="frete_gratis" value="1" <?= $dados['frete_gratis'] ? 'checked' : '' ?>> Oferecer frete grátis</label>
                    <span class="form-hint">Mercado Envios. Acima do valor mínimo o Mercado Livre pode exigir frete grátis.</span>
                </div>

                <div class="form-field crud-field-full">
                    <div class="hub-anc-rotulo">
                        <label for="descricao">Descrição <small class="text-dim">opcional</small></label>
                        <button type="button" class="btn-k btn-k-outline btn-k-sm" data-gerar-descricao><i class="bi bi-magic"></i> Gerar descrição</button>
                    </div>
                    <textarea id="descricao" name="descricao" rows="5" maxlength="50000" placeholder="Informações suas: prazo, garantia, o que vem na caixa..."><?= $e($dados['descricao']) ?></textarea>
                </div>

                <div class="crud-form-actions crud-field-full">
                    <button type="submit" class="btn-k btn-k-grad" <?= $produto['pai'] ? 'disabled' : '' ?>><i class="bi bi-cloud-upload"></i> Conferir e publicar no Mercado Livre</button>
                </div>
                <p class="form-hint crud-field-full">O Hub primeiro confere o anúncio no Mercado Livre (sem publicar). Se faltar algo, ele mostra aqui o que corrigir.</p>
            </form>
        </div>

        <div class="glass-card dash-panel">
            <div class="dash-panel-head"><h2><i class="bi bi-list-check"></i> Ficha do catálogo</h2></div>
            <?php if ($produto['destaques'] !== []): ?>
                <ul class="hub-anc-destaques">
                    <?php foreach ($produto['destaques'] as $d): ?><li><?= $e($d) ?></li><?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($produto['atributos'] !== []): ?>
                <table class="hub-anc-ficha">
                    <?php foreach ($produto['atributos'] as $a): ?>
                        <tr><th><?= $e($a['nome']) ?></th><td><?= $e($a['valor']) ?></td></tr>
                    <?php endforeach; ?>
                </table>
            <?php else: ?>
                <p class="crud-empty">O catálogo não trouxe a ficha técnica.</p>
            <?php endif; ?>
        </div>
    </div>
</main>
