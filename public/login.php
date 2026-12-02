<?php
/**
 * ============================================================================
 * login.php — VERIFICACIÓN SEGURA DE CREDENCIALES
 * Integrante 3 · Ítem 10.6 · Seguridad en aplicaciones web
 * ============================================================================
 *
 * QUÉ HACE ESTE ARCHIVO
 *   1. Recibe correo y contraseña por POST.
 *   2. Valida el token CSRF.
 *   3. Busca al usuario con una sentencia preparada PDO.
 *   4. Compara la contraseña con password_verify().
 *   5. Migra el hash si password_needs_rehash() lo indica.
 *   6. Regenera el ID de sesión para evitar Session Fixation.
 *   7. Cierra la sesión (POST con CSRF) desde las pantallas públicas.
 *
 * FUNCIONES QUE EXIGE LA GUÍA
 *   - $pdo->prepare() + execute()
 *   - password_verify($passwordIngresado, $hashBD)
 *   - password_needs_rehash($hashBD, PASSWORD_DEFAULT)
 *   - session_regenerate_id(true)
 *
 * CAPAS DE SEGURIDAD (diapositiva 38: defensa en profundidad)
 *   - Token CSRF ....................................... diapositiva 32
 *   - Consulta preparada contra SQL Injection .......... diapositiva 25
 *   - Verificación de hash en tiempo constante ......... diapositiva 26
 *   - Rehash transparente .............................. diapositiva 26
 *   - Sesión nueva tras autenticar ..................... diapositiva 24
 *   - Límite de intentos contra fuerza bruta ........... diapositivas 26/35
 *   - Mensaje genérico contra user enumeration
 *   - Cierre de sesión solo por POST con token CSRF
 *
 * GUION PARA LA EXPOSICIÓN (estos comentarios NO se ven en el navegador)
 *   [EXPO-1] "Buscamos con consulta preparada: el correo no se concatena."
 *   [EXPO-2] "password_verify lee algoritmo, costo y salt del propio hash y
 *              compara en tiempo constante (resiste timing attacks)."
 *   [EXPO-3] "password_needs_rehash migra hashes antiguos sin romper cuentas."
 *   [EXPO-4] "session_regenerate_id(true) evita Session Fixation."
 *   [EXPO-5] "Mensaje genérico para no revelar si el correo existe."
 *   [EXPO-6] "Límite de intentos para frenar fuerza bruta."
 * ============================================================================
 */

// ---------------------------------------------------------------------------
// 1) DEPENDENCIAS Y SESIÓN
// conexion.php incluye config.php, que inicia la sesión con:
//   - use_strict_mode: rechaza IDs de sesión inventados,
//   - cookie HttpOnly: JavaScript no puede leer la cookie,
//   - SameSite=Lax: reduce el envío de la cookie en CSRF,
//   - secure: solo si el sitio corre sobre HTTPS.
// No llamamos session_start() antes para no desactivar ese endurecimiento.
// ---------------------------------------------------------------------------
require dirname(__DIR__) . '/src/conexion.php'; // equivalente a: require 'conexion.php';

