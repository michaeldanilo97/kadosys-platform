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

    function formulario(form) {
        var categoria = form.querySelector('#categoria_id');
        var sugestao = form.querySelector('[data-categoria-sugestao]');
        var garantia = form.querySelector('[data-garantia]');
        var tempo = form.querySelector('[data-garantia-tempo]');
        var preco = form.querySelector('#preco');
        var custo = form.querySelector('#custo');
        var tipo = form.querySelector('#tipo');
        var conta = form.querySelector('[name="conta"]');
        var caixa = form.querySelector('[data-lucro]');
        var tarifas = {};
        var chave = '';
        var espera = null;

        if (sugestao) {
            sugestao.addEventListener('change', function () {
                if (sugestao.value) {
                    categoria.value = sugestao.value;
                } else {
                    categoria.value = '';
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

        function desenhar(erro) {
            var p = numero(preco.value);
            if (!p) {
                caixa.hidden = true;
                return;
            }
            caixa.hidden = false;
            caixa.textContent = '';
            var t = tarifas[tipo.value];
            var linhas = [];
            if (erro) {
                linhas.push(['Tarifa do Mercado Livre', erro]);
            } else if (!t) {
                linhas.push(['Tarifa do Mercado Livre', 'calculando...']);
            } else {
                var detalhe = t.percentual !== null ? ' (' + String(t.percentual).replace('.', ',') + '%' + (t.fixa ? ' + ' + moeda(t.fixa) : '') + ')' : '';
                linhas.push(['Tarifa do Mercado Livre', '- ' + moeda(t.tarifa) + detalhe]);
                var c = numero(custo.value);
                var recebe = p - t.tarifa;
                linhas.push(['Você recebe', moeda(recebe)]);
                if (c) {
                    var lucro = recebe - c;
                    linhas.push(['Lucro estimado', moeda(lucro) + ' (' + (lucro / p * 100).toFixed(1).replace('.', ',') + '% do preço)', lucro < 0 ? 'neg' : 'pos']);
                }
            }
            linhas.forEach(function (l) {
                var linha = document.createElement('div');
                var a = document.createElement('span');
                var b = document.createElement('strong');
                a.textContent = l[0];
                b.textContent = l[1];
                if (l[2]) {
                    b.className = l[2];
                }
                linha.appendChild(a);
                linha.appendChild(b);
                caixa.appendChild(linha);
            });
            var nota = document.createElement('small');
            nota.className = 'text-dim';
            nota.textContent = 'Não inclui o custo do frete grátis nem impostos.';
            caixa.appendChild(nota);
        }

        function buscarTarifa() {
            var p = numero(preco.value);
            var cat = categoria.value.trim().toUpperCase();
            if (!p || !/^ML[A-Z]\d{3,}$/.test(cat)) {
                desenhar(p ? 'informe a categoria' : null);
                return;
            }
            var nova = p + '|' + cat + '|' + (conta ? conta.value : '');
            if (nova === chave) {
                desenhar();
                return;
            }
            chave = nova;
            tarifas = {};
            desenhar();
            var dados = new FormData();
            dados.append('_csrf_token', form.getAttribute('data-csrf'));
            dados.append('preco', String(p));
            dados.append('categoria_id', cat);
            dados.append('conta', conta ? conta.value : '');
            fetch(form.getAttribute('data-tarifa-url'), { method: 'POST', body: dados, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (r) {
                    if (nova !== chave) {
                        return;
                    }
                    if (r.ok) {
                        tarifas = r.tarifas;
                        desenhar();
                    } else {
                        desenhar(r.erro || 'indisponível');
                    }
                })
                .catch(function () {
                    if (nova === chave) {
                        chave = '';
                        desenhar('indisponível');
                    }
                });
        }

        function atualizar() {
            // Tarifa antiga nao vale pro preco/categoria novos.
            tarifas = {};
            chave = '';
            desenhar();
            clearTimeout(espera);
            espera = setTimeout(buscarTarifa, 500);
        }

        [preco, categoria].forEach(function (el) { el.addEventListener('input', atualizar); });
        custo.addEventListener('input', function () { desenhar(); });
        tipo.addEventListener('change', function () { desenhar(); });
        if (conta && conta.tagName === 'SELECT') {
            conta.addEventListener('change', atualizar);
        }
        buscarTarifa();
    }

    document.addEventListener('DOMContentLoaded', function () {
        galeria();
        document.querySelectorAll('form[data-anunciar]').forEach(formulario);
    });
})();
