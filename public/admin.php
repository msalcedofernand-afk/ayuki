<?php
// Panel de administración: permite gestionar reservas, platos, mesas y métricas.
//
// SECCIONES:
//  1) Verificación de sesión (si no hay login → formulario Acceso Admin)
//  2) Procesamiento de acciones POST (update_status, toggle_dish, toggle_table, login)
//  3) Pestañas: reservations, menu, tables, orders, dashboard
//  4) Sistema de reserva de mesa enlazado al carrito del cliente
require_once dirname(__DIR__) . '/bootstrap.php';
date_default_timezone_set('America/Lima');

// La sesión ya se inicia en config.php; aquí solo usamos $_SESSION
$allowedTabs = ['dashboard', 'orders', 'reservations', 'tables', 'menu', 'team', 'settings'];
$tab = $_GET['tab'] ?? 'orders';
if (!in_array($tab, $allowedTabs, true)) $tab = 'orders';
$demoMode = ($_GET['demo'] ?? '') === '1';
// En modo demo no se muestran datos reales de configuración ni de personas.
if ($demoMode && in_array($tab, ['settings', 'team'], true)) $tab = 'dashboard';

// Título que aparece en la barra superior según la pestaña activa.
$tabTitles = [
    'dashboard'    => 'Resumen del día',
    'orders'       => 'Pedidos para delivery',
    'reservations' => 'Reservas presenciales',
    'tables'       => 'Áreas y mesas',
    'menu'         => 'Carta y disponibilidad',
    'team'         => 'Personal y usuarios',
    'settings'     => 'Configuración del negocio',
];

// Nombre legible de cada rol de la tabla admins.
$roleLabels = [
    'admin'     => 'Administrador',
    'recepcion' => 'Recepción',
    'cocina'    => 'Cocina',
    'caja'      => 'Caja',
];
function adminTabHref(string $targetTab, bool $demoMode): string {
    return 'admin.php?tab=' . rawurlencode($targetTab) . ($demoMode ? '&demo=1' : '');
}
if (empty($_SESSION['admin_csrf'])) $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
$csrfToken = $_SESSION['admin_csrf'];

// Cerrar sesión
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'logout') {
    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) { http_response_code(403); exit('Solicitud no válida. Recarga la página e inténtalo de nuevo.'); }
    $_SESSION = [];
    session_destroy();
    header('Location: index.php');
    exit;
}

// ============================================================================
// INTEGRANTE 3 — LOGIN REAL DEL PANEL (refuerzo aplicado al proyecto Ayuki)
// ============================================================================
// Este es el login verdadero del panel administrativo. La demo del ítem 10.6
// vive en registro.php / login.php con la tabla `usuarios`; aquí aplicamos las
// mismas buenas prácticas a la tabla real `admins` para que el proyecto
// completo quede protegido, no solo la demostración.
//
// [EXPO-ADMIN-1] "El panel ya usaba PDO preparado, password_verify() y
//                  session_regenerate_id(); lo reforzamos con el rehash."
// [EXPO-ADMIN-2] "Añadimos password_needs_rehash(): si PHP sube el costo o
//                  cambia el algoritmo, el hash se actualiza en el próximo
//                  login sin obligar al personal a cambiar su contraseña."
// ============================================================================

// Solo se procesa cuando el formulario de login llega por POST.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'login') {

    // Datos del formulario: usuario sin espacios y contraseña tal cual.
    $u = trim($_POST['user'] ?? '');
    $p = $_POST['pass'] ?? '';

    // [EXPO-ADMIN-1] Token CSRF con comparación en tiempo constante.
    // Sin token válido se responde 403 y no se consulta la base de datos.
    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        exit('Solicitud no válida. Recarga la página e inténtalo de nuevo.');
    }

    // Conexión PDO del proyecto (config.php).
    $pdo = getDbConnection();
    if ($pdo) {

        // [EXPO-ADMIN-1] Consulta preparada: el usuario viaja como parámetro ?,
        // no concatenado. Así una entrada como ' OR '1'='1 se trata como texto.
        $stmt = $pdo->prepare("SELECT * FROM admins WHERE user = ? LIMIT 1");
        $stmt->execute([$u]);
        $admin = $stmt->fetch(PDO::FETCH_ASSOC);

        // [EXPO-ADMIN-1] password_verify() lee el algoritmo, el costo y el salt
        // incrustados en el hash guardado, y compara en tiempo constante.
        // Cuenta dada de baja: se rechaza con el mismo mensaje genérico.
        if ($admin && (int)$admin['is_active'] === 1 && password_verify($p, $admin['password_hash'])) {

            // [EXPO-ADMIN-2] Migración transparente.
            // Si PHP eleva el costo o cambia PASSWORD_DEFAULT, el hash guardado
            // queda "antiguo". Como acabamos de verificar la clave, podemos
            // regenerar el hash con los parámetros actuales sin romper la cuenta.
            if (password_needs_rehash($admin['password_hash'], PASSWORD_DEFAULT)) {
                $nuevoHash = password_hash($p, PASSWORD_DEFAULT);
                $updHash = $pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ? AND password_hash = ?');
                $updHash->execute([$nuevoHash, $admin['id'], $admin['password_hash']]);
                if ($updHash->rowCount() === 1) $admin['password_hash'] = $nuevoHash;
            }

            // [EXPO-ADMIN-1] Nuevo ID de sesión tras autenticar:
            // evita que un atacante reutilice un ID fijado (Session Fixation).
            session_regenerate_id(true);
            $_SESSION['admin'] = $u;
            $_SESSION['admin_id'] = (int)$admin['id'];
            $_SESSION['admin_role'] = (string)$admin['role'];
            $_SESSION['admin_credential'] = adminCredentialFingerprint($admin['password_hash']);

            // Redirige al dashboard para no reenviar el POST al recargar.
            header('Location: ' . adminTabHref('dashboard', $demoMode));
            exit;
        }
    }

    // Mensaje genérico: no revelamos si el usuario existe o si falló la clave.
    // Esto evita la enumeración de cuentas del panel.
    $loginError = 'Usuario o contraseña incorrectos.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $demoMode && !in_array(($_POST['action'] ?? ''), ['login', 'logout'], true)) {
    http_response_code(403);
    exit('La vista de datos de demostración es de solo lectura. Vuelve al panel operativo para hacer cambios.');
}

// Revalida la cuenta en cada petición: una baja surte efecto de inmediato.
if (!empty($_SESSION['admin']) && currentAdminRow() === null) {
    $loginError = 'Tu sesión ya no está vigente. Vuelve a iniciar sesión.';
}

// Matriz de permisos por pestaña (ver adminPermissions() en config.php). null = visible para cualquier cuenta activa.
$tabPerms = ['dashboard' => null, 'orders' => 'pedidos', 'reservations' => 'reservas', 'tables' => 'mesas', 'menu' => 'carta', 'team' => 'personal', 'settings' => 'config'];
if (!empty($_SESSION['admin'])) {
    if (($tabPerms[$tab] ?? null) !== null && !adminCan($tabPerms[$tab])) {
        $permitidas = array_values(array_filter($allowedTabs, fn($t) => ($tabPerms[$t] ?? null) === null || adminCan($tabPerms[$t])));
        $tab = $permitidas[0] ?? 'dashboard';
    }
}

// Si no hay sesión activa, mostrar formulario de login y salir
if (empty($_SESSION['admin'])) {
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Acceso del personal · Ayuki</title>
<script src="https://cdn.tailwindcss.com"></script></head>
<body class="bg-[#FAF6EE] flex items-center justify-center min-h-screen">
  <form method="POST" class="bg-white p-8 rounded-2xl shadow-xl w-80 space-y-4 border border-[#1C1918]/10">
    <h2 class="font-serif text-2xl text-[#1C1918] font-bold">Acceso Admin</h2>
    <?php if (!empty($loginError)): ?><p class="text-red-600 text-xs"><?= htmlspecialchars($loginError) ?></p><?php endif; ?>
    <input type="hidden" name="action" value="login">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <input name="user" placeholder="Usuario" required class="w-full border rounded-lg px-3 py-2 text-sm">
    <input name="pass" type="password" placeholder="Contraseña" required class="w-full border rounded-lg px-3 py-2 text-sm">
    <button class="w-full bg-[#C05041] text-white py-2.5 rounded-lg text-sm font-bold uppercase tracking-wider">Entrar</button>
  </form>
<script src="js/form-validation.js" defer></script>
</body>
</html>
<?php
    exit;
}

