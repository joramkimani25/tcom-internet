CREATE TABLE IF NOT EXISTS plan_pricing (
  id INT AUTO_INCREMENT PRIMARY KEY,
  monthly_price DECIMAL(10,2) NOT NULL UNIQUE,
  weekly_price DECIMAL(10,2) NOT NULL,
  bi_weekly_price DECIMAL(10,2) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

INSERT INTO plan_pricing (monthly_price, weekly_price, bi_weekly_price) VALUES
  (500, 145, 265),
  (1500, 395, 765),
  (2000, 515, 1015),
  (2400, 615, 1215),
  (2500, 640, 1265),
  (2800, 715, 1415),
  (3200, 815, 1615),
  (4000, 1015, 2015),
  (5000, 1265, 2515),
  (7000, 1765, 3515),
  (22000, 5515, 11015)
ON DUPLICATE KEY UPDATE weekly_price=VALUES(weekly_price), bi_weekly_price=VALUES(bi_weekly_price);
