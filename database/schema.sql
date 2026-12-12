-- =====================================================
-- EyBook / EY Cameras: MERGED schema
-- Base = groupmate's tables (users, cameras, rentals) with their
-- column names untouched. Everything new is ADDED, with defaults,
-- so their existing INSERT/SELECT queries keep working.
--
-- HOW TO USE
--   Fresh start (everyone does this once after this merge):
--     phpMyAdmin -> drop the old database(s) -> Import this file.
--   Re-importing into an existing database will NOT change tables that
--   already exist. If you change this file later, drop and re-import,
--   or run the matching ALTER TABLE by hand.
--
-- All ids are plain INT (not UNSIGNED) to match the original tables,
-- otherwise foreign keys fail.
-- =====================================================

CREATE DATABASE IF NOT EXISTS camera_rental CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE camera_rental;

-- -----------------------------------------------------
-- USERS  (original: id, name, email, password_hash, role, created_at)
-- Added: phone, profile photo, ID verification status, password reset
-- Signup form has First/Last name: store them joined in `name`.
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('customer','admin') NOT NULL DEFAULT 'customer',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  -- new
  phone VARCHAR(20) NULL,
  profile_photo VARCHAR(255) NULL,
  id_status ENUM('unverified','pending','verified','rejected') NOT NULL DEFAULT 'unverified',
  reset_token VARCHAR(64) NULL,
  reset_expires DATETIME NULL
);

-- -----------------------------------------------------
-- CAMERAS  (original columns untouched)
-- `stock` now means TOTAL units the shop owns of this model.
-- Units free on given dates = stock - units reserved on those dates
-- (see the availability query at the bottom).
-- Added: 'Compact' category (the Sony Cyber-Shots), AR model, active flag.
-- If a camera has no rows in camera_rates, use daily_rate.
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS cameras (
  id INT AUTO_INCREMENT PRIMARY KEY,
  brand VARCHAR(60) NOT NULL,
  model VARCHAR(100) NOT NULL,
  category ENUM('DSLR','Mirrorless','Action','Film','Cinema','Lens','Drone','Compact') NOT NULL,
  description TEXT,
  daily_rate DECIMAL(10,2) NOT NULL,
  stock INT NOT NULL DEFAULT 1,
  image VARCHAR(255) DEFAULT NULL,
  -- new
  model_3d VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS camera_inclusions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  camera_id INT NOT NULL,
  item VARCHAR(150) NOT NULL,
  FOREIGN KEY (camera_id) REFERENCES cameras(id) ON DELETE CASCADE
);

-- Tiered price per day: 1-3 days = 350, 4-6 = 300, 7+ = 250 (max_days NULL = no limit)
CREATE TABLE IF NOT EXISTS camera_rates (
  id INT AUTO_INCREMENT PRIMARY KEY,
  camera_id INT NOT NULL,
  min_days INT NOT NULL,
  max_days INT NULL,
  rate_per_day DECIMAL(10,2) NOT NULL,
  FOREIGN KEY (camera_id) REFERENCES cameras(id) ON DELETE CASCADE
);

-- Physical units, one QR / RFID code each (IoT feature)
CREATE TABLE IF NOT EXISTS camera_units (
  id INT AUTO_INCREMENT PRIMARY KEY,
  camera_id INT NOT NULL,
  unit_code VARCHAR(40) NOT NULL UNIQUE,
  status ENUM('available','rented','maintenance') NOT NULL DEFAULT 'available',
  FOREIGN KEY (camera_id) REFERENCES cameras(id) ON DELETE CASCADE
);

-- -----------------------------------------------------
-- ID VERIFICATION
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS id_verifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  id_type VARCHAR(40) NOT NULL,
  id_photo VARCHAR(255) NOT NULL,
  ocr_text TEXT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  remarks VARCHAR(255) NULL,
  reviewed_by INT NULL,
  reviewed_at DATETIME NULL,
  submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
);

