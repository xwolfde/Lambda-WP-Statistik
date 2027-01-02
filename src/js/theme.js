(function applyTheme() {
    let theme;
    try {
        theme = localStorage.getItem('lambda-theme');
    } catch {
        // Use the system preference when storage is disabled.
    }
    if (theme !== 'dark' && theme !== 'light') {
        theme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }
    document.documentElement.classList.toggle('dark', theme === 'dark');
    document.querySelector('meta[name="color-scheme"]').content = theme;
})();
