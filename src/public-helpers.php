<?php
/**
 * public-helpers.php — utilidades compartidas por las pantallas públicas
 * (index.php, pedido.php, reservar.php).
 *
 * - Todas las funciones usan el prefijo ay_pub_ y están protegidas con
 *   function_exists(), para no chocar con config.php ni con los cambios de
 *   Coding Fleet.
 * - No consultan la base de datos ni cambian reglas de negocio.
 * - Deben cargarse DESPUÉS de config.php (que inicia la sesión):
 *       require_once __DIR__ . '/../bootstrap.php';
 *       require_once __DIR__ . '/public-helpers.php';
 */

if (!function_exists('ay_pub_e')) {
    /** Escapa texto para HTML (atajo de htmlspecialchars con UTF-8). */
    function ay_pub_e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('ay_pub_new_request_id')) {
    /**
     * request_id inicial: UUID v4 SIN guiones (32 hexadecimales en minúscula), el formato que acepta api.php.
     * Lleva los bits de versión 4 y de variante RFC 4122; el navegador lo adopta en el primer envío.
     */
    function ay_pub_new_request_id(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return bin2hex($bytes);
    }
}

if (!function_exists('ay_pub_timezone')) {
    /**
     * Zona horaria del negocio para interpretar el horario publicado.
     * Si config.php no fijó ninguna (PHP queda en UTC) se usa America/Lima.
     */
    function ay_pub_timezone(): string
    {
        $tz = date_default_timezone_get();
        return ($tz === '' || $tz === 'UTC') ? 'America/Lima' : $tz;
    }
}

if (!function_exists('ay_pub_allergens')) {
    /**
     * Lista de alérgenos de un plato como arreglo de textos.
     * Acepta (claves allergens, allergen_names o alergenos):
     *   - texto separado por comas, punto y coma o barra vertical,
     *   - arreglo de textos,
     *   - arreglo de filas con 'name' o 'nombre'.
     * Devuelve [] si el plato no trae datos: en ese caso la pantalla NO afirma
     * que no tenga alérgenos, solo muestra el aviso general.
     */
    function ay_pub_allergens(array $dish): array
    {
        foreach (['allergens', 'allergen_names', 'alergenos'] as $key) {
            if (!array_key_exists($key, $dish) || $dish[$key] === null || $dish[$key] === '') continue;
            $raw = $dish[$key];
            $list = [];
            if (is_string($raw)) {
                $list = preg_split('/\s*[,;|]\s*/u', $raw) ?: [];
            } elseif (is_array($raw)) {
                foreach ($raw as $item) {
                    if (is_array($item)) $item = $item['name'] ?? $item['nombre'] ?? '';
                    $list[] = (string)$item;
                }
            }
            $clean = [];
            $seen = [];
            foreach ($list as $name) {
                $name = trim((string)$name);
                $lower = mb_strtolower($name);
                if ($name !== '' && !isset($seen[$lower])) {
                    $seen[$lower] = true;
                    $clean[] = $name;
                }
            }
            if ($clean) return $clean;
        }
        return [];
    }
}

if (!function_exists('ay_pub_logged_in')) {
    /** ¿Hay una cuenta de cliente con sesión iniciada? (login.php guarda user_id y email). */
    function ay_pub_logged_in(): bool
    {
        return !empty($_SESSION['user_id']);
    }
}

if (!function_exists('ay_pub_user_email')) {
    function ay_pub_user_email(): string
    {
        return ay_pub_logged_in() ? (string)($_SESSION['email'] ?? '') : '';
    }
}

if (!function_exists('ay_pub_logout_token')) {
    /** Token CSRF de login.php (clave seguro_csrf); se crea si aún no existe. */
    function ay_pub_logout_token(): string
    {
        if (empty($_SESSION['seguro_csrf'])) $_SESSION['seguro_csrf'] = bin2hex(random_bytes(32));
        return (string)$_SESSION['seguro_csrf'];
    }
}

if (!function_exists('ay_pub_session_html')) {
    /**
     * Fragmento para la barra superior.
     *  - Con sesión: "Sesión: correo · Cerrar sesión" (cerrar sesión es un POST con CSRF a login.php).
     *  - Sin sesión: nada, salvo que $showGuestLinks sea true ("Iniciar sesión · Crear cuenta").
     */
    function ay_pub_session_html(bool $showGuestLinks = false, string $linkClass = 'hover:text-white underline'): string
    {
        $class = ay_pub_e($linkClass);
        if (ay_pub_logged_in()) {
            return '<span class="inline-flex flex-wrap items-center gap-x-2">'
                . '<span>Sesión: <strong class="font-semibold">' . ay_pub_e(ay_pub_user_email()) . '</strong></span>'
                . '<form method="post" action="login.php" class="inline">'
                . '<input type="hidden" name="csrf_token" value="' . ay_pub_e(ay_pub_logout_token()) . '">'
                . '<input type="hidden" name="accion" value="salir">'
                . '<button type="submit" class="' . $class . ' font-semibold">Cerrar sesión</button>'
                . '</form></span>';
        }
        if ($showGuestLinks) {
            return '<a class="' . $class . ' font-semibold" href="login.php">Iniciar sesión</a>'
                . '<a class="' . $class . '" href="registro.php">Crear cuenta</a>';
        }
        return '';
    }
}
