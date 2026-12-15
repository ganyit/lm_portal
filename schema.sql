-- Database Schema & Seed Data for LM-Expenses-26-27
CREATE DATABASE IF NOT EXISTS `lm_school_26_27` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `lm_school_26_27`;

-- 1. Expense Categories
CREATE TABLE IF NOT EXISTS `expense_categories` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `s_no` INT NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `is_salary_sync` TINYINT(1) DEFAULT 0,
  `created_by` VARCHAR(100) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_by` VARCHAR(100) DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB;

-- 2. Monthly Expenses (Apr-26 to Mar-27)
CREATE TABLE IF NOT EXISTS `monthly_expenses` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `category_id` INT NOT NULL,
  `month_code` VARCHAR(10) NOT NULL, -- Apr-26 .. Mar-27
  `amount` DECIMAL(12,2) DEFAULT 0.00,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` VARCHAR(100) DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_by` VARCHAR(100) DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  UNIQUE KEY `uniq_cat_month` (`category_id`, `month_code`),
  FOREIGN KEY (`category_id`) REFERENCES `expense_categories`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3. Teachers / Staff
CREATE TABLE IF NOT EXISTS `teachers` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `s_no` INT NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `status` ENUM('Active','Inactive') DEFAULT 'Active'
) ENGINE=InnoDB;

-- 4. Teacher Monthly Salaries
CREATE TABLE IF NOT EXISTS `teacher_salaries` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `teacher_id` INT NOT NULL,
  `month_code` VARCHAR(10) NOT NULL,
  `amount` DECIMAL(10,2) DEFAULT 0.00,
  UNIQUE KEY `uniq_teacher_month` (`teacher_id`, `month_code`),
  FOREIGN KEY (`teacher_id`) REFERENCES `teachers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 5. Students & Fee Ledger
