// NeoCable Intelligence - comportamento da interface (sem dependencias).
document.addEventListener('DOMContentLoaded', () => {
    const raiz = document.documentElement;

    document.querySelectorAll('[data-tema-alternar]').forEach((botao) => {
        botao.addEventListener('click', () => {
            const tema = raiz.dataset.tema === 'claro' ? 'escuro' : 'claro';
            raiz.dataset.tema = tema;
            localStorage.setItem('neo_tema', tema);
        });
    });

    document.querySelectorAll('[data-menu-abrir]').forEach((b) => b.addEventListener('click', () => document.body.classList.add('menu-aberto')));
    document.querySelectorAll('[data-menu-fechar]').forEach((b) => b.addEventListener('click', () => document.body.classList.remove('menu-aberto')));

    // Formulario de usuario: permissoes so valem para o perfil Usuario.
    document.querySelectorAll('[data-form-usuario]').forEach((form) => {
        const select = form.querySelector('[data-perfil-select]');
        select?.addEventListener('change', () => { form.dataset.perfil = select.value; });
    });
});

document.addEventListener('DOMContentLoaded', () => {
    // Confirmacao antes de acoes destrutivas (excluir, remover).
    document.querySelectorAll('form[data-confirmar]').forEach((form) => {
        form.addEventListener('submit', (e) => {
            if (!window.confirm(form.dataset.confirmar)) {
                e.preventDefault();
            }
        });
    });
    // ...e em um botao especifico do formulario
    document.querySelectorAll('button[data-confirmar]').forEach((b) => {
        b.addEventListener('click', (e) => { if (!window.confirm(b.dataset.confirmar)) e.preventDefault(); });
    });

    // Mascara de CNPJ enquanto digita (o servidor valida de novo).
    document.querySelectorAll('[data-mascara-cnpj]').forEach((input) => {
        input.addEventListener('input', () => {
            const d = input.value.replace(/\D/g, '').slice(0, 14);
            input.value = d
                .replace(/^(\d{2})(\d)/, '$1.$2')
                .replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3')
                .replace(/\.(\d{3})(\d)/, '.$1/$2')
                .replace(/(\d{4})(\d)/, '$1-$2');
        });
    });
});

// Dashboard: entrada suave, contagem dos numeros, dica do grafico, abas e filtros.
document.addEventListener('DOMContentLoaded', () => {
    const calmo = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // Numeros contam ate o valor; no fim o texto volta a ser o exato vindo do servidor.
    const contar = (el) => {
        const alvo = parseFloat(el.dataset.contar);
        const casas = parseInt(el.dataset.casas || '0', 10);
        const original = el.textContent;

        if (calmo || !isFinite(alvo) || el.dataset.contado) {
            return;
        }

        el.dataset.contado = '1';
        const fmt = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: casas });
        const inicio = performance.now();
        const duracao = 1100;
        const passo = (agora) => {
            const t = Math.min(1, (agora - inicio) / duracao);
            const e = 1 - Math.pow(1 - t, 3);

            if (t < 1) {
                el.textContent = original.replace(/\d[\d.,]*/, fmt.format(alvo * e));
                requestAnimationFrame(passo);
            } else {
                el.textContent = original;
            }
        };
        requestAnimationFrame(passo);
    };

    // Entrada ao rolar: os blocos aparecem em sequencia; depois a classe sai e o estado final e o padrao.
    const revelar = (el) => {
        el.classList.add('visivel');
        el.querySelectorAll('[data-contar]').forEach(contar);
        const atraso = parseFloat(el.style.getPropertyValue('--atraso')) || 0;
        setTimeout(() => {
            el.classList.remove('revelar', 'visivel');
            el.style.removeProperty('--atraso');
        }, 2200 + atraso * 1000);
    };
    const blocos = [...document.querySelectorAll('.revelar')];
    let ordem = 0;
    let ultimoPai = null;

    blocos.forEach((el) => {
        ordem = el.parentElement === ultimoPai ? ordem + 1 : 0;
        ultimoPai = el.parentElement;
        el.style.setProperty('--atraso', (Math.min(ordem, 6) * 0.07) + 's');
    });

    if (calmo || !('IntersectionObserver' in window)) {
        blocos.forEach((el) => el.classList.remove('revelar'));
    } else {
        const obs = new IntersectionObserver((itens) => {
            itens.forEach((i) => {
                if (i.isIntersecting) {
                    obs.unobserve(i.target);
                    revelar(i.target);
                }
            });
        }, { rootMargin: '0px 0px -40px 0px', threshold: 0.08 });
        blocos.forEach((el) => obs.observe(el));
    }

    // Grafico de linhas: cursor vertical + dica com os valores do mes.
    document.querySelectorAll('[data-grafico]').forEach((caixa) => {
        let dicas;

        try {
            dicas = JSON.parse(caixa.dataset.dicas || '[]');
        } catch (e) {
            return;
        }

        const svg = caixa.querySelector('svg');
        const cursor = svg.querySelector('.cursor');
        const dica = caixa.querySelector('.dica');
        const pontos = [...svg.querySelectorAll('.ponto')];
        const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const esconder = () => {
            dica.hidden = true;
            cursor.classList.remove('ativo');
            pontos.forEach((p) => p.classList.remove('ativo'));
        };

        svg.querySelectorAll('.alvo').forEach((alvo) => {
            alvo.addEventListener('mouseenter', () => {
                const i = alvo.dataset.i;
                const d = dicas[i];
                const doMes = pontos.filter((p) => p.dataset.i === i);

                if (!d || doMes.length === 0) {
                    return;
                }

                const cx = doMes[0].getAttribute('cx');
                cursor.setAttribute('x1', cx);
                cursor.setAttribute('x2', cx);
                cursor.classList.add('ativo');
                pontos.forEach((p) => p.classList.toggle('ativo', p.dataset.i === i));
                dica.innerHTML = '<strong>' + esc(d.m) + '</strong>' + (d.s || []).map((s) => '<div><i class="amostra ' + esc(s[1]) + '"></i>' + esc(s[0]) + '<b>' + esc(s[2]) + '</b></div>').join('');
                dica.hidden = false;
                const caixaR = caixa.getBoundingClientRect();
                const svgR = svg.getBoundingClientRect();
                const px = svgR.left - caixaR.left + (parseFloat(cx) / svg.viewBox.baseVal.width) * svgR.width;
                const largura = dica.offsetWidth;
                const x = px + 14 + largura > caixaR.width ? px - 14 - largura : px + 14;
                dica.style.transform = 'translate(' + Math.max(0, x) + 'px, 8px)';
            });
        });
        svg.addEventListener('mouseleave', esconder);
    });

    // Abas (rankings): sem JS todas as listas aparecem uma embaixo da outra.
    document.querySelectorAll('[data-abas]').forEach((bloco) => {
        const abas = [...bloco.querySelectorAll('[role="tab"]')];
        const mostrar = (aba, foco) => {
            abas.forEach((a) => {
                const ativa = a === aba;
                const painel = document.getElementById(a.getAttribute('aria-controls'));
                a.setAttribute('aria-selected', ativa ? 'true' : 'false');
                a.tabIndex = ativa ? 0 : -1;
                painel.hidden = !ativa;

                if (ativa && foco !== undefined) {
                    painel.classList.remove('entrando');
                    void painel.offsetWidth;
                    painel.classList.add('entrando');
                }
            });

            if (foco) {
                aba.focus();
            }
        };

        abas.forEach((aba, i) => {
            aba.addEventListener('click', () => mostrar(aba, false));
            aba.addEventListener('keydown', (e) => {
                const prox = e.key === 'ArrowRight' ? abas[(i + 1) % abas.length] : e.key === 'ArrowLeft' ? abas[(i - 1 + abas.length) % abas.length] : null;

                if (prox) {
                    e.preventDefault();
                    mostrar(prox, true);
                }
            });
        });
        mostrar(abas.find((a) => a.getAttribute('aria-selected') === 'true') || abas[0]);
    });

    // Filtros recolhiveis: abertos quando ha filtro aplicado.
    document.querySelectorAll('[data-filtros-alternar]').forEach((botao) => {
        const painel = document.getElementById(botao.getAttribute('aria-controls'));

        if (!painel) {
            return;
        }

        const fechado = () => painel.classList.contains('fechado') || (painel.dataset.recolher === '1' && !painel.classList.contains('aberto'));
        botao.setAttribute('aria-expanded', fechado() ? 'false' : 'true');
        botao.addEventListener('click', () => {
            const abrir = fechado();
            painel.classList.toggle('aberto', abrir);
            painel.classList.toggle('fechado', !abrir);
            botao.setAttribute('aria-expanded', abrir ? 'true' : 'false');

            if (abrir) {
                setTimeout(() => painel.querySelector('select, input:not([type="hidden"])')?.focus({ preventScroll: true }), 200);
            }
        });
    });
});

// Utilitarios de decimal exato (texto -> BigInt escalado), sem float.
const NeoDecimal = (() => {
    const ESCALA = 20;
    const BASE = 10n ** BigInt(ESCALA);
    const ler = (txt) => {
        let t = String(txt ?? '').trim();

        if (t === '') {
            return null;
        }

        t = t.replace('%', '').replace(/\s/g, '');

        if (t.includes(',')) {
            t = t.replace(/\./g, '').replace(',', '.');
        }

        if (!/^-?\d+(\.\d+)?$/.test(t)) {
            return undefined;
        }

        const neg = t.startsWith('-');
        const [i, f = ''] = t.replace('-', '').split('.');

        if (f.length > ESCALA) {
            return undefined;
        }

        const v = BigInt(i) * BASE + BigInt((f + '0'.repeat(ESCALA)).slice(0, ESCALA));

        return neg ? -v : v;
    };
    // arredonda para "casas" (meio para longe do zero), devolve BigInt na mesma escala
    const arredondar = (v, casas) => {
        const passo = 10n ** BigInt(ESCALA - casas);
        const neg = v < 0n;
        const a = neg ? -v : v;
        const r = ((a + passo / 2n) / passo) * passo;

        return neg ? -r : r;
    };
    const mult = (a, b) => (a * b) / BASE; // exato enquanto o resultado couber em 20 casas
    const div = (a, b) => (a * BASE) / b;
    const formatar = (v, casas, milhar = true) => {
        if (v === null || v === undefined) {
            return '—';
        }

        const r = arredondar(v, casas);
        const neg = r < 0n;
        const a = neg ? -r : r;
        const inteiro = (a / BASE).toString();
        const frac = (a % BASE).toString().padStart(ESCALA, '0').slice(0, casas);

        return (neg && (inteiro !== '0' || /[1-9]/.test(frac)) ? '-' : '') + (milhar ? inteiro.replace(/\B(?=(\d{3})+(?!\d))/g, '.') : inteiro) + (casas > 0 ? ',' + frac : '');
    };

    return { ler, arredondar, mult, div, formatar, UM: BASE, CEM: 100n * BASE };
})();

document.addEventListener('DOMContentLoaded', () => {
    const raiz = document.documentElement;

    // Menu recolhivel (so icones), lembrado no navegador.
    document.querySelectorAll('[data-menu-recolher]').forEach((b) => {
        const atualizar = () => {
            const recolhido = raiz.classList.contains('menu-recolhido');
            b.setAttribute('aria-label', recolhido ? 'Expandir menu' : 'Recolher menu');
            b.title = recolhido ? 'Expandir menu' : 'Recolher menu';
            b.setAttribute('aria-expanded', recolhido ? 'false' : 'true');
        };
        atualizar();
        b.addEventListener('click', () => {
            raiz.classList.toggle('menu-recolhido');
            localStorage.setItem('neo_menu', raiz.classList.contains('menu-recolhido') ? 'recolhido' : 'aberto');
            atualizar();
        });
    });

    // Tela cheia.
    const telaCheia = () => raiz.classList.toggle('tela-cheia', !!document.fullscreenElement);
    document.addEventListener('fullscreenchange', telaCheia);
    document.querySelectorAll('[data-tela-cheia]').forEach((b) => {
        if (!document.fullscreenEnabled) {
            b.hidden = true;
            return;
        }

        b.addEventListener('click', () => {
            if (document.fullscreenElement) {
                document.exitFullscreen();
            } else {
                raiz.requestFullscreen().catch(() => {});
            }
        });
    });

    // Pesquisa de preco no cabecalho.
    document.querySelectorAll('[data-busca-preco]').forEach((caixa) => {
        const entrada = caixa.querySelector('[data-busca-entrada]');
        const painel = caixa.querySelector('[data-busca-resultados]');
        const urlProposta = caixa.dataset.proposta;
        const colunas = ['18', '12', '7', '4', 'EXP'];
        const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        let espera;
        let pedido = 0;

        if (!entrada) {
            return;
        }

        const fechar = () => { painel.hidden = true; };
        const mostrar = (html) => { painel.innerHTML = html; painel.hidden = false; };
        const buscar = async () => {
            const termo = entrada.value.trim();

            if (termo.length < 2) {
                fechar();
                return;
            }

            const meu = ++pedido;
            mostrar('<div class="busca-info">Pesquisando…</div>');

            try {
                const r = await fetch(caixa.dataset.url + '?q=' + encodeURIComponent(termo), { headers: { Accept: 'application/json' } });
                const d = await r.json();

                if (meu !== pedido) {
                    return;
                }

                if (!r.ok) {
                    mostrar('<div class="busca-info">' + esc(d.erro || 'Não foi possível pesquisar.') + '</div>');
                    return;
                }

                if (!d.itens.length) {
                    mostrar('<div class="busca-info">Nenhum código encontrado na tabela ' + esc(d.tabela) + '.</div>');
                    return;
                }

                mostrar('<div class="busca-info">Tabela ' + esc(d.tabela) + ' · preço por unidade, sem IPI</div>' + d.itens.map((it) => '<div class="busca-item"><header><b>' + esc(it.codigo) + '</b><span>' + esc(it.descricao || 'Produto sem descrição no cadastro') + '</span>' + (it.unidade ? '<em>' + esc(it.unidade) + '</em>' : '') + '</header>'
                    + '<div class="busca-precos">' + colunas.map((c) => { const p = it.precos[c]; return '<div' + (p ? '' : ' class="sem-preco"') + '><small>' + (c === 'EXP' ? 'EXP' : c + '%') + '</small><strong title="' + esc(p || '') + '">' + (p ? 'R$ ' + NeoDecimal.formatar(NeoDecimal.ler(p), 4) : '—') + '</strong></div>'; }).join('') + '</div>'
                    + (urlProposta ? '<footer><a class="btn btn-pequeno" href="' + esc(urlProposta + '?codigo=' + encodeURIComponent(it.codigo)) + '" data-add-proposta="' + esc(it.codigo) + '">Adicionar à proposta</a></footer>' : '') + '</div>').join(''));
            } catch (e) {
                if (meu === pedido) {
                    mostrar('<div class="busca-info">Não foi possível pesquisar agora.</div>');
                }
            }
        };

        entrada.addEventListener('input', () => { clearTimeout(espera); espera = setTimeout(buscar, 250); });
        entrada.addEventListener('focus', () => { if (painel.innerHTML && entrada.value.trim().length >= 2) painel.hidden = false; });
        entrada.addEventListener('keydown', (e) => { if (e.key === 'Escape') { fechar(); entrada.blur(); } });
        document.addEventListener('click', (e) => { if (!caixa.contains(e.target)) fechar(); });
        document.addEventListener('keydown', (e) => {
            if (e.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement?.tagName || '') && !document.activeElement?.isContentEditable) {
                e.preventDefault();
                entrada.focus();
            }
        });
        // Na tela da proposta, "Adicionar" inclui a linha direto, sem sair da pagina.
        painel.addEventListener('click', (e) => {
            const a = e.target.closest('[data-add-proposta]');

            if (a && document.querySelector('[data-proposta-form]')) {
                e.preventDefault();
                document.dispatchEvent(new CustomEvent('neo:adicionar-item', { detail: { codigo: a.dataset.addProposta } }));
                fechar();
            }
        });
    });
});

