<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../bootstrap.php';

$user = $argv[1] ?? '';
if (!preg_match('/\A[a-zA-Z0-9_.-]{3,50}\z/', $user)) {
    fwrite(STDERR, "Uso: php scripts/crear-admin.php usuario\n");
    exit(1);
}

$pdo = getDbConnection();
if (!$pdo) {
    fwrite(STDERR, "No se pudo conectar con la base de datos.\n");
    exit(1);
}

$password = bin2hex(random_bytes(16));
try {
    $statement = $pdo->prepare("INSERT INTO admins (user, password_hash, role) VALUES (?, ?, 'admin')");
    $statement->execute([$user, password_hash($password, PASSWORD_DEFAULT)]);
} catch (PDOException $error) {
    $message = ($error->errorInfo[1] ?? null) === 1062
        ? 'Ese usuario ya existe.'
        : 'No se pudo crear el usuario. Verifica que la base de datos esté instalada.';
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

echo "Usuario: $user\nContraseña generada (guárdala ahora): $password\n";