-- -----------------------------------------------------
-- RENTALS  (original: id, user_id, camera_id, start_date, end_date,
--           total, status, created_at)
--
-- Status flow, keeping their statuses and adding the paper's:
--   pending -> approved -> out (picked up = "Active") -> overdue
--           -> return_requested (customer pressed "Mark as returned",
--              waiting for admin inspection) -> returned (admin confirmed)
--   pending -> rejected     any time before pickup -> cancelled
--
-- Customer tabs:  Active = approved, out, overdue, return_requested
--                 Completed = returned      Cancelled = cancelled, rejected
--
-- All new columns have defaults or allow NULL, so the old
--   INSERT INTO rentals (user_id, camera_id, start_date, end_date, total)
-- still works.
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS rentals (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  camera_id INT NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  total DECIMAL(10,2) NOT NULL,
  status ENUM('pending','approved','out','overdue','return_requested',
              'returned','cancelled','rejected') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  -- new
  qty INT NOT NULL DEFAULT 1,
  unit_id INT NULL,
  pickup_time TIME NOT NULL DEFAULT '09:00:00',
  return_by DATETIME NULL,                 -- drives the countdown timer
  rental_days INT NOT NULL DEFAULT 1,
  rate_per_day DECIMAL(10,2) NULL,         -- tier rate applied when booked
  extra_hours INT NOT NULL DEFAULT 0,      -- extensions, +25/hr
  late_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
  admin_remarks VARCHAR(255) NULL,
  picked_up_at DATETIME NULL,
  return_requested_at DATETIME NULL,
  returned_at DATETIME NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (camera_id) REFERENCES cameras(id) ON DELETE CASCADE,
  FOREIGN KEY (unit_id) REFERENCES camera_units(id) ON DELETE SET NULL,
  INDEX idx_avail (camera_id, status, start_date, end_date),
  INDEX idx_user (user_id, status)
);

-- Add-ons (GDrive link +50 flat, extra hours +25 per hour)
CREATE TABLE IF NOT EXISTS addons (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  price DECIMAL(10,2) NOT NULL,
  price_type ENUM('flat','per_hour') NOT NULL DEFAULT 'flat',
  is_active TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS rental_addons (
  id INT AUTO_INCREMENT PRIMARY KEY,
  rental_id INT NOT NULL,
  addon_id INT NOT NULL,
  quantity INT NOT NULL DEFAULT 1,
  price DECIMAL(10,2) NOT NULL,            -- price snapshot
  FOREIGN KEY (rental_id) REFERENCES rentals(id) ON DELETE CASCADE,
  FOREIGN KEY (addon_id) REFERENCES addons(id) ON DELETE RESTRICT
);

-- 50% downpayment, balance, method, status
CREATE TABLE IF NOT EXISTS payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  rental_id INT NOT NULL,
  method ENUM('gcash','cash_on_pickup','bank_transfer') NOT NULL,
  total DECIMAL(10,2) NOT NULL,
  downpayment DECIMAL(10,2) NOT NULL,
  balance DECIMAL(10,2) NOT NULL,
  status ENUM('unpaid','downpayment_paid','paid','refunded') NOT NULL DEFAULT 'unpaid',
  reference_no VARCHAR(60) NULL,
  proof_photo VARCHAR(255) NULL,
  paid_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (rental_id) REFERENCES rentals(id) ON DELETE CASCADE
);

-- -----------------------------------------------------
-- MESSAGES, NOTIFICATIONS, REVIEWS, SETTINGS
-- notification type examples: new_message, rental_approved, return_confirmed,
--   overdue_alert, new_id_submission, new_booking_request
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  rental_id INT NULL,
  sender_id INT NOT NULL,
  receiver_id INT NOT NULL,
  body TEXT NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (rental_id) REFERENCES rentals(id) ON DELETE SET NULL,
  FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_chat (sender_id, receiver_id, created_at)
);

CREATE TABLE IF NOT EXISTS notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  type VARCHAR(40) NOT NULL,
  title VARCHAR(100) NOT NULL,
  body VARCHAR(255) NOT NULL,
  link VARCHAR(255) NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_notif (user_id, is_read, created_at)
);