// Editor de proposta: preco da tabela por codigo, calculo ao vivo (exato, igual ao servidor) e linhas.
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-proposta-form]');

    if (!form) {
        return;
    }

    const D = NeoDecimal;
    const corpo = form.querySelector('[data-linhas]');
    const modelo = document.getElementById('linha-modelo');
    const coluna = form.querySelector('[data-coluna]');
    const padrao = { desconto: form.querySelector('[data-padrao="desconto"]'), frete: form.querySelector('[data-padrao="frete"]') };
    const cache = new Map();
    let alertarIcms = null;
    const ambiguo = (t) => /^\d{1,3}(\.\d{3})+$/.test(String(t).trim());
    const valor = (input) => (ambiguo(input.value) ? undefined : D.ler(input.value));

    const buscarPreco = async (codigo) => {
        const chave = codigo.toUpperCase();

        if (!cache.has(chave)) {
            cache.set(chave, fetch(form.dataset.consulta + '?exato=1&tabela=' + encodeURIComponent(form.dataset.tabela) + '&q=' + encodeURIComponent(codigo), { headers: { Accept: 'application/json' } })
                .then((r) => r.json()).then((d) => (d.itens && d.itens[0]) || null).catch(() => { cache.delete(chave); return null; }));
        }

        return cache.get(chave);
    };

    const numerar = () => corpo.querySelectorAll('[data-linha]').forEach((tr, i) => { tr.querySelector('[data-n]').textContent = i + 1; });

    const calcular = () => {
        let soma = 0n;
        let completas = 0;
        let problemas = 0;

        corpo.querySelectorAll('[data-linha]').forEach((tr) => {
            const c = (n) => tr.querySelector('[data-campo="' + n + '"]');
            const info = tr._produto;
            const col = coluna.value;
            const precoTxt = info && col ? info.precos[col] : null;
            const preco = precoTxt ? D.ler(precoTxt) : null;
            const qtd = valor(c('quantidade'));
            const desc = c('desconto').value.trim() === '' ? 0n : valor(c('desconto'));
            const frete = c('frete').value.trim() === '' ? 0n : valor(c('frete'));
            const target = c('target').value.trim() === '' ? null : valor(c('target'));
            const out = (sel, txt) => { tr.querySelector(sel).textContent = txt; };
            const marcar = (input, ruim) => input.classList.toggle('invalido', !!ruim);

            marcar(c('quantidade'), c('quantidade').value.trim() !== '' && (qtd === undefined || qtd <= 0n));
            marcar(c('desconto'), desc === undefined || (desc !== undefined && desc > D.CEM));
            marcar(c('frete'), frete === undefined);
            marcar(c('target'), target === undefined);
            out('[data-preco-tabela]', preco !== null ? 'R$ ' + D.formatar(preco, 4) : (info ? (col ? 'sem preço nesta coluna' : 'escolha o ICMS') : '—'));
            tr.querySelector('[data-preco-tabela]').classList.toggle('pede-icms', !!info && preco === null);
            tr.querySelector('[data-preco-tabela]').title = precoTxt || '';

            if (c('codigo').value.trim() === '') {
                ['[data-preco-final]', '[data-dif]', '[data-total]'].forEach((s) => out(s, '—'));
                return;
            }

            if (preco === null || desc === undefined || frete === undefined || desc > D.CEM) {
                ['[data-preco-final]', '[data-dif]', '[data-total]'].forEach((s) => out(s, '—'));
                problemas++;
                return;
            }

            const final = D.arredondar(D.mult(D.mult(preco, D.div(D.CEM - desc, D.CEM)), D.div(D.CEM + frete, D.CEM)), 4);
            out('[data-preco-final]', 'R$ ' + D.formatar(final, 4));

            const difCel = tr.querySelector('[data-dif]');

            if (target !== null && target !== undefined && target !== 0n) {
                const dif = D.div(D.mult(final - target, D.CEM), target);
                difCel.textContent = (dif > 0n ? '+' : '') + D.formatar(dif, 2) + '%';
                difCel.className = 'num ' + (dif > 0n ? 'pct-abaixo' : 'pct-acima');
            } else {
                difCel.textContent = '—';
                difCel.className = 'num';
            }

            if (qtd !== null && qtd !== undefined && qtd > 0n) {
                const total = D.arredondar(D.mult(qtd, final), 2);
                soma += total;
                completas++;
                out('[data-total]', 'R$ ' + D.formatar(total, 2));
            } else {
                out('[data-total]', '—');
                problemas++;
            }
        });

        form.querySelector('[data-total-geral]').textContent = 'R$ ' + D.formatar(soma, 2);
        form.classList.toggle('sem-icms', !coluna.value);
        form.querySelectorAll('[data-icms]').forEach((b) => {
            const ativo = b.dataset.icms === coluna.value;
            b.classList.toggle('ativo', ativo);
            b.setAttribute('aria-pressed', ativo ? 'true' : 'false');
        });
        form.querySelector('[data-icms-aviso]').textContent = coluna.value ? 'Preços da coluna ' + coluna.options[coluna.selectedIndex].text + ' da tabela.' : 'Escolha o ICMS para puxar os preços da tabela.';

        if (coluna.value) {
            form.querySelector('[data-icms-alerta]').hidden = true;
        }
        const resumo = form.querySelector('[data-resumo]');
        resumo.textContent = !coluna.value ? 'Escolha a coluna de ICMS para ver os preços.' : (completas + ' linha(s) calculada(s)' + (problemas ? ' · ' + problemas + ' com pendência' : ''));
        resumo.classList.toggle('pct-abaixo', problemas > 0 || !coluna.value);
    };

    const carregarLinha = async (tr) => {
        const input = tr.querySelector('[data-campo="codigo"]');
        const codigo = input.value.trim();
        const desc = tr.querySelector('[data-descricao]');

        tr._produto = null;
        input.classList.remove('invalido');

        if (codigo === '') {
            desc.textContent = '';
            tr.querySelector('[data-unidade]').textContent = '—';
            calcular();
            return;
        }

        desc.textContent = 'Buscando…';
        const it = await buscarPreco(codigo);

        if (input.value.trim() !== codigo) {
            return; // mudou enquanto buscava
        }

        if (!it) {
            desc.textContent = 'Código não encontrado na tabela da proposta';
            input.classList.add('invalido');
        } else {
            tr._produto = it;
            input.value = it.codigo;

            if (!coluna.value && alertarIcms) {
                alertarIcms();
            }
            desc.textContent = it.descricao || 'Produto sem descrição no cadastro';
            tr.querySelector('[data-unidade]').textContent = it.unidade || '—';
        }

        calcular();
    };

    const ligar = (tr) => {
        const codigo = tr.querySelector('[data-campo="codigo"]');
        codigo.addEventListener('change', () => carregarLinha(tr));
        codigo.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                carregarLinha(tr);
                tr.querySelector('[data-campo="quantidade"]').focus();
            }
        });
        tr.querySelectorAll('input:not([data-campo="codigo"])').forEach((i) => {
            i.addEventListener('input', calcular);
            i.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
        });
        tr.querySelector('[data-remover]').addEventListener('click', () => {
            if (corpo.querySelectorAll('[data-linha]').length === 1) {
                tr.querySelectorAll('input').forEach((i) => { i.value = ''; });
                carregarLinha(tr);
                return;
            }

            tr.classList.add('saindo');
            setTimeout(() => { tr.remove(); numerar(); calcular(); }, 180);
        });
    };

    const novaLinha = (codigo = '') => {
        const vazia = [...corpo.querySelectorAll('[data-linha]')].find((tr) => [...tr.querySelectorAll('input')].every((i) => i.value.trim() === ''));
        let tr = vazia;

        if (!tr) {
            corpo.insertAdjacentHTML('beforeend', modelo.innerHTML);
            tr = corpo.lastElementChild;
            ligar(tr);
            tr.classList.add('entrando-linha');
        }

        tr.querySelector('[data-campo="desconto"]').value = padrao.desconto.value;
        tr.querySelector('[data-campo="frete"]').value = padrao.frete.value;
        numerar();

        if (codigo) {
            tr.querySelector('[data-campo="codigo"]').value = codigo;
            carregarLinha(tr);
            tr.querySelector('[data-campo="quantidade"]').focus();
        } else {
            tr.querySelector('[data-campo="codigo"]').focus();
            calcular();
        }

        return tr;
    };

    // Item lancado sem ICMS: aviso em destaque e foco nos botoes de ICMS.
    let carregando = true;
    alertarIcms = () => {
        const alerta = form.querySelector('[data-icms-alerta]');
        alerta.hidden = false;

        if (carregando) {
            return; // ao abrir a tela com itens ja lancados: mostra o aviso sem pular a tela
        }

        alerta.classList.remove('tremer');
        void alerta.offsetWidth;
        alerta.classList.add('tremer');
        form.querySelector('[data-icms-barra]').scrollIntoView({ behavior: 'smooth', block: 'center' });
        form.querySelector('[data-icms]').focus({ preventScroll: true });
    };
    Promise.all([...corpo.querySelectorAll('[data-linha]')].map((tr) => { ligar(tr); return carregarLinha(tr); })).finally(() => { carregando = false; });
    numerar();
    calcular();

    form.querySelector('[data-adicionar]').addEventListener('click', () => novaLinha());
    document.addEventListener('neo:adicionar-item', (e) => novaLinha(e.detail.codigo));
    coluna.addEventListener('change', () => { coluna.classList.remove('invalido'); calcular(); });
    form.querySelectorAll('[data-icms]').forEach((b) => b.addEventListener('click', () => {
        coluna.value = b.dataset.icms;
        coluna.dispatchEvent(new Event('change'));
    }));

    form.querySelector('[data-aplicar-padrao]').addEventListener('click', () => {
        corpo.querySelectorAll('[data-linha]').forEach((tr) => {
            tr.querySelector('[data-campo="desconto"]').value = padrao.desconto.value;
            tr.querySelector('[data-campo="frete"]').value = padrao.frete.value;
        });
        calcular();
    });

    // Cliente da lista: mostra o codigo e sugere o % de frete do cadastro.
    const cliente = form.querySelector('[data-cliente]');
    const infoCliente = form.querySelector('[data-cliente-info]');
    const verCliente = (preencher) => {
        const op = [...document.querySelectorAll('#clientes-lista option')].find((o) => o.value === cliente.value);

        if (!op) {
            infoCliente.textContent = cliente.value.trim() ? 'Fora do cadastro: a proposta sai só com o nome digitado.' : 'Escolha da lista para ligar ao cadastro, ou digite o nome.';
            return;
        }

        infoCliente.textContent = 'Cliente do cadastro' + (op.dataset.frete ? ' · frete cadastrado: ' + op.dataset.frete + '%' : ' · sem % de frete no cadastro');

        if (preencher && op.dataset.frete && padrao.frete.value.trim() === '') {
            padrao.frete.value = op.dataset.frete;
            corpo.querySelectorAll('[data-campo="frete"]').forEach((i) => { if (i.value.trim() === '') i.value = op.dataset.frete; });
            calcular();
        }
    };
    cliente.addEventListener('change', () => verCliente(true));
    verCliente(false);

    form.addEventListener('submit', (e) => {
        if (!coluna.value) {
            e.preventDefault();
            alertarIcms();
            coluna.classList.add('invalido');
        } else if (!cliente.value.trim()) {
            e.preventDefault();
            cliente.focus();
            cliente.classList.add('invalido');
        }
    });
});

// Cadastro de cliente: consulta do CNPJ (dados publicos da Receita via
// BrasilAPI, gratis e sem chave) e ICMS sugerido pelo estado (saida de SP).
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-cliente-form]');
    if (!form) return;

    const campo = (nome) => form.querySelector('[name="' + nome + '"]');
    const cnpj = form.querySelector('[data-cnpj]');
    const botao = form.querySelector('[data-buscar-cnpj]');
    const status = form.querySelector('[data-cnpj-status]');
    const uf = form.querySelector('[data-uf-cliente]');
    const icms = form.querySelector('[data-icms-cliente]');
    const tabelaIcms = JSON.parse(icms?.dataset.icmsUf || '{}');
    const textoPadrao = status ? status.textContent : '';
    let ultimo = '';

    const cnpjValido = (d) => {
        if (!/^\d{14}$/.test(d) || /^(\d)\1{13}$/.test(d)) return false;
        const dv = (base) => {
            const pesos = base.length === 12 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
            const r = pesos.reduce((s, p, i) => s + p * Number(base[i]), 0) % 11;
            return r < 2 ? 0 : 11 - r;
        };
        return dv(d.slice(0, 12)) === Number(d[12]) && dv(d.slice(0, 13)) === Number(d[13]);
    };

    const aviso = (texto, tipo) => {
        if (!status) return;
        status.textContent = texto;
        status.className = tipo ? 'aviso-' + tipo : '';
    };

    // ICMS pelo estado: SP 18, Sul/Sudeste (menos ES) 12, exterior 0, demais 7.
    const aplicarIcms = () => {
        if (!icms || !uf || !uf.value) return;
        const valor = tabelaIcms[uf.value] ?? '7';
        if (icms.value !== valor) {
            icms.value = valor;
            icms.classList.add('preenchido');
            setTimeout(() => icms.classList.remove('preenchido'), 1600);
        }
    };
    uf?.addEventListener('change', aplicarIcms);

    const preencher = (nome, valor) => {
        const el = campo(nome);
        if (!el || valor === undefined || valor === null) return;
        const texto = String(valor).trim();
        if (texto === '') return;
        el.value = texto;
        el.classList.add('preenchido');
        setTimeout(() => el.classList.remove('preenchido'), 1600);
    };

    const buscar = async () => {
        const d = (cnpj?.value || '').replace(/\D/g, '');
        if (!cnpjValido(d)) {
            aviso('CNPJ inválido: confira os 14 números.', 'erro');
            return;
        }
        ultimo = d;
        botao?.setAttribute('disabled', '');
        aviso('Consultando a Receita…', '');
        try {
            const r = await fetch('https://brasilapi.com.br/api/cnpj/v1/' + d, { headers: { Accept: 'application/json' } });
            if (r.status === 404) {
                aviso('CNPJ não encontrado na Receita. Preencha os dados à mão.', 'erro');
                return;
            }
            if (!r.ok) throw new Error('HTTP ' + r.status);
            const j = await r.json();
            const tipo = (j.descricao_tipo_de_logradouro || '').trim();
            const rua = (j.logradouro || '').trim();
            const logradouro = tipo && rua && !rua.toUpperCase().startsWith(tipo.toUpperCase() + ' ') ? tipo + ' ' + rua : rua;
            preencher('razao_social', j.razao_social);
            preencher('nome_fantasia', j.nome_fantasia);
            preencher('cep', j.cep ? String(j.cep).replace(/\D/g, '').replace(/^(\d{5})(\d{3})$/, '$1-$2') : '');
            preencher('logradouro', logradouro);
            preencher('numero', j.numero);
            preencher('complemento', j.complemento);
            preencher('bairro', j.bairro);
            preencher('cidade', j.municipio);
            if (j.uf && uf && [...uf.options].some((o) => o.value === j.uf)) {
                uf.value = j.uf;
                aplicarIcms();
            }
            const situacao = (j.descricao_situacao_cadastral || '').trim();
            if (situacao && situacao.toUpperCase() !== 'ATIVA') {
                aviso('Dados preenchidos. Atenção: situação na Receita "' + situacao + '".', 'erro');
            } else {
                aviso('Dados preenchidos pela Receita' + (situacao ? ' (situação ' + situacao.toLowerCase() + ')' : '') + '. Confira e informe o Código UNO e o frete.', 'ok');
            }
        } catch (e) {
            aviso('Não foi possível consultar a Receita agora. Tente de novo ou preencha à mão.', 'erro');
        } finally {
            botao?.removeAttribute('disabled');
        }
    };

    botao?.addEventListener('click', buscar);
    // Busca sozinha quando o CNPJ fica completo e valido (uma vez por numero).
    cnpj?.addEventListener('input', () => {
        const d = cnpj.value.replace(/\D/g, '');
        if (d.length < 14) {
            ultimo = '';
            aviso(textoPadrao, '');
        } else if (d !== ultimo && cnpjValido(d)) {
            buscar();
        } else if (!cnpjValido(d)) {
            aviso('CNPJ inválido: confira os 14 números.', 'erro');
        }
    });
    cnpj?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            buscar();
        }
    });

    // CEP com mascara.
    campo('cep')?.addEventListener('input', (e) => {
        const d = e.target.value.replace(/\D/g, '').slice(0, 8);
        e.target.value = d.replace(/^(\d{5})(\d)/, '$1-$2');
    });
});

// Telas de acesso: fios energizados, titulo que digita, corte do cabo que
// acompanha o mouse e detalhes do formulario (senha, Caps Lock, envio).
document.addEventListener('DOMContentLoaded', () => {
    if (!document.body.classList.contains('pagina-auth')) return;
    const calmo = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // Saudacao pela hora.
    const saudacao = document.querySelector('[data-saudacao]');
    if (saudacao) {
        const h = new Date().getHours();
        saudacao.textContent = h < 5 ? 'Boa madrugada' : h < 12 ? 'Bom dia' : h < 18 ? 'Boa tarde' : 'Boa noite';
    }

    // Fios: feixe de cabos em curva, com pulsos de energia correndo e desvio perto do mouse.
    const canvas = document.querySelector('[data-auth-fios]');
    if (canvas && canvas.getContext) {
        const ctx = canvas.getContext('2d');
        const cores = ['45,212,191', '56,189,248', '14,165,233', '251,191,36', '94,234,212'];
        let w = 0, h = 0, fios = [], mouse = { x: -9999, y: -9999 }, t = 0, rodando = true;

        const montar = () => {
            const dpr = Math.min(window.devicePixelRatio || 1, 2);
            w = canvas.clientWidth; h = canvas.clientHeight;
            canvas.width = w * dpr; canvas.height = h * dpr;
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            const n = w < 700 ? 9 : 16;
            fios = Array.from({ length: n }, (_, i) => ({
                base: h * (0.58 + (i - n / 2) * 0.022),
                amp: 40 + Math.random() * 70,
                fase: Math.random() * Math.PI * 2,
                vel: 0.15 + Math.random() * 0.25,
                cor: cores[i % cores.length],
                larg: i % 4 === 0 ? 2.2 : 1.1,
                pulsos: Array.from({ length: 1 + (i % 3) }, () => ({ p: Math.random(), v: 0.0012 + Math.random() * 0.0022 })),
            }));
        };

        const ponto = (f, x) => {
            const k = x / w;
            let y = f.base + Math.sin(k * 5.2 + f.fase + t * f.vel) * f.amp * (0.35 + k * 0.9) - k * h * 0.28;
            const dx = x - mouse.x, dy = y - mouse.y, d2 = dx * dx + dy * dy;
            if (d2 < 32000) y += (dy >= 0 ? 1 : -1) * (1 - d2 / 32000) * 38;
            return y;
        };

        const desenhar = () => {
            ctx.clearRect(0, 0, w, h);
            ctx.globalCompositeOperation = 'lighter';
            for (const f of fios) {
                ctx.beginPath();
                for (let x = -20; x <= w + 20; x += 14) {
                    const y = ponto(f, x);
                    x === -20 ? ctx.moveTo(x, y) : ctx.lineTo(x, y);
                }
                ctx.strokeStyle = 'rgba(' + f.cor + ',0.16)';
                ctx.lineWidth = f.larg;
                ctx.stroke();
                for (const p of f.pulsos) {
                    p.p = (p.p + p.v * (calmo ? 0 : 1)) % 1;
                    const x = p.p * (w + 40) - 20, y = ponto(f, x);
                    const g = ctx.createRadialGradient(x, y, 0, x, y, 26);
                    g.addColorStop(0, 'rgba(' + f.cor + ',0.95)');
                    g.addColorStop(0.25, 'rgba(' + f.cor + ',0.35)');
                    g.addColorStop(1, 'rgba(' + f.cor + ',0)');
                    ctx.fillStyle = g;
                    ctx.beginPath(); ctx.arc(x, y, 26, 0, Math.PI * 2); ctx.fill();
                    // rastro
                    ctx.beginPath();
                    for (let s = 0; s < 10; s++) {
                        const xs = x - s * 9;
                        s === 0 ? ctx.moveTo(xs, ponto(f, xs)) : ctx.lineTo(xs, ponto(f, xs));
                    }
                    ctx.strokeStyle = 'rgba(' + f.cor + ',0.55)';
                    ctx.lineWidth = f.larg + 0.8;
                    ctx.stroke();
                }
            }
            ctx.globalCompositeOperation = 'source-over';
        };

        const quadro = () => {
            if (!rodando) return;
            t += 0.016;
            desenhar();
            requestAnimationFrame(quadro);
        };

        montar();
        if (calmo) desenhar(); else requestAnimationFrame(quadro);
        window.addEventListener('resize', () => { montar(); if (calmo) desenhar(); });
        window.addEventListener('pointermove', (e) => { mouse = { x: e.clientX, y: e.clientY }; });
        document.addEventListener('visibilitychange', () => {
            const antes = rodando;
            rodando = !document.hidden;
            if (rodando && !antes && !calmo) requestAnimationFrame(quadro);
        });
    }

    // Titulo: troca a palavra destacada digitando.
    const em = document.querySelector('[data-palavras]');
    if (em && !calmo) {
        const palavras = JSON.parse(em.dataset.palavras || '[]');
        let i = 0;
        const esperar = (ms) => new Promise((r) => setTimeout(r, ms));
        (async () => {
            for (;;) {
                await esperar(2600);
                const atual = em.textContent;
                for (let k = atual.length; k >= 0; k--) { em.textContent = atual.slice(0, k); await esperar(35); }
                i = (i + 1) % palavras.length;
                for (let k = 1; k <= palavras[i].length; k++) { em.textContent = palavras[i].slice(0, k); await esperar(60); }
            }
        })();
    }

    // Corte do cabo inclina com o mouse; cartao com luz que segue o cursor.
    const corte = document.querySelector('[data-corte] svg');
    const card = document.querySelector('[data-auth-card]');
    window.addEventListener('pointermove', (e) => {
        if (calmo) return;
        if (corte) {
            const r = corte.getBoundingClientRect();
            const dx = (e.clientX - (r.left + r.width / 2)) / window.innerWidth;
            const dy = (e.clientY - (r.top + r.height / 2)) / window.innerHeight;
            corte.style.setProperty('--ry', (dx * 40).toFixed(1) + 'deg');
            corte.style.setProperty('--rx', (-dy * 40).toFixed(1) + 'deg');
        }
        if (card) {
            const r = card.getBoundingClientRect();
            card.style.setProperty('--mx', (e.clientX - r.left) + 'px');
            card.style.setProperty('--my', (e.clientY - r.top) + 'px');
        }
    });

    // Mostrar/ocultar senha e aviso de Caps Lock.
    document.querySelectorAll('[data-ver-senha]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const input = btn.parentElement.querySelector('input');
            const ver = input.type === 'password';
            input.type = ver ? 'text' : 'password';
            btn.setAttribute('aria-pressed', String(ver));
            btn.setAttribute('aria-label', ver ? 'Ocultar senha' : 'Mostrar senha');
            input.focus();
        });
    });
    const caps = document.querySelector('[data-aviso-caps]');
    document.querySelectorAll('.pagina-auth input[type="password"]').forEach((input) => {
        const checar = (e) => { if (caps && e.getModifierState) caps.hidden = !e.getModifierState('CapsLock'); };
        input.addEventListener('keydown', checar);
        input.addEventListener('keyup', checar);
        input.addEventListener('blur', () => { if (caps) caps.hidden = true; });
    });

    // Envio: corrente acelera na borda e o botao mostra a carga.
    document.querySelectorAll('[data-auth-form]').forEach((form) => {
        form.addEventListener('submit', () => {
            card?.classList.add('enviando');
            form.querySelector('.btn-energia')?.classList.add('carregando');
            // login: dois cabos se aproximando enquanto o servidor confere (o encaixe acontece na tela seguinte)
            const conexao = document.querySelector('[data-conexao]');
            const preenchido = [...form.querySelectorAll('input[required]')].every((i) => i.value.trim() !== '');
            if (conexao && form.hasAttribute('data-conectar') && preenchido) conexao.hidden = false;
        });
    });
    // voltar pelo navegador (cache da pagina): esconde a tela e solta o botao
    window.addEventListener('pageshow', (e) => {
        if (!e.persisted) return;
        document.querySelector('[data-conexao]')?.setAttribute('hidden', '');
        card?.classList.remove('enviando');
        document.querySelectorAll('.btn-energia.carregando').forEach((b) => b.classList.remove('carregando'));
    });
});

