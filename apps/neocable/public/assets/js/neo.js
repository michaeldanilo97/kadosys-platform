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
        });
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
