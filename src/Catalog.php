<?php

function getActiveCategories(): array {
    $pdo = getDbConnection();
    return $pdo ? $pdo->query('SELECT id,name FROM categories WHERE is_active=1 ORDER BY name')->fetchAll(PDO::FETCH_ASSOC) : [];
}

function getCategories(): array {
    $pdo = getDbConnection();
    return $pdo ? $pdo->query('SELECT id,name,japanese_name,description,is_active FROM categories ORDER BY name')->fetchAll(PDO::FETCH_ASSOC) : [];
}

function uploadMenuImage(array $file): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (int)($file['size'] ?? 0) < 1 || (int)$file['size'] > 5 * 1024 * 1024) throw new RuntimeException('La imagen no debe superar 5 MB.');
    if (!is_uploaded_file((string)($file['tmp_name'] ?? ''))) throw new RuntimeException('No se pudo validar la imagen cargada.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extensions[$mime])) throw new RuntimeException('Usa una imagen JPG, PNG o WebP.');
    $relativeDir = 'uploads/menu';
    $absoluteDir = AYUKI_PUBLIC_DIR . '/' . $relativeDir;
    if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0755, true) && !is_dir($absoluteDir)) throw new RuntimeException('No se pudo preparar la carpeta de imágenes.');
    $guardFile = $absoluteDir . '/.htaccess';
    if (!is_file($guardFile)) file_put_contents($guardFile, "Options -Indexes\n<FilesMatch \"\\.php$\">\n    Require all denied\n</FilesMatch>\n");
    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($file['tmp_name'], $absoluteDir . '/' . $filename)) throw new RuntimeException('No se pudo guardar la imagen.');
    return $relativeDir . '/' . $filename;
}

