<?php

function getRestaurantSettings(): array {
    $defaults = [
        'restaurant_name' => REST_NAME, 'street_address' => '', 'locality' => 'Chiclayo',
        'region' => 'Lambayeque', 'country_code' => 'PE', 'phone' => REST_PHONE,
        'whatsapp_number' => '51981229538', 'public_email' => '',
        'instagram_url' => 'https://www.instagram.com/ayuki_cix/', 'map_url' => '',
        'opening_hours' => '',
        'reservation_policy' => 'Las solicitudes quedan pendientes hasta que el personal confirme la reserva.',
        'delivery_note' => 'Consulta cobertura, tarifa y tiempo estimado por WhatsApp.',
        'web_orders_enabled' => 1,
        'web_reservations_enabled' => 1
    ];
    $pdo = getDbConnection();
    if (!$pdo) return $defaults;
    $row = $pdo->query('SELECT * FROM restaurant_settings WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
    return $row ? array_merge($defaults, $row) : $defaults;
}

const RESERVATION_WEEKDAYS = ['mon' => 'Lunes', 'tue' => 'Martes', 'wed' => 'Miércoles', 'thu' => 'Jueves', 'fri' => 'Viernes', 'sat' => 'Sábado', 'sun' => 'Domingo'];
const RESERVATION_WEEKDAY_KEYS = ['Mon' => 'mon', 'Tue' => 'tue', 'Wed' => 'wed', 'Thu' => 'thu', 'Fri' => 'fri', 'Sat' => 'sat', 'Sun' => 'sun'];

// Minutos desde medianoche para "HH:MM"; null si el formato no es válido.
function reservationTimeToMinutes(string $hhmm): ?int {
    if (!preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])$/', $hhmm, $m)) return null;
    return ((int)$m[1]) * 60 + (int)$m[2];
}

// Construye el horario desde el formulario del panel. Devuelve null si todo está vacío (reservas web desactivadas).
function buildReservationSchedule(array $data): ?array {
    $days = [];
    $anyOpen = false;
    foreach (array_keys(RESERVATION_WEEKDAYS) as $key) {
        $open = trim((string)($data['res_'.$key.'_open'] ?? ''));
        $close = trim((string)($data['res_'.$key.'_close'] ?? ''));
        if (!empty($data['res_'.$key.'_closed']) || ($open === '' && $close === '')) {
            $days[$key] = null;
            continue;
        }
        $o = reservationTimeToMinutes($open);
        $c = reservationTimeToMinutes($close);
        if ($o === null || $c === null || $c <= $o) {
            throw new RuntimeException('Revisa el horario del '.strtolower(RESERVATION_WEEKDAYS[$key]).': usa HH:MM y la hora de cierre debe ser posterior a la de apertura.');
        }
        $days[$key] = ['open' => $open, 'close' => $close];
        $anyOpen = true;
    }
    $leadRaw = trim((string)($data['res_min_lead_minutes'] ?? ''));
    if (!$anyOpen && $leadRaw === '') return null;
    if (!$anyOpen) throw new RuntimeException('Marca al menos un día con horario de reservas, o deja vacíos todos los campos para desactivar las reservas web.');
    if ($leadRaw === '' || !ctype_digit($leadRaw) || (int)$leadRaw > 10080) throw new RuntimeException('Indica la antelación mínima en minutos (de 0 a 10080).');
    return ['lead_minutes' => (int)$leadRaw, 'days' => $days];
}

// Lee el horario guardado. null si falta o no es válido: en ese caso las reservas web quedan desactivadas.
function reservationScheduleConfig(array $settings): ?array {
    $raw = $settings['reservation_schedule'] ?? null;
    if (!is_string($raw) || trim($raw) === '') return null;
    $cfg = json_decode($raw, true);
    if (!is_array($cfg) || !isset($cfg['lead_minutes'], $cfg['days']) || !is_int($cfg['lead_minutes']) || !is_array($cfg['days'])) return null;
    if ($cfg['lead_minutes'] < 0 || $cfg['lead_minutes'] > 10080) return null;
    foreach (array_keys(RESERVATION_WEEKDAYS) as $key) {
        if (!array_key_exists($key, $cfg['days'])) return null;
        $d = $cfg['days'][$key];
        if ($d === null) continue;
        if (!is_array($d)) return null;
        $o = reservationTimeToMinutes((string)($d['open'] ?? ''));
        $c = reservationTimeToMinutes((string)($d['close'] ?? ''));
        if ($o === null || $c === null || $c <= $o) return null;
    }
    return $cfg;
}

