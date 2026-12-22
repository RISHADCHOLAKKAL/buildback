-- BuildBack Complete Single-File SQL Installer (Combined Schema + Seed Data)
CREATE DATABASE IF NOT EXISTS `buildback` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `buildback`;
/*M!999999\- enable the sandbox mode */ 
-- MariaDB dump 10.19  Distrib 10.11.20-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: buildback
-- ------------------------------------------------------
-- Server version	10.11.20-MariaDB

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
-- Table structure for table `categories`
--

DROP TABLE IF EXISTS `categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `categories` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `slug` varchar(120) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `icon` varchar(60) DEFAULT 'box',
  `default_unit` varchar(40) DEFAULT 'Units',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_name` (`name`),
  UNIQUE KEY `uq_categories_slug` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `categories`
--

LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
INSERT INTO `categories` VALUES
(1,'Bricks','bricks','Clay, fly-ash, and concrete building bricks','brick','Pieces',1,1,'2026-12-16 20:30:52'),
(2,'Cement','cement','OPC, PPC, and white cement bags','layers','Bags',1,2,'2026-12-16 20:30:52'),
(3,'Tiles','tiles','Ceramic, vitrified, and stone floor/wall tiles','grid','Sq.Ft',1,3,'2026-12-16 20:30:52'),
(4,'Steel','steel','TMT bars, structural beams, rods, and channels','wrench','Kg',1,4,'2026-12-16 20:30:52'),
(5,'Sand','sand','River sand, M-sand, and plastering sand','mountain','Tons',1,5,'2026-12-16 20:30:52'),
(6,'Gravel','gravel','Crushed aggregate, ballast, and stone chips','gem','Tons',1,6,'2026-12-16 20:30:52'),
(7,'Wood','wood','Timber planks, plywood sheets, and shuttering wood','trees','Pieces',1,7,'2026-12-16 20:30:52'),
(8,'Pipes','pipes','PVC, UPVC, GI, and HDPE plumbing/drainage pipes','cylinder','Pieces',1,8,'2026-12-16 20:30:52'),
(9,'Doors','doors','Flush, teak, UPVC, and steel doors with frames','door','Units',1,9,'2026-12-16 20:30:52'),
(10,'Windows','windows','UPVC, aluminum, and wooden window frames','window','Units',1,10,'2026-12-16 20:30:52'),
(11,'Electrical Materials','electrical-materials','Cables, conduits, switches, and distribution boards','zap','Units',1,11,'2026-12-16 20:30:52'),
(12,'Plumbing Materials','plumbing-materials','Valves, taps, tanks, fittings, and sanitaryware','droplet','Units',1,12,'2026-12-16 20:30:52'),
(13,'Roofing Materials','roofing-materials','Metal sheets, polycarbonate panels, and clay roof tiles','home','Sheets',1,13,'2026-12-16 20:30:52'),
(14,'Other Construction Materials','other-construction-materials','Scaffolding, glass panels, paints, and adhesives','package','Units',1,14,'2026-12-16 20:30:52');
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `complaints`
--

