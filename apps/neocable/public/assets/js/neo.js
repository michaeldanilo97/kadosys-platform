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
