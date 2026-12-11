/*
    KADOSYS Hub - sincronizacao de anuncios em passos.

    Cada POST em /dashboard/anuncios/sincronizar processa ate 100
    anuncios (ver Hub\Core\SincronizadorAnuncios) e devolve o scroll_id
    da proxima pagina - este script repete a chamada ate "concluido",
    mostrando o progresso. Assim nenhum request passa do limite de tempo
    da hospedagem, mesmo pra vendedor com milhares de anuncios.
*/
(function () {
    'use strict';

    var painel = document.querySelector('[data-sync-painel]');

    if (!painel) {
        return;
    }

    var url = painel.getAttribute('data-sync-url');
    var csrf = painel.getAttribute('data-csrf');
    var contas = [];

    try {
        contas = JSON.parse(painel.getAttribute('data-contas') || '[]');
    } catch (erro) {
        contas = [];
    }

    var titulo = painel.querySelector('[data-sync-titulo]');
    var contador = painel.querySelector('[data-sync-contador]');
    var barra = painel.querySelector('[data-sync-barra]');
    var msg = painel.querySelector('[data-sync-msg]');
    var icone = painel.querySelector('[data-sync-icone]');
    var rodando = false;

    function passo(contaId, scrollId) {
        var corpo = new URLSearchParams();
        corpo.append('_csrf_token', csrf);
        corpo.append('conta_id', String(contaId));

        if (scrollId) {
            corpo.append('scroll_id', scrollId);
        }

        return fetch(url, {
            method: 'POST',
            headers: { 'Accept': 'application/json' },
            body: corpo,
            credentials: 'same-origin'
        }).then(function (resposta) {
            return resposta.json().catch(function () {
                return { ok: false, erro: 'Resposta inesperada do servidor (HTTP ' + resposta.status + ').' };
            });
        });
    }

    function sincronizarConta(conta, indice, totalContas) {
        var feitos = 0;
        var prefixo = totalContas > 1 ? '(' + (indice + 1) + '/' + totalContas + ') ' : '';
        titulo.textContent = prefixo + 'Sincronizando "' + conta.nome + '"...';
        contador.textContent = '';
        barra.style.width = '3%';

        function proximo(scrollId) {
            return passo(conta.id, scrollId).then(function (r) {
                if (!r.ok) {
                    throw new Error(r.erro || 'Falha ao sincronizar.');
                }

                feitos += r.processados || 0;
                var total = r.total || 0;

                if (total > 0) {
                    contador.textContent = Math.min(feitos, total).toLocaleString('pt-BR') + ' de ' + total.toLocaleString('pt-BR') + ' anúncios';
                    barra.style.width = Math.max(3, Math.min(100, Math.round(feitos / total * 100))) + '%';
                } else {
                    contador.textContent = feitos.toLocaleString('pt-BR') + ' anúncios';
                }

                if (r.concluido) {
                    barra.style.width = '100%';
                    return feitos;
                }

                return proximo(r.scroll_id);
            });
        }

        return proximo(null);
    }

    function iniciar(lista) {
        if (rodando || lista.length === 0) {
            return;
        }

        rodando = true;
        painel.hidden = false;
        painel.classList.remove('erro', 'ok');
        icone.className = 'bi bi-arrow-repeat hub-girando';
        msg.textContent = 'Não feche esta página até terminar.';
        document.querySelectorAll('[data-sync-conta], [data-sync-todas]').forEach(function (b) { b.disabled = true; });

        var totalGeral = 0;
        var cadeia = Promise.resolve();

        lista.forEach(function (conta, i) {
            cadeia = cadeia.then(function () {
                return sincronizarConta(conta, i, lista.length).then(function (n) { totalGeral += n; });
            });
        });

        cadeia.then(function () {
            painel.classList.add('ok');
            icone.className = 'bi bi-check-circle-fill';
            titulo.textContent = 'Sincronização concluída!';
            msg.textContent = totalGeral.toLocaleString('pt-BR') + ' anúncios atualizados. Recarregando...';
            // Tira o ?sincronizar=ID da URL pra nao sincronizar de novo
            // a cada recarregamento.
            var destino = new URL(window.location.href);
            destino.searchParams.delete('sincronizar');
            setTimeout(function () { window.location.href = destino.toString(); }, 1200);
        }).catch(function (erro) {
            rodando = false;
            painel.classList.add('erro');
            icone.className = 'bi bi-exclamation-triangle-fill';
            titulo.textContent = 'A sincronização parou';
            msg.textContent = erro.message + ' Os anúncios já trazidos foram mantidos - tente de novo em instantes.';
            document.querySelectorAll('[data-sync-conta], [data-sync-todas]').forEach(function (b) { b.disabled = false; });
        });
    }

    document.querySelectorAll('[data-sync-conta]').forEach(function (botao) {
        botao.addEventListener('click', function () {
            iniciar([{ id: botao.getAttribute('data-sync-conta'), nome: botao.getAttribute('data-sync-nome') }]);
        });
    });

    document.querySelectorAll('[data-sync-todas]').forEach(function (botao) {
        botao.addEventListener('click', function () { iniciar(contas); });
    });

    var auto = painel.getAttribute('data-sync-auto');

    if (auto) {
        var conta = contas.filter(function (c) { return String(c.id) === auto; })[0];

        if (conta) {
            iniciar([conta]);
        }
    }
})();