// ---------------------------------------------------------------------------
// 2) TOKEN CSRF (diapositiva 32)
// 32 bytes aleatorios = 64 caracteres hexadecimales.
// Se guarda en la sesión y se compara con hash_equals (tiempo constante).
// ---------------------------------------------------------------------------
if (empty($_SESSION['seguro_csrf'])) {
    $_SESSION['seguro_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['seguro_csrf'];

// ---------------------------------------------------------------------------
// 3) CONTROL DE FUERZA BRUTA (diapositivas 26/35)
// Se permite un máximo de 5 fallos; al llegar al límite se bloquea 5 minutos.
// El estado vive en la sesión para no añadir tablas ni afectar al resto de la app.
// ---------------------------------------------------------------------------
$maxIntentos    = 5; // Fallos permitidos antes del bloqueo.
$minutosBloqueo = 5; // Duración del bloqueo en minutos.

if (!isset($_SESSION['seguro_intentos'])) {
    $_SESSION['seguro_intentos'] = ['fallos' => 0, 'bloqueado_hasta' => 0];
}
// Referencia: los cambios en $intentos se guardan directamente en la sesión.
$intentos = &$_SESSION['seguro_intentos'];

// Variables de salida para la vista.
$mensaje = '';    // Mensaje de éxito o error.
$exito   = false; // true = credenciales correctas.
$icono   = '';    // Ícono decorativo del mensaje (se oculta a lectores de pantalla).

// ---------------------------------------------------------------------------
// 3.1) CIERRE DE SESIÓN (POST con accion=salir)
// Solo por POST y con token CSRF: así otro sitio no puede cerrar la sesión de la
// persona con un simple enlace. Se vacía TODA la sesión y se regenera el ID, de
// modo que la cookie anterior deja de servir; el token CSRF se vuelve a crear.
// Las pantallas públicas (index, pedido, reservar) envían este formulario.
// ---------------------------------------------------------------------------
$esSalir = $_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['accion'] ?? '') === 'salir';
if ($esSalir) {
    if (hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['seguro_csrf'] = bin2hex(random_bytes(32));
        $csrfToken = $_SESSION['seguro_csrf'];
        $exito   = true;
        $mensaje = 'Cerraste tu sesión.';
    } else {
        http_response_code(403);
        $mensaje = 'Tu sesión venció o la solicitud no es válida. Recarga la página.';
    }
}

// ---------------------------------------------------------------------------
// 4) PROCESAMIENTO DEL FORMULARIO
// Solo se ejecuta cuando llega por POST, no al abrir la página.
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$esSalir) {

    // 4.1) Validación del token CSRF.
    // Sin token válido no se consulta la base de datos ni se procesa el login.
    // Si la sesión venció (token distinto) se responde 403 y se vuelve a mostrar el
    // formulario con un aviso claro y el token vigente, en lugar de una página en blanco.
    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        $mensaje = 'Tu sesión venció o la solicitud no es válida. Vuelve a enviar el formulario.';

    // 4.2) ¿La sesión está bloqueada por demasiados fallos?
    } elseif ($intentos['bloqueado_hasta'] > time()) {
        $restante = $intentos['bloqueado_hasta'] - time();
        $mensaje = 'Demasiados intentos fallidos. Espera '
                 . (int)ceil($restante / 60) . ' minuto(s).';
    } else {

        // -------------------------------------------------------------------
        // 5) LECTURA DE ENTRADA
        // trim() limpia espacios accidentales del correo.
        // La contraseña se lee sin transformar: debe coincidir exactamente
        // con la que se usó al generar el hash.
        // -------------------------------------------------------------------
        $email = trim((string)($_POST['email'] ?? ''));
        $passwordIngresado = (string)($_POST['password'] ?? '');

        // -------------------------------------------------------------------
        // 6) CONSULTA PREPARADA (diapositiva 25)
        // El correo viaja como parámetro :email, nunca concatenado al SQL.
        // Aunque el usuario escriba ' OR '1'='1, PDO lo trata como texto.
        // LIMIT 1 evita recorrer toda la tabla y devuelve como máximo una fila.
        // -------------------------------------------------------------------
        $stmt = $pdo->prepare('SELECT id, email, password FROM usuarios WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        $usuario = $stmt->fetch(PDO::FETCH_ASSOC); // array con la fila o false

        // -------------------------------------------------------------------
        // 7) VERIFICACIÓN DEL HASH (diapositiva 26)
        // password_verify() hace tres cosas:
        //   1. lee el algoritmo y el costo del prefijo ($2y$10$),
        //   2. extrae el salt de 22 caracteres incrustado en el hash,
        //   3. vuelve a hashear la clave ingresada y compara en tiempo constante.
        // Por eso no hace falta una columna aparte para el salt y por eso
        // un hash MD5 jamás pasaría esta verificación.
        // -------------------------------------------------------------------
        if ($usuario && password_verify($passwordIngresado, $usuario['password'])) {

            // 7.1) REHASH TRANSPARENTE.
            // Si una versión futura de PHP cambia PASSWORD_DEFAULT (por ejemplo,
            // a Argon2id o a un costo mayor), el hash guardado quedará "antiguo".
            // Aprovechamos que ahora tenemos la clave en texto para regenerarlo
            // con los parámetros actuales, sin obligar al usuario a cambiarla.
            if (password_needs_rehash($usuario['password'], PASSWORD_DEFAULT)) {
                $nuevoHash = password_hash($passwordIngresado, PASSWORD_DEFAULT);
                $upd = $pdo->prepare('UPDATE usuarios SET password = :hash WHERE id = :id');
                $upd->execute([':hash' => $nuevoHash, ':id' => $usuario['id']]);
            }

            // 7.2) SESIÓN SEGURA (diapositiva 24).
            // El ID anterior pudo ser fijado por un atacante (Session Fixation).
            // true = destruye la sesión anterior y crea un ID nuevo.
            session_regenerate_id(true);
            $_SESSION['user_id'] = $usuario['id'];
            $_SESSION['email']   = $usuario['email'];

            // 7.3) ROTACIÓN DE TOKEN Y REINICIO DEL CONTADOR.
            // El token CSRF anterior ya se usó; se genera uno nuevo.
            // También se borra el contador de fallos porque el login fue exitoso.
            $_SESSION['seguro_csrf'] = bin2hex(random_bytes(32));
            $csrfToken = $_SESSION['seguro_csrf'];
            unset($_SESSION['seguro_intentos']);

            $exito   = true;
            $mensaje = 'Inicio de sesión exitoso.';
            $icono   = '✅';
        } else {
            // -----------------------------------------------------------------
            // 8) LOGIN FALLIDO
            // Mensaje genérico: no revelamos si falló el correo o la contraseña.
            // Así evitamos que un atacante enumere qué cuentas existen.
            // -----------------------------------------------------------------
            $intentos['fallos']++;

            if ($intentos['fallos'] >= $maxIntentos) {
                // Se alcanzó el límite: bloquear temporalmente y reiniciar el contador.
                $intentos['bloqueado_hasta'] = time() + ($minutosBloqueo * 60);
                $intentos['fallos'] = 0;
                $mensaje = 'Demasiados intentos fallidos. Espera ' . $minutosBloqueo . ' minutos.';
            } else {
                $mensaje = 'Credenciales incorrectas.';
                $icono   = '❌';
            }
        }
    }
}

