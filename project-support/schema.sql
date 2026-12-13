-- Delish by Harness | MySQL 8.0.16+ | InnoDB
-- Import into an empty database selected by the deployment administrator.
-- Fresh-install schema for the current application; not an upgrade migration.
-- No DROP statements, seed data or default credentials. Monetary amounts are in GHS
-- except delish_payments.provider_amount, which stores provider subunits (pesewas).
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
  session_version BIGINT UNSIGNED NOT NULL DEFAULT 1,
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
  storefront_details JSON NULL,
  merged_into_product_id BIGINT UNSIGNED NULL,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_products_category_active (category_id, is_active),
  FOREIGN KEY (merged_into_product_id) REFERENCES delish_products (id) ON DELETE RESTRICT,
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
  low_stock_threshold INT UNSIGNED NOT NULL DEFAULT 5,
  inventory_updated_at DATETIME NULL,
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
  zone_number TINYINT UNSIGNED NULL UNIQUE CHECK (zone_number BETWEEN 1 AND 10),
  delivery_fee DECIMAL(12, 2) NOT NULL CHECK (delivery_fee >= 0),
  is_active BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Customer, fulfilment, price, access, and status details recorded at checkout.
CREATE TABLE delish_orders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NULL,
  order_reference VARCHAR(80) NOT NULL UNIQUE,
  checkout_key_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
  guest_access_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  customer_name VARCHAR(200) NOT NULL,
  customer_email VARCHAR(254) NOT NULL,
  customer_phone VARCHAR(32) NOT NULL,
  fulfilment_method ENUM('delivery', 'pickup') NOT NULL,
  delivery_zone_id BIGINT UNSIGNED NULL,
  delivery_address TEXT NULL,
  delivery_zone_name VARCHAR(150) NULL,
  delivery_location_name VARCHAR(150) NULL,
  fulfilment_estimate VARCHAR(255) NULL,
  pickup_details TEXT NULL,
  cart_reconciled_at DATETIME NULL,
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
  sku_snapshot VARCHAR(80) NULL,
  line_subtotal DECIMAL(22, 2) GENERATED ALWAYS AS (quantity * unit_price) STORED,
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
  authorization_url VARCHAR(2048) NULL,
  initialization_state ENUM('in_progress', 'ready', 'uncertain') NOT NULL DEFAULT 'in_progress',
  initialization_started_at DATETIME NULL,
  provider_amount BIGINT UNSIGNED NULL,
  provider_currency VARCHAR(16) NULL,
  reconciliation_reason VARCHAR(255) NULL,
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

-- Legacy email delivery records retained for compatibility; no current mail sender uses this table.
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


