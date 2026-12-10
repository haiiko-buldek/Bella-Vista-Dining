CREATE DATABASE IF NOT EXISTS `bella_vista_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE `bella_vista_db`;

SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `users` (
  `user_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) NOT NULL UNIQUE,
  `phone` VARCHAR(20) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  KEY `idx_users_role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admins` (
  `admin_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL UNIQUE,
  `admin_title` VARCHAR(100) NOT NULL DEFAULT 'Restaurant Administrator',
  `permissions_json` JSON NULL,
  `last_login_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`admin_id`),
  CONSTRAINT `fk_admins_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `customer_taste_profiles` (
  `profile_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL UNIQUE,
  `consent_granted` TINYINT(1) NOT NULL DEFAULT 0,
  `dietary_goal` VARCHAR(60) NOT NULL DEFAULT 'Balanced',
  `allergies` VARCHAR(255) NOT NULL DEFAULT '',
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`profile_id`),
  CONSTRAINT `fk_taste_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `categories` (
  `category_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_name` VARCHAR(100) NOT NULL UNIQUE,
  `slug` VARCHAR(100) NOT NULL UNIQUE,
  `description` VARCHAR(255) NULL,
  `sort_order` INT NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `menu_items` (
  `item_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NOT NULL,
  `item_name` VARCHAR(140) NOT NULL,
  `description` TEXT NOT NULL,
  `price` DECIMAL(10,2) NOT NULL,
  `image_path` VARCHAR(255) NOT NULL DEFAULT 'assets/images/menu/crispy-pata.jpg',
  `calories` INT UNSIGNED NOT NULL DEFAULT 0,
  `carbs_g` DECIMAL(6,1) NOT NULL DEFAULT 0.0,
  `protein_g` DECIMAL(6,1) NOT NULL DEFAULT 0.0,
  `fat_g` DECIMAL(6,1) NOT NULL DEFAULT 0.0,
  `is_nutrition_verified` TINYINT(1) NOT NULL DEFAULT 1,
  `is_signature` TINYINT(1) NOT NULL DEFAULT 0,
  `is_available` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`item_id`),
  KEY `idx_menu_category` (`category_id`),
  KEY `idx_menu_avail` (`is_available`),
  CONSTRAINT `fk_menu_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`category_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ensure is_nutrition_verified exists if upgrading an older database
ALTER TABLE `menu_items`
  ADD COLUMN IF NOT EXISTS `is_nutrition_verified` TINYINT(1) NOT NULL DEFAULT 1 AFTER `fat_g`;

