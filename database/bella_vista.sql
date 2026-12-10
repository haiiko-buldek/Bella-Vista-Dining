-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 10, 2026 at 11:59 AM
-- Server version: 10.11.19-MariaDB
-- PHP Version: 8.3.37

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `bella_vista_db`
--
CREATE DATABASE IF NOT EXISTS `bella_vista_db` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `bella_vista_db`;

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `admin_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `admin_title` varchar(100) NOT NULL DEFAULT 'Restaurant Administrator',
  `permissions_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`permissions_json`)),
  `last_login_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`admin_id`, `user_id`, `admin_title`, `permissions_json`, `last_login_at`, `created_at`) VALUES
(1, 1, 'General Manager & System Administrator', NULL, NULL, '2026-12-10 07:58:01');

-- --------------------------------------------------------

--
-- Table structure for table `carts`
--

CREATE TABLE `carts` (
  `cart_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `reservation_id` int(10) UNSIGNED DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `carts`
--

INSERT INTO `carts` (`cart_id`, `user_id`, `reservation_id`, `updated_at`) VALUES
(1, 2, 5, '2026-12-10 09:31:23'),
(2, 4, 3, '2026-12-10 08:27:00'),
(3, 5, 6, '2026-12-10 10:16:07'),
(4, 6, 7, '2026-12-10 10:27:19'),
(5, 7, 8, '2026-12-10 10:42:16');

-- --------------------------------------------------------

--
-- Table structure for table `cart_items`
--

