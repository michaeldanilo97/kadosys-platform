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
