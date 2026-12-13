-- AI Contribution: 40%
-- Independent Contribution: 60%
--
-- AI-assisted sections:
-- - Table design and SQL scripts.
--
-- Independently developed:
-- - Built on the weekly lab outline code and refactored into this MVC structure.
-- - Approving the database design, setting up the database locally and on the school server.

-- Pamfet Glow Skincare: database schema (MySQL 8 / MariaDB 10.4+, InnoDB, utf8mb4)
-- Import into an existing, empty database:  mysql -u USER -p DBNAME < database/schema.sql
SET NAMES utf8mb4;

-- ---------- Staff accounts (owner and staff only; customers check out as guests) ----------
CREATE TABLE IF NOT EXISTS admins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('owner','staff') NOT NULL DEFAULT 'staff',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_attempts_email (email, attempted_at),
  INDEX idx_attempts_ip (ip_address, attempted_at)
) ENGINE=InnoDB;

-- ---------- Catalogue ----------
CREATE TABLE IF NOT EXISTS brands (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL UNIQUE,
  slug VARCHAR(140) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  parent_id INT UNSIGNED NULL,
  name VARCHAR(120) NOT NULL,
  slug VARCHAR(140) NOT NULL UNIQUE,
  sort_order SMALLINT NOT NULL DEFAULT 0,
  CONSTRAINT fk_categories_parent FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  brand_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  name VARCHAR(200) NOT NULL,
  slug VARCHAR(220) NOT NULL UNIQUE,
  description TEXT NULL,
  ingredients TEXT NULL,
  how_to_use TEXT NULL,
  image_path VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_products_brand FOREIGN KEY (brand_id) REFERENCES brands(id),
  CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(id),
  INDEX idx_products_active (is_active, category_id, created_at)
) ENGINE=InnoDB;

-- A sellable option: a size or a shade, each with its own price and stock.
CREATE TABLE IF NOT EXISTS product_variants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  label VARCHAR(80) NOT NULL,
  sku VARCHAR(60) NOT NULL UNIQUE,
  price DECIMAL(10,2) NOT NULL,
  low_stock_threshold SMALLINT UNSIGNED NOT NULL DEFAULT 3,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_variants_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  INDEX idx_variants_product (product_id, is_active)
) ENGINE=InnoDB;

-- Stock is held in batches so expiry dates stay private to the admin and
-- expired stock is never offered for sale (the stock queries skip expired batches).
CREATE TABLE IF NOT EXISTS stock_batches (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  variant_id INT UNSIGNED NOT NULL,
  batch_code VARCHAR(60) NULL,
  expiry_date DATE NULL,
  qty_received INT UNSIGNED NOT NULL,
  qty_remaining INT UNSIGNED NOT NULL,
  received_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_batches_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE,
  INDEX idx_batches_variant_expiry (variant_id, expiry_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS stock_movements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  variant_id INT UNSIGNED NOT NULL,
  batch_id INT UNSIGNED NULL,
  delta INT NOT NULL,
  reason ENUM('restock','sale','return','adjustment','expired_writeoff') NOT NULL,
  order_id INT UNSIGNED NULL,
  admin_id INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_movements_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id),
  INDEX idx_movements_variant (variant_id, created_at)
) ENGINE=InnoDB;

-- Sellable quantity per variant is worked out in the queries themselves (unexpired batches only),
-- because the school server does not allow CREATE VIEW.