DROP TABLE IF EXISTS `complaints`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `complaints` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `reporter_id` int(10) unsigned NOT NULL,
  `complaint_type` enum('listing_report','user_complaint','transport_issue','platform_issue') NOT NULL,
  `material_id` int(10) unsigned DEFAULT NULL,
  `reported_user_id` int(10) unsigned DEFAULT NULL,
  `reason` varchar(120) NOT NULL,
  `subject` varchar(180) NOT NULL,
  `description` text NOT NULL,
  `evidence_file` varchar(255) DEFAULT NULL,
  `status` enum('Open','Under Review','Resolved','Dismissed') NOT NULL DEFAULT 'Open',
  `admin_notes` text DEFAULT NULL,
  `resolved_by` int(10) unsigned DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_comp_reporter` (`reporter_id`),
  KEY `fk_comp_mat` (`material_id`),
  KEY `fk_comp_reported` (`reported_user_id`),
  KEY `fk_comp_resolver` (`resolved_by`),
  KEY `idx_comp_status` (`status`,`complaint_type`),
  CONSTRAINT `fk_comp_mat` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_comp_reported` FOREIGN KEY (`reported_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_comp_reporter` FOREIGN KEY (`reporter_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_comp_resolver` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `complaints`
--

LOCK TABLES `complaints` WRITE;
/*!40000 ALTER TABLE `complaints` DISABLE KEYS */;
INSERT INTO `complaints` VALUES
(1,2,'user_complaint',NULL,NULL,'fef','dsfse','fese s','uploads/complaints/b5d3720f6973c107482544fa_1797840809.webp','Dismissed','its not a problem',1,'2026-12-22 22:21:22','2026-12-21 13:43:29','2026-12-22 22:21:22');
/*!40000 ALTER TABLE `complaints` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `conversations`
--

DROP TABLE IF EXISTS `conversations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `conversations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `conversation_type` enum('material','transport') NOT NULL DEFAULT 'material',
  `material_id` int(10) unsigned DEFAULT NULL,
  `booking_id` int(10) unsigned DEFAULT NULL,
  `buyer_id` int(10) unsigned NOT NULL,
  `seller_id` int(10) unsigned NOT NULL,
  `last_message_at` datetime NOT NULL DEFAULT current_timestamp(),
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_conv_mat_buyer_seller` (`material_id`,`buyer_id`,`seller_id`),
  UNIQUE KEY `uq_conv_booking_users` (`booking_id`,`buyer_id`,`seller_id`),
  KEY `fk_conv_buyer` (`buyer_id`),
  KEY `fk_conv_seller` (`seller_id`),
  KEY `idx_conv_last_msg` (`last_message_at`),
  CONSTRAINT `fk_conv_booking` FOREIGN KEY (`booking_id`) REFERENCES `transport_bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_conv_buyer` FOREIGN KEY (`buyer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_conv_material` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_conv_seller` FOREIGN KEY (`seller_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `conversations`
--

LOCK TABLES `conversations` WRITE;
/*!40000 ALTER TABLE `conversations` DISABLE KEYS */;
INSERT INTO `conversations` VALUES
(1,'material',5,NULL,3,2,'2026-12-17 20:43:22','2026-12-17 20:43:11'),
(2,'material',16,NULL,3,2,'2026-12-17 20:57:40','2026-12-17 20:57:40'),
(3,'material',19,NULL,11,10,'2026-12-21 11:45:25','2026-12-21 11:39:16'),
(4,'material',20,NULL,3,2,'2026-12-21 12:22:31','2026-12-21 12:21:49'),
(5,'material',1,NULL,3,2,'2026-12-21 12:33:26','2026-12-21 12:32:17'),
(6,'material',22,NULL,3,2,'2026-12-21 12:50:12','2026-12-21 12:49:50'),
(7,'material',24,NULL,3,2,'2026-12-21 14:58:06','2026-12-21 14:57:46');
/*!40000 ALTER TABLE `conversations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `drivers`
--

DROP TABLE IF EXISTS `drivers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `drivers` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `license_number` varchar(80) NOT NULL,
  `license_expiry` date DEFAULT NULL,
  `vehicle_type` enum('Lorry','Mini Truck','Pickup Van','Tipper','Tractor','Other') NOT NULL,
  `vehicle_registration` varchar(50) NOT NULL,
  `vehicle_capacity` varchar(60) NOT NULL,
  `vehicle_images` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`vehicle_images`)),
  `base_rate` decimal(10,2) DEFAULT NULL,
  `service_area` varchar(150) DEFAULT NULL,
  `availability_status` enum('Available','Busy','Offline') NOT NULL DEFAULT 'Available',
  `rating_avg` decimal(3,2) NOT NULL DEFAULT 0.00,
  `total_deliveries` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_driver_user` (`user_id`),
  UNIQUE KEY `uq_driver_reg` (`vehicle_registration`),
  KEY `idx_driver_avail` (`availability_status`,`vehicle_type`),
  CONSTRAINT `fk_driver_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `drivers`
--

LOCK TABLES `drivers` WRITE;
/*!40000 ALTER TABLE `drivers` DISABLE KEYS */;
INSERT INTO `drivers` VALUES
(1,5,'KA01-2021-889123','2029-08-31','Tipper','KA-01-MG-4521','6 Tons','[]',1200.00,'Bengaluru Metro & Whitefield','Available',2.33,28,'2026-12-16 20:30:53','2026-12-21 15:30:13'),
(2,6,'MH12-2020-445512','2028-11-15','Mini Truck','MH-12-PQ-7810','2.5 Tons','[]',850.00,'Pune & Pimpri-Chinchwad','Available',4.65,16,'2026-12-16 20:30:53','2026-12-16 20:30:53'),
(3,9,'kl1200002287','2039-10-18','Tractor','KL73B3333','4','[\"uploads\\/vehicles\\/0625a4ed0fe8534cc7a49e6e_1797830136.jpg\"]',1000.00,'wayanad, sulthan bathery','Available',4.00,2,'2026-12-21 10:45:36','2026-12-21 11:51:16');
/*!40000 ALTER TABLE `drivers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `favorites`
--

DROP TABLE IF EXISTS `favorites`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `favorites` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `material_id` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fav_user_material` (`user_id`,`material_id`),
  KEY `fk_fav_material` (`material_id`),
  CONSTRAINT `fk_fav_material` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fav_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `favorites`
--

LOCK TABLES `favorites` WRITE;
/*!40000 ALTER TABLE `favorites` DISABLE KEYS */;
INSERT INTO `favorites` VALUES
(1,3,1,'2026-12-17 20:45:12'),
(3,11,4,'2026-12-21 11:35:56'),
(4,2,24,'2026-12-21 14:53:43'),
(5,3,21,'2026-12-21 15:31:11');
/*!40000 ALTER TABLE `favorites` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `material_images`
--

DROP TABLE IF EXISTS `material_images`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `material_images` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `material_id` int(10) unsigned NOT NULL,
  `image_path` varchar(255) NOT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_mat_img_primary` (`material_id`,`is_primary`),
  CONSTRAINT `fk_mat_img_material` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=27 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `material_images`
--

LOCK TABLES `material_images` WRITE;
/*!40000 ALTER TABLE `material_images` DISABLE KEYS */;
INSERT INTO `material_images` VALUES
(1,1,'uploads/materials/seed_mat_1.jpg',1,0,'2026-12-16 20:30:53'),
(2,2,'uploads/materials/seed_mat_2.jpg',1,0,'2026-12-16 20:30:53'),
(3,3,'uploads/materials/seed_mat_3.jpg',1,0,'2026-12-16 20:30:53'),
(4,4,'uploads/materials/seed_mat_4.jpg',1,0,'2026-12-16 20:30:53'),
(5,5,'uploads/materials/seed_mat_5.jpg',1,0,'2026-12-16 20:30:53'),
(6,6,'uploads/materials/seed_mat_6.jpg',1,0,'2026-12-16 20:30:53'),
(7,7,'uploads/materials/seed_mat_7.jpg',1,0,'2026-12-16 20:30:53'),
(8,8,'uploads/materials/seed_mat_8.jpg',1,0,'2026-12-16 20:30:53'),
(9,9,'uploads/materials/seed_mat_9.jpg',1,0,'2026-12-16 20:30:53'),
(10,10,'uploads/materials/seed_mat_10.jpg',1,0,'2026-12-16 20:30:53'),
(11,11,'uploads/materials/seed_mat_11.jpg',1,0,'2026-12-16 20:30:53'),
(12,12,'uploads/materials/seed_mat_12.jpg',1,0,'2026-12-16 20:30:53'),
(13,13,'uploads/materials/seed_mat_13.jpg',1,0,'2026-12-16 20:30:53'),
(14,14,'uploads/materials/seed_mat_14.jpg',1,0,'2026-12-16 20:30:53'),
(15,15,'uploads/materials/seed_mat_15.jpg',1,0,'2026-12-16 20:30:53'),
(16,16,'uploads/materials/seed_mat_16.jpg',1,0,'2026-12-16 20:30:53'),
(17,17,'uploads/materials/seed_mat_17.jpg',1,0,'2026-12-16 20:30:53'),
(18,18,'uploads/materials/seed_mat_18.jpg',1,0,'2026-12-16 20:30:53'),
(19,19,'uploads/materials/c9ce08a55c7d9cfd7558bc93_1797833241.webp',1,0,'2026-12-21 11:37:21'),
(20,19,'uploads/materials/bbb52170dfbdbb10ebc05645_1797833344.webp',0,10,'2026-12-21 11:39:04'),
(21,20,'uploads/materials/1a197218ead8bf489ffcfc63_1797835291.jpg',1,0,'2026-12-21 12:11:31'),
(22,21,'uploads/materials/652f982d770fd4d2d883a11f_1797835812.jpg',1,0,'2026-12-21 12:20:12'),
(23,22,'uploads/materials/bfa8737339d178475f694657_1797837559.jpg',1,0,'2026-12-21 12:49:19'),
(24,22,'uploads/materials/945682ef78347ed310217f53_1797837559.jpg',0,1,'2026-12-21 12:49:19'),
(25,22,'uploads/materials/510c3f1373f7bbc1408400d0_1797839798.webp',0,10,'2026-12-21 13:26:38'),
(26,24,'uploads/materials/870ee40dd2d9b4b3e2190166_1797844614.jpg',1,0,'2026-12-21 14:46:54');
/*!40000 ALTER TABLE `material_images` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `materials`
--

DROP TABLE IF EXISTS `materials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `materials` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `seller_id` int(10) unsigned NOT NULL,
  `category_id` int(10) unsigned NOT NULL,
  `title` varchar(180) NOT NULL,
  `slug` varchar(220) NOT NULL,
  `description` text NOT NULL,
  `quantity` decimal(12,2) NOT NULL DEFAULT 1.00,
  `available_stock` decimal(12,2) NOT NULL DEFAULT 1.00,
  `unit` varchar(40) NOT NULL DEFAULT 'Units',
  `expected_price` decimal(12,2) NOT NULL,
  `original_price` decimal(12,2) DEFAULT NULL,
  `material_age_months` int(10) unsigned DEFAULT NULL,
  `material_condition` enum('New','Good','Average','Damaged') NOT NULL DEFAULT 'Good',
  `status` enum('Available','Reserved','Sold','Inactive') NOT NULL DEFAULT 'Available',
  `location_address` varchar(255) NOT NULL,
  `locality` varchar(120) DEFAULT NULL,
  `city` varchar(100) NOT NULL,
  `state` varchar(100) DEFAULT NULL,
  `pincode` varchar(15) DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `views_count` int(10) unsigned NOT NULL DEFAULT 0,
  `is_featured` tinyint(1) NOT NULL DEFAULT 0,
  `specs_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`specs_json`)),
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_materials_seller` (`seller_id`),
  KEY `fk_materials_category` (`category_id`),
  KEY `idx_materials_status_cat` (`status`,`category_id`),
  KEY `idx_materials_city` (`city`),
  KEY `idx_materials_price` (`expected_price`),
  KEY `idx_materials_condition` (`material_condition`),
  KEY `idx_materials_geo` (`latitude`,`longitude`),
  CONSTRAINT `fk_materials_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`),
  CONSTRAINT `fk_materials_seller` FOREIGN KEY (`seller_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=25 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `materials`
--

LOCK TABLES `materials` WRITE;
/*!40000 ALTER TABLE `materials` DISABLE KEYS */;
INSERT INTO `materials` VALUES
(1,2,1,'Red Clay Wire-Cut Bricks (Batch of 2500)','red-clay-wire-cut-bricks-batch-of-2500-101','Unused surplus wire-cut clay bricks from commercial boundary wall project. Dry stacked on pallets.',2500.00,0.00,'Pieces',16500.00,22500.00,2,'New','Sold','Whitefield Phase 2',NULL,'Bengaluru','Karnataka',NULL,12.9698000,77.7500000,26,1,NULL,'2026-12-16 20:30:53','2026-12-21 15:22:28'),
(2,2,4,'Fe-550D TMT Steel Rebars 12mm','fe-550d-tmt-steel-rebars-12mm-102','Leftover 12mm Fe-550D TMT bars (12m length), stored under tarpaulin cover with minimal surface dust.',850.00,0.00,'Kg',49300.00,59500.00,3,'Good','Sold','Electronic City Phase 1',NULL,'Bengaluru','Karnataka',NULL,12.8452000,77.6602000,28,1,NULL,'2026-12-16 20:30:53','2026-12-21 15:28:40'),
(3,4,2,'OPC 53 Grade Cement Bags (Fresh Batch)','opc-53-grade-cement-bags-fresh-batch-103','Unopened moisture-sealed 50kg bags from excess site order. Stored on elevated wooden pallets.',60.00,60.00,'Bags',19800.00,24000.00,1,'New','Available','Gachibowli Corridor',NULL,'Hyderabad','Telangana',NULL,17.4401000,78.3489000,34,1,NULL,'2026-12-16 20:30:53','2026-12-21 14:57:22'),
(4,3,3,'Vitrified Matte Grey Floor Tiles 600x600mm','vitrified-matte-grey-floor-tiles-600x600mm-104','Surplus boxed vitrified matte porcelain tiles from apartment lobby renovation.',420.00,420.00,'Sq.Ft',18900.00,27300.00,2,'New','Available','Wakad Sector 18',NULL,'Pune','Maharashtra',NULL,18.5913000,73.7610000,41,1,NULL,'2026-12-16 20:30:53','2026-12-21 15:27:46'),
(5,2,7,'Reclaimed Burma Teak Timber Planks','reclaimed-burma-teak-timber-planks-105','Seasoned structural teak planks salvaged cleanly from heritage villa remodel. Zero termite damage.',35.00,35.00,'Pieces',28000.00,42000.00,18,'Good','Available','Indiranagar 100ft Rd',NULL,'Bengaluru','Karnataka',NULL,12.9784000,77.6408000,49,0,NULL,'2026-12-16 20:30:53','2026-12-21 15:30:46'),
(6,4,8,'Astral CPVC 1.5-inch Plumbing Pipes (3m)','astral-cpvc-1-5-inch-plumbing-pipes-3m-106','Unused CPVC hot & cold water pipes with original factory markings.',48.00,48.00,'Pieces',11520.00,15800.00,4,'New','Available','Madhapur Main Rd',NULL,'Hyderabad','Telangana',NULL,17.4483000,78.3915000,53,0,NULL,'2026-12-16 20:30:53','2026-12-16 20:30:53'),
(7,3,9,'Solid Flush Main Doors with Veneer Finish','solid-flush-main-doors-with-veneer-finish-107','Standard 7ft x 3ft engineered flush doors with minor edge scuff from storage.',6.00,6.00,'Units',16200.00,27000.00,6,'Good','Available','Baner High Street',NULL,'Pune','Maharashtra',NULL,18.5590000,73.7868000,60,0,NULL,'2026-12-16 20:30:53','2026-12-16 20:30:53'),
(8,2,13,'Galvanized Corrugated Roofing Sheets 10ft','galvanized-corrugated-roofing-sheets-10ft-108','Coated GI corrugated sheets from temporary site shed. Some bolt holes near edges.',40.00,40.00,'Sheets',14800.00,24000.00,10,'Average','Available','Yelahanka New Town',NULL,'Bengaluru','Karnataka',NULL,13.1007000,77.5963000,67,0,NULL,'2026-12-16 20:30:53','2026-12-16 20:30:53'),
(9,4,10,'UPVC Double-Glazed Sliding Window Frames','upvc-double-glazed-sliding-window-frames-109','Three-track UPVC frames with clear toughened glass intact.',8.00,8.00,'Units',29600.00,44000.00,5,'Good','Available','Kondapur',NULL,'Hyderabad','Telangana',NULL,17.4600000,78.3600000,74,0,NULL,'2026-12-16 20:30:53','2026-12-16 20:30:53'),
(10,2,5,'Washed M-Sand (Plastering Grade)','washed-m-sand-plastering-grade-110','Clean leftover manufactured sand from foundation phase.',12.00,12.00,'Tons',9600.00,13200.00,1,'Good','Available','Sarjapur Road',NULL,'Bengaluru','Karnataka',NULL,12.9102000,77.6745000,81,0,NULL,'2026-12-16 20:30:53','2026-12-16 20:30:53'),
(11,4,6,'20mm Crushed Stone Aggregate','20mm-crushed-stone-aggregate-111','Leftover 20mm blue metal aggregate suitable for concrete mix and driveways.',15.00,15.00,'Tons',11250.00,15000.00,2,'New','Available','Miyapur',NULL,'Hyderabad','Telangana',NULL,17.4968000,78.3614000,88,0,NULL,'2026-12-16 20:30:53','2026-12-16 20:30:53'),
(12,3,11,'Finolex 2.5 sq.mm Copper Armoured Cable Rolls','finolex-2-5-sq-mm-copper-armoured-cable-rolls-112','Three unopened 90m coils + one partial 60m coil.',4.00,4.00,'Units',9200.00,12800.00,3,'New','Available','Kothrud',NULL,'Pune','Maharashtra',NULL,18.5074000,73.8077000,95,0,NULL,'2026-12-16 20:30:53','2026-12-16 20:30:53'),
(13,2,12,'Heavy Duty Cast Iron Gate Valves & Fittings','heavy-duty-cast-iron-gate-valves-fittings-113','Lot of brass/cast-iron valves, slightly weathered exterior, threads clean.',22.00,0.00,'Units',6600.00,11000.00,14,'Average','Sold','Peenya Industrial Area',NULL,'Bengaluru','Karnataka',NULL,13.0285000,77.5197000,104,0,NULL,'2026-12-16 20:30:53','2026-12-22 22:43:12'),
(14,4,4,'Mild Steel I-Beam Structural Sections (6m)','mild-steel-i-beam-structural-sections-6m-114','Used temporary shoring I-beams with minor surface rust on flanges.',1200.00,1200.00,'Kg',48000.00,84000.00,24,'Average','Available','Banjara Hills',NULL,'Hyderabad','Telangana',NULL,17.4156000,78.4347000,109,0,NULL,'2026-12-16 20:30:53','2026-12-16 20:30:53'),
(15,3,3,'Terracotta Exterior Cladding Tiles (Seconds)','terracotta-exterior-cladding-tiles-seconds-115','Slightly chipped corners on ~10% of batch; ideal for rustic garden walls.',250.00,250.00,'Sq.Ft',5500.00,12500.00,9,'Damaged','Available','Viman Nagar',NULL,'Pune','Maharashtra',NULL,18.5679000,73.9143000,116,0,NULL,'2026-12-16 20:30:53','2026-12-16 20:30:53'),
(16,2,1,'AAC Lightweight Concrete Blocks 600x200x150mm','aac-lightweight-concrete-blocks-600x200x150mm-116','Surplus AAC blocks stored indoors, dry and chip-free.',450.00,450.00,'Pieces',20250.00,27000.00,2,'New','Available','Hebbal Ring Road',NULL,'Bengaluru','Karnataka',NULL,13.0358000,77.5970000,127,0,NULL,'2026-12-16 20:30:53','2026-12-22 22:21:09'),
(17,4,14,'Modular Steel Scaffolding H-Frames Set','modular-steel-scaffolding-h-frames-set-117','Used scaffolding frames with cross-braces; structurally sound with paint wear.',18.00,18.00,'Units',23400.00,39600.00,20,'Average','Available','Kukatpally',NULL,'Hyderabad','Telangana',NULL,17.4948000,78.3996000,131,0,NULL,'2026-12-16 20:30:53','2026-12-17 21:00:28'),
(18,3,7,'Waterproof Marine Plywood Sheets 18mm','waterproof-marine-plywood-sheets-18mm-118','Surplus 8x4ft BWR marine ply sheets from formwork.',14.00,14.00,'Pieces',17500.00,26600.00,5,'Good','Available','Aundh',NULL,'Pune','Maharashtra',NULL,18.5580000,73.8075000,138,0,NULL,'2026-12-16 20:30:53','2026-12-21 11:10:28'),
(19,10,1,'brick test','brick-test-1797833241','good',100.00,0.00,'Pieces',13000.00,13000.00,5,'Good','Sold','vellamunda',NULL,'vellamunda',NULL,NULL,12.9836220,77.5933080,2,0,NULL,'2026-12-21 11:37:21','2026-12-21 11:45:41'),
(20,2,1,'brik','brik-1797835291','nallath',100.00,0.00,'Pieces',2000.00,3000.00,0,'Good','Sold','SH24, Manjeri - Perinthalmanna Road, Nadumannil',NULL,'Vallikkapatta','Kerala',NULL,11.0368000,76.1600000,2,0,NULL,'2026-12-21 12:11:31','2026-12-21 12:23:00'),
(21,2,2,'brisldkfjasl','brisldkfjasl-1797835812','sadfadasdf',100.00,0.00,'Bags',32999.94,40000.00,1,'Good','Sold','SH24, Manjeri - Perinthalmanna Road, Nadumannil',NULL,'Vallikkapatta','Kerala',NULL,11.0368000,76.1600000,10,0,'{\"brand\":\"\",\"grade\":\"\",\"dimensions\":\"\",\"min_order_qty\":1,\"is_negotiable\":true,\"damage_details\":\"\",\"pickup_availability\":\"Weekdays (9 AM – 6 PM)\",\"loading_assistance\":\"Self-Loading by Buyer\",\"delivery_preference\":\"Buyer Arranges Transport\",\"category_specs\":[]}','2026-12-21 12:20:12','2026-12-22 19:09:06'),
(22,2,5,'usman pacha','usman-pacha-1797837559','dfghsd',10.00,0.00,'Tons',2000.00,3000.00,4,'Good','Sold','SH24, Manjeri - Perinthalmanna Road, Nadumannil',NULL,'Vallikkapatta','Kerala',NULL,11.0368000,76.1600000,3,0,NULL,'2026-12-21 12:49:19','2026-12-21 12:50:23'),
(24,2,1,'shamshad','shamshad-1797844614','very good quality kattakal',100.00,0.00,'Pieces',2400.00,3000.00,1,'Good','Sold','91, Mavoor-Medical College Road','Cherooppa','Kozhikode','Kerala','673008',11.2625000,75.9038000,5,0,'{\"brand\":\"usman\",\"grade\":\"a\",\"dimensions\":\"600X600\",\"min_order_qty\":100,\"is_negotiable\":true,\"damage_details\":\"\",\"pickup_availability\":\"Weekdays (9 AM – 6 PM)\",\"loading_assistance\":\"Self-Loading by Buyer\",\"delivery_preference\":\"Buyer Arranges Transport\",\"category_specs\":{\"brick_type\":\"Red Clay\",\"strength_class\":\"a\",\"water_absorption\":\"Dry Stacked\"}}','2026-12-21 14:46:54','2026-12-21 14:58:23');
/*!40000 ALTER TABLE `materials` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `messages`
--

DROP TABLE IF EXISTS `messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `messages` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` int(10) unsigned NOT NULL,
  `sender_id` int(10) unsigned NOT NULL,
  `message_type` enum('text','image','offer','counteroffer','system') NOT NULL DEFAULT 'text',
  `body` text DEFAULT NULL,
  `attachment_path` varchar(255) DEFAULT NULL,
  `offer_id` int(10) unsigned DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_msg_sender` (`sender_id`),
  KEY `idx_msg_conv_read` (`conversation_id`,`is_read`,`created_at`),
  CONSTRAINT `fk_msg_conv` FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_msg_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `messages`
--

LOCK TABLES `messages` WRITE;
/*!40000 ALTER TABLE `messages` DISABLE KEYS */;
INSERT INTO `messages` VALUES
(1,1,3,'text','hi',NULL,NULL,1,'2026-12-17 20:43:17'),
(2,1,3,'text','hi',NULL,NULL,1,'2026-12-17 20:43:22'),
(3,3,11,'text','hi',NULL,NULL,1,'2026-12-21 11:39:20'),
(4,3,11,'text','hi',NULL,NULL,1,'2026-12-21 11:39:25'),
(5,3,11,'offer','Price Offer: 1 units @ ₹0.01 (Total: ₹0.01)',NULL,1,1,'2026-12-21 11:39:58'),
(6,3,11,'text','hi',NULL,NULL,1,'2026-12-21 11:41:26'),
(7,3,10,'counteroffer','Counteroffer: 1 units @ ₹0.01 (Total: ₹0.01)',NULL,2,1,'2026-12-21 11:41:28'),
(8,3,11,'system','Offer ACCEPTED by rishad! Deal TX-BB-3233BF created for ₹0.01. Both parties can now confirm final quantity & price in Deals.',NULL,2,1,'2026-12-21 11:41:36'),
(9,3,10,'counteroffer','Counteroffer: 1 units @ ₹12,000.00 (Total: ₹12,000.00) — a',NULL,3,1,'2026-12-21 11:41:41'),
(10,3,11,'counteroffer','Counteroffer: 1 units @ ₹11,000.00 (Total: ₹11,000.00) — mghk',NULL,4,1,'2026-12-21 11:42:09'),
(11,3,11,'text','okey',NULL,NULL,1,'2026-12-21 11:45:13'),
(12,3,10,'system','Offer ACCEPTED by test1! Deal TX-BB-62AFF4 created for ₹11,000.00. Both parties can now confirm final quantity & price in Deals.',NULL,4,1,'2026-12-21 11:45:25'),
(13,4,3,'text','hi',NULL,NULL,1,'2026-12-21 12:21:53'),
(14,4,2,'text','hello',NULL,NULL,1,'2026-12-21 12:22:05'),
(15,4,2,'offer','Price Offer: 100 units @ ₹1,900.00 (Total: ₹190,000.00)',NULL,5,1,'2026-12-21 12:22:27'),
(16,4,3,'system','Offer ACCEPTED by Meera EcoHomes! Deal TX-BB-C2FD50 created for ₹190,000.00. Both parties can now confirm final quantity & price in Deals.',NULL,5,1,'2026-12-21 12:22:31'),
(17,5,3,'offer','Price Offer: 2500 units @ ₹16,500.00 (Total: ₹41,250,000.00)',NULL,6,1,'2026-12-21 12:32:21'),
(18,5,2,'system','Offer ACCEPTED by Arjun Infrastructure Ltd.! Deal TX-BB-3833C6 created for ₹41,250,000.00. Both parties can now confirm final quantity & price in Deals.',NULL,6,1,'2026-12-21 12:33:26'),
(19,6,3,'offer','Price Offer: 10 units @ ₹1,900.00 (Total: ₹19,000.00)',NULL,7,1,'2026-12-21 12:50:03'),
(20,6,2,'system','Offer ACCEPTED by Arjun Infrastructure Ltd.! Deal TX-BB-D9F460 created for ₹19,000.00. Both parties can now confirm final quantity & price in Deals.',NULL,7,1,'2026-12-21 12:50:12'),
(21,7,3,'offer','Price Offer: 100 units @ ₹2,400.00 (Total: ₹240,000.00)',NULL,8,1,'2026-12-21 14:57:51'),
(22,7,2,'system','Offer ACCEPTED by Arjun Infrastructure Ltd.! Order TX-BB-6764F6 created for ₹240,000.00. Proceed to the 4-Step Order & Payment Flow.',NULL,8,1,'2026-12-21 14:58:06');
/*!40000 ALTER TABLE `messages` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `type` varchar(60) NOT NULL,
  `title` varchar(160) NOT NULL,
  `message` text NOT NULL,
  `link_url` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_notif_user_read` (`user_id`,`is_read`,`created_at`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=106 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
INSERT INTO `notifications` VALUES
(1,2,'welcome','Welcome to BuildBack!','Your seller account is verified. Manage listings or check AI resale price predictions anytime.','/buildback/seller/dashboard.php',1,'2026-12-16 20:30:53'),
(2,2,'new_message','New Message from Meera EcoHomes','hi','/buildback/chat/inbox.php?conv_id=1',1,'2026-12-17 20:43:17'),
(3,2,'new_message','New Message from Meera EcoHomes','hi','/buildback/chat/inbox.php?conv_id=1',1,'2026-12-17 20:43:22'),
(4,7,'welcome','Welcome to BuildBack!','Your account supports both buying and selling construction materials. Complete verification to build trust.','/buildback/pages/profile.php',1,'2026-12-17 21:29:07'),
(5,8,'welcome','Welcome to BuildBack!','Your account supports both buying and selling construction materials. Complete verification to build trust.','/buildback/pages/profile.php',1,'2026-12-17 21:32:19'),
(6,9,'welcome','Welcome to BuildBack!','Complete your vehicle & license registration to start accepting transport bookings.','/buildback/driver/register_driver.php',1,'2026-12-21 10:42:55'),
(7,10,'welcome','Welcome to BuildBack!','Your Seller account is active. List leftover construction materials and verify your profile to build trust.','/buildback/pages/profile.php',0,'2026-12-21 11:08:01'),
(8,11,'welcome','Welcome to BuildBack!','Your Buyer account is active. Browse surplus materials, run AI checks, and send offers.','/buildback/pages/profile.php',1,'2026-12-21 11:08:34'),
(9,9,'verification_approved','Driver Verification Approved','Congratulations! Your verification badge is now active.','/buildback/pages/profile.php',1,'2026-12-21 11:13:15'),
(11,10,'verification_approved','Seller Verification Approved','Congratulations! Your verification badge is now active.','/buildback/pages/profile.php',0,'2026-12-21 11:29:26'),
(12,10,'new_message','New Message from rishad','hi','/buildback/chat/inbox.php?conv_id=3',0,'2026-12-21 11:39:20'),
(13,10,'new_message','New Message from rishad','hi','/buildback/chat/inbox.php?conv_id=3',0,'2026-12-21 11:39:25'),
(14,10,'offer_received','Price Offer on brick test','rishad proposed ₹0.01 for 1 units.','/buildback/chat/inbox.php?conv_id=3',0,'2026-12-21 11:39:58'),
(15,10,'new_message','New Message from rishad','hi','/buildback/chat/inbox.php?conv_id=3',0,'2026-12-21 11:41:26'),
(16,11,'offer_received','Counteroffer on brick test','test1 proposed ₹0.01 for 1 units.','/buildback/chat/inbox.php?conv_id=3',1,'2026-12-21 11:41:28'),
(17,10,'offer_accepted','Offer Accepted!','Your offer of ₹0.01 for brick test was accepted. Confirm final deal details.','/buildback/buyer/transactions.php',0,'2026-12-21 11:41:37'),
(18,11,'offer_received','Counteroffer on brick test','test1 proposed ₹12,000.00 for 1 units.','/buildback/chat/inbox.php?conv_id=3',1,'2026-12-21 11:41:41'),
(19,10,'offer_received','Counteroffer on brick test','rishad proposed ₹11,000.00 for 1 units.','/buildback/chat/inbox.php?conv_id=3',0,'2026-12-21 11:42:09'),
(20,10,'new_message','New Message from rishad','okey','/buildback/chat/inbox.php?conv_id=3',0,'2026-12-21 11:45:13'),
(21,11,'offer_accepted','Offer Accepted!','Your offer of ₹11,000.00 for brick test was accepted. Confirm final deal details.','/buildback/buyer/transactions.php',1,'2026-12-21 11:45:25'),
(22,10,'deal_confirmed','Deal Confirmed!','Transaction TX-BB-62AFF4 is confirmed by both parties.','/buildback/buyer/transactions.php',0,'2026-12-21 11:45:41'),
(23,11,'deal_confirmed','Deal Confirmed!','Transaction TX-BB-62AFF4 is confirmed by both parties.','/buildback/buyer/transactions.php',1,'2026-12-21 11:45:47'),
(24,9,'transport_request','New Transport Booking Request','rishad requested transport (TR-BB-C6A626) for ₹1,200.00','/buildback/transport/view.php?id=1',1,'2026-12-21 11:46:16'),
(25,11,'transport_fare_offer','Transport Fare Proposal','driver rishad proposed a fare of ₹1,200.39 for booking TR-BB-C6A626','/buildback/transport/view.php?id=1',1,'2026-12-21 11:46:55'),
(26,11,'transport_accepted','Transport Fare Accepted!','Agreed fare of ₹1,200.00 confirmed for TR-BB-C6A626','/buildback/transport/view.php?id=1',1,'2026-12-21 11:47:02'),
(27,11,'transport_status','Transport Update: On the Way','Booking TR-BB-C6A626 status is now On the Way.','/buildback/transport/view.php?id=1',1,'2026-12-21 11:47:15'),
(28,11,'transport_status','Transport Update: Delivered','Booking TR-BB-C6A626 status is now Delivered.','/buildback/transport/view.php?id=1',1,'2026-12-21 11:47:40'),
(29,9,'transport_request','New Transport Booking Request','test1 requested transport (TR-BB-EF50BF) for ₹1,200.00','/buildback/transport/view.php?id=2',1,'2026-12-21 11:51:02'),
(30,10,'transport_accepted','Transport Fare Accepted!','Agreed fare of ₹1,200.00 confirmed for TR-BB-EF50BF','/buildback/transport/view.php?id=2',0,'2026-12-21 11:51:12'),
(31,10,'transport_status','Transport Update: On the Way','Booking TR-BB-EF50BF status is now On the Way.','/buildback/transport/view.php?id=2',0,'2026-12-21 11:51:14'),
(32,10,'transport_status','Transport Update: Delivered','Booking TR-BB-EF50BF status is now Delivered.','/buildback/transport/view.php?id=2',0,'2026-12-21 11:51:16'),
(33,2,'new_message','New Message from Meera EcoHomes','hi','/buildback/chat/inbox.php?conv_id=4',1,'2026-12-21 12:21:53'),
(34,3,'new_message','New Message from Arjun Infrastructure Ltd.','hello','/buildback/chat/inbox.php?conv_id=4',1,'2026-12-21 12:22:05'),
(35,3,'offer_received','Price Offer on brik','Arjun Infrastructure Ltd. proposed ₹190,000.00 for 100 units.','/buildback/chat/inbox.php?conv_id=4',1,'2026-12-21 12:22:27'),
(36,2,'offer_accepted','Offer Accepted!','Your offer of ₹190,000.00 for brik was accepted. Confirm final deal details.','/buildback/buyer/transactions.php',1,'2026-12-21 12:22:31'),
(37,3,'deal_confirmed','Deal Confirmed!','Transaction TX-BB-C2FD50 is confirmed by both parties.','/buildback/buyer/transactions.php',1,'2026-12-21 12:23:00'),
(38,3,'payment_confirmed','Seller Confirmed Payment!','Seller confirmed receiving ₹190,000.00 for TX-BB-C2FD50.','/buildback/buyer/transactions.php',1,'2026-12-21 12:23:05'),
(39,2,'deal_confirmed','Deal Confirmed!','Transaction TX-BB-C2FD50 is confirmed by both parties.','/buildback/buyer/transactions.php',1,'2026-12-21 12:23:13'),
(40,9,'transport_request','New Transport Booking Request','Meera EcoHomes requested transport (TR-BB-DB5C20) for ₹1,200.00','/buildback/transport/view.php?id=3',0,'2026-12-21 12:24:01'),
(41,3,'transport_status','Transport Update: Accepted','Booking TR-BB-DB5C20 status is now Accepted.','/buildback/transport/view.php?id=3',1,'2026-12-21 12:24:35'),
(42,2,'offer_received','Price Offer on Red Clay Wire-Cut Bricks (Batch of 2500)','Meera EcoHomes proposed ₹41,250,000.00 for 2500 units.','/buildback/chat/inbox.php?conv_id=5',1,'2026-12-21 12:32:21'),
(43,3,'offer_accepted','Offer Accepted!','Your offer of ₹41,250,000.00 for Red Clay Wire-Cut Bricks (Batch of 2500) was accepted. Confirm final deal details.','/buildback/buyer/transactions.php',1,'2026-12-21 12:33:26'),
(44,2,'deal_confirmed','Order Confirmed — Proceed to Payment','Order TX-BB-3833C6 is confirmed by both parties.','/buildback/pages/order_flow.php?tx_id=6',1,'2026-12-21 12:33:48'),
(45,2,'payment_marked','Payment Sent by Buyer','Buyer marked ₹41,250,000.00 paid via UPI for TX-BB-3833C6.','/buildback/pages/order_flow.php?tx_id=6',1,'2026-12-21 12:33:57'),
(46,3,'payment_confirmed','Payment Confirmed by Seller!','Seller confirmed receiving ₹41,250,000.00 for TX-BB-3833C6.','/buildback/pages/order_flow.php?tx_id=6',1,'2026-12-21 12:34:09'),
(47,3,'transport_accepted','Transport Fare Accepted!','Agreed fare of ₹12,000.00 confirmed for TR-BB-6ED84A','/buildback/transport/view.php?id=4',1,'2026-12-21 12:35:05'),
(48,5,'transport_request','New Transport Booking Request','Meera EcoHomes requested transport (TR-BB-8F9E48) for ₹1,200.00','/buildback/transport/view.php?id=5',1,'2026-12-21 12:40:07'),
(49,3,'transport_accepted','Transport Fare Accepted!','Agreed fare of ₹1,200.00 confirmed for TR-BB-8F9E48','/buildback/transport/view.php?id=5',1,'2026-12-21 12:40:44'),
(50,5,'delivery_payment_marked','Delivery Fare Marked Paid','Meera EcoHomes marked ₹1,200.00 paid via Cash for TR-BB-8F9E48. Please confirm receipt.','/buildback/transport/view.php?id=5',1,'2026-12-21 12:40:52'),
(51,3,'delivery_payment_confirmed','Driver Confirmed Fare Payment!','Driver confirmed receiving ₹1,200.00 for TR-BB-8F9E48.','/buildback/transport/view.php?id=5',1,'2026-12-21 12:40:59'),
(52,3,'transport_status','Transport Update: On the Way','Booking TR-BB-8F9E48 status is now On the Way.','/buildback/transport/view.php?id=5',1,'2026-12-21 12:41:05'),
(53,3,'transport_status','Transport Update: Delivered','Booking TR-BB-8F9E48 status is now Delivered.','/buildback/transport/view.php?id=5',1,'2026-12-21 12:41:15'),
(54,2,'offer_received','Price Offer on usman pacha','Meera EcoHomes proposed ₹19,000.00 for 10 units.','/buildback/chat/inbox.php?conv_id=6',1,'2026-12-21 12:50:03'),
(55,3,'offer_accepted','Offer Accepted!','Your offer of ₹19,000.00 for usman pacha was accepted. Confirm final deal details.','/buildback/buyer/transactions.php',1,'2026-12-21 12:50:12'),
(56,2,'deal_confirmed','Deal Confirmed!','Transaction TX-BB-D9F460 is confirmed by both parties.','/buildback/buyer/transactions.php',1,'2026-12-21 12:50:23'),
(57,2,'payment_marked','Buyer Marked Payment Sent','Buyer marked ₹19,000.00 as paid via Cash for TX-BB-D9F460. Please confirm receipt.','/buildback/buyer/transactions.php',1,'2026-12-21 12:50:43'),
(58,3,'payment_confirmed','Seller Confirmed Payment!','Seller confirmed receiving ₹19,000.00 for TX-BB-D9F460.','/buildback/buyer/transactions.php',1,'2026-12-21 12:50:51'),
(59,5,'transport_request','New Transport Booking Request','Meera EcoHomes requested transport (TR-BB-5C9AB6) for ₹1,200.00','/buildback/transport/view.php?id=6',1,'2026-12-21 12:51:10'),
(60,3,'transport_accepted','Transport Fare Accepted!','Agreed fare of ₹1,200.00 confirmed for TR-BB-5C9AB6','/buildback/transport/view.php?id=6',1,'2026-12-21 12:51:23'),
(61,3,'transport_status','Transport Update: On the Way','Booking TR-BB-5C9AB6 status is now On the Way.','/buildback/transport/view.php?id=6',1,'2026-12-21 12:52:43'),
(62,5,'delivery_payment_marked','Delivery Fare Marked Paid','Meera EcoHomes marked ₹1,200.00 paid via Cash for TR-BB-5C9AB6. Please confirm receipt.','/buildback/transport/view.php?id=6',1,'2026-12-21 12:54:32'),
(63,3,'delivery_payment_confirmed','Driver Confirmed Fare Payment!','Driver confirmed receiving ₹1,200.00 for TR-BB-5C9AB6.','/buildback/transport/view.php?id=6',1,'2026-12-21 12:54:38'),
(64,3,'order_completed','Delivery Confirmed — Order Completed!','Booking TR-BB-5C9AB6 was delivered. Order TX-BB-D9F460 is now fully completed.','/buildback/pages/order_flow.php?tx_id=7',1,'2026-12-21 12:54:40'),
(65,2,'order_completed','Delivery Confirmed — Order Completed!','Booking TR-BB-5C9AB6 was delivered. Order TX-BB-D9F460 is now fully completed.','/buildback/pages/order_flow.php?tx_id=7',1,'2026-12-21 12:54:40'),
(66,3,'transport_status','Transport Update: Delivered','Booking TR-BB-5C9AB6 status is now Delivered.','/buildback/transport/view.php?id=6',1,'2026-12-21 12:54:40'),
(67,2,'complaint_update','Complaint Status: Under Review','Your report #1 was updated to Under Review.','/buildback/pages/complaints.php',1,'2026-12-21 14:25:25'),
(68,2,'offer_received','Price Offer on shamshad','Meera EcoHomes proposed ₹240,000.00 for 100 units.','/buildback/chat/inbox.php?conv_id=7',1,'2026-12-21 14:57:51'),
(69,3,'offer_accepted','Offer Accepted!','Your offer of ₹240,000.00 for shamshad was accepted. Open the 4-Step Flow to confirm and pay.','/buildback/pages/order_flow.php?tx_id=8',1,'2026-12-21 14:58:06'),
(70,2,'deal_confirmed','Deal Confirmed!','Transaction TX-BB-6764F6 is confirmed by both parties.','/buildback/buyer/transactions.php',1,'2026-12-21 14:58:23'),
(71,2,'payment_marked','Buyer Marked Payment Sent','Buyer marked ₹240,000.00 as paid via UPI for TX-BB-6764F6. Please confirm receipt.','/buildback/buyer/transactions.php',1,'2026-12-21 14:58:35'),
(72,3,'payment_confirmed','Seller Confirmed Payment!','Seller confirmed receiving ₹240,000.00 for TX-BB-6764F6.','/buildback/buyer/transactions.php',1,'2026-12-21 14:58:44'),
(73,5,'transport_request','New Transport Booking Request','Meera EcoHomes requested transport (TR-BB-7ACBDF) for ₹1,200.00','/buildback/transport/view.php?id=7',1,'2026-12-21 14:59:13'),
(74,3,'transport_fare_offer','Transport Fare Proposal','Ramesh Transport Services proposed a fare of ₹1,500.00 for booking TR-BB-7ACBDF','/buildback/transport/view.php?id=7',1,'2026-12-21 15:03:12'),
(75,5,'transport_accepted','Transport Fare Accepted!','Agreed fare of ₹1,500.00 confirmed for TR-BB-7ACBDF','/buildback/transport/view.php?id=7',1,'2026-12-21 15:03:31'),
(76,5,'delivery_payment_marked','Delivery Fare Marked Paid','Meera EcoHomes marked ₹1,500.00 paid via Cash for TR-BB-7ACBDF. Please confirm receipt.','/buildback/transport/view.php?id=7',1,'2026-12-21 15:03:58'),
(77,3,'delivery_payment_confirmed','Driver Confirmed Fare Payment!','Driver confirmed receiving ₹1,500.00 for TR-BB-7ACBDF.','/buildback/transport/view.php?id=7',1,'2026-12-21 15:04:21'),
(78,3,'transport_status','Transport Update: On the Way','Booking TR-BB-7ACBDF status is now On the Way.','/buildback/transport/view.php?id=7',1,'2026-12-21 15:04:24'),
(79,3,'order_completed','Delivery Confirmed — Order Completed!','Booking TR-BB-7ACBDF was delivered. Order TX-BB-6764F6 is now fully completed.','/buildback/pages/order_flow.php?tx_id=8',1,'2026-12-21 15:04:25'),
(80,2,'order_completed','Delivery Confirmed — Order Completed!','Booking TR-BB-7ACBDF was delivered. Order TX-BB-6764F6 is now fully completed.','/buildback/pages/order_flow.php?tx_id=8',1,'2026-12-21 15:04:25'),
(81,3,'transport_status','Transport Update: Delivered','Booking TR-BB-7ACBDF status is now Delivered.','/buildback/transport/view.php?id=7',1,'2026-12-21 15:04:25'),
(82,2,'new_order_request','New Direct Order Request!','Meera EcoHomes requested 850 Kg of Fe-550D TMT Steel Rebars 12mm (₹49,300.00).','/buildback/pages/order_flow.php?tx_id=9',1,'2026-12-21 15:28:28'),
(83,3,'deal_confirmed','Order Confirmed — Proceed to Payment','Order TX-BB-850527 is confirmed by both parties.','/buildback/pages/order_flow.php?tx_id=9',1,'2026-12-21 15:28:40'),
(84,3,'payment_confirmed','Payment Confirmed by Seller!','Seller confirmed receiving ₹49,300.00 for TX-BB-850527.','/buildback/pages/order_flow.php?tx_id=9',1,'2026-12-21 15:28:45'),
(85,5,'transport_request','New Transport Booking Request','Arjun Infrastructure Ltd. requested transport (TR-BB-9F0787) for ₹2,700.00','/buildback/transport/view.php?id=8',1,'2026-12-21 15:29:04'),
(86,2,'transport_status','Transport Update: Accepted','Booking TR-BB-9F0787 status is now Accepted.','/buildback/transport/view.php?id=8',1,'2026-12-21 15:29:50'),
(87,2,'delivery_payment_confirmed','Driver Confirmed Fare Payment!','Driver confirmed receiving ₹2,700.00 for TR-BB-9F0787.','/buildback/transport/view.php?id=8',1,'2026-12-21 15:29:53'),
(88,2,'transport_status','Transport Update: On the Way','Booking TR-BB-9F0787 status is now On the Way.','/buildback/transport/view.php?id=8',1,'2026-12-21 15:29:55'),
(89,3,'order_completed','Delivery Confirmed — Order Completed!','Booking TR-BB-9F0787 was delivered. Order TX-BB-850527 is now fully completed.','/buildback/pages/order_flow.php?tx_id=9',1,'2026-12-21 15:30:13'),
(90,2,'order_completed','Delivery Confirmed — Order Completed!','Booking TR-BB-9F0787 was delivered. Order TX-BB-850527 is now fully completed.','/buildback/pages/order_flow.php?tx_id=9',1,'2026-12-21 15:30:13'),
(91,2,'transport_status','Transport Update: Delivered','Booking TR-BB-9F0787 status is now Delivered.','/buildback/transport/view.php?id=8',1,'2026-12-21 15:30:13'),
(92,3,'price_drop','Price Drop on Saved Material!','\"brisldkfjasl\" dropped 3% from ₹34,000.00 to ₹32,999.94.','/buildback/marketplace/detail.php?id=21',1,'2026-12-21 15:31:45'),
(93,2,'new_order_request','New Direct Order Request!','BuildBack Admin requested 100 Bags of brisldkfjasl (₹33,000.00).','/buildback/pages/order_flow.php?tx_id=10',1,'2026-12-22 18:57:27'),
(94,2,'complaint_update','Complaint Status: Resolved','Your report #1 was updated to Resolved.','/buildback/pages/complaints.php',1,'2026-12-22 19:01:05'),
(95,2,'complaint_update','Complaint Status: Dismissed','Your report #1 was updated to Dismissed.','/buildback/pages/complaints.php',1,'2026-12-22 19:01:08'),
(96,2,'complaint_update','Complaint Status: Dismissed','Your report #1 was updated to Dismissed.','/buildback/pages/complaints.php',1,'2026-12-22 19:01:28'),
(97,2,'new_order_request','New Direct Order Request!','Meera EcoHomes requested 100 Bags of brisldkfjasl (₹33,000.00).','/buildback/pages/order_flow.php?tx_id=11',1,'2026-12-22 19:03:17'),
(98,3,'deal_confirmed','Order Confirmed — Proceed to Payment','Order TX-BB-B54C9F is confirmed by both parties.','/buildback/pages/order_flow.php?tx_id=11',0,'2026-12-22 19:09:06'),
(99,2,'payment_marked','Payment Sent by Buyer','Buyer marked ₹33,000.00 paid via UPI for TX-BB-B54C9F.','/buildback/pages/order_flow.php?tx_id=11',1,'2026-12-22 19:09:22'),
(100,3,'payment_confirmed','Payment Confirmed by Seller!','Seller confirmed receiving ₹33,000.00 for TX-BB-B54C9F.','/buildback/pages/order_flow.php?tx_id=11',0,'2026-12-22 19:09:53'),
(101,2,'new_order_request','New Direct Order Request!','Meera EcoHomes requested 22 Units of Heavy Duty Cast Iron Gate Valves & Fittings (₹6,600.00).','/buildback/pages/order_flow.php?tx_id=12',1,'2026-12-22 21:02:23'),
(102,3,'deal_confirmed','Order Confirmed — Proceed to Payment','Order TX-BB-96081C is confirmed by both parties.','/buildback/pages/order_flow.php?tx_id=12',0,'2026-12-22 21:02:52'),
(103,2,'payment_confirmed','Payment Received (UPI)','Buyer paid ₹6,600.00 via UPI (Ref: UPI-BB-08E0AC) for TX-BB-96081C. Automatically marked Paid.','/buildback/pages/order_flow.php?tx_id=12',0,'2026-12-22 21:03:10'),
(104,2,'complaint_update','Complaint Status: Dismissed','Your report #1 was updated to Dismissed.','/buildback/pages/complaints.php',0,'2026-12-22 22:21:22'),
(105,2,'new_review','New Buyer Review (5★)','Meera EcoHomes rated order TX-BB-96081C (5/5).','/buildback/pages/reviews.php?view=received',0,'2026-12-22 22:42:45');
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `offers`
--

DROP TABLE IF EXISTS `offers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `offers` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` int(10) unsigned NOT NULL,
  `material_id` int(10) unsigned NOT NULL,
  `buyer_id` int(10) unsigned NOT NULL,
  `seller_id` int(10) unsigned NOT NULL,
  `offered_by` int(10) unsigned NOT NULL,
  `quantity` decimal(12,2) NOT NULL DEFAULT 1.00,
  `unit_price` decimal(12,2) NOT NULL,
  `total_price` decimal(12,2) NOT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `status` enum('pending','countered','accepted','rejected','expired','confirmed') NOT NULL DEFAULT 'pending',
  `expires_at` datetime NOT NULL,
  `responded_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_offer_conv` (`conversation_id`),
  KEY `fk_offer_material` (`material_id`),
  KEY `fk_offer_buyer` (`buyer_id`),
  KEY `fk_offer_seller` (`seller_id`),
  KEY `fk_offer_by` (`offered_by`),
  KEY `idx_offer_status_exp` (`status`,`expires_at`),
  CONSTRAINT `fk_offer_buyer` FOREIGN KEY (`buyer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_offer_by` FOREIGN KEY (`offered_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_offer_conv` FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_offer_material` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_offer_seller` FOREIGN KEY (`seller_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `offers`
--

LOCK TABLES `offers` WRITE;
/*!40000 ALTER TABLE `offers` DISABLE KEYS */;
INSERT INTO `offers` VALUES
(1,3,19,11,10,11,1.00,0.01,0.01,NULL,'countered','2026-12-23 11:39:58','2026-12-21 11:41:41','2026-12-21 11:39:58'),
(2,3,19,11,10,10,1.00,0.01,0.01,NULL,'accepted','2026-12-23 11:41:28','2026-12-21 11:41:36','2026-12-21 11:41:28'),
(3,3,19,11,10,10,1.00,12000.00,12000.00,'a','countered','2026-12-23 11:41:41','2026-12-21 11:42:09','2026-12-21 11:41:41'),
(4,3,19,11,10,11,1.00,11000.00,11000.00,'mghk','accepted','2026-12-23 11:42:09','2026-12-21 11:45:25','2026-12-21 11:42:09'),
(5,4,20,3,2,2,100.00,1900.00,190000.00,NULL,'accepted','2026-12-23 12:22:27','2026-12-21 12:22:31','2026-12-21 12:22:27'),
(6,5,1,3,2,3,2500.00,16500.00,41250000.00,NULL,'accepted','2026-12-23 12:32:21','2026-12-21 12:33:26','2026-12-21 12:32:21'),
(7,6,22,3,2,3,10.00,1900.00,19000.00,NULL,'accepted','2026-12-23 12:50:03','2026-12-21 12:50:12','2026-12-21 12:50:03'),
(8,7,24,3,2,3,100.00,2400.00,240000.00,NULL,'accepted','2026-12-23 14:57:51','2026-12-21 14:58:06','2026-12-21 14:57:51');
/*!40000 ALTER TABLE `offers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `price_predictions`
--

DROP TABLE IF EXISTS `price_predictions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `price_predictions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `material_id` int(10) unsigned DEFAULT NULL,
  `category_id` int(10) unsigned NOT NULL,
  `reference_price` decimal(12,2) NOT NULL,
  `material_condition` enum('New','Good','Average','Damaged') NOT NULL,
  `quantity` decimal(12,2) NOT NULL DEFAULT 1.00,
  `age_months` int(10) unsigned DEFAULT NULL,
  `location_city` varchar(120) DEFAULT NULL,
  `predicted_price` decimal(12,2) DEFAULT NULL,
  `min_price` decimal(12,2) DEFAULT NULL,
  `max_price` decimal(12,2) DEFAULT NULL,
  `seller_price` decimal(12,2) DEFAULT NULL,
  `training_samples_count` int(10) unsigned NOT NULL DEFAULT 0,
  `model_r2_score` decimal(6,4) DEFAULT NULL,
  `status` enum('predicted','insufficient_data') NOT NULL DEFAULT 'predicted',
  `details_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`details_json`)),
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_pp_user` (`user_id`),
  KEY `fk_pp_mat` (`material_id`),
  KEY `idx_pp_cat` (`category_id`,`created_at`),
  CONSTRAINT `fk_pp_cat` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pp_mat` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_pp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `price_predictions`
--

LOCK TABLES `price_predictions` WRITE;
/*!40000 ALTER TABLE `price_predictions` DISABLE KEYS */;
INSERT INTO `price_predictions` VALUES
(1,3,NULL,1,0.00,'New',100.00,3,'Bengaluru',788.55,725.47,851.64,NULL,440,0.9408,'predicted','{\"status\":\"predicted\",\"model\":\"scikit-learn RandomForestRegressor (CSV + Live DB)\",\"training_samples_count\":440,\"csv_samples_count\":420,\"db_samples_count\":20,\"model_r2_score\":0.9408,\"predicted_price\":788.55,\"predicted_unit_price\":7.89,\"reference_total_price\":1045,\"retention_pct\":75.5,\"min_price\":725.47,\"max_price\":851.64,\"comparison\":null}','2026-12-17 20:26:50'),
(2,3,NULL,1,0.00,'Average',100.00,3,'Pune',517.89,476.46,559.32,NULL,440,0.9408,'predicted','{\"status\":\"predicted\",\"model\":\"scikit-learn RandomForestRegressor (CSV + Live DB)\",\"training_samples_count\":440,\"csv_samples_count\":420,\"db_samples_count\":20,\"model_r2_score\":0.9408,\"predicted_price\":517.89,\"predicted_unit_price\":5.18,\"reference_total_price\":1045,\"retention_pct\":49.6,\"min_price\":476.46,\"max_price\":559.32,\"comparison\":null,\"unit\":\"Pieces\",\"category_name\":\"Bricks\",\"condition_used\":\"Average\"}','2026-12-17 20:30:50'),
(3,3,NULL,1,0.00,'Good',100.00,3,'Pune',756.51,695.99,817.04,NULL,440,0.9408,'predicted','{\"status\":\"predicted\",\"model\":\"scikit-learn RandomForestRegressor (CSV + Live DB)\",\"training_samples_count\":440,\"csv_samples_count\":420,\"db_samples_count\":20,\"model_r2_score\":0.9408,\"predicted_price\":756.51,\"predicted_unit_price\":7.57,\"reference_total_price\":1045,\"retention_pct\":72.4,\"min_price\":695.99,\"max_price\":817.04,\"comparison\":null,\"unit\":\"Pieces\",\"category_name\":\"Bricks\",\"condition_used\":\"Good\"}','2026-12-17 20:36:14'),
(4,3,NULL,1,0.00,'New',100.00,3,'Bengaluru',788.55,725.47,851.64,NULL,440,0.9408,'predicted','{\"status\":\"predicted\",\"model\":\"scikit-learn RandomForestRegressor (CSV + Live DB)\",\"training_samples_count\":440,\"csv_samples_count\":420,\"db_samples_count\":20,\"model_r2_score\":0.9408,\"predicted_price\":788.55,\"predicted_unit_price\":7.89,\"reference_total_price\":1045,\"retention_pct\":75.5,\"min_price\":725.47,\"max_price\":851.64,\"comparison\":null,\"unit\":\"Pieces\",\"category_name\":\"Bricks\",\"condition_used\":\"New\"}','2026-12-17 20:37:16'),
(5,NULL,NULL,1,0.00,'New',100.00,3,'wayanad',803.78,739.48,868.08,NULL,440,0.9408,'predicted','{\"status\":\"predicted\",\"model\":\"scikit-learn RandomForestRegressor (CSV + Live DB)\",\"training_samples_count\":440,\"csv_samples_count\":420,\"db_samples_count\":20,\"model_r2_score\":0.9408,\"predicted_price\":803.78,\"predicted_unit_price\":8.04,\"reference_total_price\":1045,\"retention_pct\":76.9,\"min_price\":739.48,\"max_price\":868.08,\"comparison\":null,\"unit\":\"Pieces\",\"category_name\":\"Bricks\",\"condition_used\":\"New\"}','2026-12-17 20:43:12'),
(6,NULL,NULL,2,0.00,'New',100.00,3,'wayanad',34594.39,31826.84,37361.94,NULL,440,0.9408,'predicted','{\"status\":\"predicted\",\"model\":\"scikit-learn RandomForestRegressor (CSV + Live DB)\",\"training_samples_count\":440,\"csv_samples_count\":420,\"db_samples_count\":20,\"model_r2_score\":0.9408,\"predicted_price\":34594.39,\"predicted_unit_price\":345.94,\"reference_total_price\":41054,\"retention_pct\":84.3,\"min_price\":31826.84,\"max_price\":37361.94,\"comparison\":null,\"unit\":\"Bags\",\"category_name\":\"Cement\",\"condition_used\":\"New\"}','2026-12-17 20:44:37'),
(7,3,NULL,1,0.00,'Good',100.00,3,'Pune',756.51,695.99,817.04,NULL,440,0.9408,'predicted','{\"status\":\"predicted\",\"model\":\"scikit-learn RandomForestRegressor (CSV + Live DB)\",\"training_samples_count\":440,\"csv_samples_count\":420,\"db_samples_count\":20,\"model_r2_score\":0.9408,\"predicted_price\":756.51,\"predicted_unit_price\":7.57,\"reference_total_price\":1045,\"retention_pct\":72.4,\"min_price\":695.99,\"max_price\":817.04,\"comparison\":null,\"unit\":\"Pieces\",\"category_name\":\"Bricks\",\"condition_used\":\"Good\"}','2026-12-17 20:50:48'),
(8,3,NULL,1,0.00,'Good',100.00,3,'Pune',756.51,695.99,817.04,NULL,440,0.9408,'predicted','{\"status\":\"predicted\",\"model\":\"scikit-learn RandomForestRegressor (CSV + Live DB)\",\"training_samples_count\":440,\"csv_samples_count\":420,\"db_samples_count\":20,\"model_r2_score\":0.9408,\"predicted_price\":756.51,\"predicted_unit_price\":7.57,\"reference_total_price\":1045,\"retention_pct\":72.4,\"min_price\":695.99,\"max_price\":817.04,\"comparison\":null,\"unit\":\"Pieces\",\"category_name\":\"Bricks\",\"condition_used\":\"Good\"}','2026-12-17 20:51:11'),
(9,3,NULL,1,0.00,'Damaged',100.00,3,'Pune',361.15,294.73,417.32,NULL,440,0.9408,'predicted','{\"status\":\"predicted\",\"model\":\"scikit-learn RandomForestRegressor (CSV + Live DB)\",\"training_samples_count\":440,\"csv_samples_count\":420,\"db_samples_count\":20,\"model_r2_score\":0.9408,\"predicted_price\":361.15,\"predicted_unit_price\":3.61,\"reference_total_price\":1045,\"retention_pct\":34.6,\"min_price\":294.73,\"max_price\":417.32,\"comparison\":null,\"unit\":\"Pieces\",\"category_name\":\"Bricks\",\"condition_used\":\"Damaged\"}','2026-12-17 20:51:19'),
(10,3,NULL,1,0.00,'Good',100.00,3,'Pune',756.51,695.99,817.04,NULL,440,0.9408,'predicted','{\"status\":\"predicted\",\"model\":\"scikit-learn RandomForestRegressor (CSV + Live DB)\",\"training_samples_count\":440,\"csv_samples_count\":420,\"db_samples_count\":20,\"model_r2_score\":0.9408,\"predicted_price\":756.51,\"predicted_unit_price\":7.57,\"reference_total_price\":1045,\"retention_pct\":72.4,\"min_price\":695.99,\"max_price\":817.04,\"comparison\":null,\"unit\":\"Pieces\",\"category_name\":\"Bricks\",\"condition_used\":\"Good\"}','2026-12-17 20:52:10'),
(11,3,2,4,59500.00,'Good',850.00,3,'Bengaluru',46969.31,43211.77,50726.86,49300.00,440,0.9408,'predicted','{\"status\":\"predicted\",\"model\":\"scikit-learn RandomForestRegressor (CSV + Live DB)\",\"training_samples_count\":440,\"csv_samples_count\":420,\"db_samples_count\":20,\"model_r2_score\":0.9408,\"predicted_price\":46969.31,\"predicted_unit_price\":55.26,\"reference_total_price\":59500,\"retention_pct\":78.9,\"min_price\":43211.77,\"max_price\":50726.86,\"comparison\":{\"seller_price\":49300,\"difference_pct\":5,\"verdict\":\"Fair Market Price\"},\"unit\":\"Kg\",\"category_name\":\"Steel\",\"condition_used\":\"Good\"}','2026-12-17 20:58:53'),
(12,1,NULL,1,0.00,'Average',1.00,NULL,'Bengaluru',5.36,4.81,6.02,NULL,440,0.9408,'predicted','{\"status\":\"predicted\",\"model\":\"scikit-learn RandomForestRegressor (CSV + Live DB)\",\"training_samples_count\":440,\"csv_samples_count\":420,\"db_samples_count\":20,\"model_r2_score\":0.9408,\"predicted_price\":5.36,\"predicted_unit_price\":5.36,\"reference_total_price\":10.45,\"retention_pct\":51.3,\"min_price\":4.81,\"max_price\":6.02,\"comparison\":null,\"unit\":\"Pieces\",\"category_name\":\"Bricks\",\"condition_used\":\"Average\"}','2026-12-17 21:03:21'),
(13,3,NULL,1,0.00,'Damaged',100.00,3,'Pune',361.15,294.73,417.32,NULL,440,0.9408,'predicted','{\"status\":\"predicted\",\"model\":\"scikit-learn RandomForestRegressor (CSV + Live DB)\",\"training_samples_count\":440,\"csv_samples_count\":420,\"db_samples_count\":20,\"model_r2_score\":0.9408,\"predicted_price\":361.15,\"predicted_unit_price\":3.61,\"reference_total_price\":1045,\"retention_pct\":34.6,\"min_price\":294.73,\"max_price\":417.32,\"comparison\":null,\"unit\":\"Pieces\",\"category_name\":\"Bricks\",\"condition_used\":\"Damaged\"}','2026-12-17 21:03:27'),
(14,3,NULL,14,0.00,'Damaged',100.00,3,'Pune',76468.63,60392.94,93931.70,NULL,440,0.9408,'predicted','{\"status\":\"predicted\",\"model\":\"scikit-learn RandomForestRegressor (CSV + Live DB)\",\"training_samples_count\":440,\"csv_samples_count\":420,\"db_samples_count\":20,\"model_r2_score\":0.9408,\"predicted_price\":76468.63,\"predicted_unit_price\":764.69,\"reference_total_price\":240278,\"retention_pct\":31.8,\"min_price\":60392.94,\"max_price\":93931.7,\"comparison\":null,\"unit\":\"Units\",\"category_name\":\"Other Construction Materials\",\"condition_used\":\"Damaged\"}','2026-12-17 21:03:55'),
(15,3,NULL,4,0.00,'Damaged',100.00,3,'Pune',2284.19,1735.58,2727.61,NULL,650,0.9493,'predicted','{\"status\":\"predicted\",\"model\":\"scikit-learn RandomForestRegressor (CSV + Live DB)\",\"material_subtype\":\"Standard\",\"training_samples_count\":650,\"csv_samples_count\":630,\"db_samples_count\":20,\"model_r2_score\":0.9493,\"predicted_price\":2284.19,\"predicted_unit_price\":22.84,\"reference_total_price\":7037.5,\"retention_pct\":32.5,\"min_price\":1735.58,\"max_price\":2727.61,\"comparison\":null,\"unit\":\"Kg\",\"category_name\":\"Steel\",\"condition_used\":\"Damaged\"}','2026-12-17 21:07:12'),
(16,2,NULL,1,0.00,'Good',100.00,3,'Bengaluru',2499.66,2196.67,2845.00,NULL,28,0.0239,'predicted','{\"status\":\"predicted\",\"model\":\"Random Forest Regression (45 CART Trees, NumPy)\",\"material_subtype\":\"Red Clay Wire-Cut Bricks\",\"training_samples_count\":28,\"csv_samples_count\":0,\"db_samples_count\":28,\"model_r2_score\":0.0239,\"predicted_price\":2499.66,\"predicted_unit_price\":25,\"reference_total_price\":3000,\"retention_pct\":83.3,\"min_price\":2196.67,\"max_price\":2845,\"comparison\":null,\"unit\":\"Pieces\",\"category_name\":\"Bricks\",\"condition_used\":\"Good\"}','2026-12-21 14:35:09'),
(17,2,24,1,3000.00,'Good',100.00,1,'Kozhikode',2402.19,2210.01,2594.36,2400.00,29,0.1873,'predicted','{\"status\":\"predicted\",\"model\":\"Random Forest Regression (45 CART Trees, NumPy)\",\"material_subtype\":\"Red Clay Wire-Cut Bricks\",\"training_samples_count\":29,\"csv_samples_count\":0,\"db_samples_count\":29,\"model_r2_score\":0.1873,\"predicted_price\":2402.19,\"predicted_unit_price\":24.02,\"reference_total_price\":3000,\"retention_pct\":80.1,\"min_price\":2210.01,\"max_price\":2594.36,\"comparison\":{\"seller_price\":2400,\"difference_pct\":-0.1,\"verdict\":\"Fair Market Price\"},\"unit\":\"Pieces\",\"category_name\":\"Bricks\",\"condition_used\":\"Good\"}','2026-12-21 14:56:06');
/*!40000 ALTER TABLE `price_predictions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `quality_reports`
--

DROP TABLE IF EXISTS `quality_reports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `quality_reports` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `material_id` int(10) unsigned DEFAULT NULL,
  `image_path` varchar(255) NOT NULL,
  `detected_defects` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`detected_defects`)),
  `estimated_condition` enum('Good','Average','Damaged','Unavailable') NOT NULL DEFAULT 'Unavailable',
  `quality_score` decimal(5,2) DEFAULT NULL,
  `analysis_summary` text NOT NULL,
  `metrics_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`metrics_json`)),
  `analysis_status` enum('completed','unavailable') NOT NULL DEFAULT 'completed',
  `analyzed_at` datetime NOT NULL DEFAULT current_timestamp(),
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_qr_mat` (`material_id`),
  KEY `idx_qr_user` (`user_id`,`analyzed_at`),
  CONSTRAINT `fk_qr_mat` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_qr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `quality_reports`
--

LOCK TABLES `quality_reports` WRITE;
/*!40000 ALTER TABLE `quality_reports` DISABLE KEYS */;
INSERT INTO `quality_reports` VALUES
(1,3,NULL,'uploads/quality/6f9bec79f709d9f5560aab20_1797519455.jpg','[{\"type\":\"cracks\",\"label\":\"Visible Cracks \\/ Sharp Fractures\",\"severity\":\"Moderate\",\"confidence_pct\":30.1},{\"type\":\"rust\",\"label\":\"Surface Rust \\/ Oxidation Patches\",\"severity\":\"High\",\"confidence_pct\":80.1}]','Average',64.03,'CV heuristic fallback analyzed 512x384px and rated it AVERAGE (not good). Detected issues: Visible Cracks / Sharp Fractures, Surface Rust / Oxidation Patches. Quality score: 64.0/100. (Train an ML model via ai/train_quality_model.py for learned predictions.)','{\"model_used\":\"cv_heuristic_fallback\",\"material_type\":\"auto\",\"analyzed_resolution\":\"512x384\",\"sharp_crack_edge_pct\":4.64,\"rust_coverage_pct\":19.5,\"void_chipping_pct\":0,\"surface_texture_std\":0.1044,\"mean_edge_gradient\":0.2147}','completed','2026-12-17 20:27:35','2026-12-17 20:27:35'),
(2,3,NULL,'uploads/quality/398a9ec4050afd77398bbb4d_1797519643.jpg','[{\"type\":\"cracks\",\"label\":\"Visible Cracks \\/ Sharp Fractures\",\"severity\":\"Moderate\",\"confidence_pct\":30.1},{\"type\":\"rust\",\"label\":\"Surface Rust \\/ Oxidation Patches\",\"severity\":\"High\",\"confidence_pct\":80.1}]','Average',64.03,'CV heuristic fallback analyzed 512x384px and rated it AVERAGE (not good). Detected issues: Visible Cracks / Sharp Fractures, Surface Rust / Oxidation Patches. Quality score: 64.0/100. (Train an ML model via ai/train_quality_model.py for learned predictions.)','{\"model_used\":\"cv_heuristic_fallback\",\"material_type\":\"brick\",\"analyzed_resolution\":\"512x384\",\"sharp_crack_edge_pct\":4.64,\"rust_coverage_pct\":19.5,\"void_chipping_pct\":0,\"surface_texture_std\":0.1044,\"mean_edge_gradient\":0.2147}','completed','2026-12-17 20:30:44','2026-12-17 20:30:44'),
(3,3,NULL,'uploads/quality/10509ff1ba017bca53984048_1797519967.jpeg','[]','Good',82.41,'CV heuristic fallback (288x512px) found uniform texture with minimal cracks, corrosion, or voids. Estimated condition: Good (82.4/100).','{\"model_used\":\"cv_heuristic_fallback\",\"material_type\":\"brick\",\"analyzed_resolution\":\"288x512\",\"sharp_crack_edge_pct\":2.34,\"rust_coverage_pct\":2.31,\"void_chipping_pct\":0.19,\"surface_texture_std\":0.0996,\"mean_edge_gradient\":0.1048}','completed','2026-12-17 20:36:08','2026-12-17 20:36:08'),
(4,3,NULL,'uploads/quality/e7f5d403519a84c8235327b4_1797520842.jpeg','[{\"type\":\"cracks\",\"label\":\"Visible Cracks \\/ Sharp Fractures\",\"severity\":\"Moderate\",\"confidence_pct\":38.5},{\"type\":\"rust\",\"label\":\"Surface Rust \\/ Oxidation Patches\",\"severity\":\"Moderate\",\"confidence_pct\":57.1}]','Good',73.30,'CV heuristic fallback analyzed 512x288px and rated it GOOD. Detected issues: Visible Cracks / Sharp Fractures, Surface Rust / Oxidation Patches. Quality score: 73.3/100. (Train an ML model via ai/train_quality_model.py for learned predictions.)','{\"model_used\":\"cv_heuristic_fallback\",\"material_type\":\"brick\",\"analyzed_resolution\":\"512x288\",\"sharp_crack_edge_pct\":5.92,\"rust_coverage_pct\":6.74,\"void_chipping_pct\":0.07,\"surface_texture_std\":0.0656,\"mean_edge_gradient\":0.1227}','completed','2026-12-17 20:50:42','2026-12-17 20:50:42'),
(5,3,NULL,'uploads/quality/6ccb483de7663f8eaf15d1fd_1797520864.jpg','[{\"type\":\"broken_parts\",\"label\":\"Chipping \\/ Broken Edges \\/ Voids\",\"severity\":\"Moderate\",\"confidence_pct\":53.5}]','Good',80.40,'CV heuristic fallback analyzed 219x230px and rated it GOOD. Detected issues: Chipping / Broken Edges / Voids. Quality score: 80.4/100. (Train an ML model via ai/train_quality_model.py for learned predictions.)','{\"model_used\":\"cv_heuristic_fallback\",\"material_type\":\"brick\",\"analyzed_resolution\":\"219x230\",\"sharp_crack_edge_pct\":3.67,\"rust_coverage_pct\":0,\"void_chipping_pct\":2.08,\"surface_texture_std\":0.0504,\"mean_edge_gradient\":0.084}','completed','2026-12-17 20:51:05','2026-12-17 20:51:05'),
(6,3,NULL,'uploads/quality/f7b2575b086c6b18a2396014_1797520873.jpeg','[{\"type\":\"cracks\",\"label\":\"Visible Cracks \\/ Sharp Fractures\",\"severity\":\"High\",\"confidence_pct\":95},{\"type\":\"rust\",\"label\":\"Surface Rust \\/ Oxidation Patches\",\"severity\":\"Moderate\",\"confidence_pct\":63.9},{\"type\":\"surface_damage\",\"label\":\"Surface Wear \\/ Staining \\/ Uneven Texture\",\"severity\":\"Moderate\",\"confidence_pct\":69.1}]','Damaged',34.38,'CV heuristic fallback analyzed 512x341px and rated it DAMAGED (not good). Detected issues: Visible Cracks / Sharp Fractures, Surface Rust / Oxidation Patches, Surface Wear / Staining / Uneven Texture. Quality score: 34.4/100. (Train an ML model via ai/train_quality_model.py for learned predictions.)','{\"model_used\":\"cv_heuristic_fallback\",\"material_type\":\"brick\",\"analyzed_resolution\":\"512x341\",\"sharp_crack_edge_pct\":16.75,\"rust_coverage_pct\":10.5,\"void_chipping_pct\":1.23,\"surface_texture_std\":0.1573,\"mean_edge_gradient\":0.3807}','completed','2026-12-17 20:51:13','2026-12-17 20:51:13'),
(7,3,NULL,'uploads/quality/51dec9c2ce7ac661c621fea7_1797520923.jpeg','[{\"type\":\"surface_damage\",\"label\":\"Surface Wear \\/ Staining \\/ Uneven Texture\",\"severity\":\"Moderate\",\"confidence_pct\":73.4}]','Good',74.89,'CV heuristic fallback analyzed 512x512px and rated it GOOD. Detected issues: Surface Wear / Staining / Uneven Texture. Quality score: 74.9/100. (Train an ML model via ai/train_quality_model.py for learned predictions.)','{\"model_used\":\"cv_heuristic_fallback\",\"material_type\":\"brick\",\"analyzed_resolution\":\"512x512\",\"sharp_crack_edge_pct\":1.84,\"rust_coverage_pct\":0.24,\"void_chipping_pct\":0.85,\"surface_texture_std\":0.148,\"mean_edge_gradient\":0.0514}','completed','2026-12-17 20:52:04','2026-12-17 20:52:04'),
(8,1,NULL,'uploads/quality/e4b06aa2a7b5cfa27101d07f_1797521534.png','[]','Unavailable',NULL,'Image appears to be a UI screenshot, document, or dark backdrop rather than a building material.','{\"model_used\":\"relevance_gate\",\"material_type\":\"brick\",\"analyzed_resolution\":\"362x512\",\"gray_std\":0.1197,\"unique_quant_colors\":138,\"white_flat_pct\":82.04,\"black_flat_pct\":0,\"foliage_green_pct\":0,\"sky_blue_pct\":0,\"neon_magenta_pct\":0.04,\"detected_faces\":0}','unavailable','2026-12-17 21:02:15','2026-12-17 21:02:15'),
(9,1,NULL,'uploads/quality/d996e16aec94ccecb62b8289_1797521548.jpg','[]','Unavailable',NULL,'Image is too blank, uniform, or low-detail to inspect a construction material.','{\"model_used\":\"relevance_gate\",\"material_type\":\"brick\",\"analyzed_resolution\":\"219x230\",\"gray_std\":0.161,\"unique_quant_colors\":16,\"white_flat_pct\":0,\"black_flat_pct\":90.08,\"foliage_green_pct\":0,\"sky_blue_pct\":0,\"neon_magenta_pct\":0,\"detected_faces\":0}','unavailable','2026-12-17 21:02:29','2026-12-17 21:02:29'),
(10,3,NULL,'uploads/quality/b09da46fdbb36037f23ed986_1797521551.jpeg','[]','Unavailable',NULL,'Image appears to be a UI screenshot, document, or dark backdrop rather than a building material.','{\"model_used\":\"relevance_gate\",\"material_type\":\"brick\",\"analyzed_resolution\":\"512x512\",\"gray_std\":0.3288,\"unique_quant_colors\":299,\"white_flat_pct\":7.26,\"black_flat_pct\":76.62,\"foliage_green_pct\":0,\"sky_blue_pct\":0,\"neon_magenta_pct\":0,\"detected_faces\":0}','unavailable','2026-12-17 21:02:33','2026-12-17 21:02:33'),
(11,1,NULL,'uploads/quality/9242a57b3f1c39bc543b443e_1797521593.jpg','[{\"type\":\"cracks\",\"label\":\"Visible Cracks \\/ Sharp Fractures\",\"severity\":\"Moderate\",\"confidence_pct\":30.1},{\"type\":\"rust\",\"label\":\"Surface Rust \\/ Oxidation Patches\",\"severity\":\"High\",\"confidence_pct\":80.1}]','Average',64.03,'CV heuristic fallback analyzed 512x384px and rated it AVERAGE (not good). Detected issues: Visible Cracks / Sharp Fractures, Surface Rust / Oxidation Patches. Quality score: 64.0/100. (Train an ML model via ai/train_quality_model.py for learned predictions.)','{\"model_used\":\"cv_heuristic_fallback\",\"material_type\":\"brick\",\"analyzed_resolution\":\"512x384\",\"sharp_crack_edge_pct\":4.64,\"rust_coverage_pct\":19.5,\"void_chipping_pct\":0,\"surface_texture_std\":0.1044,\"mean_edge_gradient\":0.2147}','completed','2026-12-17 21:03:15','2026-12-17 21:03:15'),
(12,3,NULL,'uploads/quality/f9ee319dfc2dbdb6543d4f5d_1797521600.jpg','[{\"type\":\"cracks\",\"label\":\"Visible Cracks \\/ Sharp Fractures\",\"severity\":\"High\",\"confidence_pct\":95},{\"type\":\"rust\",\"label\":\"Surface Rust \\/ Oxidation Patches\",\"severity\":\"Moderate\",\"confidence_pct\":53.4},{\"type\":\"broken_parts\",\"label\":\"Chipping \\/ Broken Edges \\/ Voids\",\"severity\":\"High\",\"confidence_pct\":77.3},{\"type\":\"surface_damage\",\"label\":\"Surface Wear \\/ Staining \\/ Uneven Texture\",\"severity\":\"High\",\"confidence_pct\":85.5}]','Damaged',23.81,'CV heuristic fallback analyzed 512x279px and rated it DAMAGED (not good). Detected issues: Visible Cracks / Sharp Fractures, Surface Rust / Oxidation Patches, Chipping / Broken Edges / Voids, Surface Wear / Staining / Uneven Texture. Quality score: 23.8/100. (Train an ML model via ai/train_quality_model.py for learned predictions.)','{\"model_used\":\"cv_heuristic_fallback\",\"material_type\":\"brick\",\"analyzed_resolution\":\"512x279\",\"sharp_crack_edge_pct\":17.91,\"rust_coverage_pct\":4.67,\"void_chipping_pct\":5.73,\"surface_texture_std\":0.1814,\"mean_edge_gradient\":0.4172}','completed','2026-12-17 21:03:21','2026-12-17 21:03:21'),
(13,3,NULL,'uploads/quality/db43a5154a5105a70d43f243_1797521627.jpg','[{\"type\":\"cracks\",\"label\":\"Visible Cracks \\/ Sharp Fractures\",\"severity\":\"High\",\"confidence_pct\":95},{\"type\":\"rust\",\"label\":\"Surface Rust \\/ Oxidation Patches\",\"severity\":\"Moderate\",\"confidence_pct\":53.4},{\"type\":\"broken_parts\",\"label\":\"Chipping \\/ Broken Edges \\/ Voids\",\"severity\":\"High\",\"confidence_pct\":77.3},{\"type\":\"surface_damage\",\"label\":\"Surface Wear \\/ Staining \\/ Uneven Texture\",\"severity\":\"High\",\"confidence_pct\":85.5}]','Damaged',23.81,'CV heuristic fallback analyzed 512x279px and rated it DAMAGED (not good). Detected issues: Visible Cracks / Sharp Fractures, Surface Rust / Oxidation Patches, Chipping / Broken Edges / Voids, Surface Wear / Staining / Uneven Texture. Quality score: 23.8/100. (Train an ML model via ai/train_quality_model.py for learned predictions.)','{\"model_used\":\"cv_heuristic_fallback\",\"material_type\":\"auto\",\"analyzed_resolution\":\"512x279\",\"sharp_crack_edge_pct\":17.91,\"rust_coverage_pct\":4.67,\"void_chipping_pct\":5.73,\"surface_texture_std\":0.1814,\"mean_edge_gradient\":0.4172}','completed','2026-12-17 21:03:48','2026-12-17 21:03:48'),
(14,3,NULL,'uploads/quality/e9cd4aff7ecf8a1fed9ebe93_1797521822.jpg','[{\"type\":\"cracks\",\"label\":\"Visible Cracks \\/ Sharp Fractures\",\"severity\":\"High\",\"confidence_pct\":95},{\"type\":\"broken_parts\",\"label\":\"Chipping \\/ Broken Edges \\/ Voids\",\"severity\":\"Moderate\",\"confidence_pct\":68.4},{\"type\":\"surface_damage\",\"label\":\"Surface Wear \\/ Staining \\/ Uneven Texture\",\"severity\":\"High\",\"confidence_pct\":90}]','Damaged',31.53,'CV heuristic fallback analyzed 512x341px and rated it DAMAGED (not good). Detected issues: Visible Cracks / Sharp Fractures, Chipping / Broken Edges / Voids, Surface Wear / Staining / Uneven Texture. Quality score: 31.5/100. (Train an ML model via ai/train_quality_model.py for learned predictions.)','{\"model_used\":\"cv_heuristic_fallback\",\"material_type\":\"steel\",\"analyzed_resolution\":\"512x341\",\"sharp_crack_edge_pct\":53.77,\"rust_coverage_pct\":0,\"void_chipping_pct\":4.36,\"surface_texture_std\":0.1963,\"mean_edge_gradient\":0.9013}','completed','2026-12-17 21:07:04','2026-12-17 21:07:04'),
(15,3,NULL,'uploads/quality/b05540df11a5973ec5100a31_1797522279.png','[]','Unavailable',NULL,'Image is too blank, uniform, or low-detail to inspect a construction material.','{\"model_used\":\"relevance_gate\",\"material_type\":\"sand\",\"analyzed_resolution\":\"447x447\",\"gray_std\":0.0234,\"unique_quant_colors\":16,\"white_flat_pct\":0,\"black_flat_pct\":99.78,\"foliage_green_pct\":0,\"sky_blue_pct\":0,\"neon_magenta_pct\":0,\"detected_faces\":0}','unavailable','2026-12-17 21:14:40','2026-12-17 21:14:40'),
(16,1,NULL,'uploads/quality/8cddd245e73dac247f34cf96_1797843836.jpg','[]','Unavailable',NULL,'Image appears to be a UI screenshot, document, or dark backdrop rather than a building material.','{\"model_used\":\"relevance_gate\",\"material_type\":\"brick\",\"analyzed_resolution\":\"510x365\",\"gray_std\":0.3689,\"unique_quant_colors\":560,\"white_flat_pct\":37.19,\"black_flat_pct\":1.29,\"foliage_green_pct\":0.05,\"sky_blue_pct\":0.03,\"neon_magenta_pct\":0,\"detected_faces\":0}','unavailable','2026-12-21 14:33:58','2026-12-21 14:33:58');
/*!40000 ALTER TABLE `quality_reports` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reviews`
--

DROP TABLE IF EXISTS `reviews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reviews` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `reviewer_id` int(10) unsigned NOT NULL,
  `target_user_id` int(10) unsigned NOT NULL,
  `review_type` enum('seller','driver') NOT NULL,
  `transaction_id` int(10) unsigned DEFAULT NULL,
  `booking_id` int(10) unsigned DEFAULT NULL,
  `rating` tinyint(3) unsigned NOT NULL,
  `comment` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_rev_reviewer` (`reviewer_id`),
  KEY `fk_rev_tx` (`transaction_id`),
  KEY `fk_rev_booking` (`booking_id`),
  KEY `idx_rev_target` (`target_user_id`,`review_type`),
  CONSTRAINT `fk_rev_booking` FOREIGN KEY (`booking_id`) REFERENCES `transport_bookings` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rev_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rev_target` FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rev_tx` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reviews`
--

LOCK TABLES `reviews` WRITE;
/*!40000 ALTER TABLE `reviews` DISABLE KEYS */;
INSERT INTO `reviews` VALUES
(1,3,2,'seller',1,NULL,5,'Clean palletized bricks, exact count and smooth site pickup.','2026-12-16 20:30:53'),
(2,11,9,'driver',NULL,1,4,'','2026-12-21 11:49:26'),
(3,3,2,'seller',5,NULL,4,'good','2026-12-21 12:23:42'),
(4,3,5,'driver',NULL,5,5,'good','2026-12-21 12:41:32'),
(5,3,5,'driver',NULL,6,1,'very bad','2026-12-21 12:54:52'),
(6,3,5,'driver',NULL,7,1,'chengayikkondonnum pattula nalla delay aan','2026-12-21 15:05:02'),
(8,3,2,'seller',12,NULL,5,'','2026-12-22 22:42:45');
/*!40000 ALTER TABLE `reviews` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `system_settings`
--

DROP TABLE IF EXISTS `system_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `system_settings` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `setting_group` varchar(60) NOT NULL DEFAULT 'general',
  `description` varchar(255) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sys_key` (`setting_key`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `system_settings`
--

LOCK TABLES `system_settings` WRITE;
/*!40000 ALTER TABLE `system_settings` DISABLE KEYS */;
INSERT INTO `system_settings` VALUES
(1,'site_name','BuildBack','general','Platform display name','2026-12-16 20:30:52'),
(2,'currency_symbol','₹','general','Default currency symbol','2026-12-16 20:30:52'),
(3,'offer_expiry_hours','48','marketplace','Default expiration window for buyer/seller offers','2026-12-16 20:30:52'),
(4,'ai_min_training_samples','15','ai','Minimum listings/transactions required to train Random Forest price predictor','2026-12-16 20:30:52'),
(5,'safety_notice','Always inspect structural integrity, moisture exposure, and batch dates on-site before finalizing payment.','safety','Marketplace buyer safety banner','2026-12-16 20:30:52'),
(6,'support_email','support@buildback.local','general','Platform support email','2026-12-16 20:30:52'),
(7,'require_listing_approval','0','marketplace','Set to 1 to hold new material listings as Inactive until approved by Admin','2026-12-21 15:16:01');
/*!40000 ALTER TABLE `system_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transactions`
--

DROP TABLE IF EXISTS `transactions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `transactions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `transaction_code` varchar(40) NOT NULL,
  `material_id` int(10) unsigned NOT NULL,
  `offer_id` int(10) unsigned DEFAULT NULL,
  `buyer_id` int(10) unsigned NOT NULL,
  `seller_id` int(10) unsigned NOT NULL,
  `agreed_quantity` decimal(12,2) NOT NULL,
  `agreed_unit_price` decimal(12,2) NOT NULL,
  `total_amount` decimal(12,2) NOT NULL,
  `payment_method` enum('Cash','UPI','Bank Transfer') DEFAULT 'Cash',
  `payment_status` enum('unpaid','marked_paid','paid') NOT NULL DEFAULT 'unpaid',
  `payment_reference` varchar(120) DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  `buyer_confirmed` tinyint(1) NOT NULL DEFAULT 0,
  `seller_confirmed` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('pending_confirmation','confirmed','completed','cancelled') NOT NULL DEFAULT 'pending_confirmation',
  `notes` text DEFAULT NULL,
  `confirmed_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tx_code` (`transaction_code`),
  KEY `fk_tx_material` (`material_id`),
  KEY `fk_tx_offer` (`offer_id`),
  KEY `fk_tx_buyer` (`buyer_id`),
  KEY `fk_tx_seller` (`seller_id`),
  KEY `idx_tx_status` (`status`,`created_at`),
  CONSTRAINT `fk_tx_buyer` FOREIGN KEY (`buyer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tx_material` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tx_offer` FOREIGN KEY (`offer_id`) REFERENCES `offers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tx_seller` FOREIGN KEY (`seller_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transactions`
--

LOCK TABLES `transactions` WRITE;
/*!40000 ALTER TABLE `transactions` DISABLE KEYS */;
INSERT INTO `transactions` VALUES
(1,'TX-BB-1001',1,NULL,3,2,500.00,6.40,3200.00,'Cash','paid',NULL,'2026-12-16 20:30:53',1,1,'completed',NULL,'2026-12-16 20:30:53','2026-12-16 20:30:53','2026-12-16 20:30:53'),
(2,'TX-BB-1002',2,NULL,3,4,200.00,56.00,11200.00,'Cash','paid',NULL,'2026-12-16 20:30:53',1,1,'completed',NULL,'2026-12-16 20:30:53','2026-12-16 20:30:53','2026-12-16 20:30:53'),
(3,'TX-BB-3233BF',19,2,11,10,1.00,0.01,0.01,'Cash','unpaid',NULL,NULL,1,0,'cancelled',NULL,NULL,NULL,'2026-12-21 11:41:36'),
(4,'TX-BB-62AFF4',19,4,11,10,1.00,11000.00,11000.00,'Cash','paid',NULL,'2026-12-21 11:45:56',1,1,'completed',NULL,'2026-12-21 11:45:47','2026-12-21 11:45:56','2026-12-21 11:45:25'),
(5,'TX-BB-C2FD50',20,5,3,2,100.00,1900.00,190000.00,'Cash','paid',NULL,'2026-12-21 12:23:05',1,1,'completed',NULL,'2026-12-21 12:23:13','2026-12-21 12:23:19','2026-12-21 12:22:31'),
(6,'TX-BB-3833C6',1,6,3,2,2500.00,16500.00,41250000.00,'UPI','paid',NULL,'2026-12-21 12:34:09',1,1,'completed',NULL,'2026-12-21 12:33:48','2026-12-21 12:42:19','2026-12-21 12:33:26'),
(7,'TX-BB-D9F460',22,7,3,2,10.00,1900.00,19000.00,'Cash','paid',NULL,'2026-12-21 12:50:51',1,1,'completed',NULL,'2026-12-21 12:50:23','2026-12-21 12:54:40','2026-12-21 12:50:12'),
(8,'TX-BB-6764F6',24,8,3,2,100.00,2400.00,240000.00,'UPI','paid',NULL,'2026-12-21 14:58:44',1,1,'completed',NULL,'2026-12-21 14:58:23','2026-12-21 15:04:25','2026-12-21 14:58:06'),
(9,'TX-BB-850527',2,NULL,3,2,850.00,58.00,49300.00,'Cash','paid',NULL,'2026-12-21 15:28:45',1,1,'completed','Direct order request from listing page','2026-12-21 15:28:40','2026-12-21 15:30:13','2026-12-21 15:28:28'),
(10,'TX-BB-418913',21,NULL,1,2,100.00,330.00,33000.00,'Cash','unpaid',NULL,NULL,1,0,'pending_confirmation','Direct order request from listing page',NULL,NULL,'2026-12-22 18:57:27'),
(11,'TX-BB-B54C9F',21,NULL,3,2,100.00,330.00,33000.00,'UPI','paid',NULL,'2026-12-22 19:09:53',1,1,'completed','Direct order request from listing page','2026-12-22 19:09:06','2026-12-22 19:09:56','2026-12-22 19:03:17'),
(12,'TX-BB-96081C',13,NULL,3,2,22.00,300.00,6600.00,'UPI','paid','UPI-BB-08E0AC','2026-12-22 21:03:10',1,1,'completed','Direct order request from listing page','2026-12-22 21:02:52','2026-12-22 21:54:03','2026-12-22 21:02:23');
/*!40000 ALTER TABLE `transactions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transport_bookings`
--

DROP TABLE IF EXISTS `transport_bookings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `transport_bookings` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `booking_code` varchar(40) NOT NULL,
  `transaction_id` int(10) unsigned DEFAULT NULL,
  `material_id` int(10) unsigned DEFAULT NULL,
  `requester_id` int(10) unsigned NOT NULL,
  `driver_id` int(10) unsigned DEFAULT NULL,
  `pickup_address` varchar(255) NOT NULL,
  `pickup_lat` decimal(10,7) DEFAULT NULL,
  `pickup_lng` decimal(10,7) DEFAULT NULL,
  `delivery_address` varchar(255) NOT NULL,
  `delivery_lat` decimal(10,7) DEFAULT NULL,
  `delivery_lng` decimal(10,7) DEFAULT NULL,
  `material_summary` varchar(255) NOT NULL,
  `estimated_weight` varchar(60) DEFAULT NULL,
  `expected_delivery_date` date NOT NULL,
  `proposed_fare` decimal(10,2) NOT NULL,
  `agreed_fare` decimal(10,2) DEFAULT NULL,
  `payment_method` enum('Cash','UPI','Bank Transfer') DEFAULT 'Cash',
  `payment_status` enum('unpaid','marked_paid','paid') NOT NULL DEFAULT 'unpaid',
  `payment_reference` varchar(120) DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  `status` enum('Requested','Accepted','On the Way','Delivered','Cancelled') NOT NULL DEFAULT 'Requested',
  `driver_notes` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_booking_code` (`booking_code`),
  KEY `fk_tb_tx` (`transaction_id`),
  KEY `fk_tb_mat` (`material_id`),
  KEY `fk_tb_req` (`requester_id`),
  KEY `fk_tb_drv` (`driver_id`),
  KEY `idx_tb_status` (`status`,`expected_delivery_date`),
  CONSTRAINT `fk_tb_drv` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tb_mat` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tb_req` FOREIGN KEY (`requester_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tb_tx` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transport_bookings`
--

LOCK TABLES `transport_bookings` WRITE;
/*!40000 ALTER TABLE `transport_bookings` DISABLE KEYS */;
INSERT INTO `transport_bookings` VALUES
(1,'TR-BB-C6A626',4,19,11,3,'vellamunda, vellamunda',NULL,NULL,'rishad@gmail.com, cheeral',NULL,NULL,'brick test (0.00 Pieces)','3','2026-12-23',1200.00,1200.00,'Cash','unpaid',NULL,NULL,'Delivered',NULL,'2026-12-21 11:46:16','2026-12-21 11:47:40'),
(2,'TR-BB-EF50BF',4,19,10,3,'vellamunda, vellamunda',NULL,NULL,'cheeral',NULL,NULL,'brick test (0.00 Pieces)','1000','2026-12-23',1200.00,1200.00,'Cash','unpaid',NULL,NULL,'Delivered',NULL,'2026-12-21 11:51:02','2026-12-21 11:51:16'),
(3,'TR-BB-DB5C20',5,20,3,3,'SH24, Manjeri - Perinthalmanna Road, Nadumannil, Vallikkapatta',NULL,NULL,'Sector 18, Wakad, Pune',NULL,NULL,'cement 100 bags',NULL,'2026-12-23',1200.00,NULL,'Cash','unpaid',NULL,NULL,'Accepted',NULL,'2026-12-21 12:24:01','2026-12-21 12:24:35'),
(4,'TR-BB-6ED84A',6,1,3,NULL,'Whitefield Phase 2, Bengaluru',NULL,NULL,'Sector 18, Wakad, Pune',NULL,NULL,'Red Clay Wire-Cut Bricks (Batch of 2500) (0.00 Pieces)',NULL,'2026-12-23',12000.00,12000.00,'Cash','unpaid',NULL,NULL,'Cancelled',NULL,'2026-12-21 12:34:39','2026-12-21 12:36:23'),
(5,'TR-BB-8F9E48',NULL,NULL,3,1,'Whitefield Phase 2, Bengaluru',NULL,NULL,'Sector 18, Wakad, Pune',NULL,NULL,'Red Clay Wire-Cut Bricks (Batch of 2500) (0.00 Pieces)',NULL,'2026-12-23',1200.00,1200.00,'Cash','paid',NULL,'2026-12-21 12:40:59','Delivered',NULL,'2026-12-21 12:40:07','2026-12-21 12:41:15'),
(6,'TR-BB-5C9AB6',7,22,3,1,'SH24, Manjeri - Perinthalmanna Road, Nadumannil, Vallikkapatta',NULL,NULL,'Sector 18, Wakad, Pune',NULL,NULL,'usman pacha (0.00 Tons)',NULL,'2026-12-23',1200.00,1200.00,'Cash','paid',NULL,'2026-12-21 12:54:38','Delivered',NULL,'2026-12-21 12:51:10','2026-12-21 12:54:40'),
(7,'TR-BB-7ACBDF',8,24,3,1,'91, Mavoor-Medical College Road, Kozhikode',NULL,NULL,'Sector 18, Wakad, Pune',NULL,NULL,'shamshad (0.00 Pieces)',NULL,'2026-12-23',1200.00,1500.00,'Cash','paid',NULL,'2026-12-21 15:04:21','Delivered',NULL,'2026-12-21 14:59:13','2026-12-21 15:04:25'),
(8,'TR-BB-9F0787',9,2,2,1,'Electronic City Phase 1, Bengaluru',12.8452000,77.6602000,'Plot 42, Whitefield Phase 2, Bengaluru',12.9698000,77.7500000,'Fe-550D TMT Steel Rebars 12mm (0.00 Kg)','1.5','2026-12-23',2700.00,NULL,'Cash','paid',NULL,'2026-12-21 15:29:53','Delivered','{\"delivery_otp\":\"5185\"}','2026-12-21 15:29:04','2026-12-21 15:30:13'),
(9,'TR-BB-F63FC7',12,13,3,NULL,'Peenya Industrial Area, Bengaluru',13.0285000,77.5197000,'Sector 18, Wakad, Pune',18.5913000,73.7610000,'Heavy Duty Cast Iron Gate Valves & Fittings (0.00 Units)','1.5','2026-12-24',1200.00,NULL,'Cash','unpaid',NULL,NULL,'Requested','{\"delivery_otp\":\"8072\"}','2026-12-22 21:06:52','2026-12-22 21:06:52');
/*!40000 ALTER TABLE `transport_bookings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transport_offers`
--

DROP TABLE IF EXISTS `transport_offers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `transport_offers` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `booking_id` int(10) unsigned NOT NULL,
  `offered_by` int(10) unsigned NOT NULL,
  `offered_role` enum('requester','driver') NOT NULL,
  `fare_amount` decimal(10,2) NOT NULL,
  `message` varchar(255) DEFAULT NULL,
  `status` enum('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_to_user` (`offered_by`),
  KEY `idx_to_booking` (`booking_id`,`status`),
  CONSTRAINT `fk_to_booking` FOREIGN KEY (`booking_id`) REFERENCES `transport_bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_to_user` FOREIGN KEY (`offered_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transport_offers`
--

LOCK TABLES `transport_offers` WRITE;
/*!40000 ALTER TABLE `transport_offers` DISABLE KEYS */;
INSERT INTO `transport_offers` VALUES
(1,1,11,'requester',1200.00,'Initial proposed transport fare','accepted','2026-12-21 11:46:16'),
(2,1,9,'driver',1200.39,NULL,'rejected','2026-12-21 11:46:55'),
(3,2,10,'requester',1200.00,'Initial proposed transport fare','accepted','2026-12-21 11:51:02'),
(4,3,3,'requester',1200.00,'Initial proposed transport fare','pending','2026-12-21 12:24:01'),
(5,4,3,'requester',12000.00,'Initial proposed transport fare','accepted','2026-12-21 12:34:39'),
(6,5,3,'requester',1200.00,'Initial proposed transport fare','accepted','2026-12-21 12:40:07'),
(7,6,3,'requester',1200.00,'Initial proposed transport fare','accepted','2026-12-21 12:51:10'),
(8,7,3,'requester',1200.00,'Initial proposed transport fare','rejected','2026-12-21 14:59:13'),
(9,7,5,'driver',1500.00,NULL,'accepted','2026-12-21 15:03:12'),
(10,8,2,'requester',2700.00,'Initial proposed transport fare','pending','2026-12-21 15:29:04'),
(11,9,3,'requester',1200.00,'Initial proposed transport fare','pending','2026-12-22 21:06:52');
/*!40000 ALTER TABLE `transport_offers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_activity`
--

DROP TABLE IF EXISTS `user_activity`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_activity` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `session_token` varchar(64) DEFAULT NULL,
  `activity_type` enum('view','search','alert_subscription','comparison','action') NOT NULL,
  `material_id` int(10) unsigned DEFAULT NULL,
  `category_id` int(10) unsigned DEFAULT NULL,
  `search_query` varchar(255) DEFAULT NULL,
  `location_query` varchar(150) DEFAULT NULL,
  `metadata` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`metadata`)),
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_ua_cat` (`category_id`),
  KEY `idx_ua_user_type` (`user_id`,`activity_type`,`created_at`),
  KEY `idx_ua_mat_type` (`material_id`,`activity_type`),
  CONSTRAINT `fk_ua_cat` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ua_mat` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ua_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=61 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_activity`
--

LOCK TABLES `user_activity` WRITE;
/*!40000 ALTER TABLE `user_activity` DISABLE KEYS */;
INSERT INTO `user_activity` VALUES
(1,2,'4jjmroui1melqf8agodts84dq1','view',1,1,NULL,'Bengaluru',NULL,'2026-12-17 20:41:52'),
(2,3,'k0tndqs4nuq9s4r7e3vuimgo5q','view',5,7,NULL,'Bengaluru',NULL,'2026-12-17 20:43:07'),
(3,3,'k0tndqs4nuq9s4r7e3vuimgo5q','search',NULL,2,NULL,NULL,NULL,'2026-12-17 20:44:46'),
(4,3,'k0tndqs4nuq9s4r7e3vuimgo5q','view',3,2,NULL,'Hyderabad',NULL,'2026-12-17 20:44:51'),
(5,3,'k0tndqs4nuq9s4r7e3vuimgo5q','view',1,1,NULL,'Bengaluru',NULL,'2026-12-17 20:48:00'),
(6,3,'ouacim70cgshi1rggde44ubpsu','view',1,1,NULL,'Bengaluru',NULL,'2026-12-17 20:49:50'),
(7,3,'ouacim70cgshi1rggde44ubpsu','search',NULL,1,NULL,NULL,NULL,'2026-12-17 20:53:54'),
(8,3,'od1ur97iei4pp6vsq7jp8md68o','view',16,1,NULL,'Bengaluru',NULL,'2026-12-17 20:57:37'),
(9,3,'od1ur97iei4pp6vsq7jp8md68o','view',2,4,NULL,'Bengaluru',NULL,'2026-12-17 20:58:17'),
(10,3,'od1ur97iei4pp6vsq7jp8md68o','view',17,14,NULL,'Hyderabad',NULL,'2026-12-17 21:00:28'),
(11,9,'rfpngdd9o2r5h3j0hdamqge86c','view',16,1,NULL,'Bengaluru',NULL,'2026-12-21 10:46:06'),
(12,11,'o1vervnp0nc97sjctrqu3m2joh','view',18,7,NULL,'Pune',NULL,'2026-12-21 11:10:28'),
(13,11,'o1vervnp0nc97sjctrqu3m2joh','search',NULL,3,NULL,NULL,NULL,'2026-12-21 11:11:46'),
(14,11,'o1vervnp0nc97sjctrqu3m2joh','view',5,7,NULL,'Bengaluru',NULL,'2026-12-21 11:13:02'),
(15,10,'71t1jpkjb7ecihpdmfne1ulorp','view',19,1,NULL,'vellamunda',NULL,'2026-12-21 11:37:21'),
(16,11,'o1vervnp0nc97sjctrqu3m2joh','view',19,1,NULL,'vellamunda',NULL,'2026-12-21 11:37:55'),
(17,11,'o1vervnp0nc97sjctrqu3m2joh','search',NULL,4,'steel',NULL,NULL,'2026-12-21 11:43:53'),
(18,11,'o1vervnp0nc97sjctrqu3m2joh','view',2,4,NULL,'Bengaluru',NULL,'2026-12-21 11:44:04'),
(19,11,'o1vervnp0nc97sjctrqu3m2joh','search',NULL,4,'steel',NULL,NULL,'2026-12-21 11:44:23'),
(20,2,'1hdnv9q2f3q8u17j0imrtr5vfg','view',20,1,NULL,'Vallikkapatta',NULL,'2026-12-21 12:11:31'),
(21,3,'72ao2kr721ve5s9po2kqdc6bb4','search',NULL,NULL,'brik',NULL,NULL,'2026-12-21 12:17:25'),
(22,2,'pkthl4l5d6gid9m35g21g072i6','view',21,2,NULL,'Vallikkapatta',NULL,'2026-12-21 12:20:13'),
(23,3,'6pli7nrvie3ndr7ban5o103uq2','view',20,1,NULL,'Vallikkapatta',NULL,'2026-12-21 12:21:48'),
(24,3,'s5eqa1igvqm90ub95mjvg5dcqj','view',1,1,NULL,'Bengaluru',NULL,'2026-12-21 12:32:11'),
(25,3,'9687i9l5f7h74hvhdgrrl28pq4','view',1,1,NULL,'Bengaluru',NULL,'2026-12-21 12:33:10'),
(26,2,'afca85jbviuunrqrq2o80luvfo','view',22,5,NULL,'Vallikkapatta',NULL,'2026-12-21 12:49:19'),
(27,3,'nm7sk819ijc5dbfrl454nindfo','view',22,5,NULL,'Vallikkapatta',NULL,'2026-12-21 12:49:40'),
(28,2,'afca85jbviuunrqrq2o80luvfo','view',22,5,NULL,'Vallikkapatta',NULL,'2026-12-21 12:50:08'),
(29,NULL,'et1qlhav418jeh5pno145b7992','view',21,2,NULL,'Vallikkapatta',NULL,'2026-12-21 13:16:49'),
(30,2,'oo56limc04b1nc30247647du80','view',21,2,NULL,'Vallikkapatta',NULL,'2026-12-21 13:16:55'),
(31,2,'oo56limc04b1nc30247647du80','view',21,2,NULL,'Vallikkapatta',NULL,'2026-12-21 13:17:03'),
(32,NULL,'udetj7rlba7nubpedvpspp33di','view',1,1,NULL,'Bengaluru',NULL,'2026-12-21 14:20:27'),
(33,1,'2s81o5ai7u472dt70osf9bhd5c','search',NULL,NULL,'steel',NULL,NULL,'2026-12-21 14:33:35'),
(36,2,'pkpan31nvgiebqvb0v0sorks7l','view',24,1,NULL,'Kozhikode',NULL,'2026-12-21 14:46:55'),
(37,2,'pkpan31nvgiebqvb0v0sorks7l','view',24,1,NULL,'Kozhikode',NULL,'2026-12-21 14:47:50'),
(38,2,'pkpan31nvgiebqvb0v0sorks7l','comparison',NULL,NULL,NULL,NULL,'{\"material_ids\":[24,21,16]}','2026-12-21 14:54:15'),
(39,2,'rhjjh9bqmfbbji9mgrsc7mt1m3','view',1,1,NULL,'Bengaluru',NULL,'2026-12-21 14:54:15'),
(40,2,'pkpan31nvgiebqvb0v0sorks7l','comparison',NULL,NULL,NULL,NULL,'{\"material_ids\":[21,16]}','2026-12-21 14:54:46'),
(41,2,'pkpan31nvgiebqvb0v0sorks7l','comparison',NULL,NULL,NULL,NULL,'{\"material_ids\":[21,16]}','2026-12-21 14:55:19'),
(42,2,'pkpan31nvgiebqvb0v0sorks7l','view',24,1,NULL,'Kozhikode',NULL,'2026-12-21 14:55:54'),
(43,2,'pkpan31nvgiebqvb0v0sorks7l','view',24,1,NULL,'Kozhikode',NULL,'2026-12-21 14:57:08'),
(44,2,'pkpan31nvgiebqvb0v0sorks7l','view',3,2,NULL,'Hyderabad',NULL,'2026-12-21 14:57:22'),
(45,3,'ks17h2hs25mvbvoqt75913656j','view',24,1,NULL,'Kozhikode',NULL,'2026-12-21 14:57:44'),
(46,3,'hmtbl1osmikgqs98f5ae2fq40n','view',1,1,NULL,'Bengaluru',NULL,'2026-12-21 15:22:28'),
(47,3,'07d83i5od9rcaen6sk6vh17609','view',16,1,NULL,'Bengaluru',NULL,'2026-12-21 15:24:12'),
(48,2,'pkpan31nvgiebqvb0v0sorks7l','view',21,2,NULL,'Vallikkapatta',NULL,'2026-12-21 15:26:33'),
(49,2,'pkpan31nvgiebqvb0v0sorks7l','view',21,2,NULL,'Vallikkapatta',NULL,'2026-12-21 15:26:44'),
(50,2,'pkpan31nvgiebqvb0v0sorks7l','view',4,3,NULL,'Pune',NULL,'2026-12-21 15:27:18'),
(51,NULL,'50eoqfid7761uuvsmp4mfqse7a','view',4,3,NULL,'Pune',NULL,'2026-12-21 15:27:46'),
(52,3,'kmuol1dln34lv11lpgjseg543a','view',2,4,NULL,'Bengaluru',NULL,'2026-12-21 15:28:24'),
(53,NULL,'grbl7j2o2fv4ni9gare8gbba5j','view',5,7,NULL,'Bengaluru',NULL,'2026-12-21 15:30:46'),
(54,3,'ojmlmtbdql36bshfsl47ugogpr','view',21,2,NULL,'Vallikkapatta',NULL,'2026-12-21 15:32:08'),
(55,1,'kiiu6522om6eslh0hqmu0janp3','view',21,2,NULL,'Vallikkapatta',NULL,'2026-12-22 18:57:23'),
(56,1,'kiiu6522om6eslh0hqmu0janp3','view',21,2,NULL,'Vallikkapatta',NULL,'2026-12-22 19:00:36'),
(57,3,'vla6s0ij6mimdde95c2c3264fd','view',21,2,NULL,'Vallikkapatta',NULL,'2026-12-22 19:03:15'),
(58,3,'0hupfd79la472rfefi0vgb0fv8','view',13,12,NULL,'Bengaluru',NULL,'2026-12-22 21:02:19'),
(59,1,'79uu3dnabs3pm9nkq2j3qi3jno','view',16,1,NULL,'Bengaluru',NULL,'2026-12-22 22:21:09'),
(60,2,'cobt46ta7k11ngkvtmiemattoo','view',13,12,NULL,'Bengaluru',NULL,'2026-12-22 22:43:12');
/*!40000 ALTER TABLE `user_activity` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_verifications`
--

DROP TABLE IF EXISTS `user_verifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_verifications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `verification_type` enum('account','seller','driver') NOT NULL,
  `document_type` varchar(80) NOT NULL,
  `document_number` varchar(100) DEFAULT NULL,
  `document_file` varchar(255) NOT NULL,
  `business_name` varchar(150) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(10) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `review_notes` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_verif_user` (`user_id`),
  KEY `fk_verif_reviewer` (`reviewed_by`),
  KEY `idx_verif_status` (`status`,`verification_type`),
  CONSTRAINT `fk_verif_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_verif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_verifications`
--

LOCK TABLES `user_verifications` WRITE;
/*!40000 ALTER TABLE `user_verifications` DISABLE KEYS */;
INSERT INTO `user_verifications` VALUES
(1,9,'driver','Driving License & RC','kl1200002287 / KL73B3333','uploads/verifications/ae822135dffb578299b7a545_1797830136.jpg',NULL,'Submitted via Driver Registration','approved',1,'2026-12-21 11:13:15',NULL,'2026-12-21 10:45:36'),
(4,10,'seller','weqwe','weeqw','uploads/verifications/2e80a3978f63e05576844cbe_1797832746.jpeg','eqweq','qweqw','approved',1,'2026-12-21 11:29:26',NULL,'2026-12-21 11:29:06');
/*!40000 ALTER TABLE `user_verifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `full_name` varchar(120) NOT NULL,
  `email` varchar(160) NOT NULL,
  `phone` varchar(25) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('admin','buyer','seller','driver') NOT NULL DEFAULT 'buyer',
  `can_buy` tinyint(1) NOT NULL DEFAULT 1,
  `can_sell` tinyint(1) NOT NULL DEFAULT 1,
  `profile_photo` varchar(255) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `state` varchar(100) DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `account_status` enum('active','pending','suspended','banned') NOT NULL DEFAULT 'active',
  `email_verified` tinyint(1) NOT NULL DEFAULT 0,
  `seller_verified` tinyint(1) NOT NULL DEFAULT 0,
  `driver_verified` tinyint(1) NOT NULL DEFAULT 0,
  `reset_token` varchar(128) DEFAULT NULL,
  `reset_expires` datetime DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role_status` (`role`,`account_status`),
  KEY `idx_users_city` (`city`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES
(1,'BuildBack Admin','admin@buildback.local','+91 9800000001','$2y$10$W1HnyJjgtpKuLAB7yolZ8OK1zojRrGzaRYc57zznFh394vtU0.e92','admin',0,0,NULL,'BuildBack HQ, Indiranagar','Bengaluru','Karnataka',12.9716000,77.5946000,'Platform administrator managing verifications, safety, and operations.','active',1,0,0,NULL,NULL,'2026-12-22 22:21:03','2026-12-16 20:30:52','2026-12-22 22:21:03'),
(2,'Arjun Infrastructure Ltd.','arjun@buildback.local','+91 9845011223','$2y$10$gjZ/k3s9YfLDcBMRLBzQn.OLkq6J43npwG0xVQ3vprii4U0e0aFSu','seller',1,1,NULL,'Plot 42, Whitefield Phase 2','Bengaluru','Karnataka',12.9698000,77.7500000,'Commercial contractor offering surplus structural steel, bricks, and tiles from completed projects.','active',1,1,0,NULL,NULL,'2026-12-22 22:42:23','2026-12-16 20:30:52','2026-12-22 22:42:23'),
(3,'Meera EcoHomes','meera@buildback.local','+91 9820144556','$2y$10$137FXskYAeNKCUUewrGTQeZyJl4zVzeHcDJqm52.Sf6q6SsZa40Ze','buyer',1,1,NULL,'Sector 18, Wakad','Pune','Maharashtra',18.5913000,73.7610000,'Residential architect sourcing reclaimed wood, tiles, and doors for sustainable builds.','active',1,1,0,NULL,NULL,'2026-12-22 22:42:33','2026-12-16 20:30:53','2026-12-22 22:42:33'),
(4,'Vikram BuildMart','vikram@buildback.local','+91 9811223344','$2y$10$/Evl2jlzMifKcLOMkGVLvOWz09uMvsryEx0LzkhI04WewNjDb75RG','seller',1,1,NULL,'Gachibowli Industrial Corridor','Hyderabad','Telangana',17.4401000,78.3489000,'Verified bulk supplier of leftover cement, pipes, and roofing sheets.','active',1,1,0,NULL,NULL,NULL,'2026-12-16 20:30:53','2026-12-16 20:30:53'),
(5,'Ramesh Transport Services','ramesh@buildback.local','+91 9900112233','$2y$10$69LFEjexXaH7ZvBJrdeMf.nIiQ73gjFIqfeoEfpBe/sSdOQ8./7G2','driver',0,0,NULL,'Yeshwanthpur Transport Hub','Bengaluru','Karnataka',13.0285000,77.5409000,'Experienced heavy material carrier with tipper and mini-truck fleet.','active',1,0,1,NULL,NULL,'2026-12-22 19:10:18','2026-12-16 20:30:53','2026-12-22 19:10:18'),
(6,'Suresh Logistics','suresh@buildback.local','+91 9765432109','$2y$10$DY7BH7b3NFMZA9.Y2EGfMenUVEgrmGTcZU54c9ke1h1UkZkXgPh.6','driver',0,0,NULL,'Hinjewadi Logistics Park','Pune','Maharashtra',18.5912000,73.7389000,'Fast pickup van & mini truck deliveries for tiles, doors, and bags.','active',1,0,1,NULL,NULL,NULL,'2026-12-16 20:30:53','2026-12-16 20:30:53'),
(7,'t1','admin@edusys.com','9876543210','$2y$10$LFJu/E3oGxPx66u0s6C.COJaci3BRSZNddNt2bWS1EetYShXozWXi','buyer',1,1,NULL,NULL,'vellamunda',NULL,NULL,NULL,NULL,'active',1,0,0,NULL,NULL,'2026-12-17 21:29:07','2026-12-17 21:29:07','2026-12-17 21:29:07'),
(8,'t1','admin@smartpark.com','9876543210','$2y$10$bBD4Jd0Vb97PW6OEcmdKZeK1y/HE7l8dIWEKjyaASski2v/OtMEPy','seller',1,1,NULL,NULL,'vellamunda',NULL,NULL,NULL,NULL,'active',1,0,0,NULL,NULL,'2026-12-17 21:32:19','2026-12-17 21:32:19','2026-12-17 21:32:19'),
(9,'driver rishad','driverrishad@gamil.com','9954785754','$2y$10$QL72bsn1S40/wGL9TERG2OiyFrRUQMAxlZLBweeZZ5PiL.15Y/N.i','driver',0,0,NULL,'cheeral','cheeral',NULL,NULL,NULL,NULL,'active',1,0,1,NULL,NULL,'2026-12-21 12:24:26','2026-12-21 10:42:55','2026-12-21 12:24:26'),
(10,'test1','admin@gmail.com','9876543210','$2y$10$sQflWcQ8g/822.aD9f/K9eEV/kasAp4fUaSyhHkgl4doEsvadppgK','seller',0,1,NULL,NULL,'vellamunda',NULL,NULL,NULL,NULL,'active',1,1,0,NULL,NULL,'2026-12-21 11:08:01','2026-12-21 11:08:01','2026-12-21 11:29:26'),
(11,'rishad','rishad@gmail.com','9876543211','$2y$10$e7nPgZvV/Ydldkww8bqSBurEiRPv9LuKI2fPb5EcFuEkznRkiDXC.','buyer',1,0,'uploads/profiles/9f4ff7c10b8d88a08928bf9d_1797832306.jpg','rishad@gmail.com','cheeral','kerala',11.0368000,76.1600000,'adsga','active',1,0,0,NULL,NULL,'2026-12-21 11:08:34','2026-12-21 11:08:34','2026-12-21 11:25:39');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping routines for database 'buildback'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-22 22:45:42
