-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: ayuki_desarrollo
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Current Database: `ayuki_desarrollo`
--

CREATE DATABASE /*!32312 IF NOT EXISTS*/ `ayuki_desarrollo` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci */;

USE `ayuki_desarrollo`;

--
-- Table structure for table `admins`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admins` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('admin','recepcion','cocina','caja') NOT NULL DEFAULT 'admin',
  `display_name` varchar(100) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admins_user` (`user`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admins`
--


--
-- Table structure for table `allergens`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `allergens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=24 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `allergens`
--

LOCK TABLES `allergens` WRITE;
/*!40000 ALTER TABLE `allergens` DISABLE KEYS */;
INSERT INTO `allergens` VALUES (9,'Crustáceos'),(6,'Gluten'),(5,'Lácteos'),(1,'Pescado'),(2,'Sésamo'),(3,'Soja');
/*!40000 ALTER TABLE `allergens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `categories`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `categories` (
  `id` varchar(50) NOT NULL,
  `name` varchar(100) NOT NULL,
  `japanese_name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `categories`
--

LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
INSERT INTO `categories` VALUES ('alitas','Alitas','???','Alitas con sabores de la casa.',1),('bebidas','Sakes & C?cteles de Autor','??????','Sakes Junmai Daiginjo y cocteler?a con destilados japoneses.',1),('combos','Combos','???','Combos para compartir.',1),('entradas','Entradas & Otsumami','??','Bocados fr?os y calientes con balance umami y acidez.',1),('fuertes','Platos Fuertes & Robata','???????','Cortes nobles sellados al carb?n Binchotan a 900?C.',1),('makis','Makis de Autor','????','Rolls contempor?neos con pesca salvaje y vinagre Akazu.',1),('postres','Postres & Wagashi','??','Elaboraciones delicadas con matcha de Uji y chirimoya local.',1);
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customers`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `customers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `record_origin` enum('live','sample') NOT NULL DEFAULT 'live',
  PRIMARY KEY (`id`),
  KEY `idx_customer_phone` (`phone`),
  KEY `idx_customer_email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customers`
--


--
-- Table structure for table `delivery_zones`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `delivery_zones` (
  `id` smallint(5) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `delivery_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `minimum_order` decimal(10,2) NOT NULL DEFAULT 0.00,
  `estimated_minutes` smallint(5) unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_delivery_zone_name` (`name`),
  CONSTRAINT `chk_delivery_fee` CHECK (`delivery_fee` >= 0),
  CONSTRAINT `chk_delivery_minimum` CHECK (`minimum_order` >= 0)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `delivery_zones`
--

LOCK TABLES `delivery_zones` WRITE;
/*!40000 ALTER TABLE `delivery_zones` DISABLE KEYS */;
INSERT INTO `delivery_zones` VALUES (1,'Chiclayo Centro / Cercado',5.00,25.00,35,1),(2,'Santa Victoria / San Eduardo',6.00,25.00,35,1),(3,'La Victoria / J. L. Ortiz',8.00,30.00,45,1),(4,'Pimentel',12.00,45.00,50,1);
/*!40000 ALTER TABLE `delivery_zones` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `dining_areas`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `dining_areas` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `record_origin` enum('live','sample') NOT NULL DEFAULT 'live',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_dining_area_origin_name` (`record_origin`,`name`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `dining_areas`
--

LOCK TABLES `dining_areas` WRITE;
/*!40000 ALTER TABLE `dining_areas` DISABLE KEYS */;
INSERT INTO `dining_areas` VALUES (1,'Barra Omakase',1,'sample','2026-11-25 15:12:18'),(2,'Terraza Zen',1,'sample','2026-11-25 15:12:18'),(3,'Salón Principal',1,'sample','2026-11-25 15:12:18'),(4,'Tatami Privado',1,'sample','2026-11-25 15:12:18'),(9,'Salón Principal',1,'live','2026-11-25 15:12:19'),(10,'Terraza Nikkei',1,'live','2026-11-25 15:12:19'),(11,'Barra Omakase',1,'live','2026-11-25 15:12:19');
/*!40000 ALTER TABLE `dining_areas` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `dish_allergens`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `dish_allergens` (
  `dish_id` int(11) NOT NULL,
  `allergen_id` int(11) NOT NULL,
  PRIMARY KEY (`dish_id`,`allergen_id`),
  KEY `allergen_id` (`allergen_id`),
  CONSTRAINT `dish_allergens_ibfk_1` FOREIGN KEY (`dish_id`) REFERENCES `dishes` (`id`),
  CONSTRAINT `dish_allergens_ibfk_2` FOREIGN KEY (`allergen_id`) REFERENCES `allergens` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `dish_allergens`
--

LOCK TABLES `dish_allergens` WRITE;
/*!40000 ALTER TABLE `dish_allergens` DISABLE KEYS */;
INSERT INTO `dish_allergens` VALUES (1,1),(1,2),(1,3),(2,3),(2,5),(3,2),(3,3),(3,6),(4,1),(4,3),(4,5),(4,6),(4,9),(5,1),(5,5),(5,6),(5,9),(6,1),(6,3),(7,3),(8,1),(8,3),(10,5),(11,1),(11,2),(11,3),(11,6),(12,2),(12,3),(12,6),(13,2),(13,3),(13,6);
/*!40000 ALTER TABLE `dish_allergens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `dishes`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `dishes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `japanese` varchar(150) DEFAULT NULL,
  `category` varchar(50) NOT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(10,2) NOT NULL,
  `portion` varchar(50) NOT NULL DEFAULT 'Unidad',
  `is_available` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `record_origin` enum('live','sample') NOT NULL DEFAULT 'sample',
  `image_path` varchar(255) DEFAULT NULL,
  `price_source` enum('instagram_post','to_confirm','legacy_sample') NOT NULL DEFAULT 'legacy_sample',
  `source_url` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_dish_variant_identity` (`record_origin`,`category`,`name`,`portion`),
  KEY `fk_dishes_category` (`category`),
  KEY `idx_live_menu` (`record_origin`,`is_available`,`category`),
  CONSTRAINT `fk_dishes_category` FOREIGN KEY (`category`) REFERENCES `categories` (`id`),
  CONSTRAINT `chk_dish_price_nonnegative` CHECK (`price` >= 0)
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `dishes`
--

LOCK TABLES `dishes` WRITE;
/*!40000 ALTER TABLE `dishes` DISABLE KEYS */;
INSERT INTO `dishes` VALUES (1,'Tartar de Atún Bluefin con Palta & Nori Crocante','?????????','entradas','Ventresca y lomo de atún rojo de profundidad, palta fuerte de Casma, emulsión ponzu de yuzu y crocante de nori.',48.00,'160 g',1,'2026-10-05 21:11:09','live',NULL,'legacy_sample',NULL),(2,'Edamame Trufado con Flor de Sal de Maras','??????','entradas','Vainas tiernas de soja salteadas con mantequilla clarificada, esencia de trufa blanca y sal rosada de Maras.',26.00,'200 g',1,'2026-10-05 21:11:09','live',NULL,'legacy_sample',NULL),(3,'Gyozas de Wagyu & Shiitake al Carbón','????????','entradas','Masa artesanal rellena de buey Wagyu picado a cuchillo, setas shiitake braseadas y salsa tártara nikkei.',42.00,'5 unidades',0,'2026-10-05 21:11:09','sample',NULL,'legacy_sample',NULL),(4,'Ayuki Signature Dragon Roll','?????????','makis','Langostino tigre al panko y queso crema, coronado con anguila soasada al kabayaki, palta y tobiko dorado.',58.00,'8 cortes',0,'2026-10-05 21:11:09','sample',NULL,'legacy_sample',NULL),(5,'Truffle Salmon Acevichado Roll','??????????','makis','Palta y langostino al panko, cubierto con salmón sopleteado al carbón, salsa acevichada de ají amarillo y trufa negra.',52.00,'8 cortes',0,'2026-10-05 21:11:09','sample',NULL,'legacy_sample',NULL),(6,'Otoro Caviar Roll Imperial','???????????','makis','Ventresca grasa de atún rojo Otoro con negi fino, caviar Oscietra Imperial y láminas de oro comestible de Kioto.',78.00,'6 cortes',0,'2026-10-05 21:11:09','sample',NULL,'legacy_sample',NULL),(7,'Robatayaki Wagyu A5 de Kagoshima','?????A5??????','fuertes','Solomillo de auténtico buey Wagyu japonés grado A5 cocinado al carbón Binchotan con pimientos shishito.',145.00,'180 g',0,'2026-10-05 21:11:09','sample',NULL,'legacy_sample',NULL),(8,'Bacalao Negro con Miso Saikyo Gratinado','???????','fuertes','Lomo de bacalao negro macerado 48 horas en pasta de miso blanco Saikyo de Kioto, glaseado lentamente a la robata.',88.00,'220 g',0,'2026-10-05 21:11:09','sample',NULL,'legacy_sample',NULL),(9,'Dassai 23 Junmai Daiginjo (Copa)','?? ??????','bebidas','La cumbre del sake japonés de Niigata: arroz Yamada Nishiki pulido al 23%. Aromas a melocotón blanco.',65.00,'Copa 120 ml',0,'2026-10-05 21:11:09','sample',NULL,'legacy_sample',NULL),(10,'Té Matcha Ceremonial de Uji & Mochi Artesanal','??? ?????','postres','Matcha de primera cosecha batido en chawan tradicional, acompañado de mochi relleno de chirimoya.',28.00,'Servicio individual',0,'2026-10-05 21:11:09','sample',NULL,'legacy_sample',NULL),(11,'Combo makis, alitas y bebida','???????????','combos','30 makis, 6 alitas y una bebida. Confirma sabores y disponibilidad por WhatsApp.',50.00,'30 makis · 6 alitas · 1 bebida',1,'2026-11-25 15:12:18','live','img/ayuki-makis-2.jpg','instagram_post','https://www.instagram.com/ayuki_cix/'),(12,'Alitas · 6 unidades','??? 6?','alitas','Sabores publicados: acevichada, karaage, teriyaki y maracuyá picante. Confirma disponibilidad.',24.90,'6 unidades',1,'2026-11-25 15:12:18','live','img/ayuki-gyozas-2.jpg','instagram_post','https://www.instagram.com/ayuki_cix/'),(13,'Alitas · 8 unidades','??? 8?','alitas','Sabores publicados: acevichada, karaage, teriyaki y maracuyá picante. Confirma disponibilidad.',26.90,'8 unidades',1,'2026-11-25 15:12:18','live','img/ayuki-gyozas-3.jpg','instagram_post','https://www.instagram.com/ayuki_cix/');
/*!40000 ALTER TABLE `dishes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `idempotency_keys`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `idempotency_keys` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `scope` enum('order','reservation') NOT NULL,
  `request_key` char(32) NOT NULL,
  `payload_hash` char(64) NOT NULL,
  `state` enum('processing','done') NOT NULL DEFAULT 'processing',
  `resource_id` varchar(50) DEFAULT NULL,
  `response_json` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_idem_scope_key` (`scope`,`request_key`)
) ENGINE=InnoDB AUTO_INCREMENT=329 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `idempotency_keys`
--


--
-- Table structure for table `order_items`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `order_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` varchar(50) NOT NULL,
  `dish_id` int(11) DEFAULT NULL,
  `item_name_snapshot` varchar(150) NOT NULL,
  `quantity` smallint(5) unsigned NOT NULL,
  `unit_price` decimal(10,2) NOT NULL,
  `line_total` decimal(12,2) GENERATED ALWAYS AS (`quantity` * `unit_price`) STORED,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_order_items_order` (`order_id`),
  KEY `idx_order_items_dish` (`dish_id`),
  CONSTRAINT `fk_order_item_dish` FOREIGN KEY (`dish_id`) REFERENCES `dishes` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_order_item_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_order_item_quantity` CHECK (`quantity` > 0),
  CONSTRAINT `chk_order_item_price` CHECK (`unit_price` >= 0)
) ENGINE=InnoDB AUTO_INCREMENT=49 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `order_items`
--


--
-- Table structure for table `order_promotions`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `order_promotions` (
  `order_id` varchar(50) NOT NULL,
  `promotion_id` int(11) NOT NULL,
  `registration_id` int(11) NOT NULL,
  `promotion_code_snapshot` varchar(40) NOT NULL,
  `percent` decimal(5,2) NOT NULL,
  `eligible_subtotal` decimal(10,2) NOT NULL DEFAULT 0.00,
  `discount_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`order_id`),
  UNIQUE KEY `uq_order_promotion_redemption` (`promotion_id`,`registration_id`),
  KEY `fk_order_promo_registration` (`registration_id`),
  CONSTRAINT `fk_order_promo_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_order_promo_promotion` FOREIGN KEY (`promotion_id`) REFERENCES `promotions` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_order_promo_registration` FOREIGN KEY (`registration_id`) REFERENCES `promotion_registrations` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `chk_order_promo_percent` CHECK (`percent` > 0 and `percent` <= 100),
  CONSTRAINT `chk_order_promo_discount` CHECK (`discount_amount` >= 0 and `discount_amount` <= `eligible_subtotal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `order_promotions`
--


--
-- Table structure for table `order_status_events`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `order_status_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` varchar(50) NOT NULL,
  `from_status` enum('received','confirmed','preparing','ready','out_for_delivery','delivered','cancelled','rejected') DEFAULT NULL,
  `to_status` enum('received','confirmed','preparing','ready','out_for_delivery','delivered','cancelled','rejected') NOT NULL,
  `changed_by` varchar(50) DEFAULT NULL,
  `note` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_order_events_order_date` (`order_id`,`created_at`),
  CONSTRAINT `fk_order_event_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=85 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `order_status_events`
--


--
-- Table structure for table `orders`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `orders` (
  `id` varchar(50) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `recipient_name` varchar(150) NOT NULL,
  `recipient_phone` varchar(50) NOT NULL,
  `delivery_zone_id` smallint(5) unsigned DEFAULT NULL,
  `delivery_zone_snapshot` varchar(100) DEFAULT NULL,
  `delivery_address` varchar(255) NOT NULL,
  `delivery_reference` varchar(255) DEFAULT NULL,
  `requested_for` datetime NOT NULL,
  `source` enum('web','whatsapp','phone','instagram','staff') NOT NULL DEFAULT 'whatsapp',
  `status` enum('received','confirmed','preparing','ready','out_for_delivery','delivered','cancelled','rejected') NOT NULL DEFAULT 'received',
  `payment_status` enum('pending','partially_paid','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  `subtotal` decimal(10,2) NOT NULL DEFAULT 0.00,
  `delivery_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `discount_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `record_origin` enum('live','sample') NOT NULL DEFAULT 'live',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_orders_schedule` (`record_origin`,`requested_for`,`status`),
  KEY `idx_orders_customer_date` (`customer_id`,`created_at`),
  KEY `idx_orders_zone_status` (`delivery_zone_id`,`status`),
  CONSTRAINT `fk_order_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_order_delivery_zone` FOREIGN KEY (`delivery_zone_id`) REFERENCES `delivery_zones` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `chk_order_subtotal` CHECK (`subtotal` >= 0),
  CONSTRAINT `chk_order_delivery_fee` CHECK (`delivery_fee` >= 0),
  CONSTRAINT `chk_order_discount` CHECK (`discount_amount` >= 0 and `discount_amount` <= `subtotal`),
  CONSTRAINT `chk_order_total` CHECK (`total_amount` = `subtotal` + `delivery_fee` - `discount_amount`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `orders`
--


--
-- Table structure for table `payments`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` varchar(50) DEFAULT NULL,
  `reservation_id` varchar(50) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `method` enum('yape','plin','card','cash') DEFAULT NULL,
  `proof_image` varchar(255) DEFAULT NULL,
  `status` enum('pending','paid','failed','refunded','voided') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_payments_reservation` (`reservation_id`),
  KEY `idx_payment_order` (`order_id`),
  CONSTRAINT `fk_payment_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_payments_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`),
  CONSTRAINT `chk_payment_amount_nonnegative` CHECK (`amount` >= 0),
  CONSTRAINT `chk_payment_single_target` CHECK ((`order_id` IS NULL) <> (`reservation_id` IS NULL))
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payments`
--


--
-- Table structure for table `promotion_registrations`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `promotion_registrations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) DEFAULT NULL,
  `email` varchar(150) NOT NULL,
  `name` varchar(150) NOT NULL,
  `registered_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  KEY `idx_promotion_registration_customer` (`customer_id`),
  CONSTRAINT `fk_promotion_registration_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `promotion_registrations`
--


--
-- Table structure for table `promotions`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `promotions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(40) NOT NULL,
  `percent` decimal(5,2) NOT NULL CHECK (`percent` > 0 and `percent` <= 100),
  `advance_days` int(11) NOT NULL CHECK (`advance_days` >= 0),
  `active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `promotions`
--

LOCK TABLES `promotions` WRITE;
/*!40000 ALTER TABLE `promotions` DISABLE KEYS */;
INSERT INTO `promotions` VALUES (1,'BIENVENIDA',5.00,0,1);
/*!40000 ALTER TABLE `promotions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reserva_platos_legacy_archive`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reserva_platos_legacy_archive` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `reservation_id` varchar(50) DEFAULT NULL,
  `dish_id` int(11) DEFAULT NULL,
  `cantidad` int(11) DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `reservation_id` (`reservation_id`),
  KEY `dish_id` (`dish_id`),
  CONSTRAINT `reserva_platos_legacy_archive_ibfk_1` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`),
  CONSTRAINT `reserva_platos_legacy_archive_ibfk_2` FOREIGN KEY (`dish_id`) REFERENCES `dishes` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reserva_platos_legacy_archive`
--


--
-- Table structure for table `reservation_items`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reservation_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reservation_id` varchar(50) NOT NULL,
  `dish_id` int(11) DEFAULT NULL,
  `item_name_snapshot` varchar(150) NOT NULL,
  `quantity` smallint(5) unsigned NOT NULL,
  `unit_price` decimal(10,2) NOT NULL,
  `price_source` enum('captured','estimated_legacy') NOT NULL DEFAULT 'captured',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_reservation_items_reservation` (`reservation_id`),
  KEY `idx_reservation_items_dish` (`dish_id`),
  CONSTRAINT `fk_res_item_dish` FOREIGN KEY (`dish_id`) REFERENCES `dishes` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_res_item_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_res_item_quantity` CHECK (`quantity` > 0),
  CONSTRAINT `chk_res_item_price` CHECK (`unit_price` >= 0)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservation_items`
--


--
-- Table structure for table `reservation_promotions`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reservation_promotions` (
  `reservation_id` varchar(50) NOT NULL,
  `promotion_id` int(11) NOT NULL,
  `registration_id` int(11) NOT NULL,
  `percent` decimal(5,2) NOT NULL,
  `advance_days` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`reservation_id`),
  UNIQUE KEY `one_use` (`promotion_id`,`registration_id`),
  KEY `registration_id` (`registration_id`),
  CONSTRAINT `reservation_promotions_ibfk_1` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`),
  CONSTRAINT `reservation_promotions_ibfk_2` FOREIGN KEY (`promotion_id`) REFERENCES `promotions` (`id`),
  CONSTRAINT `reservation_promotions_ibfk_3` FOREIGN KEY (`registration_id`) REFERENCES `promotion_registrations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservation_promotions`
--


--
-- Table structure for table `reservation_status_events`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reservation_status_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reservation_id` varchar(50) NOT NULL,
  `from_status` enum('pending','confirmed','seated','completed','cancelled') DEFAULT NULL,
  `to_status` enum('pending','confirmed','seated','completed','cancelled') NOT NULL,
  `changed_by` varchar(50) DEFAULT NULL,
  `note` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_reservation_events_date` (`reservation_id`,`created_at`),
  CONSTRAINT `fk_reservation_event_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=72 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservation_status_events`
--


--
-- Table structure for table `reservation_table_assignments`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reservation_table_assignments` (
  `reservation_id` varchar(50) NOT NULL,
  `table_id` int(11) NOT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `assigned_by` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`reservation_id`,`table_id`),
  KEY `idx_assignment_table` (`table_id`,`reservation_id`),
  CONSTRAINT `fk_assignment_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_assignment_table` FOREIGN KEY (`table_id`) REFERENCES `tables` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservation_table_assignments`
--


--
-- Table structure for table `reservations`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reservations` (
  `id` varchar(50) NOT NULL,
  `customer_name` varchar(150) NOT NULL,
  `phone` varchar(50) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `guests` smallint(5) unsigned NOT NULL DEFAULT 2,
  `date` date NOT NULL,
  `time` time NOT NULL,
  `duration_minutes` smallint(5) unsigned NOT NULL DEFAULT 120,
  `zone` varchar(50) NOT NULL DEFAULT 'Barra Omakase',
  `status` enum('pending','confirmed','seated','completed','cancelled') NOT NULL DEFAULT 'pending',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `customer_id` int(11) DEFAULT NULL,
  `area_id` int(10) unsigned DEFAULT NULL,
  `record_origin` enum('live','sample') NOT NULL DEFAULT 'live',
  PRIMARY KEY (`id`),
  KEY `fk_res_customer` (`customer_id`),
  KEY `idx_reservation_schedule` (`date`,`time`,`status`),
  KEY `idx_reservation_area_schedule` (`area_id`,`date`,`time`,`status`),
  KEY `idx_reservation_customer_date` (`customer_id`,`date`),
  CONSTRAINT `fk_res_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  CONSTRAINT `fk_reservation_dining_area` FOREIGN KEY (`area_id`) REFERENCES `dining_areas` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `chk_reservation_guests_positive` CHECK (`guests` > 0),
  CONSTRAINT `chk_reservation_duration` CHECK (`duration_minutes` between 15 and 600)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservations`
--


--
-- Table structure for table `restaurant_settings`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `restaurant_settings` (
  `id` tinyint(3) unsigned NOT NULL,
  `restaurant_name` varchar(150) NOT NULL,
  `street_address` varchar(200) DEFAULT NULL,
  `locality` varchar(80) NOT NULL,
  `region` varchar(80) DEFAULT NULL,
  `country_code` char(2) NOT NULL DEFAULT 'PE',
  `phone` varchar(50) DEFAULT NULL,
  `whatsapp_number` varchar(20) DEFAULT NULL,
  `public_email` varchar(150) DEFAULT NULL,
  `instagram_url` varchar(255) DEFAULT NULL,
  `map_url` varchar(500) DEFAULT NULL,
  `opening_hours` text DEFAULT NULL,
  `reservation_policy` text DEFAULT NULL,
  `delivery_note` text DEFAULT NULL,
  `web_orders_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `web_reservations_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `updated_by` varchar(50) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `reservation_schedule` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `chk_restaurant_settings_singleton` CHECK (`id` = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `restaurant_settings`
--

LOCK TABLES `restaurant_settings` WRITE;
/*!40000 ALTER TABLE `restaurant_settings` DISABLE KEYS */;
INSERT INTO `restaurant_settings` VALUES (1,'Ayuki Japanese Fusion Food','Chiclayo, Lambayeque','Chiclayo','Lambayeque','PE','+51 981 229 538','51981229538',NULL,'https://www.instagram.com/ayuki_cix/','https://www.google.com/maps/search/?api=1&query=Ayuki+Japanese+Fusion+Food+Chiclayo+Peru','Martes a domingo: 6:30 p. m. – 10:30 p. m.','Las solicitudes quedan pendientes hasta que el personal confirme la reserva.','Consulta cobertura, tarifa y tiempo estimado por WhatsApp.',1,1,'admin','2026-12-02 13:17:12','{\"lead_minutes\":0,\"days\":{\"mon\":{\"open\":\"12:00\",\"close\":\"23:00\"},\"tue\":{\"open\":\"12:00\",\"close\":\"23:00\"},\"wed\":{\"open\":\"12:00\",\"close\":\"23:00\"},\"thu\":{\"open\":\"12:00\",\"close\":\"23:00\"},\"fri\":{\"open\":\"12:00\",\"close\":\"23:00\"},\"sat\":{\"open\":\"12:00\",\"close\":\"23:00\"},\"sun\":{\"open\":\"12:00\",\"close\":\"23:00\"}}}');
/*!40000 ALTER TABLE `restaurant_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `schema_migrations`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `schema_migrations` (
  `version` varchar(40) NOT NULL,
  `applied_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `description` varchar(255) NOT NULL,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `schema_migrations`
--

LOCK TABLES `schema_migrations` WRITE;
/*!40000 ALTER TABLE `schema_migrations` DISABLE KEYS */;
INSERT INTO `schema_migrations` VALUES ('002-normalize-delivery','2026-11-25 15:12:18','Clientes enlazados, cat?logo real, pedidos delivery, pagos, promociones y auditor?a de estados'),('004-dine-in-reservations','2026-11-25 15:12:18','?reas, capacidad, reservas presenciales, asignaci?n de mesas y eventos de estado'),('006-admin-settings','2026-11-25 15:12:19','Configuraci?n p?blica y operativa editable desde el panel'),('007-demo-records','2026-11-25 15:12:19','Registros ficticios persistidos y segregados para previsualizar el panel'),('008-catalog-identity','2026-11-25 15:12:19','Identidad ?nica por categor?a, producto y porci?n; archivo del detalle de reserva anterior'),('009-web-services-and-channels','2026-11-25 15:12:19','Interruptores de reservas/pedidos web y configuraci?n inicial de zonas y mesas en vivo'),('010-subaccounts-and-fixes','2026-11-25 15:12:19','Subcuentas por rol (admin, recepcion, cocina, caja), restauraci?n de precios/kanji y limpieza de sample'),('011-db-hygiene-and-collation','2026-11-25 15:12:20','Higiene de datos QA/sample, ?ndice ?nico en admins.user y unificaci?n utf8mb4_unicode_ci'),('012-allergens-promos-and-settings','2026-11-25 15:12:21','Al?rgenos en platos live, activaci?n de promoci?n BIENVENIDA y enlace de mapa'),('013-idempotency-keys','2026-12-02 04:53:46','Claves de solicitud persistentes para pedidos y reservas'),('014-reservation-schedule','2026-12-02 07:08:46','Horario estructurado y antelaci├│n para reservas web');
/*!40000 ALTER TABLE `schema_migrations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tables`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tables` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `table_number` smallint(5) unsigned NOT NULL,
  `area_id` int(10) unsigned NOT NULL,
  `zone` varchar(50) DEFAULT NULL,
  `seats` smallint(5) unsigned NOT NULL,
  `status` enum('free','occupied','reserved','out_of_service') NOT NULL DEFAULT 'free',
  `record_origin` enum('live','sample') NOT NULL DEFAULT 'sample',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_table_area_number` (`area_id`,`record_origin`,`table_number`),
  KEY `idx_table_area_status` (`area_id`,`record_origin`,`status`),
  CONSTRAINT `fk_table_dining_area` FOREIGN KEY (`area_id`) REFERENCES `dining_areas` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `chk_table_seats_positive` CHECK (`seats` > 0)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tables`
--

LOCK TABLES `tables` WRITE;
/*!40000 ALTER TABLE `tables` DISABLE KEYS */;
INSERT INTO `tables` VALUES (1,1,3,'Sal?n Principal',4,'free','sample'),(2,2,3,'Sal?n Principal',2,'free','sample'),(3,3,4,'Tatami Privado',6,'free','sample'),(4,4,1,'Barra Omakase',2,'free','sample'),(5,5,2,'Terraza Zen',4,'free','sample'),(6,1,9,'Sal?n Principal',4,'free','live'),(7,2,9,'Sal?n Principal',4,'free','live'),(8,3,9,'Sal?n Principal',6,'free','live'),(9,4,10,'Terraza Nikkei',4,'free','live'),(10,5,10,'Terraza Nikkei',4,'free','live'),(11,6,11,'Barra Omakase',2,'free','live'),(12,7,11,'Barra Omakase',2,'free','live');
/*!40000 ALTER TABLE `tables` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `usuarios`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `usuarios` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(191) NOT NULL,
  `password` varchar(255) NOT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_usuarios_email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=25 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `usuarios`
--


--
-- Dumping routines for database 'ayuki_desarrollo'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-02  9:05:31