-- ---------- Skin quiz and routine rules (used from the recommendation phase) ----------
CREATE TABLE IF NOT EXISTS skin_attributes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type ENUM('skin_type','concern','goal','ingredient_flag') NOT NULL,
  name VARCHAR(80) NOT NULL,
  slug VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS product_skin_attributes (
  product_id INT UNSIGNED NOT NULL,
  attribute_id INT UNSIGNED NOT NULL,
  weight TINYINT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (product_id, attribute_id),
  CONSTRAINT fk_psa_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_psa_attribute FOREIGN KEY (attribute_id) REFERENCES skin_attributes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Customer accounts (optional: customers can also check out as guests) ----------
CREATE TABLE IF NOT EXISTS customers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  phone VARCHAR(30) NULL,
  password_hash VARCHAR(255) NOT NULL,
  email_verified_at DATETIME NULL,
  marketing_opt_in TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customer_addresses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NOT NULL,
  label VARCHAR(40) NOT NULL DEFAULT 'Home',
  recipient_name VARCHAR(120) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  region VARCHAR(60) NOT NULL,
  city VARCHAR(80) NOT NULL,
  address_line VARCHAR(255) NOT NULL,
  digital_address VARCHAR(20) NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  CONSTRAINT fk_addresses_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- One-time tokens for password resets, email verification and login codes (customers and admins).
-- Only a hash of the token is stored, so a database leak does not expose usable tokens.
CREATE TABLE IF NOT EXISTS auth_tokens (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_type ENUM('customer','admin') NOT NULL,
  account_id INT UNSIGNED NOT NULL,
  purpose ENUM('password_reset','email_verify','login_code') NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_tokens_account (account_type, account_id, purpose),
  INDEX idx_tokens_hash (token_hash)
) ENGINE=InnoDB;

-- ---------- Orders (guest or account: contact details always live on the order; customer_id is NULL for guests) ----------
-- Delivery is carried out by a third-party courier and the customer pays the courier
-- directly, so the site never charges or stores a delivery fee. total_charged is what Paystack collects.
CREATE TABLE IF NOT EXISTS orders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  public_ref CHAR(10) NOT NULL UNIQUE,
  access_token_hash CHAR(64) NOT NULL,
  customer_id INT UNSIGNED NULL,
  customer_name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  fulfilment_method ENUM('delivery','pickup') NOT NULL,
  region VARCHAR(60) NULL,
  city VARCHAR(80) NULL,
  address_line VARCHAR(255) NULL,
  digital_address VARCHAR(20) NULL,
  notes VARCHAR(500) NULL,
  subtotal DECIMAL(10,2) NOT NULL,
  total_charged DECIMAL(10,2) NOT NULL,
  courier_name VARCHAR(80) NULL,
  courier_tracking_ref VARCHAR(80) NULL,
  status ENUM('pending_payment','paid','processing','dispatched','delivered','cancelled','refunded') NOT NULL DEFAULT 'pending_payment',
  dispatched_at DATETIME NULL,
  delivered_at DATETIME NULL,
  marketing_opt_in TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
  INDEX idx_orders_status (status, created_at),
  INDEX idx_orders_email (email)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS order_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  variant_id INT UNSIGNED NOT NULL,
  product_name VARCHAR(200) NOT NULL,
  variant_label VARCHAR(80) NOT NULL,
  unit_price DECIMAL(10,2) NOT NULL,
  qty SMALLINT UNSIGNED NOT NULL,
  line_total DECIMAL(10,2) NOT NULL,
  CONSTRAINT fk_items_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_items_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS order_status_history (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  from_status VARCHAR(30) NULL,
  to_status VARCHAR(30) NOT NULL,
  admin_id INT UNSIGNED NULL,
  note VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_history_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Payments (Paystack) ----------
CREATE TABLE IF NOT EXISTS payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  provider VARCHAR(20) NOT NULL DEFAULT 'paystack',
  reference VARCHAR(80) NOT NULL UNIQUE,
  amount_pesewas BIGINT UNSIGNED NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'GHS',
  status ENUM('initiated','success','failed','abandoned','refunded') NOT NULL DEFAULT 'initiated',
  channel VARCHAR(30) NULL,
  paid_at DATETIME NULL,
  raw_response MEDIUMTEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_payments_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Webhook deliveries already handled, so a replayed event cannot repeat an order effect.
CREATE TABLE IF NOT EXISTS webhook_events (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_key VARCHAR(120) NOT NULL UNIQUE,
  event_type VARCHAR(60) NOT NULL,
  processed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------- Returns and exchanges (allowed within 48 hours of dispatch) ----------
CREATE TABLE IF NOT EXISTS return_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  type ENUM('return','exchange') NOT NULL,
  reason VARCHAR(500) NOT NULL,
  status ENUM('requested','approved','rejected','completed') NOT NULL DEFAULT 'requested',
  requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decided_by INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  CONSTRAINT fk_returns_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Customer list owned by the shop (opt-in only) ----------
CREATE TABLE IF NOT EXISTS subscribers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  name VARCHAR(120) NULL,
  source ENUM('checkout','footer','manual') NOT NULL DEFAULT 'checkout',
  consented_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  unsubscribed_at DATETIME NULL
) ENGINE=InnoDB;

-- ---------- Email log: one row per email the site tries to send ----------
CREATE TABLE IF NOT EXISTS email_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NULL,
  to_email VARCHAR(190) NOT NULL,
  template VARCHAR(60) NOT NULL,
  subject VARCHAR(200) NOT NULL,
  status ENUM('sent','failed','logged') NOT NULL,
  error VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_email_order (order_id),
  INDEX idx_email_created (created_at)
) ENGINE=InnoDB;
