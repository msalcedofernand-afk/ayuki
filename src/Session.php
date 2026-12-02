<?php

// ============================================================================
// INTEGRANTE 3 — ENDURECIMIENTO DE SESIÓN (diapositiva 24)
// ============================================================================
// Esta capa complementa el hash de contraseñas: aunque la clave sea segura,
// una cookie de sesión mal protegida permitiría robar la sesión ya iniciada.
//
// session_status() === PHP_SESSION_NONE evita el aviso "session already active"
// cuando otro archivo ya inició la sesión (por ejemplo, admin.php).
// ============================================================================
if (session_status() === PHP_SESSION_NONE) {

    // use_strict_mode: el servidor rechaza un ID de sesión que él no generó.
    // Esto mitiga Session Fixation (el atacante no puede imponer un ID).
    ini_set('session.use_strict_mode', '1');

    // use_only_cookies: prohíbe aceptar el ID de sesión por URL (?PHPSESSID=...).
    // Así el ID no queda en el historial, en logs ni en enlaces compartidos.
    ini_set('session.use_only_cookies', '1');

    // Parámetros de la cookie de sesión.
    session_set_cookie_params([
        'lifetime' => 0,      // Sesión de navegador: expira al cerrar la pestaña.
        'path'     => '/',    // Disponible para todo el sitio.
        'httponly' => true,   // JavaScript no puede leer la cookie (mitiga XSS).
        'samesite' => 'Lax',  // No se envía en peticiones cruzadas (mitiga CSRF).
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        // secure = true solo si el sitio corre sobre HTTPS; en XAMPP local es false.
    ]);

    // Crea la sesión con los parámetros anteriores ya aplicados.
    session_start();
}
