<?php

// Obtiene las reservas activas de la base de datos principal.
function getReservations(bool $sampleOnly = false) {
    $pdo = getDbConnection();
    if ($pdo) {
        $stmt = $pdo->prepare('SELECT * FROM reservations WHERE record_origin = ? ORDER BY date DESC, time DESC');
        $stmt->execute([$sampleOnly ? 'sample' : 'live']);
        return $stmt->fetchAll();
    }

    return [];
}

function getDiningAreas(bool $sampleOnly = false) {
    $pdo = getDbConnection();
    if (!$pdo) return [];
    $origin = $sampleOnly ? 'sample' : 'live';
    $stmt = $pdo->prepare("SELECT a.id, a.name, COALESCE(SUM(CASE WHEN t.status <> 'out_of_service' THEN t.seats ELSE 0 END),0) AS capacity
                           FROM dining_areas a LEFT JOIN tables t ON t.area_id=a.id AND t.record_origin=?
                           WHERE a.is_active=1 AND a.record_origin=? GROUP BY a.id,a.name ORDER BY a.name");
    $stmt->execute([$origin, $origin]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getManagedDiningAreas(): array {
    $pdo = getDbConnection();
    if (!$pdo) return [];
    return $pdo->query("SELECT a.id,a.name,a.is_active,COALESCE(SUM(CASE WHEN t.status <> 'out_of_service' THEN t.seats ELSE 0 END),0) AS capacity
                        FROM dining_areas a LEFT JOIN tables t ON t.area_id=a.id AND t.record_origin='live'
                        WHERE a.record_origin='live' GROUP BY a.id,a.name,a.is_active ORDER BY a.name")->fetchAll(PDO::FETCH_ASSOC);
}

function saveDiningArea(array $data): void {
    $pdo = getDbConnection();
    if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');
    $id = (int)($data['id'] ?? 0);
    $name = trim((string)($data['name'] ?? ''));
    $active = isset($data['is_active']) ? 1 : 0;
    if (mb_strlen($name) < 2 || mb_strlen($name) > 80) throw new RuntimeException('El nombre del área debe tener entre 2 y 80 caracteres.');
    $pdo->beginTransaction();
    try {
        if ($id < 1) {
            $stmt = $pdo->prepare("INSERT INTO dining_areas (name, record_origin) VALUES (?, 'live')");
            $stmt->execute([$name]);
            $pdo->commit();
            return;
        }
        $current = $pdo->prepare("SELECT id FROM dining_areas WHERE id=? AND record_origin='live' FOR UPDATE");
        $current->execute([$id]);
        if (!$current->fetchColumn()) throw new RuntimeException('El área no existe.');
        if (!$active) {
            $future = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE area_id=? AND record_origin='live' AND status IN ('pending','confirmed','seated') AND date>=CURRENT_DATE");
            $future->execute([$id]);
            if ((int)$future->fetchColumn() > 0) throw new RuntimeException('No puedes ocultar un área con reservas pendientes o próximas.');
        }
        $stmt = $pdo->prepare("UPDATE dining_areas SET name=?, is_active=? WHERE id=? AND record_origin='live'");
        $stmt->execute([$name, $active, $id]);
        $pdo->prepare("UPDATE tables SET zone=? WHERE area_id=? AND record_origin='live'")->execute([$name, $id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function getDiningTables(bool $sampleOnly = false) {
    $pdo = getDbConnection();
    if (!$pdo) return [];
    $stmt = $pdo->prepare("SELECT t.*, a.name AS area_name FROM tables t
                         JOIN dining_areas a ON a.id = t.area_id
                         WHERE t.record_origin = ? AND a.record_origin = ?
                         ORDER BY a.name, t.table_number");
    $origin = $sampleOnly ? 'sample' : 'live';
    $stmt->execute([$origin, $origin]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function updateDiningTable(array $data): void {
    $pdo = getDbConnection();
    if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');
    $id = (int)($data['id'] ?? 0);
    $areaId = requireIntegerInput($data['area_id'] ?? '', 'El área', 1, PHP_INT_MAX);
    $number = requireIntegerInput($data['table_number'] ?? '', 'El número de mesa', 1, 9999);
    $seats = requireIntegerInput($data['seats'] ?? '', 'La capacidad de asientos', 1, 30);
    if ($id < 1 || $areaId < 1 || $number < 1 || $seats < 1 || $seats > 30) throw new RuntimeException('Revisa área, número y capacidad de la mesa.');
    $hasAssignments = $pdo->prepare('SELECT COUNT(*) FROM reservation_table_assignments WHERE table_id=?');
    $hasAssignments->execute([$id]);
    if ((int)$hasAssignments->fetchColumn() > 0) throw new RuntimeException('No se puede modificar una mesa que ya tiene reservas asociadas; márcala fuera de servicio y crea otra.');
    $stmt = $pdo->prepare("UPDATE tables t JOIN dining_areas a ON a.id=? AND a.record_origin='live' AND a.is_active=1 SET t.area_id=a.id,t.zone=a.name,t.table_number=?,t.seats=? WHERE t.id=? AND t.record_origin='live'");
    $stmt->execute([$areaId, $number, $seats, $id]);
    if (!$stmt->rowCount()) {
        $exists = $pdo->prepare("SELECT 1 FROM tables t JOIN dining_areas a ON a.id=t.area_id WHERE t.id=? AND t.area_id=? AND t.table_number=? AND t.seats=? AND t.record_origin='live' AND a.record_origin='live' AND a.is_active=1");
        $exists->execute([$id, $areaId, $number, $seats]);
        if (!$exists->fetchColumn()) throw new RuntimeException('No se pudo actualizar; revisa el área y que el número de mesa no esté repetido.');
    }
}

function getReservationTableAssignments(bool $sampleOnly = false) {
    $pdo = getDbConnection();
    if (!$pdo) return [];
    $origin = $sampleOnly ? 'sample' : 'live';
    $stmt = $pdo->prepare('SELECT a.reservation_id,t.table_number FROM reservation_table_assignments a JOIN tables t ON t.id=a.table_id WHERE t.record_origin=? ORDER BY t.table_number');
    $stmt->execute([$origin]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $map = [];
    foreach ($rows as $row) $map[$row['reservation_id']][] = (int)$row['table_number'];
    return $map;
}

function changeReservationStatus($id, $nextStatus, $actor) {
    $transitions = ['pending' => ['confirmed', 'cancelled'], 'confirmed' => ['seated', 'cancelled'], 'seated' => ['completed']];
    $pdo = getDbConnection();
    if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare("SELECT status FROM reservations WHERE id = ? AND record_origin = 'live' FOR UPDATE");
        $q->execute([$id]);
        $current = $q->fetchColumn();
        if (!$current || !in_array($nextStatus, $transitions[$current] ?? [], true)) throw new RuntimeException('Cambio de estado no permitido.');
        if ($nextStatus === 'seated') {
            $capacity = $pdo->prepare('SELECT r.guests, COALESCE(SUM(t.seats),0) AS seats FROM reservations r LEFT JOIN reservation_table_assignments a ON a.reservation_id = r.id LEFT JOIN tables t ON t.id = a.table_id AND t.record_origin = "live" WHERE r.id = ? GROUP BY r.id, r.guests');
            $capacity->execute([$id]);
            $seatCheck = $capacity->fetch(PDO::FETCH_ASSOC);
            if (!$seatCheck || (int)$seatCheck['seats'] < (int)$seatCheck['guests']) throw new RuntimeException('Asigna suficientes asientos antes de marcar la reserva en sala.');
        }
        $pdo->prepare('UPDATE reservations SET status = ? WHERE id = ?')->execute([$nextStatus, $id]);
        $pdo->prepare('INSERT INTO reservation_status_events (reservation_id, from_status, to_status, changed_by) VALUES (?, ?, ?, ?)')->execute([$id, $current, $nextStatus, $actor]);
        if ($nextStatus === 'seated') $pdo->prepare('UPDATE tables t JOIN reservation_table_assignments a ON a.table_id=t.id SET t.status="occupied" WHERE a.reservation_id=?')->execute([$id]);
        if ($nextStatus === 'completed') $pdo->prepare('UPDATE tables t JOIN reservation_table_assignments a ON a.table_id=t.id SET t.status="free" WHERE a.reservation_id=? AND t.status="occupied"')->execute([$id]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function assignTableToReservation($reservationId, $tableId, $actor) {
    $pdo = getDbConnection();
    if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');
    $pdo->beginTransaction();
    try {
        $rq = $pdo->prepare("SELECT area_id,date,time,duration_minutes,guests,status FROM reservations WHERE id=? AND record_origin='live' FOR UPDATE");
        $rq->execute([$reservationId]);
        $reservation = $rq->fetch(PDO::FETCH_ASSOC);
        $tq = $pdo->prepare("SELECT t.id,t.seats,t.area_id FROM tables t JOIN dining_areas a ON a.id=t.area_id WHERE t.id=? AND t.record_origin='live' AND a.record_origin='live' AND t.status<>'out_of_service' FOR UPDATE");
        $tq->execute([(int)$tableId]);
        $table = $tq->fetch(PDO::FETCH_ASSOC);
        if (!$reservation || !$table || !in_array($reservation['status'], ['pending','confirmed'], true)) throw new RuntimeException('La reserva o la mesa no está disponible para asignar.');
        if ((int)$reservation['area_id'] !== (int)$table['area_id']) throw new RuntimeException('La mesa debe pertenecer al área seleccionada.');
        $assigned = $pdo->prepare('SELECT COALESCE(SUM(t.seats),0) FROM reservation_table_assignments a JOIN tables t ON t.id=a.table_id WHERE a.reservation_id=? AND t.record_origin="live"');
        $assigned->execute([$reservationId]);
        if ((int)$assigned->fetchColumn() >= (int)$reservation['guests']) throw new RuntimeException('La reserva ya tiene suficientes asientos asignados.');
        $start = new DateTimeImmutable($reservation['date'].' '.$reservation['time'], new DateTimeZone('America/Lima'));
        $end = $start->modify('+'.(int)$reservation['duration_minutes'].' minutes');
        $conflicts = $pdo->prepare("SELECT r.date,r.time,r.duration_minutes FROM reservation_table_assignments a JOIN reservations r ON r.id=a.reservation_id WHERE a.table_id=? AND r.id<>? AND r.record_origin='live' AND r.status IN ('pending','confirmed','seated')");
        $conflicts->execute([(int)$tableId, $reservationId]);
        foreach ($conflicts->fetchAll(PDO::FETCH_ASSOC) as $other) {
            $otherStart = new DateTimeImmutable($other['date'].' '.$other['time'], new DateTimeZone('America/Lima'));
            if ($start < $otherStart->modify('+'.(int)$other['duration_minutes'].' minutes') && $end > $otherStart) throw new RuntimeException('La mesa ya está asignada en ese horario.');
        }
        $pdo->prepare('INSERT IGNORE INTO reservation_table_assignments (reservation_id,table_id,assigned_by) VALUES (?,?,?)')->execute([$reservationId,(int)$tableId,$actor]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
// Inserta una nueva reserva en la BD o la agrega al JSON
function saveReservationBase($res) {
    $pdo = getDbConnection();
    if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');
    $restaurantSettings = getRestaurantSettings();
    if (($res['source'] ?? 'web') === 'web' && empty($restaurantSettings['web_reservations_enabled'])) {
        throw new RuntimeException('Las reservas por web están temporalmente desactivadas. Consulta disponibilidad por WhatsApp.');
    }
    $reservationSchedule = reservationScheduleConfig($restaurantSettings);
    if ($reservationSchedule === null) throw new RuntimeException('Las reservas web no están disponibles: el local aún no ha configurado sus días y horas de reserva. Escríbenos por WhatsApp.');
    if ($pdo) {
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) $pdo->beginTransaction();
        try {
            $requestedGuests = requireIntegerInput($res['guests'] ?? '', 'La cantidad de personas', 1, 30);
            $reservationDate = trim((string)($res['date'] ?? ''));
            $reservationTime = trim((string)($res['time'] ?? ''));
            $areaId = (int)($res['area_id'] ?? 0);
            $areaNameInput = trim((string)($res['zone'] ?? ''));
            if (!$reservationDate || !$reservationTime) throw new RuntimeException('Completa fecha, hora y cantidad de personas.');
            $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $reservationDate.' '.substr($reservationTime, 0, 5), new DateTimeZone('America/Lima'));
            $dateErrors = DateTimeImmutable::getLastErrors();
            if (!$start || ($dateErrors && ($dateErrors['warning_count'] || $dateErrors['error_count'])) || $start->format('Y-m-d H:i') !== $reservationDate.' '.substr($reservationTime, 0, 5) || $start <= new DateTimeImmutable('now', new DateTimeZone('America/Lima'))) throw new RuntimeException('La fecha y hora deben ser válidas y futuras.');
            $duration = max(30, min(360, (int)($res['duration_minutes'] ?? 120)));
            assertReservationSlot($reservationSchedule, $start, $duration, new DateTimeImmutable('now', new DateTimeZone('America/Lima')));
            $areaQuery = $pdo->prepare("SELECT id,name FROM dining_areas WHERE record_origin='live' AND is_active=1 AND ((? > 0 AND id=?) OR (? <> '' AND name=?)) LIMIT 1 FOR UPDATE");
            $areaQuery->execute([$areaId, $areaId, $areaNameInput, $areaNameInput]);
            $area = $areaQuery->fetch(PDO::FETCH_ASSOC);
            if (!$area) throw new RuntimeException('El área presencial no está habilitada.');
            $capacityQuery = $pdo->prepare("SELECT COALESCE(SUM(seats),0) FROM tables WHERE area_id=? AND record_origin='live' AND status<>'out_of_service'");
            $capacityQuery->execute([$area['id']]);
            $areaCapacity = (int)$capacityQuery->fetchColumn();
            if ($areaCapacity < $requestedGuests) throw new RuntimeException('El área no tiene capacidad registrada para ese grupo.');
            $bookings = $pdo->prepare("SELECT date,time,duration_minutes,guests FROM reservations WHERE area_id=? AND record_origin='live' AND status IN ('pending','confirmed','seated') FOR UPDATE");
            $bookings->execute([$area['id']]);
            $occupiedSeats = 0;
            $end = $start->modify('+'.$duration.' minutes');
            foreach ($bookings->fetchAll(PDO::FETCH_ASSOC) as $booking) {
                $bookingStart = new DateTimeImmutable($booking['date'].' '.$booking['time'], new DateTimeZone('America/Lima'));
                $bookingEnd = $bookingStart->modify('+'.(int)$booking['duration_minutes'].' minutes');
                if ($start < $bookingEnd && $end > $bookingStart) $occupiedSeats += (int)$booking['guests'];
            }
            if ($occupiedSeats + $requestedGuests > $areaCapacity) throw new RuntimeException('Ya no hay cupo suficiente en esa área para ese horario.');

            $customerName = trim((string)($res['name'] ?? ''));
            $phone = trim((string)($res['phone'] ?? ''));
            $email = strtolower(trim((string)($res['email'] ?? '')));
            if ($customerName === '' || mb_strlen($customerName) > 150 || !isValidPhoneNumber($phone) || mb_strlen($email) > 150 || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) || mb_strlen((string)($res['notes'] ?? '')) > 1000) throw new RuntimeException('Revisa nombre, teléfono, correo y notas de la reserva.');
            $customerId = null;
            if ($phone !== '' || $email !== '') {
                $findCustomer = $pdo->prepare('SELECT id FROM customers WHERE record_origin = "live" AND ((? <> "" AND phone = ?) OR (? <> "" AND email = ?)) ORDER BY (email = ?) DESC, id ASC LIMIT 1');
                $findCustomer->execute([$phone, $phone, $email, $email, $email]);
                $customerId = $findCustomer->fetchColumn();
                if (!$customerId) {
                    $createCustomer = $pdo->prepare('INSERT INTO customers (name, phone, email, record_origin) VALUES (?, ?, ?, "live")');
                    $createCustomer->execute([trim($res['name']), $phone ?: null, $email ?: null]);
                    $customerId = (int)$pdo->lastInsertId();
                }
            }

            $stmt = $pdo->prepare('INSERT INTO reservations (id, customer_id, area_id, customer_name, phone, email, guests, date, time, duration_minutes, zone, status, record_origin, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "live", ?)');
            $stmt->execute([
                $res['id'], $customerId, $area['id'], trim($res['name']), $phone,
                $email ?: null, $requestedGuests, $reservationDate, $start->format('H:i:s'),
                $duration, $area['name'], $res['status'] ?? 'pending', $res['notes'] ?? ''
            ]);

            // El precio del pedido se toma de la carta en el servidor y queda congelado en la reserva.
            if (!empty($res['items']) && is_array($res['items'])) {
                $findDishById = $pdo->prepare("SELECT id, name, price FROM dishes WHERE id=? AND record_origin='live' LIMIT 1");
                $findDishByName = $pdo->prepare("SELECT id, name, price FROM dishes WHERE name=? AND record_origin='live' ORDER BY id LIMIT 2");
                $insertItem = $pdo->prepare('INSERT INTO reservation_items (reservation_id, dish_id, item_name_snapshot, quantity, unit_price, price_source) VALUES (?, ?, ?, ?, ?, "captured")');
                foreach ($res['items'] as $item) {
                    $dishId = (int)($item['dish_id'] ?? $item['id'] ?? 0);
                    $dishName = trim((string)($item['nombre'] ?? $item['name'] ?? ''));
                    if ($dishId > 0) {
                        $findDishById->execute([$dishId]);
                        $dish = $findDishById->fetch(PDO::FETCH_ASSOC);
                    } else {
                        $findDishByName->execute([$dishName]);
                        $matches = $findDishByName->fetchAll(PDO::FETCH_ASSOC);
                        $dish = count($matches) === 1 ? $matches[0] : false;
                    }
                    $quantity = (int)($item['cant'] ?? $item['quantity'] ?? 1);
                    if ($dish && $quantity > 0 && $quantity <= 100) {
                        $insertItem->execute([$res['id'], $dish['id'], $dish['name'], $quantity, $dish['price']]);
                    }
                }
            }
            $event = $pdo->prepare("INSERT INTO reservation_status_events (reservation_id, from_status, to_status, changed_by, note) VALUES (?, NULL, 'pending', ?, 'Solicitud de reserva recibida')");
            $event->execute([$res['id'], $res['created_by'] ?? null]);
            if ($ownsTransaction) $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    throw new RuntimeException('No se pudo registrar la reserva en la base de datos.');
}
