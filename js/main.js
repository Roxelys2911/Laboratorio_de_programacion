/**
 * js/main.js
 * Control de inactividad de 120 segundos y utilidades simples de validación
 */

(function () {
    'use strict';

    // Tiempo límite de inactividad: 120 segundos (2 minutos)
    const TIEMPO_LIMITE_MS = 120 * 1000;
    let temporizadorInactividad;

    function reiniciarTemporizador() {
        clearTimeout(temporizadorInactividad);
        temporizadorInactividad = setTimeout(function () {
            // Cerrar sesión en el servidor primero para evitar rebotes al volver al login
            window.location.href = 'logout.php?motivo=timeout';
        }, TIEMPO_LIMITE_MS);
    }

    // Registrar eventos de interacción para reiniciar el temporizador
    const eventos = ['mousemove', 'mousedown', 'keydown', 'scroll', 'touchstart', 'click'];
    eventos.forEach(function (evento) {
        window.addEventListener(evento, reiniciarTemporizador, { passive: true });
    });

    // Iniciar temporizador al cargar la página
    reiniciarTemporizador();
})();