-- One review per returned rental
CREATE TABLE IF NOT EXISTS reviews (
  id INT AUTO_INCREMENT PRIMARY KEY,
  rental_id INT NOT NULL UNIQUE,
  user_id INT NOT NULL,
  camera_id INT NOT NULL,
  rating TINYINT NOT NULL,
  comment TEXT NULL,
  photo VARCHAR(255) NULL,
  is_anonymous TINYINT(1) NOT NULL DEFAULT 0,
  sentiment VARCHAR(20) NULL,              -- optional: AI sentiment tag
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CHECK (rating BETWEEN 1 AND 5),
  FOREIGN KEY (rental_id) REFERENCES rentals(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (camera_id) REFERENCES cameras(id) ON DELETE CASCADE
);

-- Admin "Business & Rentals Rules"
CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(60) PRIMARY KEY,
  setting_value TEXT NOT NULL
);

-- -----------------------------------------------------
-- EMERGING TECH TABLES
-- Blockchain: hash-chained agreement ledger (tx_hash if also written to a testnet)
-- IoT: QR / RFID scan log for pickup and return
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS rental_ledger (
  id INT AUTO_INCREMENT PRIMARY KEY,
  rental_id INT NOT NULL,
  event VARCHAR(30) NOT NULL,              -- confirmed, picked_up, returned
  data_hash CHAR(64) NOT NULL,             -- SHA-256 of the agreement JSON
  prev_hash CHAR(64) NULL,
  tx_hash VARCHAR(80) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (rental_id) REFERENCES rentals(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS iot_scans (
  id INT AUTO_INCREMENT PRIMARY KEY,
  unit_code VARCHAR(40) NOT NULL,
  rental_id INT NULL,
  action ENUM('pickup','return') NOT NULL,
  source ENUM('qr','rfid','manual') NOT NULL DEFAULT 'qr',
  device VARCHAR(60) NULL,
  scanned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (rental_id) REFERENCES rentals(id) ON DELETE SET NULL
);

-- =====================================================
-- SEED DATA
-- =====================================================

-- Groupmate's original cameras (unchanged)
INSERT INTO cameras (brand, model, category, description, daily_rate, stock) VALUES
('Canon','EOS R6 Mark II','Mirrorless','24MP full-frame, great low light and autofocus. Ideal for weddings and events.',1800,2),
('Sony','A7 IV','Mirrorless','33MP full-frame hybrid for photo and 4K60 video.',2000,2),
('Fujifilm','X-T5','Mirrorless','40MP APS-C with film simulations. Great for travel and street.',1500,1),
('Nikon','D850','DSLR','45MP full-frame DSLR for landscapes and studio work.',1600,1),
('Canon','EOS 90D','DSLR','32MP APS-C, beginner friendly, good for sports and wildlife.',900,3),
('GoPro','HERO12 Black','Action','Waterproof 5.3K action cam for adventure and vlogging.',700,4),
('DJI','Mini 4 Pro','Drone','Under-249g drone with 4K HDR and obstacle avoidance.',2200,1),
('Sony','FE 24-70mm f/2.8 GM II','Lens','Pro standard zoom for Sony E-mount.',1200,2),
('Blackmagic','Pocket Cinema 6K G2','Cinema','6K cinema camera with BRAW recording for filmmakers.',2500,1),
('Canon','AE-1 Program','Film','Classic 35mm film SLR. Film rolls not included.',500,2);

-- EY Cameras' real inventory from the paper (daily_rate = first tier)
INSERT INTO cameras (brand, model, category, description, daily_rate, stock) VALUES
('Sony','Cyber-Shot DSC-W610','Compact','Compact point-and-shoot, easy for everyday photos.',350,2),
('Canon','EOS 600D DSLR','DSLR','Entry-level DSLR with kit lens and accessories.',350,2),
('Sony','Cyber-Shot DSC-S5000','Compact','Compact point-and-shoot, great for trips and events.',350,1),
('Nikon','D5300','DSLR','Beginner-friendly DSLR with a sharp 24MP sensor.',350,1);

SET @w610  = (SELECT id FROM cameras WHERE brand='Sony'  AND model='Cyber-Shot DSC-W610'  LIMIT 1);
SET @c600d = (SELECT id FROM cameras WHERE brand='Canon' AND model='EOS 600D DSLR'        LIMIT 1);
SET @s5000 = (SELECT id FROM cameras WHERE brand='Sony'  AND model='Cyber-Shot DSC-S5000' LIMIT 1);
SET @d5300 = (SELECT id FROM cameras WHERE brand='Nikon' AND model='D5300'                LIMIT 1);

INSERT INTO camera_inclusions (camera_id, item) VALUES
(@c600d,'Camera bag (box type)'),
(@c600d,'Camera lace'),
(@c600d,'Memory card / SD card (Kingston 64 GB)'),
(@c600d,'3 in 2 card reader (Type-C and iOS - TF, USB, SD)'),
(@c600d,'2 batteries with charger (Canon Battery Back LP-E8, 7.2V, 1120mAh)'),
(@c600d,'Lightning reflector');

INSERT INTO camera_rates (camera_id, min_days, max_days, rate_per_day) VALUES
(@c600d,1,3,350),(@c600d,4,6,300),(@c600d,7,NULL,250);

INSERT INTO camera_units (camera_id, unit_code) VALUES
(@w610,'EY-W610-01'),(@w610,'EY-W610-02'),
(@c600d,'EY-600D-01'),(@c600d,'EY-600D-02'),
(@s5000,'EY-S5000-01'),
(@d5300,'EY-D5300-01');

-- Demo photo (file lives in assets/img/cameras/; camera_img() prepends assets/img/)
UPDATE cameras SET image = 'cameras/canon_eos_600_d.png' WHERE id = @c600d;

INSERT INTO addons (name, price, price_type) VALUES
('GDrive Photo Link', 50, 'flat'),
('Extra hours', 25, 'per_hour');

INSERT INTO settings (setting_key, setting_value) VALUES
('pickup_start','08:00'),
('pickup_end','18:00'),
('downpayment_percent','50'),
('late_fee_per_hour','50'),
('security_deposit','0'),
('terms','Edit the Terms of Rental Service here.');

-- ADMIN ACCOUNT: register normally, then promote it:
--   UPDATE users SET role='admin', id_status='verified' WHERE email='you@email.com';

-- =====================================================
-- REFERENCE QUERIES
-- =====================================================

-- Units free for a camera over a date range (:camera, :start, :end).
-- Statuses that hold a unit: pending, approved, out, overdue, return_requested
-- (pending counts too, so nobody can overbook while a request waits for approval;
-- rejecting or cancelling frees the unit).
-- end_date is inclusive, so two ranges overlap when start <= other_end AND end >= other_start.
--
--   SELECT c.stock - COALESCE(SUM(r.qty), 0) AS available
--   FROM cameras c
--   LEFT JOIN rentals r
--     ON r.camera_id = c.id
--    AND r.status IN ('pending','approved','out','overdue','return_requested')
--    AND r.start_date <= :end
--    AND r.end_date   >= :start
--   WHERE c.id = :camera
--   GROUP BY c.id;
--
-- Book only if available >= requested qty. Run the check and the INSERT in one
-- transaction after SELECT ... FROM cameras WHERE id = :camera FOR UPDATE,
-- so two people can't grab the last unit at the same moment.
--
-- Tiered rate for N days:
--   SELECT rate_per_day FROM camera_rates
--   WHERE camera_id = :camera AND min_days <= :n AND (max_days IS NULL OR max_days >= :n)
--   LIMIT 1;      -- no row? use cameras.daily_rate

-- Failed logins, for the brute-force lock on pages/login.php (also auto-created by that page)
CREATE TABLE IF NOT EXISTS login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL,
  INDEX (ip, attempted_at),
  INDEX (email, attempted_at)
);

-- =====================================================
-- SHARED TEST ACCOUNTS (for the team; delete before going live)
--   Admin:    admin@admin.com       / admin12345
--   Customer: eybook.app@gmail.com  / x12345678   (ID already verified, receives real emails)
-- =====================================================
INSERT IGNORE INTO users (name, email, phone, password_hash, role, id_status) VALUES
('Admin', 'admin@admin.com', '09000000000', '$2y$10$WhPfmT7HVly8rNLW8uBHJOkyhP6kf91KfFO7prnktS9h6Fd50sD/G', 'admin', 'verified'),
('EyBook Test', 'eybook.app@gmail.com', '09123456789', '$2y$10$/.wkrJSLN5tkneidrEsCUeu4dpp56cJObYWJzUoj1dwghQN40stdC', 'customer', 'verified');