// Faixa do mercado: dolar comercial ao vivo (AwesomeAPI, a cada minuto) e
// noticias do segmento rolando (servidor busca e guarda por 10 min; a tela confere a cada 5).
document.addEventListener('DOMContentLoaded', () => {
    const faixa = document.querySelector('[data-faixa-mercado]');
    if (!faixa) return;

    // Dolar
    const caixa = faixa.querySelector('[data-dolar]');
    const valor = faixa.querySelector('[data-dolar-valor]');
    const venda = faixa.querySelector('[data-dolar-venda]');
    const variacao = faixa.querySelector('[data-dolar-var]');
    const hora = faixa.querySelector('[data-dolar-hora]');
    let anterior = null;
    const br = (texto, casas) => {
        const [i, f = ''] = String(texto).split('.');
        return i.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (casas ? ',' + (f + '0000').slice(0, casas) : '');
    };
    const dolar = async () => {
        if (document.hidden) return;
        try {
            const r = await fetch('https://economia.awesomeapi.com.br/json/last/USD-BRL', { cache: 'no-store' });
            if (!r.ok) throw new Error('HTTP ' + r.status);
            const d = (await r.json()).USDBRL;
            if (!d || !/^\d+(\.\d+)?$/.test(String(d.bid))) throw new Error('resposta inesperada');
            valor.textContent = 'R$ ' + br(d.bid, 4);
            venda.textContent = /^\d+(\.\d+)?$/.test(String(d.ask)) ? 'R$ ' + br(d.ask, 4) : '—';
            if (anterior !== null && d.bid !== anterior) {
                const cls = Number(d.bid) > Number(anterior) ? 'subiu' : 'caiu';
                valor.classList.remove('subiu', 'caiu');
                void valor.offsetWidth;
                valor.classList.add(cls);
                setTimeout(() => valor.classList.remove(cls), 1500);
            }
            anterior = d.bid;
            const n = Number(d.pctChange || 0);
            const pct = (isFinite(n) ? n : 0).toFixed(2).replace('-', '').replace('.', ',');
            variacao.textContent = (n > 0 ? '▲ +' : n < 0 ? '▼ -' : '') + pct + '%';
            variacao.className = 'mercado-var ' + (n > 0 ? 'alta' : n < 0 ? 'baixa' : '');
            const quando = d.timestamp ? new Date(Number(d.timestamp) * 1000) : new Date();
            hora.textContent = quando.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
            caixa.classList.remove('offline');
            caixa.title = 'Dólar comercial · compra R$ ' + br(d.bid, 4) + ' · venda R$ ' + br(d.ask, 4) + ' · variação no dia ' + (n < 0 ? '-' : '') + pct + '% · máx. R$ ' + br(d.high, 4) + ' · mín. R$ ' + br(d.low, 4) + ' · fonte AwesomeAPI, atualiza a cada minuto';
        } catch (e) {
            caixa.classList.add('offline');
            caixa.title = 'Cotação do dólar indisponível agora; tentando de novo em 1 minuto.';
        }
    };
    dolar();
    setInterval(dolar, 60000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) dolar(); });

    // Noticias
    const trilho = faixa.querySelector('[data-noticias-trilho]');
    const fita = faixa.querySelector('[data-noticias-fita]');
    const relativo = (seg) => {
        const m = Math.round((Date.now() / 1000 - seg) / 60);
        if (!seg || m < 0) return '';
        if (m < 60) return 'há ' + Math.max(m, 1) + ' min';
        const h = Math.round(m / 60);
        return h < 24 ? 'há ' + h + ' h' : 'há ' + Math.round(h / 24) + ' d';
    };
    const item = (n) => {
        const a = document.createElement('a');
        a.className = 'noticia';
        a.href = /^https?:\/\//i.test(n.link) ? n.link : '#';
        a.target = '_blank';
        a.rel = 'noopener noreferrer';
        const tag = document.createElement('span');
        tag.className = 'noticia-tag ' + String(n.assunto || '').replace(/[^a-z]/g, '');
        tag.textContent = n.rotulo || '';
        const b = document.createElement('b');
        b.textContent = n.titulo;
        const s = document.createElement('small');
        s.textContent = [n.fonte, relativo(n.data)].filter(Boolean).join(' · ');
        a.append(tag, b, s);
        return a;
    };
    let assinatura = '';
    let ultimaBusca = 0;
    let ultimoDesenho = 0;
    const vazio = (texto) => {
        fita.classList.remove('rolando');
        const v = document.createElement('span');
        v.className = 'noticia-vazia';
        v.textContent = texto;
        fita.replaceChildren(v);
    };
    const noticias = async () => {
        ultimaBusca = Date.now();
        try {
            const r = await fetch(faixa.dataset.noticias, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
            if (!r.ok) throw new Error('HTTP ' + r.status);
            const j = await r.json();
            const itens = Array.isArray(j.itens) ? j.itens : [];
            document.dispatchEvent(new CustomEvent('neo:noticias', { detail: { itens, atualizado: j.atualizado || null } }));
            // so redesenha a fita se mudou (ou a cada 30 min, para o "ha X h"); assim ela nao "pula"
            const nova = itens.map((n) => n.link).join('|');
            if (nova === assinatura && Date.now() - ultimoDesenho < 30 * 60000) return;
            assinatura = nova;
            ultimoDesenho = Date.now();
            if (!itens.length) { vazio('Sem notícias do segmento no momento.'); return; }
            fita.classList.remove('rolando');
            fita.replaceChildren();
            // duas copias seguidas: a animacao vai ate -50% e recomeca sem salto
            for (let c = 0; c < 2; c++) itens.forEach((n) => {
                const el = item(n);
                if (c === 1) { el.setAttribute('aria-hidden', 'true'); el.tabIndex = -1; }
                fita.append(el);
            });
            requestAnimationFrame(() => {
                const metade = fita.scrollWidth / 2;
                fita.style.setProperty('--duracao', Math.max(40, Math.round(metade / 45)) + 's');
                if (metade > trilho.clientWidth) fita.classList.add('rolando');
            });
        } catch (e) {
            // mantem as noticias que ja estao na tela; so avisa se nao havia nenhuma
            if (!assinatura) vazio('Notícias indisponíveis agora; tentando de novo em instantes.');
        }
    };
    noticias();
    setInterval(() => { if (!document.hidden) noticias(); }, 5 * 60000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden && Date.now() - ultimaBusca > 4 * 60000) noticias(); });
});

// App instalavel (PWA): service worker, botao "Instalar app" e atalho de consulta de preco.
(() => {
    const manifesto = document.querySelector('link[rel="manifest"]');
    if (manifesto && 'serviceWorker' in navigator && window.isSecureContext) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register(new URL('sw.js', manifesto.href).href).catch(() => {});
        });
    }

    const botao = document.querySelector('[data-instalar]');
    let pedido = null;
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        pedido = e;
        if (botao) botao.hidden = false;
    });
    botao?.addEventListener('click', async () => {
        if (!pedido) return;
        pedido.prompt();
        await pedido.userChoice.catch(() => null);
        pedido = null;
        botao.hidden = true;
    });
    window.addEventListener('appinstalled', () => { if (botao) botao.hidden = true; });

    // atalho "Consultar preco" do app: abre direto na pesquisa do cabecalho
    if (new URLSearchParams(location.search).has('preco')) {
        const entrada = document.querySelector('[data-busca-entrada]:not([disabled])');
        if (entrada) {
            entrada.scrollIntoView({ block: 'center' });
            entrada.focus();
        }
    }
})();

// Corte do cabo (login e tela inicial) alterna entre os tipos.
document.addEventListener('DOMContentLoaded', () => {
    // Corte do cabo alterna entre os tipos (desenho e ficha juntos).
    const tiposCorte = document.querySelectorAll('[data-corte-tipo]');
    const fichasCorte = document.querySelectorAll('[data-corte-ficha]');
    if (tiposCorte.length > 1) {
        let atual = 0;
        setInterval(() => {
            if (document.hidden) return;
            tiposCorte[atual].classList.remove('ativo'); fichasCorte[atual].classList.remove('ativo');
            atual = (atual + 1) % tiposCorte.length;
            tiposCorte[atual].classList.add('ativo'); fichasCorte[atual].classList.add('ativo');
        }, window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 6000 : 3800);
    }
});

// Tela inicial: lista de noticias (mesma busca da faixa do cabecalho) e botao "Consultar preco".
(() => {
    const vistas = new Set();
    let primeira = true;
    document.addEventListener('neo:noticias', (e) => {
        const lista = document.querySelector('[data-noticias-lista]');
        if (!lista) return;
        const itens = (e.detail.itens || []).slice().sort((a, b) => (b.data || 0) - (a.data || 0)).slice(0, 8);
        const rel = (seg) => {
            const m = Math.round((Date.now() / 1000 - seg) / 60);
            if (!seg || m < 0) return '';
            if (m < 60) return 'há ' + Math.max(m, 1) + ' min';
            const h = Math.round(m / 60);
            return h < 24 ? 'há ' + h + ' h' : 'há ' + Math.round(h / 24) + ' d';
        };
        lista.replaceChildren();
        if (!itens.length) {
            const li = document.createElement('li');
            li.className = 'vazio-texto';
            li.textContent = 'Sem notícias do segmento no momento.';
            lista.append(li);
        }
        itens.forEach((n) => {
            const li = document.createElement('li');
            if (!primeira && !vistas.has(n.link)) li.className = 'nova';
            vistas.add(n.link);
            const a = document.createElement('a');
            a.href = /^https?:\/\//i.test(n.link) ? n.link : '#';
            a.target = '_blank';
            a.rel = 'noopener noreferrer';
            const tag = document.createElement('span');
            tag.className = 'noticia-tag ' + String(n.assunto || '').replace(/[^a-z]/g, '');
            tag.textContent = n.rotulo || '';
            const b = document.createElement('b');
            b.textContent = n.titulo;
            const s = document.createElement('small');
            s.textContent = [n.fonte, rel(n.data)].filter(Boolean).join(' · ');
            a.append(tag, b, s);
            li.append(a);
            lista.append(li);
        });
        primeira = false;
        const quando = document.querySelector('[data-noticias-quando]');
        if (quando && e.detail.atualizado) {
            const h = new Date(e.detail.atualizado * 1000).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
            quando.textContent = 'Atualizado às ' + h + ' · atualiza sozinho a cada poucos minutos';
        }
    });

    document.addEventListener('click', (e) => {
        const botao = e.target.closest('[data-focar-busca]');
        if (!botao) return;
        e.preventDefault();
        const entrada = document.querySelector('[data-busca-entrada]:not([disabled])');
        if (entrada) {
            entrada.scrollIntoView({ block: 'center' });
            entrada.focus();
        }
    });
})();

