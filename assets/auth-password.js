// Add controls only when the browser can operate them. Native forms work without this script.
(() => {
    const conceal = [];
    document.querySelectorAll('.auth-form input[type="password"]').forEach(input => {
        const field = document.createElement('div');
        field.className = 'auth-password';
        input.before(field);
        const button = document.createElement('button');
        button.type = 'button';
        button.setAttribute('aria-controls', input.id);
        const label = input.name === 'password_confirm' ? 'password confirmation' : 'password';
        const display = visible => {
            input.type = visible ? 'text' : 'password';
            button.textContent = visible ? 'Hide' : 'Show';
            button.setAttribute('aria-label', button.textContent + ' ' + label);
        };
        button.addEventListener('click', () => display(input.type === 'password'));
        field.append(input, button);
        display(false);
        conceal.push(() => display(false));
    });
    const hide = () => conceal.forEach(reset => reset());
    window.addEventListener('pagehide', hide);
    document.addEventListener('visibilitychange', () => { if (document.hidden) hide(); });
})();
