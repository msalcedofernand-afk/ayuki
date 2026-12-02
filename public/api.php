<?php
/**
 * Ayuki Sushi & Robata - API de comunicación AJAX / JSON
 * Miraflores, Lima - Perú
 *
 * Este archivo recibe peticiones del panel admin y de la carta (vía fetch),
 * ejecuta la acción pedida y devuelve siempre una respuesta en formato JSON.
 */
header('Content-Type: application/json; charset=utf-8'); // Indica que la respuesta será JSON
require_once dirname(__DIR__) . '/bootstrap.php'; // Carga la conexión a BD y las funciones de datos

// La acción puede venir por GET o por POST
$action = $_GET['action'] ?? ($_POST['action'] ?? '');

if (in_array($action, ['update_status', 'toggle_dish', 'get_reservations', 'admin_summary'], true)) {
    // Sesión vigente y cuenta activa (se revalida en cada petición).
    if (currentAdminRow() === null) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Inicie sesión como administrador.']);
        exit;
    }
    $requiredPerm = ['update_status' => 'reservas', 'get_reservations' => 'reservas', 'toggle_dish' => 'carta'][$action] ?? null;
    if ($requiredPerm !== null && !adminCan($requiredPerm)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Tu rol no permite esta acción.']);
        exit;
    }
}
if (in_array($action, ['update_status', 'toggle_dish'], true) && (
    $_SERVER['REQUEST_METHOD'] !== 'POST'
    || empty($_SESSION['admin_csrf'])
    || !hash_equals($_SESSION['admin_csrf'], (string)($_POST['csrf_token'] ?? ''))
)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Solicitud no válida. Actualiza el panel e inténtalo de nuevo.']);
    exit;
}
switch ($action) {
    // Cambia el estado de una reserva (confirmada, sentada, cancelada, etc.)
    case 'update_status':
        $id = $_POST['id'] ?? '';
        $status = strtolower($_POST['status'] ?? '');
        $allowed = ['confirmed', 'pending', 'seated', 'completed', 'cancelled']; // Estados válidos
        if ($id && in_array($status, $allowed)) {
            changeReservationStatus($id, $status, (string)$_SESSION['admin']);
            echo json_encode(['success' => true, 'id' => $id, 'status' => $status]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Parámetros o estado inválido']);
        }
        break;

    // Marca un plato como disponible o agotado
    case 'toggle_dish':
        $id = $_POST['id'] ?? '';
        if ($id) {
            toggleDishAvailability($id);
            echo json_encode(['success' => true, 'id' => $id]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Falta ID del plato']);
        }
        break;

    // Solicita una reserva; el estado queda pendiente hasta que el personal la confirme.
    case 'add_reservation':
        $payload = $_POST;
        if (!$payload) {
            $json = json_decode(file_get_contents('php://input'), true);
            if (is_array($json)) $payload = $json;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['booking_csrf']) || !hash_equals($_SESSION['booking_csrf'], (string)($payload['csrf_token'] ?? ''))) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Actualiza la página y vuelve a enviar la solicitud.']);
            break;
        }
        $name = trim((string)($payload['name'] ?? ''));
        $phone = trim((string)($payload['phone'] ?? ''));
        $email = strtolower(trim((string)($payload['email'] ?? '')));
        $areaId = (int)($payload['area_id'] ?? 0);
        $date = trim((string)($payload['date'] ?? ''));
        $time = trim((string)($payload['time'] ?? ''));
        $guests = (int)($payload['guests'] ?? 0);
        $requestId = strtolower(trim((string)($payload['request_id'] ?? '')));
        if (!preg_match('/^[a-f0-9]{32}$/', $requestId)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Falta el identificador de solicitud (request_id) de 32 caracteres hexadecimales.']);
            break;
        }
        if ($name === '' || $phone === '' || $areaId < 1 || $guests < 1 || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Revisa nombre, teléfono, área, personas y correo.']);
            break;
        }
        $payloadHash = hash('sha256', json_encode([$name, $phone, $email, $areaId, $date, $time, $guests, trim((string)($payload['notes'] ?? ''))]));
        // Clave, reserva y recibo en UNA transacción. Si algo falla antes del commit, no queda nada guardado.
        $pdo = getDbConnection();
        $pdo->beginTransaction();
        try {
            $claim = idempotencyClaim('reservation', $requestId, $payloadHash);
            if ($claim['state'] !== 'new') {
                $pdo->rollBack();
                if ($claim['state'] === 'replay') {
                    http_response_code(200);
                    echo json_encode($claim['response'] + ['replayed' => true]);
                } elseif ($claim['state'] === 'conflict') {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'code' => 'request_id_conflict', 'error' => 'Esa solicitud ya se registró con otros datos.']);
                } else {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'code' => 'request_in_progress', 'error' => 'La solicitud anterior aún se está procesando. Reintenta en unos segundos.']);
                }
                break;
            }
            $newId = 'AYU-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
            saveReservationBase([
                'id' => $newId, 'name' => $name, 'phone' => $phone, 'email' => $email,
                'area_id' => $areaId, 'date' => $date, 'time' => $time, 'guests' => $guests,
                'duration_minutes' => 120, 'status' => 'pending', 'source' => 'web',
                'notes' => trim((string)($payload['notes'] ?? '')),
            ]);
            $resp = ['success' => true, 'id' => $newId, 'status' => 'pending', 'email_notified' => false, 'message' => 'Solicitud recibida. La reserva todavía no está confirmada; el equipo se comunicará contigo.'];
            if (getenv('AYUKI_TEST_FAULT') === 'after_save') throw new LogicException('Fallo inyectado para prueba de recuperación.');
            idempotencyStore('reservation', $requestId, $newId, $resp);
            $pdo->commit();
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            break;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'No se pudo registrar la solicitud. Inténtalo nuevamente.']);
            break;
        }
        // Después del commit: un fallo de correo no revierte la reserva ni el recibo.
        if ($email !== '' && sendCustomerNotificationEmail(
            $email,
            "Solicitud de reserva {$newId} · Ayuki",
            "Hola {$name},\n\nHemos recibido tu solicitud de reserva presencial en Ayuki.\nCódigo: {$newId}\nFecha: {$date} a las {$time}\nPersonas: {$guests}\nEstado: Pendiente de confirmación por el equipo.\n\nGracias por elegir Ayuki Japanese Fusion Food."
        )) {
            $resp['email_notified'] = true;
            $resp['message'] .= ' Se envió una constancia a tu correo (' . $email . ').';
        }
        idempotencyUpdateResponse('reservation', $requestId, $resp);
        http_response_code(202);
        echo json_encode($resp);
        break;

    // Registra el cobro completo de un pedido (caja/admin). Solo medios ya definidos en la BD: yape, plin, card, cash.
    case 'record_payment':
        if (currentAdminRow() === null) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Inicie sesión como administrador.']);
            break;
        }
        if (!adminCan('pagos')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Tu rol no permite registrar cobros.']);
            break;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['admin_csrf']) || !hash_equals($_SESSION['admin_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Solicitud no válida. Actualiza el panel e inténtalo de nuevo.']);
            break;
        }
        try {
            $paid = recordOrderPayment(trim((string)($_POST['order_id'] ?? '')), strtolower(trim((string)($_POST['method'] ?? ''))));
            echo json_encode(['success' => true] + $paid);
        } catch (RuntimeException $e) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'No se pudo registrar el cobro.']);
        }
        break;

    case 'get_areas':
        echo json_encode(['success' => true, 'areas' => getDiningAreas()]);
        break;

    // Registra un pedido con precios calculados desde la carta y una zona configurada.
    case 'add_order':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Utiliza POST para enviar el pedido.']);
            break;
        }
        $payload = $_POST;
        if (!$payload) {
            $json = json_decode(file_get_contents('php://input'), true);
            if (is_array($json)) $payload = $json;
        }
        if (empty($_SESSION['order_csrf']) || !hash_equals($_SESSION['order_csrf'], (string)($payload['csrf_token'] ?? ''))) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Actualiza la página antes de enviar el pedido.']);
            break;
        }
        $requestId = (string)($payload['request_id'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/', $requestId)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Identificador de solicitud inválido.']);
            break;
        }
        $items = $payload['items'] ?? [];
        if (is_string($items)) $items = json_decode($items, true);
        $name = trim((string)($payload['name'] ?? ''));
        $phone = trim((string)($payload['phone'] ?? ''));
        $address = trim((string)($payload['delivery_address'] ?? ''));
        $zoneId = (int)($payload['delivery_zone_id'] ?? 0);
        if ($name === '' || $phone === '' || $address === '' || $zoneId < 1 || !is_array($items) || !$items) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Completa nombre, teléfono, zona de entrega, dirección y productos.']);
            break;
        }
        $legacyOrderHash = hash('sha256', json_encode([$name, $phone, trim((string)($payload['email'] ?? '')), $address, $zoneId, $items, trim((string)($payload['requested_for'] ?? '')), trim((string)($payload['notes'] ?? '')), !empty($payload['join_promo'])]));
        $payloadHash = hash('sha256', json_encode([$name, $phone, trim((string)($payload['email'] ?? '')), $address, $zoneId, $items, trim((string)($payload['requested_for'] ?? '')), trim((string)($payload['notes'] ?? '')), !empty($payload['join_promo']), trim((string)($payload['delivery_reference'] ?? ''))]));
        // Clave, pedido y recibo en UNA transacción. Si algo falla antes del commit, no queda nada guardado.
        $pdo = getDbConnection();
        $pdo->beginTransaction();
        try {
            $claim = idempotencyClaim('order', $requestId, $payloadHash, $legacyOrderHash, trim((string)($payload['delivery_reference'] ?? '')));
            if ($claim['state'] !== 'new') {
                $pdo->rollBack();
                if ($claim['state'] === 'replay') {
                    http_response_code(200);
                    echo json_encode($claim['response'] + ['replayed' => true]);
                } elseif ($claim['state'] === 'conflict') {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'code' => 'request_id_conflict', 'error' => 'Ese pedido ya se registró con otros datos.']);
                } else {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'code' => 'request_in_progress', 'error' => 'El pedido anterior aún se está procesando. Reintenta en unos segundos.']);
                }
                break;
            }
            $requestedFor = trim((string)($payload['requested_for'] ?? ''));
            if ($requestedFor === '') $requestedFor = date('Y-m-d H:i:s');
            else {
                $when = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $requestedFor, new DateTimeZone('America/Lima'));
                $dateErrors = DateTimeImmutable::getLastErrors();
                if (!$when || ($dateErrors && ($dateErrors['warning_count'] || $dateErrors['error_count'])) || $when->format('Y-m-d H:i') !== $requestedFor || $when < new DateTimeImmutable('now', new DateTimeZone('America/Lima'))) throw new RuntimeException('El horario solicitado debe ser actual o futuro y usar fecha válida.');
                $requestedFor = $when->format('Y-m-d H:i:s');
            }
            $source = 'web';
            if (!in_array($source, ['web','whatsapp','phone','instagram','staff'], true)) throw new RuntimeException('Canal de pedido no válido.');
            $newId = 'AYU-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
            saveOrderBase([
                'id' => $newId, 'name' => $name, 'phone' => $phone,
                'email' => trim((string)($payload['email'] ?? '')),
                'delivery_zone_id' => $zoneId, 'delivery_address' => $address,
                'delivery_reference' => $payload['delivery_reference'] ?? '',
                'requested_for' => $requestedFor, 'source' => $source,
                'notes' => trim((string)($payload['notes'] ?? '')), 'items' => $items,
                'promotion_code' => !empty($payload['join_promo']) ? 'BIENVENIDA' : '',
            ]);
            $totalQuery = $pdo->prepare('SELECT total_amount FROM orders WHERE id=?');
            $totalQuery->execute([$newId]);
            $totalAmount = $totalQuery->fetchColumn();
            $receipt = ['success' => true, 'id' => $newId, 'total' => $totalAmount, 'email_notified' => false, 'message' => 'Pedido recibido. El equipo confirmará la cobertura y el horario.'];
            if (getenv('AYUKI_TEST_FAULT') === 'after_save') throw new LogicException('Fallo inyectado para prueba de recuperación.');
            idempotencyStore('order', $requestId, $newId, $receipt);
            $pdo->commit();
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            break;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'No se pudo registrar el pedido. Inténtalo nuevamente.']);
            break;
        }
        // Después del commit: un fallo de correo no revierte el pedido ni el recibo.
        $customerEmail = strtolower(trim((string)($payload['email'] ?? '')));
        if ($customerEmail !== '' && sendCustomerNotificationEmail(
            $customerEmail,
            "Pedido en línea {$newId} · Ayuki",
            "Hola {$name},\n\nRecibimos tu pedido de delivery en Ayuki.\nCódigo de pedido: {$newId}\nDirección de entrega: {$address}\nTotal registrado: S/ " . number_format((float)$totalAmount, 2) . "\nEstado: Pendiente de confirmación y pago contra entrega.\n\nGracias por pedir en Ayuki Japanese Fusion Food."
        )) {
            $receipt['email_notified'] = true;
            $receipt['message'] .= ' Se envió una constancia a tu correo (' . $customerEmail . ').';
        }
        idempotencyUpdateResponse('order', $requestId, $receipt);
        http_response_code(201);
        echo json_encode($receipt);
        break;

    // Devuelve todas las reservas guardadas
    case 'get_reservations':
        echo json_encode(['success' => true, 'reservations' => getReservations()]);
        break;

    // Resumen ligero para mantener actualizados los avisos del panel sin recargarlo.
    case 'admin_summary':
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Método no permitido.']);
            break;
        }
        try {
            $pdo = getDbConnection();
            if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');
            $summary = [
                'pendingOrders' => (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE record_origin='live' AND status='received'")->fetchColumn(),
                'pendingReservations' => (int)$pdo->query("SELECT COUNT(*) FROM reservations WHERE record_origin='live' AND status='pending'")->fetchColumn(),
                'ordersToday' => (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE record_origin='live' AND DATE(requested_for)=CURDATE()")->fetchColumn(),
                'reservationsToday' => (int)$pdo->query("SELECT COUNT(*) FROM reservations WHERE record_origin='live' AND date=CURDATE()")->fetchColumn(),
                'lastOrderChange' => (string)$pdo->query("SELECT COALESCE(MAX(updated_at),'') FROM orders WHERE record_origin='live'")->fetchColumn(),
                'lastReservationChange' => (string)$pdo->query("SELECT COALESCE(MAX(e.created_at),'') FROM reservation_status_events e JOIN reservations r ON r.id=e.reservation_id WHERE r.record_origin='live'")->fetchColumn(),
            ];
            echo json_encode(['success' => true, 'summary' => $summary]);
        } catch (Throwable $e) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'No se pudo actualizar el resumen.']);
        }
        break;

    // Devuelve todos los platos de la carta
    case 'get_dishes':
        echo json_encode(['success' => true, 'dishes' => getDishes()]);
        break;

    // Cualquier acción no reconocida devuelve error
    default:
        echo json_encode(['success' => false, 'error' => 'Acción no reconocida']);
        break;
}
