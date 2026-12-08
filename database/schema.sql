-- =====================================================
-- EyBook (EY Cameras) database schema
-- MySQL / MariaDB (XAMPP). Import via phpMyAdmin.
-- Charset: utf8mb4
-- =====================================================

CREATE DATABASE IF NOT EXISTS eybook
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE eybook;

-- NOTE: on a shared host you usually can't create databases here.
-- Create the DB in the control panel, remove the two lines above, then import.

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS iot_scans, booking_ledger, settings, reviews, notifications,
  messages, payments, booking_addons, bookings, addons, camera_units,
  camera_rates, camera_inclusions, cameras, id_verifications, users;
SET FOREIGN_KEY_CHECKS = 1;

-- -----------------------------------------------------
-- USERS (customers and admins)
-- -----------------------------------------------------
CREATE TABLE users (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  first_name     VARCHAR(60)  NOT NULL,
  last_name      VARCHAR(60)  NOT NULL,
  email          VARCHAR(120) NOT NULL UNIQUE,
  phone          VARCHAR(20)  NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  role           ENUM('customer','admin') NOT NULL DEFAULT 'customer',
  profile_photo  VARCHAR(255) NULL,
  id_status      ENUM('unverified','pending','verified','rejected') NOT NULL DEFAULT 'unverified',
  reset_token    VARCHAR(64)  NULL,
  reset_expires  DATETIME     NULL,
  created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- -----------------------------------------------------
-- ID VERIFICATION (customer uploads, admin reviews)
-- -----------------------------------------------------
CREATE TABLE id_verifications (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED NOT NULL,
  id_type       VARCHAR(40)  NOT NULL,            -- Driver's License, Student ID, etc.
  id_photo      VARCHAR(255) NOT NULL,
  ocr_text      TEXT NULL,                        -- optional: AI/Tesseract extracted text
  status        ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  remarks       VARCHAR(255) NULL,
  reviewed_by   INT UNSIGNED NULL,
  reviewed_at   DATETIME NULL,
  submitted_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id)     REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- -----------------------------------------------------
-- CAMERAS (the catalog / "Manage Services")
-- quantity = how many units the shop owns of this model
-- -----------------------------------------------------
CREATE TABLE cameras (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(120) NOT NULL,
  brand        VARCHAR(60)  NULL,
  description  TEXT NULL,
  image        VARCHAR(255) NULL,
  model_3d     VARCHAR(255) NULL,                 -- .glb path for AR viewer
  quantity     INT UNSIGNED NOT NULL DEFAULT 1,
  is_active    TINYINT(1) NOT NULL DEFAULT 1,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE camera_inclusions (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  camera_id  INT UNSIGNED NOT NULL,
  item       VARCHAR(150) NOT NULL,               -- "Camera bag", "Memory card 64GB"
  FOREIGN KEY (camera_id) REFERENCES cameras(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Tiered daily rates: 1-3 days = 350, 4-6 = 300, 7+ = 250 (max_days NULL = no limit)
CREATE TABLE camera_rates (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  camera_id     INT UNSIGNED NOT NULL,
  min_days      INT UNSIGNED NOT NULL,
  max_days      INT UNSIGNED NULL,
  rate_per_day  DECIMAL(10,2) NOT NULL,
  FOREIGN KEY (camera_id) REFERENCES cameras(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Physical units with their own QR / RFID code (IoT feature)
CREATE TABLE camera_units (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  camera_id  INT UNSIGNED NOT NULL,
  unit_code  VARCHAR(40) NOT NULL UNIQUE,         -- printed on QR, e.g. EY-600D-01
  status     ENUM('available','rented','maintenance') NOT NULL DEFAULT 'available',
  FOREIGN KEY (camera_id) REFERENCES cameras(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- -----------------------------------------------------
-- ADD-ONS (Google Drive link, extra hours...)
-- -----------------------------------------------------
CREATE TABLE addons (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(100) NOT NULL,
  price       DECIMAL(10,2) NOT NULL,
  price_type  ENUM('flat','per_hour') NOT NULL DEFAULT 'flat',
  is_active   TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- -----------------------------------------------------
-- BOOKINGS
-- status flow:
-- pending -> approved -> active -> (overdue) -> returned -> completed
--         \-> rejected          \-> cancelled
-- 'returned' = customer marked it, waiting for admin confirmation
-- -----------------------------------------------------
CREATE TABLE bookings (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id           INT UNSIGNED NOT NULL,
  camera_id         INT UNSIGNED NOT NULL,
  unit_id           INT UNSIGNED NULL,            -- assigned at pickup
  qty               INT UNSIGNED NOT NULL DEFAULT 1,
  start_date        DATE NOT NULL,
  end_date          DATE NOT NULL,                -- inclusive
  pickup_time       TIME NOT NULL,
  return_by         DATETIME NOT NULL,            -- drives the countdown timer
  rental_days       INT UNSIGNED NOT NULL,
  rate_per_day      DECIMAL(10,2) NOT NULL,       -- tier rate applied at booking time
  extra_hours       INT UNSIGNED NOT NULL DEFAULT 0,  -- extensions (+25/hr)
  late_fee          DECIMAL(10,2) NOT NULL DEFAULT 0,
  total_amount      DECIMAL(10,2) NOT NULL,
  status            ENUM('pending','approved','active','overdue','returned',
                         'completed','cancelled','rejected') NOT NULL DEFAULT 'pending',
  admin_remarks     VARCHAR(255) NULL,
  picked_up_at      DATETIME NULL,
  returned_marked_at    DATETIME NULL,            -- customer pressed "Mark as returned"
  returned_confirmed_at DATETIME NULL,            -- admin confirmed inspection
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id)   REFERENCES users(id)   ON DELETE CASCADE,
  FOREIGN KEY (camera_id) REFERENCES cameras(id) ON DELETE RESTRICT,
  FOREIGN KEY (unit_id)   REFERENCES camera_units(id) ON DELETE SET NULL,
  INDEX idx_avail (camera_id, status, start_date, end_date),
  INDEX idx_user (user_id, status)
) ENGINE=InnoDB;

CREATE TABLE booking_addons (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id  INT UNSIGNED NOT NULL,
  addon_id    INT UNSIGNED NOT NULL,
  quantity    INT UNSIGNED NOT NULL DEFAULT 1,    -- e.g. number of extra hours
  price       DECIMAL(10,2) NOT NULL,             -- price snapshot
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
  FOREIGN KEY (addon_id)   REFERENCES addons(id)   ON DELETE RESTRICT
) ENGINE=InnoDB;

-- -----------------------------------------------------
-- PAYMENTS (50% downpayment, balance, method, status)
-- -----------------------------------------------------
CREATE TABLE payments (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id    INT UNSIGNED NOT NULL,
  method        ENUM('gcash','cash_on_pickup','bank_transfer') NOT NULL,
  total         DECIMAL(10,2) NOT NULL,
  downpayment   DECIMAL(10,2) NOT NULL,
  balance       DECIMAL(10,2) NOT NULL,
  status        ENUM('unpaid','downpayment_paid','paid','refunded') NOT NULL DEFAULT 'unpaid',
  reference_no  VARCHAR(60) NULL,
  proof_photo   VARCHAR(255) NULL,
  paid_at       DATETIME NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- -----------------------------------------------------
-- MESSAGES (customer <-> admin chat, tied to a booking)
-- -----------------------------------------------------
CREATE TABLE messages (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id   INT UNSIGNED NULL,
  sender_id    INT UNSIGNED NOT NULL,
  receiver_id  INT UNSIGNED NOT NULL,
  body         TEXT NOT NULL,
  is_read      TINYINT(1) NOT NULL DEFAULT 0,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (booking_id)  REFERENCES bookings(id) ON DELETE SET NULL,
  FOREIGN KEY (sender_id)   REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_chat (sender_id, receiver_id, created_at)
) ENGINE=InnoDB;

-- -----------------------------------------------------
-- NOTIFICATIONS (the bell page, both roles)
-- type examples: new_message, rental_approved, return_confirmed,
--                overdue_alert, new_id_submission, new_booking_request
-- -----------------------------------------------------
CREATE TABLE notifications (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  type        VARCHAR(40)  NOT NULL,
  title       VARCHAR(100) NOT NULL,
  body        VARCHAR(255) NOT NULL,
  link        VARCHAR(255) NULL,                  -- page to open when clicked
  is_read     TINYINT(1) NOT NULL DEFAULT 0,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_notif (user_id, is_read, created_at)
) ENGINE=InnoDB;

-- -----------------------------------------------------
-- REVIEWS (one per completed booking)
-- -----------------------------------------------------
CREATE TABLE reviews (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id    INT UNSIGNED NOT NULL UNIQUE,
  user_id       INT UNSIGNED NOT NULL,
  camera_id     INT UNSIGNED NOT NULL,
  rating        TINYINT UNSIGNED NOT NULL,
  comment       TEXT NULL,
  photo         VARCHAR(255) NULL,
  is_anonymous  TINYINT(1) NOT NULL DEFAULT 0,
  sentiment     VARCHAR(20) NULL,                 -- optional: AI sentiment tag
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CHECK (rating BETWEEN 1 AND 5),
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE,
  FOREIGN KEY (camera_id)  REFERENCES cameras(id)  ON DELETE CASCADE
) ENGINE=InnoDB;

-- -----------------------------------------------------
-- BUSINESS SETTINGS (admin "Business & Rentals Rules")
-- -----------------------------------------------------
CREATE TABLE settings (
  setting_key    VARCHAR(60) PRIMARY KEY,
  setting_value  TEXT NOT NULL
) ENGINE=InnoDB;

-- -----------------------------------------------------
-- BLOCKCHAIN: hash-chained agreement ledger
-- each row stores the hash of the booking agreement plus the previous
-- row's hash; tx_hash is filled in if you also write to a testnet.
-- -----------------------------------------------------
CREATE TABLE booking_ledger (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id  INT UNSIGNED NOT NULL,
  event       VARCHAR(30) NOT NULL,               -- confirmed, picked_up, returned
  data_hash   CHAR(64) NOT NULL,                  -- SHA-256 of the agreement JSON
  prev_hash   CHAR(64) NULL,
  tx_hash     VARCHAR(80) NULL,                   -- testnet transaction hash
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- -----------------------------------------------------
-- IOT: QR / RFID scan log (pickup and return)
-- -----------------------------------------------------
CREATE TABLE iot_scans (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  unit_code   VARCHAR(40) NOT NULL,
  booking_id  INT UNSIGNED NULL,
  action      ENUM('pickup','return') NOT NULL,
  source      ENUM('qr','rfid','manual') NOT NULL DEFAULT 'qr',
  device      VARCHAR(60) NULL,                   -- e.g. esp32-kiosk-1
  scanned_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================================
-- SEED DATA
-- =====================================================

INSERT INTO settings (setting_key, setting_value) VALUES
  ('pickup_start',        '08:00'),
  ('pickup_end',          '18:00'),
  ('downpayment_percent', '50'),
  ('late_fee_per_hour',   '50'),
  ('security_deposit',    '0'),
  ('terms',               'Edit the Terms of Rental Service here.');

INSERT INTO addons (name, price, price_type) VALUES
  ('GDrive Photo Link',  50.00, 'flat'),
  ('Extra hours',        25.00, 'per_hour');

INSERT INTO cameras (name, brand, description, quantity) VALUES
  ('SONY Cyber-Shot DSC-W610', 'Sony',  'Compact point-and-shoot.', 2),
  ('CANON EOS 600D DSLR',      'Canon', 'Entry-level DSLR.',        2),
  ('SONY Cyber-Shot DSC-S5000','Sony',  'Compact point-and-shoot.', 1),
  ('NIKON D5300',              'Nikon', 'DSLR for beginners.',      1);

-- Example inclusions and tiered rates for camera 2 (Canon 600D)
INSERT INTO camera_inclusions (camera_id, item) VALUES
  (2, 'Camera bag (box type)'),
  (2, 'Camera lace'),
  (2, 'Memory card / SD card (Kingston 64 GB)'),
  (2, '3 in 2 card reader (Type-C and IOs - TF, USB, SD)'),
  (2, '2 batteries with charger'),
  (2, 'Lightning reflector');

INSERT INTO camera_rates (camera_id, min_days, max_days, rate_per_day) VALUES
  (2, 1, 3, 350.00),
  (2, 4, 6, 300.00),
  (2, 7, NULL, 250.00);

-- Physical units (one QR code each)
INSERT INTO camera_units (camera_id, unit_code) VALUES
  (1, 'EY-W610-01'), (1, 'EY-W610-02'),
  (2, 'EY-600D-01'), (2, 'EY-600D-02'),
  (3, 'EY-S5000-01'),
  (4, 'EY-D5300-01');

-- ADMIN ACCOUNT:
-- Don't insert a password here. Register a normal account through your
-- signup page, then promote it:
--   UPDATE users SET role = 'admin', id_status = 'verified' WHERE email = 'your@email.com';

-- =====================================================
-- REFERENCE QUERIES (for the booking and calendar members)
-- =====================================================

-- Units still free for a camera over a date range (:camera, :start, :end):
--   SELECT c.quantity - COALESCE(SUM(b.qty), 0) AS available
--   FROM cameras c
--   LEFT JOIN bookings b
--     ON b.camera_id = c.id
--    AND b.status IN ('approved','active','overdue','returned')
--    AND b.start_date <= :end
--    AND b.end_date   >= :start
--   WHERE c.id = :camera
--   GROUP BY c.id;
--
-- Booking is allowed only if available >= requested qty.
-- For the calendar, run this per day: a date is "reserved" when available = 0.
-- To avoid double booking from two people at once, wrap the check and the
-- INSERT in one transaction and lock the camera row (SELECT ... FOR UPDATE).
