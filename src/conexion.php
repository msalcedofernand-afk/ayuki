<?php
/**
 * ============================================================================
 * conexion.php — CONEXIÓN PDO COMPARTIDA
 * Integrante 3 · Ítem 10.6 · Seguridad en aplicaciones web
 * ============================================================================
 *
 * PARA QUÉ SIRVE
 *   La guía pide `require 'conexion.php';` para obtener la variable $pdo.
 *   Este archivo reutiliza la conexión del proyecto Ayuki (bootstrap.php)
 *   sin duplicar credenciales ni abrir una segunda sesión.
 *
 * QUÉ APORTA A LA SEGURIDAD
 *   - PDO con ERRMODE_EXCEPTION: los errores SQL se detectan como excepciones
 *     y no se muestran al usuario (diapositiva 25: inyección SQL).
 *   - charset utf8mb4: evita problemas de codificación en correos y hashes.
 *   - bootstrap.php inicia la sesión con cookie HttpOnly, SameSite=Lax y
 *     use_strict_mode (diapositiva 24: gestión de sesiones).
 *
 * [EXPO-CON] "La conexión es PDO con excepciones y charset utf8mb4; así un
 *             error SQL se detecta y no se muestra al usuario."
 * ============================================================================
 */

// bootstrap.php define las constantes de MySQL, la función getDbConnection()
// y el bloque de endurecimiento de sesión. Se usa require_once para no
// volver a ejecutarlo si otro archivo ya lo incluyó.
require_once __DIR__ . '/../bootstrap.php';

// getDbConnection() devuelve una instancia PDO reutilizable (static).
// Si MySQL no está disponible, devuelve null y lo comprobamos abajo.
/** @var PDO $pdo Conexión reutilizable para registro y login. */
$pdo = getDbConnection();

// Error controlado: no exponemos credenciales ni detalles internos de MySQL.
if (!$pdo) {
    http_response_code(500);
    exit('No se pudo conectar con la base de datos.');
}