// Procesar acciones administrativas con validación de estado y token CSRF.
// Permiso por acción POST. Las acciones no listadas (p. ej. cambiar la propia contraseña) quedan disponibles para cualquier cuenta activa.
$actionPerms = [
    'update_order_status' => 'pedidos', 'register_order_payment' => 'pagos', 'update_reservation_status' => 'reservas', 'assign_table' => 'mesas',
    'set_table_status' => 'mesas', 'create_dining_area' => 'mesas', 'save_dining_area' => 'mesas',
    'create_dining_table' => 'mesas', 'update_dining_table' => 'mesas', 'toggle_dish' => 'carta',
    'save_dish' => 'carta', 'save_category' => 'carta', 'save_restaurant_settings' => 'config',
    'save_delivery_zone' => 'config', 'save_promotion' => 'config', 'toggle_web_service' => 'config',
    'create_staff_reservation' => 'reservas', 'save_staff' => 'personal', 'delete_staff' => 'personal',
    'save_web_user' => 'config', 'delete_web_user' => 'config', 'save_customer' => 'reservas', 'delete_customer' => 'config',
];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_SESSION['admin']) && isset($_POST['action'], $actionPerms[$_POST['action']]) && !adminCan($actionPerms[$_POST['action']])) {
    http_response_code(403);
    $_SESSION['admin_flash'] = ['type' => 'error', 'message' => 'Tu rol no permite esta acción.'];
    header('Location: ' . adminTabHref($tab, $demoMode));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) { http_response_code(403); exit('Solicitud no válida. Recarga la página e inténtalo de nuevo.'); }
    // Cobro único de pedidos en línea (live). recordOrderPayment valida estado, origen y que no esté ya pagado.
    if ($_POST['action'] === 'register_order_payment') {
        try {
            recordOrderPayment(trim((string)($_POST['order_id'] ?? '')), strtolower(trim((string)($_POST['method'] ?? ''))));
            $_SESSION['admin_flash'] = ['type' => 'success', 'message' => 'Cobro registrado. El pedido figura como pagado.'];
            header('Location: admin.php?tab=orders&msg=payment_recorded');
            exit;
        } catch (Throwable $e) {
            http_response_code(422);
            exit(htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
        }
    }
    if ($_POST['action'] === 'update_order_status' && isset($_POST['id'], $_POST['status'])) {
        try {
            changeOrderStatus(trim((string)$_POST['id']), (string)$_POST['status'], (string)$_SESSION['admin']);
            header('Location: admin.php?tab=orders&msg=order_updated');
            exit;
        } catch (Throwable $e) {
            http_response_code(422);
            exit(htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
        }
    }
    if ($_POST['action'] === 'update_reservation_status' && isset($_POST['id'], $_POST['status'])) {
        try {
            changeReservationStatus(trim((string)$_POST['id']), (string)$_POST['status'], (string)$_SESSION['admin']);
            header('Location: admin.php?tab=reservations&msg=reservation_updated');
            exit;
        } catch (Throwable $e) {
            http_response_code(422);
            exit(htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
        }
    }
    if ($_POST['action'] === 'assign_table' && isset($_POST['reservation_id'], $_POST['table_id'])) {
        try {
            assignTableToReservation(trim((string)$_POST['reservation_id']), (int)$_POST['table_id'], (string)$_SESSION['admin']);
            header('Location: admin.php?tab=reservations&msg=table_assigned');
            exit;
        } catch (Throwable $e) {
            http_response_code(422);
            exit(htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
        }
    }
    if ($_POST['action'] === 'set_table_status' && isset($_POST['id'], $_POST['status'])) {
        $validStatuses = ['free', 'occupied', 'reserved', 'out_of_service'];
        if (!ctype_digit((string)$_POST['id']) || !in_array($_POST['status'], $validStatuses, true)) { http_response_code(422); exit('Estado de mesa no válido.'); }
        $pdo = getDbConnection();
        $stmt = $pdo->prepare("UPDATE tables SET status = ? WHERE id = ? AND record_origin = 'live'");
        $stmt->execute([$_POST['status'], (int)$_POST['id']]);
        header('Location: admin.php?tab=tables');
        exit;
    }
    if ($_POST['action'] === 'create_dining_area') {
        $areaName = trim((string)($_POST['name'] ?? ''));
        if (mb_strlen($areaName) < 2 || mb_strlen($areaName) > 80) { http_response_code(422); exit('El nombre del área debe tener entre 2 y 80 caracteres.'); }
        $pdo = getDbConnection();
        try {
            $stmt = $pdo->prepare("INSERT INTO dining_areas (name, record_origin) VALUES (?, 'live')");
            $stmt->execute([$areaName]);
        } catch (PDOException $e) { http_response_code(422); exit('Ya existe un área con ese nombre.'); }
        header('Location: admin.php?tab=tables&msg=area_created');
        exit;
    }
    if ($_POST['action'] === 'save_dining_area') {
        try {
            saveDiningArea($_POST);
            $_SESSION['admin_flash'] = ['type' => 'success', 'message' => 'Área del local actualizada.'];
        } catch (PDOException $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => 'No se pudo guardar. Revisa si ya existe otra área con ese nombre.'];
        } catch (Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo guardar el área.'];
        }
        header('Location: admin.php?tab=tables');
        exit;
    }
    if ($_POST['action'] === 'create_dining_table') {
        try {
            $areaId = requireIntegerInput($_POST['area_id'] ?? '', 'El área', 1, PHP_INT_MAX);
            $number = requireIntegerInput($_POST['table_number'] ?? '', 'El número de mesa', 1, 9999);
            $seats = requireIntegerInput($_POST['seats'] ?? '', 'La capacidad de asientos', 1, 30);
        } catch (Throwable $e) { http_response_code(422); exit($e->getMessage()); }
        $pdo = getDbConnection();
        try {
            $stmt = $pdo->prepare("INSERT INTO tables (table_number, area_id, zone, seats, status, record_origin) SELECT ?, a.id, a.name, ?, 'free', 'live' FROM dining_areas a WHERE a.id = ? AND a.record_origin = 'live' AND a.is_active = 1");
            $stmt->execute([$number, $seats, $areaId]);
            if (!$stmt->rowCount()) throw new RuntimeException('El área no está habilitada.');
        } catch (Throwable $e) { http_response_code(422); exit('No se pudo agregar la mesa. Revisa que el número no esté repetido en esa área.'); }
        header('Location: admin.php?tab=tables&msg=table_created');
        exit;
    }
    if ($_POST['action'] === 'update_dining_table') {
        try {
            updateDiningTable($_POST);
            $_SESSION['admin_flash'] = ['type' => 'success', 'message' => 'Mesa actualizada.'];
        } catch (PDOException $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => 'No se pudo actualizar. Revisa que el número no esté repetido en esa área.'];
        } catch (Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo actualizar la mesa.'];
        }
        header('Location: admin.php?tab=tables');
        exit;
    }
    if ($_POST['action'] === 'toggle_dish' && isset($_POST['id'])) {
        toggleDishAvailability($_POST['id']);
        header('Location: admin.php?tab=menu&msg=dish_updated');
        exit;
    }
    if ($_POST['action'] === 'save_dish') {
        try {
            $uploadedImage = uploadMenuImage($_FILES['image_file'] ?? []);
            if ($uploadedImage !== null) $_POST['image_path'] = $uploadedImage;
            saveDish($_POST);
            $_SESSION['admin_flash'] = ['type' => 'success', 'message' => 'Producto guardado. Los precios históricos de pedidos y reservas no cambian.'];
        } catch (PDOException $e) {
            $sqlState = (string)$e->getCode();
            $driverCode = (int)($e->errorInfo[1] ?? 0);
            error_log('Ayuki save_dish database error: SQLSTATE ' . $sqlState . ', driver ' . $driverCode);
            $message = $driverCode === 1062
                ? 'Ya existe un producto con la misma categoría, nombre y porción.'
                : 'La base de datos rechazó el cambio (código ' . $driverCode . '). No se aplicó ningún cambio.';
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => $message];
        } catch (Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo guardar el producto.'];
        }
        header('Location: admin.php?tab=menu');
        exit;
    }
    if ($_POST['action'] === 'save_category') {
        try {
            saveCategory($_POST);
            $_SESSION['admin_flash'] = ['type' => 'success', 'message' => 'Categoría guardada.'];
        } catch (PDOException $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => 'No se pudo guardar la categoría. El identificador puede estar repetido.'];
        } catch (Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo guardar la categoría.'];
        }
        header('Location: admin.php?tab=settings#categories');
        exit;
    }
    if ($_POST['action'] === 'save_restaurant_settings') {
        try {
            saveRestaurantSettings($_POST, (string)$_SESSION['admin']);
            $_SESSION['admin_flash'] = ['type' => 'success', 'message' => 'Datos públicos del restaurante guardados.'];
        } catch (PDOException $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => 'No se pudieron guardar los datos del restaurante.'];
        } catch (Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudieron guardar los datos del restaurante.'];
        }
        header('Location: admin.php?tab=settings');
        exit;
    }
    if ($_POST['action'] === 'change_admin_password') {
        try {
            changeAdminPassword((string)$_SESSION['admin'], (string)($_POST['current_password'] ?? ''), (string)($_POST['new_password'] ?? ''), (string)($_POST['confirm_password'] ?? ''));
            $_SESSION['admin_flash'] = ['type' => 'success', 'message' => 'Contraseña cambiada. La sesión actual sigue protegida.'];
        } catch (Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo cambiar la contraseña.'];
        }
        header('Location: admin.php?tab=settings#security');
        exit;
    }
    if ($_POST['action'] === 'save_delivery_zone') {
        try {
            saveDeliveryZone($_POST);
            $_SESSION['admin_flash'] = ['type' => 'success', 'message' => 'Zona de delivery guardada.'];
        } catch (PDOException $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => 'No se pudo guardar. El nombre de la zona puede estar repetido.'];
        } catch (Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo guardar la zona.'];
        }
        header('Location: admin.php?tab=settings#delivery-zones');
        exit;
    }
    if ($_POST['action'] === 'save_promotion') {
        try {
            savePromotion($_POST);
            $_SESSION['admin_flash'] = ['type' => 'success', 'message' => 'Regla de promoción guardada. Antes de anunciarla, revisa su vigencia y forma de canje.'];
        } catch (PDOException $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => 'No se pudo guardar. El código puede estar repetido.'];
        } catch (Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo guardar la promoción.'];
        }
        header('Location: admin.php?tab=settings#promotions');
        exit;
    }
    if ($_POST['action'] === 'toggle_web_service') {
        $service = (string)($_POST['service'] ?? '');
        $enabled = ((string)($_POST['enabled'] ?? '0')) === '1';
        $returnTab = (string)($_POST['return_tab'] ?? $tab);
        if (!in_array($returnTab, $allowedTabs, true)) $returnTab = 'dashboard';
        try {
            toggleWebService($service, $enabled, (string)$_SESSION['admin']);
            $label = $service === 'orders' ? 'Pedidos de delivery en línea' : 'Reservas de mesa por web';
            $_SESSION['admin_flash'] = ['type' => 'success', 'message' => $label . ': ' . ($enabled ? 'ACTIVADOS' : 'DESACTIVADOS') . ' correctamente.'];
        } catch (Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo cambiar el estado del servicio.'];
        }
        header('Location: admin.php?tab=' . rawurlencode($returnTab));
        exit;
    }
    if ($_POST['action'] === 'create_staff_reservation') {
        try {
            $newId = 'AYU-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
            $channel = in_array($_POST['channel'] ?? 'presencial', ['presencial', 'whatsapp', 'telefono'], true) ? $_POST['channel'] : 'presencial';
            $notes = trim((string)($_POST['notes'] ?? ''));
            $notesPrefix = '[Canal: ' . ucfirst($channel) . ']';
            $fullNotes = $notes !== '' ? ($notesPrefix . ' ' . $notes) : $notesPrefix;
            $initialStatus = !empty($_POST['confirm_now']) ? 'confirmed' : 'pending';
            saveReservationBase([
                'id' => $newId,
                'name' => trim((string)($_POST['name'] ?? '')),
                'phone' => trim((string)($_POST['phone'] ?? '')),
                'email' => strtolower(trim((string)($_POST['email'] ?? ''))),
                'area_id' => (int)($_POST['area_id'] ?? 0),
                'date' => trim((string)($_POST['date'] ?? '')),
                'time' => trim((string)($_POST['time'] ?? '')),
                'guests' => (int)($_POST['guests'] ?? 0),
                'duration_minutes' => 120,
                'status' => $initialStatus,
                'source' => 'staff',
                'created_by' => (string)$_SESSION['admin'],
                'notes' => $fullNotes,
            ]);
            if (!empty($_POST['email'])) {
                sendCustomerNotificationEmail(
                    (string)$_POST['email'],
                    "Reserva {$newId} · Ayuki",
                    "Hola " . trim((string)$_POST['name']) . ",\n\nSe ha registrado tu reserva en Ayuki (Código: {$newId}) para el " . trim((string)$_POST['date']) . " a las " . trim((string)$_POST['time']) . ".\nEstado: " . ($initialStatus === 'confirmed' ? 'Confirmada' : 'Pendiente') . ".\n\n¡Te esperamos!"
                );
            }
            $_SESSION['admin_flash'] = ['type' => 'success', 'message' => 'Reserva registrada (' . $newId . ') desde recepción / personal.'];
        } catch (Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo registrar la reserva.'];
        }
        header('Location: admin.php?tab=reservations');
        exit;
    }

    // ========================================================================
    // CRUD DE PERSONAL Y USUARIOS (pestaña "team")
    // El token CSRF ya se validó al inicio de este bloque. Todas las
    // operaciones usan PDO preparado para evitar inyección SQL.
    // ========================================================================

    // ---------- TRABAJADORES DEL PANEL (tabla admins) ----------
    if ($_POST['action'] === 'save_staff') {
        $pdo = getDbConnection();
        try {
            if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');

            $id           = (int)($_POST['id'] ?? 0);
            $user         = trim((string)($_POST['user'] ?? ''));
            $displayName  = trim((string)($_POST['display_name'] ?? ''));
            $role         = (string)($_POST['role'] ?? '');
            $isActive     = isset($_POST['is_active']) ? 1 : 0;
            $password     = (string)($_POST['password'] ?? '');
            $rolesValidos = ['admin', 'recepcion', 'cocina', 'caja'];

            // Validación de entrada.
            if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $user)) {
                throw new RuntimeException('El usuario debe tener entre 3 y 50 caracteres: letras, números, punto, guion o guion bajo.');
            }
            if (mb_strlen($displayName) > 100) {
                throw new RuntimeException('El nombre visible no debe superar los 100 caracteres.');
            }
            if (!in_array($role, $rolesValidos, true)) {
                throw new RuntimeException('Selecciona un rol válido.');
            }
            if ($id === 0 && strlen($password) < 8) {
                throw new RuntimeException('La contraseña del nuevo trabajador debe tener al menos 8 caracteres.');
            }
            if ($password !== '' && (strlen($password) < 8 || strlen($password) > 72)) {
                throw new RuntimeException('La contraseña debe tener entre 8 y 72 caracteres.');
            }

            // El nombre de usuario es único en la tabla.
            $dup = $pdo->prepare('SELECT id FROM admins WHERE user = ? AND id <> ? LIMIT 1');
            $dup->execute([$user, $id]);
            if ($dup->fetchColumn()) {
                throw new RuntimeException('Ese nombre de usuario ya existe.');
            }

            if ($id > 0) {
                // Editar un trabajador existente.
                $cur = $pdo->prepare('SELECT user, role, is_active FROM admins WHERE id = ? LIMIT 1');
                $cur->execute([$id]);
                $current = $cur->fetch(PDO::FETCH_ASSOC);
                if (!$current) throw new RuntimeException('El trabajador ya no existe.');

                // Nunca dejar el panel sin un administrador activo.
                if ($current['role'] === 'admin' && (int)$current['is_active'] === 1 && ($role !== 'admin' || !$isActive)) {
                    $activos = (int)$pdo->query("SELECT COUNT(*) FROM admins WHERE role = 'admin' AND is_active = 1")->fetchColumn();
                    if ($activos <= 1) throw new RuntimeException('Debe quedar al menos un administrador activo.');
                }
                // No permitir desactivar la cuenta con la que se está trabajando.
                if ((string)$current['user'] === (string)$_SESSION['admin'] && !$isActive) {
                    throw new RuntimeException('No puedes desactivar tu propia cuenta.');
                }

                if ($password !== '') {
                    $stmt = $pdo->prepare('UPDATE admins SET user = ?, display_name = ?, role = ?, is_active = ?, password_hash = ? WHERE id = ?');
                    $stmt->execute([$user, $displayName !== '' ? $displayName : null, $role, $isActive, password_hash($password, PASSWORD_DEFAULT), $id]);
                } else {
                    $stmt = $pdo->prepare('UPDATE admins SET user = ?, display_name = ?, role = ?, is_active = ? WHERE id = ?');
                    $stmt->execute([$user, $displayName !== '' ? $displayName : null, $role, $isActive, $id]);
                }

                // Si el administrador editó su propio usuario, la sesión debe seguirlo.
                if ((string)$current['user'] === (string)$_SESSION['admin']) {
                    $_SESSION['admin'] = $user;
                }
                $_SESSION['admin_flash'] = ['type' => 'success', 'message' => 'Trabajador actualizado.'];
            } else {
                // Crear trabajador: la contraseña se guarda como hash Bcrypt.
                $stmt = $pdo->prepare('INSERT INTO admins (user, password_hash, role, display_name, is_active) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$user, password_hash($password, PASSWORD_DEFAULT), $role, $displayName !== '' ? $displayName : null, $isActive]);
                $_SESSION['admin_flash'] = ['type' => 'success', 'message' => 'Trabajador agregado. Ya puede iniciar sesión en el panel.'];
            }
        } catch (PDOException $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => $e->getCode() === '23000' ? 'Ese usuario ya existe.' : 'No se pudo guardar el trabajador.'];
        } catch (Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo guardar el trabajador.'];
        }
        header('Location: admin.php?tab=team');
        exit;
    }

    if ($_POST['action'] === 'delete_staff') {
        $pdo = getDbConnection();
        try {
            if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) throw new RuntimeException('Trabajador no válido.');

            $cur = $pdo->prepare('SELECT user, role, is_active FROM admins WHERE id = ? LIMIT 1');
            $cur->execute([$id]);
            $row = $cur->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new RuntimeException('El trabajador ya no existe.');

            // Protecciones: no borrarse a sí mismo ni dejar el panel sin admin.
            if ((string)$row['user'] === (string)$_SESSION['admin']) {
                throw new RuntimeException('No puedes eliminar tu propia cuenta.');
            }
            if ($row['role'] === 'admin' && (int)$row['is_active'] === 1) {
                $activos = (int)$pdo->query("SELECT COUNT(*) FROM admins WHERE role = 'admin' AND is_active = 1")->fetchColumn();
                if ($activos <= 1) throw new RuntimeException('Debe quedar al menos un administrador activo.');
            }

            $del = $pdo->prepare('DELETE FROM admins WHERE id = ?');
            $del->execute([$id]);
            $_SESSION['admin_flash'] = ['type' => 'success', 'message' => 'Trabajador eliminado.'];
        } catch (Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo eliminar el trabajador.'];
        }
        header('Location: admin.php?tab=team');
        exit;
    }

    // ---------- CUENTAS WEB (tabla usuarios, creadas desde registro.php) ----------
    if ($_POST['action'] === 'save_web_user') {
        $pdo = getDbConnection();
        try {
            if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');

            $id       = (int)($_POST['id'] ?? 0);
            $email    = filter_var(trim((string)($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
            $password = (string)($_POST['password'] ?? '');

            if (!$email) throw new RuntimeException('Ingresa un correo electrónico válido.');
            if ($id === 0 && strlen($password) < 8) {
                throw new RuntimeException('La contraseña de la nueva cuenta debe tener al menos 8 caracteres.');
            }
            if ($password !== '' && (strlen($password) < 8 || strlen($password) > 72)) {
                throw new RuntimeException('La contraseña debe tener entre 8 y 72 caracteres.');
            }

            $dup = $pdo->prepare('SELECT id FROM usuarios WHERE email = ? AND id <> ? LIMIT 1');
            $dup->execute([$email, $id]);
            if ($dup->fetchColumn()) throw new RuntimeException('Ese correo ya está registrado.');

            if ($id > 0) {
                if ($password !== '') {
                    $stmt = $pdo->prepare('UPDATE usuarios SET email = ?, password = ? WHERE id = ?');
                    $stmt->execute([$email, password_hash($password, PASSWORD_DEFAULT), $id]);
                } else {
                    $stmt = $pdo->prepare('UPDATE usuarios SET email = ? WHERE id = ?');
                    $stmt->execute([$email, $id]);
                }
                $_SESSION['admin_flash'] = ['type' => 'success', 'message' => 'Cuenta web actualizada.'];
            } else {
                $stmt = $pdo->prepare('INSERT INTO usuarios (email, password) VALUES (?, ?)');
                $stmt->execute([$email, password_hash($password, PASSWORD_DEFAULT)]);
                $_SESSION['admin_flash'] = ['type' => 'success', 'message' => 'Cuenta web creada con contraseña segura.'];
            }
        } catch (PDOException $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => $e->getCode() === '23000' ? 'Ese correo ya está registrado.' : 'No se pudo guardar la cuenta web.'];
        } catch (Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo guardar la cuenta web.'];
        }
        header('Location: admin.php?tab=team');
        exit;
    }

    if ($_POST['action'] === 'delete_web_user') {
        $pdo = getDbConnection();
        try {
            if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) throw new RuntimeException('Cuenta no válida.');
            $del = $pdo->prepare('DELETE FROM usuarios WHERE id = ?');
            $del->execute([$id]);
            if (!$del->rowCount()) throw new RuntimeException('La cuenta ya no existe.');
            $_SESSION['admin_flash'] = ['type' => 'success', 'message' => 'Cuenta web eliminada.'];
        } catch (Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo eliminar la cuenta web.'];
        }
        header('Location: admin.php?tab=team');
        exit;
    }

    // ---------- CLIENTES DEL RESTAURANTE (tabla customers) ----------
    if ($_POST['action'] === 'save_customer') {
        $pdo = getDbConnection();
        try {
            if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');

            $id    = (int)($_POST['id'] ?? 0);
            $name  = trim((string)($_POST['name'] ?? ''));
            $phone = trim((string)($_POST['phone'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));

            if ($name === '' || mb_strlen($name) > 150) {
                throw new RuntimeException('El nombre del cliente es obligatorio y no debe superar los 150 caracteres.');
            }
            if (mb_strlen($phone) > 50) {
                throw new RuntimeException('El teléfono no debe superar los 50 caracteres.');
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('El correo del cliente no es válido.');
            }

            if ($id > 0) {
                $stmt = $pdo->prepare('UPDATE customers SET name = ?, phone = ?, email = ? WHERE id = ?');
                $stmt->execute([$name, $phone !== '' ? $phone : null, $email !== '' ? $email : null, $id]);
                $_SESSION['admin_flash'] = ['type' => 'success', 'message' => 'Cliente actualizado.'];
            } else {
                $stmt = $pdo->prepare("INSERT INTO customers (name, phone, email, record_origin) VALUES (?, ?, ?, 'live')");
                $stmt->execute([$name, $phone !== '' ? $phone : null, $email !== '' ? $email : null]);
                $_SESSION['admin_flash'] = ['type' => 'success', 'message' => 'Cliente agregado.'];
            }
        } catch (Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo guardar el cliente.'];
        }
        header('Location: admin.php?tab=team');
        exit;
    }

    if ($_POST['action'] === 'delete_customer') {
        $pdo = getDbConnection();
        try {
            if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) throw new RuntimeException('Cliente no válido.');

            // Un cliente con pedidos o reservas no se puede borrar: rompería el historial.
            $refs = 0;
            foreach (['orders', 'reservations', 'promotion_registrations'] as $table) {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE customer_id = ?");
                $stmt->execute([$id]);
                $refs += (int)$stmt->fetchColumn();
            }
            if ($refs > 0) {
                throw new RuntimeException('No se puede eliminar: el cliente tiene pedidos o reservas asociados. Puedes editarlo, pero su historial debe conservarse.');
            }

            $del = $pdo->prepare('DELETE FROM customers WHERE id = ?');
            $del->execute([$id]);
            if (!$del->rowCount()) throw new RuntimeException('El cliente ya no existe.');
            $_SESSION['admin_flash'] = ['type' => 'success', 'message' => 'Cliente eliminado.'];
        } catch (Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo eliminar el cliente.'];
        }
        header('Location: admin.php?tab=team');
        exit;
    }
}

