<?php

/**
 * Idempotencia transaccional. DEBE llamarse dentro de una transacción abierta por el llamador:
 * la clave, la operación y el recibo se confirman juntos (o no se confirma nada).
 * Devuelve:
 *  ['state' => 'new']                          clave reclamada: continuar y llamar idempotencyStore()
 *  ['state' => 'replay', 'response' => array]  ya confirmada con el mismo contenido
 *  ['state' => 'conflict']                     misma clave con otros datos
 *  ['state' => 'processing']                   estado inesperado: no debería confirmarse nunca
 */
function idempotencyClaim(string $scope, string $key, string $payloadHash, ?string $legacyOrderHash = null, string $deliveryReference = ''): array {
    $pdo = getDbConnection();
    try {
        $pdo->prepare("INSERT INTO idempotency_keys (scope, request_key, payload_hash, state) VALUES (?, ?, ?, 'processing')")
            ->execute([$scope, $key, $payloadHash]);
        return ['state' => 'new'];
    } catch (PDOException $e) {
        if ((string)$e->getCode() !== '23000') throw $e;
    }
    // Lectura con bloqueo: si otra transacción aún no confirma, espera y lee la versión confirmada.
    $st = $pdo->prepare('SELECT payload_hash, state, resource_id, response_json FROM idempotency_keys WHERE scope = ? AND request_key = ? FOR UPDATE');
    $st->execute([$scope, $key]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['state' => 'processing'];
    // Compatibilidad con recibos previos: la referencia no formaba parte de su huella.
    // Solo se adopta la huella nueva si coinciden la anterior y la referencia guardada.
    if (!hash_equals((string)$row['payload_hash'], $payloadHash) && $scope === 'order' && $legacyOrderHash !== null
        && hash_equals((string)$row['payload_hash'], $legacyOrderHash) && $row['state'] === 'done') {
        $refQuery = $pdo->prepare('SELECT delivery_reference FROM orders WHERE id = ?');
        $refQuery->execute([$row['resource_id']]);
        $oldOrder = $refQuery->fetch(PDO::FETCH_ASSOC);
        if ($oldOrder && trim((string)$oldOrder['delivery_reference']) === $deliveryReference) {
            $pdo->prepare('UPDATE idempotency_keys SET payload_hash = ? WHERE scope = ? AND request_key = ?')->execute([$payloadHash, $scope, $key]);
            $row['payload_hash'] = $payloadHash;
        }
    }
    if (!hash_equals((string)$row['payload_hash'], $payloadHash)) return ['state' => 'conflict'];
    if ($row['state'] === 'done') {
        return ['state' => 'replay', 'response' => json_decode((string)$row['response_json'], true) ?: []];
    }
    return ['state' => 'processing'];
}

/** Guarda el recibo dentro de la misma transacción que la operación. */
function idempotencyStore(string $scope, string $key, string $resourceId, array $response): void {
    getDbConnection()->prepare("UPDATE idempotency_keys SET state = 'done', resource_id = ?, response_json = ? WHERE scope = ? AND request_key = ?")
        ->execute([$resourceId, json_encode($response, JSON_UNESCAPED_UNICODE), $scope, $key]);
}

/** Actualiza el recibo después del commit (p. ej. resultado del correo). La operación ya está guardada. */
function idempotencyUpdateResponse(string $scope, string $key, array $response): void {
    getDbConnection()->prepare('UPDATE idempotency_keys SET response_json = ? WHERE scope = ? AND request_key = ?')
        ->execute([json_encode($response, JSON_UNESCAPED_UNICODE), $scope, $key]);
}
