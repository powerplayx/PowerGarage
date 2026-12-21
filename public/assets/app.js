(() => {
    'use strict';

    const sidebar = document.getElementById('sidebar');
    const openBtn = document.querySelector('[data-sidebar-toggle]');
    const closeBtn = document.querySelector('[data-sidebar-close]');

    const setSidebar = (open) => {
        if (!sidebar) return;
        sidebar.classList.toggle('is-open', open);
        document.body.classList.toggle('nav-open', open);
        if (openBtn) openBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    };

    if (openBtn) {
        openBtn.setAttribute('aria-expanded', 'false');
        openBtn.addEventListener('click', () => setSidebar(!sidebar.classList.contains('is-open')));
    }
    if (closeBtn) closeBtn.addEventListener('click', () => setSidebar(false));

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') setSidebar(false);
    });

    // Dismissible flash messages
    document.querySelectorAll('[data-dismiss]').forEach((button) => {
        button.addEventListener('click', () => {
            const flash = button.closest('.flash');
            if (flash) flash.remove();
        });
    });

    // Confirm destructive submits
    document.addEventListener('submit', (event) => {
        const form = event.target instanceof HTMLFormElement ? event.target : null;
        if (!form) return;
        const message = form.dataset.confirm;
        if (message && !window.confirm(message)) {
            event.preventDefault();
        }
    });

    // Light/dark theme: saved in both a cookie (so the server renders the right
    // theme before paint) and localStorage (as a browser-side fallback).
    const root = document.documentElement;
    const themeButtons = () => document.querySelectorAll('[data-theme-toggle]');
    const currentTheme = () => (root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light');

    const syncThemeButtons = () => {
        const dark = currentTheme() === 'dark';
        themeButtons().forEach((button) => {
            const action = dark
                ? (button.dataset.actionLight || 'Switch to light theme')
                : (button.dataset.actionDark || 'Switch to dark theme');
            button.setAttribute('aria-label', action);
            button.setAttribute('aria-pressed', dark ? 'true' : 'false');
            button.setAttribute('title', action);
            const label = button.querySelector('[data-theme-label]');
            if (label) {
                label.textContent = dark
                    ? (button.dataset.labelLight || 'Light theme')
                    : (button.dataset.labelDark || 'Dark theme');
            }
        });
    };

    const setTheme = (theme) => {
        root.setAttribute('data-theme', theme);
        try {
            window.localStorage.setItem('pg_theme', theme);
        } catch (error) {
            // localStorage can be unavailable in privacy modes; the cookie still works.
        }
        document.cookie = 'pg_theme=' + theme + '; path=/; max-age=31536000; SameSite=Lax';
        syncThemeButtons();
    };

    themeButtons().forEach((button) => {
        button.addEventListener('click', () => {
            setTheme(currentTheme() === 'dark' ? 'light' : 'dark');
        });
    });
    syncThemeButtons();

    // Buttons that open the browser print dialog
    document.querySelectorAll('[data-print]').forEach((button) => {
        button.addEventListener('click', () => window.print());
    });
})();
