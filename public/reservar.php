<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/src/public-helpers.php';
if (empty($_SESSION['booking_csrf'])) $_SESSION['booking_csrf'] = bin2hex(random_bytes(32));
$areas = getDiningAreas();
$settings = getRestaurantSettings();
$whatsappDigits = preg_replace('/\D+/', '', (string)($settings['whatsapp_number'] ?? '51981229538')) ?: '51981229538';
$wa = 'https://wa.me/' . $whatsappDigits;
$instagramUrl = $settings['instagram_url'] ?: 'https://www.instagram.com/ayuki_cix/';
$restaurantName = $settings['restaurant_name'] ?: 'Ayuki Japanese Fusion Food';
$phoneDisplay = $settings['phone'] ?: '+' . $whatsappDigits;
$webOrdersEnabled = !empty($settings['web_orders_enabled']);
$webReservationsEnabled = !empty($settings['web_reservations_enabled']);
$reservationSchedule = reservationScheduleConfig($settings);
$canAcceptRequests = $webReservationsEnabled && $areas && $reservationSchedule !== null;
$hoursText = '';
if ($reservationSchedule !== null) {
    foreach (RESERVATION_WEEKDAYS as $key => $label) {
        $day = $reservationSchedule['days'][$key];
        $hoursText .= $label . ': ' . ($day === null ? 'cerrado' : $day['open'].' - '.$day['close']) . "\n";
    }
    $hoursText .= 'Antelación mínima: '.$reservationSchedule['lead_minutes'].' minutos. Duración de la reserva: 120 minutos.';
}
$timezone = ay_pub_timezone();
$prefillEmail = ay_pub_user_email();
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Solicita una reserva presencial en <?= htmlspecialchars($restaurantName, ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars($settings['locality'], ENT_QUOTES, 'UTF-8') ?>.">
  <title>Reservar mesa · <?= htmlspecialchars($restaurantName, ENT_QUOTES, 'UTF-8') ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/ayuki-tailwind.css">
  <style>
    html{scroll-behavior:auto;scroll-padding-top:90px}
    @media (prefers-reduced-motion:reduce){html{scroll-behavior:auto}*{animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important}}
    body{font-family:'Plus Jakarta Sans',sans-serif}
    .serif{font-family:'Cormorant Garamond',serif}
    .cream{background:#f3ead6}
    /* Foco visible con contraste suficiente: oscuro sobre fondos claros, claro sobre barras oscuras */
    a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible,summary:focus-visible,[tabindex="-1"]:focus-visible{outline:3px solid #8f2d29;outline-offset:2px}
    /* Los segmentos nativos de fecha/hora pueden enfocar su interior sin :focus-visible en el input. */
    input[type="date"]:focus-within,input[type="time"]:focus-within{outline:3px solid #8f2d29;outline-offset:2px}
    body>div:first-of-type :focus-visible,header :focus-visible,footer :focus-visible{outline-color:#f3ead6}
    .sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
    input::placeholder,textarea::placeholder{color:#6b6b6b!important;opacity:1!important}
  </style>
</head>
<body class="cream text-[#201b1a] antialiased min-h-screen flex flex-col">
  <a href="#contenido" class="sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-[60] focus:rounded-md focus:bg-white focus:px-4 focus:py-3 focus:text-sm focus:font-bold focus:text-[#201b1a] focus:shadow-lg">Saltar al contenido</a>
  <div role="region" aria-label="Contacto y estado de los servicios" class="bg-[#181616] text-[#f3ead6]/85 text-xs px-5 py-2 flex flex-wrap items-center justify-between gap-3">
    <span><?= htmlspecialchars($restaurantName, ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($settings['locality'], ENT_QUOTES, 'UTF-8') ?></span>
    <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
      <span class="hidden md:inline-flex items-center gap-1.5 text-[11px]"><span class="h-2 w-2 rounded-full <?= $webOrdersEnabled ? 'bg-emerald-400' : 'bg-amber-400' ?>"></span>Delivery web: <?= $webOrdersEnabled ? 'Activo' : 'Solo WhatsApp' ?></span>
      <span class="hidden md:inline-flex items-center gap-1.5 text-[11px]"><span class="h-2 w-2 rounded-full <?= $webReservationsEnabled ? 'bg-emerald-400' : 'bg-amber-400' ?>"></span>Reservas web: <?= $webReservationsEnabled ? 'Activas' : 'Solo WhatsApp' ?></span>
      <?= ay_pub_session_html(false) ?>
      <a class="hover:text-white underline" href="<?= htmlspecialchars($wa, ENT_QUOTES, 'UTF-8') ?>">WhatsApp: <?= htmlspecialchars($phoneDisplay, ENT_QUOTES, 'UTF-8') ?></a>
    </div>
  </div>

  <header class="sticky top-0 z-40 bg-[#201b1a] text-white shadow-lg">
    <div class="max-w-7xl mx-auto px-5 h-[76px] flex items-center justify-between gap-4">
      <nav aria-label="Principal" class="hidden md:flex items-center gap-6 text-xs uppercase tracking-wider">
        <a class="hover:text-[#d9a3a0] transition-colors" href="index.php#inicio">Inicio</a>
        <a class="hover:text-[#d9a3a0] transition-colors" href="index.php#carta">Carta</a>
        <a class="hover:text-[#d9a3a0] transition-colors" href="index.php#nosotros">Ayuki</a>
        <a class="hover:text-[#d9a3a0] transition-colors" href="pedido.php">Pedir delivery</a>
        <a class="text-[#d9a3a0] font-semibold" href="reservar.php" aria-current="page">Reservar mesa</a>
      </nav>
      <a class="text-center" href="index.php" aria-label="<?= htmlspecialchars($restaurantName, ENT_QUOTES, 'UTF-8') ?>, ir al inicio">
        <span class="serif text-3xl tracking-[.18em]">AYUKI</span>
        <span class="block text-[9px] tracking-[.2em] text-[#d9a3a0]">JAPANESE FUSION FOOD</span>
      </a>
      <div class="flex items-center gap-2">
        <a class="hidden sm:inline-block rounded-md border border-white/25 hover:border-white px-3.5 py-2.5 text-xs font-bold transition-colors" href="index.php">VOLVER AL INICIO</a>
        <a class="rounded-md bg-[#c05041] hover:bg-[#aa3837] px-4 py-3 text-xs font-bold transition-colors" href="pedido.php">PEDIR DELIVERY</a>
      </div>
    </div>
  </header>

  <div role="region" aria-label="Cambiar de servicio" class="bg-[#bd4944] text-white text-center px-5 py-3.5 text-xs sm:text-sm">
    <span class="font-bold">Estás en: Reserva de Mesa Presencial vía Web</span>
    <span class="mx-3" aria-hidden="true">·</span>
    <a class="underline hover:text-[#f3ead6]" href="pedido.php">¿Prefieres pedir para casa? Pide delivery desde la web →</a>
  </div>

  <main id="contenido" tabindex="-1" class="flex-1 mx-auto max-w-7xl w-full px-5 py-12 md:py-16">
    <div id="page-live" class="sr-only" role="status" aria-live="polite"></div>
    <div class="grid gap-10 lg:grid-cols-[.9fr_1.1fr] items-start">
      <section aria-labelledby="reserve-title">
        <p class="text-xs font-bold uppercase tracking-[.22em] text-[#a43f3a]">Atención presencial · <?= htmlspecialchars($settings['locality'], ENT_QUOTES, 'UTF-8') ?></p>
        <h1 id="reserve-title" class="serif mt-4 text-5xl md:text-6xl font-semibold leading-none">Reserva tu mesa</h1>
        <p class="mt-5 leading-7 text-[#3e3731]">Solicita tu reserva por web para visitarnos en el local. Elige el ambiente de tu preferencia, fecha, hora y número de personas; nuestro equipo validará el cupo y te enviará la confirmación.</p>

        <?php if (!empty($settings['street_address'])): ?>
          <p class="mt-5 text-sm font-medium text-[#201b1a]">
            Ubicación: <?= htmlspecialchars($settings['street_address'], ENT_QUOTES, 'UTF-8') ?>
            <?php if (!empty($settings['map_url'])): ?> · <a class="underline text-[#a43f3a]" href="<?= htmlspecialchars($settings['map_url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">Cómo llegar<span class="sr-only"> (se abre en otra pestaña)</span></a><?php endif; ?>
          </p>
        <?php endif; ?>

        <?php if ($hoursText !== ''): ?>
          <div id="hours-info" class="mt-3 max-w-xl rounded-xl bg-[#faf7ef] border border-black/10 px-4 py-3 text-xs sm:text-sm text-[#201b1a]" data-schedule="<?= ay_pub_e(json_encode($reservationSchedule)) ?>" data-hours="<?= htmlspecialchars($hoursText, ENT_QUOTES, 'UTF-8') ?>" data-tz="<?= htmlspecialchars($timezone, ENT_QUOTES, 'UTF-8') ?>">
            <p><strong>Horario de reservas</strong></p>
            <p class="whitespace-pre-line"><?= htmlspecialchars($hoursText, ENT_QUOTES, 'UTF-8') ?></p>
            <p id="hours-status" class="mt-1 font-semibold" hidden></p>
          </div>
        <?php endif; ?>

        <?php if ($areas): ?>
          <div class="mt-6 space-y-2.5">
            <h2 class="text-xs font-bold uppercase tracking-wider text-[#201b1a]">Ambientes habilitados en el local</h2>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
              <?php foreach ($areas as $area): ?>
                <div class="rounded-xl bg-[#faf7ef] border border-black/10 p-3">
                  <strong class="block serif text-lg text-[#201b1a]"><?= htmlspecialchars($area['name'], ENT_QUOTES, 'UTF-8') ?></strong>
                  <span class="text-xs text-black/70"><?= (int)$area['capacity'] > 0 ? 'Hasta ' . (int)$area['capacity'] . ' asientos' : 'Consultar aforo' ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <div class="mt-7 rounded-2xl border border-black/10 bg-[#faf7ef] p-5 text-sm leading-6">
          <strong class="text-[#a43f3a]">Tu solicitud queda registrada al instante.</strong><br>
          <?= nl2br(htmlspecialchars($settings['reservation_policy'] ?? 'La reserva solo estará confirmada cuando Ayuki te contacte.', ENT_QUOTES, 'UTF-8')) ?>
        </div>
      </section>

      <section class="rounded-2xl bg-white border border-black/10 p-6 shadow-xl md:p-8" aria-labelledby="form-title">
        <?php if (!$canAcceptRequests): ?>
          <div class="py-8 text-center">
            <span class="inline-block rounded-full bg-amber-100 text-amber-900 px-3 py-1 text-xs font-bold uppercase tracking-wider">
              <?= !$webReservationsEnabled ? 'Reservas web pausadas temporalmente' : 'Reservas presenciales en configuración' ?>
            </span>
            <h2 id="form-title" class="serif text-3xl mt-4">
              <?= !$webReservationsEnabled ? 'En este momento coordinamos reservas por WhatsApp' : 'Reservas presenciales en configuración' ?>
            </h2>
            <p class="mt-3 text-sm leading-6 text-neutral-700">
              <?php if (!$webReservationsEnabled): ?>
                El personal ha desactivado temporalmente el formulario de reservas en línea. Escríbenos por WhatsApp para reservar tu mesa directamente.
              <?php elseif (!$areas): ?>
                El personal debe registrar las áreas y mesas reales del local. Por ahora, consulta disponibilidad directamente por WhatsApp.
              <?php else: ?>
                El personal debe confirmar y publicar los horarios de atención. Por ahora, consulta disponibilidad directamente por WhatsApp.
              <?php endif; ?>
            </p>
            <div class="mt-6 flex flex-wrap justify-center gap-3">
              <a class="inline-block rounded-md bg-[#bd4944] hover:bg-[#aa3837] px-5 py-3 text-sm font-bold text-white transition-colors" href="<?= htmlspecialchars($wa, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">Consultar por WhatsApp<span class="sr-only"> (se abre en otra pestaña)</span></a>
              <a class="inline-block rounded-md border border-[#201b1a] px-5 py-3 text-sm font-bold hover:bg-[#201b1a]/5 transition-colors" href="pedido.php">Pedir delivery en línea</a>
            </div>
          </div>
        <?php endif; ?>
          <div id="reservation-flow" <?= !$canAcceptRequests ? 'hidden' : '' ?>>
          <div class="border-b border-black/10 pb-3 mb-5">
            <p class="text-[11px] uppercase tracking-widest font-bold text-[#bd4944]">Formulario de reserva en línea</p>
            <h2 id="form-title" class="serif text-3xl font-semibold mt-0.5">Completa tus datos de visita</h2>
          </div>

          <section id="pending-notice" role="region" aria-labelledby="pending-title" hidden class="mb-5 rounded-xl border border-amber-400 bg-amber-50 p-4 text-sm leading-6 text-amber-950">
            <h3 id="pending-title" class="font-bold">Tienes un envío sin confirmar</h3>
            <p class="mt-1">Todavía no sabemos si este envío quedó registrado. Los reintentos conservan la misma clave y los datos originales; los campos quedan bloqueados hasta resolverlo. No crees otra solicitud: también puedes confirmarlo con el local por WhatsApp.</p><p class="mt-1">Para recuperar el envío al recargar, sus datos se conservan temporalmente en esta pestaña y se eliminan del intento al recibir el código. No cierres la pestaña mientras el resultado sea incierto.</p>
            <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2">
              <a class="inline-flex min-h-[44px] items-center font-semibold underline" href="<?= htmlspecialchars($wa, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">Confirmar por WhatsApp<span class="sr-only"> (se abre en otra pestaña)</span></a>
            </div>
          </section>

          <form id="reservation-form" data-service-enabled="<?= $canAcceptRequests ? '1' : '0' ?>" novalidate data-auto-retry="1" data-max-attempts="3" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['booking_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="request_id" value="<?= htmlspecialchars(ay_pub_new_request_id(), ENT_QUOTES, 'UTF-8') ?>">
            <div class="grid gap-4 sm:grid-cols-2">
              <label class="text-xs font-semibold">Nombre completo
                <input name="name" required maxlength="150" autocomplete="name" placeholder="Tu nombre y apellido" class="mt-1.5 w-full rounded-lg border border-neutral-500 px-3 py-3 text-base sm:text-sm">
              </label>
              <label class="text-xs font-semibold">Teléfono / WhatsApp
                <input name="phone" type="tel" inputmode="tel" required maxlength="50" autocomplete="tel" placeholder="+51 9XX XXX XXX" class="mt-1.5 w-full rounded-lg border border-neutral-500 px-3 py-3 text-base sm:text-sm">
              </label>
            </div>
            <label class="block text-xs font-semibold">Correo electrónico <span class="font-normal text-neutral-600">(para enviarte constancia de tu reserva)</span>
              <input name="email" type="email" inputmode="email" maxlength="150" autocomplete="email" value="<?= htmlspecialchars($prefillEmail, ENT_QUOTES, 'UTF-8') ?>" placeholder="tucorreo@ejemplo.com" class="mt-1.5 w-full rounded-lg border border-neutral-500 px-3 py-3 text-base sm:text-sm">
            </label>
            <label class="block text-xs font-semibold">Área preferida del local
              <select name="area_id" required class="mt-1.5 w-full rounded-lg border border-neutral-500 bg-white px-3 py-3 text-base sm:text-sm">
                <option value="">Selecciona un área</option>
                <?php foreach ($areas as $area): ?>
                  <option value="<?= (int)$area['id'] ?>" <?= (int)$area['capacity'] < 1 ? 'disabled' : '' ?>>
                    <?= htmlspecialchars($area['name']) ?><?= (int)$area['capacity'] > 0 ? ' · hasta '.(int)$area['capacity'].' asientos' : ' · consultar disponibilidad' ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </label>
            <div class="grid gap-4 sm:grid-cols-3">
              <label class="text-xs font-semibold">Fecha
                <input name="date" type="date" min="<?= htmlspecialchars(date('Y-m-d')) ?>" value="<?= htmlspecialchars(date('Y-m-d', strtotime('+1 day'))) ?>" required aria-describedby="slot-hint" class="mt-1.5 w-full rounded-lg border border-neutral-500 px-3 py-3 text-base sm:text-sm">
              </label>
              <label class="text-xs font-semibold">Hora
                <input name="time" type="time" value="20:00" required aria-describedby="slot-hint" class="mt-1.5 w-full rounded-lg border border-neutral-500 px-3 py-3 text-base sm:text-sm">
              </label>
              <label class="text-xs font-semibold">Personas
                <input name="guests" type="number" inputmode="numeric" min="1" max="30" value="2" required class="mt-1.5 w-full rounded-lg border border-neutral-500 px-3 py-3 text-base sm:text-sm">
              </label>
            </div>
            <p id="slot-hint" hidden class="rounded-lg border px-3 py-2 text-xs sm:text-sm leading-5"></p>
            <label class="block text-xs font-semibold">Notas o solicitudes especiales <span class="font-normal text-neutral-600">(opcional)</span>
              <textarea name="notes" rows="3" maxlength="1000" placeholder="Alergias, aniversario, cumpleaños o preferencia de mesa" class="mt-1.5 w-full rounded-lg border border-neutral-500 px-3 py-3 text-base sm:text-sm"></textarea>
            </label>
            <p class="rounded-lg border border-amber-400 bg-amber-50 px-3 py-2 text-xs sm:text-sm leading-5 text-amber-950"><strong>Alergias:</strong> indícalas en las notas y confírmalas con el personal por <a class="underline font-semibold" href="<?= htmlspecialchars($wa, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">WhatsApp<span class="sr-only"> (se abre en otra pestaña)</span></a>; la información de alérgenos es referencial.</p>
            <div id="reservation-alert" role="alert" tabindex="-1"></div>
            <div id="reservation-status" role="status" aria-live="polite" class="text-sm text-neutral-800"></div>
            <button id="reservation-submit" type="submit" class="w-full min-h-[52px] rounded-md bg-[#bd4944] hover:bg-[#a83e39] px-5 py-4 text-sm font-bold text-white transition-colors disabled:opacity-50 disabled:cursor-wait">
              Enviar solicitud de reserva por web
            </button>
            <button id="retry-reservation" type="button" hidden class="w-full min-h-[48px] rounded-md border-2 border-[#bd4944] px-5 py-3 text-sm font-bold text-[#8f2d29] hover:bg-[#bd4944]/10 transition-colors">
              Reintentar envío
            </button>
          </form>

          <section id="reservation-receipt" role="region" aria-labelledby="receipt-title" tabindex="-1" hidden data-wa="<?= htmlspecialchars($wa, ENT_QUOTES, 'UTF-8') ?>" class="text-sm leading-7 text-[#201b1a]"></section>
          </div>
      </section>
    </div>
  </main>

  <footer class="bg-[#201b1a] text-white/75 px-5 py-9 text-center text-xs border-t border-white/10 mt-12">
    <p class="serif text-2xl text-white"><?= htmlspecialchars($restaurantName, ENT_QUOTES, 'UTF-8') ?></p>
    <p class="mt-2"><?= htmlspecialchars($settings['street_address'] ?: $settings['locality'], ENT_QUOTES, 'UTF-8') ?> · Atención presencial y delivery</p>
    <?php if (!empty($settings['opening_hours'])): ?><p class="mt-2 whitespace-pre-line"><?= htmlspecialchars($settings['opening_hours'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    <p class="mt-2">
      <a class="underline hover:text-white" href="index.php">Inicio</a> ·
      <a class="underline hover:text-white" href="pedido.php">Delivery en línea</a> ·
      <a class="underline hover:text-white" href="reservar.php">Reservar mesa</a> ·
      <a class="underline hover:text-white" href="<?= htmlspecialchars($instagramUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">Instagram<span class="sr-only"> (se abre en otra pestaña)</span></a> ·
      <a class="underline hover:text-white" href="<?= htmlspecialchars($wa, ENT_QUOTES, 'UTF-8') ?>">WhatsApp <?= htmlspecialchars($phoneDisplay, ENT_QUOTES, 'UTF-8') ?></a>
      <?php if (!empty($settings['public_email'])): ?> · <a class="underline hover:text-white" href="mailto:<?= htmlspecialchars($settings['public_email'], ENT_QUOTES, 'UTF-8') ?>">Correo</a><?php endif; ?>
    </p>
    <p class="mt-5 border-t border-white/15 pt-4">Precios y productos sujetos a disponibilidad. Confirma tu pedido, cobertura y tiempo de entrega en línea o por WhatsApp.</p>
    <a href="admin.php" class="inline-block mt-4 text-white/60 hover:text-white">Acceso del personal</a>
  </footer>

    <script src="js/request-id.js" defer></script>
    <script src="js/horario.js" defer></script>
    <script src="js/reservar.js" defer></script>
  <script src="js/form-validation.js" defer></script>
</body>
</html>
