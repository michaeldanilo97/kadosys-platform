/* NeoCable - player das TVs da empresa.
   Passa a programacao em ciclo (com transicao), consulta o servidor a cada
   minuto e segue passando o que ja tem se a rede cair. Todo texto entra por
   textContent. Tambem e usado pelo editor de slides para a previa ao vivo. */
(() => {
    'use strict';

    const el = (tag, cls, txt) => { const e = document.createElement(tag); if (cls) e.className = cls; if (txt !== undefined && txt !== null) e.textContent = txt; return e; };
    const NIVEL = { urgente: '🚨 Urgente', importante: '📣 Importante', info: '💬 Aviso' };

    // ---- Montagem de um slide (tambem usada na previa do editor) -------------
    const montar = (s, opcoes = {}) => {
        const raiz = el('div', 'tv-slide tv-' + s.tipo);
        raiz.style.setProperty('--cor', /^#[0-9a-f]{6}$/i.test(s.cor || '') ? s.cor : '#0D9488');

        if (s.tipo === 'imagem') {
            const fundo = el('div', 'tv-fundo'); fundo.style.backgroundImage = 'url("' + String(s.midia).replace(/"/g, '%22') + '")';
            const img = el('img', 'tv-img'); img.src = s.midia; img.alt = s.titulo || '';
            raiz.append(fundo, img);
        } else if (s.tipo === 'video') {
            const v = el('video', 'tv-video');
            v.src = s.midia; v.muted = true; v.playsInline = true; v.autoplay = !opcoes.parado; v.preload = 'auto';
            v.setAttribute('muted', ''); v.setAttribute('playsinline', '');
            raiz.append(v);
        } else if (s.tipo === 'youtube') {
            if (opcoes.parado) {
                const capa = el('div', 'tv-yt-capa'); capa.append(el('span', null, '▶'), el('small', null, 'O vídeo toca sem som na TV'));
                raiz.append(capa);
            } else {
                const f = el('iframe', 'tv-yt');
                const id = (String(s.embed).match(/embed\/([A-Za-z0-9_-]{11})/) || [])[1];
                f.src = s.embed + (s.embed.includes('?') ? '&' : '?') + 'autoplay=1&mute=1&controls=0&rel=0&playsinline=1&modestbranding=1' + (id ? '&loop=1&playlist=' + id : '') + '&muted=1&background=1';
                f.allow = 'autoplay; encrypted-media; picture-in-picture';
                f.setAttribute('frameborder', '0'); f.tabIndex = -1; f.title = s.titulo || 'Vídeo';
                raiz.append(f);
            }
        } else if (s.tipo === 'indicador') {
            raiz.append(indicador(s));
        } else {
            // texto e aviso
            if (s.tipo === 'aviso') raiz.classList.add('estilo-aviso', 'nivel-' + (s.nivel || 'info')); else raiz.classList.add('estilo-' + (s.estilo || 'energia'));
            const caixa = el('div', 'tv-texto-caixa');
            if (s.tipo === 'aviso') caixa.append(el('span', 'tv-selo', NIVEL[s.nivel] || NIVEL.info));
            caixa.append(el('h1', 'tv-titulo', s.titulo));
            if (s.texto) caixa.append(el('p', 'tv-corpo', s.texto));
            if (s.rodape) caixa.append(el('p', 'tv-rodape', s.rodape));
            raiz.append(el('div', 'tv-deco'), caixa);
        }

        aplicarVisual(raiz, s);
        return raiz;
    };

    // ---- Visual: fundo, cor do texto, logo, transicao, video em repeticao ------
    const hex = (c, padrao) => (/^#[0-9a-f]{6}$/i.test(c || '') ? c : padrao);
    const aplicarVisual = (raiz, s) => {
        const v = s.visual || {};
        const comTexto = s.tipo === 'texto' || s.tipo === 'indicador';
        raiz.dataset.transicao = v.transicao || 'suave';
        raiz.style.setProperty('--tr', (Number(v.transicao_seg) || 1) + 's');

        if (comTexto && v.fundo && v.fundo !== 'estilo') {
            raiz.classList.add('fundo-' + v.fundo);
            raiz.style.setProperty('--cor2', hex(v.cor2, '#0B1424'));
            if (v.fundo === 'imagem' && v.fundo_url) {
                const f = el('div', 'tv-fundo-img');
                f.style.backgroundImage = 'url("' + String(v.fundo_url).replace(/"/g, '%22') + '")';
                f.style.setProperty('--esc', String((Number(v.escurecer) || 0) / 100));
                raiz.prepend(f);
            }
        }
        if (comTexto && v.texto_cor && v.texto_cor !== 'auto') {
            raiz.classList.add('texto-fixo');
            raiz.style.setProperty('--txt', v.texto_cor === 'claro' ? '#F8FAFC' : v.texto_cor === 'escuro' ? '#0F172A' : hex(v.texto_hex, '#FFFFFF'));
        }
        if (s.tipo === 'texto') {
            if (v.alinhar === 'centro') raiz.classList.add('alinhar-centro');
            if (v.letra && v.letra !== 'm') raiz.classList.add('letra-' + v.letra);
        }
        if (s.tipo === 'imagem' || s.tipo === 'video') {
            if (v.ajuste === 'preencher') raiz.classList.add('ajuste-preencher');
            if (v.bordas === 'cor') { raiz.classList.add('bordas-cor'); raiz.style.setProperty('--bordas', hex(v.bordas_cor, '#000000')); }
        }
        if (v.logo_url) {
            const logo = el('img', 'tv-logo pos-' + (v.logo_pos || 'se') + ' tam-' + (v.logo_tam || 'm'));
            logo.src = v.logo_url; logo.alt = '';
            logo.addEventListener('error', () => logo.remove(), { once: true });
            raiz.append(logo);
        }
    };

    const indicador = (s) => {
        const d = s.indicador || {};
        const caixa = el('div', 'tv-ind');
        const topo = el('div', 'tv-ind-topo');
        topo.append(el('span', 'tv-selo', '📈 ' + (d.rotulo || 'Metas')), el('h1', 'tv-titulo', s.titulo));
        caixa.append(topo);
        if (!d.tem_meta) { caixa.append(el('p', 'tv-corpo', 'Nenhuma meta cadastrada para o período.')); return caixa; }
        const corpo = el('div', 'tv-ind-corpo');
        const anel = el('div', 'tv-anel' + (d.batida ? ' batida' : ''));
        anel.style.setProperty('--p', String(d.pct_num || 0));
        const centro = el('div'); centro.append(el('b', null, d.pct || '—'), el('small', null, 'da meta'));
        anel.append(centro);
        const nums = el('dl', 'tv-ind-nums');
        [['Realizado', d.realizado], ['Meta', d.meta], [d.batida ? 'Meta batida' : 'Falta', d.batida ? '✓' : d.falta]].forEach(([k, v]) => { const g = el('div'); g.append(el('dt', null, k), el('dd', null, v)); nums.append(g); });
        corpo.append(anel, nums);
        caixa.append(corpo);
        if ((d.linhas || []).length) {
            const lista = el('ol', 'tv-ind-lista');
            d.linhas.forEach((l) => {
                const li = el('li', l.batida ? 'batida' : '');
                const barra = el('span', 'tv-barra'); barra.style.setProperty('--p', String(l.pct_num || 0));
                li.append(el('span', 'tv-ind-nome', l.nome), barra, el('b', null, l.pct));
                lista.append(li);
            });
            caixa.append(lista);
        }
        if (s.rodape) caixa.append(el('p', 'tv-rodape', s.rodape));
        return caixa;
    };

    window.NeoTV = { montar };

    // ---- Player -------------------------------------------------------------
    document.addEventListener('DOMContentLoaded', () => {
        const raiz = document.querySelector('[data-tv]');
        if (!raiz) return;
        const urlDados = raiz.dataset.dados;
        const base = raiz.dataset.base || '';
        const previa = raiz.dataset.previa === '1';
        const palco = raiz.querySelector('[data-tv-palco]');
        const barra = raiz.querySelector('[data-tv-progresso]');
        const relogio = raiz.querySelector('[data-tv-relogio]');
        const letreiro = raiz.querySelector('[data-tv-letreiro]');
        const vazio = raiz.querySelector('[data-tv-vazio]');
        const rede = raiz.querySelector('[data-tv-rede]');

        let lista = []; let proxima = null; let versao = ''; let recarregar; let i = -1; let timer = null; let atual = null;

        if (!previa) { try { localStorage.setItem('neoTv', raiz.dataset.token || ''); } catch (e) { /* */ } }

        const relogioTick = () => {
            const d = new Date();
            relogio.querySelector('b').textContent = d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
            const data = d.toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long' });
            relogio.querySelector('small').textContent = data.charAt(0).toUpperCase() + data.slice(1);
        };
        relogioTick(); setInterval(relogioTick, 10000);

        const aplicarTela = (t) => {
            raiz.classList.toggle('tv-vertical', t.orientacao === 'vertical');
            relogio.hidden = !t.relogio;
            const texto = (t.letreiro || '').trim();
            letreiro.hidden = texto === '';
            if (texto && letreiro.dataset.texto !== texto) {
                letreiro.dataset.texto = texto;
                const faixa = letreiro.querySelector('span');
                faixa.textContent = (texto + '     •     ').repeat(4);
                faixa.style.animationDuration = Math.max(20, texto.length * 0.9) + 's';
            }
        };

        const avancar = () => {
            clearTimeout(timer);
            if (proxima) { lista = proxima; proxima = null; i = -1; }
            vazio.hidden = lista.length > 0;
            if (!lista.length) { if (atual) { atual.remove(); atual = null; } barra.style.transition = 'none'; barra.style.width = '0'; return; }
            i = (i + 1) % lista.length;
            const s = lista[i];
            const novo = montar(s);
            novo.classList.add('entrando');
            palco.append(novo);
            const antigo = atual; atual = novo;
            requestAnimationFrame(() => requestAnimationFrame(() => novo.classList.remove('entrando')));
            if (antigo) {
                // quem sai usa a transicao de quem entra
                antigo.dataset.transicao = novo.dataset.transicao;
                antigo.style.setProperty('--tr', novo.style.getPropertyValue('--tr') || '1s');
                antigo.classList.add('saindo');
                const ms = novo.dataset.transicao === 'nenhuma' ? 0 : (parseFloat(novo.style.getPropertyValue('--tr')) || 1) * 1000;
                setTimeout(() => antigo.remove(), ms + 250);
            }

            let dur = Math.max(4, Number(s.duracao) || 12) * 1000;
            const v = novo.querySelector('video');
            const repetir = v && (s.visual || {}).video_fim === 'repetir';
            if (repetir) {
                // video em repeticao: fica o tempo do slide na tela
                v.loop = true;
                v.play?.().catch(() => { /* autoplay bloqueado: o tempo segue */ });
            } else if (v) {
                // video: toca ate o fim; o tempo do slide e o limite
                v.addEventListener('ended', () => avancar(), { once: true });
                v.addEventListener('error', () => { clearTimeout(timer); timer = setTimeout(avancar, 1500); }, { once: true });
                v.addEventListener('loadedmetadata', () => { if (isFinite(v.duration) && v.duration > 0) progresso(Math.min(dur, v.duration * 1000)); }, { once: true });
                v.play?.().catch(() => { /* autoplay bloqueado: o tempo segue */ });
            }
            if (lista.length === 1 && (!v || repetir) && s.tipo !== 'youtube') { if (v) v.loop = true; progresso(0); return; }
            progresso(dur);
            timer = setTimeout(avancar, dur);
        };

        const progresso = (ms) => {
            barra.style.transition = 'none'; barra.style.width = '0';
            if (!ms) return;
            requestAnimationFrame(() => requestAnimationFrame(() => { barra.style.transition = 'width ' + ms + 'ms linear'; barra.style.width = '100%'; }));
        };

        const buscar = async () => {
            try {
                const r = await fetch(urlDados + (previa ? '?previa=1' : ''), { headers: { Accept: 'application/json' }, cache: 'no-store', credentials: 'same-origin' });
                if (r.status === 404) {
                    if (!previa) { try { localStorage.removeItem('neoTv'); } catch (e) { /* */ } location.href = base + '/tv'; }
                    return;
                }
                if (!r.ok) throw new Error('http ' + r.status);
                const d = await r.json();
                rede.hidden = true;
                if (recarregar === undefined) recarregar = d.recarregar; else if (d.recarregar !== recarregar) { location.reload(); return; }
                aplicarTela(d.tela || {});
                if (d.versao !== versao) {
                    versao = d.versao;
                    const novaLista = Array.isArray(d.slides) ? d.slides : [];
                    if (!lista.length || i < 0) { lista = novaLista; i = -1; avancar(); } else {
                        proxima = novaLista;
                        // so um slide parado (sem tempo): troca agora
                        if (lista.length === 1) avancar();
                    }
                }
            } catch (e) {
                rede.hidden = false; // sem rede: segue passando o que ja tem
            }
        };
        buscar();
        setInterval(buscar, previa ? 30000 : 60000);

        if (!previa) {
            // tela sempre acesa e tela cheia no primeiro toque/clique do controle
            const acordar = async () => { try { await navigator.wakeLock?.request('screen'); } catch (e) { /* */ } };
            acordar();
            document.addEventListener('visibilitychange', () => { if (!document.hidden) acordar(); });
            const cheia = () => { if (!document.fullscreenElement) document.documentElement.requestFullscreen?.().catch(() => { /* */ }); };
            document.addEventListener('click', cheia);
            document.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === 'f') cheia(); if (e.key === 'ArrowRight') avancar(); });
            // recarrega uma vez por dia de madrugada (memoria de TVs ligadas o tempo todo)
            setInterval(() => { const h = new Date(); if (h.getHours() === 4 && h.getMinutes() < 2) location.reload(); }, 60000);
        }
    });

    // ---- Tela de conectar (codigo) ------------------------------------------
    document.addEventListener('DOMContentLoaded', () => {
        const p = document.querySelector('[data-tv-parear]');
        if (!p) return;
        const base = p.dataset.base || '';
        if (!p.dataset.segredo) { try { localStorage.removeItem('neoTv'); } catch (e) { /* */ } return; }
        let guardado = '';
        try { guardado = localStorage.getItem('neoTv') || ''; } catch (e) { /* */ }
        if (/^[a-f0-9]{32}$/.test(guardado)) { location.replace(base + '/tv/' + guardado); return; }
        const checar = async () => {
            try {
                const r = await fetch(base + '/tv/conectar/' + p.dataset.segredo, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                const d = await r.json();
                if (d.situacao === 'conectada' && /^[a-f0-9]{32}$/.test(d.token)) {
                    try { localStorage.setItem('neoTv', d.token); } catch (e) { /* */ }
                    p.classList.add('conectada');
                    setTimeout(() => location.replace(base + '/tv/' + d.token), 900);
                    return;
                }
                if (d.situacao === 'expirado') { location.reload(); return; }
            } catch (e) { /* tenta de novo */ }
            setTimeout(checar, 3000);
        };
        setTimeout(checar, 3000);
    });
})();
