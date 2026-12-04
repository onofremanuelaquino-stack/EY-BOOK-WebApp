-- Camera Rental database
CREATE DATABASE IF NOT EXISTS camera_rental CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE camera_rental;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('customer','admin') NOT NULL DEFAULT 'customer',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS cameras (
  id INT AUTO_INCREMENT PRIMARY KEY,
  brand VARCHAR(60) NOT NULL,
  model VARCHAR(100) NOT NULL,
  category ENUM('DSLR','Mirrorless','Action','Film','Cinema','Lens','Drone') NOT NULL,
  description TEXT,
  daily_rate DECIMAL(10,2) NOT NULL,
  stock INT NOT NULL DEFAULT 1,
  image VARCHAR(255) DEFAULT NULL
);

CREATE TABLE IF NOT EXISTS rentals (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  camera_id INT NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  total DECIMAL(10,2) NOT NULL,
  status ENUM('pending','approved','out','returned','cancelled') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (camera_id) REFERENCES cameras(id) ON DELETE CASCADE
);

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
