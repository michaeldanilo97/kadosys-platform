/*
 * Tela "Anunciar produto" (dashboard/anunciar/produto.php):
 * galeria de fotos, categoria sugerida, garantia e a conta de lucro
 * (preço - tarifa oficial do Mercado Livre - seu custo).
 */
(function () {
    'use strict';

    function numero(texto) {
        var v = String(texto || '').replace(/R\$|\s/g, '');
        if (v.indexOf(',') >= 0) {
            v = v.replace(/\./g, '').replace(',', '.');
        }
        var n = parseFloat(v);
        return isFinite(n) && n > 0 ? n : null;
    }

    function moeda(v) {
        return 'R$ ' + v.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function galeria() {
        var principal = document.querySelector('[data-galeria-principal]');
        document.querySelectorAll('[data-galeria-foto]').forEach(function (botao) {
            botao.addEventListener('click', function () {
                principal.src = botao.getAttribute('data-galeria-foto');
                document.querySelectorAll('[data-galeria-foto]').forEach(function (b) { b.classList.toggle('ativa', b === botao); });
            });
        });
    }

    // Campos que so servem pra conta (impostos, margem...) ficam
    // guardados neste navegador pra nao digitar de novo a cada anuncio.
    function lembrar(form) {
        form.querySelectorAll('[data-lembrar]').forEach(function (campo) {
            var chave = 'kadosys_anunciar_' + campo.getAttribute('data-lembrar');
            try {
                var salvo = localStorage.getItem(chave);
                if (salvo !== null && (campo.tagName !== 'SELECT' || campo.querySelector('option[value="' + salvo + '"]'))) {
                    campo.value = salvo;
                }
            } catch (e) { /* sem localStorage */ }
            campo.addEventListener('change', function () {
                try { localStorage.setItem(chave, campo.value); } catch (e) { /* ignora */ }
            });
        });
    }

    function formulario(form) {
        var categoria = form.querySelector('#categoria_id');
        var sugestao = form.querySelector('[data-categoria-sugestao]');
        var garantia = form.querySelector('[data-garantia]');
        var tempo = form.querySelector('[data-garantia-tempo]');
        var preco = form.querySelector('#preco');
        var conta = form.querySelector('[name="conta"]');
        var caixa = form.querySelector('[data-lucro]');
        var campo = function (seletor) { return form.querySelector(seletor); };
        var resultado = null;
        var erro = null;
        var chave = '';
        var espera = null;

        lembrar(form);

        if (sugestao) {
            sugestao.addEventListener('change', function () {
                categoria.value = sugestao.value;
                if (!sugestao.value) {
                    categoria.focus();
                }
                atualizar();
            });
        }

        function mostrarTempo() {
            tempo.hidden = garantia.value === 'nenhuma';
        }
        garantia.addEventListener('change', mostrarTempo);
        mostrarTempo();

        function parametros() {
            return {
                preco: preco.value,
                categoria_id: categoria.value.trim().toUpperCase(),
                tipo: campo('#tipo').value,
                condicao: campo('#condicao').value,
                frete_gratis: campo('[name="frete_gratis"]').checked ? '1' : '',
                logistica: campo('#logistica').value,
                altura: campo('[name="altura"]').value,
                largura: campo('[name="largura"]').value,
                comprimento: campo('[name="comprimento"]').value,
                peso: campo('[name="peso"]').value,
                custo: campo('#custo').value,
                outros: campo('#outros').value,
                imposto: campo('#imposto').value,
                margem: campo('#margem').value,
                conta: conta ? conta.value : ''
            };
        }

        function linha(rotulo, valor, classe) {
            var div = document.createElement('div');
            var a = document.createElement('span');
            var b = document.createElement('strong');
            a.textContent = rotulo;
            b.textContent = valor;
            if (classe) {
                b.className = classe;
            }
            div.appendChild(a);
            div.appendChild(b);
            caixa.appendChild(div);
            return div;
        }

        function botaoUsar(div, valor) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'hub-anc-usar';
            b.textContent = 'Usar';
            b.addEventListener('click', function () {
                preco.value = valor.toFixed(2).replace('.', ',');
                atualizar();
            });
            div.querySelector('strong').appendChild(b);
        }

        function observacao(texto) {
            var p = document.createElement('p');
            p.className = 'hub-anc-nota';
            p.textContent = texto;
            caixa.appendChild(p);
        }

        function desenhar() {
            var p = numero(preco.value);
            if (!p) {
                caixa.hidden = true;
                return;
            }
            caixa.hidden = false;
            caixa.textContent = '';
            if (erro) {
                linha('Tarifa do Mercado Livre', erro);
                return;
            }
            if (!resultado) {
                linha('Calculando tarifa e frete...', '');
                return;
            }
            var r = resultado;
            var pct = (r.tarifa_percentual !== null ? String(r.tarifa_percentual).replace('.', ',') + '%' : '') + (r.tarifa_fixa ? ' + ' + moeda(r.tarifa_fixa) : '');
            linha('Preço de venda', moeda(r.preco));
            linha('Tarifa do Mercado Livre' + (pct ? ' (' + pct + ')' : ''), '- ' + moeda(r.tarifa));
            linha(r.frete_texto, r.frete === null ? 'não calculado' : (r.frete > 0 ? '- ' + moeda(r.frete) : moeda(0)));
            if (r.imposto > 0) { linha('Impostos', '- ' + moeda(r.imposto)); }
            if (r.custo > 0) { linha('Seu custo', '- ' + moeda(r.custo)); }
            if (r.outros > 0) { linha('Outros custos', '- ' + moeda(r.outros)); }
            linha('Você recebe do Mercado Livre', moeda(r.recebe));
            if (r.custo > 0 || r.outros > 0 || r.imposto > 0) {
                linha(r.completo ? 'Lucro livre' : 'Lucro (sem o frete)', moeda(r.lucro) + (r.margem !== null ? ' (' + String(r.margem).replace('.', ',') + '%)' : ''), r.lucro < 0 ? 'neg' : 'pos').classList.add('hub-anc-total');
            }
            if (r.preco_minimo) {
                botaoUsar(linha('Preço mínimo sem prejuízo', moeda(r.preco_minimo)), r.preco_minimo);
            }
            if (r.preco_alvo) {
                botaoUsar(linha('Preço para ' + campo('#margem').value.replace('.', ',') + '% de lucro', moeda(r.preco_alvo)), r.preco_alvo);
                if (r.frete_alvo) {
                    observacao('Nesse preço o frete grátis é obrigatório e custa ' + moeda(r.frete_alvo) + ' para você - por isso o valor sobe.');
                }
            }
            if (r.abaixo_limite && r.preco < 79) {
                var a = r.abaixo_limite;
                observacao('Até ' + moeda(a.preco) + ' o comprador paga o frete: o maior lucro nessa faixa é ' + moeda(a.lucro) + ' (' + String(a.margem).replace('.', ',') + '%).');
            }
            if ((r.custo > 0 || r.outros > 0) && !r.preco_minimo && r.completo) {
                linha('Preço mínimo', 'impossível com essa margem/impostos');
            }
            var nota = document.createElement('small');
            nota.className = 'text-dim';
            nota.textContent = 'Tarifa e frete oficiais do Mercado Livre para a sua conta. O frete pode variar com a sua reputação e o endereço do comprador.';
            caixa.appendChild(nota);
        }

        function buscar() {
            var dados = parametros();
            var p = numero(dados.preco);
            if (!p || !/^ML[A-Z]\d{3,}$/.test(dados.categoria_id)) {
                resultado = null;
                erro = p ? 'informe a categoria' : null;
                desenhar();
                return;
            }
            var nova = JSON.stringify(dados);
            if (nova === chave) {
                desenhar();
                return;
            }
            chave = nova;
            var corpo = new FormData();
            corpo.append('_csrf_token', form.getAttribute('data-csrf'));
            Object.keys(dados).forEach(function (k) { corpo.append(k, dados[k]); });
            fetch(form.getAttribute('data-tarifa-url'), { method: 'POST', body: corpo, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (r) {
                    if (nova !== chave) {
                        return;
                    }
                    resultado = r.ok ? r : null;
                    erro = r.ok ? null : (r.erro || 'indisponível');
                    desenhar();
                })
                .catch(function () {
                    if (nova === chave) {
                        chave = '';
                        resultado = null;
                        erro = 'indisponível';
                        desenhar();
                    }
                });
        }

        function atualizar() {
            // Conta antiga nao vale pros valores novos.
            resultado = null;
            erro = null;
            chave = '';
            desenhar();
            clearTimeout(espera);
            espera = setTimeout(buscar, 600);
        }

        ['#preco', '#categoria_id', '#custo', '#outros', '#imposto', '#margem', '[name="altura"]', '[name="largura"]', '[name="comprimento"]', '[name="peso"]'].forEach(function (s) {
            campo(s).addEventListener('input', atualizar);
        });
        ['#tipo', '#condicao', '#logistica', '[name="frete_gratis"]'].forEach(function (s) {
            campo(s).addEventListener('change', atualizar);
        });
        if (conta && conta.tagName === 'SELECT') {
            conta.addEventListener('change', atualizar);
        }
        buscar();

        var gerar = form.querySelector('[data-gerar-descricao]');
        if (gerar) {
            gerar.addEventListener('click', function () {
                var alvo = campo('#descricao');
                var texto = descricao(form);
                if (alvo.value.trim() === '' || !window.KadosysModal) {
                    if (alvo.value.trim() === '' || window.confirm('Substituir a descrição atual?')) {
                        alvo.value = texto;
                    }
                    return;
                }
                window.KadosysModal.confirmar('Substituir a descrição atual pela gerada?').then(function (ok) {
                    if (ok) {
                        alvo.value = texto;
                    }
                });
            });
        }
    }

    // Descricao em texto puro (o Mercado Livre nao aceita HTML, links nem
    // contatos) com a ficha oficial do catalogo e as condicoes do vendedor.
    function descricao(form) {
        var p = {};
        try { p = JSON.parse(form.getAttribute('data-produto') || '{}'); } catch (e) { p = {}; }
        var valor = function (s) { var el = form.querySelector(s); return el ? el.value : ''; };
        var texto = function (s) { var el = form.querySelector(s); return el && el.selectedIndex >= 0 ? el.options[el.selectedIndex].text : ''; };
        var blocos = [];

        blocos.push(String(p.nome || '').toUpperCase());
        if (p.resumo) {
            blocos.push(p.resumo);
        }
        if (p.destaques && p.destaques.length) {
            blocos.push('DESTAQUES\n' + p.destaques.map(function (d) { return '- ' + d; }).join('\n'));
        }
        var ignorar = /^(GTIN|EAN|C[oó]digo universal|SKU|Peso do pacote|Altura do pacote|Largura do pacote|Comprimento do pacote|Origem do dado|Motivo de GTIN|Tipo de produto|N[uú]mero de pe[cç]a|Dados do pacote|Peso da embalagem)/i;
        // Valores em codigo interno (ex.: CERTIFIED_MEASUREMENT) nao servem pro comprador.
        var codigoInterno = /^[A-Z0-9]+(_[A-Z0-9]+)+$/;
        var ficha = (p.atributos || []).filter(function (a) { return !ignorar.test(a.nome) && !codigoInterno.test(String(a.valor)); }).slice(0, 25);
        if (ficha.length) {
            blocos.push('FICHA TÉCNICA\n' + ficha.map(function (a) { return '- ' + a.nome + ': ' + a.valor; }).join('\n'));
        }

        var condicoes = ['- Condição: ' + texto('#condicao')];
        if (valor('#garantia') === 'nenhuma') {
            condicoes.push('- Garantia: sem garantia');
        } else {
            condicoes.push('- Garantia: ' + texto('#garantia').toLowerCase() + ' de ' + valor('#garantia_tempo') + ' ' + valor('[name="garantia_unidade"]'));
        }
        var prazo = parseInt(valor('#prazo'), 10) || 0;
        condicoes.push(prazo > 0
            ? '- Envio: postado em até ' + prazo + ' dia' + (prazo > 1 ? 's' : '') + ' úte' + (prazo > 1 ? 'is' : 'il') + ' após a confirmação do pagamento'
            : '- Envio: imediato após a confirmação do pagamento');
        var gratis = form.querySelector('[name="frete_gratis"]').checked || (numero(valor('#preco')) || 0) >= 79;
        condicoes.push('- Frete: ' + (gratis ? 'grátis' : 'calculado pelo Mercado Envios') + ', com rastreamento');
        blocos.push('INFORMAÇÕES DA COMPRA\n' + condicoes.join('\n'));

        blocos.push('Dúvidas? Pergunte no campo de perguntas do anúncio - respondemos rapidinho!');

        return blocos.join('\n\n');
    }

    document.addEventListener('DOMContentLoaded', function () {
        galeria();
        document.querySelectorAll('form[data-anunciar]').forEach(formulario);
    });
})();