$orders = getOrders($demoMode);
$reservations = getReservations($demoMode);
$tables = getDiningTables($demoMode);
$areas = getDiningAreas($demoMode);
$managedAreas = getManagedDiningAreas();
$tableAssignments = getReservationTableAssignments($demoMode);
$dishes = getDishes($demoMode);
$categories = getActiveCategories();
$allCategories = getCategories();
$deliveryZones = getDeliveryZones();
$promotions = getPromotions();
$restaurantSettings = getRestaurantSettings();

// ============================================================================
// PERSONAL Y USUARIOS (pestaña "team")
// Reúne las tres fuentes de identidad del sistema en un solo lugar:
//   - admins    : trabajadores que pueden entrar al panel (admin/recepción/cocina/caja)
//   - customers : clientes que hicieron pedidos o reservas
//   - usuarios  : cuentas web creadas desde registro.php (contraseña con Bcrypt)
// Solo se consulta al abrir la pestaña para no cargar datos innecesarios.
// ============================================================================
$staffMembers = [];
$customerList = [];
$webUserList  = [];
$teamError    = '';
if ($tab === 'team') {
    $pdoTeam = getDbConnection();
    if ($pdoTeam) {
        try {
            // Personal del panel: quién puede entrar y con qué rol.
            $staffMembers = $pdoTeam->query(
                'SELECT id, user, role, display_name, is_active, created_at
                   FROM admins
               ORDER BY role, user'
            )->fetchAll(PDO::FETCH_ASSOC);

            // Clientes del restaurante (pedidos y reservas).
            $customerList = $pdoTeam->query(
                'SELECT id, name, phone, email, record_origin, created_at
                   FROM customers
               ORDER BY id DESC'
            )->fetchAll(PDO::FETCH_ASSOC);

            // Cuentas web creadas con registro.php.
            $webUserList = $pdoTeam->query(
                'SELECT id, email, password, creado_en
                   FROM usuarios
               ORDER BY id DESC'
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            // Mensaje controlado: no exponemos detalles internos de la base.
            $teamError = 'No se pudieron cargar los usuarios. Verifica que las tablas existan.';
        }
    } else {
        $teamError = 'No hay conexión con la base de datos.';
    }
}

$adminFlash = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

$pendingCount = count(array_filter($orders, fn($o) => ($o['status'] ?? '') === 'received'));
$today = date('Y-m-d');
$todayOrders = array_values(array_filter($orders, fn($o) => substr((string)($o['requested_for'] ?? ''), 0, 10) === $today));
$todayReservations = array_values(array_filter($reservations, fn($r) => ($r['date'] ?? '') === $today));
$pendingReservations = count(array_filter($reservations, fn($r) => ($r['status'] ?? '') === 'pending'));
$pendingTodayCount = count(array_filter($todayOrders, fn($o) => ($o['status'] ?? '') === 'received'));
$confirmedCount = count(array_filter($todayOrders, fn($o) => ($o['status'] ?? '') === 'confirmed'));
$preparingCount = count(array_filter($orders, fn($o) => ($o['status'] ?? '') === 'preparing'));
$activeDishes = count(array_filter($dishes, fn($d) => !empty($d['available']) || !empty($d['is_available'])));
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Ayuki · Administración</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            ayukiBeige: '#EEDBC5',
            ayukiTerracotta: '#C05041',
            ayukiCharcoal: '#1C1918',
            ayukiMatcha: '#AAB384',
            ayukiMatchaDark: '#4B6B38',
          },
          fontFamily: {
            serif: ['"Cormorant Garamond"', 'serif'],
            sans: ['"Plus Jakarta Sans"', 'sans-serif'],
          }
        }
      }
    }
  </script>
  <?php if ($demoMode): ?><style>.demo-mode main form{display:none!important}.demo-mode main details{display:none!important}</style><?php endif; ?>
