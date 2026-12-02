<?php

date_default_timezone_set('America/Lima');

// Configuración de Base de Datos MySQL
// Bloque: constantes globales de la app (datos de empresa, BD, etc.)
define('DB_HOST', getenv('AYUKI_DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('AYUKI_DB_NAME') ?: 'ayuki_desarrollo');
define('DB_USER', getenv('AYUKI_DB_USER') ?: 'root');
define('DB_PASS', getenv('AYUKI_DB_PASS') === false ? '' : getenv('AYUKI_DB_PASS'));
define('DB_PORT', getenv('AYUKI_DB_PORT') ?: '3306');

// Información oficial del restaurante en Perú
// Bloque: datos generales del restaurante (nombre, dirección, contacto)
define('REST_NAME', 'Ayuki Japanese Fusion Food');
define('REST_ADDRESS', 'Chiclayo, Lambayeque, Perú');
define('REST_PHONE', '+51 981 229 538');
define('REST_LANDLINE', '');
define('REST_EMAIL', '');
define('REST_CURRENCY', 'S/');
