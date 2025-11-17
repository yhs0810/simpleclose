DROP DATABASE IF EXISTS simpleclose;
CREATE DATABASE simpleclose;

USE simpleclose;

DROP TABLE IF EXISTS admin;

CREATE TABLE admin (
  admin_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username VARCHAR(64) NOT NULL,
  password VARCHAR(255) NOT NULL,
  PRIMARY KEY (admin_id),
  UNIQUE KEY uq_admin_username (username)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS user;

CREATE TABLE user (
  user_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_name VARCHAR(64) NOT NULL,
  user_password VARCHAR(255) NOT NULL,
  first_name VARCHAR(64) DEFAULT NULL COMMENT 'User first name',
  middle_name VARCHAR(64) DEFAULT NULL COMMENT 'User middle name (optional)',
  last_name VARCHAR(64) DEFAULT NULL COMMENT 'User last name',
  email VARCHAR(255) DEFAULT NULL,
  email_verified TINYINT(1) DEFAULT 0,
  email_verify_token CHAR(64) DEFAULT NULL,
  email_verify_expires DATETIME DEFAULT NULL,
  password_reset_token CHAR(64) DEFAULT NULL COMMENT 'Token for password reset via email',
  password_reset_expires DATETIME DEFAULT NULL COMMENT 'Password reset token expiration time',
  temp_new_email VARCHAR(255) DEFAULT NULL COMMENT 'Temporary storage for new email during change verification',
  phone VARCHAR(32) DEFAULT NULL,
  phone_verified TINYINT(1) DEFAULT 0,
  profile_image VARCHAR(255) DEFAULT NULL COMMENT 'Path to user profile image',
  registration_status ENUM('pending', 'completed') DEFAULT 'pending',
  id_verified TINYINT(1) DEFAULT 0,
  id_verification_status ENUM('not_submitted','pending_review','rejected','verified') DEFAULT 'not_submitted',
  id_rejection_reason VARCHAR(512) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_user_name (user_name),
  UNIQUE KEY uq_email (email),
  INDEX idx_email_verified (email_verified),
  INDEX idx_phone_verified (phone_verified),
  INDEX idx_registration_status (registration_status),
  INDEX idx_password_reset_token (password_reset_token)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS post;

CREATE TABLE post (
  post_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  title VARCHAR(255) NOT NULL,
  description TEXT NOT NULL,
  price DECIMAL(15,2) NOT NULL,
  bedrooms INT UNSIGNED NOT NULL,
  bathrooms INT UNSIGNED NOT NULL,
  area DECIMAL(10,2) NOT NULL,
  parking INT UNSIGNED DEFAULT 0,
  address VARCHAR(500) NOT NULL COMMENT 'Full formatted address',
  house_number VARCHAR(20) DEFAULT NULL COMMENT 'House/building number',
  street_name VARCHAR(100) DEFAULT NULL COMMENT 'Street name',
  street_type VARCHAR(50) DEFAULT NULL COMMENT 'Street type (Street, Avenue, Road, etc.)',
  city VARCHAR(100) DEFAULT NULL COMMENT 'City name',
  state VARCHAR(10) DEFAULT NULL COMMENT 'State/Province abbreviation (e.g., CA, NY, AB)',
  postal_code VARCHAR(20) DEFAULT NULL COMMENT 'Postal/ZIP code',
  latitude DECIMAL(10, 8) DEFAULT NULL,
  longitude DECIMAL(11, 8) DEFAULT NULL,
  contact_info VARCHAR(255) DEFAULT NULL,
  property_type VARCHAR(50) DEFAULT 'house' COMMENT 'Property type: detached_single_family, semi_detached_duplex, townhouse_rowhouse, condo_apartment, manufactured_mobile, modular_container, or legacy values',
  property_subtype VARCHAR(64) DEFAULT NULL COMMENT 'duplex, split-level, etc.',
  built_year YEAR DEFAULT NULL,
  lot_size DECIMAL(10,2) DEFAULT NULL COMMENT 'lot size (sqft)',
  basement_type ENUM('none', 'unfinished', 'finished', 'suite') DEFAULT 'none',
  parking_type ENUM('none', 'street', 'garage', 'driveway', 'carport') DEFAULT 'none',
  headline VARCHAR(100) DEFAULT NULL COMMENT 'short title (50 chars)',
  highlights JSON DEFAULT NULL COMMENT 'features: ["New Roof", "Energy Efficient"]',
  ai_estimated_price DECIMAL(15,2) DEFAULT NULL,
  listing_status ENUM('draft', 'under_review', 'active', 'rejected', 'sold', 'cancelled') DEFAULT 'draft',
  current_step TINYINT UNSIGNED DEFAULT 1 COMMENT 'Current step in listing creation (1-4)',
  rejection_reason TEXT DEFAULT NULL COMMENT 'Admin rejection reason',
  reviewed_by INT UNSIGNED DEFAULT NULL COMMENT 'Admin who reviewed',
  reviewed_at TIMESTAMP NULL DEFAULT NULL,
  plan_type ENUM('upfront', 'flexi', 'completion') DEFAULT NULL,
  published_at TIMESTAMP NULL DEFAULT NULL,
  status ENUM('active', 'sold', 'pending', 'draft') DEFAULT 'draft',
  main_image VARCHAR(500),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (post_id),
  FOREIGN KEY (user_id) REFERENCES user(user_id) ON DELETE CASCADE,
  INDEX idx_user_created (user_id, created_at),
  INDEX idx_title_address (title, address),
  INDEX idx_listing_status (listing_status, created_at),
  INDEX idx_plan_type (plan_type)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS post_images;

CREATE TABLE post_images (
  image_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  post_id INT UNSIGNED NOT NULL,
  image_path VARCHAR(500) NOT NULL,
  image_order INT UNSIGNED DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (image_id),
  KEY idx_post_id (post_id),
  KEY idx_image_order (image_order),
  KEY idx_post_order (post_id, image_order),
  FOREIGN KEY (post_id) REFERENCES post(post_id) ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reports (
    report_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id INT UNSIGNED NOT NULL,
    reporter_user_id INT UNSIGNED NOT NULL,
    report_reason ENUM('spam', 'inappropriate', 'fake', 'harassment', 'other') NOT NULL,
    report_description TEXT,
    report_status ENUM('pending', 'reviewed', 'resolved', 'dismissed') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reviewed_at TIMESTAMP NULL,
    reviewed_by INT UNSIGNED NULL,
    FOREIGN KEY (post_id) REFERENCES post(post_id) ON DELETE CASCADE,
    FOREIGN KEY (reporter_user_id) REFERENCES user(user_id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES user(user_id) ON DELETE SET NULL,
    INDEX idx_post_id (post_id),
    INDEX idx_reporter_user_id (reporter_user_id),
    INDEX idx_status (report_status),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wishlist (
    wishlist_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    post_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES user(user_id) ON DELETE CASCADE,
    FOREIGN KEY (post_id) REFERENCES post(post_id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_post (user_id, post_id),
    INDEX idx_user_id (user_id),
    INDEX idx_post_id (post_id),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS blocked_users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    blocked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES user(user_id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Messages table
CREATE TABLE IF NOT EXISTS conversations (
    conversation_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id INT UNSIGNED NOT NULL,
    buyer_id INT UNSIGNED NOT NULL,
    seller_id INT UNSIGNED NOT NULL,
    last_message_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (post_id) REFERENCES post(post_id) ON DELETE CASCADE,
    FOREIGN KEY (buyer_id) REFERENCES user(user_id) ON DELETE CASCADE,
    FOREIGN KEY (seller_id) REFERENCES user(user_id) ON DELETE CASCADE,
    UNIQUE KEY unique_conversation (post_id, buyer_id, seller_id),
    INDEX idx_buyer_id (buyer_id),
    INDEX idx_seller_id (seller_id),
    INDEX idx_post_id (post_id),
    INDEX idx_last_message (last_message_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messages (
    message_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    conversation_id INT UNSIGNED NOT NULL,
    sender_id INT UNSIGNED NOT NULL,
    message_text TEXT,
    media_path VARCHAR(500) DEFAULT NULL,
    media_type ENUM('image', 'video') DEFAULT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (conversation_id) REFERENCES conversations(conversation_id) ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES user(user_id) ON DELETE CASCADE,
    INDEX idx_conversation_id (conversation_id),
    INDEX idx_sender_id (sender_id),
    INDEX idx_created_at (created_at),
    INDEX idx_is_read (is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/* ---------- AVAILABILITY SCHEDULES TABLE ---------- */
CREATE TABLE IF NOT EXISTS availability_schedules (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id INT UNSIGNED NOT NULL,
    rule_type ENUM('weekday', 'specific') NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    weekdays JSON NULL COMMENT 'Array of weekday numbers (0=Sun, 6=Sat)',
    specific_date DATE NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (post_id) REFERENCES post(post_id) ON DELETE CASCADE,
    INDEX idx_post_id (post_id),
    INDEX idx_dates (start_date, end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/* ---------- SHOWING REQUESTS TABLE ---------- */
CREATE TABLE IF NOT EXISTS showing_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id INT UNSIGNED NOT NULL,
    conversation_id INT UNSIGNED NOT NULL,
    buyer_id INT UNSIGNED NOT NULL,
    buyer_name VARCHAR(255) NOT NULL,
    seller_id INT UNSIGNED NOT NULL,
    seller_name VARCHAR(255) NOT NULL,
    slot_date DATE NOT NULL,
    slot_time VARCHAR(50) NOT NULL,
    slot_full_text VARCHAR(500) NOT NULL,
    message TEXT NULL,
    status ENUM('pending', 'accepted', 'declined', 'cancelled') DEFAULT 'pending',
    seller_notification_seen BOOLEAN DEFAULT FALSE,
    notification_seen BOOLEAN DEFAULT FALSE,
    reschedule_requested BOOLEAN DEFAULT FALSE,
    cancellation_requested BOOLEAN DEFAULT FALSE,
    seller_reschedule_proposed BOOLEAN DEFAULT FALSE,
    cancelled_by ENUM('buyer', 'seller') NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NULL,
    FOREIGN KEY (post_id) REFERENCES post(post_id) ON DELETE CASCADE,
    FOREIGN KEY (conversation_id) REFERENCES conversations(conversation_id) ON DELETE CASCADE,
    FOREIGN KEY (buyer_id) REFERENCES user(user_id) ON DELETE CASCADE,
    FOREIGN KEY (seller_id) REFERENCES user(user_id) ON DELETE CASCADE,
    INDEX idx_conversation (conversation_id),
    INDEX idx_buyer (buyer_id),
    INDEX idx_seller (seller_id),
    INDEX idx_status (status),
    INDEX idx_slot_date (slot_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/* ---------- PHONE OTP TABLE (for Twilio flow) ---------- */
CREATE TABLE IF NOT EXISTS phone_otps (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  phone VARCHAR(32) NOT NULL,
  code_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  attempts TINYINT UNSIGNED DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id),
  INDEX (phone),
  FOREIGN KEY (user_id) REFERENCES user(user_id) ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

/* ---------- USER DOCUMENTS TABLE (for ID verification) ---------- */
CREATE TABLE IF NOT EXISTS user_documents (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  doc_type ENUM('id_front','id_back','pof') NOT NULL,
  storage_path VARCHAR(512) NOT NULL,
  mime_type VARCHAR(64) NOT NULL,
  file_size INT UNSIGNED NOT NULL,
  status ENUM('uploaded','approved','rejected') DEFAULT 'uploaded',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES user(user_id) ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

/* ---------- USER VERIFICATION EVENTS (audit log) ---------- */
CREATE TABLE IF NOT EXISTS user_verification_events (
  id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  tier ENUM('phone','id') NOT NULL,
  action ENUM('start','submit','approve','reject') NOT NULL,
  meta JSON NULL,
  ip VARCHAR(64) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES user(user_id) ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- 2. 판매 플랜 테이블
CREATE TABLE IF NOT EXISTS plans (
  plan_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  plan_name VARCHAR(64) NOT NULL,
  plan_type ENUM('upfront', 'flexi', 'completion') NOT NULL,
  upfront_fee DECIMAL(10,2) DEFAULT 0.00,
  percentage_fee DECIMAL(5,2) DEFAULT 0.00 COMMENT '퍼센트 (0.85 = 0.85%)',
  description TEXT,
  features JSON DEFAULT NULL,
  is_active TINYINT(1) DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (plan_id),
  UNIQUE KEY uq_plan_type (plan_type)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- 기본 플랜 데이터 삽입
INSERT INTO plans (plan_name, plan_type, upfront_fee, percentage_fee, description, features) VALUES
('Upfront Flat', 'upfront', 4999.00, 0.00, 'Pay once, get full service', '["Full MLS listing", "Professional photography", "Open house coordination", "Negotiation support"]'),
('Flexi-Pay', 'flexi', 499.00, 0.85, 'Lower upfront, flexible, premium support', '["Everything in Upfront", "Premium marketing", "Virtual tours", "Dedicated agent"]'),
('Pay on Completion', 'completion', 0.00, 0.90, 'Pay after your home is sold', '["List on MLS", "Basic marketing", "Standard support", "Payment after closing"]')
ON DUPLICATE KEY UPDATE 
  plan_name = VALUES(plan_name),
  upfront_fee = VALUES(upfront_fee),
  percentage_fee = VALUES(percentage_fee),
  description = VALUES(description),
  features = VALUES(features);

-- 3. 결제 테이블
CREATE TABLE IF NOT EXISTS payments (
  payment_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  post_id INT UNSIGNED DEFAULT NULL,
  plan_type ENUM('upfront', 'flexi', 'completion') NOT NULL,
  amount DECIMAL(10,2) NOT NULL,
  payment_type ENUM('upfront', 'percentage', 'completion') NOT NULL,
  payment_status ENUM('pending', 'processing', 'completed', 'failed', 'refunded') DEFAULT 'pending',
  payment_method VARCHAR(64) DEFAULT NULL COMMENT 'stripe, paypal, etc.',
  transaction_id VARCHAR(255) DEFAULT NULL,
  payment_date TIMESTAMP NULL DEFAULT NULL,
  metadata JSON DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (payment_id),
  FOREIGN KEY (user_id) REFERENCES user(user_id) ON DELETE CASCADE,
  FOREIGN KEY (post_id) REFERENCES post(post_id) ON DELETE SET NULL,
  INDEX idx_user_payment (user_id, payment_status),
  INDEX idx_post_payment (post_id),
  INDEX idx_transaction (transaction_id)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- 4. 구매 제안 테이블
CREATE TABLE IF NOT EXISTS offers (
  offer_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  post_id INT UNSIGNED NOT NULL,
  buyer_id INT UNSIGNED NOT NULL,
  seller_id INT UNSIGNED NOT NULL,
  offer_amount DECIMAL(15,2) NOT NULL,
  message TEXT DEFAULT NULL,
  offer_status ENUM('draft', 'pending', 'submitted', 'accepted', 'rejected', 'countered', 'withdrawn') DEFAULT 'pending',
  counter_amount DECIMAL(15,2) DEFAULT NULL,
  deposit_holder VARCHAR(50) DEFAULT 'seller_lawyer' COMMENT 'Where deposit is held: seller_lawyer or title_company',
  closing_date DATE NULL COMMENT 'Expected closing date',
  financing TEXT NULL COMMENT 'Financing details in JSON format',
  chattels TEXT NULL COMMENT 'Included chattels, fixtures, and improvements',
  repairs TEXT NULL COMMENT 'Requested repairs',
  buyer_signature VARCHAR(500) DEFAULT NULL COMMENT 'Path to buyer electronic signature',
  buyer_signed_at TIMESTAMP NULL DEFAULT NULL COMMENT 'When buyer signed the offer',
  seller_signature VARCHAR(500) DEFAULT NULL COMMENT 'Path to seller electronic signature',
  seller_signed_at TIMESTAMP NULL DEFAULT NULL COMMENT 'When seller signed the acceptance',
  expires_at TIMESTAMP NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (offer_id),
  FOREIGN KEY (post_id) REFERENCES post(post_id) ON DELETE CASCADE,
  FOREIGN KEY (buyer_id) REFERENCES user(user_id) ON DELETE CASCADE,
  FOREIGN KEY (seller_id) REFERENCES user(user_id) ON DELETE CASCADE,
  INDEX idx_post_offers (post_id, offer_status),
  INDEX idx_buyer_offers (buyer_id),
  INDEX idx_seller_offers (seller_id)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- 5. 매물 진행 상태 추적 테이블 (선택사항 - 분석용)
CREATE TABLE IF NOT EXISTS listing_progress (
  progress_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  post_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  current_step TINYINT UNSIGNED DEFAULT 1 COMMENT '1-5: 진행 단계',
  step1_data JSON DEFAULT NULL,
  step2_data JSON DEFAULT NULL,
  step3_data JSON DEFAULT NULL,
  step4_data JSON DEFAULT NULL,
  last_updated TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (progress_id),
  FOREIGN KEY (post_id) REFERENCES post(post_id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES user(user_id) ON DELETE CASCADE,
  UNIQUE KEY uq_post_progress (post_id)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- 6. 리스팅 애드온(추가 옵션) 테이블
CREATE TABLE IF NOT EXISTS listing_addons (
  addon_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  addon_code VARCHAR(64) NOT NULL COMMENT 'unique identifier',
  addon_name VARCHAR(128) NOT NULL,
  price DECIMAL(10,2) NOT NULL,
  description TEXT DEFAULT NULL,
  applicable_plans JSON DEFAULT NULL COMMENT 'which plans can use this addon',
  is_active TINYINT(1) DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (addon_id),
  UNIQUE KEY uq_addon_code (addon_code)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- 7. 포스트별 선택한 애드온 테이블
CREATE TABLE IF NOT EXISTS post_addons (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  post_id INT UNSIGNED NOT NULL,
  addon_id INT UNSIGNED NOT NULL,
  addon_code VARCHAR(64) NOT NULL,
  quantity INT UNSIGNED DEFAULT 1,
  price_at_purchase DECIMAL(10,2) NOT NULL,
  status ENUM('pending', 'completed', 'cancelled') DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  FOREIGN KEY (post_id) REFERENCES post(post_id) ON DELETE CASCADE,
  FOREIGN KEY (addon_id) REFERENCES listing_addons(addon_id) ON DELETE RESTRICT,
  UNIQUE KEY uq_post_addon (post_id, addon_code),
  INDEX idx_post_id (post_id),
  INDEX idx_addon_id (addon_id)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- 기본 애드온 데이터 삽입 (8개)
INSERT INTO listing_addons (addon_code, addon_name, price, description, applicable_plans) VALUES
('showing_5bundle', 'Showing Assist (5-Show Bundle)', 499.00, 
 'Certified local partner attends up to 5 buyer showings. Handles scheduling, access, and buyer feedback.', 
 '["flexi", "completion"]'),
('full_assist_60d', 'Full Assist (Unlimited 60 Days)', 899.00, 
 'Unlimited attended showings for 60 days. Includes weekly performance summary and feedback reports.', 
 '["flexi", "completion"]'),
('negotiation_only', 'Negotiation-Only Support', 299.00, 
 'Licensed professional reviews offers, drafts counteroffers, and manages e-signing & conditions.', 
 '["flexi", "completion"]'),
('professional_photo', 'Professional Photography + Floor Plan', 399.00, 
 '20–30 edited photos plus measured floor plan PDF. Proven to boost engagement 3×.', 
 '["flexi", "completion"]'),
('virtual_tour_3d', 'Virtual / 3D Tour (Matterport)', 299.00, 
 'Interactive online walkthrough integrated into the listing page.', 
 '["flexi", "completion"]'),
('drone_video', 'Drone Video Tour', 249.00, 
 'Short cinematic aerial video for listings and social media.', 
 '["flexi", "completion"]'),
('home_staging', 'Home Staging Photoset', 399.00, 
 'Light staging service with styled photography to increase buyer appeal.', 
 '["flexi", "completion"]'),
('lockbox_kit', 'Lockbox & Access Kit (30 Days)', 79.00,
 'Secure lockbox with access signage kit for easy buyer showings.',
 '["flexi", "completion"]')
ON DUPLICATE KEY UPDATE 
  addon_name = VALUES(addon_name),
  price = VALUES(price),
  description = VALUES(description),
  applicable_plans = VALUES(applicable_plans),
  is_active = VALUES(is_active);

-- Update existing users to completed status
UPDATE user SET registration_status = 'completed' WHERE email_verified = 1;

-- Add new address component columns (안전 버전 - MySQL 5.7 호환)
SET @dbname = DATABASE();
SET @tablename = "post";

-- house_number 컬럼 추가
SET @columnname = "house_number";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column house_number already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(20) DEFAULT NULL COMMENT 'House/building number' AFTER address;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- street_name 컬럼 추가
SET @columnname = "street_name";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column street_name already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(100) DEFAULT NULL COMMENT 'Street name' AFTER house_number;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- street_type 컬럼 추가
SET @columnname = "street_type";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column street_type already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(50) DEFAULT NULL COMMENT 'Street type (Street, Avenue, Road, etc.)' AFTER street_name;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- city 컬럼 추가
SET @columnname = "city";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column city already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(100) DEFAULT NULL COMMENT 'City name' AFTER street_type;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- state 컬럼 추가
SET @columnname = "state";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column state already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(10) DEFAULT NULL COMMENT 'State/Province abbreviation (e.g., CA, NY, AB)' AFTER city;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- postal_code 컬럼 추가
SET @columnname = "postal_code";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column postal_code already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(20) DEFAULT NULL COMMENT 'Postal/ZIP code' AFTER state;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- Add indexes for better search performance
ALTER TABLE post
ADD INDEX idx_city (city),
ADD INDEX idx_state (state),
ADD INDEX idx_postal_code (postal_code);

-- Update the address column comment
ALTER TABLE post
MODIFY COLUMN address VARCHAR(500) NOT NULL COMMENT 'Full formatted address';


-- Check if columns exist before adding them
SET @dbname = DATABASE();
SET @tablename = "offers";
SET @columnname1 = "buyer_full_name";
SET @columnname2 = "seller_full_name";

-- Add buyer_full_name column if it doesn't exist
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE (table_name = @tablename)
   AND (table_schema = @dbname)
   AND (column_name = @columnname1)) > 0,
  "SELECT 1",
  "ALTER TABLE offers ADD COLUMN buyer_full_name VARCHAR(255) COMMENT 'Buyer full name for contract' AFTER buyer_id"
));

PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- Add seller_full_name column if it doesn't exist
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE (table_name = @tablename)
   AND (table_schema = @dbname)
   AND (column_name = @columnname2)) > 0,
  "SELECT 1",
  "ALTER TABLE offers ADD COLUMN seller_full_name VARCHAR(255) COMMENT 'Seller full name for contract' AFTER seller_id"
));

PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- =====================================================
-- 완료
-- =====================================================


-- =====================================================
-- offers 테이블 추가 컬럼 (안전 버전 - MySQL 5.7 호환)
-- 동적 SQL을 사용하여 컬럼 존재 여부 확인 후 추가
-- =====================================================

SET @dbname = DATABASE();
SET @tablename = "offers";

-- buyer_full_name 컬럼 추가
SET @columnname = "buyer_full_name";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column buyer_full_name already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(255) COMMENT 'Buyer full name for contract' AFTER buyer_id;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- seller_full_name 컬럼 추가
SET @columnname = "seller_full_name";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column seller_full_name already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(255) COMMENT 'Seller full name for contract' AFTER seller_id;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- buyer_initials_text 컬럼 추가 (안전 버전)
SET @columnname = "buyer_initials_text";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column buyer_initials_text already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(10) COMMENT 'Buyer initials text for section 15';")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- buyer_signature_data 컬럼 추가 (안전 버전)
SET @columnname = "buyer_signature_data";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column buyer_signature_data already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " TEXT COMMENT 'Buyer signature data (base64)';")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- =====================================================
-- Add buyer_signature columns (안전 버전 - MySQL 5.7 호환)
SET @dbname = DATABASE();
SET @tablename = "offers";

-- buyer_signature 컬럼 추가
SET @columnname = "buyer_signature";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column buyer_signature already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(500) DEFAULT NULL COMMENT 'Path to buyer electronic signature' AFTER repairs;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- buyer_signed_at 컬럼 추가
SET @columnname = "buyer_signed_at";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column buyer_signed_at already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " TIMESTAMP NULL DEFAULT NULL COMMENT 'When buyer signed the offer' AFTER buyer_signature;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- seller_signature 컬럼 추가
SET @columnname = "seller_signature";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column seller_signature already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(500) DEFAULT NULL COMMENT 'Path to seller electronic signature';")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- seller_signed_at 컬럼 추가
SET @columnname = "seller_signed_at";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column seller_signed_at already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " TIMESTAMP NULL DEFAULT NULL COMMENT 'When seller signed the acceptance';")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- Add first_name, middle_name, last_name columns (안전 버전 - MySQL 5.7 호환)
-- 참고: user 테이블 CREATE TABLE 부분에 이미 정의되어 있을 수 있습니다.
SET @dbname = DATABASE();
SET @tablename = "user";

-- first_name 컬럼 추가
SET @columnname = "first_name";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column first_name already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(64) DEFAULT NULL COMMENT 'User first name' AFTER user_password;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- middle_name 컬럼 추가
SET @columnname = "middle_name";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column middle_name already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(64) DEFAULT NULL COMMENT 'User middle name (optional)' AFTER first_name;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- last_name 컬럼 추가
SET @columnname = "last_name";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column last_name already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(64) DEFAULT NULL COMMENT 'User last name' AFTER middle_name;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- Verify columns were added
SELECT 
    COLUMN_NAME, 
    DATA_TYPE, 
    IS_NULLABLE,
    COLUMN_DEFAULT,
    COLUMN_COMMENT
FROM INFORMATION_SCHEMA.COLUMNS 
WHERE TABLE_NAME = 'user' 
AND COLUMN_NAME IN ('first_name', 'middle_name', 'last_name')
ORDER BY ORDINAL_POSITION;

-- 1. 기존 offers 테이블에 추가 컬럼 생성
ALTER TABLE offers 
ADD COLUMN  property_municipal_address VARCHAR(255) COMMENT 'Municipal street address',
ADD COLUMN  property_municipality VARCHAR(100) COMMENT 'Municipality name',
ADD COLUMN  property_postal_code VARCHAR(10) COMMENT 'Postal code',
ADD COLUMN  property_legal_plan VARCHAR(50) COMMENT 'Legal Plan number',
ADD COLUMN  property_legal_block VARCHAR(50) COMMENT 'Legal Block number',
ADD COLUMN  property_legal_lot VARCHAR(50) COMMENT 'Legal Lot number',
ADD COLUMN  property_legal_other TEXT COMMENT 'Other legal description';

-- 2. 구매 가격 및 완료일 관련
ALTER TABLE offers
ADD COLUMN  purchase_price DECIMAL(15,2) COMMENT 'Purchase Price (same as offer_amount)',
ADD COLUMN  gst_included ENUM('yes','no') DEFAULT 'yes' COMMENT 'GST included in price',
ADD COLUMN  completion_date DATE COMMENT 'Completion Day',
ADD COLUMN  completion_time TIME DEFAULT '12:00:00' COMMENT 'Completion time (default noon)';

-- 3. 계약금 (Deposits) 관련
ALTER TABLE offers
ADD COLUMN  deposit_amount_1 DECIMAL(12,2) DEFAULT 0 COMMENT 'First deposit amount',
ADD COLUMN  deposit_method_1 VARCHAR(100) COMMENT 'First deposit payment method',
ADD COLUMN  deposit_date_1 DATE COMMENT 'First deposit due date',
ADD COLUMN  deposit_amount_2 DECIMAL(12,2) DEFAULT 0 COMMENT 'Second deposit amount',
ADD COLUMN  deposit_method_2 VARCHAR(100) COMMENT 'Second deposit payment method',
ADD COLUMN  deposit_date_2 DATE COMMENT 'Second deposit due date',
ADD COLUMN  trustee_name VARCHAR(255) COMMENT 'Deposit trustee name';

-- 4. 토지 소유권 (Land Title) 관련
ALTER TABLE offers
ADD COLUMN  title_encumbrances TEXT COMMENT 'Additional encumbrances buyer agrees to assume (JSON)',
ADD COLUMN  title_exceptions TEXT COMMENT 'Title exceptions';

-- 5. 판매자 진술 및 보증 (Representations and Warranties)
ALTER TABLE offers
ADD COLUMN  seller_non_resident ENUM('yes','no') DEFAULT 'no' COMMENT 'Seller is non-resident',
ADD COLUMN  material_latent_defects TEXT COMMENT 'Known material latent defects disclosed',
ADD COLUMN  building_compliance TEXT COMMENT 'Building compliance notes';

-- 6. Dower Rights
ALTER TABLE offers
ADD COLUMN  dower_rights_apply ENUM('yes','no') DEFAULT 'no' COMMENT 'Dower rights apply',
ADD COLUMN  dower_consent_date DATE COMMENT 'Dower consent form due date',
ADD COLUMN  dower_spouse_signature VARCHAR(500) COMMENT 'Non-owner spouse signature path';

-- 7. 조건부 조항 (Conditions)
ALTER TABLE offers
ADD COLUMN  condition_financing ENUM('yes','no') DEFAULT 'no' COMMENT 'Financing condition',
ADD COLUMN  condition_financing_percent DECIMAL(5,2) COMMENT 'Financing percentage',
ADD COLUMN  condition_financing_date DATETIME COMMENT 'Financing condition deadline',
ADD COLUMN  condition_financing_lender VARCHAR(255) COMMENT 'Mortgage lender/institution name',
ADD COLUMN  condition_inspection ENUM('yes','no') DEFAULT 'no' COMMENT 'Property inspection condition',
ADD COLUMN  condition_inspection_date DATETIME COMMENT 'Inspection condition deadline',
ADD COLUMN  condition_sale_buyer_property ENUM('yes','no') DEFAULT 'no' COMMENT 'Sale of buyer property condition',
ADD COLUMN  buyer_property_address VARCHAR(255) COMMENT 'Address of buyer property to be sold',
ADD COLUMN  condition_sale_date DATETIME COMMENT 'Sale condition deadline',
ADD COLUMN  condition_removal_date DATETIME COMMENT 'Condition removal date (optional)',
ADD COLUMN  condition_additional TEXT COMMENT 'Additional buyer conditions',
ADD COLUMN  condition_additional_date DATETIME COMMENT 'Additional condition deadline',
ADD COLUMN  condition_seller TEXT COMMENT 'Seller conditions',
ADD COLUMN  condition_seller_date DATETIME COMMENT 'Seller condition deadline';

-- 8. 포함/제외 물품 (Property Items)
ALTER TABLE offers
ADD COLUMN  unattached_goods TEXT COMMENT 'Unattached goods to be included',
ADD COLUMN  attached_goods_exceptions TEXT COMMENT 'Attached goods to be excluded';

-- 9. 첨부 문서 (Attachments)
ALTER TABLE offers
ADD COLUMN  attachment_financing ENUM('yes','no') DEFAULT 'no' COMMENT 'Financing Schedule attached',
ADD COLUMN  attachment_tenancy ENUM('yes','no') DEFAULT 'no' COMMENT 'Tenancy Schedule attached',
ADD COLUMN  attachment_manufactured_home ENUM('yes','no') DEFAULT 'no' COMMENT 'Manufactured Home Schedule attached',
ADD COLUMN  attachment_sale_buyer_property ENUM('yes','no') DEFAULT 'no' COMMENT 'Sale of Buyer Property Schedule attached',
ADD COLUMN  attachment_addendum ENUM('yes','no') DEFAULT 'no' COMMENT 'Addendum attached',
ADD COLUMN  attachment_other VARCHAR(255) COMMENT 'Other attachments';

-- 10. 추가 조건 (Additional Terms)
ALTER TABLE offers
ADD COLUMN  additional_terms TEXT COMMENT 'Other additional contract terms';

-- 11. 마감 프로세스 (Closing Process)
ALTER TABLE offers
ADD COLUMN  rpr_required ENUM('yes','no') DEFAULT 'yes' COMMENT 'Real Property Report required',
ADD COLUMN  rpr_provided ENUM('yes','no') DEFAULT 'no' COMMENT 'RPR has been provided',
ADD COLUMN  possession_terms TEXT COMMENT 'Special possession terms';

-- 12. 보험 (Insurance)
ALTER TABLE offers
ADD COLUMN  insurance_notes TEXT COMMENT 'Insurance related notes';

-- 13. 통지 및 권한 (Notice and Authorization)
ALTER TABLE offers
ADD COLUMN  buyer_authorized_representative VARCHAR(255) COMMENT 'Buyer authorized representative',
ADD COLUMN  buyer_representative_contact TEXT COMMENT 'Buyer representative contact info (JSON)',
ADD COLUMN  seller_authorized_representative VARCHAR(255) COMMENT 'Seller authorized representative',
ADD COLUMN  seller_representative_contact TEXT COMMENT 'Seller representative contact info (JSON)';

-- 14. 구매자/판매자 상세 정보 (Conveyancing Information)
ALTER TABLE offers
ADD COLUMN  buyer_phone VARCHAR(20) COMMENT 'Buyer phone number',
ADD COLUMN  buyer_email VARCHAR(255) COMMENT 'Buyer email',
ADD COLUMN  buyer_address TEXT COMMENT 'Buyer current address',
ADD COLUMN  buyer_lawyer_name VARCHAR(255) COMMENT 'Buyer lawyer name',
ADD COLUMN  buyer_lawyer_firm VARCHAR(255) COMMENT 'Buyer lawyer firm',
ADD COLUMN  buyer_lawyer_phone VARCHAR(20) COMMENT 'Buyer lawyer phone',
ADD COLUMN  buyer_lawyer_email VARCHAR(255) COMMENT 'Buyer lawyer email',
ADD COLUMN  buyer_lawyer_address TEXT COMMENT 'Buyer lawyer address',
ADD COLUMN  seller_phone VARCHAR(20) COMMENT 'Seller phone number',
ADD COLUMN  seller_email VARCHAR(255) COMMENT 'Seller email',
ADD COLUMN  seller_address TEXT COMMENT 'Seller current address',
ADD COLUMN  seller_lawyer_name VARCHAR(255) COMMENT 'Seller lawyer name',
ADD COLUMN  seller_lawyer_firm VARCHAR(255) COMMENT 'Seller lawyer firm',
ADD COLUMN  seller_lawyer_phone VARCHAR(20) COMMENT 'Seller lawyer phone',
ADD COLUMN  seller_lawyer_email VARCHAR(255) COMMENT 'Seller lawyer email',
ADD COLUMN  seller_lawyer_address TEXT COMMENT 'Seller lawyer address';

-- 15. 오퍼 유효기간 및 서명 (안전 버전 - MySQL 5.7 호환)
SET @dbname = DATABASE();
SET @tablename = "offers";

-- offer_open_until 컬럼 추가
SET @columnname = "offer_open_until";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column offer_open_until already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " DATETIME COMMENT 'Offer open for acceptance until';")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- buyer_signed_location 컬럼 추가
SET @columnname = "buyer_signed_location";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column buyer_signed_location already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(100) COMMENT 'Location where buyer signed';")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- seller_signed_location 컬럼 추가
SET @columnname = "seller_signed_location";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column seller_signed_location already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(100) COMMENT 'Location where seller signed';")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- witness_name_buyer 컬럼 추가
SET @columnname = "witness_name_buyer";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column witness_name_buyer already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(255) COMMENT 'Buyer witness name';")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- witness_signature_buyer 컬럼 추가
SET @columnname = "witness_signature_buyer";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column witness_signature_buyer already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(500) COMMENT 'Buyer witness signature path';")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- witness_name_seller 컬럼 추가
SET @columnname = "witness_name_seller";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column witness_name_seller already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(255) COMMENT 'Seller witness name';")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- witness_signature_seller 컬럼 추가
SET @columnname = "witness_signature_seller";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column witness_signature_seller already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(500) COMMENT 'Seller witness signature path';")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- 16. 계약 확인 (Contract Confirmation) (안전 버전)
-- buyer_initials 컬럼 추가
SET @columnname = "buyer_initials";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column buyer_initials already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(500) COMMENT 'Buyer initials on section 15';")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- seller_initials 컬럼 추가
SET @columnname = "seller_initials";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column seller_initials already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(500) COMMENT 'Seller initials on section 15';")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- entire_agreement_confirmed 컬럼 추가
SET @columnname = "entire_agreement_confirmed";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column entire_agreement_confirmed already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " ENUM('yes','no') DEFAULT 'no' COMMENT 'Entire agreement confirmed';")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- 17. 진행 상태 추적 (안전 버전)
-- form_step_completed 컬럼 추가
SET @columnname = "form_step_completed";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column form_step_completed already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " INT DEFAULT 0 COMMENT 'Last completed step (1-7)';")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- form_data_json 컬럼 추가
SET @columnname = "form_data_json";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column form_data_json already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " LONGTEXT COMMENT 'Complete form data in JSON format for backup';")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- 인덱스 추가
-- 참고: 컬럼이 존재하는 경우에만 인덱스가 생성됩니다. 에러 발생 시 무시하세요.
CREATE INDEX idx_completion_date ON offers(completion_date);
CREATE INDEX idx_offer_open_until ON offers(offer_open_until);
CREATE INDEX idx_form_step ON offers(form_step_completed);

CREATE TABLE IF NOT EXISTS `legal_papers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `post_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `file_path` VARCHAR(500) NOT NULL,
  `original_filename` VARCHAR(255) NOT NULL,
  `file_size` INT UNSIGNED NOT NULL,
  `upload_date` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `status` ENUM('uploaded', 'verified', 'rejected') DEFAULT 'uploaded',
  `notes` TEXT,
  `verified_by` INT UNSIGNED NULL,
  `verified_at` DATETIME NULL,
  INDEX `idx_post_id` (`post_id`),
  INDEX `idx_user_id` (`user_id`),
  INDEX `idx_status` (`status`),
  CONSTRAINT `fk_legal_papers_post` FOREIGN KEY (`post_id`) REFERENCES `post`(`post_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_legal_papers_user` FOREIGN KEY (`user_id`) REFERENCES `user`(`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 모든 마이그레이션 스크립트 통합 (2025)
-- sql.sql을 실행하면 모든 마이그레이션이 한 번에 적용됩니다.
-- 
-- 주의: MySQL 5.7 호환을 위해 IF NOT EXISTS를 사용하지 않습니다.
-- 컬럼이 이미 존재하면 "Duplicate column name" 에러가 발생하지만 무시하세요.
-- =====================================================

-- 1. marital_status 및 unit_number 컬럼 추가
-- 참고: 중복 실행 시 "Duplicate column name" 에러 발생 가능, 무시하세요.
ALTER TABLE `post` 
ADD COLUMN `marital_status` ENUM('single', 'married', 'divorced') DEFAULT 'single' 
COMMENT 'Marital status for legal compliance (Dower Act)';

ALTER TABLE `post` 
ADD COLUMN `unit_number` VARCHAR(20) DEFAULT NULL 
COMMENT 'Unit number for apartments/condos' AFTER `address`;

-- 2. Legal info 컬럼 추가 (expected_closing_date, trust_holder_info 등)
-- 안전 버전: 컬럼 존재 여부 확인 후 추가
SET @dbname = DATABASE();
SET @tablename = "post";

-- expected_closing_date 컬럼 추가
SET @columnname = "expected_closing_date";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column expected_closing_date already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " DATE NULL COMMENT '예상 클로징일/인도일' AFTER updated_at;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- trust_holder_info 컬럼 추가
SET @columnname = "trust_holder_info";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column trust_holder_info already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(500) NULL COMMENT 'Trust Holder(로펌) 또는 변호사 정보 (수동 입력 시)' AFTER expected_closing_date;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- seller_is_builder 컬럼 추가
SET @columnname = "seller_is_builder";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column seller_is_builder already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " TINYINT(1) UNSIGNED DEFAULT 0 COMMENT 'Is seller a registered builder? (1 = yes, 0 = no)' AFTER expected_closing_date;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- lawyer_id 컬럼 추가
SET @columnname = "lawyer_id";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column lawyer_id already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " INT UNSIGNED NULL COMMENT '선택된 변호사 ID (lawyer 테이블 참조)' AFTER trust_holder_info;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- tenancy_info 컬럼 추가
SET @columnname = "tenancy_info";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column tenancy_info already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " TEXT NULL COMMENT '세입자 정보 (임대 중인 경우)' AFTER lawyer_id;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- include_items 컬럼 추가
SET @columnname = "include_items";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column include_items already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " TEXT NULL COMMENT '포함 물품 (냉장고, 세탁기 등)' AFTER tenancy_info;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- exclude_items 컬럼 추가
SET @columnname = "exclude_items";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column exclude_items already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " TEXT NULL COMMENT '제외 물품' AFTER include_items;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- has_spouse 컬럼 추가
SET @columnname = "has_spouse";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column has_spouse already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " TINYINT(1) DEFAULT 1 COMMENT '배우자 여부 (0: 없음, 1: 있음)' AFTER exclude_items;")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- 3. 추가 리스팅 필드들
-- 참고: 중복 실행 시 "Duplicate column name" 에러 발생 가능, 무시하세요.
ALTER TABLE `post` 
ADD COLUMN `has_rpr` TINYINT(1) DEFAULT 0 AFTER `marital_status`,
ADD COLUMN `has_city_compliance` TINYINT(1) DEFAULT 0 AFTER `has_rpr`,
ADD COLUMN `has_land_title` TINYINT(1) DEFAULT 0 AFTER `has_city_compliance`,
ADD COLUMN `has_legal_description` TINYINT(1) DEFAULT 0 AFTER `has_land_title`,
ADD COLUMN `monthly_taxes` DECIMAL(10,2) DEFAULT 0 AFTER `has_legal_description`,
ADD COLUMN `monthly_hoa` DECIMAL(10,2) DEFAULT 0 AFTER `monthly_taxes`,
ADD COLUMN `monthly_utilities` DECIMAL(10,2) DEFAULT 0 AFTER `monthly_hoa`,
ADD COLUMN `monthly_insurance` DECIMAL(10,2) DEFAULT 0 AFTER `monthly_utilities`;

-- 4. Legal Description 필드 추가 (Plan/Block/Lot) - Step 5에서 사용
-- 참고: 중복 실행 시 "Duplicate column name" 에러 발생 가능, 무시하세요.
ALTER TABLE `post` 
ADD COLUMN `property_legal_plan` VARCHAR(50) DEFAULT NULL COMMENT 'Legal Plan number' AFTER `monthly_insurance`,
ADD COLUMN `property_legal_block` VARCHAR(50) DEFAULT NULL COMMENT 'Legal Block number' AFTER `property_legal_plan`,
ADD COLUMN `property_legal_lot` VARCHAR(50) DEFAULT NULL COMMENT 'Legal Lot number' AFTER `property_legal_block`;

-- 4-0. Legal Description "I will provide later" checkbox 컬럼 추가
-- 참고: 중복 실행 시 "Duplicate column name" 에러 발생 가능, 무시하세요.
SET @dbname = DATABASE();
SET @tablename = "post";
SET @columnname = "legal_description_later";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column legal_description_later already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " TINYINT(1) DEFAULT 0 COMMENT 'Legal description will be provided later (0: no, 1: yes)' AFTER property_legal_lot;")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 4-1. Manufactured/Mobile Home Data 컬럼 추가
-- 참고: 중복 실행 시 "Duplicate column name" 에러 발생 가능, 무시하세요.
SET @dbname = DATABASE();
SET @tablename = "post";
SET @columnname = "manufactured_home_data";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column manufactured_home_data already exists.' AS result;",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " JSON DEFAULT NULL COMMENT 'Manufactured/Mobile home specific data (make, model, serial, ownership type, etc.)' AFTER property_type;")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 5. 인덱스 추가
-- 참고: 인덱스가 이미 존재하면 에러 발생 가능, 무시하세요.
CREATE INDEX `idx_marital_status` ON `post` (`marital_status`);
CREATE INDEX `idx_has_rpr` ON `post` (`has_rpr`);

-- 6. Title Insurance 테이블 생성 (legal_papers가 없을 경우 대비)
CREATE TABLE IF NOT EXISTS `title_insurance` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `post_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `file_path` VARCHAR(500) NOT NULL,
  `original_filename` VARCHAR(255) NOT NULL,
  `file_size` INT UNSIGNED NOT NULL,
  `upload_date` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `status` ENUM('uploaded', 'verified', 'rejected') DEFAULT 'uploaded',
  `notes` TEXT,
  `verified_by` INT UNSIGNED NULL,
  `verified_at` DATETIME NULL,
  INDEX `idx_post_id` (`post_id`),
  INDEX `idx_user_id` (`user_id`),
  INDEX `idx_status` (`status`),
  CONSTRAINT `fk_title_insurance_post` FOREIGN KEY (`post_id`) REFERENCES `post`(`post_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_title_insurance_user` FOREIGN KEY (`user_id`) REFERENCES `user`(`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. legal_papers 테이블에 document_type 컬럼 추가 (MySQL 5.7 호환)
-- 참고: 컬럼이 이미 존재하면 "Duplicate column name" 에러 발생 가능, 무시하세요.
SET @dbname = DATABASE();
SET @tablename = "legal_papers";
SET @columnname = "document_type";

SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column document_type already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " ENUM('rpr_title_insurance', 'condo_package', 'material_defect_disclosure', 'dower_consent', 'city_compliance', 'land_title', 'legal_description') DEFAULT 'rpr_title_insurance' NOT NULL AFTER `user_id`;")
));

PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- 8. document_type 인덱스 추가 (컬럼이 존재하는 경우에만)
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  CONCAT("CREATE INDEX `idx_document_type` ON `", @tablename, "` (`", @columnname, "`);"),
  "SELECT 'Column document_type does not exist, skipping index creation.'"
));

PREPARE createIndexIfExists FROM @preparedStatement;
EXECUTE createIndexIfExists;
DEALLOCATE PREPARE createIndexIfExists;

-- 9. title_insurance 테이블을 legal_papers로 마이그레이션 (옵션)
-- 주의: 실제 운영 환경에서는 데이터 백업 후 수동으로 실행해야 합니다.
-- RENAME TABLE `title_insurance` TO `legal_papers_backup`; (백업용)

-- =====================================================
-- 마이그레이션 완료
-- =====================================================

-- =====================================================
-- Sale of Buyer's Property feature columns verification
-- =====================================================
-- Note: buyer_property_address and condition_removal_date are already 
-- included in the offers table (lines 846 and 848 above).
-- These columns are part of the condition_sale_buyer_property feature.

-- Verify the columns exist
SHOW COLUMNS FROM offers LIKE 'buyer_property%';
SHOW COLUMNS FROM offers LIKE 'condition_removal%';

-- Additional verification query (optional)
SELECT 
    COLUMN_NAME, 
    DATA_TYPE, 
    IS_NULLABLE,
    COLUMN_COMMENT
FROM INFORMATION_SCHEMA.COLUMNS 
WHERE TABLE_NAME = 'offers' 
AND COLUMN_NAME IN ('buyer_property_address', 'condition_removal_date', 'condition_sale_buyer_property', 'condition_sale_date')
ORDER BY ORDINAL_POSITION;

-- =====================================================
-- Lawyer (변호사) Table
-- =====================================================
DROP TABLE IF EXISTS lawyer;

CREATE TABLE lawyer (
  lawyer_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(128) NOT NULL COMMENT '변호사 이름',
  email VARCHAR(128) NOT NULL COMMENT '로그인용 이메일',
  password_hash VARCHAR(255) NOT NULL COMMENT '비밀번호',
  law_firm_name VARCHAR(128) DEFAULT NULL COMMENT '로펌 이름',
  province VARCHAR(64) DEFAULT NULL COMMENT '주 (AB, BC 등)',
  license_number VARCHAR(64) DEFAULT NULL COMMENT '법률면허번호',
  trust_account_name VARCHAR(128) DEFAULT NULL COMMENT '신탁계좌명',
  trust_bank_name VARCHAR(128) DEFAULT NULL COMMENT '신탁은행명',
  trust_account_number VARCHAR(64) DEFAULT NULL COMMENT '신탁계좌번호 (Optional)',
  syngrafii_api_key VARCHAR(255) DEFAULT NULL COMMENT 'Syngrafii API Key',
  status ENUM('approved', 'active', 'suspended') DEFAULT 'approved' COMMENT '상태',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP COMMENT '생성일',
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '수정일',
  PRIMARY KEY (lawyer_id),
  UNIQUE KEY uq_lawyer_email (email),
  INDEX idx_status (status),
  INDEX idx_province (province)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- Offers에 변호사 할당 컬럼 추가 (lawyer_id - seller's lawyer)
-- =====================================================
SET @dbname = DATABASE();
SET @tablename = "offers";
SET @columnname = "lawyer_id";

SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column lawyer_id already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " INT UNSIGNED DEFAULT NULL COMMENT '담당 변호사 ID' AFTER seller_id;")
));

PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- 변호사 ID 외래키 추가 (컬럼이 존재하는 경우에만)
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  CONCAT("ALTER TABLE ", @tablename, " ADD CONSTRAINT fk_offers_lawyer FOREIGN KEY (lawyer_id) REFERENCES lawyer(lawyer_id) ON DELETE SET NULL;"),
  "SELECT 'Column lawyer_id does not exist, skipping foreign key creation.'"
));

PREPARE addForeignKeyIfExists FROM @preparedStatement;
EXECUTE addForeignKeyIfExists;
DEALLOCATE PREPARE addForeignKeyIfExists;

-- Add foreign key for post.lawyer_id -> lawyer.lawyer_id
SET @tablename = "post";
SET @columnname = "lawyer_id";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  CONCAT("ALTER TABLE ", @tablename, " ADD CONSTRAINT fk_post_lawyer FOREIGN KEY (lawyer_id) REFERENCES lawyer(lawyer_id) ON DELETE SET NULL;"),
  "SELECT 'Column lawyer_id does not exist, skipping foreign key creation.'"
));

PREPARE addPostLawyerForeignKey FROM @preparedStatement;
EXECUTE addPostLawyerForeignKey;
DEALLOCATE PREPARE addPostLawyerForeignKey;

-- Add buyer_lawyer_id column to offers table
SET @tablename = "offers";
SET @columnname = "buyer_lawyer_id";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column buyer_lawyer_id already exists in offers table.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN buyer_lawyer_id INT UNSIGNED NULL COMMENT 'Buyer selected lawyer ID (lawyer 테이블 참조)' AFTER lawyer_id;")
));

PREPARE addBuyerLawyerColumn FROM @preparedStatement;
EXECUTE addBuyerLawyerColumn;
DEALLOCATE PREPARE addBuyerLawyerColumn;

-- Add foreign key for offers.buyer_lawyer_id -> lawyer.lawyer_id
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
   WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = @tablename
   AND CONSTRAINT_NAME = 'fk_offers_buyer_lawyer') > 0,
  "SELECT 'Foreign key fk_offers_buyer_lawyer already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD CONSTRAINT fk_offers_buyer_lawyer FOREIGN KEY (buyer_lawyer_id) REFERENCES lawyer(lawyer_id) ON DELETE SET NULL;")
));

PREPARE addBuyerLawyerForeignKey FROM @preparedStatement;
EXECUTE addBuyerLawyerForeignKey;
DEALLOCATE PREPARE addBuyerLawyerForeignKey;


ALTER TABLE post ADD COLUMN seller_is_builder TINYINT(1) UNSIGNED DEFAULT 0 
COMMENT 'Is seller a registered builder? (1 = yes, 0 = no)' 
AFTER expected_closing_date;

-- Add ownership_type, owners_relationship, and joint_owners_data columns if they don't exist
SET @dbname = DATABASE();
SET @tablename = "post";
SET @columnname = "ownership_type";
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (table_name = @tablename)
      AND (table_schema = @dbname)
      AND (column_name = @columnname)
  ) > 0,
  "SELECT 1",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(20) NULL COMMENT 'Property ownership type: sole or joint' AFTER marital_status")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

SET @columnname = "owners_relationship";
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (table_name = @tablename)
      AND (table_schema = @dbname)
      AND (column_name = @columnname)
  ) > 0,
  "SELECT 1",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(20) NULL COMMENT 'Relationship between joint owners: spouses or other' AFTER ownership_type")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

SET @columnname = "joint_owners_data";
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      (table_name = @tablename)
      AND (table_schema = @dbname)
      AND (column_name = @columnname)
  ) > 0,
  "SELECT 1",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " TEXT NULL COMMENT 'JSON data for joint owners information' AFTER owners_relationship")
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- =====================================================
-- Additional SQL Migrations - Consolidated from individual SQL files
-- =====================================================

-- =====================================================
-- 1. Additional Tables
-- =====================================================

-- Create dower_sessions table for tracking Dower Consent video signing sessions
CREATE TABLE IF NOT EXISTS dower_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    post_id INT NOT NULL,
    listing_id INT DEFAULT NULL COMMENT 'Alternative reference if separate listings table exists',
    spouse_email VARCHAR(255) NOT NULL COMMENT 'Spouse email for session',
    spouse_name VARCHAR(255) NOT NULL COMMENT 'Full name of spouse',
    spouse_phone VARCHAR(20) DEFAULT NULL,
    lawyer_id INT NOT NULL COMMENT 'Reference to lawyer managing the session',
    seller_lawyer_id INT DEFAULT NULL COMMENT 'Seller side lawyer if different',
    syngrafii_vsid VARCHAR(100) DEFAULT NULL COMMENT 'Syngrafii VideoSign Session ID',
    syngrafii_idv_id VARCHAR(100) DEFAULT NULL COMMENT 'Syngrafii ID Verification ID',
    session_status ENUM('created', 'idv_sent', 'idv_completed', 'scheduled', 'in_progress', 'completed', 'failed', 'cancelled') DEFAULT 'created',
    idv_status ENUM('pending', 'sent', 'verified', 'failed') DEFAULT 'pending' COMMENT 'ID Verification status',
    videosign_status ENUM('pending', 'scheduled', 'in_progress', 'signed', 'failed') DEFAULT 'pending' COMMENT 'Video signing status',
    scheduled_time DATETIME DEFAULT NULL COMMENT 'Scheduled date/time for video signing',
    timezone VARCHAR(50) DEFAULT 'America/Edmonton',
    preferred_availability JSON DEFAULT NULL COMMENT 'Array of preferred time slots',
    completed_at DATETIME DEFAULT NULL,
    idv_verified_at DATETIME DEFAULT NULL,
    videosign_completed_at DATETIME DEFAULT NULL,
    dower_v0_doc_id INT DEFAULT NULL COMMENT 'Reference to draft document',
    dower_vfinal_doc_id INT DEFAULT NULL COMMENT 'Reference to signed final document',
    audit_url VARCHAR(500) DEFAULT NULL COMMENT 'URL to Syngrafii audit trail JSON',
    audit_pdf_url VARCHAR(500) DEFAULT NULL COMMENT 'URL to audit trail PDF',
    idv_link_sent_at DATETIME DEFAULT NULL,
    schedule_link_sent_at DATETIME DEFAULT NULL,
    reminder_24h_sent_at DATETIME DEFAULT NULL,
    reminder_2h_sent_at DATETIME DEFAULT NULL,
    notes TEXT DEFAULT NULL COMMENT 'Lawyer notes or special instructions',
    failure_reason TEXT DEFAULT NULL COMMENT 'Reason if failed',
    metadata JSON DEFAULT NULL COMMENT 'Additional metadata for flexibility',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (post_id) REFERENCES post(post_id) ON DELETE CASCADE,
    FOREIGN KEY (lawyer_id) REFERENCES lawyer(lawyer_id) ON DELETE RESTRICT,
    INDEX idx_post_id (post_id),
    INDEX idx_session_status (session_status),
    INDEX idx_syngrafii_vsid (syngrafii_vsid),
    INDEX idx_scheduled_time (scheduled_time),
    INDEX idx_spouse_email (spouse_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Tracks Dower Consent video signing sessions with Syngrafii integration';

-- Create listing_seller_info table for builder/developer information
CREATE TABLE IF NOT EXISTS listing_seller_info (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  post_id INT UNSIGNED NOT NULL COMMENT 'Reference to post table',
  builder_legal_name VARCHAR(255) NOT NULL COMMENT 'Builder / Developer Legal Name',
  gst_business_number VARCHAR(64) DEFAULT NULL COMMENT 'GST / Business Number',
  authorized_officer_name VARCHAR(255) DEFAULT NULL COMMENT 'Authorized Officer Name',
  officer_title VARCHAR(128) DEFAULT NULL COMMENT 'Officer Title',
  company_address TEXT DEFAULT NULL COMMENT 'Company Address',
  contact_email VARCHAR(255) DEFAULT NULL COMMENT 'Contact Email',
  contact_phone VARCHAR(32) DEFAULT NULL COMMENT 'Contact Phone',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_post_id (post_id),
  FOREIGN KEY (post_id) REFERENCES post(post_id) ON DELETE CASCADE,
  INDEX idx_post_id (post_id)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 2. Post Table Additional Columns
-- =====================================================

SET @dbname = DATABASE();
SET @tablename = "post";

-- Add title_encumbrances column
SET @columnname = "title_encumbrances";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column title_encumbrances already exists.' AS result;",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " TEXT DEFAULT NULL COMMENT 'Additional encumbrances or restrictions that buyer agrees to assume';")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add spouse contact information columns
SET @columnname = "spouse_email";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column spouse_email already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN spouse_email VARCHAR(255) DEFAULT NULL, ADD COLUMN spouse_phone VARCHAR(50) DEFAULT NULL, ADD COLUMN spouse_timezone VARCHAR(100) DEFAULT 'America/Edmonton', ADD COLUMN spouse_availability VARCHAR(50) DEFAULT 'flexible';")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add spouse name columns
SET @columnname = "spouse_last_name";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column spouse_last_name already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN spouse_last_name VARCHAR(100) NULL COMMENT 'Spouse last name (family name)' AFTER marital_status, ADD COLUMN spouse_first_name VARCHAR(100) NULL COMMENT 'Spouse first name' AFTER spouse_last_name, ADD COLUMN spouse_middle_name VARCHAR(100) NULL COMMENT 'Spouse middle name (optional)' AFTER spouse_first_name;")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add RPR / Title Insurance Selection columns
SET @columnname = "rpr_selection";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column rpr_selection already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN rpr_selection ENUM('rpr', 'title_insurance', 'later') DEFAULT NULL COMMENT 'RPR or Title Insurance selection' AFTER has_rpr, ADD COLUMN title_insurance_cost_bearer ENUM('seller', 'buyer', '50:50') DEFAULT 'seller' COMMENT 'Who pays for title insurance' AFTER rpr_selection, ADD COLUMN rpr_submission_date DATE NULL COMMENT 'Expected RPR submission date' AFTER title_insurance_cost_bearer;")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add land_title_status column
SET @columnname = "land_title_status";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column land_title_status already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN land_title_status ENUM('has', 'later', 'none') DEFAULT NULL COMMENT 'Land title document status' AFTER has_land_title;")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add manual_lawyer_info column
SET @columnname = "manual_lawyer_info";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column manual_lawyer_info already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN manual_lawyer_info TEXT DEFAULT NULL COMMENT 'Manually entered lawyer information' AFTER lawyer_id;")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add tenancy_info column (if not exists)
SET @columnname = "tenancy_info";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column tenancy_info already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN tenancy_info TEXT DEFAULT NULL COMMENT 'Tenancy information including lease details, rent, deposit (JSON)' AFTER manual_lawyer_info;")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add material_latent_defects column (if not exists)
SET @columnname = "material_latent_defects";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column material_latent_defects already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN material_latent_defects TEXT DEFAULT NULL COMMENT 'Material latent defects disclosure (JSON)' AFTER tenancy_info;")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add unattached_goods and attached_goods_exceptions columns
SET @columnname = "unattached_goods";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column unattached_goods already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN unattached_goods TEXT DEFAULT NULL COMMENT 'Included unattached goods (JSON array format)' AFTER exclude_items, ADD COLUMN attached_goods_exceptions TEXT DEFAULT NULL COMMENT 'Excluded attached goods (JSON array format)' AFTER unattached_goods;")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add energy_equipment column
SET @columnname = "energy_equipment";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column energy_equipment already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN energy_equipment TEXT DEFAULT NULL COMMENT 'Energy equipment details (JSON array)' AFTER attached_goods_exceptions;")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add Dower-related columns
SET @columnname = "title_type";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column title_type already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN title_type ENUM('sole', 'joint') DEFAULT 'sole' COMMENT 'Ownership type: sole owner or joint ownership', ADD COLUMN spouse_json JSON DEFAULT NULL COMMENT 'Complete spouse contact info: {name, email, phone, tz, availability[]}', ADD COLUMN dower_required BOOLEAN DEFAULT FALSE COMMENT 'Whether Dower Consent is required', ADD COLUMN dower_status ENUM('pending', 'scheduled', 'completed', 'waived', 'failed') DEFAULT 'pending' COMMENT 'Status of Dower Consent process', ADD COLUMN dower_scheduled_at DATETIME DEFAULT NULL COMMENT 'Scheduled date/time for Dower Consent video signing', ADD COLUMN dower_completed_at DATETIME DEFAULT NULL COMMENT 'Completion date/time of Dower Consent signing', ADD COLUMN dower_document_v0_id INT DEFAULT NULL COMMENT 'Reference to draft Dower Consent document (v0)', ADD COLUMN dower_document_vfinal_id INT DEFAULT NULL COMMENT 'Reference to final signed Dower Consent document (vFinal)', ADD COLUMN dower_audit_url VARCHAR(500) DEFAULT NULL COMMENT 'URL to Syngrafii audit trail', ADD COLUMN dower_syngrafii_vsid VARCHAR(100) DEFAULT NULL COMMENT 'Syngrafii VideoSign session ID', ADD COLUMN dower_notes TEXT DEFAULT NULL COMMENT 'Notes from lawyer regarding Dower Consent';")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add indexes for Dower
CREATE INDEX IF NOT EXISTS idx_post_dower_status ON post(dower_required, dower_status);
CREATE INDEX IF NOT EXISTS idx_post_title_type ON post(title_type);

-- Add seller conditions columns
SET @columnname = "seller_conditions_text";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column seller_conditions_text already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN seller_conditions_text TEXT DEFAULT NULL COMMENT 'Seller-specified conditions for offers', ADD COLUMN seller_conditions_deadline DATETIME DEFAULT NULL COMMENT 'Deadline for seller conditions';")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- =====================================================
-- 3. Offers Table Additional Columns
-- =====================================================

SET @tablename = "offers";

-- Add version column for counter offer versioning
SET @columnname = "version";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column version already exists'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN version INT DEFAULT 1 COMMENT 'Offer version number (1 = original, 2+ = counter offers)';")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add index for version
SET @idx_exists = 0;
SELECT COUNT(*) INTO @idx_exists
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = @dbname
AND TABLE_NAME = @tablename
AND INDEX_NAME = 'idx_offers_version';

SET @sql = IF(@idx_exists = 0,
    'CREATE INDEX idx_offers_version ON offers(post_id, buyer_id, version)',
    'SELECT ''Index idx_offers_version already exists''');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add Financing Schedule columns
SET @columnname = "financing_schedule_type";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column financing_schedule_type already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN financing_schedule_type VARCHAR(50) DEFAULT NULL COMMENT 'Financing type: seller_financing, mortgage_assumption, other_value', ADD COLUMN financing_schedule_amount DECIMAL(15,2) DEFAULT NULL COMMENT 'Financing amount', ADD COLUMN financing_schedule_interest_rate DECIMAL(5,2) DEFAULT NULL COMMENT 'Interest rate percentage', ADD COLUMN financing_schedule_term INT DEFAULT NULL COMMENT 'Term in months', ADD COLUMN financing_schedule_monthly_payment DECIMAL(15,2) DEFAULT NULL COMMENT 'Monthly payment amount', ADD COLUMN financing_schedule_lender VARCHAR(255) DEFAULT NULL COMMENT 'Lender/Institution name', ADD COLUMN financing_schedule_notes TEXT DEFAULT NULL COMMENT 'Additional terms/notes';")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- =====================================================
-- 4. Legal Papers Table Modifications
-- =====================================================

SET @tablename = "legal_papers";
SET @columnname = "document_type";

-- Modify document_type to VARCHAR if it's ENUM (for flexibility)
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  CONCAT("ALTER TABLE ", @tablename, " MODIFY COLUMN document_type VARCHAR(100) DEFAULT NULL COMMENT 'Type of legal document or attachment';"),
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN document_type VARCHAR(100) DEFAULT NULL COMMENT 'Type of legal document or attachment';")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- =====================================================
-- 5. Documents Table (if exists) - Add version tracking
-- =====================================================

-- Check if documents table exists and add version tracking columns
SET @table_exists = 0;
SELECT COUNT(*) INTO @table_exists
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = @dbname
AND TABLE_NAME = 'documents';

SET @preparedStatement = (SELECT IF(
  @table_exists > 0,
  CONCAT("ALTER TABLE documents ADD COLUMN IF NOT EXISTS version_label VARCHAR(20) DEFAULT NULL COMMENT 'Document version: v0, vFinal, etc.', ADD COLUMN IF NOT EXISTS file_hash VARCHAR(64) DEFAULT NULL COMMENT 'SHA-256 hash of file for integrity verification', ADD COLUMN IF NOT EXISTS syngrafii_doc_id VARCHAR(100) DEFAULT NULL COMMENT 'Syngrafii document ID if applicable', ADD COLUMN IF NOT EXISTS is_signed BOOLEAN DEFAULT FALSE COMMENT 'Whether document has been signed', ADD COLUMN IF NOT EXISTS signed_at DATETIME DEFAULT NULL COMMENT 'Timestamp when document was signed', ADD COLUMN IF NOT EXISTS signed_by VARCHAR(255) DEFAULT NULL COMMENT 'Name/email of signer';"),
  "SELECT 'Table documents does not exist, skipping modifications.'"
));

PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add indexes for documents table (if exists)
SET @preparedStatement = (SELECT IF(
  @table_exists > 0,
  "CREATE INDEX IF NOT EXISTS idx_documents_type_version ON documents(document_type, version_label); CREATE INDEX IF NOT EXISTS idx_documents_syngrafii ON documents(syngrafii_doc_id);",
  "SELECT 'Table documents does not exist, skipping index creation.'"
));

PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- =====================================================
-- Migration Complete
-- =====================================================

SELECT 'All additional migrations completed successfully!' AS result;


SET @dbname = DATABASE();
SET @tablename = "offers";

SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = 'tenancy_buyer_response') > 0,
  "SELECT 'Column tenancy_buyer_response already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " 
    ADD COLUMN tenancy_buyer_response ENUM('agree', 'vacant') DEFAULT NULL COMMENT 'Buyer response to tenancy request: agree to assume existing tenancy or request vacant possession' AFTER attachment_tenancy,
    ADD COLUMN tenancy_seller_docs_business_days INT DEFAULT NULL COMMENT 'Number of business days for seller docs deadline' AFTER tenancy_buyer_response,
    ADD COLUMN tenancy_vacancy_deadline DATE DEFAULT NULL COMMENT 'Vacancy deadline date' AFTER tenancy_seller_docs_business_days,
    ADD COLUMN tenancy_remedy_extend ENUM('yes','no') DEFAULT 'no' COMMENT 'Extend remedy option' AFTER tenancy_vacancy_deadline,
    ADD COLUMN tenancy_remedy_extend_business_days INT DEFAULT NULL COMMENT 'Extend remedy business days (Possession + X business days)' AFTER tenancy_remedy_extend,
    ADD COLUMN tenancy_remedy_holdback ENUM('yes','no') DEFAULT 'no' COMMENT 'Holdback remedy option' AFTER tenancy_remedy_extend_business_days,
    ADD COLUMN tenancy_remedy_holdback_amount VARCHAR(255) DEFAULT NULL COMMENT 'Holdback amount (e.g., $5,000 or 0.5%)' AFTER tenancy_remedy_holdback,
    ADD COLUMN tenancy_remedy_holdback_release_business_days INT DEFAULT NULL COMMENT 'Holdback release business days (Possession + X business days)' AFTER tenancy_remedy_holdback_amount,
    ADD COLUMN tenancy_remedy_terminate ENUM('yes','no') DEFAULT 'no' COMMENT 'Terminate remedy option (full refund)' AFTER tenancy_remedy_holdback_release_business_days;")
));

PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add new financing schedule columns
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = 'financing_schedule_principal') > 0,
  "SELECT 'Columns already exist.'",
  CONCAT("ALTER TABLE ", @tablename, " 
    ADD COLUMN financing_schedule_type_other_desc VARCHAR(255) DEFAULT NULL COMMENT 'Other financing type description',
    ADD COLUMN financing_schedule_principal DECIMAL(15,2) DEFAULT NULL COMMENT 'Principal amount',
    ADD COLUMN financing_schedule_interest_rate_type VARCHAR(20) DEFAULT NULL COMMENT 'Fixed or Variable',
    ADD COLUMN financing_schedule_interest_rate_basis VARCHAR(255) DEFAULT NULL COMMENT 'Interest rate basis',
    ADD COLUMN financing_schedule_amortization_years INT DEFAULT NULL COMMENT 'Amortization in years',
    ADD COLUMN financing_schedule_term_unit VARCHAR(20) DEFAULT NULL COMMENT 'Term unit: years or months',
    ADD COLUMN financing_schedule_payment_schedule VARCHAR(50) DEFAULT NULL COMMENT 'Monthly, Bi-weekly, Other',
    ADD COLUMN financing_schedule_payment_schedule_other VARCHAR(255) DEFAULT NULL COMMENT 'Other payment schedule description',
    ADD COLUMN financing_schedule_first_payment_date DATE DEFAULT NULL COMMENT 'First payment date',
    ADD COLUMN financing_schedule_prepayment_privilege VARCHAR(50) DEFAULT NULL COMMENT 'None, Up to percent, Other',
    ADD COLUMN financing_schedule_prepayment_percent DECIMAL(5,2) DEFAULT NULL COMMENT 'Prepayment percentage',
    ADD COLUMN financing_schedule_prepayment_other VARCHAR(255) DEFAULT NULL COMMENT 'Other prepayment description',
    ADD COLUMN financing_schedule_security VARCHAR(50) DEFAULT NULL COMMENT 'First Mortgage, Second Mortgage, Assignment of Rents, Other',
    ADD COLUMN financing_schedule_security_other VARCHAR(255) DEFAULT NULL COMMENT 'Other security description',
    ADD COLUMN financing_schedule_due_on_sale VARCHAR(10) DEFAULT NULL COMMENT 'Yes or No',
    ADD COLUMN financing_schedule_current_lender VARCHAR(255) DEFAULT NULL COMMENT 'Current lender for assumption',
    ADD COLUMN financing_schedule_current_rate_term VARCHAR(255) DEFAULT NULL COMMENT 'Current rate/term for assumption',
    ADD COLUMN financing_schedule_lender_consent_deadline DATE DEFAULT NULL COMMENT 'Lender consent deadline',
    ADD COLUMN financing_schedule_conditions_precedent_date DATE DEFAULT NULL COMMENT 'Conditions precedent deadline',
    ADD COLUMN financing_schedule_documents_provided TEXT DEFAULT NULL COMMENT 'JSON array of documents to be provided',
    ADD COLUMN financing_schedule_documents_provided_other VARCHAR(255) DEFAULT NULL COMMENT 'Other documents description';")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add financing_schedule_documents_provided_other column separately (in case other columns already exist)
SET @columnname = "financing_schedule_documents_provided_other";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column financing_schedule_documents_provided_other already exists.'",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN financing_schedule_documents_provided_other VARCHAR(255) DEFAULT NULL COMMENT 'Other documents description';")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SELECT 'Detailed financing schedule columns added successfully!' AS result;

-- =====================================================
-- Property Type Column Migration
-- =====================================================
-- Change property_type from ENUM to VARCHAR to support new property types
-- New property types: detached_single_family, semi_detached_duplex, townhouse_rowhouse,
--                     condo_apartment, manufactured_mobile, modular_container

SET @tablename = "post";
SET @dbname = DATABASE();

-- Modify property_type column from ENUM to VARCHAR
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
   AND TABLE_NAME = @tablename
   AND COLUMN_NAME = 'property_type'
   AND DATA_TYPE = 'enum') > 0,
  "ALTER TABLE post MODIFY COLUMN property_type VARCHAR(50) DEFAULT 'house' COMMENT 'Property type: detached_single_family, semi_detached_duplex, townhouse_rowhouse, condo_apartment, manufactured_mobile, modular_container, or legacy values (house, apartment, condo, townhouse, other)';",
  "SELECT 'Column property_type is not ENUM or does not exist, skipping modification.'"
));

PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Migrate old ENUM values to new values (for backward compatibility)
UPDATE post SET property_type = 'detached_single_family' WHERE property_type = 'house';
UPDATE post SET property_type = 'condo_apartment' WHERE property_type IN ('apartment', 'condo');
UPDATE post SET property_type = 'townhouse_rowhouse' WHERE property_type = 'townhouse';
-- Keep 'other' as is, or map to a specific type if needed

SELECT 'Property type column migration completed successfully!' AS result;

-- =====================================================
-- Add semi_detached_data column to post table
-- =====================================================
-- This migration adds a JSON column to store semi-detached/duplex
-- specific data such as shared arrangements (party wall, shared driveway, etc.)

SET @dbname = DATABASE();
SET @tablename = "post";
SET @columnname = "semi_detached_data";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column semi_detached_data already exists.' AS result;",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " JSON DEFAULT NULL COMMENT 'Semi-detached/duplex specific data (shared arrangements, etc.)' AFTER manufactured_home_data;")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SELECT 'Migration completed: semi_detached_data column added to post table.' AS result;

-- =====================================================
-- Add detached_data column to post table
-- =====================================================
-- This migration adds a JSON column to store detached/single family
-- specific data such as exterior, roof, heating, services, etc.

SET @dbname = DATABASE();
SET @tablename = "post";
SET @columnname = "detached_data";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column detached_data already exists.' AS result;",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " JSON DEFAULT NULL COMMENT 'Detached/Single Family specific data (exterior, roof, heating, services, etc.)' AFTER semi_detached_data;")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SELECT 'Migration completed: detached_data column added to post table.' AS result;

-- =====================================================
-- Add modular_container_data Column to post Table
-- =====================================================
-- This migration adds the modular_container_data column
-- to store modular/container home specific information
-- =====================================================

SET @dbname = DATABASE();
SET @tablename = "post";
SET @columnname = "modular_container_data";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column modular_container_data already exists.' AS result;",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " JSON DEFAULT NULL COMMENT 'Modular/Container home specific data (year built, make/model, dimensions, legal description, foundation type, permit status, services, etc.)' AFTER property_type;")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SELECT 'Migration completed: modular_container_data column added (or already exists).' AS result;

-- =====================================================
-- Add manufactured_home_data Column to post Table
-- =====================================================
-- This migration adds the manufactured_home_data column
-- to store manufactured/mobile home specific information
-- =====================================================

SET @dbname = DATABASE();
SET @tablename = "post";
SET @columnname = "manufactured_home_data";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column manufactured_home_data already exists.' AS result;",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " JSON DEFAULT NULL COMMENT 'Manufactured/Mobile home specific data (make, model, serial, ownership type, etc.)' AFTER property_type;")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SELECT 'Migration completed: manufactured_home_data column added (or already exists).' AS result;

-- =====================================================
-- Add condo_data column to post table
-- =====================================================
-- This migration adds a JSON column to store condo/apartment
-- specific data such as plan number, unit number, parking, etc.

SET @dbname = DATABASE();
SET @tablename = "post";
SET @columnname = "condo_data";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column condo_data already exists.' AS result;",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " JSON DEFAULT NULL COMMENT 'Condo/Apartment specific data (plan number, unit number, parking, condo fee, etc.)' AFTER semi_detached_data;")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SELECT 'Migration completed: condo_data column added to post table.' AS result;

-- =====================================================
-- Add condo_additional_title_restrictions column to post table
-- =====================================================
-- This migration adds a TEXT column to store additional title 
-- registrations or restrictions for condos/apartments
-- (e.g., caveats, exclusive-use licenses, pending legal notices)

SET @dbname = DATABASE();
SET @tablename = "post";
SET @columnname = "condo_additional_title_restrictions";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column condo_additional_title_restrictions already exists.' AS result;",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " TEXT DEFAULT NULL COMMENT 'Additional title registrations or restrictions for condos/apartments (e.g., caveats, exclusive-use licenses, pending legal notices)' AFTER condo_data;")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SELECT 'Migration completed: condo_additional_title_restrictions column added to post table.' AS result;

-- =====================================================
-- Add closing_status Column to post Table
-- =====================================================
-- This migration adds the closing_status column
-- to track the closing readiness status for properties
-- =====================================================

SET @dbname = DATABASE();
SET @tablename = "post";
SET @columnname = "closing_status";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column closing_status already exists.' AS result;",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(50) DEFAULT NULL COMMENT 'Closing readiness status (ready_to_close, pending_documents, etc.)' AFTER listing_status;")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SELECT 'Migration completed: closing_status column added to post table.' AS result;

-- =====================================================
-- Add cooling column to post table
-- =====================================================
-- This migration adds a JSON column to store cooling/air conditioning
-- system information (Central AC, Window AC, Heat Pump, Evaporative Cooler, None, etc.)

SET @dbname = DATABASE();
SET @tablename = "post";
SET @columnname = "cooling";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column cooling already exists.' AS result;",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " JSON DEFAULT NULL COMMENT 'Cooling/air conditioning system data (Central AC, Window AC, Heat Pump, Evaporative Cooler, None, etc.)' AFTER detached_data;")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SELECT 'Migration completed: cooling column added to post table.' AS result;

-- =====================================================
-- Add basement_legal_status column to post table
-- =====================================================
-- This migration adds a column to store the legal status of basement suite
-- (Legal, Illegal, Unknown) when basement_type is 'suite'

SET @dbname = DATABASE();
SET @tablename = "post";
SET @columnname = "basement_legal_status";
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname
     AND TABLE_NAME = @tablename
     AND COLUMN_NAME = @columnname) > 0,
  "SELECT 'Column basement_legal_status already exists.' AS result;",
  CONCAT("ALTER TABLE ", @tablename, " ADD COLUMN ", @columnname, " VARCHAR(20) DEFAULT NULL COMMENT 'Legal status of basement suite (legal, illegal, unknown) when basement_type is suite' AFTER basement_type;")
));
PREPARE stmt FROM @preparedStatement;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SELECT 'Migration completed: basement_legal_status column added to post table.' AS result;

