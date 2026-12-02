<?php

/**
 * Devuelve la cuenta del personal si la sesión sigue vigente.
 * Revalida en cada petición: si la cuenta fue dada de baja o ya no existe,
 * se cierra la sesión y se devuelve null.
 */
function currentAdminRow(): ?array {
    if (empty($_SESSION['admin'])) return null;
    $pdo = getDbConnection();
    if (!$pdo) {
        unset($_SESSION['admin'], $_SESSION['admin_id'], $_SESSION['admin_role'], $_SESSION['admin_credential'], $_SESSION['admin_csrf']);
        return null;
    }
    $st = $pdo->prepare('SELECT id, user, role, is_active, password_hash FROM admins WHERE id = ? LIMIT 1');
    $st->execute([(int)($_SESSION['admin_id'] ?? 0)]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row || (int)$row['is_active'] !== 1 ||
        !hash_equals(adminCredentialFingerprint($row['password_hash']), (string)($_SESSION['admin_credential'] ?? ''))) {
        unset($_SESSION['admin'], $_SESSION['admin_id'], $_SESSION['admin_role'], $_SESSION['admin_credential'], $_SESSION['admin_csrf']);
        return null;
    }
    $_SESSION['admin'] = (string)$row['user'];
    $_SESSION['admin_role'] = (string)$row['role'];
    unset($row['password_hash']);
    return $row;
}

function adminCredentialFingerprint(string $passwordHash): string {
    return hash('sha256', $passwordHash);
}

/**
 * Matriz de permisos por rol. PROPUESTA pendiente de confirmar por el titular
 * (ver PERMISOS-PENDIENTES en DOCUMENTACION.md). Admin conserva todo.
 */
function adminPermissions(): array {
    return [
        'reservas'   => ['admin', 'recepcion'],
        'pedidos'    => ['admin', 'cocina', 'caja'],
        'carta'      => ['admin', 'cocina'],
        'mesas'      => ['admin', 'recepcion'],
        'pagos'      => ['admin', 'caja'],
        'personal'   => ['admin'],
        'config'     => ['admin'],
    ];
}

function adminCan(string $permission, ?string $role = null): bool {
    $role = $role ?? (string)($_SESSION['admin_role'] ?? '');
    $map = adminPermissions();
    return isset($map[$permission]) && in_array($role, $map[$permission], true);
}
function changeAdminPassword(string $username, string $currentPassword, string $newPassword, string $confirmation): void {
    $pdo = getDbConnection();
    if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');
    if (strlen($newPassword) < 12 || strlen($newPassword) > 72 || $newPassword !== $confirmation || $newPassword === $currentPassword) throw new RuntimeException('La nueva contraseña debe tener entre 12 y 72 bytes, ser diferente y coincidir con su confirmación.');
    $stmt = $pdo->prepare('SELECT password_hash FROM admins WHERE user=? LIMIT 1');
    $stmt->execute([$username]);
    $hash = $stmt->fetchColumn();
    if (!$hash || !password_verify($currentPassword, (string)$hash)) throw new RuntimeException('La contraseña actual no es correcta.');
    $replacement = password_hash($newPassword, PASSWORD_DEFAULT);
    $update = $pdo->prepare('UPDATE admins SET password_hash=? WHERE user=? AND password_hash=? AND is_active=1');
    $update->execute([$replacement, $username, $hash]);
    if ($update->rowCount() !== 1) throw new RuntimeException('La cuenta cambió. Vuelve a iniciar sesión.');
    session_regenerate_id(true);
    $_SESSION['admin_credential'] = adminCredentialFingerprint($replacement);
}