// Comprueba día, horario y antelación. Lanza RuntimeException con el motivo para mostrar al cliente.
function assertReservationSlot(array $cfg, DateTimeImmutable $start, int $duration, DateTimeImmutable $now): void {
    $dayKey = RESERVATION_WEEKDAY_KEYS[$start->format('D')] ?? '';
    $day = $cfg['days'][$dayKey] ?? null;
    if ($day === null) throw new RuntimeException('El local no recibe reservas el '.strtolower(RESERVATION_WEEKDAYS[$dayKey] ?? 'día').'.');
    $startMin = ((int)$start->format('H')) * 60 + (int)$start->format('i');
    if ($startMin < reservationTimeToMinutes($day['open']) || $startMin + $duration > reservationTimeToMinutes($day['close'])) {
        throw new RuntimeException('La hora solicitada está fuera del horario de reservas ('.$day['open'].' a '.$day['close'].' para la duración de la reserva).');
    }
    if ($start < $now->modify('+'.$cfg['lead_minutes'].' minutes')) {
        throw new RuntimeException('Las reservas necesitan al menos '.$cfg['lead_minutes'].' minutos de antelación.');
    }
}

function saveRestaurantSettings(array $data, string $actor): void {
    $pdo = getDbConnection();
    if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');
    $name = trim((string)($data['restaurant_name'] ?? ''));
    $locality = trim((string)($data['locality'] ?? ''));
    $phone = trim((string)($data['phone'] ?? ''));
    $whatsappRaw = trim((string)($data['whatsapp_number'] ?? ''));
    if ($whatsappRaw !== '' && !preg_match('/^\+?[0-9(). -]+$/', $whatsappRaw)) throw new RuntimeException('El número de WhatsApp solo debe contener dígitos y símbolos telefónicos.');
    $whatsapp = preg_replace('/\D+/', '', $whatsappRaw);
    $email = strtolower(trim((string)($data['public_email'] ?? '')));
    $instagram = trim((string)($data['instagram_url'] ?? ''));
    $map = trim((string)($data['map_url'] ?? ''));
    if ($name === '' || mb_strlen($name) > 150 || $locality === '' || mb_strlen($locality) > 80) throw new RuntimeException('Completa el nombre del restaurante y la ciudad.');
    if (mb_strlen($phone) > 50 || ($phone !== '' && !isValidPhoneNumber($phone)) || strlen($whatsapp) > 15 || strlen($whatsapp) < 8) throw new RuntimeException('Ingresa teléfonos válidos; WhatsApp debe incluir el código de país.');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('El correo público no es válido.');
    foreach (['Instagram' => $instagram, 'mapa' => $map] as $label => $url) {
        if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || strtolower((string)parse_url($url, PHP_URL_SCHEME)) !== 'https')) throw new RuntimeException('El enlace de '.$label.' debe comenzar con https://.');
    }
    $hours = trim((string)($data['opening_hours'] ?? ''));
    $policy = trim((string)($data['reservation_policy'] ?? ''));
    $deliveryNote = trim((string)($data['delivery_note'] ?? ''));
    $webOrdersEnabled = isset($data['web_orders_enabled']) ? ((int)$data['web_orders_enabled'] ? 1 : 0) : 0;
    $webReservationsEnabled = isset($data['web_reservations_enabled']) ? ((int)$data['web_reservations_enabled'] ? 1 : 0) : 0;
    if (mb_strlen($hours) > 2000 || mb_strlen($policy) > 2000 || mb_strlen($deliveryNote) > 1500) throw new RuntimeException('Uno de los textos supera el largo permitido.');
    $schedule = buildReservationSchedule($data);
    $scheduleJson = $schedule === null ? null : json_encode($schedule, JSON_UNESCAPED_UNICODE);
    $stmt = $pdo->prepare('UPDATE restaurant_settings SET restaurant_name=?, street_address=?, locality=?, region=?, phone=?, whatsapp_number=?, public_email=?, instagram_url=?, map_url=?, opening_hours=?, reservation_policy=?, delivery_note=?, web_orders_enabled=?, web_reservations_enabled=?, updated_by=? WHERE id=1');
    $stmt->execute([
        $name, trim((string)($data['street_address'] ?? '')) ?: null, $locality,
        trim((string)($data['region'] ?? '')) ?: null, $phone ?: null, $whatsapp ?: null,
        $email ?: null, $instagram ?: null, $map ?: null, $hours ?: null,
        $policy ?: null, $deliveryNote ?: null, $webOrdersEnabled, $webReservationsEnabled, $actor
    ]);
    $pdo->prepare('UPDATE restaurant_settings SET reservation_schedule = ? WHERE id = 1')->execute([$scheduleJson]);
}

function toggleWebService(string $service, bool $enabled, string $actor): void {
    $pdo = getDbConnection();
    if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');
    $columnMap = [
        'orders' => 'web_orders_enabled',
        'reservations' => 'web_reservations_enabled',
    ];
    if (!isset($columnMap[$service])) throw new RuntimeException('Servicio no válido.');
    $column = $columnMap[$service];
    $stmt = $pdo->prepare("UPDATE restaurant_settings SET {$column}=?, updated_by=? WHERE id=1");
    $stmt->execute([$enabled ? 1 : 0, $actor]);
}
