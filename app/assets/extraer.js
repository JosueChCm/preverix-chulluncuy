// Pantalla Extraer afirmaciones: evita envíos dobles y avisa mientras se espera.
(function () {
    var formulario = document.querySelector('[data-extraer]');
    if (!formulario) { return; }
    var boton = formulario.querySelector('[data-extraer-boton]');
    var estado = formulario.querySelector('[data-extraer-estado]');
    var textoBoton = boton.textContent;

    formulario.addEventListener('submit', function (evento) {
        if (boton.disabled) { evento.preventDefault(); return; }
        boton.disabled = true;
        boton.setAttribute('aria-busy', 'true');
        estado.textContent = 'Analizando texto fuente…';
    });

    // Al volver con el botón Atrás el navegador puede restaurar la página con el botón desactivado.
    window.addEventListener('pageshow', function () {
        boton.disabled = false;
        boton.removeAttribute('aria-busy');
        boton.textContent = textoBoton;
        estado.textContent = '';
    });
})();