CREATE TABLE `cart_items` (
  `cart_item_id` int(10) UNSIGNED NOT NULL,
  `cart_id` int(10) UNSIGNED NOT NULL,
  `item_id` int(10) UNSIGNED NOT NULL,
  `quantity` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `special_instructions` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `categories`
--

CREATE TABLE `categories` (
  `category_id` int(10) UNSIGNED NOT NULL,
  `category_name` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `categories`
--

INSERT INTO `categories` (`category_id`, `category_name`, `slug`, `description`, `sort_order`, `created_at`) VALUES
(1, 'Main Courses / Specialties', 'main-courses-specialties', 'Signature Filipino comfort classics and farm-to-table specialties.', 1, '2026-12-10 07:58:01'),
(2, 'Appetizers', 'appetizers', 'Savory starters and crispy small plates.', 2, '2026-12-10 07:58:01'),
(3, 'Soups', 'soups', 'Warm broths and comforting local soups.', 3, '2026-12-10 07:58:01'),
(4, 'Desserts', 'desserts', 'House-made sweet finishes and classic treats.', 4, '2026-12-10 07:58:01'),
(5, 'Drinks', 'drinks', 'Refreshing botanical coolers and beverages.', 5, '2026-12-10 07:58:01');

-- --------------------------------------------------------

--
-- Table structure for table `customer_favorites`
--

CREATE TABLE `customer_favorites` (
  `favorite_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `item_id` int(10) UNSIGNED NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `customer_taste_profiles`
--

CREATE TABLE `customer_taste_profiles` (
  `profile_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `consent_granted` tinyint(1) NOT NULL DEFAULT 0,
  `dietary_goal` varchar(60) NOT NULL DEFAULT 'Balanced',
  `allergies` varchar(255) NOT NULL DEFAULT '',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `menu_items`
--

CREATE TABLE `menu_items` (
  `item_id` int(10) UNSIGNED NOT NULL,
  `category_id` int(10) UNSIGNED NOT NULL,
  `item_name` varchar(140) NOT NULL,
  `description` text NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `image_path` varchar(255) NOT NULL DEFAULT 'assets/images/menu/crispy-pata.jpg',
  `calories` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `carbs_g` decimal(6,1) NOT NULL DEFAULT 0.0,
  `protein_g` decimal(6,1) NOT NULL DEFAULT 0.0,
  `fat_g` decimal(6,1) NOT NULL DEFAULT 0.0,
  `is_nutrition_verified` tinyint(1) NOT NULL DEFAULT 1,
  `is_signature` tinyint(1) NOT NULL DEFAULT 0,
  `is_available` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `menu_items`
--

INSERT INTO `menu_items` (`item_id`, `category_id`, `item_name`, `description`, `price`, `image_path`, `calories`, `carbs_g`, `protein_g`, `fat_g`, `is_nutrition_verified`, `is_signature`, `is_available`, `created_at`, `updated_at`) VALUES
(1, 1, 'Crispy Pata', 'Slow-simmered and crisp-fried pork knuckle served with spiced cane vinegar and soy dipping sauce.', 820.00, 'assets/images/menu/crispy-pata.jpg', 680, 12.0, 46.0, 48.0, 1, 1, 1, '2026-12-10 07:58:01', '2026-12-10 07:58:01'),
(2, 1, 'Beef Kare-Kare', 'Tender beef oxtail and tripe simmered in roasted peanut sauce with eggplant, sitaw, and bok choy.', 560.00, 'assets/images/menu/beef-kare-kare.jpg', 540, 22.0, 38.0, 32.0, 1, 1, 1, '2026-12-10 07:58:01', '2026-12-10 07:58:01'),
(3, 1, 'Grilled Salmon', 'Pan-seared salmon fillet with herb butter, charred asparagus, and lemon caper glaze.', 640.00, 'assets/images/menu/grilled-salmon.jpg', 460, 11.0, 42.0, 26.0, 1, 1, 1, '2026-12-10 07:58:01', '2026-12-10 07:58:01'),
(4, 1, 'Lechon Kawali', 'Golden-crisp pork belly slices served with liver sauce and pickled papaya.', 440.00, 'assets/images/menu/lechon-kawali.jpg', 590, 8.0, 34.0, 45.0, 1, 0, 1, '2026-12-10 07:58:01', '2026-12-10 07:58:01'),
(5, 2, 'Truffle Mushroom Croquettes', 'Crisp golden mushroom croquettes finished with wild herb aioli.', 290.00, 'assets/images/menu/truffle-mushroom-croquettes.jpg', 340, 28.0, 9.0, 14.0, 1, 1, 1, '2026-12-10 07:58:01', '2026-12-10 07:58:01'),
(6, 3, 'Sinigang na Baboy', 'Tamarind-simmered pork and heirloom vegetables in a bright, comforting broth.', 390.00, 'assets/images/menu/uploads/dish_1796889507_79ed8653.jpg', 360, 14.0, 32.0, 14.0, 1, 1, 1, '2026-12-10 07:58:01', '2026-12-10 07:58:27'),
(7, 3, 'Tinola Manok Garden Broth', 'Free-range chicken simmered with ginger, green papaya, and malunggay leaves.', 320.00, 'assets/images/menu/tinola-manok.jpg', 260, 10.0, 31.0, 9.0, 1, 0, 1, '2026-12-10 07:58:01', '2026-12-10 07:58:01'),
(8, 4, 'Tablea Chocolate Sans Rival', 'Crisp cashew meringue layers with rich Batangas tablea cocoa buttercream.', 280.00, 'assets/images/menu/tablea-sans-rival.jpg', 420, 44.0, 7.0, 24.0, 1, 1, 1, '2026-12-10 07:58:01', '2026-12-10 07:58:01'),
(9, 4, 'Halo-Halo Cheesecake', 'Creamy cheesecake layered with purple yam, sweet beans, and tropical fruit notes.', 320.00, 'assets/images/menu/halo-halo-cheesecake.jpg', 390, 38.0, 8.0, 21.0, 1, 0, 1, '2026-12-10 07:58:01', '2026-12-10 07:58:01'),
(10, 5, 'Calamansi Pandan Cooler', 'Freshly pressed calamansi juice infused with fragrant pandan leaves and lightly sweetened.', 145.00, 'assets/images/menu/calamansi-pandan-cooler.jpg', 95, 22.0, 0.5, 0.2, 1, 0, 1, '2026-12-10 07:58:01', '2026-12-10 07:58:01');

-- --------------------------------------------------------

--
-- Table structure for table `orders`
--

CREATE TABLE `orders` (
  `order_id` int(10) UNSIGNED NOT NULL,
  `order_reference` varchar(40) NOT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `reservation_id` int(10) UNSIGNED DEFAULT NULL,
  `table_id` int(10) UNSIGNED DEFAULT NULL,
  `customer_name` varchar(120) NOT NULL,
  `customer_email` varchar(150) NOT NULL,
  `customer_phone` varchar(20) NOT NULL,
  `food_subtotal` decimal(10,2) NOT NULL DEFAULT 0.00,
  `reservation_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `paid_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `remaining_balance` decimal(10,2) NOT NULL DEFAULT 0.00,
  `special_instructions` text DEFAULT NULL,
  `payment_status` enum('Unpaid','Partially Paid','Paid','Failed') NOT NULL DEFAULT 'Unpaid',
  `order_status` enum('Pending','Awaiting Payment','Confirmed','Preparing','Ready','Served','Completed','Cancelled') NOT NULL DEFAULT 'Pending',
  `refund_status` enum('None','Requested','Approved','Processing','Refunded','Rejected') NOT NULL DEFAULT 'None',
  `refund_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `refunded_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `orders`
--

INSERT INTO `orders` (`order_id`, `order_reference`, `user_id`, `reservation_id`, `table_id`, `customer_name`, `customer_email`, `customer_phone`, `food_subtotal`, `reservation_fee`, `total_amount`, `paid_amount`, `remaining_balance`, `special_instructions`, `payment_status`, `order_status`, `refund_status`, `refund_amount`, `refunded_at`, `created_at`, `updated_at`) VALUES
(1, 'ORD-20261210-E5B162', 2, 1, 1, 'Kathleen Z Alberto', 'alberto@gmail.com', '09278795578', 1380.00, 0.00, 1380.00, 1380.00, 0.00, NULL, 'Paid', 'Confirmed', 'None', 0.00, NULL, '2026-12-10 08:09:33', '2026-12-10 08:12:58'),
(2, 'ORD-20261210-A3606E', 2, 4, 7, 'Kathleen Z Alberto', 'alberto@gmail.com', '09278795578', 1030.00, 500.00, 1530.00, 1530.00, 0.00, NULL, 'Paid', 'Confirmed', 'None', 0.00, NULL, '2026-12-10 08:32:17', '2026-12-10 08:36:05'),
(3, 'ORD-20261210-18F826', 2, 5, 3, 'Kathleen Z Alberto', 'alberto@gmail.com', '09278795578', 2760.00, 0.00, 2760.00, 2760.00, 0.00, NULL, 'Paid', 'Cancelled', 'Approved', 2760.00, NULL, '2026-12-10 09:34:03', '2026-12-10 10:01:48'),
(4, 'ORD-20261210-98C768', 2, 5, 3, 'Kathleen Z Alberto', 'alberto@gmail.com', '09278795578', 1380.00, 0.00, 1380.00, 1380.00, 0.00, NULL, 'Paid', 'Cancelled', '', 1380.00, NULL, '2026-12-10 09:41:18', '2026-12-10 09:56:27'),
(5, 'ORD-20261210-B7E57B', 5, 6, 5, 'Charles B Gabarda', 'charlesbotergabarda@gmail.com', '09512363465', 2020.00, 500.00, 2520.00, 0.00, 2520.00, NULL, 'Paid', 'Confirmed', 'Refunded', 2520.00, '2026-12-10 11:19:09', '2026-12-10 10:16:36', '2026-12-10 10:19:09'),
(6, 'ORD-20261210-9DA001', 6, 7, 6, 'Gabarda B Clarence', 'clarencegabarda@gmail.com', '09203022323', 1795.00, 500.00, 2295.00, 2295.00, 0.00, NULL, 'Paid', 'Preparing', 'None', 0.00, NULL, '2026-12-10 10:28:02', '2026-12-10 10:30:07'),
(7, 'ORD-20261210-109725', 6, 7, 6, 'Gabarda B Clarence', 'clarencegabarda@gmail.com', '09203022323', 1200.00, 0.00, 1200.00, 0.00, 1200.00, NULL, 'Paid', 'Confirmed', 'Refunded', 1200.00, '2026-12-10 11:33:34', '2026-12-10 10:31:38', '2026-12-10 10:33:34'),
(8, 'ORD-20261210-59C948', 7, 8, 9, 'Marica M Iyes', 'iyes@gmail.com', '09247242347', 9400.00, 2800.00, 12200.00, 0.00, 12200.00, NULL, 'Paid', 'Confirmed', 'Refunded', 12200.00, '2026-12-10 11:46:53', '2026-12-10 10:42:57', '2026-12-10 10:46:53');

-- --------------------------------------------------------

--
-- Table structure for table `order_items`
--

CREATE TABLE `order_items` (
  `order_item_id` int(10) UNSIGNED NOT NULL,
  `order_id` int(10) UNSIGNED NOT NULL,
  `item_id` int(10) UNSIGNED NOT NULL,
  `quantity` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `unit_price` decimal(10,2) NOT NULL,
  `line_total` decimal(10,2) NOT NULL,
  `special_instructions` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `order_items`
--

INSERT INTO `order_items` (`order_item_id`, `order_id`, `item_id`, `quantity`, `unit_price`, `line_total`, `special_instructions`) VALUES
(1, 1, 2, 1, 560.00, 560.00, NULL),
(2, 1, 1, 1, 820.00, 820.00, NULL),
(3, 2, 3, 1, 640.00, 640.00, NULL),
(4, 2, 6, 1, 390.00, 390.00, NULL),
(5, 3, 2, 2, 560.00, 1120.00, NULL),
(6, 3, 1, 2, 820.00, 1640.00, NULL),
(7, 4, 2, 1, 560.00, 560.00, NULL),
(8, 4, 1, 1, 820.00, 820.00, NULL),
(9, 5, 1, 1, 820.00, 820.00, NULL),
(10, 5, 3, 1, 640.00, 640.00, NULL),
(11, 5, 2, 1, 560.00, 560.00, NULL),
(12, 6, 1, 1, 820.00, 820.00, NULL),
(13, 6, 4, 1, 440.00, 440.00, NULL),
(14, 6, 6, 1, 390.00, 390.00, NULL),
(15, 6, 10, 1, 145.00, 145.00, NULL),
(16, 7, 2, 1, 560.00, 560.00, NULL),
(17, 7, 3, 1, 640.00, 640.00, NULL),
(18, 8, 1, 10, 820.00, 8200.00, NULL),
(19, 8, 2, 1, 560.00, 560.00, NULL),
(20, 8, 3, 1, 640.00, 640.00, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `payment_id` int(10) UNSIGNED NOT NULL,
  `order_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `payment_channel` enum('GCash','GCash QR','Maya','Maya QR','Card','Onsite Cash','Onsite Card') NOT NULL,
  `payment_type` enum('Downpayment','Full Payment','Onsite Settlement') NOT NULL DEFAULT 'Full Payment',
  `gateway_provider` varchar(60) NOT NULL DEFAULT 'Server-Verified Gateway',
  `gateway_transaction_id` varchar(120) DEFAULT NULL,
  `reference_number` varchar(80) NOT NULL,
  `amount_paid` decimal(10,2) NOT NULL DEFAULT 0.00,
  `remaining_balance` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` enum('Pending','Verified Paid','Failed','Rejected','Expired') NOT NULL DEFAULT 'Pending',
  `webhook_verified_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`payment_id`, `order_id`, `user_id`, `payment_channel`, `payment_type`, `gateway_provider`, `gateway_transaction_id`, `reference_number`, `amount_paid`, `remaining_balance`, `status`, `webhook_verified_at`, `created_at`) VALUES
(1, 1, 2, 'GCash QR', 'Full Payment', 'QR Payment', '3445355645644', '3445355645644', 1380.00, 0.00, 'Verified Paid', '2026-12-10 16:12:58', '2026-12-10 08:09:33'),
(2, 2, 2, 'GCash QR', 'Full Payment', 'QR Payment', '6687896643446', '6687896643446', 1530.00, 0.00, 'Verified Paid', '2026-12-10 16:36:05', '2026-12-10 08:32:17'),
(3, 3, 2, 'GCash QR', 'Full Payment', 'QR Payment', '1241241241243', '1241241241243', 2760.00, 0.00, 'Verified Paid', '2026-12-10 17:34:20', '2026-12-10 09:34:03'),
(4, 4, 2, 'GCash QR', 'Full Payment', 'QR Payment', '1341341335151', '1341341335151', 1380.00, 0.00, 'Verified Paid', '2026-12-10 17:55:35', '2026-12-10 09:41:18'),
(5, 5, 5, 'GCash QR', 'Full Payment', 'QR Payment', '8483578538758', '8483578538758', 2520.00, 0.00, 'Verified Paid', '2026-12-10 18:17:07', '2026-12-10 10:16:36'),
(6, 6, 6, 'GCash QR', 'Full Payment', 'QR Payment', '3424256574574', '3424256574574', 2295.00, 0.00, 'Verified Paid', '2026-12-10 18:28:55', '2026-12-10 10:28:02'),
(7, 7, 6, 'GCash QR', 'Full Payment', 'QR Payment', '4574857487548', '4574857487548', 1200.00, 0.00, 'Verified Paid', '2026-12-10 18:31:48', '2026-12-10 10:31:38'),
(8, 8, 7, 'GCash QR', 'Full Payment', 'QR Payment', '8568954689549', '8568954689549', 12200.00, 0.00, 'Verified Paid', '2026-12-10 18:43:46', '2026-12-10 10:42:57');

-- --------------------------------------------------------

--
-- Table structure for table `refunds`
--

CREATE TABLE `refunds` (
  `refund_id` int(10) UNSIGNED NOT NULL,
  `refund_reference` varchar(50) NOT NULL,
  `target_type` enum('order','reservation') NOT NULL,
  `order_id` int(10) UNSIGNED DEFAULT NULL,
  `reservation_id` int(10) UNSIGNED DEFAULT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `original_paid_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `refund_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `refund_method` varchar(50) NOT NULL DEFAULT 'Original Payment Method',
  `reason` text NOT NULL,
  `admin_notes` text DEFAULT NULL,
  `status` enum('Pending','Approved','Processing','Refunded','Rejected') NOT NULL DEFAULT 'Pending',
  `processed_by` int(10) UNSIGNED DEFAULT NULL,
  `requested_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `processed_at` datetime DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `refunds`
--

INSERT INTO `refunds` (`refund_id`, `refund_reference`, `target_type`, `order_id`, `reservation_id`, `user_id`, `original_paid_amount`, `refund_amount`, `refund_method`, `reason`, `admin_notes`, `status`, `processed_by`, `requested_at`, `processed_at`, `updated_at`) VALUES
(1, 'RFD-20261210-9477CB', 'order', 3, NULL, 2, 2760.00, 2760.00, 'GCash', 'may emergency po', 'lupit', 'Approved', 1, '2026-12-10 09:39:20', NULL, '2026-12-10 10:01:48'),
(2, 'RFD-20261210-350B4B', 'order', 5, NULL, 5, 2520.00, 2520.00, 'GCash', 'emegency', NULL, 'Refunded', 1, '2026-12-10 10:18:27', '2026-12-10 11:19:09', '2026-12-10 10:19:09'),
(3, 'RFD-20261210-EC0E73', 'order', 7, NULL, 6, 1200.00, 1200.00, 'Original Payment Method', 'Emergency', NULL, 'Refunded', 1, '2026-12-10 10:32:45', '2026-12-10 11:33:34', '2026-12-10 10:33:34'),
(4, 'RFD-20261210-68F704', 'order', 8, NULL, 7, 12200.00, 12200.00, 'Original Payment Method', 'Emergency', NULL, 'Refunded', 1, '2026-12-10 10:46:07', '2026-12-10 11:46:53', '2026-12-10 10:46:53');

-- --------------------------------------------------------

--
-- Table structure for table `reservations`
--

CREATE TABLE `reservations` (
  `reservation_id` int(10) UNSIGNED NOT NULL,
  `reference_code` varchar(40) NOT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `table_id` int(10) UNSIGNED NOT NULL,
  `customer_name` varchar(120) NOT NULL,
  `customer_email` varchar(150) NOT NULL,
  `customer_phone` varchar(20) NOT NULL,
  `reservation_date` date NOT NULL,
  `time_slot` varchar(40) NOT NULL,
  `guest_count` int(10) UNSIGNED NOT NULL,
  `extra_guests` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `reservation_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `min_order_required` decimal(10,2) NOT NULL DEFAULT 0.00,
  `special_requests` text DEFAULT NULL,
  `terms_accepted` tinyint(1) NOT NULL DEFAULT 1,
  `status` enum('Pending','Confirmed','Cancelled','Completed') NOT NULL DEFAULT 'Pending',
  `refund_status` enum('None','Requested','Approved','Processing','Refunded','Rejected') NOT NULL DEFAULT 'None',
  `refund_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `refunded_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `reservations`
--

INSERT INTO `reservations` (`reservation_id`, `reference_code`, `user_id`, `table_id`, `customer_name`, `customer_email`, `customer_phone`, `reservation_date`, `time_slot`, `guest_count`, `extra_guests`, `reservation_fee`, `min_order_required`, `special_requests`, `terms_accepted`, `status`, `refund_status`, `refund_amount`, `refunded_at`, `created_at`, `updated_at`) VALUES
(1, 'BVD-20261210-BFA7B3', 2, 1, 'Kathleen Z Alberto', 'alberto@gmail.com', '09278795578', '2026-12-11', '12:00 PM – 2:00 PM', 4, 0, 0.00, 1000.00, NULL, 1, 'Cancelled', 'None', 0.00, NULL, '2026-12-10 08:06:38', '2026-12-10 09:19:19'),
(2, 'BVD-20261210-3C0346', 3, 6, 'Hendrick P Alvarez', 'alvarezjohn22@gmail.com', '09773185751', '2026-12-15', '12:00 PM – 2:00 PM', 8, 0, 500.00, 0.00, NULL, 1, 'Cancelled', 'None', 0.00, NULL, '2026-12-10 08:24:00', '2026-12-10 09:20:50'),
(3, 'BVD-20261210-144629', 4, 9, 'Johnny P Mendoza', 'mendozajohnny21@gmail.com', '09773185151', '2026-12-16', '2:00 PM – 4:00 PM', 18, 3, 3400.00, 0.00, NULL, 1, 'Confirmed', 'None', 0.00, NULL, '2026-12-10 08:26:40', '2026-12-10 09:20:38'),
(4, 'BVD-20261210-110352', 2, 7, 'Kathleen Z Alberto', 'alberto@gmail.com', '09278795578', '2026-12-11', '12:00 PM – 2:00 PM', 5, 0, 500.00, 0.00, NULL, 1, 'Pending', 'None', 0.00, NULL, '2026-12-10 08:30:02', '2026-12-10 08:30:02'),
(5, 'BVD-20261210-844ED1', 2, 3, 'Kathleen Z Alberto', 'alberto@gmail.com', '09278795578', '2026-12-11', '12:00 PM – 2:00 PM', 4, 0, 0.00, 1000.00, NULL, 1, 'Confirmed', 'None', 0.00, NULL, '2026-12-10 09:31:23', '2026-12-10 09:32:53'),
(6, 'BVD-20261210-E9C752', 5, 5, 'Charles B Gabarda', 'charlesbotergabarda@gmail.com', '09512363465', '2026-12-11', '12:00 PM – 2:00 PM', 7, 0, 500.00, 0.00, NULL, 1, 'Confirmed', 'None', 0.00, NULL, '2026-12-10 10:16:07', '2026-12-10 10:17:19'),
(7, 'BVD-20261210-CE8B64', 6, 6, 'Gabarda B Clarence', 'clarencegabarda@gmail.com', '09203022323', '2026-12-11', '12:00 PM – 2:00 PM', 8, 0, 500.00, 0.00, NULL, 1, 'Confirmed', 'None', 0.00, NULL, '2026-12-10 10:27:04', '2026-12-10 10:29:43'),
(8, 'BVD-20261210-4CE986', 7, 9, 'Marica M Iyes', 'iyes@gmail.com', '09247242347', '2026-12-11', '12:00 PM – 2:00 PM', 16, 1, 2800.00, 0.00, NULL, 1, 'Confirmed', 'None', 0.00, NULL, '2026-12-10 10:41:59', '2026-12-10 10:44:01');

-- --------------------------------------------------------

--
-- Table structure for table `reservation_payments`
--

CREATE TABLE `reservation_payments` (
  `res_payment_id` int(10) UNSIGNED NOT NULL,
  `reservation_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_method` varchar(50) NOT NULL,
  `transaction_ref` varchar(80) NOT NULL,
  `payment_status` enum('Pending','Paid','Refunded','Forfeited') NOT NULL DEFAULT 'Pending',
  `paid_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `reservation_payments`
--

INSERT INTO `reservation_payments` (`res_payment_id`, `reservation_id`, `user_id`, `amount`, `payment_method`, `transaction_ref`, `payment_status`, `paid_at`, `created_at`) VALUES
(1, 2, 3, 500.00, 'Pending Checkout', 'RESPAY-BVD-20261210-3C0346', 'Pending', NULL, '2026-12-10 08:24:00'),
(2, 3, 4, 3400.00, 'Pending Checkout', 'RESPAY-BVD-20261210-144629', 'Paid', '2026-12-10 17:20:42', '2026-12-10 08:26:40'),
(3, 4, 2, 500.00, 'GCash QR', '6687896643446', 'Paid', '2026-12-10 16:36:05', '2026-12-10 08:30:02'),
(4, 6, 5, 500.00, 'GCash QR', '8483578538758', 'Paid', '2026-12-10 18:17:07', '2026-12-10 10:16:07'),
(5, 7, 6, 500.00, 'GCash QR', '3424256574574', 'Paid', '2026-12-10 18:28:55', '2026-12-10 10:27:04'),
(6, 8, 7, 2800.00, 'GCash QR', '8568954689549', 'Paid', '2026-12-10 18:43:46', '2026-12-10 10:41:59');

-- --------------------------------------------------------

--
-- Table structure for table `reviews`
--

CREATE TABLE `reviews` (
  `review_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `sender_name` varchar(120) NOT NULL,
  `sender_email` varchar(150) DEFAULT NULL,
  `rating` tinyint(3) UNSIGNED NOT NULL DEFAULT 5,
  `message` text NOT NULL,
  `source_page` enum('home','contact') NOT NULL DEFAULT 'home',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `reviews`
--

INSERT INTO `reviews` (`review_id`, `user_id`, `sender_name`, `sender_email`, `rating`, `message`, `source_page`, `created_at`) VALUES
(1, 2, 'Kathleen Z Alberto', 'alberto@gmail.com', 5, '[Receipt: BVD-20261210-110352 | Table: F3 | Highlight: Overall Dining & Service] goods', '', '2026-12-10 08:33:34');

-- --------------------------------------------------------

--
-- Table structure for table `system_settings`
--

CREATE TABLE `system_settings` (
  `setting_id` int(10) UNSIGNED NOT NULL,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `system_settings`
--

INSERT INTO `system_settings` (`setting_id`, `setting_key`, `setting_value`, `updated_at`) VALUES
(1, 'restaurant_name', 'Bella Vista Dining', '2026-12-10 07:58:01'),
(2, 'tagline', 'Lutong-Pinoy Comfort, Fresh from the Farm.', '2026-12-10 07:58:01'),
(3, 'hero_headline', 'Good Food. Great Company. Beautiful Views.', '2026-12-10 07:58:01'),
(4, 'address', 'Beside SM City Sto. Tomas, San Roque, Santo Tomas, Batangas', '2026-12-10 07:58:01'),
(5, 'phone', '+63 917 555 0198', '2026-12-10 07:58:01'),
(6, 'email', 'reservations@bellavista.ph', '2026-12-10 07:58:01'),
(7, 'operating_days', 'Tuesday – Sunday (Closed Mondays)', '2026-12-10 07:58:01'),
(8, 'operating_hours', '10:00 AM – 10:00 PM', '2026-12-10 07:58:01'),
(9, 'grace_period_minutes', '15', '2026-12-10 07:58:01'),
(10, 'downpayment_rate', '0.50', '2026-12-10 07:58:01'),
(11, 'gateway_webhook_secret', 'bvd_local_webhook_secret_change_in_prod', '2026-12-10 07:58:01');

-- --------------------------------------------------------

--
-- Table structure for table `tables`
--

CREATE TABLE `tables` (
  `table_id` int(10) UNSIGNED NOT NULL,
  `table_code` varchar(30) NOT NULL,
  `table_name` varchar(80) NOT NULL,
  `zone_type` enum('standard','family','vip') NOT NULL,
  `min_capacity` int(10) UNSIGNED NOT NULL,
  `max_capacity` int(10) UNSIGNED NOT NULL,
  `standard_capacity` int(10) UNSIGNED NOT NULL,
  `reservation_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `min_order_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `extra_guest_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` enum('Available','Reserved','Occupied','Clean-up') NOT NULL DEFAULT 'Available',
  `image_url` varchar(255) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `tables`
--

INSERT INTO `tables` (`table_id`, `table_code`, `table_name`, `zone_type`, `min_capacity`, `max_capacity`, `standard_capacity`, `reservation_fee`, `min_order_amount`, `extra_guest_fee`, `status`, `image_url`, `description`, `updated_at`) VALUES
(1, 'S1', 'Standard Table S1', 'standard', 2, 4, 4, 0.00, 1000.00, 0.00, 'Available', NULL, 'Cozy window-side table for 2 to 4 guests; P1,000 minimum order.', '2026-12-10 07:58:01'),
(2, 'S2', 'Standard Table S2', 'standard', 2, 4, 4, 0.00, 1000.00, 0.00, 'Available', NULL, 'Garden-view dining table for 2 to 4 guests; P1,000 minimum order.', '2026-12-10 07:58:01'),
(3, 'S3', 'Standard Table S3', 'standard', 2, 4, 4, 0.00, 1000.00, 0.00, 'Available', NULL, 'Central dining room table for 2 to 4 guests; P1,000 minimum order.', '2026-12-10 07:58:01'),
(4, 'S4', 'Standard Table S4', 'standard', 2, 4, 4, 0.00, 1000.00, 0.00, 'Available', NULL, 'Quiet corner table for 2 to 4 guests; P1,000 minimum order.', '2026-12-10 07:58:01'),
(5, 'F1', 'Family Table F1', 'family', 5, 8, 8, 500.00, 0.00, 0.00, 'Available', NULL, 'Spacious family table for 5 to 8 guests; P500 consumable reservation fee.', '2026-12-10 07:58:01'),
(6, 'F2', 'Family Table F2', 'family', 5, 8, 8, 500.00, 0.00, 0.00, 'Available', NULL, 'Garden-adjacent family table for 5 to 8 guests; P500 consumable reservation fee.', '2026-12-10 07:58:01'),
(7, 'F3', 'Family Table F3', 'family', 5, 8, 8, 500.00, 0.00, 0.00, 'Available', NULL, 'Long family table for 5 to 8 guests; P500 consumable reservation fee.', '2026-12-10 07:58:01'),
(8, 'VIP 1', 'VIP Function Room 1', 'vip', 15, 20, 15, 2500.00, 0.00, 300.00, 'Available', NULL, 'Private room for 15-20 guests; P2,500 consumable fee + P300/guest above 15.', '2026-12-10 07:58:01'),
(9, 'VIP 2', 'VIP Function Room 2', 'vip', 15, 20, 15, 2500.00, 0.00, 300.00, 'Available', NULL, 'Private function room for 15-20 guests; P2,500 consumable fee + P300/guest above 15.', '2026-12-10 07:58:01');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `full_name` varchar(120) NOT NULL,
  `email` varchar(150) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('customer','admin') NOT NULL DEFAULT 'customer',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `full_name`, `email`, `phone`, `password_hash`, `role`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'Bella Vista Admin', 'admin@bellavista.ph', '09171234567', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 1, '2026-12-10 07:58:01', '2026-12-10 07:58:01'),
(2, 'Kathleen Z Alberto', 'alberto@gmail.com', '09278795578', '$2y$10$ahL/y2TfDSUx5SusfvZ01ulW1gAym61MM99gIN/sRCYHsWr0.8nDe', 'customer', 1, '2026-12-10 08:03:37', '2026-12-10 08:03:37'),
(3, 'Hendrick P Alvarez', 'alvarezjohn22@gmail.com', '09773185751', '$2y$10$XRFd1pcI30qOWJijKczp5ORbaSMEwmeHX04PitLut0Qtw6EMNBADy', 'customer', 1, '2026-12-10 08:21:51', '2026-12-10 08:21:51'),
(4, 'Johnny P Mendoza', 'mendozajohnny21@gmail.com', '09773185151', '$2y$10$9Mh98yJDamfEKgNXM2FZbOlPNBColJb3HJwLQhkh7BcxJL25Yk9sO', 'customer', 1, '2026-12-10 08:25:33', '2026-12-10 09:58:27'),
(5, 'Charles B Gabarda', 'charlesbotergabarda@gmail.com', '09512363465', '$2y$10$mJliwVR5AqdScijoYYoGN.9AbsXgdvSeX46YVsLKSS1vBjlNhX9g2', 'customer', 1, '2026-12-10 10:13:46', '2026-12-10 10:13:46'),
(6, 'Gabarda B Clarence', 'clarencegabarda@gmail.com', '09203022323', '$2y$10$85GXnis6g7Ky/hYlOo0MMuG32Q3w1wfSJN9S0RbUjyyHgTwOG6Kue', 'customer', 1, '2026-12-10 10:25:18', '2026-12-10 10:25:18'),
(7, 'Marica M Iyes', 'iyes@gmail.com', '09247242347', '$2y$10$2TPYWYpSRQSKK.yzNeHI3ObSaugfyH/BsSMOSPmjuaicopzazYZkO', 'customer', 1, '2026-12-10 10:39:18', '2026-12-10 10:39:18');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`admin_id`),
  ADD UNIQUE KEY `user_id` (`user_id`);

--
-- Indexes for table `carts`
--
ALTER TABLE `carts`
  ADD PRIMARY KEY (`cart_id`),
  ADD UNIQUE KEY `user_id` (`user_id`),
  ADD KEY `fk_carts_res` (`reservation_id`);

--
-- Indexes for table `cart_items`
--
ALTER TABLE `cart_items`
  ADD PRIMARY KEY (`cart_item_id`),
  ADD UNIQUE KEY `uq_cart_item` (`cart_id`,`item_id`),
  ADD KEY `fk_ci_item` (`item_id`);

--
-- Indexes for table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`category_id`),
  ADD UNIQUE KEY `category_name` (`category_name`),
  ADD UNIQUE KEY `slug` (`slug`);

--
-- Indexes for table `customer_favorites`
--
ALTER TABLE `customer_favorites`
  ADD PRIMARY KEY (`favorite_id`),
  ADD UNIQUE KEY `uq_user_item_fav` (`user_id`,`item_id`),
  ADD KEY `fk_fav_item` (`item_id`);

--
-- Indexes for table `customer_taste_profiles`
--
ALTER TABLE `customer_taste_profiles`
  ADD PRIMARY KEY (`profile_id`),
  ADD UNIQUE KEY `user_id` (`user_id`);

--
-- Indexes for table `menu_items`
--
ALTER TABLE `menu_items`
  ADD PRIMARY KEY (`item_id`),
  ADD KEY `idx_menu_category` (`category_id`),
  ADD KEY `idx_menu_avail` (`is_available`);

--
-- Indexes for table `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`order_id`),
  ADD UNIQUE KEY `order_reference` (`order_reference`),
  ADD KEY `idx_ord_user` (`user_id`),
  ADD KEY `idx_ord_res` (`reservation_id`),
  ADD KEY `fk_ord_table` (`table_id`);

--
-- Indexes for table `order_items`
--
ALTER TABLE `order_items`
  ADD PRIMARY KEY (`order_item_id`),
  ADD KEY `idx_oi_order` (`order_id`),
  ADD KEY `fk_oi_item` (`item_id`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`payment_id`),
  ADD KEY `idx_pay_order` (`order_id`),
  ADD KEY `fk_pay_user` (`user_id`);

--
-- Indexes for table `refunds`
--
ALTER TABLE `refunds`
  ADD PRIMARY KEY (`refund_id`),
  ADD UNIQUE KEY `refund_reference` (`refund_reference`),
  ADD KEY `idx_refunds_order` (`order_id`),
  ADD KEY `idx_refunds_res` (`reservation_id`),
  ADD KEY `idx_refunds_user` (`user_id`),
  ADD KEY `idx_refunds_status` (`status`),
  ADD KEY `fk_refund_admin` (`processed_by`);

--
-- Indexes for table `reservations`
--
ALTER TABLE `reservations`
  ADD PRIMARY KEY (`reservation_id`),
  ADD UNIQUE KEY `reference_code` (`reference_code`),
  ADD KEY `idx_res_user` (`user_id`),
  ADD KEY `idx_res_table_slot` (`table_id`,`reservation_date`,`time_slot`);

--
-- Indexes for table `reservation_payments`
--
ALTER TABLE `reservation_payments`
  ADD PRIMARY KEY (`res_payment_id`),
  ADD KEY `idx_rp_res` (`reservation_id`),
  ADD KEY `fk_rp_user` (`user_id`);

--
-- Indexes for table `reviews`
--
ALTER TABLE `reviews`
  ADD PRIMARY KEY (`review_id`),
  ADD KEY `fk_rev_user` (`user_id`);

--
-- Indexes for table `system_settings`
--
ALTER TABLE `system_settings`
  ADD PRIMARY KEY (`setting_id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`);

--
-- Indexes for table `tables`
--
ALTER TABLE `tables`
  ADD PRIMARY KEY (`table_id`),
  ADD UNIQUE KEY `table_code` (`table_code`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_users_role` (`role`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `admin_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `carts`
--
ALTER TABLE `carts`
  MODIFY `cart_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `cart_items`
--
ALTER TABLE `cart_items`
  MODIFY `cart_item_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT for table `categories`
--
ALTER TABLE `categories`
  MODIFY `category_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `customer_favorites`
--
ALTER TABLE `customer_favorites`
  MODIFY `favorite_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `customer_taste_profiles`
--
ALTER TABLE `customer_taste_profiles`
  MODIFY `profile_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `menu_items`
--
ALTER TABLE `menu_items`
  MODIFY `item_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `orders`
--
ALTER TABLE `orders`
  MODIFY `order_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `order_items`
--
ALTER TABLE `order_items`
  MODIFY `order_item_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `payment_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `refunds`
--
ALTER TABLE `refunds`
  MODIFY `refund_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `reservations`
--
ALTER TABLE `reservations`
  MODIFY `reservation_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `reservation_payments`
--
ALTER TABLE `reservation_payments`
  MODIFY `res_payment_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `reviews`
--
ALTER TABLE `reviews`
  MODIFY `review_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `system_settings`
--
ALTER TABLE `system_settings`
  MODIFY `setting_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `tables`
--
ALTER TABLE `tables`
  MODIFY `table_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `admins`
--
ALTER TABLE `admins`
  ADD CONSTRAINT `fk_admins_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `carts`
--
ALTER TABLE `carts`
  ADD CONSTRAINT `fk_carts_res` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`reservation_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_carts_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `cart_items`
--
ALTER TABLE `cart_items`
  ADD CONSTRAINT `fk_ci_cart` FOREIGN KEY (`cart_id`) REFERENCES `carts` (`cart_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_ci_item` FOREIGN KEY (`item_id`) REFERENCES `menu_items` (`item_id`) ON DELETE CASCADE;

--
-- Constraints for table `customer_favorites`
--
ALTER TABLE `customer_favorites`
  ADD CONSTRAINT `fk_fav_item` FOREIGN KEY (`item_id`) REFERENCES `menu_items` (`item_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_fav_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `customer_taste_profiles`
--
ALTER TABLE `customer_taste_profiles`
  ADD CONSTRAINT `fk_taste_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `menu_items`
--
ALTER TABLE `menu_items`
  ADD CONSTRAINT `fk_menu_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`category_id`);

--
-- Constraints for table `orders`
--
ALTER TABLE `orders`
  ADD CONSTRAINT `fk_ord_res` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`reservation_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_ord_table` FOREIGN KEY (`table_id`) REFERENCES `tables` (`table_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_ord_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `order_items`
--
ALTER TABLE `order_items`
  ADD CONSTRAINT `fk_oi_item` FOREIGN KEY (`item_id`) REFERENCES `menu_items` (`item_id`),
  ADD CONSTRAINT `fk_oi_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE;

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `fk_pay_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_pay_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `refunds`
--
ALTER TABLE `refunds`
  ADD CONSTRAINT `fk_refund_admin` FOREIGN KEY (`processed_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_refund_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_refund_res` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`reservation_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_refund_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `reservations`
--
ALTER TABLE `reservations`
  ADD CONSTRAINT `fk_res_table` FOREIGN KEY (`table_id`) REFERENCES `tables` (`table_id`),
  ADD CONSTRAINT `fk_res_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `reservation_payments`
--
ALTER TABLE `reservation_payments`
  ADD CONSTRAINT `fk_rp_res` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`reservation_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_rp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `reviews`
--
ALTER TABLE `reviews`
  ADD CONSTRAINT `fk_rev_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;
--
-- Database: `phpmyadmin`
--
CREATE DATABASE IF NOT EXISTS `phpmyadmin` DEFAULT CHARACTER SET utf8mb3 COLLATE utf8mb3_bin;
USE `phpmyadmin`;

-- --------------------------------------------------------

--
-- Table structure for table `pma__bookmark`
--

CREATE TABLE `pma__bookmark` (
  `id` int(10) UNSIGNED NOT NULL,
  `dbase` varchar(255) NOT NULL DEFAULT '',
  `user` varchar(255) NOT NULL DEFAULT '',
  `label` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL DEFAULT '',
  `query` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Bookmarks';

-- --------------------------------------------------------

--
-- Table structure for table `pma__central_columns`
--

CREATE TABLE `pma__central_columns` (
  `db_name` varchar(64) NOT NULL,
  `col_name` varchar(64) NOT NULL,
  `col_type` varchar(64) NOT NULL,
  `col_length` text DEFAULT NULL,
  `col_collation` varchar(64) NOT NULL,
  `col_isNull` tinyint(1) NOT NULL,
  `col_extra` varchar(255) DEFAULT '',
  `col_default` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Central list of columns';

-- --------------------------------------------------------

--
-- Table structure for table `pma__column_info`
--

CREATE TABLE `pma__column_info` (
  `id` int(5) UNSIGNED NOT NULL,
  `db_name` varchar(64) NOT NULL DEFAULT '',
  `table_name` varchar(64) NOT NULL DEFAULT '',
  `column_name` varchar(64) NOT NULL DEFAULT '',
  `comment` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL DEFAULT '',
  `mimetype` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL DEFAULT '',
  `transformation` varchar(255) NOT NULL DEFAULT '',
  `transformation_options` varchar(255) NOT NULL DEFAULT '',
  `input_transformation` varchar(255) NOT NULL DEFAULT '',
  `input_transformation_options` varchar(255) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Column information for phpMyAdmin';

-- --------------------------------------------------------

--
-- Table structure for table `pma__designer_settings`
--

CREATE TABLE `pma__designer_settings` (
  `username` varchar(64) NOT NULL,
  `settings_data` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Settings related to Designer';

-- --------------------------------------------------------

--
-- Table structure for table `pma__export_templates`
--

CREATE TABLE `pma__export_templates` (
  `id` int(5) UNSIGNED NOT NULL,
  `username` varchar(64) NOT NULL,
  `export_type` varchar(10) NOT NULL,
  `template_name` varchar(64) NOT NULL,
  `template_data` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Saved export templates';

-- --------------------------------------------------------

--
-- Table structure for table `pma__favorite`
--

CREATE TABLE `pma__favorite` (
  `username` varchar(64) NOT NULL,
  `tables` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Favorite tables';

-- --------------------------------------------------------

--
-- Table structure for table `pma__history`
--

CREATE TABLE `pma__history` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `username` varchar(64) NOT NULL DEFAULT '',
  `db` varchar(64) NOT NULL DEFAULT '',
  `table` varchar(64) NOT NULL DEFAULT '',
  `timevalue` timestamp NOT NULL DEFAULT current_timestamp(),
  `sqlquery` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='SQL history for phpMyAdmin';

-- --------------------------------------------------------

--
-- Table structure for table `pma__navigationhiding`
--

CREATE TABLE `pma__navigationhiding` (
  `username` varchar(64) NOT NULL,
  `item_name` varchar(64) NOT NULL,
  `item_type` varchar(64) NOT NULL,
  `db_name` varchar(64) NOT NULL,
  `table_name` varchar(64) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Hidden items of navigation tree';

-- --------------------------------------------------------

--
-- Table structure for table `pma__pdf_pages`
--

CREATE TABLE `pma__pdf_pages` (
  `db_name` varchar(64) NOT NULL DEFAULT '',
  `page_nr` int(10) UNSIGNED NOT NULL,
  `page_descr` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='PDF relation pages for phpMyAdmin';

-- --------------------------------------------------------

--
-- Table structure for table `pma__recent`
--

CREATE TABLE `pma__recent` (
  `username` varchar(64) NOT NULL,
  `tables` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Recently accessed tables';

--
-- Dumping data for table `pma__recent`
--

INSERT INTO `pma__recent` (`username`, `tables`) VALUES
('root', '[{\"db\":\"bella_vista_db\",\"table\":\"users\"},{\"db\":\"bella_vista_db\",\"table\":\"orders\"},{\"db\":\"bella_vista_db\",\"table\":\"order_items\"},{\"db\":\"bella_vista_db\",\"table\":\"admins\"},{\"db\":\"bella_vista_db\",\"table\":\"cart_items\"},{\"db\":\"bella_vista_db\",\"table\":\"categories\"},{\"db\":\"bella_vista_db\",\"table\":\"customer_taste_profiles\"},{\"db\":\"bella_vista_db\",\"table\":\"carts\"},{\"db\":\"bella_vista_db\",\"table\":\"reviews\"},{\"db\":\"bella_vista_db\",\"table\":\"customer_favorites\"}]');

-- --------------------------------------------------------

--
-- Table structure for table `pma__relation`
--

CREATE TABLE `pma__relation` (
  `master_db` varchar(64) NOT NULL DEFAULT '',
  `master_table` varchar(64) NOT NULL DEFAULT '',
  `master_field` varchar(64) NOT NULL DEFAULT '',
  `foreign_db` varchar(64) NOT NULL DEFAULT '',
  `foreign_table` varchar(64) NOT NULL DEFAULT '',
  `foreign_field` varchar(64) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Relation table';

-- --------------------------------------------------------

--
-- Table structure for table `pma__savedsearches`
--

CREATE TABLE `pma__savedsearches` (
  `id` int(5) UNSIGNED NOT NULL,
  `username` varchar(64) NOT NULL DEFAULT '',
  `db_name` varchar(64) NOT NULL DEFAULT '',
  `search_name` varchar(64) NOT NULL DEFAULT '',
  `search_data` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Saved searches';

-- --------------------------------------------------------

--
-- Table structure for table `pma__table_coords`
--

CREATE TABLE `pma__table_coords` (
  `db_name` varchar(64) NOT NULL DEFAULT '',
  `table_name` varchar(64) NOT NULL DEFAULT '',
  `pdf_page_number` int(11) NOT NULL DEFAULT 0,
  `x` float UNSIGNED NOT NULL DEFAULT 0,
  `y` float UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Table coordinates for phpMyAdmin PDF output';

-- --------------------------------------------------------

--
-- Table structure for table `pma__table_info`
--

CREATE TABLE `pma__table_info` (
  `db_name` varchar(64) NOT NULL DEFAULT '',
  `table_name` varchar(64) NOT NULL DEFAULT '',
  `display_field` varchar(64) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Table information for phpMyAdmin';

-- --------------------------------------------------------

--
-- Table structure for table `pma__table_uiprefs`
--

CREATE TABLE `pma__table_uiprefs` (
  `username` varchar(64) NOT NULL,
  `db_name` varchar(64) NOT NULL,
  `table_name` varchar(64) NOT NULL,
  `prefs` text NOT NULL,
  `last_update` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Tables'' UI preferences';

-- --------------------------------------------------------

--
-- Table structure for table `pma__tracking`
--

CREATE TABLE `pma__tracking` (
  `db_name` varchar(64) NOT NULL,
  `table_name` varchar(64) NOT NULL,
  `version` int(10) UNSIGNED NOT NULL,
  `date_created` datetime NOT NULL,
  `date_updated` datetime NOT NULL,
  `schema_snapshot` text NOT NULL,
  `schema_sql` text DEFAULT NULL,
  `data_sql` longtext DEFAULT NULL,
  `tracking` set('UPDATE','REPLACE','INSERT','DELETE','TRUNCATE','CREATE DATABASE','ALTER DATABASE','DROP DATABASE','CREATE TABLE','ALTER TABLE','RENAME TABLE','DROP TABLE','CREATE INDEX','DROP INDEX','CREATE VIEW','ALTER VIEW','DROP VIEW') DEFAULT NULL,
  `tracking_active` int(1) UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Database changes tracking for phpMyAdmin';

-- --------------------------------------------------------

--
-- Table structure for table `pma__userconfig`
--

CREATE TABLE `pma__userconfig` (
  `username` varchar(64) NOT NULL,
  `timevalue` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `config_data` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='User preferences storage for phpMyAdmin';

--
-- Dumping data for table `pma__userconfig`
--

INSERT INTO `pma__userconfig` (`username`, `timevalue`, `config_data`) VALUES
('root', '2026-12-10 10:59:04', '{\"Console\\/Mode\":\"collapse\"}');

-- --------------------------------------------------------

--
-- Table structure for table `pma__usergroups`
--

CREATE TABLE `pma__usergroups` (
  `usergroup` varchar(64) NOT NULL,
  `tab` varchar(64) NOT NULL,
  `allowed` enum('Y','N') NOT NULL DEFAULT 'N'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='User groups with configured menu items';

-- --------------------------------------------------------

--
-- Table structure for table `pma__users`
--

CREATE TABLE `pma__users` (
  `username` varchar(64) NOT NULL,
  `usergroup` varchar(64) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Users and their assignments to user groups';

--
-- Indexes for dumped tables
--

--
-- Indexes for table `pma__bookmark`
--
ALTER TABLE `pma__bookmark`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `pma__central_columns`
--
ALTER TABLE `pma__central_columns`
  ADD PRIMARY KEY (`db_name`,`col_name`);

--
-- Indexes for table `pma__column_info`
--
ALTER TABLE `pma__column_info`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `db_name` (`db_name`,`table_name`,`column_name`);

--
-- Indexes for table `pma__designer_settings`
--
ALTER TABLE `pma__designer_settings`
  ADD PRIMARY KEY (`username`);

--
-- Indexes for table `pma__export_templates`
--
ALTER TABLE `pma__export_templates`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `u_user_type_template` (`username`,`export_type`,`template_name`);

--
-- Indexes for table `pma__favorite`
--
ALTER TABLE `pma__favorite`
  ADD PRIMARY KEY (`username`);

--
-- Indexes for table `pma__history`
--
ALTER TABLE `pma__history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `username` (`username`,`db`,`table`,`timevalue`);

--
-- Indexes for table `pma__navigationhiding`
--
ALTER TABLE `pma__navigationhiding`
  ADD PRIMARY KEY (`username`,`item_name`,`item_type`,`db_name`,`table_name`);

--
-- Indexes for table `pma__pdf_pages`
--
ALTER TABLE `pma__pdf_pages`
  ADD PRIMARY KEY (`page_nr`),
  ADD KEY `db_name` (`db_name`);

--
-- Indexes for table `pma__recent`
--
ALTER TABLE `pma__recent`
  ADD PRIMARY KEY (`username`);

--
-- Indexes for table `pma__relation`
--
ALTER TABLE `pma__relation`
  ADD PRIMARY KEY (`master_db`,`master_table`,`master_field`),
  ADD KEY `foreign_field` (`foreign_db`,`foreign_table`);

--
-- Indexes for table `pma__savedsearches`
--
ALTER TABLE `pma__savedsearches`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `u_savedsearches_username_dbname` (`username`,`db_name`,`search_name`);

--
-- Indexes for table `pma__table_coords`
--
ALTER TABLE `pma__table_coords`
  ADD PRIMARY KEY (`db_name`,`table_name`,`pdf_page_number`);

--
-- Indexes for table `pma__table_info`
--
ALTER TABLE `pma__table_info`
  ADD PRIMARY KEY (`db_name`,`table_name`);

--
-- Indexes for table `pma__table_uiprefs`
--
ALTER TABLE `pma__table_uiprefs`
  ADD PRIMARY KEY (`username`,`db_name`,`table_name`);

--
-- Indexes for table `pma__tracking`
--
ALTER TABLE `pma__tracking`
  ADD PRIMARY KEY (`db_name`,`table_name`,`version`);

--
-- Indexes for table `pma__userconfig`
--
ALTER TABLE `pma__userconfig`
  ADD PRIMARY KEY (`username`);

--
-- Indexes for table `pma__usergroups`
--
ALTER TABLE `pma__usergroups`
  ADD PRIMARY KEY (`usergroup`,`tab`,`allowed`);

--
-- Indexes for table `pma__users`
--
ALTER TABLE `pma__users`
  ADD PRIMARY KEY (`username`,`usergroup`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `pma__bookmark`
--
ALTER TABLE `pma__bookmark`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pma__column_info`
--
ALTER TABLE `pma__column_info`
  MODIFY `id` int(5) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pma__export_templates`
--
ALTER TABLE `pma__export_templates`
  MODIFY `id` int(5) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pma__history`
--
ALTER TABLE `pma__history`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pma__pdf_pages`
--
ALTER TABLE `pma__pdf_pages`
  MODIFY `page_nr` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pma__savedsearches`
--
ALTER TABLE `pma__savedsearches`
  MODIFY `id` int(5) UNSIGNED NOT NULL AUTO_INCREMENT;
--
-- Database: `test`
--
CREATE DATABASE IF NOT EXISTS `test` DEFAULT CHARACTER SET latin1 COLLATE latin1_swedish_ci;
USE `test`;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
