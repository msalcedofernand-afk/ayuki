<?php

/**
 * Registra un cobro completo (importe = total del pedido). Pago parcial, reembolsos y
 * arqueo de caja NO están implementados: requieren decisión de caja (ver DOCUMENTACION.md).
 */
function recordOrderPayment(string $orderId, string $method): array {
    if ($orderId === '') throw new RuntimeException('Falta el número de pedido.');
    if (!in_array($method, ['yape', 'plin', 'card', 'cash'], true)) throw new RuntimeException('Método de pago no válido.');
    $pdo = getDbConnection();
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare("SELECT total_amount, payment_status, status FROM orders WHERE id = ? AND record_origin = 'live' FOR UPDATE");
        $q->execute([$orderId]);
        $o = $q->fetch(PDO::FETCH_ASSOC);
        if (!$o) throw new RuntimeException('Pedido no encontrado.');
        if (in_array($o['status'], ['cancelled', 'rejected'], true)) throw new RuntimeException('No se puede cobrar un pedido cancelado o rechazado.');
        if ($o['payment_status'] === 'paid') throw new RuntimeException('El pedido ya figura como pagado.');
        $amount = (float)$o['total_amount'];
        $pdo->prepare("INSERT INTO payments (order_id, amount, method, status) VALUES (?, ?, ?, 'paid')")->execute([$orderId, $amount, $method]);
        $pdo->prepare("UPDATE orders SET payment_status = 'paid' WHERE id = ?")->execute([$orderId]);
        $pdo->commit();
        return ['order_id' => $orderId, 'amount' => $amount, 'method' => $method, 'payment_status' => 'paid'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
function getDeliveryZones(): array {
    $pdo = getDbConnection();
    return $pdo ? $pdo->query('SELECT * FROM delivery_zones ORDER BY name')->fetchAll(PDO::FETCH_ASSOC) : [];
}

function saveDeliveryZone(array $data): void {
    $pdo = getDbConnection();
    if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');
    $id = (int)($data['id'] ?? 0);
    $name = trim((string)($data['name'] ?? ''));
    $fee = requireDecimalInput($data['delivery_fee'] ?? '', 'La tarifa', 0, 100000);
    $minimum = requireDecimalInput($data['minimum_order'] ?? '', 'El mínimo de compra', 0, 100000);
    $minutes = trim((string)($data['estimated_minutes'] ?? ''));
    $active = isset($data['is_active']) ? 1 : 0;
    if ($name === '' || mb_strlen($name) > 100 || ($minutes !== '' && (!ctype_digit($minutes) || (int)$minutes < 1 || (int)$minutes > 600))) throw new RuntimeException('Revisa nombre de zona, tarifa, mínimo y tiempo estimado.');
    if ($id > 0) {
        $stmt = $pdo->prepare('UPDATE delivery_zones SET name=?, delivery_fee=?, minimum_order=?, estimated_minutes=?, is_active=? WHERE id=?');
        $stmt->execute([$name, $fee, $minimum, $minutes !== '' ? (int)$minutes : null, $active, $id]);
        if (!$stmt->rowCount()) {
            $check = $pdo->prepare('SELECT 1 FROM delivery_zones WHERE id=?');
            $check->execute([$id]);
            if (!$check->fetchColumn()) throw new RuntimeException('La zona no existe.');
        }
    } else {
        $stmt = $pdo->prepare('INSERT INTO delivery_zones (name, delivery_fee, minimum_order, estimated_minutes, is_active) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$name, $fee, $minimum, $minutes !== '' ? (int)$minutes : null, $active]);
    }
}
function getOrders(bool $sampleOnly = false) {
    $pdo = getDbConnection();
    if (!$pdo) return [];
    $stmt = $pdo->prepare("SELECT o.*, COALESCE(z.name, o.delivery_zone_snapshot) AS delivery_zone,
                                (SELECT GROUP_CONCAT(CONCAT(oi.item_name_snapshot, ' × ', oi.quantity) ORDER BY oi.id SEPARATOR ', ')
                                 FROM order_items oi WHERE oi.order_id = o.id) AS item_summary
                         FROM orders o
                         LEFT JOIN delivery_zones z ON z.id = o.delivery_zone_id
                         WHERE o.record_origin = ?
                         ORDER BY o.requested_for DESC, o.created_at DESC");
    $stmt->execute([$sampleOnly ? 'sample' : 'live']);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function changeOrderStatus($id, $nextStatus, $actor) {
    $transitions = [
        'received' => ['confirmed', 'rejected', 'cancelled'],
        'confirmed' => ['preparing', 'cancelled'],
        'preparing' => ['ready', 'cancelled'],
        'ready' => ['out_for_delivery', 'cancelled'],
        'out_for_delivery' => ['delivered'],
    ];
    $pdo = getDbConnection();
    if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare("SELECT status FROM orders WHERE id = ? AND record_origin = 'live' FOR UPDATE");
        $q->execute([$id]);
        $current = $q->fetchColumn();
        if (!$current || !in_array($nextStatus, $transitions[$current] ?? [], true)) throw new RuntimeException('Cambio de estado no permitido.');
        $update = $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?');
        $update->execute([$nextStatus, $id]);
        $event = $pdo->prepare('INSERT INTO order_status_events (order_id, from_status, to_status, changed_by) VALUES (?, ?, ?, ?)');
        $event->execute([$id, $current, $nextStatus, $actor]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function saveOrderBase(array $order) {
    $pdo = getDbConnection();
    if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');
    $settings = getRestaurantSettings();
    if (($order['source'] ?? 'web') === 'web' && empty($settings['web_orders_enabled'])) {
        throw new RuntimeException('Los pedidos en línea están temporalmente desactivados. Escríbenos por WhatsApp para atender tu pedido.');
    }
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $name = trim((string)($order['name'] ?? ''));
        $phone = trim((string)($order['phone'] ?? ''));
        $email = strtolower(trim((string)($order['email'] ?? '')));
        $address = trim((string)($order['delivery_address'] ?? ''));
        $zoneId = requireIntegerInput($order['delivery_zone_id'] ?? '', 'La zona de entrega', 1, PHP_INT_MAX);
        if ($name === '' || mb_strlen($name) > 150 || mb_strlen($phone) > 50 || !isValidPhoneNumber($phone) || mb_strlen($address) > 255 || mb_strlen($email) > 150 || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) || mb_strlen((string)($order['delivery_reference'] ?? '')) > 255 || mb_strlen((string)($order['notes'] ?? '')) > 1000) throw new RuntimeException('Revisa nombre, teléfono, correo, dirección y notas.');
        if (is_array($order['items'] ?? null) && count($order['items']) > 100) throw new RuntimeException('El pedido contiene demasiados productos.');
        if ($name === '' || $phone === '' || $address === '' || $zoneId < 1 || empty($order['items']) || !is_array($order['items'])) {
            throw new RuntimeException('Completa contacto, dirección, zona y productos.');
        }

        $zoneQuery = $pdo->prepare('SELECT id, name, delivery_fee, minimum_order FROM delivery_zones WHERE id = ? AND is_active = 1 FOR UPDATE');
        $zoneQuery->execute([$zoneId]);
        $zone = $zoneQuery->fetch(PDO::FETCH_ASSOC);
        if (!$zone) throw new RuntimeException('La zona de entrega no está habilitada.');

        $customerQuery = $pdo->prepare('SELECT id FROM customers WHERE record_origin = "live" AND ((? <> "" AND email = ?) OR phone = ?) ORDER BY (email = ?) DESC, id ASC LIMIT 1');
        $customerQuery->execute([$email, $email, $phone, $email]);
        $customerId = $customerQuery->fetchColumn();
        if (!$customerId) {
            $customerInsert = $pdo->prepare('INSERT INTO customers (name, phone, email, record_origin) VALUES (?, ?, ?, "live")');
            $customerInsert->execute([$name, $phone, $email ?: null]);
            $customerId = (int)$pdo->lastInsertId();
        }

        $findDish = $pdo->prepare("SELECT id, name, price FROM dishes WHERE id = ? AND is_available = 1 AND record_origin = 'live' LIMIT 1");
        $normalizedItems = [];
        $subtotal = 0.0;
        foreach ($order['items'] as $item) {
            if (!is_array($item) || filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT) === false) throw new RuntimeException('Cantidad no válida.');
            $dishId = (int)($item['dish_id'] ?? 0);
            $quantity = (int)($item['quantity'] ?? 0);
            if ($dishId < 1 || $quantity < 1 || $quantity > 50) throw new RuntimeException('Producto o cantidad no válidos.');
            $findDish->execute([$dishId]);
            $dish = $findDish->fetch(PDO::FETCH_ASSOC);
            if (!$dish) throw new RuntimeException('Uno de los productos ya no está disponible.');
            $subtotal += (float)$dish['price'] * $quantity;
            $normalizedItems[] = [$dish, $quantity];
        }
        if ($subtotal < (float)$zone['minimum_order']) throw new RuntimeException('El pedido no alcanza el mínimo de la zona.');
        $fee = (float)$zone['delivery_fee'];
        $requestedFor = $order['requested_for'] ?? date('Y-m-d H:i:s');
        $discount = 0.0;
        $promotion = null;
        $registrationId = null;
        if (!empty($order['promotion_code'])) {
            $promotionQuery = $pdo->prepare('SELECT * FROM promotions WHERE code = ? AND active = 1 LIMIT 1');
            $promotionQuery->execute([strtoupper(trim((string)$order['promotion_code']))]);
            $promotion = $promotionQuery->fetch(PDO::FETCH_ASSOC);
            if (!$promotion || !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('La promoción requiere un correo válido y estar activa.');
            $deliveryDay = new DateTimeImmutable(substr((string)$requestedFor, 0, 10), new DateTimeZone('America/Lima'));
            $earliestDay = (new DateTimeImmutable('today', new DateTimeZone('America/Lima')))->modify('+'.(int)$promotion['advance_days'].' days');
            if ($deliveryDay < $earliestDay) throw new RuntimeException('La promoción requiere pedir con '.$promotion['advance_days'].' días de anticipación.');
            $registration = $pdo->prepare('INSERT INTO promotion_registrations (email, name, customer_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), name = VALUES(name), customer_id = VALUES(customer_id)');
            $registration->execute([$email, $name, $customerId]);
            $registrationId = (int)$pdo->lastInsertId();
            $used = $pdo->prepare('SELECT 1 FROM order_promotions WHERE promotion_id = ? AND registration_id = ? LIMIT 1');
            $used->execute([$promotion['id'], $registrationId]);
            if ($used->fetchColumn()) throw new RuntimeException('Este correo ya utilizó la promoción.');
            $discount = round($subtotal * ((float)$promotion['percent'] / 100), 2);
        }
        $total = round($subtotal + $fee - $discount, 2);
        $insertOrder = $pdo->prepare("INSERT INTO orders (id, customer_id, recipient_name, recipient_phone, delivery_zone_id, delivery_zone_snapshot, delivery_address, delivery_reference, requested_for, source, status, payment_status, subtotal, delivery_fee, discount_amount, total_amount, notes, record_origin) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'received', 'pending', ?, ?, ?, ?, ?, 'live')");
        $insertOrder->execute([
            $order['id'], $customerId, $name, $phone, $zone['id'], $zone['name'], $address,
            trim((string)($order['delivery_reference'] ?? '')) ?: null, $requestedFor,
            $order['source'] ?? 'whatsapp', $subtotal, $fee, $discount, $total,
            trim((string)($order['notes'] ?? '')) ?: null
        ]);
        $insertItem = $pdo->prepare('INSERT INTO order_items (order_id, dish_id, item_name_snapshot, quantity, unit_price) VALUES (?, ?, ?, ?, ?)');
        foreach ($normalizedItems as [$dish, $quantity]) {
            $insertItem->execute([$order['id'], $dish['id'], $dish['name'], $quantity, $dish['price']]);
        }
        if ($promotion && $registrationId) {
            $promoInsert = $pdo->prepare('INSERT INTO order_promotions (order_id, promotion_id, registration_id, promotion_code_snapshot, percent, eligible_subtotal, discount_amount) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $promoInsert->execute([$order['id'], $promotion['id'], $registrationId, $promotion['code'], $promotion['percent'], $subtotal, $discount]);
        }
        $event = $pdo->prepare("INSERT INTO order_status_events (order_id, from_status, to_status, changed_by, note) VALUES (?, NULL, 'received', ?, 'Pedido registrado')");
        $event->execute([$order['id'], $order['created_by'] ?? null]);
        if ($ownsTransaction) $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