</head>
<body class="bg-[#F8F7F4] text-[#1C1918] font-sans antialiased flex flex-col md:flex-row min-h-screen <?= $demoMode ? 'demo-mode' : '' ?>">

  <!-- 1. BARRA LATERAL (SIDEBAR EN ESPAÑOL UNIFICADO) -->
  <aside class="w-full md:w-64 bg-[#1C1918] text-[#EEDBC5] flex flex-col justify-between border-b md:border-b-0 md:border-r border-[#2C2725] shrink-0 p-5">
    <div>
      <div class="pb-6 border-b border-[#2C2725]">
        <div class="flex items-center gap-2">
          <span class="font-serif text-2xl tracking-[0.2em] font-light text-white uppercase">Ayuki</span>
          <span class="text-[10px] bg-[#C05041] text-white px-1.5 py-0.5 rounded font-mono font-bold">ADMIN</span>
        </div>
        <span class="text-[10px] text-[#CA8A8C] font-mono tracking-widest block mt-0.5">GESTIÓN DEL RESTAURANTE</span>
      </div>

      <nav class="mt-6 space-y-1.5 text-xs font-medium">
        <a href="<?= adminTabHref('dashboard', $demoMode) ?>" class="flex items-center justify-between px-3 py-2.5 rounded-lg <?= $tab === 'dashboard' ? 'bg-[#2D2825] text-white font-semibold' : 'text-[#EEDBC5]/75 hover:bg-[#25201E]' ?>">
          <span> Panel Principal</span>
        </a>
        <a href="<?= adminTabHref('orders', $demoMode) ?>" class="flex items-center justify-between px-3 py-2.5 rounded-lg <?= $tab === 'orders' ? 'bg-[#2D2825] text-white font-semibold ring-1 ring-[#C05041]/50' : 'text-[#EEDBC5]/75 hover:bg-[#25201E]' ?>">
          <span> Pedidos</span>
          <?php if ($pendingCount > 0): ?>
            <span class="bg-[#C05041] text-white text-[10px] px-1.5 py-0.5 rounded-full font-bold">
              <?= $pendingCount ?>
            </span>
          <?php endif; ?>
        </a>
        <a href="<?= adminTabHref('reservations', $demoMode) ?>" class="flex items-center justify-between px-3 py-2.5 rounded-lg <?= $tab === 'reservations' ? 'bg-[#2D2825] text-white font-semibold ring-1 ring-[#C05041]/50' : 'text-[#EEDBC5]/75 hover:bg-[#25201E]' ?>"><span>Reservas presenciales</span><?php if ($pendingReservations > 0): ?><span class="bg-[#C05041] text-white text-[10px] px-1.5 py-0.5 rounded-full font-bold"><?= $pendingReservations ?></span><?php endif; ?></a>
        <a href="<?= adminTabHref('tables', $demoMode) ?>" class="flex items-center justify-between px-3 py-2.5 rounded-lg <?= $tab === 'tables' ? 'bg-[#2D2825] text-white font-semibold' : 'text-[#EEDBC5]/75 hover:bg-[#25201E]' ?>"><span>Áreas y mesas</span><span class="text-neutral-500 font-mono"><?= count($tables) ?></span></a>
        <a href="<?= adminTabHref('menu', $demoMode) ?>" class="flex items-center justify-between px-3 py-2.5 rounded-lg <?= $tab === 'menu' ? 'bg-[#2D2825] text-white font-semibold' : 'text-[#EEDBC5]/75 hover:bg-[#25201E]' ?>">
          <span> Gestión de Carta</span>
          <span class="text-neutral-500 font-mono"><?= count($dishes) ?></span>
        </a>
        <?php if (!$demoMode): ?><a href="<?= adminTabHref('team', false) ?>" class="flex items-center justify-between px-3 py-2.5 rounded-lg <?= $tab === 'team' ? 'bg-[#2D2825] text-white font-semibold ring-1 ring-[#C05041]/50' : 'text-[#EEDBC5]/75 hover:bg-[#25201E]' ?>"><span>Personal y usuarios</span></a><?php endif; ?>
        <?php if (!$demoMode): ?><a href="<?= adminTabHref('settings', false) ?>" class="flex items-center justify-between px-3 py-2.5 rounded-lg <?= $tab === 'settings' ? 'bg-[#2D2825] text-white font-semibold ring-1 ring-[#C05041]/50' : 'text-[#EEDBC5]/75 hover:bg-[#25201E]' ?>"><span>Configuración del negocio</span></a><?php endif; ?>
      </nav>
    </div>

    <!-- Regresar a la vista pública -->
    <div class="pt-4 border-t border-[#2C2725] space-y-3">
      <a href="index.php" class="w-full block text-center px-3 py-2 bg-[#25201E] hover:bg-[#2E2926] text-xs text-[#EEDBC5] font-medium rounded-lg border border-[#38322E]">
        &larr; Ver Sitio del Cliente
      </a>
      <form method="POST"><input type="hidden" name="action" value="logout"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><button class="w-full block text-center px-3 py-2 bg-[#C05041] hover:bg-[#A84234] text-xs text-white font-medium rounded-lg">Cerrar Sesión</button></form>
    </div>
  </aside>

  <!-- 2. CONTENIDO PRINCIPAL -->
  <main id="admin-main" tabindex="-1" class="min-w-0 flex-1 p-4 md:p-8 overflow-x-hidden" data-pending-orders="<?= $pendingCount ?>" data-pending-reservations="<?= $pendingReservations ?>" data-orders-today="<?= count($todayOrders) ?>" data-reservations-today="<?= count($todayReservations) ?>">

    <!-- Top Bar -->
    <div class="flex items-center justify-between pb-6 border-b border-neutral-200 mb-8">
      <div>
        <h1 class="font-serif text-2xl font-bold text-[#1C1918]">
          <?= htmlspecialchars($tabTitles[$tab] ?? 'Panel', ENT_QUOTES, 'UTF-8') ?>
        </h1>
        <p class="text-xs text-neutral-500 mt-0.5">
          Ayuki · Chiclayo · <?= htmlspecialchars(date('d/m/Y')) ?>
        </p>
      </div>

      <div class="flex items-center gap-3">
        <a href="<?= $demoMode ? 'admin.php?tab=dashboard' : 'admin.php?tab=dashboard&amp;demo=1' ?>" class="rounded-lg border border-neutral-300 px-3 py-1.5 text-xs font-semibold hover:border-[#C05041] hover:text-[#C05041]"><?= $demoMode ? 'Volver a datos reales' : 'Ver datos de ejemplo' ?></a>
        <span class="px-3 py-1 bg-emerald-50 text-emerald-800 text-xs font-mono font-bold rounded-lg border border-emerald-200">
          <?= $tab === 'reservations' ? count($todayReservations).' reservas hoy' : ($tab === 'team' ? count($staffMembers).' trabajadores' : count($todayOrders).' pedidos hoy') ?>
        </span>
      </div>
    </div>

    <?php if ($demoMode): ?><div class="mb-6 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950"><strong>Vista de datos de ejemplo.</strong> Estos pedidos y reservas están guardados en MariaDB con origen <code>sample</code>. Son ficticios, de solo lectura y no aparecen en el sitio público.</div><?php endif; ?>
    <?php if ($adminFlash): ?><div class="mb-6 rounded-lg px-4 py-3 text-sm <?= ($adminFlash['type'] ?? '') === 'success' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-red-50 text-red-800 border border-red-200' ?>" role="status"><?= htmlspecialchars((string)$adminFlash['message'], ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>

    <?php if (!$demoMode && in_array($tab, ['dashboard', 'orders', 'reservations', 'settings'], true)): ?>
      <?php
        $webOrdersOn = !empty($restaurantSettings['web_orders_enabled']);
        $webResOn = !empty($restaurantSettings['web_reservations_enabled']);
      ?>
      <div class="mb-6 grid gap-4 md:grid-cols-2">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border <?= $webOrdersOn ? 'border-emerald-200 bg-white' : 'border-amber-200 bg-amber-50/40' ?> p-4 shadow-2xs">
          <div>
            <div class="flex items-center gap-2">
              <span class="h-2.5 w-2.5 rounded-full <?= $webOrdersOn ? 'bg-emerald-500' : 'bg-amber-500' ?>"></span>
              <strong class="text-xs uppercase tracking-wider text-[#1C1918]">Pedidos de Delivery en Línea (Web)</strong>
            </div>
            <p class="mt-1 text-xs text-neutral-500">
              <?= $webOrdersOn ? 'Activo en pedido.php · Los clientes pueden armar su carrito y pedir online.' : 'Pausado en pedido.php · La web redirige las consultas a WhatsApp.' ?>
            </p>
          </div>
          <form method="POST" class="shrink-0">
            <input type="hidden" name="action" value="toggle_web_service">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="service" value="orders">
            <input type="hidden" name="enabled" value="<?= $webOrdersOn ? '0' : '1' ?>">
            <input type="hidden" name="return_tab" value="<?= htmlspecialchars($tab, ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" class="rounded-lg px-3.5 py-2 text-xs font-bold text-white <?= $webOrdersOn ? 'bg-[#C05041] hover:bg-[#A84234]' : 'bg-[#4B6B38] hover:bg-[#3F5A2F]' ?>">
              <?= $webOrdersOn ? 'Desactivar pedidos web' : 'Activar pedidos web' ?>
            </button>
          </form>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border <?= $webResOn ? 'border-emerald-200 bg-white' : 'border-amber-200 bg-amber-50/40' ?> p-4 shadow-2xs">
          <div>
            <div class="flex items-center gap-2">
              <span class="h-2.5 w-2.5 rounded-full <?= $webResOn ? 'bg-emerald-500' : 'bg-amber-500' ?>"></span>
              <strong class="text-xs uppercase tracking-wider text-[#1C1918]">Reservas de Mesa (Web y Presencial)</strong>
            </div>
            <p class="mt-1 text-xs text-neutral-500">
              <?= $webResOn ? 'Activas en reservar.php · Los clientes pueden solicitar mesa desde la web.' : 'Pausadas en reservar.php · Solo reservas manuales o por WhatsApp.' ?>
            </p>
          </div>
          <form method="POST" class="shrink-0">
            <input type="hidden" name="action" value="toggle_web_service">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="service" value="reservations">
            <input type="hidden" name="enabled" value="<?= $webResOn ? '0' : '1' ?>">
            <input type="hidden" name="return_tab" value="<?= htmlspecialchars($tab, ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" class="rounded-lg px-3.5 py-2 text-xs font-bold text-white <?= $webResOn ? 'bg-[#C05041] hover:bg-[#A84234]' : 'bg-[#4B6B38] hover:bg-[#3F5A2F]' ?>">
              <?= $webResOn ? 'Desactivar reservas web' : 'Activar reservas web' ?>
            </button>
          </form>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($tab === 'orders'): ?>
      <?php $orderLabels = ['received' => 'Recibido', 'confirmed' => 'Confirmado', 'preparing' => 'En preparación', 'ready' => 'Listo', 'out_for_delivery' => 'En camino', 'delivered' => 'Entregado', 'cancelled' => 'Cancelado', 'rejected' => 'Rechazado']; ?>
      <?php $orderTransitions = ['received' => ['confirmed' => 'Confirmar', 'rejected' => 'Rechazar', 'cancelled' => 'Cancelar'], 'confirmed' => ['preparing' => 'Preparar', 'cancelled' => 'Cancelar'], 'preparing' => ['ready' => 'Marcar listo', 'cancelled' => 'Cancelar'], 'ready' => ['out_for_delivery' => 'Enviar delivery', 'cancelled' => 'Cancelar'], 'out_for_delivery' => ['delivered' => 'Marcar entregado']]; ?>
      <section class="space-y-5">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div class="bg-white p-5 rounded-xl border border-neutral-200"><span class="text-xs font-semibold text-neutral-500 uppercase">Pedidos de hoy</span><strong class="block mt-1 font-serif text-3xl"><?= count($todayOrders) ?></strong></div>
          <div class="bg-white p-5 rounded-xl border border-neutral-200"><span class="text-xs font-semibold text-amber-700 uppercase">Por confirmar</span><strong class="block mt-1 font-serif text-3xl text-amber-700"><?= $pendingTodayCount ?></strong></div>
          <div class="bg-white p-5 rounded-xl border border-neutral-200"><span class="text-xs font-semibold text-emerald-700 uppercase">Confirmados hoy</span><strong class="block mt-1 font-serif text-3xl text-emerald-700"><?= $confirmedCount ?></strong></div>
        </div>
        <?php if (!$demoMode && adminCan('pagos')):
          $cobrables = getDbConnection()->query("SELECT id, recipient_name, total_amount FROM orders WHERE status = 'delivered' AND payment_status <> 'paid' AND record_origin = 'live' ORDER BY created_at ASC")->fetchAll(); ?>
        <div class="bg-white rounded-xl border border-neutral-200 p-5">
          <h2 class="font-serif text-xl font-bold">Cobro contra entrega</h2>
          <p class="text-xs text-neutral-500 mt-1">Pedidos en línea entregados y sin cobrar. Cada pedido se cobra una sola vez.</p>
          <?php if (!$cobrables): ?><p class="mt-3 text-sm text-neutral-500">No hay cobros pendientes.</p><?php endif; ?>
          <?php foreach ($cobrables as $c): ?>
            <form method="POST" class="mt-3 flex flex-wrap items-center gap-2 text-sm">
              <input type="hidden" name="action" value="register_order_payment">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
              <input type="hidden" name="order_id" value="<?= htmlspecialchars($c['id'], ENT_QUOTES, 'UTF-8') ?>">
              <span class="font-mono"><?= htmlspecialchars($c['id']) ?></span>
              <span><?= htmlspecialchars($c['recipient_name']) ?></span>
              <span class="font-semibold">S/ <?= number_format((float)$c['total_amount'], 2) ?></span>
              <select name="method" class="rounded border p-1"><option value="cash">Efectivo</option><option value="yape">Yape</option><option value="plin">Plin</option><option value="card">Tarjeta</option></select>
              <button class="rounded bg-[#C05041] px-3 py-1 text-white font-semibold">Registrar cobro</button>
            </form>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="bg-white rounded-xl border border-neutral-200 overflow-hidden">
          <?php if (!$orders): ?>
            <div class="px-6 py-14 text-center"><h2 class="font-serif text-2xl">Aún no hay pedidos vinculados</h2><p class="mt-2 text-sm text-neutral-500">Ayuki mantiene WhatsApp como canal de consulta. Las zonas y tarifas reales deben configurarse antes de activar pedidos web.</p></div>
          <?php else: ?>
            <div class="overflow-x-auto"><table class="w-full text-left text-xs border-collapse min-w-[1050px]"><thead><tr class="bg-neutral-50 border-b text-neutral-500 uppercase text-[10px]"><th class="py-3 px-4">Pedido / entrega</th><th class="py-3 px-4">Cliente</th><th class="py-3 px-4">Dirección</th><th class="py-3 px-4">Productos</th><th class="py-3 px-4">Pago</th><th class="py-3 px-4">Total</th><th class="py-3 px-4">Estado</th><th class="py-3 px-4 text-right">Actualizar</th></tr></thead><tbody class="divide-y divide-neutral-200">
              <?php foreach ($orders as $order): $status = $order['status'] ?? 'received'; ?>
                <tr class="align-top hover:bg-neutral-50"><td class="py-3 px-4"><strong class="block font-mono"><?= htmlspecialchars($order['id']) ?></strong><span class="text-neutral-500"><?= htmlspecialchars(date('d/m/Y H:i', strtotime($order['requested_for']))) ?></span><span class="block mt-1 text-neutral-400"><?= htmlspecialchars(strtoupper($order['source'])) ?></span></td><td class="py-3 px-4"><strong class="block"><?= htmlspecialchars($order['recipient_name']) ?></strong><a class="text-neutral-500 underline" href="tel:<?= htmlspecialchars($order['recipient_phone']) ?>"><?= htmlspecialchars($order['recipient_phone']) ?></a></td><td class="py-3 px-4"><strong class="block"><?= htmlspecialchars($order['delivery_zone'] ?? 'Zona por confirmar') ?></strong><?= htmlspecialchars($order['delivery_address']) ?><?php if (!empty($order['delivery_reference'])): ?><span class="block text-neutral-500 mt-1"><?= htmlspecialchars($order['delivery_reference']) ?></span><?php endif; ?></td><td class="py-3 px-4 max-w-56"><?= htmlspecialchars($order['item_summary'] ?? '') ?></td><td class="py-3 px-4"><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $order['payment_status']))) ?></td><td class="py-3 px-4 whitespace-nowrap font-bold">S/ <?= number_format((float)$order['total_amount'], 2) ?></td><td class="py-3 px-4"><span class="inline-block rounded-full bg-[#EEDBC5] px-2.5 py-1 font-semibold"><?= htmlspecialchars($orderLabels[$status] ?? $status) ?></span></td><td class="py-3 px-4"><div class="flex flex-wrap justify-end gap-1.5"><?php foreach (($orderTransitions[$status] ?? []) as $nextStatus => $actionLabel): ?><form method="POST" onsubmit="return <?= in_array($nextStatus, ['cancelled','rejected'], true) ? 'confirm(\'¿Confirmas esta acción?\')' : 'true' ?>;"><input type="hidden" name="action" value="update_order_status"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="id" value="<?= htmlspecialchars($order['id']) ?>"><input type="hidden" name="status" value="<?= htmlspecialchars($nextStatus) ?>"><button class="rounded px-2.5 py-1 <?= in_array($nextStatus, ['cancelled','rejected'], true) ? 'bg-[#C05041] text-white' : 'bg-[#1C1918] text-white' ?> text-[10px] font-semibold"><?= htmlspecialchars($actionLabel) ?></button></form><?php endforeach; ?></div></td></tr>
              <?php endforeach; ?>
            </tbody></table></div>
          <?php endif; ?>
        </div>
      </section>
    <?php elseif ($tab === 'reservations'): ?>
      <!-- TABLA DE GESTIÓN DE RESERVAS -->
      <div class="space-y-6">

        <!-- Métricas Rápidas -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div class="bg-white p-5 rounded-xl border border-neutral-200 shadow-2xs">
            <span class="text-xs font-semibold text-neutral-500 uppercase">Total Solicitudes</span>
            <span class="font-serif text-3xl font-bold text-[#1C1918] block mt-1"><?= count($reservations) ?></span>
          </div>
          <div class="bg-white p-5 rounded-xl border border-neutral-200 shadow-2xs">
            <span class="text-xs font-semibold text-amber-700 uppercase">Pendientes por Aprobar</span>
            <span class="font-serif text-3xl font-bold text-amber-600 block mt-1"><?= $pendingReservations ?></span>
          </div>
          <div class="bg-white p-5 rounded-xl border border-neutral-200 shadow-2xs">
            <span class="text-xs font-semibold text-emerald-700 uppercase">Reservas de hoy</span>
            <span class="font-serif text-3xl font-bold text-emerald-700 block mt-1"><?= count($todayReservations) ?></span>
          </div>
        </div>

        <?php if (!$demoMode && $areas): ?>
          <details class="rounded-xl border border-neutral-200 bg-white p-5">
            <summary class="cursor-pointer text-sm font-bold text-[#C05041]">+ Registrar reserva presencial o telefónica (Personal)</summary>
            <form method="POST" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
              <input type="hidden" name="action" value="create_staff_reservation">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
              <label class="text-xs font-semibold">Cliente
                <input name="name" required maxlength="150" placeholder="Nombre completo" class="mt-1 w-full rounded border p-2">
              </label>
              <label class="text-xs font-semibold">Teléfono
                <input name="phone" type="tel" inputmode="tel" required maxlength="50" placeholder="+51 9XX XXX XXX" class="mt-1 w-full rounded border p-2">
              </label>
              <label class="text-xs font-semibold">Correo (opcional)
                <input name="email" type="email" maxlength="150" placeholder="cliente@correo.com" class="mt-1 w-full rounded border p-2">
              </label>
              <label class="text-xs font-semibold">Canal de recepción
                <select name="channel" class="mt-1 w-full rounded border bg-white p-2">
                  <option value="presencial">Presencial (En local)</option>
                  <option value="whatsapp">WhatsApp</option>
                  <option value="telefono">Llamada telefónica</option>
                </select>
              </label>
              <label class="text-xs font-semibold">Área del local
                <select name="area_id" required class="mt-1 w-full rounded border bg-white p-2">
                  <?php foreach ($areas as $area): ?>
                    <option value="<?= (int)$area['id'] ?>"><?= htmlspecialchars($area['name']) ?> (<?= (int)$area['capacity'] ?> asientos)</option>
                  <?php endforeach; ?>
                </select>
              </label>
              <label class="text-xs font-semibold">Fecha
                <input name="date" type="date" min="<?= htmlspecialchars(date('Y-m-d')) ?>" value="<?= htmlspecialchars(date('Y-m-d')) ?>" required class="mt-1 w-full rounded border p-2">
              </label>
              <label class="text-xs font-semibold">Hora
                <input name="time" type="time" value="20:00" required class="mt-1 w-full rounded border p-2">
              </label>
              <label class="text-xs font-semibold">Personas
                <input name="guests" type="number" min="1" max="30" value="2" required class="mt-1 w-full rounded border p-2">
              </label>
              <label class="text-xs font-semibold sm:col-span-2 lg:col-span-3">Notas
                <input name="notes" maxlength="1000" placeholder="Observaciones de mesa, celebración o alergias" class="mt-1 w-full rounded border p-2">
              </label>
              <label class="flex items-center gap-2 text-xs font-semibold pt-4">
                <input type="checkbox" name="confirm_now" value="1" checked> Marcar confirmada de inmediato
              </label>
              <div class="sm:col-span-2 lg:col-span-4">
                <button class="rounded bg-[#1C1918] px-4 py-2.5 text-xs font-bold text-white">Registrar reserva</button>
              </div>
            </form>
          </details>
        <?php endif; ?>

        <!-- Tabla -->
        <div class="bg-white rounded-xl border border-neutral-200 shadow-2xs overflow-hidden">
          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
              <thead>
                <tr class="bg-neutral-50 border-b border-neutral-200 text-neutral-500 font-semibold uppercase text-[10px]">
                  <th class="py-3 px-4">Código / Fecha</th>
                  <th class="py-3 px-4">Hora</th>
                  <th class="py-3 px-4">Comensal &amp; Contacto</th>
                  <th class="py-3 px-4">Personas</th>
                  <th class="py-3 px-4">Estancia / Zona</th>
                  <th class="py-3 px-4">Estado</th>
                  <th class="py-3 px-4 text-right">Acciones</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-neutral-200">
                <?php if (!$reservations): ?><tr><td colspan="7" class="px-4 py-12 text-center text-sm text-neutral-500">Todavía no hay reservas registradas.</td></tr><?php endif; ?>
                <?php foreach ($reservations as $r): ?>
                  <?php
                    $st = $r['status'] ?? 'pending';
                  ?>
                  <tr class="hover:bg-neutral-50/80 transition-colors">
                    <td class="py-3.5 px-4">
                      <strong class="font-mono text-[#1C1918] block"><?= htmlspecialchars($r['id']) ?></strong>
                      <span class="text-[11px] text-neutral-500"><?= htmlspecialchars($r['date']) ?></span>
                    </td>
                    <td class="py-3.5 px-4 font-mono font-bold text-neutral-800">
                      <?= htmlspecialchars(substr((string)$r['time'], 0, 5)) ?> h
                    </td>
                    <td class="py-3.5 px-4">
                      <span class="font-semibold text-neutral-900 block"><?= htmlspecialchars($r['name'] ?? $r['customer_name'] ?? '') ?></span>
                      <span class="text-[11px] text-neutral-500 font-mono"><?= htmlspecialchars($r['phone'] ?? '') ?></span>
                      <?php if (!empty($r['notes'])): ?>
                        <p class="text-[10px] text-neutral-400 italic mt-0.5"><?= htmlspecialchars($r['notes']) ?></p>
                      <?php endif; ?>
                    </td>
                    <td class="py-3.5 px-4 font-semibold text-neutral-800">
                      <?= htmlspecialchars($r['guests']) ?> pers.
                    </td>
                    <td class="py-3.5 px-4 text-neutral-700">
                      <?= htmlspecialchars($r['zone'] ?? '') ?>
                      <?php if (!empty($tableAssignments[$r['id']])): ?><span class="block text-[11px] text-neutral-500 mt-1">Mesa<?= count($tableAssignments[$r['id']]) > 1 ? 's' : '' ?> <?= htmlspecialchars(implode(', ', $tableAssignments[$r['id']])) ?></span><?php endif; ?>
                    </td>
                    <td class="py-3.5 px-4">
                      <?php if ($st === 'confirmed'): ?>
                        <span class="px-2.5 py-1 rounded bg-emerald-100 text-emerald-800 font-bold text-[10px]">Confirmada</span>
                      <?php elseif ($st === 'pending'): ?>
                        <span class="px-2.5 py-1 rounded bg-amber-100 text-amber-800 font-bold text-[10px]">Pendiente</span>
                      <?php elseif ($st === 'seated'): ?>
                        <span class="px-2.5 py-1 rounded bg-[#EEDBC5] text-[#1C1918] font-bold text-[10px]">En sala</span>
                      <?php elseif ($st === 'cancelled'): ?>
                        <span class="px-2.5 py-1 rounded bg-red-100 text-red-800 font-bold text-[10px]">Cancelada</span>
                      <?php elseif ($st === 'completed'): ?>
                        <span class="px-2.5 py-1 rounded bg-neutral-100 text-neutral-700 font-bold text-[10px]">Finalizada</span>
                      <?php endif; ?>
                    </td>
                    <td class="py-3.5 px-4 text-right">
                      <!-- ACCIONES SEGÚN EL ESTADO -->
                      <div class="flex items-center justify-end gap-1.5">
                        <?php if ($st === 'pending'): ?>
                          <form method="POST" class="inline">
                            <input type="hidden" name="action" value="update_reservation_status">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="id" value="<?= htmlspecialchars($r['id']) ?>">
                            <input type="hidden" name="status" value="confirmed">
                            <button type="submit" class="px-2.5 py-1 bg-[#4B6B38] hover:bg-[#3F5A2F] text-white rounded text-[11px] font-semibold">
                              Confirmar
                            </button>
                          </form>
                          <form method="POST" class="inline" onsubmit="return confirm('¿Está seguro de cancelar esta solicitud?');">
                            <input type="hidden" name="action" value="update_reservation_status">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="id" value="<?= htmlspecialchars($r['id']) ?>">
                            <input type="hidden" name="status" value="cancelled">
                            <button type="submit" class="px-2.5 py-1 bg-[#C05041] hover:bg-[#A84234] text-white rounded text-[11px] font-semibold">
                              Cancelar
                            </button>
                          </form>
                        <?php elseif ($st === 'confirmed'): ?>
                          <form method="POST" class="inline-flex items-center gap-1">
                            <input type="hidden" name="action" value="assign_table">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="reservation_id" value="<?= htmlspecialchars($r['id']) ?>">
                            <select name="table_id" required class="max-w-28 rounded border border-neutral-200 px-2 py-1 text-[10px]" aria-label="Asignar mesa para <?= htmlspecialchars($r['id']) ?>">
                              <option value="">Asignar mesa</option>
                              <?php foreach ($tables as $tableOption): ?>
                                <?php if ((int)$tableOption['seats'] >= (int)$r['guests'] && $tableOption['status'] !== 'out_of_service' && (empty($r['area_id']) || empty($tableOption['area_id']) || (int)$r['area_id'] === (int)$tableOption['area_id'])): ?>
                                  <option value="<?= (int)$tableOption['id'] ?>">Mesa <?= (int)$tableOption['table_number'] ?> · <?= htmlspecialchars($tableOption['area_name'] ?? '') ?> (<?= (int)$tableOption['seats'] ?>)</option>
                                <?php endif; ?>
                              <?php endforeach; ?>
                            </select>
                            <button class="px-2 py-1 bg-[#1C1918] text-white rounded text-[10px] font-semibold">Asignar</button>
                          </form>
                          <form method="POST" class="inline">
                            <input type="hidden" name="action" value="update_reservation_status">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="id" value="<?= htmlspecialchars($r['id']) ?>">
                            <input type="hidden" name="status" value="seated">
                            <button type="submit" class="px-2.5 py-1 bg-[#C05041] hover:bg-[#A84234] text-white rounded text-[11px] font-semibold">
                              Sentar en Mesa
                            </button>
                          </form>
                          <form method="POST" class="inline" onsubmit="return confirm('¿Está seguro de cancelar esta reserva confirmada?');">
                            <input type="hidden" name="action" value="update_reservation_status">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="id" value="<?= htmlspecialchars($r['id']) ?>">
                            <input type="hidden" name="status" value="cancelled">
                            <button type="submit" class="px-2.5 py-1 bg-neutral-200 text-neutral-700 hover:text-red-700 rounded text-[11px]">Cancelar</button>
                          </form>
                        <?php elseif ($st === 'seated'): ?>
                          <form method="POST" class="inline">
                            <input type="hidden" name="action" value="update_reservation_status">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="id" value="<?= htmlspecialchars($r['id']) ?>">
                            <input type="hidden" name="status" value="completed">
                            <button type="submit" class="px-2.5 py-1 bg-[#4B6B38] hover:bg-[#3F5A2F] text-white rounded text-[11px] font-semibold">Finalizar visita</button>
                          </form>
                        <?php elseif ($st === 'cancelled'): ?>
                          <span class="text-neutral-400 italic text-[11px]">Sin acciones</span>
                        <?php endif; ?>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>

      </div>

    <?php elseif ($tab === 'menu'): ?>
      <!-- GESTIÓN DE CARTA -->
      <div class="space-y-6">
        <div class="bg-white p-5 rounded-xl border border-neutral-200 shadow-2xs">
          <h2 class="font-serif text-lg font-bold text-[#1C1918]">Productos de la carta</h2>
          <p class="text-xs text-neutral-500">Edita precios, descripción, foto y disponibilidad. Los precios ya registrados en pedidos y reservas se conservan.</p>
        </div>

        <details class="rounded-xl border border-neutral-200 bg-white p-5"><summary class="cursor-pointer text-sm font-bold text-[#C05041]">Agregar producto</summary><form method="POST" enctype="multipart/form-data" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3"><input type="hidden" name="action" value="save_dish"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><label class="text-xs">Nombre<input name="name" required maxlength="150" class="mt-1 w-full rounded border p-2"></label><label class="text-xs">Categoría<select name="category" required class="mt-1 w-full rounded border bg-white p-2"><?php foreach ($categories as $category): ?><option value="<?= htmlspecialchars($category['id'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($category['name']) ?></option><?php endforeach; ?></select></label><label class="text-xs">Precio (S/)<input name="price" type="number" min="0" step="0.01" required class="mt-1 w-full rounded border p-2"></label><label class="text-xs">Porción<input name="portion" maxlength="50" placeholder="Ej. 8 cortes" class="mt-1 w-full rounded border p-2"></label><label class="text-xs">Ruta de foto<input name="image_path" maxlength="255" placeholder="img/producto.jpg" class="mt-1 w-full rounded border p-2"></label><label class="text-xs">O subir foto JPG, PNG o WebP (máx. 5 MB)<input name="image_file" type="file" accept="image/jpeg,image/png,image/webp" class="mt-1 w-full rounded border p-2"></label><label class="text-xs">Enlace de referencia<input name="source_url" type="url" maxlength="500" placeholder="https://..." class="mt-1 w-full rounded border p-2"></label><label class="text-xs sm:col-span-2 lg:col-span-3">Descripción<textarea name="description" maxlength="3000" rows="2" class="mt-1 w-full rounded border p-2"></textarea></label><label class="text-xs">Nombre japonés (opcional)<input name="japanese" maxlength="150" class="mt-1 w-full rounded border p-2"></label><label class="flex items-center gap-2 text-xs"><input type="checkbox" name="is_available" value="1"> Publicar disponible</label><div class="sm:col-span-2 lg:col-span-3"><button class="rounded bg-[#C05041] px-4 py-2 text-xs font-bold text-white">Guardar producto</button></div></form></details>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5 items-start">
          <?php foreach ($dishes as $d): ?>
            <?php $isAvail = $d['available'] ?? true; ?>
            <div class="min-w-0 w-full self-start bg-white p-5 rounded-xl border border-neutral-200 shadow-2xs flex flex-col space-y-4">
              <div>
                <div class="flex min-w-0 items-start justify-between gap-2 mb-1">
                  <span class="min-w-0 break-words font-serif text-xs font-semibold text-[#C05041]"><?= htmlspecialchars($d['japanese'] ?? '') ?></span>
                  <span class="shrink-0 whitespace-nowrap font-mono text-base font-bold text-[#4B6B38]">S/ <?= number_format($d['price'], 2) ?></span>
                </div>
                <h3 class="break-words font-serif text-lg font-bold text-[#1C1918]"><?= htmlspecialchars($d['name']) ?></h3>
                <p class="break-words text-xs text-neutral-600 mt-1"><?= htmlspecialchars($d['description']) ?></p>
                <?php if (!empty($d['image_path'])): ?><img src="<?= htmlspecialchars($d['image_path'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="mt-3 h-28 w-full rounded-lg object-cover"><?php endif; ?>
              </div>

              <div class="pt-3 border-t border-neutral-100 flex flex-wrap items-center justify-between gap-2">
                <span class="text-xs font-semibold <?= $isAvail ? 'text-emerald-700' : 'text-red-700' ?>">
                  <?= $isAvail ? '● En Carta' : '○ Agotado' ?>
                </span>
                <form method="POST" class="inline">
                  <input type="hidden" name="action" value="toggle_dish">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                  <input type="hidden" name="id" value="<?= $d['id'] ?>">
                  <button type="submit" class="px-3 py-1.5 <?= $isAvail ? 'bg-amber-100 text-amber-900 hover:bg-amber-200' : 'bg-emerald-100 text-emerald-900 hover:bg-emerald-200' ?> rounded text-xs font-semibold">
                    <?= $isAvail ? 'Marcar Agotado' : 'Habilitar Plato' ?>
                  </button>
                </form>
              </div>
              <details class="min-w-0 border-t border-neutral-100 pt-3"><summary class="cursor-pointer text-xs font-semibold text-[#C05041]">Editar datos del producto</summary><form method="POST" enctype="multipart/form-data" class="mt-3 min-w-0 space-y-2"><input type="hidden" name="action" value="save_dish"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><label class="block text-[11px]">Nombre<input name="name" required maxlength="150" value="<?= htmlspecialchars($d['name'], ENT_QUOTES, 'UTF-8') ?>" class="mt-1 block w-full min-w-0 max-w-full rounded border p-2 text-xs"></label><label class="block text-[11px]">Categoría<select name="category" required class="mt-1 block w-full min-w-0 max-w-full rounded border bg-white p-2 text-xs"><?php foreach ($categories as $category): ?><option value="<?= htmlspecialchars($category['id'], ENT_QUOTES, 'UTF-8') ?>" <?= $d['category'] === $category['id'] ? 'selected' : '' ?>><?= htmlspecialchars($category['name']) ?></option><?php endforeach; ?></select></label><div class="grid grid-cols-1 min-[420px]:grid-cols-2 gap-2"><label class="min-w-0 text-[11px]">Precio (S/)<input name="price" type="number" inputmode="decimal" min="0" max="999999.99" step="0.01" required value="<?= number_format((float)$d['price'], 2, '.', '') ?>" class="mt-1 block w-full min-w-0 rounded border p-2 text-xs"></label><label class="min-w-0 text-[11px]">Porción<input name="portion" maxlength="50" value="<?= htmlspecialchars($d['portion'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="mt-1 block w-full min-w-0 rounded border p-2 text-xs"></label></div><label class="block text-[11px]">Ruta de foto<input name="image_path" maxlength="255" value="<?= htmlspecialchars($d['image_path'] ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="img/producto.jpg" class="mt-1 block w-full min-w-0 max-w-full rounded border p-2 text-xs"></label><label class="block text-[11px]">O subir foto JPG, PNG o WebP (máx. 5 MB)<input name="image_file" type="file" accept="image/jpeg,image/png,image/webp" class="mt-1 block w-full min-w-0 max-w-full rounded border p-2 text-xs"></label><label class="block text-[11px]">Enlace de referencia<input name="source_url" type="url" inputmode="url" maxlength="500" value="<?= htmlspecialchars($d['source_url'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="mt-1 block w-full min-w-0 max-w-full rounded border p-2 text-xs"></label><label class="block text-[11px]">Descripción<textarea name="description" maxlength="3000" rows="3" class="mt-1 block w-full min-w-0 max-w-full resize-y rounded border p-2 text-xs"><?= htmlspecialchars($d['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea></label><label class="flex items-center gap-2 text-[11px]"><input type="checkbox" name="is_available" value="1" <?= $isAvail ? 'checked' : '' ?>> Disponible en la carta pública</label><button class="w-full rounded bg-[#1C1918] px-3 py-2 text-xs font-semibold text-white">Guardar cambios</button></form></details>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

    <?php elseif ($tab === 'settings'): ?>
      <div class="space-y-8">
        <section class="rounded-xl border border-neutral-200 bg-white p-5 md:p-6">
          <h2 class="font-serif text-2xl font-bold">Datos del restaurante</h2>
          <p class="mt-1 text-xs text-neutral-500">Estos datos se usan en la web pública. Completa solo información confirmada por Ayuki.</p>
          <form method="POST" class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3"><input type="hidden" name="action" value="save_restaurant_settings"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <label class="text-xs font-semibold">Nombre público<input name="restaurant_name" required maxlength="150" value="<?= htmlspecialchars($restaurantSettings['restaurant_name'], ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-lg border p-2.5"></label>
            <label class="text-xs font-semibold">Dirección del local<input name="street_address" maxlength="200" value="<?= htmlspecialchars($restaurantSettings['street_address'] ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="Escribe la dirección confirmada" class="mt-1 w-full rounded-lg border p-2.5"></label>
            <label class="text-xs font-semibold">Ciudad<input name="locality" required maxlength="80" value="<?= htmlspecialchars($restaurantSettings['locality'], ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-lg border p-2.5"></label>
            <label class="text-xs font-semibold">Región<input name="region" maxlength="80" value="<?= htmlspecialchars($restaurantSettings['region'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-lg border p-2.5"></label>
            <label class="text-xs font-semibold">Teléfono público<input name="phone" maxlength="50" value="<?= htmlspecialchars($restaurantSettings['phone'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-lg border p-2.5"></label>
            <label class="text-xs font-semibold">WhatsApp (código de país + número)<input name="whatsapp_number" required maxlength="20" value="<?= htmlspecialchars($restaurantSettings['whatsapp_number'] ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="519XXXXXXXX" class="mt-1 w-full rounded-lg border p-2.5"></label>
            <label class="text-xs font-semibold">Correo público<input name="public_email" type="email" maxlength="150" value="<?= htmlspecialchars($restaurantSettings['public_email'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-lg border p-2.5"></label>
            <label class="text-xs font-semibold">Instagram (enlace HTTPS)<input name="instagram_url" type="url" maxlength="255" value="<?= htmlspecialchars($restaurantSettings['instagram_url'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-lg border p-2.5"></label>
            <label class="text-xs font-semibold">Mapa (enlace HTTPS)<input name="map_url" type="url" maxlength="500" value="<?= htmlspecialchars($restaurantSettings['map_url'] ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="Enlace de Google Maps" class="mt-1 w-full rounded-lg border p-2.5"></label>
            <label class="text-xs font-semibold sm:col-span-2 lg:col-span-3">Horarios del local<textarea name="opening_hours" maxlength="2000" rows="3" placeholder="Ej. Martes a domingo: ..." class="mt-1 w-full rounded-lg border p-2.5"><?= htmlspecialchars($restaurantSettings['opening_hours'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea><span class="mt-1 block font-normal text-neutral-500">Se muestran como texto. Confirma días y horas antes de publicarlos; el personal confirma las reservas.</span></label>
            <?php $resCfg = reservationScheduleConfig($restaurantSettings) ?? ['lead_minutes' => '', 'days' => []]; ?>
            <fieldset class="text-xs font-semibold sm:col-span-2 lg:col-span-3">
              <legend>Horario de reservas web (días, horas y antelación)</legend>
              <p class="font-normal text-neutral-500">Si todos los campos quedan vacíos, las reservas web se desactivan. No se publica ningún horario por defecto: el titular debe definirlo.</p>
              <?php foreach (RESERVATION_WEEKDAYS as $dk => $dayLabel): $dd = $resCfg['days'][$dk] ?? null; ?>
              <div class="mt-2 grid grid-cols-1 items-end gap-2 sm:grid-cols-4">
                <span><?= $dayLabel ?></span>
                <label class="font-normal"><input type="checkbox" name="res_<?= $dk ?>_closed" value="1" <?= ($resCfg['days'] && $dd === null) ? 'checked' : '' ?>> Cerrado</label>
                <label class="font-normal">Abre<input type="time" name="res_<?= $dk ?>_open" value="<?= htmlspecialchars($dd['open'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-lg border p-2"></label>
                <label class="font-normal">Cierra<input type="time" name="res_<?= $dk ?>_close" value="<?= htmlspecialchars($dd['close'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-lg border p-2"></label>
              </div>
              <?php endforeach; ?>
              <label class="mt-3 block font-normal">Antelación mínima en minutos (0 a 10080)<input type="number" min="0" max="10080" name="res_min_lead_minutes" value="<?= htmlspecialchars((string)($resCfg['lead_minutes'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-lg border p-2.5 sm:w-48"></label>
            </fieldset>
            <label class="text-xs font-semibold sm:col-span-2 lg:col-span-3">Condiciones de reserva<textarea name="reservation_policy" maxlength="2000" rows="2" class="mt-1 w-full rounded-lg border p-2.5"><?= htmlspecialchars($restaurantSettings['reservation_policy'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea></label>
            <label class="text-xs font-semibold sm:col-span-2 lg:col-span-3">Nota para delivery<textarea name="delivery_note" maxlength="1500" rows="2" class="mt-1 w-full rounded-lg border p-2.5"><?= htmlspecialchars($restaurantSettings['delivery_note'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea></label>
            <label class="flex items-center gap-2.5 rounded-lg border border-neutral-200 bg-neutral-50 p-3 text-xs font-semibold sm:col-span-1 lg:col-span-1">
              <input type="checkbox" name="web_orders_enabled" value="1" <?= !empty($restaurantSettings['web_orders_enabled']) ? 'checked' : '' ?>>
              Habilitar pedidos de delivery en línea (pedido.php)
            </label>
            <label class="flex items-center gap-2.5 rounded-lg border border-neutral-200 bg-neutral-50 p-3 text-xs font-semibold sm:col-span-1 lg:col-span-2">
              <input type="checkbox" name="web_reservations_enabled" value="1" <?= !empty($restaurantSettings['web_reservations_enabled']) ? 'checked' : '' ?>>
              Habilitar reservas de mesa desde la web (reservar.php)
            </label>
            <div class="sm:col-span-2 lg:col-span-3"><button class="rounded bg-[#C05041] px-5 py-3 text-xs font-bold text-white">Guardar datos del negocio</button></div>
          </form>
        </section>

        <section id="security" class="rounded-xl border border-neutral-200 bg-white p-5 md:p-6"><h2 class="font-serif text-2xl font-bold">Seguridad del panel</h2><p class="mt-1 text-xs text-neutral-500">Cambia la contraseña inicial antes de publicar el sistema fuera de tu computadora.</p><form method="POST" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4"><input type="hidden" name="action" value="change_admin_password"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><label class="text-xs">Contraseña actual<input type="password" name="current_password" autocomplete="current-password" required class="mt-1 w-full rounded border p-2"></label><label class="text-xs">Nueva contraseña<input type="password" name="new_password" minlength="12" autocomplete="new-password" required class="mt-1 w-full rounded border p-2"></label><label class="text-xs">Repite la nueva contraseña<input type="password" name="confirm_password" minlength="12" autocomplete="new-password" required class="mt-1 w-full rounded border p-2"></label><div class="flex items-end"><button class="rounded bg-[#1C1918] px-4 py-2.5 text-xs font-bold text-white">Cambiar contraseña</button></div></form></section>

        <section id="categories" class="space-y-4">
          <div><h2 class="font-serif text-2xl font-bold">Categorías de la carta</h2><p class="mt-1 text-xs text-neutral-500">Puedes agregar o renombrar categorías. No se borran para conservar las relaciones de productos e históricos.</p></div>
          <form method="POST" class="grid gap-3 rounded-xl border border-neutral-200 bg-white p-5 sm:grid-cols-2 lg:grid-cols-4"><input type="hidden" name="action" value="save_category"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><label class="text-xs">Nueva categoría<input name="name" required maxlength="100" class="mt-1 w-full rounded border p-2"></label><label class="text-xs">Nombre japonés (opcional)<input name="japanese_name" maxlength="100" class="mt-1 w-full rounded border p-2"></label><label class="text-xs lg:col-span-2">Descripción<textarea name="description" maxlength="2000" rows="1" class="mt-1 w-full rounded border p-2"></textarea></label><div class="sm:col-span-2 lg:col-span-4"><button class="rounded bg-[#1C1918] px-4 py-2 text-xs font-bold text-white">Agregar categoría</button></div></form>
          <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"><?php foreach ($allCategories as $category): ?><form method="POST" class="space-y-3 rounded-xl border border-neutral-200 bg-white p-4"><input type="hidden" name="action" value="save_category"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="id" value="<?= htmlspecialchars($category['id'], ENT_QUOTES, 'UTF-8') ?>"><p class="text-[10px] uppercase tracking-wide text-neutral-400">ID: <?= htmlspecialchars($category['id'], ENT_QUOTES, 'UTF-8') ?></p><label class="block text-xs">Nombre<input name="name" required maxlength="100" value="<?= htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded border p-2"></label><label class="block text-xs">Nombre japonés<input name="japanese_name" maxlength="100" value="<?= htmlspecialchars($category['japanese_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded border p-2"></label><label class="block text-xs">Descripción<textarea name="description" maxlength="2000" rows="2" class="mt-1 w-full rounded border p-2"><?= htmlspecialchars($category['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea></label><button class="rounded bg-[#C05041] px-3 py-2 text-xs font-bold text-white">Guardar categoría</button></form><?php endforeach; ?></div>
        </section>

        <section id="delivery-zones" class="space-y-4">
          <div><h2 class="font-serif text-2xl font-bold">Zonas de delivery</h2><p class="mt-1 text-xs text-neutral-500">Configura tarifas, compra mínima y tiempo estimado confirmados por Ayuki. Las zonas activas se aceptan en el servicio de pedidos.</p></div>
          <form method="POST" class="grid gap-3 rounded-xl border border-neutral-200 bg-white p-5 sm:grid-cols-2 lg:grid-cols-5"><input type="hidden" name="action" value="save_delivery_zone"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><label class="text-xs">Nueva zona<input name="name" required maxlength="100" class="mt-1 w-full rounded border p-2"></label><label class="text-xs">Tarifa (S/)<input name="delivery_fee" type="number" min="0" step="0.01" required class="mt-1 w-full rounded border p-2"></label><label class="text-xs">Compra mínima (S/)<input name="minimum_order" type="number" min="0" step="0.01" required class="mt-1 w-full rounded border p-2"></label><label class="text-xs">Minutos estimados<input name="estimated_minutes" type="number" min="1" max="600" class="mt-1 w-full rounded border p-2"></label><label class="flex items-center gap-2 text-xs"><input type="checkbox" name="is_active" value="1"> Activar zona</label><div class="sm:col-span-2 lg:col-span-5"><button class="rounded bg-[#1C1918] px-4 py-2 text-xs font-bold text-white">Agregar zona</button></div></form>
          <?php if (!$deliveryZones): ?><p class="rounded-lg border border-dashed bg-white p-5 text-sm text-neutral-500">Todavía no hay zonas configuradas. No se calcularán tarifas supuestas.</p><?php endif; ?>
          <div class="grid gap-4 lg:grid-cols-2"><?php foreach ($deliveryZones as $zone): ?><form method="POST" class="grid gap-3 rounded-xl border border-neutral-200 bg-white p-5 sm:grid-cols-2"><input type="hidden" name="action" value="save_delivery_zone"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="id" value="<?= (int)$zone['id'] ?>"><label class="text-xs">Zona<input name="name" required maxlength="100" value="<?= htmlspecialchars($zone['name'], ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded border p-2"></label><label class="text-xs">Tarifa (S/)<input name="delivery_fee" type="number" min="0" step="0.01" required value="<?= number_format((float)$zone['delivery_fee'], 2, '.', '') ?>" class="mt-1 w-full rounded border p-2"></label><label class="text-xs">Compra mínima (S/)<input name="minimum_order" type="number" min="0" step="0.01" required value="<?= number_format((float)$zone['minimum_order'], 2, '.', '') ?>" class="mt-1 w-full rounded border p-2"></label><label class="text-xs">Minutos estimados<input name="estimated_minutes" type="number" min="1" max="600" value="<?= htmlspecialchars((string)($zone['estimated_minutes'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded border p-2"></label><label class="flex items-center gap-2 text-xs"><input type="checkbox" name="is_active" value="1" <?= !empty($zone['is_active']) ? 'checked' : '' ?>> Zona activa</label><div class="sm:col-span-2"><button class="rounded bg-[#C05041] px-4 py-2 text-xs font-bold text-white">Guardar zona</button></div></form><?php endforeach; ?></div>
        </section>

        <section id="promotions" class="space-y-4">
          <div><h2 class="font-serif text-2xl font-bold">Promociones</h2><p class="mt-1 text-xs text-neutral-500">Activar una regla no crea por sí sola un anuncio público. Confirma condiciones y canje antes de promocionarla.</p></div>
          <form method="POST" class="grid gap-3 rounded-xl border border-neutral-200 bg-white p-5 sm:grid-cols-2 lg:grid-cols-4"><input type="hidden" name="action" value="save_promotion"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><label class="text-xs">Nuevo código<input name="code" required maxlength="40" placeholder="BIENVENIDA" class="mt-1 w-full rounded border p-2"></label><label class="text-xs">Descuento (%)<input name="percent" type="number" min="0.01" max="100" step="0.01" required class="mt-1 w-full rounded border p-2"></label><label class="text-xs">Anticipación (días)<input name="advance_days" type="number" min="0" max="365" required class="mt-1 w-full rounded border p-2"></label><label class="flex items-center gap-2 text-xs"><input type="checkbox" name="active" value="1"> Activar regla</label><div class="sm:col-span-2 lg:col-span-4"><button class="rounded bg-[#1C1918] px-4 py-2 text-xs font-bold text-white">Crear promoción</button></div></form>
          <div class="grid gap-4 lg:grid-cols-2"><?php foreach ($promotions as $promotion): ?><form method="POST" class="grid gap-3 rounded-xl border border-neutral-200 bg-white p-5 sm:grid-cols-2"><input type="hidden" name="action" value="save_promotion"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="id" value="<?= (int)$promotion['id'] ?>"><label class="text-xs">Código<input name="code" required maxlength="40" value="<?= htmlspecialchars($promotion['code'], ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded border p-2"></label><label class="text-xs">Descuento (%)<input name="percent" type="number" min="0.01" max="100" step="0.01" required value="<?= number_format((float)$promotion['percent'], 2, '.', '') ?>" class="mt-1 w-full rounded border p-2"></label><label class="text-xs">Anticipación (días)<input name="advance_days" type="number" min="0" max="365" required value="<?= (int)$promotion['advance_days'] ?>" class="mt-1 w-full rounded border p-2"></label><label class="flex items-center gap-2 text-xs"><input type="checkbox" name="active" value="1" <?= !empty($promotion['active']) ? 'checked' : '' ?>> Regla activa</label><div class="sm:col-span-2"><button class="rounded bg-[#C05041] px-4 py-2 text-xs font-bold text-white">Guardar promoción</button></div></form><?php endforeach; ?></div>
        </section>
      </div>
    <?php elseif ($tab === 'team'): ?>
      <!-- PERSONAL Y USUARIOS: vista consolidada de todas las identidades -->
      <div class="space-y-8">

        <?php if ($teamError !== ''): ?>
          <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert"><?= htmlspecialchars($teamError, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <!-- Resumen numérico -->
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5">
          <div class="bg-white p-5 rounded-xl border border-neutral-200">
            <span class="text-xs text-neutral-500 uppercase font-semibold">Trabajadores</span>
            <span class="font-serif text-3xl font-bold block mt-1"><?= count($staffMembers) ?></span>
            <span class="text-xs text-neutral-500">con acceso al panel</span>
          </div>
          <div class="bg-white p-5 rounded-xl border border-neutral-200">
            <span class="text-xs text-neutral-500 uppercase font-semibold">Personal activo</span>
            <span class="font-serif text-3xl font-bold block mt-1 text-[#4B6B38]"><?= count(array_filter($staffMembers, fn($w) => !empty($w['is_active']))) ?></span>
            <span class="text-xs text-neutral-500">puede iniciar sesión</span>
          </div>
          <div class="bg-white p-5 rounded-xl border border-neutral-200">
            <span class="text-xs text-neutral-500 uppercase font-semibold">Clientes</span>
            <span class="font-serif text-3xl font-bold block mt-1"><?= count($customerList) ?></span>
            <span class="text-xs text-neutral-500">pedidos y reservas</span>
          </div>
          <div class="bg-white p-5 rounded-xl border border-neutral-200">
            <span class="text-xs text-neutral-500 uppercase font-semibold">Cuentas web</span>
            <span class="font-serif text-3xl font-bold block mt-1 text-[#C05041]"><?= count($webUserList) ?></span>
            <span class="text-xs text-neutral-500">registradas con contraseña segura</span>
          </div>
        </div>

        <!-- 0. CREAR USUARIO (siempre visible) -->
        <section class="rounded-xl border-2 border-[#C05041]/30 bg-white p-5 md:p-6">
          <div class="flex flex-wrap items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-full bg-[#C05041] text-xl font-bold text-white">+</span>
            <div>
              <h2 class="font-serif text-2xl font-bold">Crear usuario</h2>
              <p class="mt-0.5 text-xs text-neutral-500">Da de alta un trabajador del panel, una cuenta web o un cliente. Las contraseñas se guardan con <code class="font-mono">password_hash()</code>.</p>
            </div>
          </div>

          <div class="mt-5 grid gap-4 xl:grid-cols-3">

            <!-- Nuevo trabajador del panel -->
            <form method="POST" class="flex flex-col gap-3 rounded-xl border border-neutral-200 bg-neutral-50 p-4">
              <input type="hidden" name="action" value="save_staff">
              <input type="hidden" name="id" value="0">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
              <div>
                <h3 class="text-sm font-bold">Trabajador del panel</h3>
                <p class="text-[11px] text-neutral-500">Podrá entrar a <code class="font-mono">admin.php</code> con su usuario y contraseña.</p>
              </div>
              <label class="text-[11px] font-semibold">Usuario
                <input name="user" required minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]{3,50}" placeholder="ej. recepcion2" class="mt-1 w-full rounded-lg border p-2.5 font-mono text-xs">
              </label>
              <label class="text-[11px] font-semibold">Nombre visible
                <input name="display_name" maxlength="100" placeholder="Ej. Recepción y Sala" class="mt-1 w-full rounded-lg border p-2.5 text-xs">
              </label>
              <div class="grid grid-cols-2 gap-2">
                <label class="text-[11px] font-semibold">Rol
                  <select name="role" class="mt-1 w-full rounded-lg border bg-white p-2.5 text-xs">
                    <?php foreach ($roleLabels as $roleValue => $roleLabel): ?>
                      <option value="<?= htmlspecialchars($roleValue, ENT_QUOTES, 'UTF-8') ?>" <?= $roleValue === 'recepcion' ? 'selected' : '' ?>><?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                  </select>
                </label>
                <label class="text-[11px] font-semibold">Contraseña
                  <input type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password" placeholder="Mín. 8" class="mt-1 w-full rounded-lg border p-2.5 text-xs">
                </label>
              </div>
              <label class="flex items-center gap-2 text-[11px] font-semibold">
                <input type="checkbox" name="is_active" value="1" checked> Activo (puede iniciar sesión)
              </label>
              <button class="mt-auto w-full rounded-lg bg-[#C05041] px-4 py-2.5 text-xs font-bold text-white hover:bg-[#A84234]">Crear trabajador</button>
            </form>

            <!-- Nueva cuenta web -->
            <form method="POST" class="flex flex-col gap-3 rounded-xl border border-neutral-200 bg-neutral-50 p-4">
              <input type="hidden" name="action" value="save_web_user">
              <input type="hidden" name="id" value="0">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
              <div>
                <h3 class="text-sm font-bold">Cuenta web</h3>
                <p class="text-[11px] text-neutral-500">Para clientes que usan <code class="font-mono">registro.php</code> y <code class="font-mono">login.php</code>.</p>
              </div>
              <label class="text-[11px] font-semibold">Correo electrónico
                <input type="email" name="email" required maxlength="191" placeholder="usuario@correo.com" class="mt-1 w-full rounded-lg border p-2.5 text-xs">
              </label>
              <label class="text-[11px] font-semibold">Contraseña
                <input type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password" placeholder="Mínimo 8 caracteres" class="mt-1 w-full rounded-lg border p-2.5 text-xs">
              </label>
              <p class="text-[10px] text-neutral-400">Se guarda como hash Bcrypt; no se puede recuperar en texto plano.</p>
              <button class="mt-auto w-full rounded-lg bg-[#1C1918] px-4 py-2.5 text-xs font-bold text-white hover:bg-[#342d2b]">Crear cuenta web</button>
            </form>

            <!-- Nuevo cliente -->
            <form method="POST" class="flex flex-col gap-3 rounded-xl border border-neutral-200 bg-neutral-50 p-4">
              <input type="hidden" name="action" value="save_customer">
              <input type="hidden" name="id" value="0">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
              <div>
                <h3 class="text-sm font-bold">Cliente</h3>
                <p class="text-[11px] text-neutral-500">Ficha de contacto para pedidos y reservas presenciales o por delivery.</p>
              </div>
              <label class="text-[11px] font-semibold">Nombre completo
                <input name="name" required maxlength="150" placeholder="Ej. Ana Torres" class="mt-1 w-full rounded-lg border p-2.5 text-xs">
              </label>
              <div class="grid grid-cols-2 gap-2">
                <label class="text-[11px] font-semibold">Teléfono
                  <input name="phone" maxlength="50" placeholder="+51 9XX XXX XXX" class="mt-1 w-full rounded-lg border p-2.5 text-xs">
                </label>
                <label class="text-[11px] font-semibold">Correo
                  <input type="email" name="email" maxlength="150" placeholder="cliente@correo.com" class="mt-1 w-full rounded-lg border p-2.5 text-xs">
                </label>
              </div>
              <button class="mt-auto w-full rounded-lg bg-[#1C1918] px-4 py-2.5 text-xs font-bold text-white hover:bg-[#342d2b]">Crear cliente</button>
            </form>
          </div>
        </section>

        <!-- 1. TRABAJADORES DEL PANEL -->
        <section class="rounded-xl border border-neutral-200 bg-white p-5 md:p-6">
          <div>
            <h2 class="font-serif text-2xl font-bold">Trabajadores del panel</h2>
            <p class="mt-1 text-xs text-neutral-500">Personal con acceso a este panel. El rol define qué módulos puede usar cada persona. Usa <strong>Crear usuario</strong> para dar de alta a alguien nuevo.</p>
          </div>

          <?php if (!$staffMembers): ?>
            <p class="mt-5 rounded-lg border border-dashed bg-neutral-50 p-5 text-sm text-neutral-500">No hay trabajadores registrados.</p>
          <?php endif; ?>

          <div class="mt-5 grid gap-3 lg:grid-cols-2">
            <?php foreach ($staffMembers as $worker): ?>
              <div class="rounded-xl border border-neutral-200 p-4">
                <div class="flex items-start justify-between gap-3">
                  <div class="min-w-0">
                    <p class="truncate font-mono text-xs text-neutral-500"><?= htmlspecialchars((string)$worker['user'], ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="truncate font-semibold"><?= htmlspecialchars((string)($worker['display_name'] ?: 'Sin nombre'), ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="mt-1 text-xs">
                      <span class="rounded-full bg-neutral-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide"><?= htmlspecialchars($roleLabels[$worker['role']] ?? (string)$worker['role'], ENT_QUOTES, 'UTF-8') ?></span>
                      <?php if (!empty($worker['is_active'])): ?>
                        <span class="ml-2 font-semibold text-emerald-700">Activo</span>
                      <?php else: ?>
                        <span class="ml-2 font-semibold text-red-700">Inactivo</span>
                      <?php endif; ?>
                    </p>
                    <p class="mt-1 text-[10px] text-neutral-400">Creado: <?= htmlspecialchars((string)$worker['created_at'], ENT_QUOTES, 'UTF-8') ?></p>
                  </div>
                  <?php if ((string)$worker['user'] === (string)$_SESSION['admin']): ?>
                    <span class="rounded-lg bg-neutral-100 px-2.5 py-1 text-[11px] font-semibold text-neutral-500" title="No puedes eliminar la cuenta con la que estás trabajando">Tu cuenta</span>
                  <?php else: ?>
                    <form method="POST" onsubmit="return confirm('¿Eliminar este trabajador? Esta acción no se puede deshacer.');">
                      <input type="hidden" name="action" value="delete_staff">
                      <input type="hidden" name="id" value="<?= (int)$worker['id'] ?>">
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                      <button class="rounded-lg border border-red-200 px-2.5 py-1 text-[11px] font-semibold text-red-700 hover:bg-red-50">Eliminar</button>
                    </form>
                  <?php endif; ?>
                </div>

                <details class="mt-3 border-t border-neutral-100 pt-3">
                  <summary class="cursor-pointer text-xs font-semibold text-[#C05041]">Editar trabajador</summary>
                  <form method="POST" class="mt-3 grid gap-2 sm:grid-cols-2">
                    <input type="hidden" name="action" value="save_staff">
                    <input type="hidden" name="id" value="<?= (int)$worker['id'] ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <label class="text-[11px] font-semibold">Usuario
                      <input name="user" required minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]{3,50}" value="<?= htmlspecialchars((string)$worker['user'], ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded border p-2 font-mono text-xs">
                    </label>
                    <label class="text-[11px] font-semibold">Nombre visible
                      <input name="display_name" maxlength="100" value="<?= htmlspecialchars((string)($worker['display_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded border p-2 text-xs">
                    </label>
                    <label class="text-[11px] font-semibold">Rol
                      <select name="role" class="mt-1 w-full rounded border bg-white p-2 text-xs">
                        <?php foreach ($roleLabels as $roleValue => $roleLabel): ?>
                          <option value="<?= htmlspecialchars($roleValue, ENT_QUOTES, 'UTF-8') ?>" <?= $worker['role'] === $roleValue ? 'selected' : '' ?>><?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                      </select>
                    </label>
                    <label class="text-[11px] font-semibold">Nueva contraseña (opcional)
                      <input type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" placeholder="Dejar vacío para conservar" class="mt-1 w-full rounded border p-2 text-xs">
                    </label>
                    <label class="flex items-center gap-2 rounded border border-neutral-200 bg-neutral-50 p-2 text-[11px] font-semibold sm:col-span-2">
                      <input type="checkbox" name="is_active" value="1" <?= !empty($worker['is_active']) ? 'checked' : '' ?>> Activo (puede iniciar sesión)
                    </label>
                    <div class="sm:col-span-2">
                      <button class="w-full rounded-lg bg-[#C05041] px-4 py-2 text-xs font-bold text-white">Guardar cambios</button>
                    </div>
                  </form>
                </details>
              </div>
            <?php endforeach; ?>
          </div>
        </section>

        <!-- 2. CLIENTES DEL RESTAURANTE -->
        <section class="rounded-xl border border-neutral-200 bg-white p-5 md:p-6">
          <div>
            <h2 class="font-serif text-2xl font-bold">Clientes registrados</h2>
            <p class="mt-1 text-xs text-neutral-500">Personas que hicieron un pedido o una reserva. Se guardan para contactarlas por delivery o reservas. Usa <strong>Crear usuario</strong> para agregar una ficha nueva.</p>
          </div>

          <?php if (!$customerList): ?>
            <p class="mt-5 rounded-lg border border-dashed bg-neutral-50 p-5 text-sm text-neutral-500">Todavía no hay clientes registrados.</p>
          <?php endif; ?>

          <div class="mt-5 grid gap-3 lg:grid-cols-2">
            <?php foreach ($customerList as $client): ?>
              <div class="rounded-xl border border-neutral-200 p-4">
                <div class="flex items-start justify-between gap-3">
                  <div class="min-w-0">
                    <p class="truncate font-semibold"><?= htmlspecialchars((string)$client['name'], ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="mt-1 font-mono text-xs text-neutral-500"><?= htmlspecialchars((string)($client['phone'] ?: 'Sin teléfono'), ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="truncate text-xs text-neutral-500"><?= htmlspecialchars((string)($client['email'] ?: 'Sin correo'), ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="mt-1 text-[10px] text-neutral-400">
                      <span class="rounded-full <?= ($client['record_origin'] ?? 'live') === 'sample' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' ?> px-2 py-0.5 font-bold uppercase"><?= ($client['record_origin'] ?? 'live') === 'sample' ? 'Ejemplo' : 'Real' ?></span>
                      · Registrado: <?= htmlspecialchars((string)$client['created_at'], ENT_QUOTES, 'UTF-8') ?>
                    </p>
                  </div>
                  <form method="POST" onsubmit="return confirm('¿Eliminar este cliente? Si tiene pedidos o reservas, el sistema impedirá el borrado para conservar el historial.');">
                    <input type="hidden" name="action" value="delete_customer">
                    <input type="hidden" name="id" value="<?= (int)$client['id'] ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <button class="rounded-lg border border-red-200 px-2.5 py-1 text-[11px] font-semibold text-red-700 hover:bg-red-50">Eliminar</button>
                  </form>
                </div>

                <details class="mt-3 border-t border-neutral-100 pt-3">
                  <summary class="cursor-pointer text-xs font-semibold text-[#C05041]">Editar cliente</summary>
                  <form method="POST" class="mt-3 grid gap-2 sm:grid-cols-2">
                    <input type="hidden" name="action" value="save_customer">
                    <input type="hidden" name="id" value="<?= (int)$client['id'] ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <label class="text-[11px] font-semibold sm:col-span-2">Nombre completo
                      <input name="name" required maxlength="150" value="<?= htmlspecialchars((string)$client['name'], ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded border p-2 text-xs">
                    </label>
                    <label class="text-[11px] font-semibold">Teléfono
                      <input name="phone" maxlength="50" value="<?= htmlspecialchars((string)($client['phone'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded border p-2 text-xs">
                    </label>
                    <label class="text-[11px] font-semibold">Correo
                      <input type="email" name="email" maxlength="150" value="<?= htmlspecialchars((string)($client['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded border p-2 text-xs">
                    </label>
                    <div class="sm:col-span-2">
                      <button class="w-full rounded-lg bg-[#C05041] px-4 py-2 text-xs font-bold text-white">Guardar cambios</button>
                    </div>
                  </form>
                </details>
              </div>
            <?php endforeach; ?>
          </div>
        </section>

        <!-- 3. CUENTAS WEB (registro.php) -->
        <section class="rounded-xl border border-neutral-200 bg-white p-5 md:p-6">
          <div>
            <h2 class="font-serif text-2xl font-bold">Cuentas web</h2>
            <p class="mt-1 text-xs text-neutral-500">Usuarios creados desde <code class="font-mono">registro.php</code>. La contraseña se guarda como hash Bcrypt: nunca se muestra ni se puede recuperar en texto plano. Usa <strong>Crear usuario</strong> para dar de alta una cuenta nueva.</p>
          </div>

          <?php if (!$webUserList): ?>
            <p class="mt-5 rounded-lg border border-dashed bg-neutral-50 p-5 text-sm text-neutral-500">Todavía no hay cuentas web registradas.</p>
          <?php endif; ?>

          <div class="mt-5 grid gap-3 lg:grid-cols-2">
            <?php foreach ($webUserList as $webUser): ?>
              <div class="rounded-xl border border-neutral-200 p-4">
                <div class="flex items-start justify-between gap-3">
                  <div class="min-w-0">
                    <p class="truncate font-semibold"><?= htmlspecialchars((string)$webUser['email'], ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="mt-1 font-mono text-xs text-neutral-500" title="Solo se muestra el prefijo del algoritmo y el costo"><?= htmlspecialchars(substr((string)$webUser['password'], 0, 7), ENT_QUOTES, 'UTF-8') ?>&hellip;</p>
                    <p class="mt-1 text-[10px] text-neutral-400">Creado: <?= htmlspecialchars((string)$webUser['creado_en'], ENT_QUOTES, 'UTF-8') ?></p>
                  </div>
                  <form method="POST" onsubmit="return confirm('¿Eliminar esta cuenta web? Esta acción no se puede deshacer.');">
                    <input type="hidden" name="action" value="delete_web_user">
                    <input type="hidden" name="id" value="<?= (int)$webUser['id'] ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <button class="rounded-lg border border-red-200 px-2.5 py-1 text-[11px] font-semibold text-red-700 hover:bg-red-50">Eliminar</button>
                  </form>
                </div>

                <details class="mt-3 border-t border-neutral-100 pt-3">
                  <summary class="cursor-pointer text-xs font-semibold text-[#C05041]">Editar cuenta web</summary>
                  <form method="POST" class="mt-3 grid gap-2 sm:grid-cols-2">
                    <input type="hidden" name="action" value="save_web_user">
                    <input type="hidden" name="id" value="<?= (int)$webUser['id'] ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <label class="text-[11px] font-semibold">Correo electrónico
                      <input type="email" name="email" required maxlength="191" value="<?= htmlspecialchars((string)$webUser['email'], ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded border p-2 text-xs">
                    </label>
                    <label class="text-[11px] font-semibold">Nueva contraseña (opcional)
                      <input type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" placeholder="Dejar vacío para conservar" class="mt-1 w-full rounded border p-2 text-xs">
                    </label>
                    <div class="sm:col-span-2">
                      <button class="w-full rounded-lg bg-[#C05041] px-4 py-2 text-xs font-bold text-white">Guardar cambios</button>
                    </div>
                  </form>
                </details>
              </div>
            <?php endforeach; ?>
          </div>
          <p class="mt-4 text-[10px] text-neutral-400">Por seguridad solo se muestra el prefijo del hash. El valor completo se revisa en phpMyAdmin durante la exposición.</p>
        </section>
      </div>
    <?php elseif ($tab === 'tables'): ?>
      <!-- Vista de mapa de mesas -->
      <div class="space-y-4">
        <h2 class="font-serif text-2xl font-bold">Áreas y mesas</h2>
        <div class="grid gap-4 lg:grid-cols-2">
          <form method="POST" class="bg-white rounded-xl border border-neutral-200 p-5 space-y-3"><input type="hidden" name="action" value="create_dining_area"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><label class="block text-xs font-semibold">Crear área del local<input name="name" maxlength="80" required placeholder="Ej. Salón principal" class="mt-2 w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm"></label><button class="rounded bg-[#C05041] px-4 py-2 text-xs font-bold text-white">Agregar área</button></form>
          <form method="POST" class="bg-white rounded-xl border border-neutral-200 p-5 space-y-3"><input type="hidden" name="action" value="create_dining_table"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><div class="grid grid-cols-3 gap-2"><label class="col-span-3 text-xs font-semibold">Agregar mesa<select name="area_id" required class="mt-2 w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm"><option value="">Selecciona un área</option><?php foreach ($areas as $area): ?><option value="<?= (int)$area['id'] ?>"><?= htmlspecialchars($area['name']) ?></option><?php endforeach; ?></select></label><label class="text-xs">N.º<input type="number" name="table_number" min="1" required class="mt-2 w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm"></label><label class="col-span-2 text-xs">Asientos<input type="number" name="seats" min="1" max="30" required class="mt-2 w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm"></label></div><button class="rounded bg-[#1C1918] px-4 py-2 text-xs font-bold text-white" <?= !$areas ? 'disabled' : '' ?>>Agregar mesa</button><?php if (!$areas): ?><p class="text-xs text-neutral-500">Crea primero un área del local.</p><?php endif; ?></form>
        </div>
        <?php if ($managedAreas): ?><div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"><?php foreach ($managedAreas as $area): ?><form method="POST" class="rounded-xl border border-neutral-200 bg-white p-4"><input type="hidden" name="action" value="save_dining_area"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="id" value="<?= (int)$area['id'] ?>"><label class="block text-xs font-semibold">Área<input name="name" required maxlength="80" value="<?= htmlspecialchars($area['name'], ENT_QUOTES, 'UTF-8') ?>" class="mt-2 w-full rounded border p-2"></label><p class="mt-2 text-xs text-neutral-500"><?= (int)$area['capacity'] ?> asientos activos</p><label class="mt-3 flex items-center gap-2 text-xs"><input type="checkbox" name="is_active" value="1" <?= !empty($area['is_active']) ? 'checked' : '' ?>> Área visible para reservas</label><button class="mt-3 rounded bg-[#C05041] px-3 py-2 text-[11px] font-bold text-white">Guardar área</button></form><?php endforeach; ?></div><?php endif; ?>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-4">
          <?php if (!$tables): ?><p class="col-span-full rounded-xl border border-dashed border-neutral-300 bg-white px-5 py-10 text-center text-sm text-neutral-500">Aún no hay mesas reales configuradas. Agrega las áreas y mesas del local para habilitar reservas.</p><?php endif; ?>
          <?php foreach ($tables as $t): ?>
            <div class="bg-white rounded-2xl border <?= $t['status'] === 'free' ? 'border-emerald-300' : ($t['status'] === 'occupied' ? 'border-red-300' : 'border-amber-300') ?> p-4 text-center shadow-sm">
              <form method="POST">
              <input type="hidden" name="action" value="set_table_status">
              <input type="hidden" name="id" value="<?= $t['id'] ?>">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
              <p class="font-serif text-3xl font-bold">Mesa <?= htmlspecialchars($t['table_number']) ?></p>
              <p class="text-[10px] uppercase tracking-wider text-neutral-500"><?= htmlspecialchars($t['area_name']) ?> · <?= htmlspecialchars($t['seats']) ?> personas</p>
              <span class="mt-2 inline-block px-3 py-1 rounded-full text-[10px] font-bold uppercase <?= $t['status'] === 'free' ? 'bg-emerald-100 text-emerald-700' : ($t['status'] === 'occupied' ? 'bg-red-100 text-red-700' : ($t['status'] === 'out_of_service' ? 'bg-neutral-200 text-neutral-600' : 'bg-amber-100 text-amber-700')) ?>">
                <?= $t['status'] === 'free' ? 'Libre' : ($t['status'] === 'occupied' ? 'Ocupada' : ($t['status'] === 'out_of_service' ? 'Fuera de servicio' : 'Reservada')) ?>
              </span>
              <div class="mt-3 flex justify-center gap-2">
                <?php foreach (['free' => 'Libre', 'occupied' => 'Ocupada', 'reserved' => 'Reservada', 'out_of_service' => 'Fuera de servicio'] as $statusValue => $statusLabel): ?>
                  <?php if ($t['status'] !== $statusValue): ?><button name="status" value="<?= $statusValue ?>" class="rounded border border-neutral-200 px-2 py-1 text-[10px] hover:border-[#C05041] hover:text-[#C05041]">Marcar <?= $statusLabel ?></button><?php endif; ?>
                <?php endforeach; ?>
              </div>
              </form>
              <details class="mt-3 border-t pt-3 text-left"><summary class="cursor-pointer text-[11px] font-semibold text-[#C05041]">Editar datos de mesa</summary><form method="POST" class="mt-2 space-y-2"><input type="hidden" name="action" value="update_dining_table"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><label class="block text-[11px]">Área<select name="area_id" required class="mt-1 w-full rounded border bg-white p-2 text-xs"><?php foreach ($managedAreas as $areaOption): ?><option value="<?= (int)$areaOption['id'] ?>" <?= (int)$areaOption['id'] === (int)$t['area_id'] ? 'selected' : '' ?> <?= empty($areaOption['is_active']) ? 'disabled' : '' ?>><?= htmlspecialchars($areaOption['name']) ?><?= empty($areaOption['is_active']) ? ' · inactiva' : '' ?></option><?php endforeach; ?></select></label><div class="grid grid-cols-2 gap-2"><label class="text-[11px]">N.º<input name="table_number" type="number" min="1" required value="<?= (int)$t['table_number'] ?>" class="mt-1 w-full rounded border p-2 text-xs"></label><label class="text-[11px]">Asientos<input name="seats" type="number" min="1" max="30" required value="<?= (int)$t['seats'] ?>" class="mt-1 w-full rounded border p-2 text-xs"></label></div><button class="w-full rounded bg-[#1C1918] px-3 py-2 text-[11px] font-semibold text-white">Guardar mesa</button></form></details>
            </div>
          <?php endforeach; ?>
        </div>
        <p class="text-[10px] text-neutral-400">El cupo de reservas se calcula con los asientos registrados en las mesas de cada área.</p>
      </div>
    <?php else: ?>
      <!-- PANEL PRINCIPAL (INDICADORES) -->
      <div class="space-y-6">
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5">
          <div class="bg-white p-5 rounded-xl border border-neutral-200">
            <span class="text-xs text-neutral-500 uppercase font-semibold">Pedidos de hoy</span>
            <span class="font-serif text-3xl font-bold block mt-1"><?= count($todayOrders) ?></span>
            <span class="text-xs text-amber-700 font-medium"><?= $pendingTodayCount ?> por confirmar</span>
          </div>
          <div class="bg-white p-5 rounded-xl border border-neutral-200">
            <span class="text-xs text-neutral-500 uppercase font-semibold">Reservas de hoy</span>
            <span class="font-serif text-3xl font-bold block mt-1"><?= count($todayReservations) ?></span>
            <span class="text-xs text-amber-700 font-medium"><?= $pendingReservations ?> pendientes</span>
          </div>
          <div class="bg-white p-5 rounded-xl border border-neutral-200">
            <span class="text-xs text-neutral-500 uppercase font-semibold">Productos en carta</span>
            <span class="font-serif text-3xl font-bold block mt-1 text-[#4B6B38]"><?= $activeDishes ?></span>
            <span class="text-xs text-neutral-500">Disponibles para pedir</span>
          </div>
          <div class="bg-white p-5 rounded-xl border border-neutral-200">
            <span class="text-xs text-neutral-500 uppercase font-semibold">Asientos del local</span>
            <span class="font-serif text-3xl font-bold block mt-1 text-[#1C1918]"><?= array_sum(array_map(fn($t) => (int)$t['seats'], array_filter($tables, fn($t) => $t['status'] !== 'out_of_service'))) ?></span>
            <span class="text-xs text-neutral-500">en mesas configuradas</span>
          </div>
        </div>
      </div>
    <?php endif; ?>

  </main>

  <script src="js/admin.js" defer></script>
  <script src="js/form-validation.js" defer></script>
</body>
</html>
