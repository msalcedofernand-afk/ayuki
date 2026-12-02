<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../src/Database.php';

$username = $argv[1] ?? '';
if (count($argv) !== 2 || !preg_match('/\A[a-zA-Z0-9_.-]{3,50}\z/', $username)) {
    fwrite(STDERR, "Uso: php scripts/restablecer-admin.php usuario\n");
    exit(1);
}

try {
    $pdo = getDbConnection();
    if (!$pdo) throw new RuntimeException('No se pudo conectar con la base de datos.');

    $password = bin2hex(random_bytes(16));
    $update = $pdo->prepare('UPDATE admins SET password_hash = ? WHERE user = ? AND is_active = 1');
    $update->execute([password_hash($password, PASSWORD_DEFAULT), $username]);
    if ($update->rowCount() !== 1) throw new RuntimeException('No se encontró una cuenta activa con ese usuario.');

    echo "Contraseña generada: $password\n";
    echo "Las sesiones anteriores se invalidarán en la siguiente petición.\n";
} catch (PDOException $error) {
    fwrite(STDERR, "No se pudo actualizar la cuenta. Verifica la instalación y los permisos de la base de datos.\n");
    exit(1);
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
