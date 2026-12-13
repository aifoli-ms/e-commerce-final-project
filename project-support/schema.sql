/*
 * AI Contribution: 35%
 * Independent Contribution: 65%
 *
 * AI-assisted sections:
 * - AI assisted with 35% of the SQL definitions, including foreign-key
 *   constraints, indexes, and table comments.
 *
 * My contribution:
 * - I authored the remaining 65% of the schema, adapting the semester
 *   lab tables to support Delish by Harness orders, stock, and payments.
 */
-- Delish by Harness | MySQL 8.0.16+ | InnoDB
-- Import into an empty database selected by the deployment administrator.
-- No DROP statements or default credentials. Monetary amounts are in GHS.
SET NAMES utf8mb4;

SET
  time_zone = '+00:00';

-- Account names, contact details, password hashes, roles, and session versions.
CREATE TABLE delish_users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  first_name VARCHAR(100) NOT NULL,
  last_name VARCHAR(100) NOT NULL,
  email VARCHAR(254) NOT NULL UNIQUE,
  phone VARCHAR(32),
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Product categories and their descriptions.
CREATE TABLE delish_categories (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL UNIQUE, description TEXT) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Product descriptions, category links, images, and storefront settings.
CREATE TABLE delish_products (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(180) NOT NULL,
  description TEXT,
  image_url VARCHAR(2048),
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_products_category_active (category_id, is_active),
  FOREIGN KEY (category_id) REFERENCES delish_categories (id) ON DELETE RESTRICT
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Pack sizes, SKU codes, prices, stock quantities, and availability.
CREATE TABLE delish_product_variants (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT UNSIGNED NOT NULL,
  sku VARCHAR(80) NOT NULL UNIQUE,
  size VARCHAR(100) NOT NULL,
  price DECIMAL(12, 2) NOT NULL CHECK (price >= 0),
  stock_quantity INT UNSIGNED NOT NULL DEFAULT 0,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  UNIQUE KEY uq_variant_size (product_id, size),
  FOREIGN KEY (product_id) REFERENCES delish_products (id) ON DELETE RESTRICT
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Guest or account carts identified by a hashed browser token.
CREATE TABLE delish_carts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NULL,
  session_token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  INDEX idx_carts_user (user_id),
  INDEX idx_carts_expiry (expires_at),
  FOREIGN KEY (user_id) REFERENCES delish_users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- The current total quantity of each variant in a cart.
CREATE TABLE delish_cart_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cart_id BIGINT UNSIGNED NOT NULL,
  variant_id BIGINT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL CHECK (quantity > 0),
  UNIQUE KEY uq_cart_variant (cart_id, variant_id),
  FOREIGN KEY (cart_id) REFERENCES delish_carts (id) ON DELETE CASCADE,
  FOREIGN KEY (variant_id) REFERENCES delish_product_variants (id) ON DELETE RESTRICT
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Delivery zones, their fees, and whether they can currently be selected.
CREATE TABLE delish_delivery_zones (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  zone_name VARCHAR(150) NOT NULL UNIQUE,
  delivery_fee DECIMAL(12, 2) NOT NULL CHECK (delivery_fee >= 0),
  is_active BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Customer, fulfilment, price, access, and status details recorded at checkout.
CREATE TABLE delish_orders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NULL,
  order_reference VARCHAR(80) NOT NULL UNIQUE,
  customer_name VARCHAR(200) NOT NULL,
  customer_email VARCHAR(254) NOT NULL,
  customer_phone VARCHAR(32) NOT NULL,
  fulfilment_method ENUM('delivery', 'pickup') NOT NULL,
  delivery_zone_id BIGINT UNSIGNED NULL,
  delivery_address TEXT NULL,
  subtotal DECIMAL(12, 2) NOT NULL CHECK (subtotal >= 0),
  delivery_fee DECIMAL(12, 2) NOT NULL DEFAULT 0 CHECK (delivery_fee >= 0),
  total_amount DECIMAL(12, 2) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'GHS' CHECK (currency = 'GHS'),
  status ENUM(
    'pending',
    'paid',
    'processing',
    'dispatched',
    'delivered',
    'ready_for_pickup',
    'collected',
    'cancelled',
    'payment_exception',
    'refunded'
  ) NOT NULL DEFAULT 'pending',
  inventory_deducted_at DATETIME NULL,
  paid_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT delish_chk_orders_total CHECK (total_amount = subtotal + delivery_fee),
  CHECK (
    (
      fulfilment_method = 'delivery'
      AND delivery_zone_id IS NOT NULL
      AND delivery_address IS NOT NULL
      AND CHAR_LENGTH(TRIM(delivery_address)) > 0
    )
    OR (
      fulfilment_method = 'pickup'
      AND delivery_zone_id IS NULL
      AND delivery_address IS NULL
      AND delivery_fee = 0
    )
  ),
  INDEX idx_orders_user_date (user_id, created_at),
  INDEX idx_orders_status_date (status, created_at),
  FOREIGN KEY (user_id) REFERENCES delish_users (id) ON DELETE SET NULL,
  FOREIGN KEY (delivery_zone_id) REFERENCES delish_delivery_zones (id) ON DELETE RESTRICT
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Product details, quantities, and prices preserved for each order.
CREATE TABLE delish_order_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  variant_id BIGINT UNSIGNED NOT NULL,
  product_name VARCHAR(180) NOT NULL,
  variant_size VARCHAR(100) NOT NULL,
  quantity INT UNSIGNED NOT NULL CHECK (quantity > 0),
  unit_price DECIMAL(12, 2) NOT NULL CHECK (unit_price >= 0),
  UNIQUE KEY uq_order_variant (order_id, variant_id),
  FOREIGN KEY (order_id) REFERENCES delish_orders (id) ON DELETE RESTRICT,
  FOREIGN KEY (variant_id) REFERENCES delish_product_variants (id) ON DELETE RESTRICT
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Payment attempts, provider references, verified amounts, and reconciliation status.
CREATE TABLE delish_payments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  transaction_reference VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
  amount DECIMAL(12, 2) NOT NULL CHECK (amount > 0),
  currency CHAR(3) NOT NULL DEFAULT 'GHS' CHECK (currency = 'GHS'),
  payment_method VARCHAR(40) NULL,
  status ENUM('pending', 'success', 'failed', 'abandoned', 'refunded') NOT NULL DEFAULT 'pending',
  -- Multiple successful provider charges may exist; only one may be accepted for fulfilment.
  accepted_for_order BOOLEAN NOT NULL DEFAULT FALSE,
  accepted_order_id BIGINT UNSIGNED GENERATED ALWAYS AS (
    CASE
      WHEN accepted_for_order = 1 THEN order_id
      ELSE NULL
    END
  ) STORED,
  UNIQUE KEY uq_accepted_payment (accepted_order_id),
  CHECK (
    accepted_for_order = 0
    OR status IN ('success', 'refunded')
  ),
  paid_at DATETIME NULL,
  verified_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_payments_order_status (order_id, status),
  FOREIGN KEY (order_id) REFERENCES delish_orders (id) ON DELETE RESTRICT
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Purchase ratings and comments with their moderation status.
CREATE TABLE delish_reviews (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_item_id BIGINT UNSIGNED NOT NULL UNIQUE,
  rating TINYINT UNSIGNED NOT NULL CHECK (rating BETWEEN 1 AND 5),
  comment TEXT,
  status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_reviews_status (status),
  FOREIGN KEY (order_item_id) REFERENCES delish_order_items (id) ON DELETE RESTRICT
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Recorded email messages and delivery information.
CREATE TABLE delish_email_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  recipient_email VARCHAR(254) NOT NULL,
  email_type ENUM('purchase_receipt', 'order_confirmation', 'review_verification') NOT NULL DEFAULT 'purchase_receipt',
  provider_message_id VARCHAR(255) NULL UNIQUE,
  idempotency_key VARCHAR(120) NOT NULL UNIQUE,
  status ENUM('pending', 'submitted', 'delivered', 'failed', 'bounced') NOT NULL DEFAULT 'pending',
  attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
  last_error TEXT NULL,
  sent_at DATETIME NULL,
  delivered_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_email_order_type (order_id, email_type),
  INDEX idx_email_status (status, created_at),
  FOREIGN KEY (order_id) REFERENCES delish_orders (id) ON DELETE RESTRICT
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