CREATE TABLE IF NOT EXISTS `customer_favorites` (
  `favorite_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`favorite_id`),
  UNIQUE KEY `uq_user_item_fav` (`user_id`, `item_id`),
  CONSTRAINT `fk_fav_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fav_item` FOREIGN KEY (`item_id`) REFERENCES `menu_items` (`item_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tables` (
  `table_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `table_code` VARCHAR(30) NOT NULL UNIQUE,
  `table_name` VARCHAR(80) NOT NULL,
  `zone_type` ENUM('standard', 'family', 'vip') NOT NULL,
  `min_capacity` INT UNSIGNED NOT NULL,
  `max_capacity` INT UNSIGNED NOT NULL,
  `standard_capacity` INT UNSIGNED NOT NULL,
  `reservation_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `min_order_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `extra_guest_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('Available', 'Reserved', 'Occupied', 'Clean-up') NOT NULL DEFAULT 'Available',
  `description` VARCHAR(255) NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`table_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reservations` (
  `reservation_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference_code` VARCHAR(40) NOT NULL UNIQUE,
  `user_id` INT UNSIGNED NULL,
  `table_id` INT UNSIGNED NOT NULL,
  `customer_name` VARCHAR(120) NOT NULL,
  `customer_email` VARCHAR(150) NOT NULL,
  `customer_phone` VARCHAR(20) NOT NULL,
  `reservation_date` DATE NOT NULL,
  `time_slot` VARCHAR(40) NOT NULL,
  `guest_count` INT UNSIGNED NOT NULL,
  `extra_guests` INT UNSIGNED NOT NULL DEFAULT 0,
  `reservation_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `min_order_required` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `special_requests` TEXT NULL,
  `terms_accepted` TINYINT(1) NOT NULL DEFAULT 1,
  `status` ENUM('Pending', 'Confirmed', 'Cancelled', 'Completed') NOT NULL DEFAULT 'Pending',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`reservation_id`),
  KEY `idx_res_user` (`user_id`),
  KEY `idx_res_table_slot` (`table_id`, `reservation_date`, `time_slot`),
  CONSTRAINT `fk_res_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_res_table` FOREIGN KEY (`table_id`) REFERENCES `tables` (`table_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reservation_payments` (
  `res_payment_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reservation_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NULL,
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `payment_method` VARCHAR(50) NOT NULL,
  `transaction_ref` VARCHAR(80) NOT NULL,
  `payment_status` ENUM('Pending', 'Paid', 'Refunded', 'Forfeited') NOT NULL DEFAULT 'Pending',
  `paid_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`res_payment_id`),
  KEY `idx_rp_res` (`reservation_id`),
  CONSTRAINT `fk_rp_res` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`reservation_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `carts` (
  `cart_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL UNIQUE,
  `reservation_id` INT UNSIGNED NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`cart_id`),
  CONSTRAINT `fk_carts_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_carts_res` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`reservation_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cart_items` (
  `cart_item_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cart_id` INT UNSIGNED NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `special_instructions` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`cart_item_id`),
  UNIQUE KEY `uq_cart_item` (`cart_id`, `item_id`),
  CONSTRAINT `fk_ci_cart` FOREIGN KEY (`cart_id`) REFERENCES `carts` (`cart_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ci_item` FOREIGN KEY (`item_id`) REFERENCES `menu_items` (`item_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `orders` (
  `order_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_reference` VARCHAR(40) NOT NULL UNIQUE,
  `user_id` INT UNSIGNED NULL,
  `reservation_id` INT UNSIGNED NULL,
  `table_id` INT UNSIGNED NULL,
  `customer_name` VARCHAR(120) NOT NULL,
  `customer_email` VARCHAR(150) NOT NULL,
  `customer_phone` VARCHAR(20) NOT NULL,
  `food_subtotal` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `reservation_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `total_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `paid_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `remaining_balance` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `special_instructions` TEXT NULL,
  `payment_status` ENUM('Unpaid', 'Partially Paid', 'Paid', 'Failed') NOT NULL DEFAULT 'Unpaid',
  `order_status` ENUM('Pending', 'Awaiting Payment', 'Confirmed', 'Preparing', 'Ready', 'Served', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Pending',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`order_id`),
  KEY `idx_ord_user` (`user_id`),
  KEY `idx_ord_res` (`reservation_id`),
  CONSTRAINT `fk_ord_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ord_res` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`reservation_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ord_table` FOREIGN KEY (`table_id`) REFERENCES `tables` (`table_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `order_items` (
  `order_item_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `unit_price` DECIMAL(10,2) NOT NULL,
  `line_total` DECIMAL(10,2) NOT NULL,
  `special_instructions` VARCHAR(255) NULL,
  PRIMARY KEY (`order_item_id`),
  KEY `idx_oi_order` (`order_id`),
  CONSTRAINT `fk_oi_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_oi_item` FOREIGN KEY (`item_id`) REFERENCES `menu_items` (`item_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payments` (
  `payment_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NULL,
  `payment_channel` ENUM('GCash', 'GCash QR', 'Maya', 'Maya QR', 'Card', 'Onsite Cash', 'Onsite Card') NOT NULL,
  `payment_type` ENUM('Downpayment', 'Full Payment', 'Onsite Settlement') NOT NULL DEFAULT 'Full Payment',
  `gateway_provider` VARCHAR(60) NOT NULL DEFAULT 'Server-Verified Gateway',
  `gateway_transaction_id` VARCHAR(120) NULL,
  `reference_number` VARCHAR(80) NOT NULL,
  `amount_paid` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `remaining_balance` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('Pending', 'Verified Paid', 'Failed', 'Rejected', 'Expired') NOT NULL DEFAULT 'Pending',
  `webhook_verified_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`payment_id`),
  KEY `idx_pay_order` (`order_id`),
  CONSTRAINT `fk_pay_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pay_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reviews` (
  `review_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL,
  `sender_name` VARCHAR(120) NOT NULL,
  `sender_email` VARCHAR(150) NULL,
  `rating` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `message` TEXT NOT NULL,
  `source_page` ENUM('home', 'contact') NOT NULL DEFAULT 'home',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`review_id`),
  CONSTRAINT `fk_rev_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `system_settings` (
  `setting_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `setting_key` VARCHAR(100) NOT NULL UNIQUE,
  `setting_value` TEXT NOT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

INSERT IGNORE INTO `users` (`user_id`, `full_name`, `email`, `phone`, `password_hash`, `role`, `is_active`) VALUES
(1, 'Bella Vista Admin', 'admin@bellavista.ph', '09171234567', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 1);

INSERT IGNORE INTO `admins` (`user_id`, `admin_title`) VALUES
(1, 'General Manager & System Administrator');

INSERT IGNORE INTO `categories` (`category_id`, `category_name`, `slug`, `description`, `sort_order`) VALUES
(1, 'Main Courses / Specialties', 'main-courses-specialties', 'Signature Filipino comfort classics and farm-to-table specialties.', 1),
(2, 'Appetizers & Soups', 'appetizers-soups', 'Savory starters, crispy small plates, and warm broths.', 2),
(3, 'Desserts & Drinks', 'desserts-drinks', 'House-made sweet finishes and refreshing botanical beverages.', 3);

-- Clean up any accidental duplicate categories before seeding dishes
UPDATE `menu_items` m
JOIN `categories` c ON m.category_id = c.category_id
SET m.category_id = 1
WHERE c.category_id <> 1 AND c.category_name LIKE 'Main Course%';

UPDATE `menu_items` m
JOIN `categories` c ON m.category_id = c.category_id
SET m.category_id = 2
WHERE c.category_id <> 2 AND (c.category_name LIKE 'Appetizer%' OR c.category_name LIKE 'Soup%');

UPDATE `menu_items` m
JOIN `categories` c ON m.category_id = c.category_id
SET m.category_id = 3
WHERE c.category_id <> 3 AND (c.category_name LIKE 'Dessert%' OR c.category_name LIKE 'Drink%');

DELETE FROM `categories`
WHERE `category_id` NOT IN (1, 2, 3)
  AND (
    `category_name` LIKE 'Main Course%' OR
    `category_name` LIKE 'Appetizer%' OR
    `category_name` LIKE 'Soup%' OR
    `category_name` LIKE 'Dessert%' OR
    `category_name` LIKE 'Drink%'
  );

INSERT IGNORE INTO `menu_items` (`item_id`, `category_id`, `item_name`, `description`, `price`, `image_path`, `calories`, `carbs_g`, `protein_g`, `fat_g`, `is_nutrition_verified`, `is_signature`, `is_available`) VALUES
(1, 1, 'Crispy Pata', 'Slow-simmered and crisp-fried pork knuckle served with spiced cane vinegar and soy dipping sauce.', 820.00, 'assets/images/menu/crispy-pata.jpg', 680, 12.0, 46.0, 48.0, 1, 1, 1),
(2, 1, 'Beef Kare-Kare', 'Tender beef oxtail and tripe simmered in roasted peanut sauce with eggplant, sitaw, and bok choy.', 560.00, 'assets/images/menu/beef-kare-kare.jpg', 540, 22.0, 38.0, 32.0, 1, 1, 1),
(3, 1, 'Grilled Salmon', 'Pan-seared salmon fillet with herb butter, charred asparagus, and lemon caper glaze.', 640.00, 'assets/images/menu/grilled-salmon.jpg', 460, 11.0, 42.0, 26.0, 1, 1, 1),
(4, 1, 'Lechon Kawali', 'Golden-crisp pork belly slices served with liver sauce and pickled papaya.', 440.00, 'assets/images/menu/lechon-kawali.jpg', 590, 8.0, 34.0, 45.0, 1, 0, 1),
(5, 2, 'Truffle Mushroom Croquettes', 'Crisp golden mushroom croquettes finished with wild herb aioli.', 290.00, 'assets/images/menu/truffle-mushroom-croquettes.jpg', 340, 28.0, 9.0, 14.0, 1, 1, 1),
(6, 2, 'Sinigang na Baboy', 'Tamarind-simmered pork and heirloom vegetables in a bright, comforting broth.', 390.00, 'assets/images/menu/sinigang-na-baboy.jpg', 360, 14.0, 32.0, 14.0, 1, 1, 1),
(7, 2, 'Tinola Manok Garden Broth', 'Free-range chicken simmered with ginger, green papaya, and malunggay leaves.', 320.00, 'assets/images/menu/tinola-manok.jpg', 260, 10.0, 31.0, 9.0, 1, 0, 1),
(8, 3, 'Tablea Chocolate Sans Rival', 'Crisp cashew meringue layers with rich Batangas tablea cocoa buttercream.', 280.00, 'assets/images/menu/tablea-sans-rival.jpg', 420, 44.0, 7.0, 24.0, 1, 1, 1),
(9, 3, 'Halo-Halo Cheesecake', 'Creamy cheesecake layered with purple yam, sweet beans, and tropical fruit notes.', 320.00, 'assets/images/menu/halo-halo-cheesecake.jpg', 390, 38.0, 8.0, 21.0, 1, 0, 1),
(10, 3, 'Calamansi Pandan Cooler', 'Freshly pressed calamansi juice infused with fragrant pandan leaves and lightly sweetened.', 145.00, 'assets/images/menu/calamansi-pandan-cooler.jpg', 95, 22.0, 0.5, 0.2, 1, 0, 1);

-- Remove any duplicate dish rows with identical names (keeps the lowest item_id)
DELETE m1 FROM `menu_items` m1
INNER JOIN `menu_items` m2
WHERE m1.item_id > m2.item_id
  AND LOWER(TRIM(m1.item_name)) = LOWER(TRIM(m2.item_name));

INSERT IGNORE INTO `tables` (`table_code`, `table_name`, `zone_type`, `min_capacity`, `max_capacity`, `standard_capacity`, `reservation_fee`, `min_order_amount`, `extra_guest_fee`, `status`, `description`) VALUES
('S1', 'Standard Table S1', 'standard', 2, 4, 4, 0.00, 1000.00, 0.00, 'Available', 'Cozy window-side table for 2 to 4 guests; P1,000 minimum order.'),
('S2', 'Standard Table S2', 'standard', 2, 4, 4, 0.00, 1000.00, 0.00, 'Available', 'Garden-view dining table for 2 to 4 guests; P1,000 minimum order.'),
('S3', 'Standard Table S3', 'standard', 2, 4, 4, 0.00, 1000.00, 0.00, 'Available', 'Central dining room table for 2 to 4 guests; P1,000 minimum order.'),
('S4', 'Standard Table S4', 'standard', 2, 4, 4, 0.00, 1000.00, 0.00, 'Available', 'Quiet corner table for 2 to 4 guests; P1,000 minimum order.'),
('F1', 'Family Table F1', 'family', 5, 8, 8, 500.00, 0.00, 0.00, 'Available', 'Spacious family table for 5 to 8 guests; P500 consumable reservation fee.'),
('F2', 'Family Table F2', 'family', 5, 8, 8, 500.00, 0.00, 0.00, 'Available', 'Garden-adjacent family table for 5 to 8 guests; P500 consumable reservation fee.'),
('F3', 'Family Table F3', 'family', 5, 8, 8, 500.00, 0.00, 0.00, 'Available', 'Long family table for 5 to 8 guests; P500 consumable reservation fee.'),
('VIP 1', 'VIP Function Room 1', 'vip', 15, 20, 15, 2500.00, 0.00, 300.00, 'Available', 'Private room for 15-20 guests; P2,500 consumable fee + P300/guest above 15.'),
('VIP 2', 'VIP Function Room 2', 'vip', 15, 20, 15, 2500.00, 0.00, 300.00, 'Available', 'Private function room for 15-20 guests; P2,500 consumable fee + P300/guest above 15.');

INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`) VALUES
('restaurant_name', 'Bella Vista Dining'),
('tagline', 'Lutong-Pinoy Comfort, Fresh from the Farm.'),
('hero_headline', 'Good Food. Great Company. Beautiful Views.'),
('address', 'Beside SM City Sto. Tomas, San Roque, Santo Tomas, Batangas'),
('phone', '+63 917 555 0198'),
('email', 'reservations@bellavista.ph'),
('operating_days', 'Tuesday – Sunday (Closed Mondays)'),
('operating_hours', '10:00 AM – 10:00 PM'),
('grace_period_minutes', '15'),
('downpayment_rate', '0.50'),
('gateway_webhook_secret', 'bvd_local_webhook_secret_change_in_prod');