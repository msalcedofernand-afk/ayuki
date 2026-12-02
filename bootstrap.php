<?php

define('AYUKI_ROOT', __DIR__);
define('AYUKI_PUBLIC_DIR', AYUKI_ROOT . '/public');

require_once AYUKI_ROOT . '/config/app.php';
require_once AYUKI_ROOT . '/src/Session.php';
require_once AYUKI_ROOT . '/src/Database.php';
require_once AYUKI_ROOT . '/src/AdminAccounts.php';
require_once AYUKI_ROOT . '/src/Validation.php';
require_once AYUKI_ROOT . '/src/RestaurantSettings.php';
require_once AYUKI_ROOT . '/src/Notifications.php';
require_once AYUKI_ROOT . '/src/Idempotency.php';
require_once AYUKI_ROOT . '/src/Orders.php';
require_once AYUKI_ROOT . '/src/PromotionSettings.php';
require_once AYUKI_ROOT . '/src/Catalog.php';
require_once AYUKI_ROOT . '/src/Reservations.php';
