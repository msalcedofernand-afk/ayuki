<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/src/public-helpers.php';
$settings = getRestaurantSettings();
$whatsappDigits = preg_replace('/\D+/', '', (string)($settings['whatsapp_number'] ?? '51981229538')) ?: '51981229538';
$wa = 'https://wa.me/' . $whatsappDigits;
$instagramUrl = $settings['instagram_url'] ?: 'https://www.instagram.com/ayuki_cix/';
$restaurantName = $settings['restaurant_name'] ?: 'Ayuki Japanese Fusion Food';
$phoneDisplay = $settings['phone'] ?: '+' . $whatsappDigits;
$products = array_values(array_filter(getDishes(), fn($dish) => !empty($dish['is_available'])));
$webOrdersEnabled = !empty($settings['web_orders_enabled']);
$webReservationsEnabled = !empty($settings['web_reservations_enabled']) && reservationScheduleConfig($settings) !== null;
$host = strtolower((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
$isLocalHost = in_array($host, ['localhost', '127.0.0.1', '::1'], true) || str_ends_with($host, '.test');
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= htmlspecialchars($restaurantName, ENT_QUOTES, 'UTF-8') ?> | Cocina nikkei en <?= htmlspecialchars($settings['locality'], ENT_QUOTES, 'UTF-8') ?></title>
<meta name="description" content="Makis, gyozas y cocina nikkei de <?= htmlspecialchars($restaurantName, ENT_QUOTES, 'UTF-8') ?> en <?= htmlspecialchars($settings['locality'], ENT_QUOTES, 'UTF-8') ?>. Atención presencial y delivery.">
<meta name="robots" content="<?= $isLocalHost ? 'noindex, nofollow' : 'index, follow' ?>">
<meta property="og:title" content="<?= htmlspecialchars($restaurantName, ENT_QUOTES, 'UTF-8') ?> | <?= htmlspecialchars($settings['locality'], ENT_QUOTES, 'UTF-8') ?>"><meta property="og:description" content="Makis, gyozas y cocina nikkei. Visítanos o pide por delivery."><meta property="og:type" content="website"><meta property="og:locale" content="es_PE">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"><link rel="stylesheet" href="css/ayuki-tailwind.css">
<style>html{scroll-behavior:smooth;scroll-padding-top:90px;scroll-padding-bottom:96px}@media (prefers-reduced-motion:reduce){html{scroll-behavior:auto}*{animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important}}body{font-family:'Plus Jakarta Sans',sans-serif;padding-bottom:84px}.serif{font-family:'Cormorant Garamond',serif}.order-float{position:fixed;z-index:50;bottom:max(18px,env(safe-area-inset-bottom));left:18px;border-radius:999px;background:#c05041;color:white;padding:15px 21px;font-weight:700;font-size:12px;box-shadow:0 8px 28px #1c19184d}.order-float:hover{background:#aa3837}a:focus-visible,button:focus-visible,summary:focus-visible,[tabindex="-1"]:focus-visible{outline:3px solid #8f2d29;outline-offset:3px}body>div:first-of-type :focus-visible,header :focus-visible,footer :focus-visible,#pedidos :focus-visible{outline-color:#f3ead6}.order-float:focus-visible{outline:3px solid #201b1a;outline-offset:3px;box-shadow:0 0 0 3px #fff}.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}.card-photo{aspect-ratio:4/3;object-fit:cover}.cream{background:#f3ead6}.promo::backdrop{background:#141211bb}</style>
</head>
<body class="cream text-[#201b1a] antialiased">
<a href="#contenido" class="sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-[60] focus:rounded-md focus:bg-white focus:px-4 focus:py-3 focus:text-sm focus:font-bold focus:text-[#201b1a] focus:shadow-lg">Saltar al contenido</a>
<div role="region" aria-label="Contacto y estado de los servicios" class="bg-[#181616] text-[#f3ead6]/85 text-xs px-5 py-2 flex flex-wrap items-center justify-between gap-3">
  <span><?= htmlspecialchars($restaurantName, ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($settings['locality'], ENT_QUOTES, 'UTF-8') ?></span>
  <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
    <span class="hidden md:inline-flex items-center gap-1.5 text-[11px]"><span class="h-2 w-2 rounded-full <?= $webOrdersEnabled ? 'bg-emerald-400' : 'bg-amber-400' ?>"></span>Delivery web: <?= $webOrdersEnabled ? 'Activo' : 'Solo WhatsApp' ?></span>
    <span class="hidden md:inline-flex items-center gap-1.5 text-[11px]"><span class="h-2 w-2 rounded-full <?= $webReservationsEnabled ? 'bg-emerald-400' : 'bg-amber-400' ?>"></span>Reservas web: <?= $webReservationsEnabled ? 'Activas' : 'Solo WhatsApp' ?></span>
    <a class="hover:text-white underline" href="<?= htmlspecialchars($wa, ENT_QUOTES, 'UTF-8') ?>">WhatsApp: <?= htmlspecialchars($phoneDisplay, ENT_QUOTES, 'UTF-8') ?></a>
    <?= ay_pub_session_html(true) ?>
  </div>
</div>
<header class="sticky top-0 z-40 bg-[#201b1a] text-white shadow-lg">
  <div class="max-w-7xl mx-auto px-5 h-[76px] flex items-center justify-between gap-4">
    <nav aria-label="Principal" class="hidden md:flex items-center gap-6 text-xs uppercase tracking-wider">
      <a class="text-[#d9a3a0] font-semibold" href="#inicio">Inicio</a>
      <a class="hover:text-[#d9a3a0] transition-colors" href="#carta">Carta</a>
      <a class="hover:text-[#d9a3a0] transition-colors" href="#nosotros">Ayuki</a>
      <a class="hover:text-[#d9a3a0] transition-colors" href="pedido.php">Pedir delivery</a>
      <a class="hover:text-[#d9a3a0] transition-colors" href="reservar.php">Reservar mesa</a>
    </nav>
    <a class="text-center" href="index.php">
      <span class="serif text-3xl tracking-[.18em]">AYUKI</span>
      <span class="block text-[9px] tracking-[.2em] text-[#d9a3a0]">JAPANESE FUSION FOOD</span>
    </a>
    <div class="flex items-center gap-2">
<?php if (!ay_pub_logged_in()): ?>
      <a class="hidden lg:inline-block text-xs font-bold text-[#d9a3a0] hover:text-white px-2 py-2.5 transition-colors" href="login.php">INICIAR SESIÓN</a>
      <a class="hidden lg:inline-block text-xs font-bold text-white/80 hover:text-white px-2 py-2.5 transition-colors" href="registro.php">CREAR CUENTA</a>
<?php endif; ?>
      <a class="hidden sm:inline-block rounded-md border border-white/25 hover:border-white px-3.5 py-2.5 text-xs font-bold transition-colors" href="pedido.php">PEDIR ONLINE</a>
      <a class="rounded-md bg-[#c05041] hover:bg-[#aa3837] px-4 py-3 text-xs font-bold transition-colors" href="reservar.php">RESERVAR MESA</a>
    </div>
  </div>
</header>
<main id="contenido" tabindex="-1">
<div class="bg-[#bd4944] text-white text-center px-5 py-3.5 text-xs sm:text-sm">
  <a class="font-bold underline hover:text-[#f3ead6]" href="pedido.php">Pedir delivery desde la web →</a>
  <span class="mx-3">·</span>
  <a class="font-bold underline hover:text-[#f3ead6]" href="reservar.php">Reservar mesa presencial →</a>
</div>
<section id="inicio" class="max-w-7xl mx-auto px-5 py-12 md:py-20 grid md:grid-cols-2 gap-10 items-center">
  <div>
    <p class="uppercase tracking-[.22em] text-xs font-bold text-[#a43f3a]">Cocina nikkei · <?= htmlspecialchars($settings['locality'], ENT_QUOTES, 'UTF-8') ?></p>
    <h1 class="serif text-5xl md:text-7xl font-semibold leading-[.98] mt-5">Makis para compartir.<br><i class="text-[#bd4944]">Ayuki te espera.</i></h1>
    <p class="mt-6 leading-7 text-[#3e3731]">Disfruta la cocina japonesa y nikkei en nuestro local o pide delivery en línea. Reserva tu mesa desde la web o arma tu carrito de delivery con confirmación directa.</p>
    <div class="mt-7 flex gap-3 flex-wrap">
      <a class="rounded-md bg-[#bd4944] hover:bg-[#aa3837] text-white px-6 py-4 text-sm font-bold transition-colors" href="pedido.php">Pedir delivery en línea</a>
      <a class="rounded-md bg-[#201b1a] hover:bg-[#342d2b] text-white px-6 py-4 text-sm font-bold transition-colors" href="reservar.php">Reservar mesa</a>
      <a class="rounded-md border border-[#201b1a] px-6 py-4 text-sm font-bold hover:bg-[#201b1a]/5 transition-colors" href="#carta">Ver la carta</a>
    </div>
    <div class="mt-7 border-t border-black/10 pt-5 text-sm">
      <strong>Atención presencial y delivery · <?= htmlspecialchars($settings['locality'], ENT_QUOTES, 'UTF-8') ?></strong>
      <?php if (!empty($settings['opening_hours'])): ?>
      <p class="text-sm mt-1 text-black/80"><span class="font-semibold">Horario de atención:</span><br><?= nl2br(htmlspecialchars($settings['opening_hours'], ENT_QUOTES, 'UTF-8')) ?></p>
      <?php else: ?>
      <p class="text-sm mt-1 text-black/80">Consulta los horarios y la dirección directamente con Ayuki.</p>
      <?php endif; ?>
    </div>
  </div>
  <div class="relative overflow-hidden rounded-3xl shadow-2xl">
    <img class="w-full h-[360px] md:h-[500px] object-cover" src="img/ayuki-makis-1.jpg" alt="Bandeja de makis de Ayuki" fetchpriority="high">
    <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/75 to-transparent p-6 text-white">
      <p class="serif text-3xl">Sabores para compartir</p>
      <p class="text-sm"><?= htmlspecialchars($restaurantName, ENT_QUOTES, 'UTF-8') ?></p>
    </div>
  </div>
</section>
<section id="carta" class="bg-[#faf7ef] py-16">
  <div class="max-w-7xl mx-auto px-5">
    <div class="text-center max-w-2xl mx-auto mb-10">
      <p class="uppercase tracking-[.22em] text-xs font-bold text-[#bd4944]">De la cocina de Ayuki</p>
      <h2 class="serif text-5xl mt-2">Algo rico te espera</h2>
      <p class="mt-3 text-sm text-black/70">Elige tus platos favoritos y pídelos directamente desde la web o consulta por WhatsApp.</p>
      <p id="allergen-note" class="mx-auto mt-4 max-w-xl rounded-lg border border-amber-400 bg-amber-50 px-3 py-2 text-xs sm:text-sm leading-6 text-amber-950"><strong>Alergias:</strong> la información de alérgenos de cada plato es referencial. Si tienes alguna alergia, consúltanos por <a class="underline font-semibold" href="<?= htmlspecialchars($wa, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">WhatsApp<span class="sr-only"> (se abre en otra pestaña)</span></a> antes de pedir.</p>
    </div>
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
      <?php if (!$products): ?><p class="sm:col-span-2 lg:col-span-3 rounded-xl border border-dashed border-black/20 p-8 text-center text-sm text-black/60">Consulta la carta y disponibilidad directamente con Ayuki.</p><?php endif; ?>
      <?php foreach($products as $p): $image = trim((string)($p['image_path'] ?? '')); if ($image === '' || str_contains($image, '..')) $image = 'img/ayuki-makis-1.jpg'; $productName = (string)$p['name']; $allergens = ay_pub_allergens($p); ?>
        <article class="rounded-2xl overflow-hidden bg-white border border-black/10 shadow-sm flex flex-col justify-between">
          <div>
            <img class="card-photo w-full" src="<?= htmlspecialchars($image, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($productName, ENT_QUOTES, 'UTF-8') ?> de Ayuki" loading="lazy">
            <div class="p-5 pb-3">
              <div class="flex items-center justify-between gap-2">
                <?php if (!empty($p['category'])): ?><p class="text-[11px] uppercase tracking-widest text-[#bd4944] font-bold"><?= htmlspecialchars($p['category'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                <?php if (!empty($p['portion'])): ?><span class="rounded-full bg-[#f3ead6] px-2.5 py-0.5 text-[11px] font-semibold text-[#201b1a]"><?= htmlspecialchars($p['portion'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
              </div>
              <h3 class="serif mt-1 text-2xl font-bold leading-tight text-[#201b1a]"><?= htmlspecialchars($productName, ENT_QUOTES, 'UTF-8') ?></h3>
              <p class="mt-2 text-sm leading-6 text-black/70"><?= htmlspecialchars($p['description'] ?: 'Consulta disponibilidad con el equipo de Ayuki.', ENT_QUOTES, 'UTF-8') ?></p>
              <?php if ($allergens): ?><p class="mt-2 text-xs sm:text-sm leading-5 text-[#3e3731]"><strong class="font-semibold">Alérgenos:</strong> <?= htmlspecialchars(implode(', ', $allergens), ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
            </div>
          </div>
          <div class="p-5 pt-2 flex items-center justify-between gap-3 border-t border-black/5">
            <p class="font-bold text-lg text-[#201b1a]">S/ <?= number_format((float)$p['price'], 2) ?></p>
            <div class="flex items-center gap-2">
              <a href="pedido.php?add=<?= (int)$p['id'] ?>" aria-label="Pedir en línea: <?= htmlspecialchars($productName, ENT_QUOTES, 'UTF-8') ?>" class="inline-flex min-h-[44px] items-center rounded bg-[#c05041] hover:bg-[#aa3837] text-white px-3.5 text-xs font-bold transition-colors">Pedir en línea</a>
              <a href="<?= htmlspecialchars($wa.'?text='.rawurlencode('Hola Ayuki, quisiera consultar por '.$productName.'.'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" aria-label="Consultar por WhatsApp: <?= htmlspecialchars($productName, ENT_QUOTES, 'UTF-8') ?> (se abre en otra pestaña)" class="inline-flex min-h-[44px] items-center rounded border border-[#201b1a]/40 hover:border-[#201b1a] px-3 text-xs font-semibold transition-colors">WhatsApp</a>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<section id="nosotros" class="max-w-7xl mx-auto px-5 py-16 grid md:grid-cols-2 gap-8 items-center">
  <div>
    <p class="uppercase tracking-[.2em] text-xs font-bold text-[#a43f3a]">De <?= htmlspecialchars($settings['locality'], ENT_QUOTES, 'UTF-8') ?> para tu mesa</p>
    <h2 class="serif text-5xl mt-3">Una pausa rica, hecha en Ayuki</h2>
    <p class="mt-5 leading-7 text-black/70">Ayuki comparte cocina japonesa y nikkei para disfrutar en el local o en casa. Nuestra carta combina cortes frescos, alitas nikkei y makis de autor.</p>
    <div class="mt-6 flex flex-wrap gap-3">
      <a class="inline-block rounded-md bg-[#bd4944] hover:bg-[#aa3837] text-white px-5 py-4 text-sm font-bold transition-colors" href="<?= htmlspecialchars($instagramUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">Conoce Ayuki en Instagram<span class="sr-only"> (se abre en otra pestaña)</span></a>
      <a class="inline-block rounded-md border border-[#201b1a] px-5 py-4 text-sm font-bold hover:bg-[#201b1a]/5 transition-colors" href="reservar.php">Reservar mesa en el local</a>
    </div>
  </div>
  <div class="grid grid-cols-2 gap-3">
    <img class="card-photo rounded-2xl" src="img/ayuki-gyozas-1.jpg" alt="Gyozas de Ayuki" loading="lazy">
    <img class="card-photo rounded-2xl" src="img/ayuki-onigiri-1.jpg" alt="Onigiri de Ayuki" loading="lazy">
    <img class="card-photo rounded-2xl col-span-2" src="img/ayuki-makis-2.jpg" alt="Variedad de makis de Ayuki" loading="lazy">
  </div>
</section>
<section id="pedidos" class="bg-[#201b1a] text-white py-14 px-5 text-center">
  <p class="uppercase text-xs tracking-[.2em] text-[#d9a3a0]">Local y delivery · <?= htmlspecialchars($settings['locality'], ENT_QUOTES, 'UTF-8') ?></p>
  <h2 class="serif text-4xl mt-2">¿Qué se te antoja hoy?</h2>
  <p class="mt-3 text-sm text-white/80"><?= htmlspecialchars($settings['delivery_note'] ?: 'Haz tu pedido en línea, reserva para visitarnos o consulta por WhatsApp.', ENT_QUOTES, 'UTF-8') ?></p>
  <div class="mt-6 flex justify-center gap-3 flex-wrap">
    <a class="inline-block bg-[#c05041] hover:bg-[#aa3837] rounded-md px-7 py-4 font-bold text-sm transition-colors" href="pedido.php">Pedir delivery en línea</a>
    <a class="inline-block bg-white text-[#201b1a] hover:bg-[#f3ead6] rounded-md px-7 py-4 font-bold text-sm transition-colors" href="reservar.php">Reservar mesa</a>
    <a class="inline-block border border-white/60 hover:border-white rounded-md px-7 py-4 font-bold text-sm transition-colors" href="<?= htmlspecialchars($wa, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">Escribir al <?= htmlspecialchars($phoneDisplay, ENT_QUOTES, 'UTF-8') ?><span class="sr-only"> (se abre en otra pestaña)</span></a>
  </div>
</section>
</main>
<footer class="bg-[#201b1a] text-white/75 px-5 py-9 text-center text-xs border-t border-white/10">
  <p class="serif text-2xl text-white"><?= htmlspecialchars($restaurantName, ENT_QUOTES, 'UTF-8') ?></p>
  <p class="mt-2"><?= htmlspecialchars($settings['street_address'] ?: $settings['locality'], ENT_QUOTES, 'UTF-8') ?> · Atención presencial y delivery</p>
  <?php if (!empty($settings['opening_hours'])): ?><p class="mt-2 whitespace-pre-line"><?= htmlspecialchars($settings['opening_hours'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
  <?php if (!empty($settings['map_url'])): ?><p class="mt-2"><a class="underline hover:text-white" href="<?= htmlspecialchars($settings['map_url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">Cómo llegar<span class="sr-only"> (se abre en otra pestaña)</span></a></p><?php endif; ?>
  <p class="mt-2">
    <a class="underline hover:text-white" href="index.php">Inicio</a> ·
    <a class="underline hover:text-white" href="pedido.php">Delivery en línea</a> ·
    <a class="underline hover:text-white" href="reservar.php">Reservar mesa</a> ·
    <a class="underline hover:text-white" href="<?= htmlspecialchars($instagramUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">Instagram<span class="sr-only"> (se abre en otra pestaña)</span></a> ·
    <a class="underline hover:text-white" href="<?= htmlspecialchars($wa, ENT_QUOTES, 'UTF-8') ?>">WhatsApp <?= htmlspecialchars($phoneDisplay, ENT_QUOTES, 'UTF-8') ?></a>
    <?php if (!empty($settings['public_email'])): ?> · <a class="underline hover:text-white" href="mailto:<?= htmlspecialchars($settings['public_email'], ENT_QUOTES, 'UTF-8') ?>">Correo</a><?php endif; ?>
  </p>
  <p class="mt-5 border-t border-white/15 pt-4">Precios y productos sujetos a disponibilidad. Confirma tu pedido, cobertura y tiempo de entrega en línea o por WhatsApp.</p>
  <a href="admin.php" class="inline-block mt-4 py-2 text-white/70 hover:text-white">Acceso del personal</a>
<?php if (!ay_pub_logged_in()): ?>
  <span class="text-white/30 mx-2" aria-hidden="true">·</span>
  <a href="login.php" class="inline-block py-2 text-white/70 hover:text-white">Iniciar sesión</a>
  <span class="text-white/30 mx-2" aria-hidden="true">·</span>
  <a href="registro.php" class="inline-block py-2 text-white/70 hover:text-white">Crear cuenta</a>
<?php endif; ?>
</footer>
<nav aria-label="Acceso rápido"><a class="order-float" href="reservar.php">Reservar mesa</a></nav>
<script src="js/form-validation.js" defer></script>
</body></html>