// ---------------------------------------------------------------------------
// Neozin: assistente (chat) e tutorial do sistema
// ---------------------------------------------------------------------------
(() => {
    const raiz = document.querySelector('[data-neozin]');
    if (!raiz) return;

    const calmo = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const base = raiz.dataset.base || '';
    const nome = raiz.dataset.nome || '';
    const chaveHist = 'neozin-hist-' + raiz.dataset.usuario;
    const botao = raiz.querySelector('[data-neozin-abrir]');
    const painel = raiz.querySelector('[data-neozin-painel]');
    const lista = raiz.querySelector('[data-neozin-mensagens]');
    const chips = raiz.querySelector('[data-neozin-sugestoes]');
    const form = raiz.querySelector('[data-neozin-form]');
    const entrada = raiz.querySelector('[data-neozin-entrada]');
    const roboBotao = botao.querySelector('.neozin-robo');
    const csrf = () => (form.querySelector('[name="_csrf_token"]') || {}).value || '';
    let sugestoesIniciais = [];
    try { sugestoesIniciais = JSON.parse(raiz.dataset.sugestoes || '[]'); } catch (e) { sugestoesIniciais = []; }

    let historico = [];
    try { historico = JSON.parse(sessionStorage.getItem(chaveHist) || '[]'); } catch (e) { historico = []; }
    let ultimaPergunta = '';
    let ocupado = false;

    const salvar = () => {
        historico = historico.slice(-30);
        try { sessionStorage.setItem(chaveHist, JSON.stringify(historico)); } catch (e) { /* cheio */ }
    };

    const robo = (classe) => {
        const svg = roboBotao.cloneNode(true);
        svg.setAttribute('class', 'neozin-robo ' + classe);
        return svg;
    };

    const estado = (classe, ms) => {
        roboBotao.classList.add(classe);
        if (ms) setTimeout(() => roboBotao.classList.remove(classe), ms);
    };

    // "texto com **negrito**" -> nos seguros (sem innerHTML)
    const comNegrito = (alvo, texto) => {
        String(texto).split('**').forEach((parte, i) => {
            if (parte === '') return;
            if (i % 2 === 1) {
                const b = document.createElement('strong');
                b.textContent = parte;
                alvo.append(b);
            } else {
                alvo.append(document.createTextNode(parte));
            }
        });
    };

    // conta ate o valor final (o texto final e sempre o exato do servidor)
    const contar = (el, final) => {
        el.textContent = final;
        if (calmo) return;
        const m = final.match(/-?\d{1,3}(?:\.\d{3})*(?:,\d+)?|-?\d+(?:,\d+)?/);
        if (!m) return;
        const casas = (m[0].split(',')[1] || '').length;
        const alvo = parseFloat(m[0].replace(/\./g, '').replace(',', '.'));
        if (!isFinite(alvo) || alvo === 0) return;
        const fmt = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: casas });
        const ini = performance.now();
        const dur = 700;
        const passo = (agora) => {
            const p = Math.min(1, (agora - ini) / dur);
            if (p >= 1) { el.textContent = final; return; }
            const v = alvo * (1 - Math.pow(1 - p, 3));
            el.textContent = final.replace(m[0], fmt.format(v));
            requestAnimationFrame(passo);
        };
        requestAnimationFrame(passo);
    };

    const rolar = () => { lista.scrollTop = lista.scrollHeight; };

    const mensagem = (quem) => {
        const linha = document.createElement('div');
        linha.className = 'nz-msg ' + quem;
        const bolha = document.createElement('div');
        bolha.className = 'nz-bolha';
        if (quem === 'ele') {
            const foto = document.createElement('span');
            foto.className = 'nz-foto';
            foto.append(robo('nz-mini'));
            linha.append(foto);
        }
        linha.append(bolha);
        lista.append(linha);
        return bolha;
    };

    const bloco = (b, animar) => {
        switch (b.tipo) {
            case 'texto': {
                const p = document.createElement('p');
                comNegrito(p, b.texto);
                return p;
            }
            case 'aviso': {
                const p = document.createElement('p');
                p.className = 'nz-aviso';
                comNegrito(p, b.texto);
                return p;
            }
            case 'numeros': {
                const g = document.createElement('div');
                g.className = 'nz-numeros';
                (b.itens || []).forEach((i) => {
                    const c = document.createElement('div');
                    c.className = 'nz-numero';
                    const r = document.createElement('small');
                    r.textContent = i.rotulo;
                    const v = document.createElement('b');
                    if (animar) contar(v, i.valor); else v.textContent = i.valor;
                    c.append(r, v);
                    if (i.extra) {
                        const e = document.createElement('em');
                        e.textContent = i.extra;
                        c.append(e);
                    }
                    if (i.variacao) {
                        const e = document.createElement('em');
                        e.className = i.tendencia || '';
                        e.textContent = (i.tendencia === 'alta' ? '▲ ' : i.tendencia === 'baixa' ? '▼ ' : '') + i.variacao;
                        c.append(e);
                    }
                    g.append(c);
                });
                return g;
            }
            case 'tabela': {
                const caixa = document.createElement('div');
                caixa.className = 'nz-tabela-caixa';
                const t = document.createElement('table');
                t.className = 'nz-tabela' + (b.tom ? ' tom-' + b.tom : '');
                const cab = t.createTHead().insertRow();
                (b.colunas || []).forEach((c) => { const th = document.createElement('th'); th.textContent = c; cab.append(th); });
                const corpo = t.createTBody();
                (b.linhas || []).forEach((l, i) => {
                    const tr = corpo.insertRow();
                    if (b.destaque === i) tr.className = 'destaque';
                    l.forEach((v) => { const td = tr.insertCell(); td.textContent = v; });
                });
                caixa.append(t);
                return caixa;
            }
            case 'link': {
                const a = document.createElement('a');
                a.className = 'nz-link';
                if (b.externo) {
                    if (!/^https?:\/\//i.test(b.url)) return null;
                    a.href = b.url;
                    a.target = '_blank';
                    a.rel = 'noopener noreferrer';
                    a.classList.add('nz-noticia');
                    const tit = document.createElement('span');
                    tit.textContent = b.rotulo;
                    a.append(tit);
                    if (b.detalhe) {
                        const d = document.createElement('small');
                        d.textContent = b.detalhe;
                        a.append(d);
                    }
                    return a;
                }
                a.href = base + b.url;
                a.textContent = b.rotulo;
                return a;
            }
            default:
                return null;
        }
    };

    const mostrarResposta = (r, animar) => {
        const bolha = mensagem('ele');
        (r.blocos || []).forEach((b, i) => {
            const el = bloco(b, animar);
            if (!el) return;
            if (animar && !calmo) {
                el.style.animation = 'nz-entrar .35s ' + (i * 0.09) + 's both';
            }
            bolha.append(el);
        });
        return bolha;
    };

    const mostrarPergunta = (texto) => {
        const bolha = mensagem('eu');
        bolha.textContent = texto;
    };

    const sugerir = (lista_) => {
        chips.replaceChildren();
        (lista_ || []).slice(0, 6).forEach((s, i) => {
            const c = document.createElement('button');
            c.type = 'button';
            c.className = 'nz-chip';
            c.textContent = s;
            if (!calmo) c.style.animationDelay = (i * 0.05) + 's';
            c.addEventListener('click', () => perguntar(s));
            chips.append(c);
        });
    };

    const boasVindas = () => {
        const r = { blocos: [
            { tipo: 'texto', texto: 'Oi, ' + nome + '! Eu sou o **Neozin** ⚡, o assistente da NeoCable.' },
            { tipo: 'texto', texto: 'Pergunte do seu jeito sobre vendas, faturamento, clientes, cabos, descontos, preços ou como usar o sistema. Respondo com os números exatos do sistema.' },
        ] };
        mostrarResposta(r, true);
        historico.push({ quem: 'ele', r });
        salvar();
        sugerir(sugestoesIniciais);
    };

    const restaurar = () => {
        lista.replaceChildren();
        historico.forEach((h) => (h.quem === 'eu' ? mostrarPergunta(h.texto) : mostrarResposta(h.r, false)));
        const ultima = [...historico].reverse().find((h) => h.quem === 'ele');
        sugerir(ultima && ultima.r.sugestoes && ultima.r.sugestoes.length ? ultima.r.sugestoes : sugestoesIniciais);
        rolar();
    };

    const enviar = async (dados) => {
        const corpo = new FormData();
        corpo.append('_csrf_token', csrf());
        Object.entries(dados).forEach(([k, v]) => corpo.append(k, v));
        const resp = await fetch(raiz.dataset.url, { method: 'POST', body: corpo, credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!resp.ok) throw new Error('http ' + resp.status);
        return resp.json();
    };

    const perguntar = async (texto) => {
        texto = String(texto || '').trim();
        if (!texto || ocupado) return;
        ocupado = true;
        ultimaPergunta = texto;
        entrada.value = '';
        mostrarPergunta(texto);
        historico.push({ quem: 'eu', texto });
        chips.replaceChildren();

        const pensando = mensagem('ele');
        pensando.innerHTML = '<span class="nz-digitando" aria-label="Neozin está pensando"><i></i><i></i><i></i></span>';
        pensando.closest('.nz-msg').querySelector('.neozin-robo').classList.add('pensando');
        roboBotao.classList.add('pensando');
        rolar();

        const inicio = performance.now();
        let r;
        try {
            r = await enviar({ pergunta: texto });
        } catch (e) {
            r = { blocos: [{ tipo: 'texto', texto: 'Ops, não consegui responder agora. Verifique a conexão e tente de novo.' }], sugestoes: [] };
        }
        const espera = Math.max(0, (calmo ? 0 : 550) - (performance.now() - inicio));
        await new Promise((ok) => setTimeout(ok, espera));

        pensando.closest('.nz-msg').remove();
        roboBotao.classList.remove('pensando');
        const bolha = mostrarResposta(r, true);
        historico.push({ quem: 'ele', r });
        salvar();
        sugerir(r.sugestoes);
        estado('feliz', 700);
        ocupado = false;
        // leva o inicio da resposta para a vista
        lista.scrollTop += bolha.closest('.nz-msg').getBoundingClientRect().top - lista.getBoundingClientRect().top - 12;
        if (r.acao === 'tutorial') setTimeout(() => { fechar(); tutorial.iniciar(); }, calmo ? 0 : 700);
    };

    const abrir = () => {
        painel.hidden = false;
        raiz.classList.add('aberto');
        botao.setAttribute('aria-expanded', 'true');
        const dica = raiz.querySelector('[data-neozin-dica]');
        if (dica) dica.hidden = true;
        if (!lista.childElementCount) {
            if (historico.length) restaurar(); else boasVindas();
        }
        rolar();
        setTimeout(() => entrada.focus(), 50);
    };

    const fechar = () => {
        painel.hidden = true;
        raiz.classList.remove('aberto');
        botao.setAttribute('aria-expanded', 'false');
    };

    botao.addEventListener('click', () => (painel.hidden ? abrir() : fechar()));
    raiz.querySelector('[data-neozin-fechar]').addEventListener('click', () => { fechar(); botao.focus(); });
    raiz.querySelector('[data-neozin-limpar]').addEventListener('click', () => {
        historico = [];
        salvar();
        lista.replaceChildren();
        enviar({ reiniciar: '1' }).catch(() => {});
        boasVindas();
        entrada.focus();
    });
    raiz.querySelector('[data-neozin-tutorial]').addEventListener('click', () => { fechar(); tutorial.iniciar(); });
    form.addEventListener('submit', (e) => { e.preventDefault(); perguntar(entrada.value); });
    entrada.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowUp' && !entrada.value && ultimaPergunta) { entrada.value = ultimaPergunta; e.preventDefault(); }
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !painel.hidden && !document.querySelector('.tour-balao')) fechar();
    });

    // dica "Oi! Pergunte pra mim" uma vez por sessao
    if (!sessionStorage.getItem('neozin-dica') && !document.querySelector('[data-tutorial-auto]')) {
        const dica = raiz.querySelector('[data-neozin-dica]');
        setTimeout(() => {
            if (!painel.hidden) return;
            dica.hidden = false;
            estado('acenar', 2400);
            sessionStorage.setItem('neozin-dica', '1');
            setTimeout(() => { dica.hidden = true; }, 6000);
        }, 1800);
    }

    // -----------------------------------------------------------------------
    // Tutorial: foco luminoso no elemento + balao do Neozin explicando
    // -----------------------------------------------------------------------
    const PASSOS = [
        { centro: true, titulo: 'Oi, ' + nome + '! Eu sou o Neozin ⚡', texto: 'Sou o assistente da **NeoCable Intelligence**. Vou te mostrar o sistema em poucos passos. Pode pular quando quiser e me chamar de novo depois.' },
        { alvo: '.lateral', titulo: 'Menu', texto: 'Aqui ficam todas as telas que você pode abrir, separadas por módulo. O botão no topo do menu recolhe a barra para ganhar espaço.' },
        { alvo: '.lateral a[href$="/comercial/dashboard"]', titulo: 'Dashboard gerencial', texto: 'Vendas e faturamento, evolução mês a mês, comparação com o ano anterior, mapa por estado e rankings. Tudo calculado dos dados reais importados.' },
        { alvo: '.lateral a[href$="/comercial/vendas"]', titulo: 'Análise de vendas e de faturamento', texto: 'Filtre por período, cliente, grupo econômico, estado, produto e vendedor. No faturamento você vê também quanto dos pedidos já virou nota.' },
        { alvo: '.lateral a[href$="/comercial/precos"]', titulo: 'Análise de preços', texto: 'Compara o preço vendido com a **tabela vigente no mês do pedido**, com o ICMS do item e o frete do cliente. Mostra descontos e acréscimos.' },
        { alvo: '.lateral a[href$="/comercial/propostas"]', titulo: 'Propostas', texto: 'Monte propostas com a tabela vigente: ICMS, desconto, frete e preço target. No fim, gere o PDF para o cliente.' },
        { alvo: '.lateral a[href$="/comercial/inteligencia"]', titulo: 'Inteligência Comercial', texto: 'Resumos prontos: o que caiu, o que cresceu e alertas, comparando períodos equivalentes.' },
        { alvo: '.lateral a[href$="/comercial/apresentacao"]', titulo: 'Gerar apresentação', texto: 'Escolha o período e os assuntos e baixe um **PowerPoint** pronto para a diretoria, com gráficos editáveis e os números exatos.' },
        { alvo: '.lateral a[href$="/comercial/importacao"]', titulo: 'Importação de dados', texto: 'Suba os relatórios do UNO (vendas e notas), a tabela de preços e o cadastro de produtos. Sempre com **prévia** antes de gravar; repetidos são ignorados.' },
        { alvo: '.lateral a[href$="/comercial/pendencias"]', titulo: 'Central de pendências', texto: 'Tudo que precisa da sua atenção depois das importações: cliente fora do cadastro, ICMS não identificado, tabela do mês ausente…' },
        { alvo: '.topo-preco', titulo: 'Pesquisa de preço', texto: 'Digite o código (ou aperte a tecla **/**) e veja na hora os preços da tabela vigente em todas as colunas de ICMS.' },
        { alvo: '.faixa-mercado', titulo: 'Dólar e notícias', texto: 'Dólar comercial (compra e venda) e notícias de metais, setor elétrico e cabos, atualizando sozinhos.' },
        { alvo: '.inicio-pulso', titulo: 'Pulso do mês', texto: 'Vendas, faturamento e metros de cabo do mês num relance. Clique em um cartão para abrir a análise.' },
        { alvo: '.inicio-acoes', titulo: 'Atalhos', texto: 'Os caminhos mais usados ficam aqui na tela inicial.' },
        { alvo: '.topo .acoes', titulo: 'Seu jeito', texto: 'Instale o sistema como **app**, use a tela cheia e troque entre o tema claro e o escuro.' },
        { alvo: '[data-neozin-abrir]', titulo: 'E eu fico aqui!', texto: 'Me pergunte do seu jeito: **“maior cliente do mês”**, **“cabo mais vendido no ano”**, **“maior desconto”**, **“quanto faturamos em novembro”**… Respondo com os números exatos do sistema.' },
        { centro: true, titulo: 'Pronto! 🎉', texto: 'Agora é com você. Para rever este tutorial, é só me pedir “tutorial” ou clicar na lâmpada do meu painel.' },
    ];

    const tutorial = (() => {
        let passos = [];
        let i = 0;
        let veu;
        let foco;
        let balao;

        const visivel = (el) => {
            if (!el) return false;
            const r = el.getBoundingClientRect();
            const st = getComputedStyle(el);
            return r.width > 0 && r.height > 0 && st.visibility !== 'hidden' && r.right > 0 && r.left < innerWidth;
        };

        const montar = () => {
            veu = document.createElement('div');
            veu.className = 'tour-veu';
            foco = document.createElement('div');
            foco.className = 'tour-foco';
            balao = document.createElement('section');
            balao.className = 'tour-balao';
            balao.setAttribute('role', 'dialog');
            balao.setAttribute('aria-modal', 'true');
            balao.setAttribute('aria-labelledby', 'tour-titulo');
            balao.innerHTML = '<span class="tour-seta" aria-hidden="true"></span><div class="tour-corpo"><div class="tour-cabeca"><span class="neozin-avatar"></span><div><small data-tour-passo></small><h3 id="tour-titulo" data-tour-titulo></h3></div></div><p class="tour-texto" data-tour-texto></p></div><div class="tour-progresso"><i data-tour-barra></i></div><div class="tour-botoes"><button type="button" class="tour-pular" data-tour-pular>Pular tutorial</button><button type="button" class="btn" data-tour-voltar>Voltar</button><button type="button" class="btn btn-primario" data-tour-proximo>Próximo</button></div>';
            balao.querySelector('.neozin-avatar').append(robo('nz-pequeno acenar'));
            document.body.append(veu, foco, balao);
            balao.querySelector('[data-tour-pular]').addEventListener('click', () => terminar());
            balao.querySelector('[data-tour-voltar]').addEventListener('click', () => ir(i - 1));
            balao.querySelector('[data-tour-proximo]').addEventListener('click', () => (i >= passos.length - 1 ? terminar() : ir(i + 1)));
            veu.addEventListener('click', () => balao.querySelector('[data-tour-proximo]').focus());
            document.addEventListener('keydown', teclas);
            addEventListener('resize', posicionar);
            addEventListener('scroll', posicionar, true);
        };

        const teclas = (e) => {
            if (!balao) return;
            if (e.key === 'Escape') { e.preventDefault(); terminar(); }
            if (e.key === 'ArrowRight') { e.preventDefault(); if (i < passos.length - 1) ir(i + 1); }
            if (e.key === 'ArrowLeft') { e.preventDefault(); if (i > 0) ir(i - 1); }
        };

        const posicionar = () => {
            if (!balao) return;
            const p = passos[i];
            const el = p.centro ? null : document.querySelector(p.alvo);
            const bw = balao.offsetWidth;
            const bh = balao.offsetHeight;
            const seta = balao.querySelector('.tour-seta');
            if (!el) {
                foco.classList.add('centro');
                veu.classList.add('escuro');
                balao.dataset.lado = 'centro';
                balao.style.left = Math.round((innerWidth - bw) / 2) + 'px';
                balao.style.top = Math.round((innerHeight - bh) / 2) + 'px';
                return;
            }
            veu.classList.remove('escuro');
            foco.classList.remove('centro');
            const r = el.getBoundingClientRect();
            const folga = 6;
            const alto = Math.min(r.height, innerHeight - 16);
            foco.style.left = (r.left - folga) + 'px';
            foco.style.top = (Math.max(8, r.top) - folga) + 'px';
            foco.style.width = (r.width + folga * 2) + 'px';
            foco.style.height = (alto + folga * 2) + 'px';

            const margem = 18;
            let lado;
            let x;
            let y;
            if (r.width < innerWidth * 0.4 && r.left < innerWidth * 0.3 && r.right + margem + bw < innerWidth - 8) {
                lado = 'direita';
                x = r.right + margem;
                y = Math.min(Math.max(8, r.top + Math.min(alto, 260) / 2 - bh / 2), innerHeight - bh - 8);
            } else if (r.bottom + margem + bh < innerHeight - 8) {
                lado = 'baixo';
                y = r.bottom + margem;
                x = Math.min(Math.max(8, r.left + r.width / 2 - bw / 2), innerWidth - bw - 8);
            } else if (r.top - margem - bh > 8) {
                lado = 'cima';
                y = r.top - margem - bh;
                x = Math.min(Math.max(8, r.left + r.width / 2 - bw / 2), innerWidth - bw - 8);
            } else if (r.left - margem - bw > 8) {
                lado = 'esquerda';
                x = r.left - margem - bw;
                y = Math.min(Math.max(8, r.top + r.height / 2 - bh / 2), innerHeight - bh - 8);
            } else {
                lado = 'centro';
                x = (innerWidth - bw) / 2;
                y = innerHeight - bh - 12;
            }
            balao.dataset.lado = lado;
            balao.style.left = Math.round(x) + 'px';
            balao.style.top = Math.round(y) + 'px';
            seta.style.left = seta.style.top = '';
            if (lado === 'baixo' || lado === 'cima') seta.style.left = Math.min(Math.max(16, r.left + r.width / 2 - x - 8), bw - 32) + 'px';
            if (lado === 'direita' || lado === 'esquerda') seta.style.top = Math.min(Math.max(16, r.top + Math.min(alto, 260) / 2 - y - 8), bh - 32) + 'px';
        };

        const ir = (n) => {
            if (n < 0 || n >= passos.length) return;
            i = n;
            const p = passos[i];
            const el = p.centro ? null : document.querySelector(p.alvo);
            if (el) {
                const r = el.getBoundingClientRect();
                if (r.top < 0 || r.bottom > innerHeight) el.scrollIntoView({ block: 'center', behavior: calmo ? 'auto' : 'smooth' });
            }
            balao.classList.remove('trocando');
            void balao.offsetWidth;
            balao.classList.add('trocando');
            balao.querySelector('[data-tour-passo]').textContent = 'Passo ' + (i + 1) + ' de ' + passos.length;
            balao.querySelector('[data-tour-titulo]').textContent = p.titulo;
            const texto = balao.querySelector('[data-tour-texto]');
            texto.replaceChildren();
            comNegrito(texto, p.texto);
            balao.querySelector('[data-tour-barra]').style.width = ((i + 1) / passos.length * 100) + '%';
            balao.querySelector('[data-tour-voltar]').hidden = i === 0;
            balao.querySelector('[data-tour-pular]').hidden = i === passos.length - 1;
            balao.querySelector('[data-tour-proximo]').textContent = i === 0 ? 'Começar' : (i === passos.length - 1 ? 'Concluir' : 'Próximo');
            const av = balao.querySelector('.neozin-robo');
            av.classList.remove('acenar');
            void av.getBoundingClientRect();
            av.classList.add('acenar');
            posicionar();
            setTimeout(posicionar, calmo ? 0 : 380);
            balao.querySelector('[data-tour-proximo]').focus({ preventScroll: true });
        };

        const terminar = () => {
            if (!balao) return;
            document.removeEventListener('keydown', teclas);
            removeEventListener('resize', posicionar);
            removeEventListener('scroll', posicionar, true);
            veu.remove();
            foco.remove();
            balao.remove();
            veu = foco = balao = null;
            enviarVisto();
            estado('acenar', 2200);
        };

        const enviarVisto = () => {
            const corpo = new FormData();
            corpo.append('_csrf_token', csrf());
            fetch(raiz.dataset.url + '/tutorial-visto', { method: 'POST', body: corpo, credentials: 'same-origin' }).catch(() => {});
        };

        return {
            iniciar() {
                if (balao) return;
                fechar();
                passos = PASSOS.filter((p) => p.centro || visivel(document.querySelector(p.alvo)));
                montar();
                ir(0);
            },
        };
    })();

    const auto = document.querySelector('[data-tutorial-auto]');
    if (auto) setTimeout(() => tutorial.iniciar(), (calmo ? 200 : 900) + (document.querySelector('.conexao-entrada') ? (calmo ? 1100 : 2500) : 0));
})();

// ---------------------------------------------------------------------------
// Gerar apresentacao: periodos prontos, marcar assuntos e previa da capa
// ---------------------------------------------------------------------------
(() => {
    const form = document.querySelector('[data-apresentacao]');
    if (!form) return;

    const de = form.querySelector('#de');
    const ate = form.querySelector('#ate');
    const presets = [...form.querySelectorAll('[data-periodo]')];
    const caixas = [...form.querySelectorAll('input[name="secoes[]"]')];
    const meses = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    const br = (d) => d.split('-').reverse().join('/');

    const periodoTexto = () => {
        if (!de.value || !ate.value) return '';
        const [a1, m1, d1] = de.value.split('-').map(Number);
        const [a2, m2, d2] = ate.value.split('-').map(Number);
        const fimMes = new Date(a2, m2, 0).getDate() === d2;
        if (d1 === 1 && fimMes && a1 === a2) {
            if (m1 === 1 && m2 === 12) return 'Ano de ' + a1;
            if (m1 === m2) return meses[m1 - 1][0].toUpperCase() + meses[m1 - 1].slice(1) + ' de ' + a1;
            if (m2 - m1 === 2 && m1 % 3 === 1) return (m2 / 3) + 'º trimestre de ' + a1;
            return meses[m1 - 1][0].toUpperCase() + meses[m1 - 1].slice(1) + ' a ' + meses[m2 - 1] + ' de ' + a1;
        }
        return br(de.value) + ' a ' + br(ate.value);
    };

    const atualizar = () => {
        presets.forEach((b) => b.classList.toggle('ativo', b.dataset.periodo === de.value + '|' + ate.value));
        const n = caixas.filter((c) => c.checked).length;
        form.querySelector('[data-previa-assuntos]').textContent = n;
        form.querySelector('[data-previa-slides]').textContent = n + 3;
        form.querySelector('[data-previa-periodo]').textContent = periodoTexto();
        form.querySelector('[data-previa-titulo]').textContent = form.querySelector('#titulo').value || 'Resultados comerciais';
        const pub = form.querySelector('#publico').value.trim();
        form.querySelector('[data-previa-publico]').textContent = 'APRESENTAÇÃO · ' + (pub ? pub.toUpperCase() : 'EXECUTIVA');
        form.querySelector('[data-gerar]').disabled = n === 0;
    };

    presets.forEach((b) => b.addEventListener('click', () => {
        [de.value, ate.value] = b.dataset.periodo.split('|');
        atualizar();
    }));
    form.querySelectorAll('[data-marcar]').forEach((b) => b.addEventListener('click', () => {
        caixas.forEach((c) => { c.checked = b.dataset.marcar === 'todos'; });
        atualizar();
    }));
    form.addEventListener('input', atualizar);
    form.addEventListener('change', atualizar);
    form.addEventListener('submit', (e) => {
        if (de.value > ate.value) {
            e.preventDefault();
            ate.setCustomValidity('A data final precisa ser depois da inicial.');
            ate.reportValidity();
            setTimeout(() => ate.setCustomValidity(''), 2000);
            return;
        }
        const botao = form.querySelector('[data-gerar]');
        botao.setAttribute('aria-busy', 'true');
        botao.querySelector('span').textContent = 'Gerando a apresentação…';
        // o arquivo baixa sem sair da pagina: libera o botao depois de um tempo
        setTimeout(() => {
            botao.removeAttribute('aria-busy');
            botao.querySelector('span').textContent = 'Gerar apresentação';
        }, 6000);
    });
    atualizar();
})();

