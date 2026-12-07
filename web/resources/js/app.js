import Alpine from 'alpinejs';

window.Alpine = Alpine;

// Light, dark or follow the system. The head script in layouts/head.blade.php applies it before first paint.
Alpine.store('theme', {
    mode: localStorage.getItem('tt-theme') || 'system',
    apply() {
        const dark = this.mode === 'dark' || (this.mode === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.dataset.theme = dark ? 'dark' : 'light';
    },
    cycle() {
        this.mode = { system: 'light', light: 'dark', dark: 'system' }[this.mode];
        localStorage.setItem('tt-theme', this.mode);
        this.apply();
    },
});
matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => Alpine.store('theme').apply());

Alpine.start();
