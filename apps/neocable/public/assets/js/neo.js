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
