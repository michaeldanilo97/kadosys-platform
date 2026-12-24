/* Aplica o fundo e o ponteiro escolhidos antes de desenhar a pagina (para nao piscar). */
(function () {
    'use strict';
    var h = document.documentElement;
    function ler(k) { try { return localStorage.getItem('alelupi:' + k); } catch (e) { return null; } }
    function automatico() {
        var d = new Date(), m = d.getMonth() + 1, dia = d.getDate(), hora = d.getHours();
        if (m === 12 || (m === 1 && dia <= 6)) { return 'natal'; }
        return hora >= 19 || hora < 6 ? 'noite' : 'sol';
    }
    window.AlelupiTema = {
        aplicar: function (t) {
            var real = !t || t === 'auto' ? automatico() : t;
            h.setAttribute('data-tema', real);
            h.classList.toggle('escuro', real === 'natal' || real === 'noite' || real === 'mar');
            return real;
        },
        ponteiro: function (p) { h.setAttribute('data-ponteiro', p || 'varinha'); }
    };
    h.classList.add('js');
    if (ler('efeitos') === '0') { h.classList.add('sem-efeitos'); }
    window.AlelupiTema.aplicar(ler('tema'));
    window.AlelupiTema.ponteiro(ler('ponteiro'));
})();
