/*
 * PREVERIX - menú móvil y submenús (rediseno-interfaz-preverix.md §7).
 * Solo interfaz: no envía datos ni modifica la página fuera del menú.
 */
(function () {
    'use strict';

    var cuerpo = document.body;
    var lateral = document.getElementById('lateral');
    var botonAbrir = document.querySelector('[data-menu-abrir]');
    var movil = window.matchMedia('(max-width: 899px)');

    // --- Submenús: despliegue con animación de altura (CSS) ---
    document.querySelectorAll('[data-submenu]').forEach(function (boton) {
        boton.addEventListener('click', function () {
            var grupo = boton.closest('.grupo');
            var abierto = grupo.classList.toggle('abierto');
            boton.setAttribute('aria-expanded', abierto ? 'true' : 'false');
        });
    });

    if (!lateral || !botonAbrir) {
        return;
    }

    // --- Panel móvil ---
    function abrirMenu() {
        cuerpo.classList.add('menu-abierto');
        botonAbrir.setAttribute('aria-expanded', 'true');
        var primero = lateral.querySelector('a, button');
        if (primero) {
            primero.focus();
        }
    }

    function cerrarMenu(devolverFoco) {
        if (!cuerpo.classList.contains('menu-abierto')) {
            return;
        }
        cuerpo.classList.remove('menu-abierto');
        botonAbrir.setAttribute('aria-expanded', 'false');
        if (devolverFoco) {
            botonAbrir.focus();
        }
    }

    botonAbrir.addEventListener('click', abrirMenu);

    // Se cierra con la capa oscura o con el botón Cerrar.
    document.querySelectorAll('[data-menu-cerrar]').forEach(function (el) {
        el.addEventListener('click', function () { cerrarMenu(true); });
    });

    // Se cierra con la tecla Escape.
    document.addEventListener('keydown', function (evento) {
        if (evento.key === 'Escape') {
            cerrarMenu(true);
        }
    });

    // Se cierra al elegir una opción.
    lateral.addEventListener('click', function (evento) {
        if (evento.target.closest('a') && movil.matches) {
            cerrarMenu(false);
        }
    });

    // Al pasar a escritorio, el panel deja de estar abierto.
    movil.addEventListener('change', function () {
        if (!movil.matches) {
            cerrarMenu(false);
        }
    });
})();
