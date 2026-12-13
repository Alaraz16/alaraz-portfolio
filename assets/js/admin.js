const sidebar = document.querySelector('.sidebar');
const sidebarToggle = document.querySelector('.sidebar-menu-toggle');

if (sidebar && sidebarToggle) {
    sidebarToggle.addEventListener('click', () => {
        const isOpen = sidebarToggle.getAttribute('aria-expanded') === 'true';
        sidebarToggle.setAttribute('aria-expanded', String(!isOpen));
        sidebar.classList.toggle('mobile-open', !isOpen);
    });

    sidebar.querySelectorAll('.side-nav a').forEach((link) => {
        link.addEventListener('click', () => {
            sidebarToggle.setAttribute('aria-expanded', 'false');
            sidebar.classList.remove('mobile-open');
        });
    });
}

document.querySelectorAll('.password-toggle').forEach((toggle) => {
    toggle.addEventListener('click', () => {
        const input = document.getElementById(toggle.getAttribute('aria-controls'));
        if (!input) return;

        const isVisible = input.type === 'text';
        input.type = isVisible ? 'password' : 'text';
        toggle.textContent = isVisible ? 'Show' : 'Hide';
        toggle.setAttribute('aria-pressed', String(!isVisible));
    });
});

document.querySelectorAll('[data-upload-input]').forEach((input) => {
    const info = input.parentElement.querySelector('.upload-file-info');
    const maxBytes = Number(input.dataset.maxBytes);
    if (!info || !Number.isFinite(maxBytes)) return;

    input.addEventListener('change', () => {
        const file = input.files && input.files[0];
        input.setCustomValidity('');
        info.classList.remove('is-error');
        if (!file) {
            info.textContent = '';
            return;
        }

        const size = file.size < 1024 * 1024
            ? `${(file.size / 1024).toFixed(1)} KB`
            : `${(file.size / (1024 * 1024)).toFixed(1)} MB`;
        info.textContent = `${file.name} · ${size}`;
        if (file.size > maxBytes) {
            const message = `This file is larger than the ${Math.round(maxBytes / (1024 * 1024))} MB maximum.`;
            input.setCustomValidity(message);
            info.textContent += ` — ${message}`;
            info.classList.add('is-error');
        }
    });
});
