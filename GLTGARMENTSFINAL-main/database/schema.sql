CREATE DATABASE IF NOT EXISTS glt_garments
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE glt_garments;

CREATE TABLE IF NOT EXISTS users (
  user_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  username VARCHAR(80) NOT NULL,
  email VARCHAR(254) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
  full_name VARCHAR(160) NOT NULL,
  organization_name VARCHAR(160) NULL,
  phone VARCHAR(40) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
  product_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug VARCHAR(120) NOT NULL,
  name VARCHAR(180) NOT NULL,
  category VARCHAR(80) NOT NULL,
  base_price DECIMAL(12,2) NOT NULL,
  unit_label VARCHAR(20) NOT NULL,
  moq INT UNSIGNED NOT NULL,
  jersey_number_mode ENUM('always_enabled', 'togglable', 'disabled') NOT NULL DEFAULT 'disabled',
  image_path VARCHAR(255) NOT NULL,
  description TEXT NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (product_id),
  UNIQUE KEY uq_products_slug (slug),
  KEY idx_products_category_active (category, is_active),
  CONSTRAINT chk_products_price_positive CHECK (base_price > 0),
  CONSTRAINT chk_products_moq_positive CHECK (moq > 0),
  CONSTRAINT chk_products_active CHECK (is_active IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS site_settings (
  settings_id TINYINT UNSIGNED NOT NULL,
  brand_name VARCHAR(120) NOT NULL,
  brand_logo_path VARCHAR(255) NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (settings_id),
  CONSTRAINT chk_site_settings_singleton CHECK (settings_id = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS job_orders (
  order_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  jo_number VARCHAR(40) NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  client_name_snapshot VARCHAR(160) NOT NULL,
  organization_snapshot VARCHAR(160) NULL,
  email_snapshot VARCHAR(254) NOT NULL,
  phone_snapshot VARCHAR(40) NULL,
  product_name_snapshot VARCHAR(180) NOT NULL,
  category_snapshot VARCHAR(80) NOT NULL,
  unit_label_snapshot VARCHAR(20) NOT NULL,
  moq_snapshot INT UNSIGNED NOT NULL,
  jersey_number_mode_snapshot ENUM('always_enabled', 'togglable', 'disabled') NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  include_jersey_numbers TINYINT(1) NOT NULL DEFAULT 0,
  unit_price_snapshot DECIMAL(12,2) NOT NULL,
  total_amount DECIMAL(14,2) NOT NULL,
  required_downpayment DECIMAL(14,2) NOT NULL,
  amount_paid DECIMAL(14,2) NOT NULL DEFAULT 0,
  payment_method ENUM('face_to_face') NOT NULL DEFAULT 'face_to_face',
  status ENUM('Pending Deposit', 'In Production', 'Finished') NOT NULL DEFAULT 'Pending Deposit',
  roster_submission_mode ENUM('interactive_table', 'file_upload') NOT NULL DEFAULT 'interactive_table',
  pickup_date DATE NULL,
  pickup_time TIME NULL,
  finished_at DATETIME NULL,
  pickup_completed_at DATETIME NULL,
  notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (order_id),
  UNIQUE KEY uq_job_orders_jo_number (jo_number),
  KEY idx_job_orders_pickup_date_status (pickup_date, status),
  KEY idx_job_orders_user_created (user_id, created_at),
  KEY idx_job_orders_product (product_id),
  CONSTRAINT fk_job_orders_user FOREIGN KEY (user_id) REFERENCES users (user_id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_job_orders_product FOREIGN KEY (product_id) REFERENCES products (product_id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT chk_job_orders_moq CHECK (quantity >= moq_snapshot),
  CONSTRAINT chk_job_orders_quantity CHECK (quantity > 0),
  CONSTRAINT chk_job_orders_prices CHECK (
    unit_price_snapshot > 0
    AND total_amount > 0
    AND required_downpayment = ROUND(total_amount * 0.50, 2)
    AND amount_paid >= 0
    AND amount_paid <= total_amount
  ),
  CONSTRAINT chk_job_orders_include_numbers CHECK (
    include_jersey_numbers IN (0, 1)
    AND (jersey_number_mode_snapshot <> 'always_enabled' OR include_jersey_numbers = 1)
    AND (jersey_number_mode_snapshot <> 'disabled' OR include_jersey_numbers = 0)
  ),
  CONSTRAINT chk_job_orders_pickup_pair CHECK (
    (pickup_date IS NULL AND pickup_time IS NULL)
    OR (pickup_date IS NOT NULL AND pickup_time IS NOT NULL)
  ),
  CONSTRAINT chk_job_orders_pickup_completion CHECK (
    pickup_completed_at IS NULL OR (status = 'Finished' AND pickup_date IS NOT NULL)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS roster_members (
  member_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  row_order INT UNSIGNED NOT NULL,
  member_full_name VARCHAR(160) NOT NULL,
  jersey_number VARCHAR(12) NULL,
  top_size VARCHAR(20) NULL,
  bottom_size VARCHAR(20) NULL,
  gender_fit VARCHAR(24) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (member_id),
  UNIQUE KEY uq_roster_order_row (order_id, row_order),
  CONSTRAINT fk_roster_order FOREIGN KEY (order_id) REFERENCES job_orders (order_id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_files (
  file_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  file_type ENUM('roster_sheet', 'logo', 'design_mockup') NOT NULL,
  original_filename VARCHAR(255) NOT NULL,
  stored_path VARCHAR(500) NOT NULL,
  mime_type VARCHAR(120) NOT NULL,
  uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (file_id),
  KEY idx_order_files_order_type (order_id, file_type),
  CONSTRAINT fk_order_files_order FOREIGN KEY (order_id) REFERENCES job_orders (order_id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  payment_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  recorded_by_admin_id BIGINT UNSIGNED NOT NULL,
  payment_stage ENUM('downpayment', 'balance') NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  paid_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reference_note VARCHAR(500) NULL,
  PRIMARY KEY (payment_id),
  KEY idx_payments_order_paid (order_id, paid_at),
  CONSTRAINT fk_payments_order FOREIGN KEY (order_id) REFERENCES job_orders (order_id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_payments_admin FOREIGN KEY (recorded_by_admin_id) REFERENCES users (user_id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT chk_payments_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pickup_day_locks (
  pickup_date DATE NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (pickup_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS jo_sequences (
  sequence_year SMALLINT UNSIGNED NOT NULL,
  last_number INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (sequence_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DELIMITER $$

DROP TRIGGER IF EXISTS trg_job_orders_before_insert$$
CREATE TRIGGER trg_job_orders_before_insert
BEFORE INSERT ON job_orders
FOR EACH ROW
BEGIN
  DECLARE v_mode VARCHAR(20);
  DECLARE v_moq INT UNSIGNED;

  SELECT jersey_number_mode, moq
    INTO v_mode, v_moq
    FROM products
    WHERE product_id = NEW.product_id;

  IF NEW.quantity < v_moq THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Order quantity is below the product minimum order quantity.';
  END IF;

  SET NEW.moq_snapshot = v_moq;
  SET NEW.jersey_number_mode_snapshot = v_mode;
  IF v_mode = 'always_enabled' THEN
    SET NEW.include_jersey_numbers = 1;
  ELSEIF v_mode = 'disabled' THEN
    SET NEW.include_jersey_numbers = 0;
  END IF;

  IF NEW.total_amount <> ROUND(NEW.quantity * NEW.unit_price_snapshot, 2) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Order total does not match the snapshotted unit price and quantity.';
  END IF;
  SET NEW.required_downpayment = ROUND(NEW.total_amount * 0.50, 2);
END$$

DROP TRIGGER IF EXISTS trg_job_orders_before_update$$
CREATE TRIGGER trg_job_orders_before_update
BEFORE UPDATE ON job_orders
FOR EACH ROW
BEGIN
  IF NEW.status <> OLD.status THEN
    IF OLD.status = 'Pending Deposit' AND NEW.status = 'In Production' THEN
      IF NEW.amount_paid < NEW.required_downpayment THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The required 50 percent downpayment must be recorded before production.';
      END IF;
    ELSEIF OLD.status = 'In Production' AND NEW.status = 'Finished' THEN
      SET NEW.finished_at = COALESCE(NEW.finished_at, CURRENT_TIMESTAMP);
    ELSE
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid job order status transition.';
    END IF;
  END IF;

  IF NEW.total_amount <> ROUND(NEW.quantity * NEW.unit_price_snapshot, 2) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Order total does not match the snapshotted unit price and quantity.';
  END IF;
  SET NEW.required_downpayment = ROUND(NEW.total_amount * 0.50, 2);
END$$

DROP TRIGGER IF EXISTS trg_roster_members_before_insert$$
CREATE TRIGGER trg_roster_members_before_insert
BEFORE INSERT ON roster_members
FOR EACH ROW
BEGIN
  DECLARE v_mode VARCHAR(20);
  DECLARE v_include_numbers TINYINT(1);

  SELECT jersey_number_mode_snapshot, include_jersey_numbers
    INTO v_mode, v_include_numbers
    FROM job_orders
    WHERE order_id = NEW.order_id;

  IF v_mode = 'disabled' OR v_include_numbers = 0 THEN
    SET NEW.jersey_number = NULL;
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_roster_members_before_update$$
CREATE TRIGGER trg_roster_members_before_update
BEFORE UPDATE ON roster_members
FOR EACH ROW
BEGIN
  DECLARE v_mode VARCHAR(20);
  DECLARE v_include_numbers TINYINT(1);

  SELECT jersey_number_mode_snapshot, include_jersey_numbers
    INTO v_mode, v_include_numbers
    FROM job_orders
    WHERE order_id = NEW.order_id;

  IF v_mode = 'disabled' OR v_include_numbers = 0 THEN
    SET NEW.jersey_number = NULL;
  END IF;
END$$

DELIMITER ;