-- Saved customer delivery addresses; the application serializes default changes on the user row.
CREATE TABLE delish_customer_addresses (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  first_name VARCHAR(100) NOT NULL,
  last_name VARCHAR(100) NOT NULL,
  phone VARCHAR(32) NOT NULL,
  region VARCHAR(200) NOT NULL,
  city VARCHAR(200) NOT NULL,
  street VARCHAR(200) NOT NULL,
  building VARCHAR(200) NOT NULL DEFAULT '',
  gps VARCHAR(20) NOT NULL DEFAULT '',
  landmark VARCHAR(200) NOT NULL DEFAULT '',
  instructions VARCHAR(600) NOT NULL DEFAULT '',
  is_default BOOLEAN NOT NULL DEFAULT FALSE,
  INDEX idx_addresses_user (user_id),
  FOREIGN KEY (user_id) REFERENCES delish_users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Named locations within numbered zones, including optional special delivery rates.
CREATE TABLE delish_delivery_locations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  zone_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(150) NOT NULL UNIQUE,
  delivery_fee_override DECIMAL(12,2) NULL CHECK (delivery_fee_override >= 0),
  estimate_days_max INT UNSIGNED NULL CHECK (estimate_days_max > 0),
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  INDEX idx_locations_zone_active (zone_id,is_active),
  FOREIGN KEY (zone_id) REFERENCES delish_delivery_zones (id) ON DELETE RESTRICT
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Individual cart additions preserve their price and identity across cart merges.
CREATE TABLE delish_cart_quantity_lots (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cart_id BIGINT UNSIGNED NOT NULL,
  variant_id BIGINT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL CHECK (quantity > 0),
  unit_price_when_added DECIMAL(12,2) NOT NULL CHECK (unit_price_when_added >= 0),
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_lots_cart_variant (cart_id,variant_id,id),
  FOREIGN KEY (cart_id) REFERENCES delish_carts (id) ON DELETE CASCADE,
  FOREIGN KEY (variant_id) REFERENCES delish_product_variants (id) ON DELETE RESTRICT
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Preserve the original lot ID after deletion; the live pointer becomes NULL when consumed.
-- A lot may be referenced by multiple pending orders, so source_lot_id is not globally unique.
CREATE TABLE delish_order_cart_allocations (
  order_id BIGINT UNSIGNED NOT NULL,
  source_lot_id BIGINT UNSIGNED NOT NULL,
  cart_lot_id BIGINT UNSIGNED NULL,
  quantity INT UNSIGNED NOT NULL CHECK (quantity > 0),
  PRIMARY KEY (order_id,source_lot_id),
  INDEX idx_allocations_cart_lot (cart_lot_id),
  FOREIGN KEY (order_id) REFERENCES delish_orders (id) ON DELETE RESTRICT,
  FOREIGN KEY (cart_lot_id) REFERENCES delish_cart_quantity_lots (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Holds remain reserved until application reconciliation explicitly releases them.
CREATE TABLE delish_inventory_reservations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  payment_id BIGINT UNSIGNED NOT NULL,
  variant_id BIGINT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL CHECK (quantity > 0),
  expires_at DATETIME NOT NULL,
  released_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_reservation_payment_variant (payment_id,variant_id),
  INDEX idx_reservations_variant_open (variant_id,released_at),
  INDEX idx_reservations_due (released_at,expires_at,payment_id),
  FOREIGN KEY (payment_id) REFERENCES delish_payments (id) ON DELETE RESTRICT,
  FOREIGN KEY (variant_id) REFERENCES delish_product_variants (id) ON DELETE RESTRICT
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Physical stock audit trail for opening balances, manual adjustments and paid sales.
CREATE TABLE delish_inventory_movements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  variant_id BIGINT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NULL,
  actor_id BIGINT UNSIGNED NULL,
  kind ENUM('opening','adjustment','sale') NOT NULL,
  before_quantity INT UNSIGNED NOT NULL,
  after_quantity INT UNSIGNED NOT NULL,
  reason TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_movements_variant (variant_id,id),
  FOREIGN KEY (variant_id) REFERENCES delish_product_variants (id) ON DELETE RESTRICT,
  FOREIGN KEY (order_id) REFERENCES delish_orders (id) ON DELETE RESTRICT,
  FOREIGN KEY (actor_id) REFERENCES delish_users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Admin change and order-transition details consumed by reports and customer history.
CREATE TABLE delish_admin_audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_id BIGINT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  entity VARCHAR(80) NOT NULL,
  entity_id BIGINT UNSIGNED NOT NULL,
  details JSON NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_entity (entity,entity_id,action,id),
  FOREIGN KEY (actor_id) REFERENCES delish_users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Draft and published JSON content for storefront and business settings.
CREATE TABLE delish_storefront_content (
  section VARCHAR(80) NOT NULL PRIMARY KEY,
  draft JSON NOT NULL,
  published JSON NULL,
  published_at DATETIME NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Optional local preview reviews, separate from verified customer purchases; no fixtures seeded.
CREATE TABLE delish_local_review_fixtures (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  variant_id BIGINT UNSIGNED NOT NULL,
  reviewer_name VARCHAR(200) NOT NULL,
  review_date DATE NOT NULL,
  rating TINYINT UNSIGNED NOT NULL CHECK (rating BETWEEN 1 AND 5),
  title VARCHAR(255) NULL,
  comment TEXT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  INDEX idx_fixtures_variant_status (variant_id,status,review_date),
  FOREIGN KEY (variant_id) REFERENCES delish_product_variants (id) ON DELETE RESTRICT
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;

-- Shared hashed attempt buckets used by authentication, checkout and payment throttling.
CREATE TABLE delish_rate_limits (
  bucket_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
  attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
  expires_at DATETIME NOT NULL,
  INDEX idx_rate_limits_expiry (expires_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;
