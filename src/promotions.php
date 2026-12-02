<?php
function activePromotion() {
    $db = getDbConnection();
    return $db ? $db->query("SELECT * FROM promotions WHERE code='BIENVENIDA' AND active=1")->fetch() : false;
}
function addReservation($res) {
    if (empty($_POST['join_promo'])) return saveReservationBase($res);
    if (!hash_equals($_SESSION['booking_csrf'] ?? '', $_POST['booking_csrf'] ?? '')) throw new RuntimeException('Actualiza la página e inténtalo nuevamente.');
    $promo = activePromotion();
    $email = strtolower(trim($res['email']));
    if (!$promo || !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('La promoción requiere un correo válido.');
    $tz = new DateTimeZone('America/Lima');
    $day = DateTimeImmutable::createFromFormat('!Y-m-d', $res['date'], $tz);
    $minimum = (new DateTimeImmutable('today', $tz))->modify('+'.(int)$promo['advance_days'].' days');
    if (!$day || $day->format('Y-m-d') !== $res['date'] || $day < $minimum) throw new RuntimeException('La promoción requiere reservar con '.$promo['advance_days'].' días de anticipación.');
    $db = getDbConnection();
    $db->beginTransaction();
    try {
        $stmt=$db->prepare('INSERT INTO promotion_registrations(email,name) VALUES (?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
        $stmt->execute([$email,$res['name']]);
        $registration=(int)$db->lastInsertId();
        $check=$db->prepare('SELECT 1 FROM reservation_promotions WHERE promotion_id=? AND registration_id=?');
        $check->execute([$promo['id'],$registration]);
        if ($check->fetchColumn()) throw new RuntimeException('Este correo ya utilizó la promoción. Puedes reservar sin marcar la promoción.');
        $res['notes'] .= ' | Promoción BIENVENIDA: '.$promo['percent'].'% sobre platos, excluye bebidas; no acumulable.';
        saveReservationBase($res);
        $stmt=$db->prepare('INSERT INTO reservation_promotions(reservation_id,promotion_id,registration_id,percent,advance_days) VALUES (?,?,?,?,?)');
        $stmt->execute([$res['id'],$promo['id'],$registration,$promo['percent'],$promo['advance_days']]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    return true;
}