// ===== Equipe e metas: ajudantes de formulario ==================================
document.addEventListener('DOMContentLoaded', () => {
    // envia o formulario ao escolher (mes, pessoa, foto)
    document.querySelectorAll('[data-enviar-ao-mudar]').forEach((campo) => {
        campo.addEventListener('change', () => { if (campo.value !== '') (campo.form.requestSubmit ? campo.form.requestSubmit() : campo.form.submit()); });
    });

    // abrir/fechar blocos (nova tarefa, nova equipe)
    document.querySelectorAll('[data-abrir]').forEach((b) => b.addEventListener('click', () => {
        const alvo = document.querySelector(b.dataset.abrir);
        if (!alvo) return;
        alvo.hidden = false;
        alvo.scrollIntoView({ behavior: 'smooth', block: 'start' });
        alvo.querySelector('input:not([type=hidden]), textarea, select')?.focus({ preventScroll: true });
    }));
    document.querySelectorAll('[data-fechar]').forEach((b) => b.addEventListener('click', () => {
        const alvo = document.querySelector(b.dataset.fechar);
        if (alvo) alvo.hidden = true;
    }));

    // filtro de linhas/cartoes enquanto digita (sem acento, sem maiusculas)
    const normal = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    document.querySelectorAll('[data-filtrar-linhas]').forEach((campo) => {
        campo.addEventListener('input', () => {
            const termo = normal(campo.value.trim());
            document.querySelectorAll(campo.dataset.filtrarLinhas).forEach((el) => { el.hidden = termo !== '' && !normal(el.textContent).includes(termo); });
        });
    });

    // total das metas do mes, em centavos inteiros (BigInt: sem arredondamento)
    const totalMeta = document.querySelector('[data-meta-total]');
    if (totalMeta) {
        const centavos = (txt) => {
            let t = txt.trim().replace(/\s|R\$/g, '');
            if (t === '') return 0n;
            if (t.includes(',')) t = t.replace(/\./g, '').replace(',', '.');
            if (!/^\d+(\.\d{1,2})?$/.test(t)) return null;
            const [i, f = ''] = t.split('.');
            return BigInt(i) * 100n + BigInt((f + '00').slice(0, 2));
        };
        const fmt = (c) => {
            const i = (c / 100n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            return 'R$ ' + i + ',' + (c % 100n).toString().padStart(2, '0');
        };
        const somar = () => {
            let soma = 0n; let n = 0; let invalido = false;
            document.querySelectorAll('[data-meta-valor]').forEach((inp) => {
                const c = centavos(inp.value);
                inp.classList.toggle('invalido', c === null);
                if (c === null) invalido = true; else if (inp.value.trim() !== '') { soma += c; n++; }
            });
            totalMeta.textContent = invalido ? 'confira os valores marcados' : fmt(soma) + ' · ' + n + ' com meta';
        };
        document.querySelectorAll('[data-meta-valor]').forEach((inp) => inp.addEventListener('input', somar));
        somar();
    }

    // nomes dos arquivos escolhidos (comentario da tarefa)
    document.querySelectorAll('[data-mostrar-arquivos]').forEach((inp) => {
        const alvo = inp.closest('form')?.querySelector('[data-arquivos-escolhidos]');
        inp.addEventListener('change', () => { if (alvo) alvo.textContent = [...inp.files].map((f) => f.name).join(', '); });
    });

    // nova equipe: marcar todos de um setor
    document.querySelectorAll('[data-marcar-setor]').forEach((b) => b.addEventListener('click', () => {
        const caixas = [...document.querySelectorAll('.pessoa-check')].filter((l) => l.dataset.setor === b.dataset.marcarSetor).map((l) => l.querySelector('input'));
        const marcar = caixas.some((c) => !c.checked);
        caixas.forEach((c) => { c.checked = marcar; });
        b.classList.toggle('ativo', marcar);
    }));
});

// ===== Pulso: contadores do menu, lembretes na hora e tarefas recebidas ========
document.addEventListener('DOMContentLoaded', () => {
    const avisos = document.querySelector('[data-avisos]');
    if (!avisos) return;
    const base = avisos.dataset.base || '';
    const tituloOriginal = document.title;

    const aviso = (tipo, titulo, texto, link, fixo) => {
        const el = document.createElement('div');
        el.className = 'aviso aviso-' + tipo;
        el.setAttribute('role', 'status');
        const ic = document.createElement('span'); ic.className = 'aviso-ic'; ic.textContent = { lembrete: '⏰', tarefa: '📋', mkt: '👀', pedido: '🎨' }[tipo] || '💬';
        const corpo = document.createElement('div');
        const h = document.createElement('strong'); h.textContent = titulo;
        const p = document.createElement('p'); p.textContent = texto;
        corpo.append(h, p);
        if (link) { const a = document.createElement('a'); a.href = link; a.textContent = 'Abrir'; corpo.append(a); }
        const x = document.createElement('button'); x.type = 'button'; x.className = 'aviso-fechar'; x.setAttribute('aria-label', 'Fechar'); x.textContent = '×';
        x.addEventListener('click', () => el.remove());
        el.append(ic, corpo, x);
        avisos.append(el);
        if (!fixo) setTimeout(() => el.classList.add('saindo'), 12000);
        setTimeout(() => { if (!fixo) el.remove(); }, 12600);
        // aviso do sistema operacional, se o usuario ja permitiu
        if (document.hidden && 'Notification' in window && Notification.permission === 'granted') {
            try { new Notification(titulo, { body: texto, icon: base + '/assets/img/app/icone-192.png' }); } catch (e) { /* sem suporte */ }
        }
    };

    const badge = (chave, n) => {
        document.querySelectorAll('[data-badge="' + chave + '"]').forEach((b) => { b.hidden = n <= 0; b.textContent = n > 99 ? '99+' : String(n); });
    };

    let ultimoChat = null;
    const pulsar = async () => {
        try {
            const r = await fetch(avisos.dataset.pulso, { headers: { Accept: 'application/json', 'X-Neo-Pulso': '1' }, credentials: 'same-origin' });
            if (!r.ok) return;
            const d = await r.json();
            badge('chat', d.chat); badge('tarefas', d.tarefas);
            document.title = (d.chat > 0 ? '(' + d.chat + ') ' : '') + tituloOriginal;
            const naConversa = !!document.querySelector('[data-chat]');
            if (ultimoChat !== null && d.chat > ultimoChat && !naConversa) aviso('chat', 'Mensagem nova', 'Você tem ' + d.chat + ' mensagem(ns) não lida(s) no bate-papo.', base + '/equipe/chat');
            ultimoChat = d.chat;
            (d.lembretes || []).forEach((l) => aviso('lembrete', 'Lembrete · ' + l.hora, l.titulo + (l.notas ? ' — ' + l.notas : ''), l.tarefa_id ? base + '/equipe/tarefas/' + l.tarefa_id : base + '/equipe/calendario', true));
            (d.mencoes || []).forEach((m) => { if (naConversa && Number(document.querySelector('[data-chat]').dataset.atual) === m.conversa) return; aviso('chat', (m.de ? m.de.split(' ')[0] : 'Alguém') + ' mencionou você', 'Você foi citado ' + m.onde + '.', base + '/equipe/chat?c=' + m.conversa, true); });
            if ('vitrine' in d) badge('vitrine', d.vitrine);
            if ('mkt_pedidos' in d) badge('mkt_pedidos', d.mkt_pedidos);
            (d.mkt_aberturas || []).forEach((x) => aviso('mkt', x.para + ' abriu o material', '“' + x.titulo + '”' + (x.vezes > 1 ? ' · ' + x.vezes + 'ª vez' : ' · agora há pouco'), base + '/comercial/vitrine/envios', true));
            (d.mkt_pedidos_meus || []).forEach((x) => aviso('pedido', 'Marketing: ' + x.situacao, x.titulo, x.material_id ? base + '/comercial/vitrine/' + x.material_id : base + '/comercial/vitrine/pedidos', true));
            (d.novas_tarefas || []).forEach((t) => aviso('tarefa', 'Nova tarefa' + (t.de ? ' de ' + t.de.split(' ')[0] : ''), t.titulo, base + '/equipe/tarefas/' + t.id, true));
            (d.prazos || []).forEach((t) => aviso('lembrete', t.atrasada ? 'Prazo vencido · ' + t.prazo : 'Prazo vencendo · ' + t.prazo, t.titulo, base + '/equipe/tarefas/' + t.id, true));
            if (Array.isArray(d.avisos)) { badge('avisos', d.avisos.length); window.neoAlertas?.receber(d.avisos); }
        } catch (e) { /* sem rede: tenta no proximo */ }
    };
    pulsar();
    setInterval(() => { if (!document.hidden) pulsar(); }, 20000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) pulsar(); });
});

// ===== Bate-papo =================================================================
// Mensagens montadas com textContent (nada de HTML vindo do servidor). @mencoes e
// #referencias chegam ja resolvidas com as permissoes de quem esta lendo.
document.addEventListener('DOMContentLoaded', () => {
    const chat = document.querySelector('[data-chat]');
    if (!chat) return;
    const base = chat.dataset.base || '';
    const atual = Number(chat.dataset.atual || 0);
    const direta = chat.dataset.tipo === 'direta';
    const caixa = chat.querySelector('[data-chat-mensagens]');
    const form = chat.querySelector('[data-chat-form]');
    const lista = chat.querySelector('[data-chat-conversas]');
    if (!caixa || !atual || !form) return;
    const pessoas = JSON.parse(chat.dataset.pessoas || '[]');
    const emojis = JSON.parse(chat.dataset.emojis || '[]');
    const csrf = () => (form.querySelector('[name="_csrf_token"]') || {}).value || '';
    const el = (tag, cls, txt) => { const e = document.createElement(tag); if (cls) e.className = cls; if (txt !== undefined) e.textContent = txt; return e; };
    const json = { Accept: 'application/json' };
    const post = (url, dados) => { const f = new FormData(); f.append('_csrf_token', csrf()); Object.entries(dados || {}).forEach(([k, v]) => f.append(k, v)); return fetch(url, { method: 'POST', body: f, headers: json, credentials: 'same-origin' }); };
    let ultimo = 0; let primeiro = 0; let ultimoDia = ''; let ultimoAutor = ''; let lidoOutro = 0;
    const hoje = new Date().toISOString().slice(0, 10);
    const diaTexto = (d) => d === hoje ? 'Hoje' : d.split('-').reverse().join('/');
    const perto = () => caixa.scrollHeight - caixa.scrollTop - caixa.clientHeight < 140;
    const ICONES = { cliente: '🏢', proposta: '📄', tarefa: '📋', produto: '🔌', grupo: '🕸️', material: '📘' };

    const avatar = (m) => {
        const s = el('span', 'avatar avatar-sm' + (m.foto ? ' com-foto' : ''));
        if (m.foto) { const i = el('img'); i.src = m.foto; i.alt = ''; s.append(i); } else s.textContent = m.iniciais;
        return s;
    };
    // texto com links http(s) clicaveis
    const textoComLinks = (alvo, t) => {
        const re = /https?:\/\/[^\s<>"']+/g; let pos = 0; let m;
        while ((m = re.exec(t))) {
            if (m.index > pos) alvo.append(document.createTextNode(t.slice(pos, m.index)));
            const a = el('a', null, m[0]); a.href = m[0]; a.target = '_blank'; a.rel = 'noopener noreferrer'; alvo.append(a);
            pos = m.index + m[0].length;
        }
        if (pos < t.length) alvo.append(document.createTextNode(t.slice(pos)));
    };
    const montarPartes = (p, partes) => {
        const cartoes = [];
        partes.forEach((x) => {
            if (x.t === 'texto') textoComLinks(p, x.v);
            else if (x.t === 'mencao') p.append(el('span', 'chat-mencao' + (x.eu ? ' eu' : ''), '@' + x.nome));
            else if (x.t === 'ref') {
                const chipTxt = (ICONES[x.tipo] || '#') + ' ' + x.titulo;
                if (x.bloqueado) { p.append(el('span', 'chat-ref-chip bloqueado', chipTxt)); return; }
                const a = el('a', 'chat-ref-chip', chipTxt); a.href = x.url; p.append(a);
                const c = el('a', 'chat-cartao cartao-' + x.tipo); c.href = x.url;
                c.append(el('span', 'chat-cartao-ic', ICONES[x.tipo] || '#'));
                const d = el('span', 'chat-cartao-txt'); d.append(el('small', null, ({ cliente: 'Cliente', proposta: 'Proposta', tarefa: 'Tarefa', produto: 'Produto', grupo: 'Grupo econômico', material: 'Material de marketing' })[x.tipo] || ''), el('strong', null, x.titulo));
                if (x.sub) d.append(el('span', null, x.sub));
                c.append(d, el('span', 'chat-cartao-seta', '→'));
                cartoes.push(c);
            }
        });
        return cartoes;
    };

    const acoes = (m, bolha) => {
        const bar = el('div', 'chat-acoes');
        emojis.slice(0, 6).forEach((e) => {
            const b = el('button', 'chat-acao-emoji', e); b.type = 'button'; b.title = 'Reagir ' + e;
            b.addEventListener('click', () => reagir(m.id, e)); bar.append(b);
        });
        const tarefa = el('button', 'chat-acao', '📋'); tarefa.type = 'button'; tarefa.title = 'Transformar em tarefa';
        tarefa.addEventListener('click', () => {
            const txt = bolha.querySelector('p').textContent.trim();
            const u = new URL(base + '/equipe/tarefas', location.href);
            u.searchParams.set('nova', '1'); u.searchParams.set('titulo', txt.slice(0, 150));
            u.searchParams.set('descricao', txt + '\n\n— ' + m.nome + ', no bate-papo (' + diaTexto(m.dia) + ' ' + m.hora + ')');
            location.href = u.toString();
        });
        const copiar = el('button', 'chat-acao', '⧉'); copiar.type = 'button'; copiar.title = 'Copiar texto';
        copiar.addEventListener('click', () => navigator.clipboard?.writeText(bolha.querySelector('p').textContent));
        bar.append(tarefa, copiar);
        return bar;
    };

    const adicionar = (msgs, rolar) => {
        caixa.querySelector('.chat-carregando')?.remove();
        msgs.forEach((m) => {
            if (m.id <= ultimo) return;
            if (!primeiro) primeiro = m.id;
            if (m.dia !== ultimoDia) { caixa.append(el('div', 'chat-dia', diaTexto(m.dia))); ultimoDia = m.dia; ultimoAutor = ''; }
            const seguido = ultimoAutor === m.nome;
            const linha = el('div', 'chat-msg' + (m.meu ? ' minha' : '') + (seguido ? ' seguida' : '') + (m.partes.some((x) => x.t === 'mencao' && x.eu) ? ' me-citou' : ''));
            linha.dataset.id = m.id;
            if (!m.meu) linha.append(seguido ? el('span', 'avatar-vazio') : avatar(m));
            const col = el('div', 'chat-coluna');
            const bolha = el('div', 'chat-bolha');
            if (!m.meu && !seguido) bolha.append(el('strong', null, m.nome));
            const p = el('p');
            const cartoes = montarPartes(p, m.partes);
            bolha.append(p);
            cartoes.forEach((c) => bolha.append(c));
            const h = el('small', 'chat-hora', m.hora);
            if (m.meu && direta) h.append(el('span', 'chat-visto', ' ✓✓'));
            bolha.append(h);
            col.append(bolha, el('div', 'chat-reacoes'));
            linha.append(col, acoes(m, bolha));
            caixa.append(linha);
            ultimo = m.id; ultimoAutor = m.nome;
        });
        if (rolar) caixa.scrollTop = caixa.scrollHeight;
    };

    const pintarReacoes = (mapa) => {
        caixa.querySelectorAll('.chat-msg').forEach((linha) => {
            const alvo = linha.querySelector('.chat-reacoes');
            const itens = mapa[linha.dataset.id] || [];
            const chave = JSON.stringify(itens);
            if (alvo.dataset.chave === chave) return;
            alvo.dataset.chave = chave; alvo.textContent = '';
            itens.forEach((r) => {
                const b = el('button', 'chat-reacao' + (r.eu ? ' minha' : ''), r.e + ' ' + r.n); b.type = 'button'; b.title = r.nomes;
                b.addEventListener('click', () => reagir(Number(linha.dataset.id), r.e)); alvo.append(b);
            });
        });
    };
    const pintarVistos = () => {
        if (!direta) return;
        caixa.querySelectorAll('.chat-msg.minha').forEach((l) => l.classList.toggle('lida', Number(l.dataset.id) <= lidoOutro));
    };
    const digitandoBox = chat.querySelector('[data-chat-digitando]');
    const pintarDigitando = (nomes) => {
        if (!digitandoBox) return;
        digitandoBox.hidden = !nomes.length;
        digitandoBox.querySelector('[data-chat-digitando-texto]').textContent = nomes.length === 1 ? nomes[0] + ' está digitando…' : nomes.join(', ') + ' estão digitando…';
    };

    let buscando = false;
    const buscar = async (primeira) => {
        if (buscando) return; buscando = true;
        try {
            const rolar = primeira || perto();
            const r = await fetch(base + '/equipe/chat/' + atual + '/mensagens?depois=' + ultimo + '&desde=' + primeiro, { headers: { ...json, 'X-Neo-Pulso': '1' }, credentials: 'same-origin' });
            if (r.ok) {
                const d = await r.json();
                if (primeira && d.mensagens.length === 0) { const c = caixa.querySelector('.chat-carregando'); if (c) c.textContent = 'Nenhuma mensagem ainda. Diga olá! 👋'; }
                adicionar(d.mensagens, rolar);
                pintarReacoes(d.reacoes || {});
                lidoOutro = d.lido_outro || 0; pintarVistos();
                pintarDigitando(d.digitando || []);
            }
        } catch (e) { /* tenta de novo */ }
        buscando = false;
    };
    const reagir = async (id, emoji) => { await post(base + '/equipe/chat/' + atual + '/mensagens/' + id + '/reagir', { emoji }); buscar(false); };

    const atualizarLista = async () => {
        try {
            const r = await fetch(base + '/equipe/chat/conversas', { headers: { ...json, 'X-Neo-Pulso': '1' }, credentials: 'same-origin' });
            if (!r.ok || !lista) return;
            const d = await r.json();
            d.conversas.forEach((c) => {
                const a = lista.querySelector('[data-conversa="' + c.id + '"]');
                if (!a) return;
                let b = a.querySelector('.menu-badge');
                if (c.nao_lidas > 0 && c.id !== atual) { if (!b) { b = el('span', 'menu-badge'); a.append(b); } b.textContent = c.nao_lidas; } else b?.remove();
                const s = a.querySelector('.chat-resumo small');
                if (s && c.ultima) s.textContent = (c.ultima_de ? c.ultima_de.split(' ')[0] + ': ' : '') + c.ultima.replace(/@\{u:\d+\}/g, '@…').replace(/#\{(\w+):\d+\}/g, '#$1');
            });
        } catch (e) { /* ignora */ }
    };

    // resposta "so para voce" (comandos e Neozin)
    const efemera = (e) => {
        const box = el('div', 'chat-efemera');
        const topo = el('div', 'chat-efemera-topo');
        topo.append(el('span', null, e.tipo === 'neozin' ? '⚡ Neozin · só você vê' : 'Só você vê isto'));
        const x = el('button', 'aviso-fechar', '×'); x.type = 'button'; x.addEventListener('click', () => box.remove()); topo.append(x);
        box.append(topo);
        const negrito = (alvo, t) => t.split(/(\*\*[^*]+\*\*)/).forEach((pedaco) => alvo.append(pedaco.startsWith('**') ? el('strong', null, pedaco.slice(2, -2)) : document.createTextNode(pedaco)));
        if (e.tipo === 'neozin') {
            box.append(el('p', 'chat-efemera-pergunta', '“' + e.pergunta + '”'));
            (e.blocos || []).forEach((b) => {
                if (b.tipo === 'texto' || b.tipo === 'aviso') { const p = el('p', b.tipo === 'aviso' ? 'chat-efemera-aviso' : null); negrito(p, b.texto || ''); box.append(p); }
                else if (b.tipo === 'numeros') { const g = el('div', 'chat-efemera-numeros'); (b.itens || []).forEach((n) => { const c = el('div'); c.append(el('small', null, n.rotulo), el('strong', null, n.valor)); if (n.extra) c.append(el('span', null, n.extra)); if (n.variacao) c.append(el('span', 'var', n.variacao)); g.append(c); }); box.append(g); }
                else if (b.tipo === 'tabela') { const w = el('div', 'nz-tabela-caixa'); const t = el('table', 'nz-tabela'); const th = el('tr'); (b.colunas || []).forEach((c) => th.append(el('th', null, c))); const thead = el('thead'); thead.append(th); t.append(thead); const tb = el('tbody'); (b.linhas || []).forEach((l) => { const tr = el('tr'); l.forEach((c) => tr.append(el('td', null, c))); tb.append(tr); }); t.append(tb); w.append(t); box.append(w); }
                else if (b.tipo === 'link') { const a = el('a', 'nz-link', b.rotulo + ' →'); a.href = /^https?:/.test(b.url) ? b.url : base + b.url; if (b.externo) { a.target = '_blank'; a.rel = 'noopener'; } box.append(a); }
            });
        } else box.append(...(e.texto || '').split('\n').map((l) => el('p', null, l)));
        caixa.append(box);
        caixa.scrollTop = caixa.scrollHeight;
    };

    buscar(true);
    setInterval(() => buscar(false), document.hidden ? 8000 : 3000);
    setInterval(() => { if (!document.hidden) atualizarLista(); }, 10000);

    // ---- campo de mensagem: @pessoas, #referencias, /comandos, emojis ----
    const campo = form.querySelector('textarea');
    const sug = form.querySelector('[data-chat-sugestoes]');
    const tokens = new Map(); // rotulo visivel -> codigo
    const ajustar = () => { campo.style.height = 'auto'; campo.style.height = Math.min(campo.scrollHeight, 160) + 'px'; };
    const normal = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const COMANDOS = [
        { rotulo: '/neozin', sub: 'Pergunte ao Neozin (resposta só para você)', inserir: '/neozin ' },
        { rotulo: '/lembrar', sub: 'Lembrete no seu calendário: /lembrar amanhã 9h revisar proposta', inserir: '/lembrar ' },
        { rotulo: '/tarefa', sub: 'Cria tarefa: /tarefa @pessoa título até 23/12 17h', inserir: '/tarefa ' },
        { rotulo: '/ajuda', sub: 'Mostra tudo o que o bate-papo faz', inserir: '/ajuda' },
    ];
    let itens = []; let sel = 0; let gatilho = null; let timerRef = null;

    const fecharSug = () => { sug.hidden = true; itens = []; gatilho = null; };
    const mostrar = (lista2) => {
        itens = lista2; sel = 0; sug.textContent = '';
        if (!itens.length) { fecharSug(); return; }
        itens.forEach((it, i) => {
            const b = el('button', 'chat-sug' + (i === 0 ? ' ativa' : '')); b.type = 'button'; b.setAttribute('role', 'option');
            const ic = it.pessoa ? avatar(it.pessoa) : el('span', 'chat-sug-ic', it.ic || '#');
            const t = el('span', 'chat-sug-txt'); t.append(el('strong', null, it.rotulo)); if (it.sub) t.append(el('small', null, it.sub));
            b.append(ic, t);
            b.addEventListener('mousedown', (e) => { e.preventDefault(); escolher(i); });
            sug.append(b);
        });
        sug.hidden = false;
    };
    const marcar = () => sug.querySelectorAll('.chat-sug').forEach((b, i) => b.classList.toggle('ativa', i === sel));
    const escolher = (i) => {
        const it = itens[i]; if (!it || !gatilho) return;
        const antes = campo.value.slice(0, gatilho.inicio); const depois = campo.value.slice(campo.selectionStart);
        const inserir = it.inserir;
        if (it.token) tokens.set(inserir.trim(), it.token);
        campo.value = antes + inserir + (inserir.endsWith(' ') ? '' : ' ') + depois.replace(/^\s+/, '');
        const pos = (antes + inserir).length + (inserir.endsWith(' ') ? 0 : 1);
        campo.setSelectionRange(pos, pos); campo.focus(); fecharSug(); ajustar();
    };
    const analisar = () => {
        const ate = campo.value.slice(0, campo.selectionStart);
        let m = ate.match(/(^|\s)@([\p{L}\d.]{0,30})$/u);
        if (m) {
            gatilho = { tipo: '@', inicio: ate.length - m[2].length - 1 };
            const q = normal(m[2]);
            mostrar(pessoas.filter((p) => normal(p.nome).includes(q) || normal(p.setor).includes(q)).slice(0, 7)
                .map((p) => ({ pessoa: p, rotulo: p.nome, sub: p.setor, inserir: '@' + p.nome + ' ', token: '@{u:' + p.id + '}' })));
            return;
        }
        m = ate.match(/(^|\s)#([^\s#@]{1,40}(?: [^\s#@]{1,40}){0,2})$/u);
        if (m) {
            gatilho = { tipo: '#', inicio: ate.length - m[2].length - 1 };
            clearTimeout(timerRef);
            const q = m[2];
            timerRef = setTimeout(async () => {
                try {
                    const r = await fetch(base + '/equipe/chat/referencias?q=' + encodeURIComponent(q), { headers: json, credentials: 'same-origin' });
                    const d = await r.json();
                    if (gatilho && gatilho.tipo === '#') mostrar((d.itens || []).map((x) => ({ ic: ICONES[x.tipo], rotulo: x.rotulo, sub: x.tipo_rotulo + (x.sub ? ' · ' + x.sub : ''), inserir: '#' + x.rotulo + ' ', token: x.token })));
                } catch (e) { fecharSug(); }
            }, 220);
            return;
        }
        m = ate.match(/^\/(\w*)$/);
        if (m) {
            gatilho = { tipo: '/', inicio: 0 };
            mostrar(COMANDOS.filter((c) => c.rotulo.startsWith('/' + m[1])).map((c) => ({ ic: '⚡', ...c })));
            return;
        }
        fecharSug();
    };
    campo.addEventListener('input', () => { ajustar(); analisar(); avisarDigitando(); });
    campo.addEventListener('click', analisar);
    campo.addEventListener('blur', () => setTimeout(fecharSug, 150));
    campo.addEventListener('keydown', (e) => {
        if (!sug.hidden && itens.length) {
            if (e.key === 'ArrowDown') { e.preventDefault(); sel = (sel + 1) % itens.length; marcar(); return; }
            if (e.key === 'ArrowUp') { e.preventDefault(); sel = (sel - 1 + itens.length) % itens.length; marcar(); return; }
            if (e.key === 'Enter' || e.key === 'Tab') { e.preventDefault(); escolher(sel); return; }
            if (e.key === 'Escape') { e.preventDefault(); fecharSug(); return; }
        }
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); form.requestSubmit(); }
    });

    let ultimoAviso = 0;
    const avisarDigitando = () => {
        const agora = Date.now();
        if (agora - ultimoAviso < 3000 || campo.value.trim() === '') return;
        ultimoAviso = agora;
        post(base + '/equipe/chat/' + atual + '/digitando').catch(() => {});
    };

    // emojis no campo
    const painelEmoji = form.querySelector('[data-chat-emojis]');
    const botaoEmoji = form.querySelector('[data-chat-emoji]');
    ['😀', '😂', '😉', '😍', '🤔', '😅', '👍', '👏', '🙏', '💪', '🎉', '🔥', '✅', '❌', '⚡', '🔌', '📦', '🚚', '💰', '📈', '📉', '⏰', '👀', '❤️'].forEach((e) => {
        const b = el('button', null, e); b.type = 'button';
        b.addEventListener('click', () => { const i = campo.selectionStart; campo.value = campo.value.slice(0, i) + e + campo.value.slice(campo.selectionEnd); campo.setSelectionRange(i + e.length, i + e.length); campo.focus(); painelEmoji.hidden = true; });
        painelEmoji?.append(b);
    });
    botaoEmoji?.addEventListener('click', () => { painelEmoji.hidden = !painelEmoji.hidden; });

    let enviando = false;
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        let texto = campo.value.trim();
        if (texto === '' || enviando) return;
        // rotulos escolhidos (@Fulano, #Cliente 900) viram codigos
        [...tokens.keys()].sort((a, b) => b.length - a.length).forEach((rot) => { texto = texto.split(rot).join(tokens.get(rot)); });
        enviando = true;
        try {
            const r = await post(base + '/equipe/chat/' + atual + '/mensagens', { texto });
            const d = await r.json().catch(() => ({}));
            if (r.ok && d.ok) {
                campo.value = ''; tokens.clear(); ajustar();
                if (d.efemera) efemera(d.efemera);
                await buscar(true);
            } else alert(d.erro || 'Não foi possível enviar. Recarregue a página.');
        } catch (err) { alert('Sem conexão. Tente de novo.'); }
        enviando = false;
        campo.focus();
    });
    campo.focus();
});

