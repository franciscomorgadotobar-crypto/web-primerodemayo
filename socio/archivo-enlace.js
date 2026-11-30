/* Copia el enlace privado solo mediante una acción explícita del usuario. */
document.addEventListener('click', async function(e) {
    const b = e.target.closest('[data-copiar-enlace]');
    if (!b) return;
    const link = b.dataset.copiarEnlace;
    try {
        await navigator.clipboard.writeText(link);
        const original = b.textContent;
        b.textContent = 'Enlace copiado';
        b.disabled = true;
        setTimeout(function(){ b.textContent = original; b.disabled = false; }, 1800);
    } catch (err) {
        window.prompt('Copia este enlace para compartirlo con la organización:', link);
    }
});