CREATE TABLE IF NOT EXISTS `students` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `s_no` INT NOT NULL,
  `student_name` VARCHAR(150) NOT NULL,
  `class_name` VARCHAR(30) NOT NULL,
  `agreed_fee` DECIMAL(10,2) DEFAULT 0.00,
  `term1` DECIMAL(10,2) DEFAULT 0.00,
  `term2` DECIMAL(10,2) DEFAULT 0.00,
  `term3` DECIMAL(10,2) DEFAULT 0.00,
  `franchisee_fee` DECIMAL(10,2) DEFAULT 0.00,
  `created_by` VARCHAR(100) DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_by` VARCHAR(100) DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB;

-- 6. Misc Budgets & Reference Rates
CREATE TABLE IF NOT EXISTS `misc_items` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `section` ENUM('Recurring','Planned Budget') NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `amount` DECIMAL(12,2) DEFAULT 0.00,
  `frequency` VARCHAR(50) DEFAULT 'yearly',
  `remarks` VARCHAR(255) DEFAULT NULL
) ENGINE=InnoDB;

-- 7. Financial Summary Overrides / Loans
CREATE TABLE IF NOT EXISTS `financial_notes` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `label` VARCHAR(100) NOT NULL UNIQUE,
  `amount` DECIMAL(12,2) DEFAULT 0.00,
  `note` VARCHAR(255) DEFAULT NULL
) ENGINE=InnoDB;

-- Seed Expense Categories (Exact 18 rows from Expenses tab)
INSERT INTO `expense_categories` (`id`, `s_no`, `name`, `is_salary_sync`) VALUES
(1, 1, 'Rent', 0),
(2, 2, 'Teachers Salary', 1),
(3, 3, 'Grocery', 0),
(4, 4, 'Stationery', 0),
(5, 5, 'Mobile & Broadband', 0),
(6, 6, 'PTM Expenses', 0),
(7, 7, 'Event Celebration', 0),
(8, 8, 'Maintenance works', 0),
(9, 9, 'EB', 0),
(10, 10, 'Advertisements', 0),
(11, 11, 'Training Transportation Expenses', 0),
(12, 12, 'Social Media Ads Subscription', 0),
(13, 13, 'Bloom Tam & kit', 0),
(14, 14, 'Painting', 0),
(15, 15, 'Last year Debt', 0),
(16, 16, 'Laptop for annexure', 0),
(17, 17, 'Sports Day Expenses', 0),
(18, 18, 'Annual Day expenses', 0);

-- Seed Monthly Expenses (Apr-26 to Dec-26 from Spreadsheet)
INSERT INTO `monthly_expenses` (`category_id`, `month_code`, `amount`) VALUES
-- Rent
(1,'Apr-26',110000),(1,'May-26',110000),(1,'Jun-26',110000),(1,'Jul-26',110000),(1,'Aug-26',110000),(1,'Sep-26',110000),(1,'Oct-26',110000),(1,'Nov-26',110000),
-- Teachers Salary
(2,'Apr-26',197886),(2,'May-26',197000),(2,'Jun-26',186500),(2,'Jul-26',243000),(2,'Aug-26',266000),(2,'Sep-26',266000),(2,'Oct-26',266000),(2,'Nov-26',287000),
-- Grocery
(3,'Apr-26',3700),(3,'May-26',5500),(3,'Jun-26',5000),(3,'Jul-26',5000),(3,'Aug-26',5000),(3,'Sep-26',7000),(3,'Oct-26',6000),(3,'Nov-26',13000),
-- Stationery
(4,'Apr-26',74300),(4,'May-26',3000),(4,'Jun-26',1500),(4,'Jul-26',25000),(4,'Aug-26',1900),(4,'Sep-26',12000),(4,'Nov-26',8500),
-- Mobile & Broadband
(5,'Apr-26',2000),(5,'May-26',3000),(5,'Jun-26',3000),(5,'Jul-26',3000),(5,'Aug-26',3000),(5,'Sep-26',3000),(5,'Oct-26',3000),(5,'Nov-26',3000),
-- PTM
(6,'Jul-26',2000),(6,'Sep-26',1000),(6,'Nov-26',1000),
-- Event Celebration
(7,'Jun-26',30000),(7,'Aug-26',4500),(7,'Sep-26',40000),(7,'Oct-26',7000),(7,'Nov-26',31000),
-- Maintenance works
(8,'May-26',98000),(8,'Jun-26',1500),(8,'Jul-26',3500),(8,'Aug-26',9000),(8,'Sep-26',14000),(8,'Nov-26',21500),
-- EB
(9,'Apr-26',27100),(9,'Jun-26',45000),(9,'Aug-26',46107),(9,'Oct-26',34000),(9,'Dec-26',32500),
-- Advertisements
(10,'Apr-26',13000),(10,'Sep-26',2000),(10,'Dec-26',1000),
-- Training Transportation
(11,'Oct-26',3000),(11,'Nov-26',34100),
-- Social Media Ads
(12,'Apr-26',32000),(12,'Jul-26',6000),
-- Bloom Tam & kit
(13,'Apr-26',72000),
-- Painting
(14,'Apr-26',32000),
-- Last year Debt
(15,'Apr-26',750000),
-- Laptop for annexure
(16,'Jun-26',45000),
-- Sports Day
(17,'Dec-26',14000);

-- Seed 40 Teachers from Teachers Salary tab
INSERT INTO `teachers` (`id`, `s_no`, `name`, `status`) VALUES
(1,1,'Ramya','Active'),(2,2,'Priyalakshmi','Inactive'),(3,3,'Saradha','Active'),(4,4,'Srinidhi','Inactive'),
(5,5,'Hema','Inactive'),(6,6,'Meenakshi','Active'),(7,7,'Divalakshmi','Active'),(8,8,'Thivya','Active'),
(9,9,'Nancy','Active'),(10,10,'Sneha','Active'),(11,11,'Priya','Active'),(12,12,'Sasikala','Active'),
(13,13,'Pavithra','Inactive'),(14,14,'Preethika','Active'),(15,15,'Dharani','Active'),(16,16,'Dilsath','Active'),
(17,17,'AnnaLakshmi','Active'),(18,18,'Thoufiqua','Active'),(19,19,'Revathy','Active'),(20,20,'Rudra','Active'),
(21,21,'Asha','Active'),(22,22,'Dhana','Active'),(23,23,'Prema','Active'),(24,24,'Maragadham','Active'),
(25,25,'Santhanam','Active'),(26,26,'Sarawathi','Active'),(27,27,'Selvi','Inactive'),(28,28,'Parameswari','Inactive'),
(29,29,'Kupu','Active'),(30,30,'Indra','Active'),(31,31,'Yasmin','Active'),(32,32,'Poornima','Active'),
(33,33,'Maheswari','Active'),(34,34,'Devi','Active'),(35,35,'Kalai','Active'),(36,36,'Saranya','Active'),
(37,37,'Tamilarasi','Inactive'),(38,38,'Sangeetha','Active'),(39,39,'Pavithra (2)','Active'),(40,40,'Dineswari','Active');

-- Seed Teacher Salaries (Apr-26 to Nov-26)
INSERT INTO `teacher_salaries` (`teacher_id`, `month_code`, `amount`) VALUES
(1,'Apr-26',10750),(1,'May-26',13000),(1,'Jun-26',15000),(1,'Jul-26',15000),(1,'Aug-26',15000),(1,'Sep-26',15000),(1,'Oct-26',15000),(1,'Nov-26',15000),
(2,'Apr-26',5379),
(3,'Apr-26',9000),(3,'May-26',9000),(3,'Jun-26',10000),(3,'Jul-26',10000),(3,'Aug-26',10000),(3,'Sep-26',10000),(3,'Oct-26',10000),(3,'Nov-26',10000),
(4,'Apr-26',5600),
(5,'Apr-26',8000),(5,'May-26',8000),
(6,'Apr-26',9500),(6,'May-26',9500),(6,'Jun-26',10500),(6,'Jul-26',10500),(6,'Aug-26',10500),(6,'Sep-26',10500),(6,'Oct-26',10500),(6,'Nov-26',10500),
(7,'Apr-26',8000),(7,'May-26',8000),(7,'Jun-26',10000),(7,'Jul-26',10000),(7,'Aug-26',10000),(7,'Sep-26',10000),(7,'Oct-26',10000),(7,'Nov-26',10000),
(8,'Apr-26',7500),(8,'May-26',7500),(8,'Jun-26',7500),(8,'Jul-26',8500),(8,'Aug-26',8500),(8,'Sep-26',8500),(8,'Oct-26',8500),(8,'Nov-26',8500),
(9,'Apr-26',1325),(9,'May-26',8000),(9,'Jun-26',9000),(9,'Jul-26',9000),(9,'Aug-26',9000),(9,'Sep-26',9000),(9,'Oct-26',9000),(9,'Nov-26',9000),
(10,'Apr-26',8000),(10,'May-26',8000),(10,'Jun-26',11000),(10,'Jul-26',11000),(10,'Aug-26',11000),(10,'Sep-26',11000),(10,'Oct-26',11000),(10,'Nov-26',9000),
(11,'Apr-26',8000),(11,'May-26',8000),(11,'Jun-26',8000),(11,'Jul-26',8000),(11,'Aug-26',8000),(11,'Sep-26',8000),(11,'Oct-26',8000),(11,'Nov-26',8000),
(12,'Apr-26',7250),(12,'May-26',7000),(12,'Jun-26',8000),(12,'Jul-26',8000),(12,'Aug-26',8000),(12,'Sep-26',8000),(12,'Oct-26',8000),(12,'Nov-26',8000),
(13,'Apr-26',4332),(13,'May-26',5000),
(14,'Jul-26',9000),(14,'Aug-26',9000),(14,'Sep-26',9000),(14,'Oct-26',9000),
(15,'Jul-26',8000),(15,'Aug-26',8000),(15,'Sep-26',8000),(15,'Oct-26',8000),(15,'Nov-26',8000),
(16,'Jul-26',8000),(16,'Aug-26',8000),(16,'Sep-26',8000),(16,'Oct-26',8000),(16,'Nov-26',8000),
(17,'Jul-26',9000),(17,'Aug-26',9000),(17,'Sep-26',9000),(17,'Oct-26',9000),(17,'Nov-26',9000),
(18,'Aug-26',8000),(18,'Sep-26',8000),(18,'Oct-26',8000),(18,'Nov-26',8000),
(19,'Nov-26',9000),
(20,'Nov-26',8000),
(21,'Apr-26',8500),(21,'May-26',8500),(21,'Jun-26',9000),(21,'Jul-26',9500),(21,'Aug-26',9500),(21,'Sep-26',9500),(21,'Oct-26',9500),(21,'Nov-26',9500),
(22,'Apr-26',7200),(22,'May-26',7200),(22,'Jun-26',9000),(22,'Jul-26',9000),(22,'Aug-26',9000),(22,'Sep-26',9000),(22,'Oct-26',9000),(22,'Nov-26',9000),
(23,'Apr-26',6750),(23,'May-26',7500),(23,'Jun-26',8500),(23,'Jul-26',8500),(23,'Aug-26',8500),(23,'Sep-26',8500),(23,'Oct-26',8500),(23,'Nov-26',8500),
(24,'Apr-26',8000),(24,'May-26',8000),(24,'Jun-26',8500),(24,'Jul-26',9000),(24,'Aug-26',9000),(24,'Sep-26',9000),(24,'Oct-26',9000),(24,'Nov-26',9000),
(25,'Apr-26',6800),(25,'May-26',6800),(25,'Jun-26',7000),(25,'Jul-26',8000),(25,'Aug-26',8000),(25,'Sep-26',8000),(25,'Oct-26',8000),(25,'Nov-26',8000),
(26,'Apr-26',6000),(26,'May-26',6000),(26,'Jun-26',6500),(26,'Jul-26',7000),(26,'Aug-26',7000),(26,'Sep-26',7000),(26,'Oct-26',7000),(26,'Nov-26',7000),
(27,'Apr-26',6500),(27,'May-26',6500),
(28,'Apr-26',6000),(28,'May-26',6000),(28,'Jun-26',6000),(28,'Jul-26',6000),
(29,'Apr-26',6000),(29,'May-26',6000),(29,'Jun-26',6000),(29,'Jul-26',6000),(29,'Aug-26',6000),(29,'Sep-26',6000),(29,'Oct-26',6000),(29,'Nov-26',6000),
(30,'Apr-26',7000),(30,'May-26',7000),(30,'Jun-26',7000),(30,'Jul-26',7000),(30,'Aug-26',7000),(30,'Sep-26',7000),(30,'Oct-26',7000),(30,'Nov-26',7000),
(31,'Jul-26',7000),(31,'Aug-26',7000),(31,'Sep-26',7000),(31,'Oct-26',7000),(31,'Nov-26',7000),
(32,'Aug-26',7000),(32,'Sep-26',7000),(32,'Oct-26',7000),(32,'Nov-26',7000),
(33,'Jul-26',6000),(33,'Aug-26',6000),(33,'Sep-26',6000),(33,'Oct-26',6000),(33,'Nov-26',6000),
(34,'Jul-26',6000),(34,'Aug-26',6000),(34,'Sep-26',6000),(34,'Oct-26',6000),(34,'Nov-26',6000),
(35,'Aug-26',7000),(35,'Sep-26',7000),(35,'Oct-26',7000),(35,'Nov-26',7000),
(36,'Aug-26',7000),(36,'Sep-26',7000),(36,'Oct-26',7000),(36,'Nov-26',7000),
(37,'Apr-26',6500),(37,'May-26',6500),
(38,'Nov-26',7500),
(39,'Nov-26',7500),
(40,'Apr-26',30000),(40,'May-26',30000),(40,'Jun-26',30000),(40,'Jul-26',30000),(40,'Aug-26',30000),(40,'Sep-26',30000),(40,'Oct-26',30000),(40,'Nov-26',30000);

-- Seed Sample Students (DR & EW-A; use import_csv.php to load all 250+ rows)
INSERT INTO `students` (`s_no`, `student_name`, `class_name`, `agreed_fee`, `term1`, `term2`, `term3`, `franchisee_fee`) VALUES
(1,'Riya Saravanan','DR',57000,33800,11700,11500,16000),
(2,'Pragathi','DR',56500,37700,11800,7000,16000),
(3,'Adhiran','DR',57000,33800,11700,11500,16000),
(4,'Krithik Aryav','DR',57000,33800,11700,0,16000),
(5,'Hemamalini','DR',57000,30000,15000,0,16000),
(6,'Devarakshitha','DR',57000,33500,11700,11800,16000),
(7,'Khateejah','DR',36800,33800,3000,0,16000),
(8,'Ziya','DR',57000,33800,11700,11500,16000),
(9,'Magizhnilavan','DR',57000,33800,11700,11500,16000),
(10,'Roshvika','DR',57000,33800,11700,0,16000),
(1,'Sai Mathangi','EW-A',40000,25000,15000,0,17500),
(2,'Nadhi','EW-A',60000,37200,11800,11000,17500),
(3,'Riya','EW-A',60000,37200,11800,0,17500),
(4,'Shriya','EW-A',58000,37200,11800,0,17500),
(5,'Theeran','EW-A',58000,37200,11800,0,17500),
(6,'Aadhavan','EW-A',58000,37200,11800,0,17500),
(7,'Srinila','EW-A',58000,37200,12800,10000,17500),
(8,'Moshik','EW-A',58000,37500,11800,0,17500);

-- Seed Misc Expenses & Planned Budgets
INSERT INTO `misc_items` (`section`, `title`, `amount`, `frequency`, `remarks`) VALUES
('Recurring','Rent',60000,'monthly','Main building rent (referenced in Expense sheet)'),
('Recurring','Annexure Rent',50000,'monthly','Annexure rent (referenced in Expense sheet)'),
('Recurring','EB',15000,'monthly','Estimated monthly electricity'),
('Recurring','Grocery for school (tea, milk, toiletry, stationery)',8000,'monthly','Baseline monthly petty supplies'),
('Recurring','Payment to water tank due to water shortage',10000,'yearly','Seasonal water tanker allocation'),
('Recurring','PTM (chair and water expenses)',25000,'yearly','Parent-teacher meeting logistics'),
('Recurring','Events (Pongal, Diwali celebrations)',50000,'yearly','Festival celebrations'),
('Planned Budget','Annual Day',300000,'yearly','3 Lakhs planned budget'),
('Planned Budget','Sports Day',100000,'yearly','1 Lakh planned budget'),
('Planned Budget','Activities & Celebration',75000,'yearly','0.75 Lakh planned budget'),
('Planned Budget','Painting',100000,'yearly','1 Lakh planned budget'),
('Planned Budget','STEM Lab',150000,'yearly','1.5 Lakhs planned budget'),
('Planned Budget','Franchisee Fee Allocation',250000,'yearly','2.5 Lakhs misc allocation'),
('Planned Budget','TV, Speaker, Toys',50000,'yearly','50k classroom equipment'),
('Planned Budget','Flooring and AV hall set up',75000,'yearly','AV hall infrastructure'),
('Planned Budget','Advertising',100000,'yearly','1 Lakh annual marketing');

-- Seed Extra Financial Notes (Loans & Summer Income)
INSERT INTO `financial_notes` (`label`, `amount`, `note`) VALUES
('Summer Class Income', 70000, 'Additional non-term income'),
('Caretakers Loan', 50000, 'Outstanding loan note'),
('Vishal Loan', 220000, '2.2 Lakh loan note');

-- 8. Portal Users & Page-Level Access Control
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(100) NOT NULL UNIQUE,
  `full_name` VARCHAR(150) NOT NULL DEFAULT '',
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'user') NOT NULL DEFAULT 'user',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `user_permissions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `page_key` VARCHAR(50) NOT NULL,
  UNIQUE KEY `uniq_user_page` (`user_id`, `page_key`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Default Admin User (username: admin / password: admin)
INSERT INTO `users` (`id`, `username`, `full_name`, `password_hash`, `role`, `is_active`) VALUES
(1, 'admin', 'Administrator', '$2y$10$NRIskpk1vmBLrZjhyVZLRu3VdEX8lCWnd3SPaNPAkYEzWsccAMEAq', 'admin', 1);

INSERT INTO `user_permissions` (`user_id`, `page_key`) VALUES
(1, 'index.php'),
(1, 'expenses.php'),
(1, 'salaries.php'),
(1, 'fees.php'),
(1, 'defaulters.php'),
(1, 'misc.php'),
(1, 'import_csv.php'),
(1, 'users.php');

-- 9. Per-Cell Expense Comments
CREATE TABLE IF NOT EXISTS `expense_comments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `academic_year` VARCHAR(20) NOT NULL DEFAULT '26-27',
  `category_id` INT NOT NULL,
  `month_code` VARCHAR(10) NOT NULL,
  `comment_text` TEXT NOT NULL,
  `created_by` VARCHAR(100) NOT NULL DEFAULT '',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_exp_comment_lookup` (`academic_year`, `category_id`, `month_code`),
  FOREIGN KEY (`category_id`) REFERENCES `expense_categories`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 10. Row-Level Audit Trail (Expenses & Student Fees)
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `academic_year` VARCHAR(20) NOT NULL DEFAULT '26-27',
  `entity_type` VARCHAR(40) NOT NULL,
  `entity_id` INT NOT NULL,
  `action_type` VARCHAR(20) NOT NULL,
  `details` TEXT NOT NULL,
  `performed_by` VARCHAR(100) NOT NULL DEFAULT '',
  `performed_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_audit_lookup` (`entity_type`, `entity_id`, `academic_year`)
) ENGINE=InnoDB;
