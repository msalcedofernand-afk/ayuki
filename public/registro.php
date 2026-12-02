<?php
/**
 * ============================================================================
 * registro.php — REGISTRO SEGURO DE USUARIOS
 * Integrante 3 · Ítem 10.6 · Seguridad en aplicaciones web
 * ============================================================================
 *
 * QUÉ HACE ESTE ARCHIVO
 *   1. Muestra el formulario de registro.
 *   2. Valida el correo y la contraseña.
 *   3. Convierte la contraseña en un hash Bcrypt con salt aleatorio.
 *   4. Guarda el hash con una sentencia preparada PDO.
 *
 * FUNCIONES QUE EXIGE LA GUÍA
 *   - filter_var(..., FILTER_VALIDATE_EMAIL)
 *   - password_hash($password, PASSWORD_DEFAULT)
 *   - $pdo->prepare() + execute()
 *
 * CAPAS DE SEGURIDAD (diapositiva 38: defensa en profundidad)
 *   - Validación de entrada ............................ diapositiva 43
 *   - Hash + salt + key stretching ..................... diapositiva 26
 *   - Consulta preparada contra SQL Injection .......... diapositiva 25
 *   - Token CSRF ....................................... diapositiva 32
 *   - Escape de salida con htmlspecialchars ............ contra XSS
 *
 * GUION PARA LA EXPOSICIÓN (estos comentarios NO se ven en el navegador)
 *   [EXPO-1] "Validamos el correo y exigimos entre 8 y 72 caracteres."
 *   [EXPO-2] "password_hash con PASSWORD_DEFAULT genera un salt aleatorio
 *              único y aplica key stretching; la clave original no se guarda."
 *   [EXPO-3] "La sentencia preparada separa el SQL de los datos: mitiga
 *              inyección SQL."
 *   [EXPO-4] "El token CSRF impide que otro sitio envíe este formulario."
 *   [EXPO-5] "Solo mostramos el prefijo del hash como evidencia, nunca el hash."
 * ============================================================================
 */

// ---------------------------------------------------------------------------
// 1) DEPENDENCIAS
// conexion.php incluye config.php, que:
//   - inicia la sesión con cookie HttpOnly y SameSite=Lax,
//   - crea la conexión PDO con ERRMODE_EXCEPTION y charset utf8mb4.
// Por eso aquí ya existen $_SESSION y $pdo.
// ---------------------------------------------------------------------------
require dirname(__DIR__) . '/src/conexion.php'; // equivalente a: require 'conexion.php';

// Evidencia académica (Captura 5): muestra el prefijo del hash tras registrar.
// Desactivada por defecto: la persona solo ve que su cuenta se creó.
$mostrarEvidenciaHash = false;

// ---------------------------------------------------------------------------
// 2) VARIABLES DE ESTADO
// $errores guarda los mensajes que se mostrarán al usuario.
// $mensajeOk queda vacío hasta que el registro termine correctamente.
// ---------------------------------------------------------------------------
$errores = [];
$mensajeOk = '';

