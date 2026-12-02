<?php

function getPromotions(): array {
    $pdo = getDbConnection();
    return $pdo ? $pdo->query('SELECT * FROM promotions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) : [];
}

function savePromotion(array $data): void {
    $pdo = getDbConnection();
    if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');
    $id = (int)($data['id'] ?? 0);
    $code = strtoupper(trim((string)($data['code'] ?? '')));
    $percent = requireDecimalInput($data['percent'] ?? '', 'El descuento', 0.01, 100);
    $advanceDays = filter_var($data['advance_days'] ?? null, FILTER_VALIDATE_INT);
    $active = isset($data['active']) ? 1 : 0;
    if (!preg_match('/^[A-Z0-9_-]{3,40}$/', $code) || $advanceDays === false || $advanceDays < 0 || $advanceDays > 365) throw new RuntimeException('Revisa código, porcentaje y días de anticipación.');
    if ($id > 0) {
        $stmt = $pdo->prepare('UPDATE promotions SET code=?, percent=?, advance_days=?, active=? WHERE id=?');
        $stmt->execute([$code, $percent, $advanceDays, $active, $id]);
        if (!$stmt->rowCount()) {
            $check = $pdo->prepare('SELECT 1 FROM promotions WHERE id=?');
            $check->execute([$id]);
            if (!$check->fetchColumn()) throw new RuntimeException('La promoción no existe.');
        }
    } else {
        $stmt = $pdo->prepare('INSERT INTO promotions (code, percent, advance_days, active) VALUES (?, ?, ?, ?)');
        $stmt->execute([$code, $percent, $advanceDays, $active]);
    }
}
