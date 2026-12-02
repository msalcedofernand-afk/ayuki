-- Selecciona la base de Ayuki antes de ejecutar. Esta migración prepara
-- el registro de negocios. La aplicación aún requiere filtros por sede.
CREATE TABLE IF NOT EXISTS restaurants (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(80) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    status ENUM('preparing', 'active', 'suspended') NOT NULL DEFAULT 'preparing',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS locations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    restaurant_id INT UNSIGNED NOT NULL,
    slug VARCHAR(80) NOT NULL,
    name VARCHAR(150) NOT NULL,
    street_address VARCHAR(200),
    timezone VARCHAR(64) NOT NULL DEFAULT 'America/Lima',
    UNIQUE KEY uq_location_slug (restaurant_id, slug),
    CONSTRAINT fk_location_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS restaurant_memberships (
    restaurant_id INT UNSIGNED NOT NULL,
    admin_id INT NOT NULL,
    role ENUM('admin', 'recepcion', 'cocina', 'caja') NOT NULL,
    PRIMARY KEY (restaurant_id, admin_id),
    CONSTRAINT fk_membership_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id),
    CONSTRAINT fk_membership_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS restaurant_modules (
    restaurant_id INT UNSIGNED NOT NULL,
    module ENUM('menu', 'orders', 'reservations', 'promotions', 'reports') NOT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 0 CHECK (enabled IN (0, 1)),
    PRIMARY KEY (restaurant_id, module),
    CONSTRAINT fk_module_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

START TRANSACTION;
INSERT INTO restaurants (slug, name)
SELECT 'ayuki', restaurant_name FROM restaurant_settings WHERE id = 1
ON DUPLICATE KEY UPDATE slug = VALUES(slug);

INSERT INTO locations (restaurant_id, slug, name, street_address)
SELECT r.id, 'principal', 'Sede principal', s.street_address
FROM restaurants r JOIN restaurant_settings s ON s.id = 1
WHERE r.slug = 'ayuki'
ON DUPLICATE KEY UPDATE slug = VALUES(slug);
COMMIT;