// ¿Hay una cuenta con sesión iniciada? (también al volver a abrir login.php estando dentro).
$logueado = !empty($_SESSION['user_id']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Iniciar sesión — Ayuki · Grupo 6</title>
    <style>
        /* Estilos solo visuales; no intervienen en la seguridad. */
        body{font-family:system-ui,sans-serif;background:#FAF6EE;color:#1C1918;padding:2rem}
        .card{max-width:480px;margin:auto;background:#fff;padding:1.6rem;border-radius:12px;border:1px solid #ddd;box-shadow:0 8px 24px #0002}
        h1{font-size:1.3rem;margin-top:0}
        label{display:block;font-size:.85rem;margin-top:1rem}
        input{width:100%;box-sizing:border-box;padding:.65rem;margin-top:.3rem;border:1px solid #767676;border-radius:6px;font-size:1rem}
        button{margin-top:1.2rem;width:100%;padding:.75rem;min-height:44px;background:#C05041;color:#fff;border:0;border-radius:6px;font-weight:bold;font-size:1rem;cursor:pointer}
        .btnsec{background:#fff;color:#8f2d29;border:2px solid #C05041}
        .ok{color:#176b3a;background:#e8f7ee;padding:.7rem;border-radius:6px}
        .err{color:#9b1c1c;background:#fdecec;padding:.7rem;border-radius:6px}
        .btnlink{display:block;margin-top:1rem;padding:.7rem;min-height:44px;box-sizing:border-box;border:1px solid #C05041;border-radius:6px;text-align:center;font-weight:bold;color:#8f2d29;text-decoration:none}
        a{font-size:.85rem;color:#a43f3a}
        a:focus-visible,button:focus-visible,input:focus-visible,[tabindex="-1"]:focus-visible{outline:3px solid #8f2d29;outline-offset:2px}
        .volver{display:inline-block;padding:.6rem .4rem;color:#666}
    </style>
</head>
<body>
<main class="card" id="contenido">
    <h1>Iniciar sesión <small style="font-size:.7rem;color:#666" aria-hidden="true">· password_verify()</small></h1>
    <p style="font-size:.85rem;color:#555;margin-top:.4rem">Entra con tu correo y contraseña. Si aún no tienes cuenta, puedes crearla en un minuto.</p>

    <?php /* Mensaje de éxito (verde) o error (rojo), escapado contra XSS. Es una región de estado/alerta. */ ?>
    <?php if ($mensaje !== ''): ?>
        <p class="<?= $exito ? 'ok' : 'err' ?>" role="<?= $exito ? 'status' : 'alert' ?>" tabindex="-1" data-mensaje><?php if ($icono !== ''): ?><span aria-hidden="true"><?= $icono ?></span> <?php endif; ?><?= htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <?php if ($logueado): ?>
        <?php /* Con sesión iniciada no se vuelve a pedir la contraseña: se ofrece continuar o cerrar sesión. */ ?>
        <p style="font-size:.9rem">Sesión iniciada como <strong><?= htmlspecialchars((string)($_SESSION['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>.</p>
        <a class="btnlink" href="index.php">Continuar en el sitio</a>
        <form method="POST" action="login.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="accion" value="salir">
            <button type="submit" class="btnsec">Cerrar sesión</button>
        </form>
    <?php else: ?>
        <form method="POST" action="login.php">
            <?php /* Token CSRF oculto: se compara con el de la sesión en el servidor. */ ?>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

            <?php /* type="email" valida el formato en el navegador; el servidor lo usa como parámetro PDO. */ ?>
            <label>Correo electrónico
                <input type="email" name="email" required autocomplete="username" inputmode="email" placeholder="carlos@test.com">
            </label>

            <?php /* La contraseña viaja por POST y nunca se muestra en la URL. */ ?>
            <label>Contraseña
                <input type="password" name="password" required autocomplete="current-password" placeholder="Tu contraseña">
            </label>

            <button type="submit">Iniciar sesión</button>
        </form>

        <p style="text-align:center;font-size:.85rem;color:#555;margin-top:1.3rem;padding-top:1rem;border-top:1px solid #e5e5e5">¿No tienes cuenta?</p>
        <a class="btnlink" href="registro.php">Crear cuenta</a>
    <?php endif; ?>
    <p style="text-align:center;font-size:.8rem;margin-top:.9rem"><a class="volver" href="index.php">← Volver al inicio</a></p>
</main>
<script>
    // Tras enviar el formulario la página se recarga: se lleva el foco al mensaje para que lo lean los lectores de pantalla.
    (function () { var m = document.querySelector('[data-mensaje]'); if (m) m.focus(); })();
</script>
</body>
</html>
