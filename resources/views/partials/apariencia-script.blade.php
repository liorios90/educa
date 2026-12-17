<script>
    (() => {
        const raiz = document.documentElement;
        const modo = raiz.dataset.apariencia || 'sistema';
        const sistema = window.matchMedia('(prefers-color-scheme: dark)');

        const aplicar = () => {
            const oscuro = modo === 'oscuro' || (modo === 'sistema' && sistema.matches);
            raiz.classList.toggle('dark', oscuro);
            raiz.style.colorScheme = oscuro ? 'dark' : 'light';
        };

        aplicar();
        sistema.addEventListener('change', () => {
            if (modo === 'sistema') {
                aplicar();
            }
        });
    })();
</script>