function saveCategory(array $data): void {
    $pdo = getDbConnection();
    if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');
    $id = strtolower(trim((string)($data['id'] ?? '')));
    $name = trim((string)($data['name'] ?? ''));
    $japanese = trim((string)($data['japanese_name'] ?? ''));
    $description = trim((string)($data['description'] ?? ''));
    if ($name === '' || mb_strlen($name) > 100 || mb_strlen($japanese) > 100 || mb_strlen($description) > 2000) throw new RuntimeException('Revisa el nombre, idioma japonés y descripción de categoría.');
    if ($id === '') {
        $slugSource = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
        $id = trim(strtolower((string)$slugSource));
        $id = preg_replace('/[^a-z0-9]+/', '-', $id);
        $id = trim($id, '-');
    }
    if (!preg_match('/^[a-z0-9_-]{2,50}$/', $id)) throw new RuntimeException('El identificador de categoría debe usar letras sin espacios.');
    $existing = $pdo->prepare('SELECT 1 FROM categories WHERE id=?');
    $existing->execute([$id]);
    if ($existing->fetchColumn()) {
        $stmt = $pdo->prepare('UPDATE categories SET name=?, japanese_name=?, description=?, is_active=1 WHERE id=?');
        $stmt->execute([$name, $japanese, $description ?: null, $id]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO categories (id,name,japanese_name,description,is_active) VALUES (?,?,?,?,1)');
        $stmt->execute([$id, $name, $japanese, $description ?: null]);
    }
}
function saveDish(array $data): void {
    $pdo = getDbConnection();
    if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');
    $id = (int)($data['id'] ?? 0);
    $name = trim((string)($data['name'] ?? ''));
    $japanese = trim((string)($data['japanese'] ?? ''));
    $category = trim((string)($data['category'] ?? ''));
    $description = trim((string)($data['description'] ?? ''));
    $portion = trim((string)($data['portion'] ?? '')) ?: 'Unidad';
    $price = requireDecimalInput($data['price'] ?? '', 'El precio', 0, 100000);
    $image = trim((string)($data['image_path'] ?? ''));
    $sourceUrl = trim((string)($data['source_url'] ?? ''));
    $available = isset($data['is_available']) ? 1 : 0;
    if ($name === '' || mb_strlen($name) > 150 || mb_strlen($japanese) > 150 || $category === '' || mb_strlen($category) > 50 || mb_strlen($portion) > 50 || mb_strlen($description) > 3000) throw new RuntimeException('Revisa nombre, categoría, precio y descripción del producto.');
    $categoryQuery = $pdo->prepare('SELECT id FROM categories WHERE id=? AND is_active=1');
    $categoryQuery->execute([$category]);
    if (!$categoryQuery->fetchColumn()) throw new RuntimeException('Selecciona una categoría activa.');
    $duplicateQuery = $pdo->prepare("SELECT id FROM dishes WHERE record_origin='live' AND category=? AND name=? AND `portion`=? AND id<>? LIMIT 1");
    $duplicateQuery->execute([$category, $name, $portion, $id]);
    if ($duplicateQuery->fetchColumn()) throw new RuntimeException('Ya existe un producto con la misma categoría, nombre y porción. Las porciones distintas se guardan como productos diferentes.');
    if ($image !== '' && !preg_match('#^(img|uploads/menu)/[A-Za-z0-9._/-]+$#', $image)) {
        if (!filter_var($image, FILTER_VALIDATE_URL) || strtolower((string)parse_url($image, PHP_URL_SCHEME)) !== 'https') throw new RuntimeException('La foto debe ser una ruta bajo img/ o un enlace https://.');
    } elseif ($image !== '' && (str_contains($image, '..') || !is_file(AYUKI_PUBLIC_DIR . '/' . $image))) {
        throw new RuntimeException('No se encontró esa imagen en el sitio.');
    }
    if ($sourceUrl !== '' && (!filter_var($sourceUrl, FILTER_VALIDATE_URL) || strtolower((string)parse_url($sourceUrl, PHP_URL_SCHEME)) !== 'https')) throw new RuntimeException('El enlace de referencia debe usar https://.');
    $priceSource = $sourceUrl !== '' ? 'instagram_post' : 'to_confirm';
    if ($id > 0) {
        $stmt = $pdo->prepare("UPDATE dishes SET name=?, japanese=?, category=?, description=?, price=?, `portion`=?, is_available=?, image_path=?, source_url=?, price_source=? WHERE id=? AND record_origin='live'");
        $stmt->execute([$name, $japanese ?: null, $category, $description ?: null, $price, $portion ?: null, $available, $image ?: null, $sourceUrl ?: null, $priceSource, $id]);
        if (!$stmt->rowCount()) {
            $check = $pdo->prepare("SELECT 1 FROM dishes WHERE id=? AND record_origin='live'");
            $check->execute([$id]);
            if (!$check->fetchColumn()) throw new RuntimeException('El producto no existe o pertenece al historial de muestra.');
        }
    } else {
        $stmt = $pdo->prepare("INSERT INTO dishes (name,japanese,category,description,price,`portion`,is_available,record_origin,image_path,price_source,source_url) VALUES (?,?,?,?,?,?,?,'live',?, ?, ?)");
        $stmt->execute([$name, $japanese ?: null, $category, $description ?: null, $price, $portion ?: null, $available, $image ?: null, $priceSource, $sourceUrl ?: null]);
    }
}

// Funciones de consulta y mutación
// Obtiene los platos activos de la base de datos principal.
function getDishes(bool $sampleOnly = false) {
    $pdo = getDbConnection();
    if ($pdo) {
        // Normalizado: alérgenos se obtienen de dish_allergens/allergens (1FN)
        $stmt = $pdo->prepare(
            "SELECT d.id, d.name, d.japanese, d.category, d.description, d.price, d.portion, d.is_available, d.is_available AS available, d.created_at, d.record_origin, d.image_path, d.price_source, d.source_url,
                    GROUP_CONCAT(a.name SEPARATOR ', ') AS allergens
             FROM dishes d
             LEFT JOIN dish_allergens da ON da.dish_id = d.id
             LEFT JOIN allergens a ON a.id = da.allergen_id
             WHERE d.record_origin = ?
             GROUP BY d.id
             ORDER BY d.category, d.id"
        );
        $stmt->execute([$sampleOnly ? 'sample' : 'live']);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    return [];
}
// Alterna la disponibilidad de un plato (disponible / agotado)
function toggleDishAvailability($id) {
    $pdo = getDbConnection();
    if (!$pdo) throw new RuntimeException('La base de datos no está disponible.');
    $stmt = $pdo->prepare("UPDATE dishes SET is_available = NOT is_available WHERE id = ? AND record_origin = 'live'");
    return $stmt->execute([$id]);
}
