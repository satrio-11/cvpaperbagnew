(() => {
    const sizes = [16, 18, 20, 22];
    const key = 'iscp.reading-size';
    let size = 18;
    try {
        const saved = Number(localStorage.getItem(key));
        if (sizes.includes(saved)) size = saved;
    } catch (_) { /* Reading controls also work without browser storage. */ }
    const applySize = () => {
        document.documentElement.style.setProperty('--reading-size', `${size}px`);
    };
    applySize();

    document.addEventListener('DOMContentLoaded', () => {
        const smaller = document.querySelectorAll('[data-reading-smaller]');
        const larger = document.querySelectorAll('[data-reading-larger]');
        const values = document.querySelectorAll('[data-reading-value]');

        const render = () => {
            applySize();
            values.forEach(output => { output.value = String(size); });
            smaller.forEach(button => { button.disabled = size === sizes[0]; });
            larger.forEach(button => { button.disabled = size === sizes.at(-1); });
        };
        const changeSize = (step) => {
            const next = sizes[sizes.indexOf(size) + step];
            if (next === undefined) return;
            size = next;
            render();
            try { localStorage.setItem(key, String(size)); } catch (_) { /* Keep the current selection for this page. */ }
        };

        smaller.forEach(button => {
            button.addEventListener('click', () => changeSize(-1));
        });
        larger.forEach(button => {
            button.addEventListener('click', () => changeSize(1));
        });
        render();
    });
})();
