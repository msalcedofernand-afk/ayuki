<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/src/public-helpers.php';
if (empty($_SESSION['order_csrf'])) $_SESSION['order_csrf'] = bin2hex(random_bytes(32));
$dishes = array_values(array_filter(getDishes(), fn($d) => (int)$d['is_available'] === 1));
$zones = array_values(array_filter(getDeliveryZones(), fn($z) => (int)$z['is_active'] === 1));
$settings = getRestaurantSettings();
$whatsappDigits = preg_replace('/\D+/', '', (string)($settings['whatsapp_number'] ?? '51981229538')) ?: '51981229538';
$wa = 'https://wa.me/' . $whatsappDigits;
$instagramUrl = $settings['instagram_url'] ?: 'https://www.instagram.com/ayuki_cix/';
$restaurantName = $settings['restaurant_name'] ?: 'Ayuki Japanese Fusion Food';
$phoneDisplay = $settings['phone'] ?: '+' . $whatsappDigits;
$webOrdersEnabled = !empty($settings['web_orders_enabled']);
$webReservationsEnabled = !empty($settings['web_reservations_enabled']) && reservationScheduleConfig($settings) !== null;
$canOrderOnline = $webOrdersEnabled && $zones && $dishes;
$preselectDishId = isset($_GET['add']) ? (int)$_GET['add'] : 0;
$hoursText = trim((string)($settings['opening_hours'] ?? ''));
$timezone = ay_pub_timezone();
$prefillEmail = ay_pub_user_email();
function orderEscape($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Pedir delivery · <?= orderEscape($restaurantName) ?></title>
  <meta name="description" content="Pide delivery en línea de <?= orderEscape($restaurantName) ?> en <?= orderEscape($settings['locality']) ?>. Makis, alitas nikkei y combos.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/ayuki-tailwind.css">
  <style>
    html{scroll-behavior:auto;scroll-padding-top:90px}
    @media (prefers-reduced-motion:reduce){html{scroll-behavior:auto}*{animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important}}
    body{font-family:'Plus Jakarta Sans',sans-serif}
    .serif{font-family:'Cormorant Garamond',serif}
    .cream{background:#f3ead6}
    .card-photo{aspect-ratio:4/3;object-fit:cover}
    /* Foco visible con contraste suficiente: oscuro sobre fondos claros, claro sobre barras oscuras */
    a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible,summary:focus-visible,[tabindex="-1"]:focus-visible{outline:3px solid #8f2d29;outline-offset:2px}
    body>div:first-of-type :focus-visible,header :focus-visible,footer :focus-visible{outline-color:#f3ead6}
    .sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
    input::placeholder,textarea::placeholder{color:#6b6b6b!important;opacity:1!important}
  </style>
</head>
<body class="cream text-[#201b1a] antialiased min-h-screen flex flex-col">
  <a href="#contenido" class="sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-[60] focus:rounded-md focus:bg-white focus:px-4 focus:py-3 focus:text-sm focus:font-bold focus:text-[#201b1a] focus:shadow-lg">Saltar al contenido</a>
  <div role="region" aria-label="Contacto y estado de los servicios" class="bg-[#181616] text-[#f3ead6]/85 text-xs px-5 py-2 flex flex-wrap items-center justify-between gap-3">
    <span><?= orderEscape($restaurantName) ?> · <?= orderEscape($settings['locality']) ?></span>
    <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
      <span class="hidden md:inline-flex items-center gap-1.5 text-[11px]"><span class="h-2 w-2 rounded-full <?= $webOrdersEnabled ? 'bg-emerald-400' : 'bg-amber-400' ?>"></span>Delivery web: <?= $webOrdersEnabled ? 'Activo' : 'Solo WhatsApp' ?></span>
      <span class="hidden md:inline-flex items-center gap-1.5 text-[11px]"><span class="h-2 w-2 rounded-full <?= $webReservationsEnabled ? 'bg-emerald-400' : 'bg-amber-400' ?>"></span>Reservas web: <?= $webReservationsEnabled ? 'Activas' : 'Solo WhatsApp' ?></span>
      <?= ay_pub_session_html(false) ?>
      <a class="hover:text-white underline" href="<?= orderEscape($wa) ?>">WhatsApp: <?= orderEscape($phoneDisplay) ?></a>
    </div>
  </div>

  <header class="sticky top-0 z-40 bg-[#201b1a] text-white shadow-lg">
    <div class="max-w-7xl mx-auto px-5 h-[76px] flex items-center justify-between gap-4">
      <nav aria-label="Principal" class="hidden md:flex items-center gap-6 text-xs uppercase tracking-wider">
        <a class="hover:text-[#d9a3a0] transition-colors" href="index.php#inicio">Inicio</a>
        <a class="hover:text-[#d9a3a0] transition-colors" href="index.php#carta">Carta</a>
        <a class="hover:text-[#d9a3a0] transition-colors" href="index.php#nosotros">Ayuki</a>
        <a class="text-[#d9a3a0] font-semibold" href="pedido.php" aria-current="page">Pedir delivery</a>
        <a class="hover:text-[#d9a3a0] transition-colors" href="reservar.php">Reservar mesa</a>
      </nav>
      <a class="text-center" href="index.php" aria-label="<?= orderEscape($restaurantName) ?>, ir al inicio">
        <span class="serif text-3xl tracking-[.18em]">AYUKI</span>
        <span class="block text-[9px] tracking-[.2em] text-[#d9a3a0]">JAPANESE FUSION FOOD</span>
      </a>
      <div class="flex items-center gap-2">
        <a class="hidden sm:inline-block rounded-md border border-white/25 hover:border-white px-3.5 py-2.5 text-xs font-bold transition-colors" href="index.php">VOLVER AL INICIO</a>
        <a class="rounded-md bg-[#c05041] hover:bg-[#aa3837] px-4 py-3 text-xs font-bold transition-colors" href="reservar.php">RESERVAR MESA</a>
      </div>
    </div>
  </header>

  <div role="region" aria-label="Cambiar de servicio" class="bg-[#bd4944] text-white text-center px-5 py-3.5 text-xs sm:text-sm">
    <span class="font-bold">Estás en: Pedido de Delivery en Línea</span>
    <span class="mx-3" aria-hidden="true">·</span>
    <a class="underline hover:text-[#f3ead6]" href="reservar.php">¿Prefieres comer en el local? Reserva tu mesa aquí →</a>
  </div>

  <main id="contenido" tabindex="-1" class="flex-1 max-w-7xl w-full mx-auto px-5 py-10 md:py-14">
    <div id="page-live" class="sr-only" role="status" aria-live="polite"></div>
    <div class="max-w-3xl mb-10">
      <p class="uppercase tracking-[.22em] text-xs font-bold text-[#a43f3a]">Pedido en línea · <?= orderEscape($settings['locality']) ?></p>
      <h1 class="serif text-5xl md:text-6xl font-semibold leading-none mt-3">Delivery desde la web</h1>
      <p class="mt-4 leading-7 text-[#3e3731]">Elige tus productos de nuestra carta nikkei, selecciona tu zona de entrega en <?= orderEscape($settings['locality']) ?> y envía tu pedido. El equipo confirmará tu orden y recibirás tu código de seguimiento (y constancia en tu correo si lo ingresas). Pago contra entrega coordinado con el personal.</p>
      <?php if ($hoursText !== ''): ?>
        <div id="hours-info" class="mt-3 max-w-xl rounded-xl bg-[#faf7ef] border border-black/10 px-4 py-3 text-xs sm:text-sm text-[#201b1a]" data-hours="<?= orderEscape($hoursText) ?>" data-tz="<?= orderEscape($timezone) ?>">
          <p><strong>Horario de atención</strong></p>
          <p class="whitespace-pre-line"><?= orderEscape($hoursText) ?></p>
          <p id="hours-status" class="mt-1 font-semibold" hidden></p>
        </div>
      <?php endif; ?>
    </div>

    <?php if (!$canOrderOnline): ?>
      <section class="rounded-2xl bg-white border border-black/10 p-8 md:p-12 shadow-xl max-w-2xl">
        <span class="inline-block rounded-full bg-amber-100 text-amber-900 px-3 py-1 text-xs font-bold uppercase tracking-wider">
          <?= !$webOrdersEnabled ? 'Pedidos web pausados temporalmente' : 'Delivery en configuración' ?>
        </span>
        <h2 class="serif text-3xl md:text-4xl mt-4">
          <?= !$webOrdersEnabled ? 'En este momento atendemos pedidos directamente por WhatsApp' : 'Delivery en configuración' ?>
        </h2>
        <p class="mt-3 text-sm leading-6 text-neutral-700">
          <?php if (!$webOrdersEnabled): ?>
            El personal ha pausado temporalmente la recepción de pedidos automáticos por la web. Puedes realizar tu pedido directamente por WhatsApp o reservar una mesa presencial.
          <?php elseif (!$zones): ?>
            Falta configurar las zonas, tarifas y mínimos de entrega. El personal puede activarlo desde el panel de administración.
          <?php else: ?>
            Todavía no hay productos habilitados para delivery en este momento.
          <?php endif; ?>
        </p>
        <div class="mt-6 flex flex-wrap gap-3">
          <a class="inline-block rounded-md bg-[#bd4944] hover:bg-[#aa3837] px-6 py-3.5 text-sm font-bold text-white transition-colors" href="<?= orderEscape($wa) ?>" target="_blank" rel="noopener">Pedir por WhatsApp<span class="sr-only"> (se abre en otra pestaña)</span></a>
          <a class="inline-block rounded-md border border-[#201b1a] px-6 py-3.5 text-sm font-bold hover:bg-[#201b1a]/5 transition-colors" href="reservar.php">Reservar mesa presencial</a>
        </div>
      </section>
    <?php endif; ?>
      <div id="order-flow" <?= !$canOrderOnline ? 'hidden' : '' ?>>
      <section id="pending-notice" role="region" aria-labelledby="pending-title" hidden class="mb-6 max-w-3xl rounded-xl border border-amber-400 bg-amber-50 p-4 text-sm leading-6 text-amber-950">
        <h2 id="pending-title" class="font-bold">Tienes un envío sin confirmar</h2>
        <p class="mt-1">Todavía no sabemos si este envío quedó registrado. Los reintentos conservan la misma clave y los datos originales; los campos quedan bloqueados hasta resolverlo. No crees otra solicitud: también puedes confirmarlo con el local por WhatsApp.</p><p class="mt-1">Para recuperar el envío al recargar, sus datos se conservan temporalmente en esta pestaña y se eliminan del intento al recibir el código. No cierres la pestaña mientras el resultado sea incierto.</p>
        <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2">
          <a class="inline-flex min-h-[44px] items-center font-semibold underline" href="<?= orderEscape($wa) ?>" target="_blank" rel="noopener">Confirmar por WhatsApp<span class="sr-only"> (se abre en otra pestaña)</span></a>
        </div>
      </section>

      <form id="order-form" data-service-enabled="<?= $canOrderOnline ? '1' : '0' ?>" novalidate data-auto-retry="1" data-max-attempts="3" class="grid gap-8 lg:grid-cols-[1.3fr_.95fr] items-start">
        <input type="hidden" name="csrf_token" value="<?= orderEscape($_SESSION['order_csrf']) ?>">
        <input type="hidden" name="request_id" value="<?= orderEscape(ay_pub_new_request_id()) ?>">

        <!-- Columna izquierda: Productos de la carta -->
        <section class="space-y-5" aria-labelledby="cart-title">
          <div class="flex items-center justify-between border-b border-black/10 pb-3">
            <div>
              <h2 id="cart-title" class="serif text-3xl font-semibold">1. Tu carrito · Carta disponible</h2>
              <p class="text-xs text-black/70 mt-0.5">Selecciona las cantidades de los platos que deseas pedir.</p>
            </div>
            <span class="rounded-full bg-[#201b1a] text-[#f3ead6] px-3 py-1 text-xs font-bold"><?= count($dishes) ?> disponibles</span>
          </div>

          <p id="allergen-note" class="rounded-lg border border-amber-400 bg-amber-50 px-3 py-2 text-xs sm:text-sm leading-6 text-amber-950"><strong>Alergias:</strong> la información de alérgenos de cada plato es referencial. Si tienes alguna alergia, indícalo en las notas del pedido y consúltanos por <a class="underline font-semibold" href="<?= orderEscape($wa) ?>" target="_blank" rel="noopener">WhatsApp<span class="sr-only"> (se abre en otra pestaña)</span></a> antes de enviar.</p>

          <div class="space-y-4">
            <?php foreach ($dishes as $dish):
              $img = trim((string)($dish['image_path'] ?? ''));
              if ($img === '' || str_contains($img, '..')) $img = 'img/ayuki-makis-1.jpg';
              $initialQty = ($preselectDishId > 0 && (int)$dish['id'] === $preselectDishId) ? 1 : 0;
              $allergens = ay_pub_allergens($dish);
            ?>
              <article class="rounded-2xl bg-white border border-black/10 shadow-sm overflow-hidden flex flex-col sm:flex-row transition-shadow hover:shadow-md">
                <img src="<?= orderEscape($img) ?>" alt="<?= orderEscape($dish['name']) ?>" class="w-full sm:w-44 h-44 sm:h-auto object-cover shrink-0" loading="lazy">
                <div class="p-5 flex-1 flex flex-col justify-between gap-4">
                  <div>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                      <span class="text-[11px] uppercase tracking-widest font-bold text-[#bd4944]"><?= orderEscape($dish['category'] ?? 'Especialidad Nikkei') ?></span>
                      <?php if (!empty($dish['portion'])): ?>
                        <span class="rounded-full bg-[#f3ead6] px-2.5 py-0.5 text-[11px] font-semibold text-[#201b1a]"><?= orderEscape($dish['portion']) ?></span>
                      <?php endif; ?>
                    </div>
                    <h3 class="serif text-2xl font-bold text-[#201b1a] mt-1"><?= orderEscape($dish['name']) ?></h3>
                    <?php if (!empty($dish['japanese'])): ?>
                      <p class="text-xs text-[#bd4944] font-serif" lang="ja"><?= orderEscape($dish['japanese']) ?></p>
                    <?php endif; ?>
                    <p class="mt-1.5 text-xs sm:text-sm leading-6 text-black/70"><?= orderEscape($dish['description'] ?: 'Preparado al momento por la cocina de Ayuki.') ?></p>
                    <?php if ($allergens): ?>
                      <p class="mt-2 text-xs sm:text-sm leading-5 text-[#3e3731]"><strong class="font-semibold">Alérgenos:</strong> <?= orderEscape(implode(', ', $allergens)) ?></p>
                    <?php endif; ?>
                  </div>

                  <div class="pt-3 border-t border-black/5 flex flex-wrap items-center justify-between gap-3">
                    <div>
                      <span class="text-xs text-black/65 block">Precio unitario</span>
                      <strong class="text-lg font-bold text-[#201b1a]">S/ <?= number_format((float)$dish['price'], 2) ?></strong>
                    </div>

                    <div class="flex items-center gap-2">
                      <span class="text-xs font-semibold text-black/70 mr-1" aria-hidden="true">Cantidad:</span>
                      <button type="button" class="qty-step h-11 w-11 rounded-lg border border-neutral-500 bg-[#faf7ef] hover:bg-[#f3ead6] font-bold text-lg flex items-center justify-center" data-step="-1" data-target="qty-<?= (int)$dish['id'] ?>" aria-label="Disminuir cantidad de <?= orderEscape($dish['name']) ?>">−</button>
                      <input
                        id="qty-<?= (int)$dish['id'] ?>"
                        aria-label="Cantidad de <?= orderEscape($dish['name'].' '.($dish['portion'] ?? '')) ?>"
                        class="quantity h-11 w-16 text-center rounded-lg border border-neutral-500 text-base font-bold bg-white"
                        data-id="<?= (int)$dish['id'] ?>"
                        data-name="<?= orderEscape($dish['name']) ?>"
                        data-price="<?= orderEscape($dish['price']) ?>"
                        type="number"
                        inputmode="numeric"
                        min="0"
                        max="50"
                        value="<?= $initialQty ?>"
                      >
                      <button type="button" class="qty-step h-11 w-11 rounded-lg border border-neutral-500 bg-[#faf7ef] hover:bg-[#f3ead6] font-bold text-lg flex items-center justify-center" data-step="1" data-target="qty-<?= (int)$dish['id'] ?>" aria-label="Aumentar cantidad de <?= orderEscape($dish['name']) ?>">+</button>
                    </div>
                  </div>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        </section>

        <!-- Columna derecha: Datos de entrega y resumen -->
        <section class="rounded-2xl bg-white p-6 md:p-8 shadow-xl border border-black/10 space-y-4" aria-labelledby="delivery-title">
          <div class="border-b border-black/10 pb-3">
            <p class="text-[11px] uppercase tracking-widest font-bold text-[#bd4944]">Confirmación de envío</p>
            <h2 id="delivery-title" class="serif text-3xl font-semibold mt-0.5">2. Datos de entrega</h2>
          </div>

          <div class="grid gap-4 sm:grid-cols-2">
            <label class="block text-xs font-semibold">Nombre completo
              <input name="name" required maxlength="150" autocomplete="name" placeholder="Tu nombre y apellido" class="mt-1.5 w-full rounded-lg border border-neutral-500 px-3 py-3 text-base sm:text-sm">
            </label>
            <label class="block text-xs font-semibold">Teléfono / WhatsApp
              <input name="phone" type="tel" inputmode="tel" required maxlength="50" autocomplete="tel" placeholder="+51 9XX XXX XXX" class="mt-1.5 w-full rounded-lg border border-neutral-500 px-3 py-3 text-base sm:text-sm">
            </label>
          </div>

          <label class="block text-xs font-semibold">Correo electrónico <span class="font-normal text-neutral-600">(para enviarte constancia del pedido)</span>
            <input name="email" type="email" inputmode="email" maxlength="150" autocomplete="email" value="<?= orderEscape($prefillEmail) ?>" placeholder="tucorreo@ejemplo.com" class="mt-1.5 w-full rounded-lg border border-neutral-500 px-3 py-3 text-base sm:text-sm">
          </label>

          <label class="block text-xs font-semibold">Zona de reparto en <?= orderEscape($settings['locality']) ?>
            <select id="zone" name="delivery_zone_id" required class="mt-1.5 w-full rounded-lg border border-neutral-500 bg-white px-3 py-3 text-base sm:text-sm">
              <option value="">Selecciona tu zona de entrega</option>
              <?php foreach ($zones as $zone): ?>
                <option
                  value="<?= (int)$zone['id'] ?>"
                  data-fee="<?= orderEscape($zone['delivery_fee']) ?>"
                  data-minimum="<?= orderEscape($zone['minimum_order']) ?>"
                  data-minutes="<?= orderEscape($zone['estimated_minutes'] ?? '') ?>"
                >
                  <?= orderEscape($zone['name']) ?> · Envío S/ <?= number_format((float)$zone['delivery_fee'], 2) ?> (Mín. S/ <?= number_format((float)$zone['minimum_order'], 2) ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </label>

          <label class="block text-xs font-semibold">Dirección exacta de entrega
            <input name="delivery_address" required maxlength="255" autocomplete="street-address" placeholder="Calle, número, urbanización o edificio" class="mt-1.5 w-full rounded-lg border border-neutral-500 px-3 py-3 text-base sm:text-sm">
          </label>

          <label class="block text-xs font-semibold">Referencia de ubicación <span class="font-normal text-neutral-600">(opcional)</span>
            <input name="delivery_reference" maxlength="255" placeholder="Frente a parque, portón negro, piso, etc." class="mt-1.5 w-full rounded-lg border border-neutral-500 px-3 py-3 text-base sm:text-sm">
          </label>

          <label class="block text-xs font-semibold">Notas del pedido <span class="font-normal text-neutral-600">(salsas de alitas, alergias, etc.)</span>
            <textarea name="notes" rows="2" maxlength="1000" placeholder="Indica tus sabores preferidos, tus alergias o instrucciones de entrega" class="mt-1.5 w-full rounded-lg border border-neutral-500 px-3 py-3 text-base sm:text-sm"></textarea>
          </label>

          <div class="rounded-xl bg-[#faf7ef] border border-black/10 p-4 space-y-3" role="group" aria-labelledby="summary-title">
            <h3 id="summary-title" class="text-xs font-bold uppercase tracking-wider text-[#bd4944]">Resumen de tu pedido</h3>
            <dl id="summary" class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 text-sm text-[#201b1a]">
              <dt>Productos</dt><dd id="sum-subtotal" class="text-right font-medium">S/ 0.00</dd>
              <dt>Delivery</dt><dd id="sum-fee" class="text-right font-medium">Selecciona tu zona</dd>
              <dt class="font-bold">Total</dt><dd id="sum-total" class="text-right font-bold">S/ 0.00</dd>
              <dt id="sum-time-label" hidden>Tiempo estimado</dt><dd id="sum-time" class="text-right font-medium" hidden></dd>
            </dl>
            <p id="min-status" tabindex="-1" data-state="none" class="rounded-lg border border-black/10 bg-white px-3 py-2 text-xs sm:text-sm leading-5 text-neutral-800">Elige tu zona para ver el costo de envío y la compra mínima.</p>
            <p id="summary-live" class="sr-only" aria-live="polite" aria-atomic="true"></p>
            <small class="block text-[11px] leading-4 text-neutral-600">La disponibilidad y los importes se verifican en el servidor al enviar. Tu pedido queda pendiente de confirmación y pago contra entrega.</small>
          </div>

          <p id="hours-warning" hidden class="rounded-lg border border-amber-400 bg-amber-50 px-3 py-2 text-xs sm:text-sm leading-5 text-amber-950"></p>
          <div id="order-alert" role="alert" tabindex="-1"></div>
          <div id="order-status" role="status" aria-live="polite" class="text-sm text-neutral-800"></div>

          <button id="submit" type="submit" class="w-full min-h-[52px] rounded-md bg-[#bd4944] hover:bg-[#aa3837] px-5 py-4 text-sm font-bold text-white transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-wait">
            Enviar pedido en línea
          </button>
          <button id="retry-order" type="button" hidden class="w-full min-h-[48px] rounded-md border-2 border-[#bd4944] px-5 py-3 text-sm font-bold text-[#8f2d29] hover:bg-[#bd4944]/10 transition-colors">
            Reintentar envío
          </button>
        </section>
      </form>

      <section id="result" role="region" aria-labelledby="result-title" tabindex="-1" hidden data-wa="<?= orderEscape($wa) ?>" class="mt-8 rounded-2xl bg-white border-2 border-[#bd4944] p-6 md:p-8 shadow-xl max-w-2xl mx-auto text-sm leading-7 text-[#201b1a]"></section>
      <script src="js/request-id.js" defer></script>
      <script src="js/horario.js" defer></script>
      <script src="js/pedido.js" defer></script>
      </div>
  </main>

  <footer class="bg-[#201b1a] text-white/75 px-5 py-9 text-center text-xs border-t border-white/10 mt-12">
    <p class="serif text-2xl text-white"><?= orderEscape($restaurantName) ?></p>
    <p class="mt-2"><?= orderEscape($settings['street_address'] ?: $settings['locality']) ?> · Atención presencial y delivery</p>
    <?php if (!empty($settings['opening_hours'])): ?><p class="mt-2 whitespace-pre-line"><?= orderEscape($settings['opening_hours']) ?></p><?php endif; ?>
    <p class="mt-2">
      <a class="underline hover:text-white" href="index.php">Inicio</a> ·
      <a class="underline hover:text-white" href="pedido.php">Delivery en línea</a> ·
      <a class="underline hover:text-white" href="reservar.php">Reservar mesa</a> ·
      <a class="underline hover:text-white" href="<?= orderEscape($instagramUrl) ?>" target="_blank" rel="noopener">Instagram<span class="sr-only"> (se abre en otra pestaña)</span></a> ·
      <a class="underline hover:text-white" href="<?= orderEscape($wa) ?>">WhatsApp <?= orderEscape($phoneDisplay) ?></a>
      <?php if (!empty($settings['public_email'])): ?> · <a class="underline hover:text-white" href="mailto:<?= orderEscape($settings['public_email']) ?>">Correo</a><?php endif; ?>
    </p>
    <p class="mt-5 border-t border-white/15 pt-4">Precios y productos sujetos a disponibilidad. Confirma tu pedido, cobertura y tiempo de entrega en línea o por WhatsApp.</p>
    <a href="admin.php" class="inline-block mt-4 text-white/60 hover:text-white">Acceso del personal</a>
  </footer>
  <script src="js/form-validation.js" defer></script>
</body>
</html>