// ===== Marketing =================================================================
document.addEventListener('DOMContentLoaded', () => {
    const csrfDe = (raiz) => (raiz.querySelector('[name="_csrf_token"]') || document.querySelector('[name="_csrf_token"]') || {}).value || '';
    const copiar = async (texto, botao) => {
        try { await navigator.clipboard.writeText(texto); } catch (e) {
            const t = document.createElement('textarea'); t.value = texto; document.body.append(t); t.select(); document.execCommand('copy'); t.remove();
        }
        if (botao) { const antes = botao.innerHTML; botao.classList.add('copiado'); botao.textContent = '✓ Copiado'; setTimeout(() => { botao.innerHTML = antes; botao.classList.remove('copiado'); }, 1600); }
    };

    document.querySelectorAll('[data-copiar-texto]').forEach((b) => b.addEventListener('click', () => { const alvo = document.querySelector(b.dataset.copiarTexto); if (alvo) copiar(alvo.innerText.trim(), b); }));
    document.querySelectorAll('[data-copiar-valor]').forEach((b) => b.addEventListener('click', () => copiar(b.dataset.copiarValor, null)));

    // filtro instantaneo dos cartoes (sem recarregar)
    document.querySelectorAll('[data-filtrar-cartoes]').forEach((campo) => {
        const normal = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
        campo.addEventListener('input', () => {
            const q = normal(campo.value.trim());
            document.querySelectorAll(campo.dataset.filtrarCartoes).forEach((c) => { c.hidden = q !== '' && !normal(c.dataset.filtroTexto || c.textContent).includes(q); });
        });
    });

    // carrossel das campanhas
    document.querySelectorAll('[data-carrossel]').forEach((palco) => {
        const slides = [...palco.querySelectorAll('[data-slide]')];
        const pontos = [...palco.querySelectorAll('[data-ir]')];
        if (slides.length < 2) return;
        let i = 0; let parado = false;
        const ir = (n) => { i = (n + slides.length) % slides.length; slides.forEach((s, k) => s.classList.toggle('ativo', k === i)); pontos.forEach((p, k) => p.classList.toggle('ativo', k === i)); };
        pontos.forEach((p) => p.addEventListener('click', () => ir(Number(p.dataset.ir))));
        palco.addEventListener('mouseenter', () => { parado = true; }); palco.addEventListener('mouseleave', () => { parado = false; });
        if (!matchMedia('(prefers-reduced-motion: reduce)').matches) setInterval(() => { if (!parado && !document.hidden) ir(i + 1); }, 6500);
    });

    // favorito (estrela)
    document.querySelectorAll('[data-mkt-favorito]').forEach((b) => b.addEventListener('click', async () => {
        const f = new FormData(); f.append('_csrf_token', csrfDe(document));
        const r = await fetch(b.dataset.mktFavorito, { method: 'POST', body: f, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const d = await r.json().catch(() => null);
        if (d && d.ok) { b.classList.toggle('ativo', d.favorito); b.setAttribute('aria-pressed', d.favorito ? 'true' : 'false'); }
    }));

    // enviar ao cliente: link rastreavel + WhatsApp / e-mail
    const dlg = document.querySelector('[data-mkt-dialogo]');
    if (dlg) {
        const base = dlg.dataset.base || '';
        const gerar = dlg.querySelector('[data-mkt-gerar]');
        const pronto = dlg.querySelector('[data-mkt-pronto]');
        const para = dlg.querySelector('[data-mkt-para]');
        const clienteId = dlg.querySelector('[data-mkt-cliente]');
        const sug = dlg.querySelector('[data-mkt-sugestoes]');
        const url = dlg.querySelector('[data-mkt-url]');
        const texto = dlg.querySelector('[data-mkt-texto]');
        const zap = dlg.querySelector('[data-mkt-whatsapp]');
        const email = dlg.querySelector('[data-mkt-email]');
        let material = null; let assunto = '';
        const atualizarCanais = () => {
            zap.href = 'https://wa.me/?text=' + encodeURIComponent(texto.value);
            email.href = 'mailto:?subject=' + encodeURIComponent(assunto) + '&body=' + encodeURIComponent(texto.value);
        };
        texto.addEventListener('input', atualizarCanais);
        document.querySelectorAll('[data-mkt-enviar]').forEach((b) => b.addEventListener('click', () => {
            material = b.dataset.mktEnviar;
            dlg.querySelector('[data-mkt-titulo]').textContent = b.dataset.titulo || 'Enviar material';
            gerar.hidden = false; pronto.hidden = true; para.value = b.dataset.para || ''; clienteId.value = ''; sug.hidden = true;
            dlg.showModal(); para.focus();
        }));
        dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
        let t = null;
        if (dlg.dataset.clientes === '1') {
            para.addEventListener('input', () => {
                clienteId.value = ''; clearTimeout(t);
                const q = para.value.trim();
                if (q.length < 2) { sug.hidden = true; return; }
                t = setTimeout(async () => {
                    const r = await fetch(base + '/comercial/vitrine/clientes?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    const d = await r.json().catch(() => ({ itens: [] }));
                    sug.textContent = '';
                    d.itens.forEach((c) => {
                        const o = document.createElement('button'); o.type = 'button'; o.textContent = c.rotulo + (c.uf ? ' · ' + c.uf : '');
                        o.addEventListener('click', () => { para.value = c.rotulo; clienteId.value = c.id; sug.hidden = true; });
                        sug.append(o);
                    });
                    sug.hidden = d.itens.length === 0;
                }, 220);
            });
        }
        gerar.addEventListener('submit', async (e) => {
            e.preventDefault();
            const botao = gerar.querySelector('button[type=submit]'); botao.disabled = true;
            const f = new FormData(gerar);
            try {
                const r = await fetch(base + '/comercial/vitrine/' + material + '/compartilhar', { method: 'POST', body: f, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const d = await r.json();
                if (!d.ok) throw new Error(d.erro || 'Falhou');
                url.value = d.url; texto.value = d.texto; assunto = d.assunto;
                dlg.querySelector('[data-mkt-previa]').href = d.url;
                atualizarCanais();
                gerar.hidden = true; pronto.hidden = false;
            } catch (err) { alert(err.message || 'Não foi possível gerar o link.'); }
            botao.disabled = false;
        });
        dlg.querySelectorAll('[data-mkt-copiar]').forEach((b) => b.addEventListener('click', () => copiar(b.dataset.mktCopiar === 'url' ? url.value : texto.value, b)));
    }

    // estudio: soltar arquivo para publicar
    const soltar = document.querySelector('[data-mkt-soltar]');
    if (soltar) {
        const alvo = soltar.querySelector('[data-mkt-soltar-alvo]');
        const input = soltar.querySelector('[data-mkt-soltar-arquivo]');
        const form = soltar.querySelector('[data-mkt-soltar-form]');
        const tipoPorExt = { pdf: 'catalogo', jpg: 'banner', jpeg: 'banner', png: 'banner', webp: 'banner', gif: 'post', pptx: 'apresentacao', docx: 'ficha', xlsx: 'outro', mp4: 'video', zip: 'outro' };
        const usar = (arquivo) => {
            if (!arquivo) return;
            const dt = new DataTransfer(); dt.items.add(arquivo); input.files = dt.files;
            const ext = arquivo.name.split('.').pop().toLowerCase();
            soltar.querySelector('[data-mkt-soltar-nome]').textContent = '📎 ' + arquivo.name + ' · ' + (arquivo.size / 1048576).toFixed(1).replace('.', ',') + ' MB';
            soltar.querySelector('[data-mkt-soltar-titulo]').value = arquivo.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').replace(/\s+/g, ' ').trim();
            soltar.querySelector('[data-mkt-soltar-tipo]').value = tipoPorExt[ext] || 'outro';
            alvo.hidden = true; form.hidden = false; soltar.querySelector('[data-mkt-soltar-titulo]').select();
        };
        alvo.addEventListener('click', () => input.click());
        alvo.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); } });
        input.addEventListener('change', () => usar(input.files[0]));
        ['dragenter', 'dragover'].forEach((ev) => document.addEventListener(ev, (e) => { if ([...(e.dataTransfer?.types || [])].includes('Files')) { e.preventDefault(); soltar.classList.add('arrastando'); } }));
        ['dragleave', 'drop'].forEach((ev) => soltar.addEventListener(ev, () => soltar.classList.remove('arrastando')));
        document.addEventListener('drop', (e) => { if (e.dataTransfer?.files?.length) { e.preventDefault(); soltar.classList.remove('arrastando'); usar(e.dataTransfer.files[0]); soltar.scrollIntoView({ behavior: 'smooth', block: 'center' }); } });
        soltar.querySelector('[data-mkt-soltar-cancelar]').addEventListener('click', () => { input.value = ''; form.hidden = true; alvo.hidden = false; });
    }

    // editor de material: previa ao vivo (vitrine + WhatsApp)
    const editor = document.querySelector('[data-mkt-editor]');
    if (editor) {
        const tipos = { catalogo: ['Catálogo', '📘', '#0EA5E9'], banner: ['Banner', '🖼️', '#F59E0B'], ficha: ['Ficha técnica', '📐', '#14B8A6'], apresentacao: ['Apresentação', '📊', '#8B5CF6'], video: ['Vídeo', '🎬', '#EF4444'], post: ['Post para redes', '📱', '#EC4899'], certificado: ['Certificado / homologação', '🏅', '#22C55E'], outro: ['Outro', '📎', '#64748B'] };
        const q = (s) => editor.querySelector(s);
        const nomeVendedor = (q('.mkt-zap-og small')?.textContent.match(/por (\S+)/) || [])[1] || 'Vendedor';
        const img = q('[data-mkt-previa-img]'); const arte = q('[data-mkt-previa-arte]'); const zapImg = q('[data-mkt-zap-img]');
        const pintar = () => {
            const tipo = editor.querySelector('[name=tipo]:checked')?.value || 'outro';
            const [rot, ic, cor] = tipos[tipo];
            const titulo = q('[data-mkt-campo=titulo]').value.trim() || 'Título do material';
            q('[data-mkt-previa-card]').style.setProperty('--tipo', cor);
            q('[data-mkt-previa-tipo]').textContent = ic + ' ' + rot;
            q('[data-mkt-previa-ic]').textContent = ic;
            q('[data-mkt-previa-titulo]').textContent = titulo;
            q('[data-mkt-zap-titulo]').textContent = titulo;
            const msg = q('[data-mkt-campo=mensagem]').value.trim() || 'Olá{cliente_virgula}! Segue o material "{material}" da NeoCable:\n{link}';
            q('[data-mkt-zap-texto]').textContent = msg.replaceAll('{cliente_virgula}', ', Distribuidora Exemplo').replaceAll('{cliente}', 'Distribuidora Exemplo').replaceAll('{vendedor}', nomeVendedor).replaceAll('{material}', titulo).replaceAll('{link}', location.origin + '/m/…');
            zapImg.style.backgroundImage = img.hidden ? '' : 'url("' + img.src + '")';
            zapImg.textContent = img.hidden ? ic : '';
        };
        const mostrarImagem = (arquivo) => {
            if (!arquivo || !arquivo.type.startsWith('image/')) return;
            img.src = URL.createObjectURL(arquivo); img.hidden = false; arte.hidden = true; img.onload = pintar;
        };
        editor.querySelector('[data-mkt-arquivo]')?.addEventListener('change', (e) => mostrarImagem(e.target.files[0]));
        editor.querySelector('[data-mkt-capa]')?.addEventListener('change', (e) => mostrarImagem(e.target.files[0]));
        editor.addEventListener('input', pintar); editor.addEventListener('change', pintar);
        pintar();
    }

    // editor de campanha: previa do banner
    const campEd = document.querySelector('[data-mkt-campanha-editor]');
    if (campEd) {
        const q = (s) => campEd.querySelector(s);
        const pv = q('[data-mkt-c-previa]'); const im = q('[data-mkt-c-img]');
        const pintar = () => {
            q('[data-mkt-c-titulo]').textContent = q('[data-mkt-c=titulo]').value || 'Nome da campanha';
            q('[data-mkt-c-slogan]').textContent = q('[data-mkt-c=slogan]').value;
            const cor = campEd.querySelector('[name=cor]:checked'); if (cor) pv.style.setProperty('--c', cor.value);
            const fim = q('[data-mkt-c=fim]').value;
            if (fim) { const dias = Math.round((new Date(fim + 'T00:00') - new Date(new Date().toDateString())) / 86400000); q('[data-mkt-c-prazo]').textContent = dias < 0 ? 'Encerrada' : dias === 0 ? 'Último dia' : 'Termina em ' + dias + ' dia' + (dias > 1 ? 's' : ''); }
        };
        q('[data-mkt-c-banner]')?.addEventListener('change', (e) => { const a = e.target.files[0]; if (a) { im.src = URL.createObjectURL(a); im.hidden = false; } });
        campEd.addEventListener('input', pintar); campEd.addEventListener('change', pintar); pintar();
    }

    // quadro de pedidos: arrastar para outra coluna
    const quadro = document.querySelector('[data-mkt-quadro]');
    if (quadro) {
        let arrastado = null;
        quadro.querySelectorAll('[data-pedido]').forEach((c) => {
            c.addEventListener('dragstart', (e) => { arrastado = c; c.classList.add('arrastando'); e.dataTransfer.effectAllowed = 'move'; });
            c.addEventListener('dragend', () => { c.classList.remove('arrastando'); quadro.querySelectorAll('.alvo').forEach((x) => x.classList.remove('alvo')); });
        });
        quadro.querySelectorAll('[data-coluna]').forEach((col) => {
            col.addEventListener('dragover', (e) => { if (arrastado) { e.preventDefault(); col.classList.add('alvo'); } });
            col.addEventListener('dragleave', () => col.classList.remove('alvo'));
            col.addEventListener('drop', (e) => {
                e.preventDefault(); col.classList.remove('alvo');
                if (!arrastado || arrastado.closest('[data-coluna]') === col) return;
                const form = arrastado.querySelector('[data-mkt-pedido-form]');
                form.querySelector('[name=situacao]').value = col.dataset.coluna;
                col.append(arrastado); form.submit();
            });
        });
    }
});

// ===== Criador de artes (canvas, tudo no navegador) ==============================
document.addEventListener('DOMContentLoaded', () => {
    const raiz = document.querySelector('[data-mkt-criador]');
    if (!raiz) return;
    const cv = raiz.querySelector('[data-cr-canvas]');
    const ctx = cv.getContext('2d');
    const logo = new Image(); logo.src = raiz.dataset.logo; logo.onload = () => desenhar();
    let foto = null;
    const val = (n) => (raiz.querySelector('[name="' + n + '"]:checked') || raiz.querySelector('[name="' + n + '"]') || {}).value || '';
    const misturar = (hex, alvo, t) => { const a = parseInt(hex.slice(1), 16); const b = parseInt(alvo.slice(1), 16); const c = (s) => Math.round(((a >> s) & 255) * (1 - t) + ((b >> s) & 255) * t); return 'rgb(' + c(16) + ',' + c(8) + ',' + c(0) + ')'; };
    const quebrar = (texto, max) => {
        const linhas = [];
        texto.split('\n').forEach((par) => {
            let atual = '';
            par.split(/\s+/).filter(Boolean).forEach((p) => { const teste = atual ? atual + ' ' + p : p; if (ctx.measureText(teste).width > max && atual) { linhas.push(atual); atual = p; } else atual = teste; });
            if (atual) linhas.push(atual);
        });
        return linhas;
    };
    const pilula = (x, y, texto, tam, fundo, cor) => {
        ctx.font = '700 ' + tam + 'px Inter, system-ui, sans-serif';
        const w = ctx.measureText(texto).width + tam * 1.6; const h = tam * 2;
        ctx.fillStyle = fundo; ctx.beginPath(); ctx.roundRect(x, y, w, h, h / 2); ctx.fill();
        ctx.fillStyle = cor; ctx.textBaseline = 'middle'; ctx.fillText(texto, x + tam * 0.8, y + h / 2 + 1);
        return h;
    };
    const cabos = (W, H, cor, s) => {
        // cabos estilizados atravessando a arte, com fios de cobre expostos
        ctx.save(); ctx.lineCap = 'round';
        const caminhos = [[-0.1, 0.78, 0.35, 0.55, 0.65, 1.02, 1.1, 0.7], [-0.1, 0.92, 0.3, 0.75, 0.75, 1.1, 1.1, 0.86]];
        caminhos.forEach((c, i) => {
            const g = ctx.createLinearGradient(0, 0, W, 0);
            g.addColorStop(0, i === 0 ? cor : '#F59E0B'); g.addColorStop(1, i === 0 ? misturar(cor, '#FFFFFF', 0.35) : '#92400E');
            ctx.strokeStyle = g; ctx.lineWidth = (i === 0 ? 34 : 22) * s; ctx.shadowColor = i === 0 ? cor : '#F59E0B'; ctx.shadowBlur = 30 * s;
            ctx.globalAlpha = i === 0 ? 0.9 : 0.75;
            ctx.beginPath(); ctx.moveTo(c[0] * W, c[1] * H); ctx.bezierCurveTo(c[2] * W, c[3] * H, c[4] * W, c[5] * H, c[6] * W, c[7] * H); ctx.stroke();
        });
        ctx.restore();
    };
    const desenhar = () => {
        const fmt = raiz.querySelector('[name=formato]:checked');
        const W = Number(fmt.dataset.w); const H = Number(fmt.dataset.h);
        if (cv.width !== W || cv.height !== H) { cv.width = W; cv.height = H; }
        const modelo = val('modelo'); const cor = val('cor') || '#0D9488';
        const s = Math.min(W, H) / 1080; const largo = W / H > 1.6;
        const escuro = modelo === 'energia' || modelo === 'foto';
        const texto = escuro ? '#FFFFFF' : '#0F172A'; const apoio = escuro ? 'rgba(255,255,255,.82)' : '#334155';
        ctx.clearRect(0, 0, W, H);
        // fundo
        if (modelo === 'energia') {
            const g = ctx.createLinearGradient(0, 0, W, H); g.addColorStop(0, '#04111A'); g.addColorStop(0.55, misturar(cor, '#04111A', 0.55)); g.addColorStop(1, cor);
            ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
            const r = ctx.createRadialGradient(W * 0.85, H * 0.1, 0, W * 0.85, H * 0.1, Math.max(W, H) * 0.7); r.addColorStop(0, 'rgba(255,255,255,.16)'); r.addColorStop(1, 'rgba(255,255,255,0)');
            ctx.fillStyle = r; ctx.fillRect(0, 0, W, H);
        } else if (modelo === 'cobre') {
            const g = ctx.createLinearGradient(0, 0, W, H); g.addColorStop(0, '#FFF7ED'); g.addColorStop(1, '#FDE7C7'); ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
        } else { ctx.fillStyle = '#FFFFFF'; ctx.fillRect(0, 0, W, H); }
        if (foto) {
            const area = modelo === 'foto' ? [0, 0, W, H] : largo ? [W * 0.55, 0, W * 0.45, H] : [0, H * 0.52, W, H * 0.48];
            const [ax, ay, aw, ah] = area; const k = Math.max(aw / foto.width, ah / foto.height);
            ctx.save(); ctx.beginPath(); ctx.rect(ax, ay, aw, ah); ctx.clip();
            ctx.drawImage(foto, ax + (aw - foto.width * k) / 2, ay + (ah - foto.height * k) / 2, foto.width * k, foto.height * k); ctx.restore();
            if (modelo === 'foto') { const g = ctx.createLinearGradient(0, 0, 0, H); g.addColorStop(0, 'rgba(4,17,26,.15)'); g.addColorStop(0.45, 'rgba(4,17,26,.35)'); g.addColorStop(1, 'rgba(4,17,26,.92)'); ctx.fillStyle = g; ctx.fillRect(0, 0, W, H); }
        }
        if (modelo !== 'foto' && modelo !== 'minimo') cabos(W, H, cor, s);
        if (modelo === 'minimo') { ctx.fillStyle = cor; ctx.fillRect(0, 0, 18 * s, H); }
        // marca
        const m = (largo ? 60 : 72) * s;
        if (logo.complete && logo.naturalWidth) ctx.drawImage(logo, m, m, 64 * s, 64 * s);
        ctx.fillStyle = texto; ctx.font = '800 ' + 34 * s + 'px Inter, system-ui, sans-serif'; ctx.textBaseline = 'middle'; ctx.fillText('NeoCable', m + 80 * s, m + 33 * s);
        // textos
        const larguraTexto = largo ? W * (foto && modelo !== 'foto' ? 0.48 : 0.62) : W - m * 2;
        let y = largo ? H * 0.34 : (modelo === 'foto' ? H * 0.5 : H * 0.24);
        const selo = val('selo').trim();
        if (selo) { y += pilula(m, y, selo.toUpperCase(), 22 * s, modelo === 'cobre' ? '#92400E' : cor, '#FFFFFF') + 26 * s; }
        let tam = (largo ? 70 : 92) * s; let linhas;
        ctx.font = '800 ' + tam + 'px Inter, system-ui, sans-serif';
        while ((linhas = quebrar(val('titulo'), larguraTexto)).length > (largo ? 2 : 4) && tam > 30 * s) { tam -= 4 * s; ctx.font = '800 ' + tam + 'px Inter, system-ui, sans-serif'; }
        ctx.fillStyle = texto; ctx.textBaseline = 'top';
        linhas.forEach((l) => { ctx.fillText(l, m, y); y += tam * 1.08; });
        const sub = val('sub').trim();
        if (sub) {
            y += 18 * s; const ts = (largo ? 28 : 36) * s; ctx.font = '500 ' + ts + 'px Inter, system-ui, sans-serif'; ctx.fillStyle = apoio;
            quebrar(sub, larguraTexto).slice(0, 3).forEach((l) => { ctx.fillText(l, m, y); y += ts * 1.35; });
        }
        const cta = val('cta').trim();
        if (cta) { y += 26 * s; pilula(m, y, cta + '  →', (largo ? 24 : 30) * s, modelo === 'energia' || modelo === 'foto' ? '#F59E0B' : cor, modelo === 'energia' || modelo === 'foto' ? '#04111A' : '#FFFFFF'); }
        const rodape = val('rodape').trim();
        if (rodape) { ctx.font = '600 ' + 24 * s + 'px Inter, system-ui, sans-serif'; ctx.fillStyle = apoio; ctx.textBaseline = 'alphabetic'; ctx.fillText(rodape, m, H - m * 0.8); }
        raiz.querySelector('[data-cr-tipo]').value = fmt.value === 'banner' || fmt.value === 'linkedin' ? 'banner' : 'post';
        const nome = raiz.querySelector('[data-cr-nome]'); if (!nome.dataset.editado) nome.value = (val('titulo').split('\n')[0] || 'Arte') + ' · ' + fmt.parentElement.textContent.replace(/\d+×\d+/, '').trim();
    };
    raiz.addEventListener('input', (e) => { if (e.target.matches('[data-cr-nome]')) e.target.dataset.editado = '1'; desenhar(); });
    raiz.addEventListener('change', desenhar);
    raiz.querySelector('[data-cr-foto]').addEventListener('change', (e) => { const a = e.target.files[0]; if (!a) return; const im = new Image(); im.onload = () => { foto = im; desenhar(); }; im.src = URL.createObjectURL(a); });
    const nomeArquivo = () => (raiz.querySelector('[data-cr-nome]').value || 'arte').normalize('NFD').replace(/[^\w\s-]/g, '').trim().replace(/\s+/g, '-').toLowerCase().slice(0, 60) + '.png';
    raiz.querySelector('[data-cr-baixar]').addEventListener('click', () => cv.toBlob((b) => { const a = document.createElement('a'); a.href = URL.createObjectURL(b); a.download = nomeArquivo(); a.click(); }, 'image/png'));
    const salvar = raiz.querySelector('[data-cr-salvar]');
    salvar.addEventListener('submit', (e) => {
        if (salvar.dataset.pronto) return;
        e.preventDefault();
        cv.toBlob((b) => {
            const dt = new DataTransfer(); dt.items.add(new File([b], nomeArquivo(), { type: 'image/png' }));
            salvar.querySelector('[data-cr-arquivo]').files = dt.files;
            salvar.dataset.pronto = '1'; salvar.requestSubmit();
        }, 'image/png');
    });
    (document.fonts?.ready || Promise.resolve()).then(desenhar);
    desenhar();
});

// ===== Avisos da equipe: alerta que chama a atencao ate a pessoa clicar "Entendi" =====
// urgente = tela cheia vermelha com som; importante = janela no centro com som;
// informativo = cartao no canto. Texto sempre por textContent.
document.addEventListener('DOMContentLoaded', () => {
    const raiz = document.querySelector('[data-avisos]');
    if (!raiz) return;
    const base = raiz.dataset.base || '';
    const csrf = () => (document.querySelector('[name="_csrf_token"]') || {}).value || '';
    const NIVEL = { urgente: ['🚨', 'Urgente'], importante: ['📣', 'Importante'], info: ['💬', 'Informativo'] };
    const fila = []; const vistos = new Set(); const fechados = new Set();
    let atual = null; let piscar = null; const tituloOriginal = document.title;

    const som = (nivel) => {
        try {
            const C = window.AudioContext || window.webkitAudioContext; if (!C) return;
            const ctx = new C(); const notas = nivel === 'urgente' ? [880, 660, 880, 660] : [660, 880];
            notas.forEach((f, i) => {
                const o = ctx.createOscillator(); const g = ctx.createGain();
                o.type = 'sine'; o.frequency.value = f; o.connect(g); g.connect(ctx.destination);
                const t = ctx.currentTime + i * 0.22;
                g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.25, t + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.2);
                o.start(t); o.stop(t + 0.21);
            });
            setTimeout(() => ctx.close(), 1500);
        } catch (e) { /* navegador sem audio liberado */ }
    };
    const pararPiscar = () => { if (piscar) { clearInterval(piscar); piscar = null; document.title = tituloOriginal; } };
    const comecarPiscar = (titulo) => {
        pararPiscar(); let lig = false;
        piscar = setInterval(() => { lig = !lig; document.title = lig ? '🔔 ' + titulo : tituloOriginal; }, 1000);
    };
    const linkSeguro = (l) => (typeof l === 'string' && /^https?:\/\//i.test(l)) ? l : (typeof l === 'string' && /^\/(?!\/)/.test(l) ? base + l : null);
    const quando = (s) => { const d = new Date(String(s).replace(' ', 'T')); return isNaN(d) ? '' : d.toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }); };

    const confirmar = async (a, el, botao) => {
        botao.disabled = true; botao.textContent = 'Confirmando…';
        try {
            const f = new FormData(); f.append('_csrf_token', csrf());
            const r = await fetch(base + '/equipe/avisos/' + a.id + '/ciente', { method: 'POST', body: f, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!r.ok) throw new Error('falha');
        } catch (e) { botao.disabled = false; botao.textContent = 'Tentar de novo'; return; }
        fechados.add(a.id);
        el.classList.add('saindo');
        setTimeout(() => { el.remove(); atual = null; mostrar(); }, 250);
        document.querySelectorAll('[data-badge="avisos"]').forEach((b) => { const n = Math.max(0, (parseInt(b.textContent, 10) || 1) - 1); b.hidden = n <= 0; b.textContent = String(n); });
        document.querySelector('[data-aviso-pendente="' + a.id + '"]')?.classList.remove('pendente');
    };

    const montar = (a, aoConfirmar) => {
        const [ic, rotulo] = NIVEL[a.nivel] || NIVEL.info;
        const el = document.createElement('div');
        el.className = 'alerta-tela nivel-' + (NIVEL[a.nivel] ? a.nivel : 'info');
        el.setAttribute('role', a.nivel === 'info' ? 'status' : 'alertdialog');
        el.setAttribute('aria-modal', a.nivel === 'info' ? 'false' : 'true');
        const caixa = document.createElement('div'); caixa.className = 'alerta-aviso-caixa nivel-' + a.nivel;
        const selo = document.createElement('span'); selo.className = 'alerta-aviso-selo'; selo.textContent = ic + ' ' + rotulo + (fila.length ? ' · +' + fila.length : '');
        const h = document.createElement('h3'); h.textContent = a.titulo; h.id = 'alerta-t-' + a.id; el.setAttribute('aria-labelledby', h.id);
        const p = document.createElement('p'); p.textContent = a.mensagem;
        const meta = document.createElement('small'); meta.textContent = 'De ' + a.autor + (a.quando ? ' · ' + quando(a.quando) : '');
        const acoes = document.createElement('div'); acoes.className = 'alerta-aviso-acoes';
        const link = linkSeguro(a.link);
        if (link) { const l = document.createElement('a'); l.className = 'btn'; l.href = link; l.textContent = 'Abrir'; if (/^https?:/i.test(link) && !link.startsWith(location.origin)) { l.target = '_blank'; l.rel = 'noopener noreferrer'; } acoes.append(l); }
        const ok = document.createElement('button'); ok.type = 'button'; ok.className = 'btn btn-primario'; ok.textContent = 'Entendi';
        ok.addEventListener('click', () => (aoConfirmar ? aoConfirmar(el) : confirmar(a, el, ok)));
        acoes.append(ok);
        caixa.append(selo, h, p, meta, acoes);
        el.append(caixa);
        return [el, ok];
    };

    const mostrar = () => {
        if (atual) return;
        const a = fila.shift();
        if (!a) { pararPiscar(); return; }
        const [el, ok] = montar(a);
        atual = el;
        document.body.append(el);
        if (a.nivel !== 'info') { som(a.nivel); setTimeout(() => ok.focus(), 50); }
        if (document.hidden) comecarPiscar(a.titulo);
        if (document.hidden && 'Notification' in window && Notification.permission === 'granted') {
            try { const n = new Notification((NIVEL[a.nivel] || NIVEL.info)[0] + ' ' + a.titulo, { body: a.mensagem.slice(0, 180), icon: base + '/assets/img/app/icone-192.png', tag: 'neo-aviso-' + a.id, requireInteraction: a.nivel === 'urgente' }); n.onclick = () => { window.focus(); n.close(); }; } catch (e) { /* sem suporte */ }
        }
    };
    document.addEventListener('visibilitychange', () => { if (!document.hidden) pararPiscar(); });

    window.neoAlertas = {
        receber(lista) {
            const ordem = { urgente: 0, importante: 1, info: 2 };
            lista.filter((a) => !vistos.has(a.id) && !fechados.has(a.id)).forEach((a) => { vistos.add(a.id); fila.push(a); });
            fila.sort((x, y) => (ordem[x.nivel] ?? 3) - (ordem[y.nivel] ?? 3));
            mostrar();
        },
        // previa na tela de criar aviso: nao grava nada
        testar(a) {
            const [el, ok] = montar(a, (caixa) => caixa.remove());
            ok.textContent = 'Entendi (teste)';
            document.body.append(el);
            if (a.nivel !== 'info') { som(a.nivel); ok.focus(); }
        },
    };

    // botao "ativar notificacoes do navegador"
    document.querySelectorAll('[data-notificacoes-ativar]').forEach((b) => {
        const atualizar = () => { b.hidden = !('Notification' in window) || Notification.permission !== 'default'; };
        atualizar();
        b.addEventListener('click', async () => { try { await Notification.requestPermission(); } catch (e) { /* */ } atualizar(); });
    });
});

