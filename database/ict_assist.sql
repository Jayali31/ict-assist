-- =====================================================================
-- ICT Assist - MySQL / MariaDB database (XAMPP compatible)
-- Import via phpMyAdmin -> Import, or: mysql -u root < ict_assist.sql
-- Schema-only setup. Existing databases and records are not dropped or modified.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS ict_assist CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ict_assist;

-- ---------------------------------------------------------------------
-- Lookup tables
-- ---------------------------------------------------------------------
CREATE TABLE branches (
  id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE departments (
  id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE categories (
  id   TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(30) NOT NULL UNIQUE      -- Hardware | Network | Software | Telephone
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Users (employee / coordinator / staff)
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(100) NOT NULL,            -- display name e.g. A.M.Rathnasiri
  full_name     VARCHAR(150) NOT NULL,
  email         VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('employee','coordinator','staff','technician') NOT NULL DEFAULT 'employee',
  role_title    VARCHAR(100) NULL,
  department_id INT UNSIGNED NULL,
  branch_id     INT UNSIGNED NULL,
  phone         VARCHAR(30)  NULL,
  avatar        VARCHAR(5)   NULL,                -- initials e.g. AE
  profile_image VARCHAR(255) NULL,                -- uploaded profile picture path
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_users_dept   FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
  CONSTRAINT fk_users_branch FOREIGN KEY (branch_id)     REFERENCES branches(id)    ON DELETE SET NULL,
  INDEX idx_users_role (role)
) ENGINE=InnoDB;

-- Extra profile for field technicians (1:1 with users where role='staff')
CREATE TABLE technicians (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id        INT UNSIGNED NOT NULL UNIQUE,
  specialization ENUM('Hardware','Network','Software','Telephone') NOT NULL,
  status         ENUM('Free','Busy') NOT NULL DEFAULT 'Free',
  CONSTRAINT fk_tech_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Tickets
-- Ticket number shown in the UI = CONCAT('TX-', id)
-- ---------------------------------------------------------------------
CREATE TABLE tickets (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title         VARCHAR(200) NOT NULL,
  description   TEXT NOT NULL,
  category_id   TINYINT UNSIGNED NOT NULL,
  priority      ENUM('High','Medium','Low') NOT NULL DEFAULT 'Medium',
  status        ENUM('Pending','In Progress','Resolved') NOT NULL DEFAULT 'Pending',
  department_id INT UNSIGNED NULL,
  branch_id     INT UNSIGNED NULL,
  created_by    INT UNSIGNED NOT NULL,
  assigned_tech_id INT UNSIGNED NULL,
  attachment    VARCHAR(255) NULL,                -- stored file name / path
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  resolved_at   DATETIME NULL,
  CONSTRAINT fk_tk_cat    FOREIGN KEY (category_id)      REFERENCES categories(id),
  CONSTRAINT fk_tk_dept   FOREIGN KEY (department_id)    REFERENCES departments(id) ON DELETE SET NULL,
  CONSTRAINT fk_tk_branch FOREIGN KEY (branch_id)        REFERENCES branches(id)    ON DELETE SET NULL,
  CONSTRAINT fk_tk_creator FOREIGN KEY (created_by)      REFERENCES users(id),
  CONSTRAINT fk_tk_tech   FOREIGN KEY (assigned_tech_id) REFERENCES technicians(id) ON DELETE SET NULL,
  INDEX idx_tk_status (status),
  INDEX idx_tk_creator (created_by),
  INDEX idx_tk_tech (assigned_tech_id)
) ENGINE=InnoDB;

-- Progress notes / timeline (replaces progressNotes[])
CREATE TABLE ticket_updates (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ticket_id  INT UNSIGNED NOT NULL,
  author_id  INT UNSIGNED NULL,
  note       VARCHAR(500) NOT NULL,
  new_status ENUM('Pending','In Progress','Resolved') NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_tu_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
  CONSTRAINT fk_tu_author FOREIGN KEY (author_id) REFERENCES users(id)   ON DELETE SET NULL,
  INDEX idx_tu_ticket (ticket_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Notifications (per user) and notification preferences
-- ---------------------------------------------------------------------
CREATE TABLE notifications (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NOT NULL,
  ticket_id  INT UNSIGNED NULL,
  title      VARCHAR(200) NOT NULL,
  subtitle   VARCHAR(300) NULL,
  type       ENUM('info','success','warning') NOT NULL DEFAULT 'info',
  is_read    TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_nt_user   FOREIGN KEY (user_id)   REFERENCES users(id)   ON DELETE CASCADE,
  CONSTRAINT fk_nt_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE SET NULL,
  INDEX idx_nt_user_read (user_id, is_read)
) ENGINE=InnoDB;

CREATE TABLE notification_settings (
  user_id               INT UNSIGNED PRIMARY KEY,
  email_notif           TINYINT(1) NOT NULL DEFAULT 1,
  sms_notif             TINYINT(1) NOT NULL DEFAULT 0,
  ticket_status_changes TINYINT(1) NOT NULL DEFAULT 1,
  tech_assigned         TINYINT(1) NOT NULL DEFAULT 1,
  weekly_summary        TINYINT(1) NOT NULL DEFAULT 0,
  CONSTRAINT fk_ns_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Views (ready for dashboards / reports)
-- ---------------------------------------------------------------------
CREATE VIEW v_tickets AS
SELECT t.id,
       CONCAT('TX-', t.id)  AS ticket_no,
       t.title, t.description,
       c.name  AS category,
       t.priority, t.status,
       d.name  AS department,
       b.name  AS branch,
       u.name  AS created_by,
       u.profile_image AS created_by_photo,
       tu.name AS assigned_to,
       tu.profile_image AS assigned_to_photo,
       t.assigned_tech_id,
       t.attachment, t.created_at, t.updated_at, t.resolved_at
FROM tickets t
JOIN categories c        ON c.id = t.category_id
JOIN users u             ON u.id = t.created_by
LEFT JOIN departments d  ON d.id = t.department_id
LEFT JOIN branches b     ON b.id = t.branch_id
LEFT JOIN technicians te ON te.id = t.assigned_tech_id
LEFT JOIN users tu       ON tu.id = te.user_id;

CREATE VIEW v_dashboard_counts AS
SELECT COUNT(*)                          AS total_requests,
       SUM(status = 'Resolved')          AS resolved,
       SUM(status = 'Pending')           AS pending,
       SUM(status = 'In Progress')       AS in_progress
FROM tickets;

CREATE VIEW v_category_breakdown AS
SELECT c.name AS category, COUNT(t.id) AS total
FROM categories c LEFT JOIN tickets t ON t.category_id = c.id
GROUP BY c.id, c.name;

CREATE VIEW v_technician_stats AS
SELECT te.id AS technician_id, u.name, u.avatar, u.profile_image, te.specialization, te.status,
       COALESCE(SUM(t.status = 'In Progress'),0) AS active_count,
       COALESCE(SUM(t.status = 'Resolved'),0)    AS resolved_count,
       COUNT(t.id)                   AS assigned_total
FROM technicians te
JOIN users u ON u.id = te.user_id
LEFT JOIN tickets t ON t.assigned_tech_id = te.id
GROUP BY te.id, u.name, u.avatar, u.profile_image, te.specialization, te.status;

-- ---------------------------------------------------------------------
-- Standard ICT service categories used by the request workflow.
-- ---------------------------------------------------------------------
INSERT INTO categories (name) VALUES ('Hardware'),('Network'),('Software'),('Telephone');

