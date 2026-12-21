-- PowerGarage multi-garage schema (MariaDB 10.4+ / MySQL 8+)
-- Charset: utf8mb4 so Thai and other customer data is stored safely.
--
-- Existing single-garage installations must run database/migrate_v2.php
-- instead of importing this file directly. This file is for a fresh database.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS garages (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name         VARCHAR(150) NOT NULL,
  phone        VARCHAR(50)  NOT NULL DEFAULT '',
  email        VARCHAR(190) NOT NULL DEFAULT '',
  address      TEXT         NULL,
  verified_at  DATETIME     NULL,
  expires_at   DATE         NULL,
  created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_garages_verified (verified_at),
  KEY idx_garages_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id                       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  garage_id                INT UNSIGNED NULL,
  name                     VARCHAR(150) NOT NULL,
  email                    VARCHAR(190) NOT NULL,
  password_hash            VARCHAR(255) NOT NULL,
  role                     ENUM('administrator','manager','technician','labor') NOT NULL,
  is_active                TINYINT(1)   NOT NULL DEFAULT 1,
  email_verified_at        DATETIME     NULL,
  verification_code_hash   VARCHAR(255) NULL,
  verification_expires_at  DATETIME     NULL,
  verification_sent_at     DATETIME     NULL,
  verification_attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at               TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at               TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_garage_role (garage_id, role),
  KEY idx_users_role_active (role, is_active),
  CONSTRAINT fk_users_garage FOREIGN KEY (garage_id)
    REFERENCES garages (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  garage_id  INT UNSIGNED NOT NULL,
  skey       VARCHAR(80)  NOT NULL,
  svalue     TEXT         NOT NULL,
  PRIMARY KEY (garage_id, skey),
  CONSTRAINT fk_settings_garage FOREIGN KEY (garage_id)
    REFERENCES garages (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customers (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  garage_id   INT UNSIGNED NOT NULL,
  name        VARCHAR(150) NOT NULL,
  phone       VARCHAR(50)  NOT NULL,
  email       VARCHAR(150) NOT NULL DEFAULT '',
  address     TEXT         NULL,
  notes       TEXT         NULL,
  created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_customers_garage (garage_id),
  KEY idx_customers_name (name),
  KEY idx_customers_phone (phone),
  KEY idx_customers_email (email),
  CONSTRAINT fk_customers_garage FOREIGN KEY (garage_id)
    REFERENCES garages (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vehicles (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  garage_id       INT UNSIGNED NOT NULL,
  customer_id     INT UNSIGNED NOT NULL,
  plate_no        VARCHAR(30)  NOT NULL,
  plate_province  VARCHAR(60)  NOT NULL DEFAULT '',
  make            VARCHAR(80)  NOT NULL DEFAULT '',
  model           VARCHAR(80)  NOT NULL DEFAULT '',
  year            SMALLINT UNSIGNED NULL,
  color           VARCHAR(50)  NOT NULL DEFAULT '',
  vin             VARCHAR(40)  NOT NULL DEFAULT '',
  mileage         INT UNSIGNED NULL,
  notes           TEXT         NULL,
  created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_vehicles_garage (garage_id),
  KEY idx_vehicles_customer (customer_id),
  KEY idx_vehicles_plate (plate_no),
  KEY idx_vehicles_vin (vin),
  CONSTRAINT fk_vehicles_garage FOREIGN KEY (garage_id)
    REFERENCES garages (id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_vehicles_customer FOREIGN KEY (customer_id)
    REFERENCES customers (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  garage_id    INT UNSIGNED NOT NULL,
  order_no     VARCHAR(40)  NOT NULL,
  customer_id  INT UNSIGNED NOT NULL,
  vehicle_id   INT UNSIGNED NOT NULL,
  service_date DATE         NOT NULL,
  mileage_in   INT UNSIGNED NULL,
  complaint    TEXT         NULL,
  diagnosis    TEXT         NULL,
  mechanic     VARCHAR(100) NOT NULL DEFAULT '',
  status       ENUM('pending','in_progress','completed','cancelled') NOT NULL DEFAULT 'pending',
  discount     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  tax_rate     DECIMAL(5,2)  NOT NULL DEFAULT 7.00,
  notes        TEXT         NULL,
  created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_orders_garage_order_no (garage_id, order_no),
  KEY idx_orders_garage (garage_id),
  KEY idx_orders_service_date (service_date),
  KEY idx_orders_customer (customer_id),
  KEY idx_orders_vehicle (vehicle_id),
  KEY idx_orders_status (status),
  CONSTRAINT fk_orders_garage FOREIGN KEY (garage_id)
    REFERENCES garages (id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id)
    REFERENCES customers (id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_orders_vehicle FOREIGN KEY (vehicle_id)
    REFERENCES vehicles (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id    INT UNSIGNED NOT NULL,
  item_type   ENUM('labor','part') NOT NULL DEFAULT 'labor',
  description VARCHAR(255) NOT NULL,
  quantity    DECIMAL(10,2) NOT NULL DEFAULT 1.00,
  unit_price  DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  sort_order  INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_items_order (order_id),
  CONSTRAINT fk_items_order FOREIGN KEY (order_id)
    REFERENCES orders (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id   INT UNSIGNED NOT NULL,
  paid_at    DATE         NOT NULL,
  amount     DECIMAL(12,2) NOT NULL,
  method     ENUM('cash','transfer','card','other') NOT NULL DEFAULT 'cash',
  reference  VARCHAR(100) NOT NULL DEFAULT '',
  note       VARCHAR(255) NOT NULL DEFAULT '',
  created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_payments_order (order_id),
  KEY idx_payments_paid_at (paid_at),
  CONSTRAINT fk_payments_order FOREIGN KEY (order_id)
    REFERENCES orders (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS garage_bills (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  garage_id      INT UNSIGNED NOT NULL,
  expires_on     DATE         NOT NULL,
  file_path      VARCHAR(255) NOT NULL,
  original_name  VARCHAR(255) NOT NULL,
  mime_type      VARCHAR(100) NOT NULL,
  file_size      INT UNSIGNED NOT NULL,
  file_sha256    CHAR(64)     NOT NULL,
  note           VARCHAR(500) NOT NULL DEFAULT '',
  uploaded_by    INT UNSIGNED NOT NULL,
  created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_bills_garage (garage_id),
  KEY idx_bills_created (created_at),
  CONSTRAINT fk_bills_garage FOREIGN KEY (garage_id)
    REFERENCES garages (id) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_bills_uploaded_by FOREIGN KEY (uploaded_by)
    REFERENCES users (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_log (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  recipient   VARCHAR(500) NOT NULL,
  subject     VARCHAR(255) NOT NULL,
  body        MEDIUMTEXT   NOT NULL,
  mail_driver VARCHAR(20)  NOT NULL,
  status      ENUM('sent','logged','failed') NOT NULL,
  error       TEXT         NULL,
  created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_email_created (created_at),
  KEY idx_email_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default local garage, administrator and manager accounts.
-- Change these passwords after the first sign-in (Account page).
INSERT INTO garages (id, name, phone, email, address, verified_at, expires_at) VALUES
  (1, 'PowerGarage', '', 'manager@powergarage.local', '', NOW(), DATE_ADD(CURDATE(), INTERVAL 30 DAY))
ON DUPLICATE KEY UPDATE id = id;

INSERT INTO users (id, garage_id, name, email, password_hash, role, is_active, email_verified_at) VALUES
  (1, NULL, 'PowerGarage Administrator', 'admin@powergarage.local',
   '$2y$12$ytOvoa0artPKf.cR0Xnf7ObcOf7Dn0gC0kdDyy3b8dNF3XMQ.l1NC', 'administrator', 1, NOW()),
  (2, 1, 'PowerGarage Manager', 'manager@powergarage.local',
   '$2y$12$xz8Hp9LQLnsW0pOJ8A.jOuKAV/let8UUYjPP6n65x4LJa9DGOiEj2', 'manager', 1, NOW())
ON DUPLICATE KEY UPDATE id = id;

INSERT INTO settings (garage_id, skey, svalue) VALUES
  (1, 'business_name', 'PowerGarage'),
  (1, 'business_address', ''),
  (1, 'business_phone', ''),
  (1, 'business_email', ''),
  (1, 'tax_id', ''),
  (1, 'invoice_prefix', 'PG'),
  (1, 'tax_rate', '7'),
  (1, 'currency_symbol', '฿'),
  (1, 'invoice_footer', 'Thank you for choosing PowerGarage. Please keep this invoice for your records.'),
  (1, 'default_paper', 'A4')
ON DUPLICATE KEY UPDATE svalue = svalue;