// ===== Tela de criar aviso: publico, alcance e previa ao vivo ====================
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-aviso-editor]');
    if (!form) return;
    const total = Number(form.dataset.total || 0);
    const publico = () => (form.querySelector('[data-av-publico]:checked') || {}).value || 'setores';
    const nivel = () => (form.querySelector('[name="nivel"]:checked') || {}).value || 'importante';
    const NIVEL = { urgente: '🚨 Urgente', importante: '📣 Importante', info: '💬 Informativo' };
    const alcance = form.querySelector('[data-av-alcance]');
    const caixa = form.querySelector('[data-av-caixa]');

    const atualizar = () => {
        const p = publico();
        form.querySelectorAll('[data-av-bloco]').forEach((b) => { b.hidden = !(p === 'misto' || b.dataset.avBloco === p); });
        let n = 0; let texto;
        if (p === 'todos') { n = total; texto = 'Vai para toda a empresa'; } else {
            const setores = (p === 'setores' || p === 'misto') ? [...form.querySelectorAll('[data-av-setor]:checked')].map((c) => c.value) : [];
            const pessoas = new Set();
            if (p === 'pessoas' || p === 'misto') form.querySelectorAll('[data-av-pessoa]:checked').forEach((c) => pessoas.add(c.value));
            form.querySelectorAll('[data-av-pessoa]').forEach((c) => { if (setores.includes(c.closest('label').dataset.setor)) pessoas.add(c.value); });
            n = pessoas.size;
            texto = setores.length || pessoas.size ? 'Vai chegar para' : 'Escolha quem recebe';
        }
        alcance.textContent = texto + (n ? ' · ' + n + ' pessoa' + (n === 1 ? '' : 's') : '');
        alcance.classList.toggle('vazio', n === 0);
        const t = form.querySelector('[data-av="titulo"]').value.trim();
        const m = form.querySelector('[data-av="mensagem"]').value.trim();
        caixa.className = 'alerta-aviso-caixa nivel-' + nivel();
        caixa.querySelector('[data-av-selo]').textContent = NIVEL[nivel()];
        caixa.querySelector('[data-av-titulo]').textContent = t || 'Título do aviso';
        caixa.querySelector('[data-av-mensagem]').textContent = m || 'A mensagem aparece aqui.';
    };
    form.addEventListener('input', atualizar);
    form.addEventListener('change', atualizar);
    atualizar();

    form.querySelector('[data-av-testar]')?.addEventListener('click', () => {
        window.neoAlertas?.testar({ id: 0, nivel: nivel(), titulo: form.querySelector('[data-av="titulo"]').value.trim() || 'Título do aviso',
            mensagem: form.querySelector('[data-av="mensagem"]').value.trim() || 'A mensagem aparece aqui.', autor: 'você', quando: '', link: form.querySelector('[name="link"]').value.trim() });
    });
});