// ---------------------------------------------------------------------------
// 3) TOKEN CSRF (diapositiva 32)
// Se genera una sola vez por sesión:
//   random_bytes(32) -> 32 bytes criptográficamente seguros -> 64 hex.
// No se usa rand() ni uniqid() porque no son seguros para tokens.
// ---------------------------------------------------------------------------
if (empty($_SESSION['seguro_csrf'])) {
    $_SESSION['seguro_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['seguro_csrf'];

// ---------------------------------------------------------------------------
// 4) PROCESAMIENTO DEL FORMULARIO
// Solo se ejecuta cuando el formulario llega por POST, no al abrir la página.
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 4.1) Validación del token CSRF.
    // hash_equals compara en tiempo constante: evita timing attacks.
    // Si el token no coincide, se responde 403 y no se toca la base de datos.
    // Si la sesión venció se vuelve a mostrar el formulario con un aviso claro y el token
    // vigente, en lugar de una página en blanco.
    $csrfValido = hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''));
    if (!$csrfValido) {
        http_response_code(403);
        $errores[] = 'Tu sesión venció o la solicitud no es válida. Vuelve a enviar el formulario.';
    }

    if ($csrfValido) {

        // -------------------------------------------------------------------
        // 5) VALIDACIÓN DE ENTRADA (diapositiva 43: validar y sanear)
        // -------------------------------------------------------------------

        // filter_var devuelve el correo normalizado o false si el formato es inválido.
        // trim() elimina espacios accidentales al inicio/final.
        $email = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);

        // La contraseña se lee tal cual: NO se recorta ni se transforma.
        // password_hash y password_verify deben recibir exactamente el mismo valor.
        $passwordPlano = (string)($_POST['password'] ?? '');

        if (!$email) {
            $errores[] = 'Correo electrónico no válido.';
        }

        // strlen() cuenta bytes. El mínimo de 8 es la política pedida por la guía.
        if (strlen($passwordPlano) < 8) {
            $errores[] = 'La contraseña debe tener al menos 8 caracteres.';
        }

        // Bcrypt solo considera los primeros 72 bytes. Si aceptáramos más,
        // dos contraseñas distintas podrían producir el mismo hash.
        if (strlen($passwordPlano) > 72) {
            $errores[] = 'La contraseña no debe superar los 72 caracteres.';
        }

        // -------------------------------------------------------------------
        // 6) HASH Y ALMACENAMIENTO
        // Solo se ejecuta si no hubo errores de validación.
        // -------------------------------------------------------------------
        if (!$errores) {
            try {
                // 6.1) HASH SEGURO (diapositiva 26).
                // password_hash() hace tres cosas:
                //   1. elige el algoritmo: PASSWORD_DEFAULT = Bcrypt en PHP 8.x;
                //   2. genera un salt aleatorio único de 128 bits por usuario;
                //   3. aplica key stretching (costo 10 por defecto).
                // Resultado: $2y$10$<22 chars salt><31 chars hash> = 60 caracteres.
                // La contraseña original NUNCA se guarda.
                $hashSeguro = password_hash($passwordPlano, PASSWORD_DEFAULT);

                // 6.2) CONSULTA PREPARADA (diapositiva 25).
                // prepare() compila la sentencia con los marcadores :email y :password.
                // execute() envía los valores por separado: PDO los trata como datos,
                // no como código SQL. Así una entrada como ' OR '1'='1 no altera la consulta.
                $stmt = $pdo->prepare('INSERT INTO usuarios (email, password) VALUES (:email, :password)');
                $stmt->execute([
                    ':email'    => $email,
                    ':password' => $hashSeguro, // se guarda el HASH, nunca el texto plano
                ]);

                // 6.3) EVIDENCIA VISUAL.
                // Solo mostramos el prefijo $2y$10$ para confirmar que se usó Bcrypt.
                // El hash completo se revisa en phpMyAdmin (Captura 5).
                $prefijo = substr($hashSeguro, 0, 7);
                $mensajeOk = $mostrarEvidenciaHash
                    ? 'Usuario registrado con almacenamiento seguro. Hash: '
                        . htmlspecialchars($prefijo . '...', ENT_QUOTES, 'UTF-8')
                    : 'Tu cuenta se creó correctamente. Ya puedes iniciar sesión.';
            } catch (PDOException $e) {
                // 6.4) MANEJO DE ERRORES.
                // Código SQLSTATE 23000 = violación de restricción UNIQUE
                // (el correo ya existe). No mostramos $e->getMessage() porque
                // revelaría nombres de tablas, columnas o rutas internas.
                $errores[] = $e->getCode() === '23000'
                    ? 'Ese correo ya está registrado.'
                    : 'No se pudo guardar el usuario. Inténtalo de nuevo.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Crear cuenta — Ayuki · Grupo 6</title>
    <style>
        /* Estilos solo visuales; no intervienen en la seguridad. */
        body{font-family:system-ui,sans-serif;background:#FAF6EE;color:#1C1918;padding:2rem}
        .card{max-width:480px;margin:auto;background:#fff;padding:1.6rem;border-radius:12px;border:1px solid #ddd;box-shadow:0 8px 24px #0002}
        h1{font-size:1.3rem;margin-top:0}
        label{display:block;font-size:.85rem;margin-top:1rem}
        input{width:100%;box-sizing:border-box;padding:.65rem;margin-top:.3rem;border:1px solid #767676;border-radius:6px;font-size:1rem}
        button{margin-top:1.2rem;width:100%;padding:.75rem;min-height:44px;background:#C05041;color:#fff;border:0;border-radius:6px;font-weight:bold;font-size:1rem;cursor:pointer}
        .ok{color:#176b3a;background:#e8f7ee;padding:.7rem;border-radius:6px}
        .err{color:#9b1c1c;background:#fdecec;padding:.7rem;border-radius:6px;margin:.5rem 0}
        .btnlink{display:block;margin-top:1rem;padding:.7rem;min-height:44px;box-sizing:border-box;border:1px solid #C05041;border-radius:6px;text-align:center;font-weight:bold;color:#8f2d29;text-decoration:none}
        a{font-size:.85rem;color:#a43f3a}
        a:focus-visible,button:focus-visible,input:focus-visible,[tabindex="-1"]:focus-visible{outline:3px solid #8f2d29;outline-offset:2px}
        .volver{display:inline-block;padding:.6rem .4rem;color:#666}
    </style>
</head>
<body>
<main class="card" id="contenido">
    <h1>Crear cuenta <small style="font-size:.7rem;color:#666" aria-hidden="true">· registro seguro con password_hash()</small></h1>
    <p style="font-size:.85rem;color:#555;margin-top:.4rem">Crea tu cuenta para pedir delivery y reservar mesa más rápido. Tu contraseña se guarda cifrada con Bcrypt.</p>

    <?php /* Mensaje de éxito: ya viene escapado con htmlspecialchars. Es una región de estado. */ ?>
    <?php if ($mensajeOk !== ''): ?>
        <p class="ok" role="status" tabindex="-1" data-mensaje><?= $mensajeOk ?></p>
        <a class="btnlink" href="login.php">Iniciar sesión con mi cuenta</a>
    <?php endif; ?>

    <?php /* Errores: se escapan en la salida para evitar XSS. Se anuncian como una sola alerta. */ ?>
    <?php if ($errores): ?>
        <div role="alert" tabindex="-1" data-mensaje>
            <?php foreach ($errores as $error): ?><p class="err"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="registro.php">
        <?php /* Token CSRF oculto: el servidor lo compara con el de la sesión. */ ?>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

        <?php /* type="email" valida el formato en el navegador; filter_var lo revalida en el servidor. */ ?>
        <label>Correo electrónico
            <input type="email" name="email" required autocomplete="email" inputmode="email" placeholder="carlos@test.com">
        </label>

        <?php /* minlength y maxlength acompañan la validación del servidor (8 a 72). */ ?>
        <label>Contraseña (mín. 8 caracteres)
            <input type="password" name="password" minlength="8" maxlength="72" required autocomplete="new-password" placeholder="Entre 8 y 72 caracteres">
        </label>

        <button type="submit">Crear mi cuenta</button>
    </form>

    <p style="text-align:center;font-size:.85rem;color:#555;margin-top:1.2rem">¿Ya tienes cuenta? <a href="login.php" style="font-weight:700">Iniciar sesión</a></p>
    <p style="text-align:center;font-size:.8rem;margin-top:.5rem"><a class="volver" href="index.php">← Volver al inicio</a></p>
</main>
<script>
    // Tras enviar el formulario la página se recarga: se lleva el foco al mensaje para que lo lean los lectores de pantalla.
    (function () { var m = document.querySelector('[data-mensaje]'); if (m) m.focus(); })();
</script>
</body>
</html>
