(() => {
    const sizes = [18, 20, 22];
    const key = 'iscp.reading-size';
    let size = 18;
    try {
        const saved = Number(localStorage.getItem(key));
        if (sizes.includes(saved)) size = saved;
    } catch (_) { /* Reading controls also work without browser storage. */ }
    const render = () => {
        document.documentElement.style.setProperty('--reading-size', `${size}px`);
        document.querySelectorAll('[data-reading-value]').forEach(el => { el.value = `${size}`; });
        document.querySelectorAll('[data-reading-smaller]').forEach(el => { el.disabled = size === 18; });
        document.querySelectorAll('[data-reading-larger]').forEach(el => { el.disabled = size === 22; });
    };
    render();
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[data-reading-smaller], [data-reading-larger]').forEach(button => {
            button.addEventListener('click', () => {
                size = sizes[Math.max(0, Math.min(2, sizes.indexOf(size) + (button.hasAttribute('data-reading-larger') ? 1 : -1)))];
                render();
                try { localStorage.setItem(key, String(size)); } catch (_) { /* Keep the current selection for this page. */ }
            });
        });
        render();
    });
})();