// ===== Cadastro de usuario: o setor limita as permissoes =========================
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-form-usuario][data-setores]');
    if (!form) return;
    let config = {};
    try { config = JSON.parse(form.dataset.setores || '{}'); } catch (e) { return; }
    const select = form.querySelector('[data-setor-select]');
    const info = form.querySelector('[data-setor-info]');
    if (!select || !info) return;
    const rotulos = [...form.querySelectorAll('[data-permissao]')];

    const aplicar = () => {
        const s = select.value; const c = config[s];
        let livres = 0;
        rotulos.forEach((l) => {
            const inp = l.querySelector('input');
            const ok = !c || c.permitidas.includes(l.dataset.permissao);
            inp.disabled = !ok; if (!ok) inp.checked = false;
            l.classList.toggle('bloqueada', !ok);
            l.title = ok ? '' : 'O setor ' + s + ' não usa esta função';
            if (ok) livres++;
        });
        info.querySelector('[data-setor-nome]').textContent = c ? s : 'Sem setor';
        info.querySelector('[data-setor-resumo]').textContent = c
            ? 'libera ' + livres + ' de ' + rotulos.length + ' permissões. As demais ficam travadas para este setor.'
            : 'escolha o setor para limitar o que a pessoa pode ver.';
        info.querySelector('[data-setor-pacote]').hidden = !c || c.pacote.length === 0;
    };
    select.addEventListener('change', aplicar);
    info.querySelector('[data-setor-pacote]').addEventListener('click', () => {
        const c = config[select.value]; if (!c) return;
        rotulos.forEach((l) => { const inp = l.querySelector('input'); if (!inp.disabled) inp.checked = c.pacote.includes(l.dataset.permissao); });
    });
    aplicar();
});

// matriz de setores: cor da celula acompanha a escolha
document.addEventListener('change', (e) => {
    const s = e.target.closest?.('select[data-nivel]');
    if (s) s.className = 'nivel nivel-' + s.value;
});

// ===== Painel das TVs ============================================================
document.addEventListener('DOMContentLoaded', () => {
    const dlg = document.getElementById('tv-conectar');
    if (dlg) {
        document.querySelectorAll('[data-abrir-dialogo="tv-conectar"]').forEach((b) => b.addEventListener('click', () => { dlg.showModal(); dlg.querySelector('#tv-codigo')?.focus(); }));
        dlg.querySelectorAll('[data-fechar-dialogo]').forEach((b) => b.addEventListener('click', () => dlg.close()));
        dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
        const codigo = dlg.querySelector('#tv-codigo');
        codigo?.addEventListener('input', () => { const d = codigo.value.replace(/\D/g, '').slice(0, 6); codigo.value = d.length > 3 ? d.slice(0, 3) + ' ' + d.slice(3) : d; });
        const qual = dlg.querySelector('[data-tv-qual]');
        const nova = dlg.querySelector('[data-tv-nova]');
        const form = dlg.querySelector('form');
        const ajustar = () => {
            const existente = qual && qual.value !== '';
            form.action = existente ? qual.dataset.acaoExistente : (qual ? qual.dataset.acaoNova : form.action);
            if (nova) { nova.hidden = existente; nova.querySelectorAll('input').forEach((i) => { i.disabled = existente; }); }
            const nome = dlg.querySelector('#tv-nome'); if (nome) nome.required = !existente;
            if (codigo) codigo.required = existente;
        };
        qual?.addEventListener('change', ajustar);
        ajustar();
    }

    document.querySelectorAll('[data-copiar-link]').forEach((b) => b.addEventListener('click', async () => {
        const url = location.origin + b.dataset.copiarLink;
        try { await navigator.clipboard.writeText(url); } catch (e) { window.prompt('Copie o link da TV:', url); return; }
        const antes = b.innerHTML; b.textContent = '✓ Copiado'; setTimeout(() => { b.innerHTML = antes; }, 1600);
    }));

    // arrastar para mudar a ordem (salva na hora)
    const lista = document.querySelector('[data-tv-ordem]');
    if (lista) {
        let arrastando = null;
        const csrf = (document.querySelector('[name="_csrf_token"]') || {}).value || '';
        const salvar = async () => {
            const f = new FormData(); f.append('_csrf_token', csrf);
            lista.querySelectorAll('[data-id]').forEach((li) => f.append('ids[]', li.dataset.id));
            lista.classList.add('salvando');
            try { await fetch(lista.dataset.url, { method: 'POST', body: f, headers: { Accept: 'application/json' }, credentials: 'same-origin' }); } catch (e) { /* proxima vez */ }
            lista.classList.remove('salvando');
        };
        lista.addEventListener('dragstart', (e) => { arrastando = e.target.closest('[data-id]'); arrastando?.classList.add('arrastando'); e.dataTransfer.effectAllowed = 'move'; });
        lista.addEventListener('dragend', () => { arrastando?.classList.remove('arrastando'); arrastando = null; salvar(); });
        lista.addEventListener('dragover', (e) => {
            e.preventDefault();
            const alvo = e.target.closest('[data-id]');
            if (!arrastando || !alvo || alvo === arrastando) return;
            const r = alvo.getBoundingClientRect();
            alvo.parentNode.insertBefore(arrastando, e.clientY > r.top + r.height / 2 ? alvo.nextSibling : alvo);
        });
        // teclado: Alt + seta move o slide focado
        lista.addEventListener('keydown', (e) => {
            const li = e.target.closest('[data-id]');
            if (!li || !e.altKey || !['ArrowUp', 'ArrowDown'].includes(e.key)) return;
            e.preventDefault();
            if (e.key === 'ArrowUp' && li.previousElementSibling) li.parentNode.insertBefore(li, li.previousElementSibling);
            if (e.key === 'ArrowDown' && li.nextElementSibling) li.parentNode.insertBefore(li.nextElementSibling, li);
            e.target.focus(); salvar();
        });
    }
});

// ===== Editor de slide da TV: previa ao vivo =====================================
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-tv-editor]');
    if (!form) return;
    const tipo = form.dataset.tipo;
    const palco = form.querySelector('[data-tv-previa]');
    const val = (n) => { const c = form.querySelector('[data-tvc="' + n + '"]:checked') || form.querySelector('[data-tvc="' + n + '"]:not([type="radio"])'); return c ? c.value : ''; };
    const rotulo = (n) => { const s = form.querySelector('[data-tvc="' + n + '"]'); return s && s.selectedOptions ? s.selectedOptions[0]?.textContent || '' : ''; };
    let midia = form.dataset.midia || ''; let urlLocal = null;

    const origem = () => (form.querySelector('[data-tv-origem]:checked') || {}).value || 'upload';
    const blocos = () => form.querySelectorAll('[data-tv-bloco]').forEach((b) => { b.hidden = b.dataset.tvBloco !== origem(); });
    const todas = form.querySelector('[data-tv-todas]');
    const telas = form.querySelector('[data-tv-telas]');
    const telasVis = () => { if (todas && telas) telas.hidden = todas.checked; };
    const dur = form.querySelector('[data-tvc="duracao"]');
    const durTxt = form.querySelector('[data-tv-dur-texto]');
    const durMostra = () => { if (!dur || !durTxt) return; const n = Number(dur.value); durTxt.textContent = '· ' + (n >= 60 ? Math.floor(n / 60) + ' min' + (n % 60 ? ' ' + (n % 60) + ' s' : '') : n + ' s'); };

    const embedDe = (url) => {
        let m = String(url).match(/^https?:\/\/(?:www\.|m\.)?(?:youtube\.com\/(?:watch\?(?:.*&)?v=|shorts\/|embed\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/);
        if (m) return 'https://www.youtube-nocookie.com/embed/' + m[1];
        m = String(url).match(/^https?:\/\/(?:www\.)?vimeo\.com\/(\d{6,12})/);
        return m ? 'https://player.vimeo.com/video/' + m[1] + '?dnt=1' : '';
    };

    // ---- visual (v_*): valores, campos condicionais e imagens escolhidas ----
    const vval = (n) => { const c = form.querySelector('[data-tvv="' + n + '"]:checked') || form.querySelector('[data-tvv="' + n + '"]:not([type="radio"])'); return c ? c.value : ''; };
    const locais = {}; // fundo/logo escolhidos agora (ainda nao salvos)
    const visual = () => {
        const v = {};
        form.querySelectorAll('[data-tvv]').forEach((e) => { const n = e.dataset.tvv; if (!(n in v)) v[n] = vval(n); });
        if (!v.fundo) v.fundo = 'estilo';
        v.fundo_url = locais.fundo || form.dataset.fundoAtual || '';
        v.logo_url = v.logo === 'empresa' ? form.dataset.logoEmpresa : (v.logo === 'proprio' ? (locais.logo || form.dataset.logoAtual || '') : '');
        if (v.fundo === 'imagem' && !v.fundo_url) v.fundo = 'estilo';
        return v;
    };
    const condicionais = () => {
        form.querySelectorAll('[data-tvv-se]').forEach((bloco) => {
            bloco.hidden = !bloco.dataset.tvvSe.split(';').every((regra) => {
                const [campo, vals] = regra.split('=');
                const atual = vval(campo);
                return atual === '' || vals.split(',').includes(atual);
            });
        });
        form.querySelectorAll('[data-tvv-mostra]').forEach((e) => {
            const n = e.dataset.tvvMostra; const x = vval(n);
            e.textContent = '· ' + (n === 'escurecer' ? x + '%' : String(x).replace('.', ',') + ' s');
        });
    };
    form.querySelectorAll('[data-tvv-arquivo]').forEach((inp) => inp.addEventListener('change', () => {
        const qual = inp.dataset.tvvArquivo;
        if (locais[qual]) URL.revokeObjectURL(locais[qual]);
        locais[qual] = inp.files && inp.files[0] ? URL.createObjectURL(inp.files[0]) : '';
        agendar();
    }));
    // cor do fundo (slide de texto) e a cor do modelo sao o mesmo campo
    const espelho = form.querySelector('[data-espelho]');
    const corReal = form.querySelector('input[name="cor"]');
    if (espelho && corReal) {
        espelho.value = corReal.value;
        espelho.addEventListener('input', () => { corReal.value = espelho.value; agendar(); });
        corReal.addEventListener('input', () => { espelho.value = corReal.value; });
    }
    form.querySelector('[data-tvv-testar]')?.addEventListener('click', () => {
        if (!window.NeoTV) return;
        const antigo = palco.firstElementChild ? palco.firstElementChild.cloneNode(true) : null;
        desenhar();
        const novo = palco.lastElementChild;
        if (!antigo || !novo || antigo === novo) return;
        palco.prepend(antigo);
        novo.classList.add('entrando');
        antigo.dataset.transicao = novo.dataset.transicao;
        antigo.style.setProperty('--tr', novo.style.getPropertyValue('--tr'));
        requestAnimationFrame(() => requestAnimationFrame(() => { novo.classList.remove('entrando'); antigo.classList.add('saindo'); }));
        setTimeout(() => antigo.remove(), (parseFloat(novo.style.getPropertyValue('--tr')) || 1) * 1000 + 300);
    });

    const desenhar = () => {
        if (!window.NeoTV) return;
        const s = { tipo, titulo: val('titulo') || (tipo === 'texto' ? 'Título do slide' : ''), texto: val('texto'), rodape: val('rodape'), estilo: val('estilo') || 'energia', cor: val('cor') || '#0D9488', duracao: Number(val('duracao')) };
        if (tipo === 'imagem' || tipo === 'video') {
            if (origem() === 'biblioteca') { const m = form.querySelector('[data-tv-material]:checked'); s.midia = m ? m.dataset.thumb : ''; } else s.midia = urlLocal || midia;
            if (tipo === 'video' && origem() === 'biblioteca') s.midia = '';
        }
        s.visual = visual();
        if (tipo === 'youtube') s.embed = embedDe(val('link'));
        if (tipo === 'indicador') s.indicador = { rotulo: [rotulo('base'), rotulo('tipo_meta'), rotulo('periodo')].filter(Boolean).join(' · '), tem_meta: true, pct: '—', pct_num: 0, realizado: '—', meta: '—', falta: '—', linhas: [] };
        palco.textContent = '';
        if ((tipo === 'imagem' || tipo === 'video') && !s.midia) {
            const v = document.createElement('div'); v.className = 'tvp-previa-vazia';
            v.textContent = tipo === 'video' && origem() === 'biblioteca' ? '🎬 Vídeo da biblioteca' : (tipo === 'imagem' ? 'Escolha uma imagem' : 'Escolha um vídeo MP4');
            palco.append(v); return;
        }
        if (tipo === 'youtube' && !s.embed) { const v = document.createElement('div'); v.className = 'tvp-previa-vazia'; v.textContent = 'Cole o link do YouTube ou Vimeo'; palco.append(v); return; }
        palco.append(window.NeoTV.montar(s, { parado: tipo === 'youtube' }));
    };

    let espera = null;
    const agendar = () => { clearTimeout(espera); espera = setTimeout(desenhar, 120); };
    form.addEventListener('input', (e) => { if (e.target === dur) { durMostra(); return; } agendar(); });
    form.addEventListener('change', (e) => { blocos(); telasVis(); condicionais(); if (e.target !== dur) agendar(); });
    form.addEventListener('input', (e) => { if (e.target.matches('[data-tvv]')) condicionais(); });

    const arquivo = form.querySelector('[data-tv-arquivo]');
    const nome = form.querySelector('[data-tv-arquivo-nome]');
    const escolheu = () => {
        const f = arquivo.files && arquivo.files[0];
        if (urlLocal) { URL.revokeObjectURL(urlLocal); urlLocal = null; }
        if (f) { urlLocal = URL.createObjectURL(f); if (nome) nome.textContent = f.name + ' · ' + (f.size / 1048576).toFixed(1).replace('.', ',') + ' MB'; }
        agendar();
    };
    arquivo?.addEventListener('change', escolheu);
    const drop = form.querySelector('[data-tv-drop]');
    if (drop && arquivo) {
        ['dragenter', 'dragover'].forEach((ev) => drop.addEventListener(ev, (e) => { e.preventDefault(); drop.classList.add('sobre'); }));
        ['dragleave', 'drop'].forEach((ev) => drop.addEventListener(ev, () => drop.classList.remove('sobre')));
        drop.addEventListener('drop', (e) => { e.preventDefault(); if (e.dataTransfer.files.length) { arquivo.files = e.dataTransfer.files; escolheu(); } });
    }

    blocos(); telasVis(); durMostra(); condicionais(); desenhar();
});

// ===== TV: identidade (campos que aparecem conforme a escolha) ===================
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('.tvp-identidade form');
    if (!form) return;
    const val = (n) => { const c = form.querySelector('[data-tvv="' + n + '"]'); return c ? c.value : ''; };
    const aplicar = () => form.querySelectorAll('[data-tvv-se]').forEach((b) => {
        const [campo, vals] = b.dataset.tvvSe.split('=');
        b.hidden = !vals.split(',').includes(val(campo));
    });
    form.addEventListener('change', aplicar);
    aplicar();
});
