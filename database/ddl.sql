-- MySQL Workbench Forward Engineering

SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0;
SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0;
SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

-- -----------------------------------------------------
-- Schema gm_servicecenter
-- -----------------------------------------------------

-- -----------------------------------------------------
-- Schema gm_servicecenter
-- -----------------------------------------------------
CREATE SCHEMA IF NOT EXISTS `gm_servicecenter` ;
USE `gm_servicecenter` ;

-- -----------------------------------------------------
-- Table `branches`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `branches` (
  `id` CHAR(36)  DEFAULT (UUID_TO_BIN(UUID())),
  `name` VARCHAR(45) NULL,
  `description` VARCHAR(45) NULL,
  `is_active` VARCHAR(45) NULL,
  PRIMARY KEY (`id`))
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -----------------------------------------------------
-- Table `user_technicians`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_technicians` (
  `user_id` CHAR(36) NOT NULL,
  `avg_rating` FLOAT NULL DEFAULT 0,
  `current_location` VARCHAR(45) NULL,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_user_technicians_users1`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -----------------------------------------------------
-- Table `user_admins`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_admins` (
  `user_id` CHAR(36) NOT NULL,
  `position` VARCHAR(45) NULL,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_user_internals_users1`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -----------------------------------------------------
-- Table `user_customers`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_customers` (
  `users_id` CHAR(36) NOT NULL,
  `geo_latitude` POINT NULL,
  `geo_longitude` POINT NULL,
  `geo_url` TEXT NULL,
  `company_name` VARCHAR(64) NULL,
  `is_completed` TINYINT NULL,
  PRIMARY KEY (`users_id`),
  CONSTRAINT `fk_user_customers_users1`
    FOREIGN KEY (`users_id`)
    REFERENCES `users` (`id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -----------------------------------------------------
-- Table `services`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `services` (
  `id` CHAR(36) DEFAULT (UUID_TO_BIN(UUID())),
  `booking_code` VARCHAR(32) NOT NULL,
  `status` INT NULL DEFAULT 0,
  `approved_by` INT NULL DEFAULT NULL,
  `assigned_by` INT NULL DEFAULT NULL,
  `service_cost` FLOAT NULL DEFAULT 0,
  `total_cost` FLOAT NULL DEFAULT 0,
  `booking_datetime` DATETIME NULL DEFAULT NULL,
  `due_date` DATETIME NULL DEFAULT NULL,
  `rating` FLOAT NULL DEFAULT NULL,
  `user_technician_id` CHAR(36) NOT NULL,
  `user_admin_id` CHAR(36) NOT NULL,
  PRIMARY KEY (`id`),
  INDEX `fk_services_user_technicians1_idx` (`user_technician_id` ASC) VISIBLE,
  INDEX `fk_services_user_admins1_idx` (`user_admin_id` ASC) VISIBLE,
  UNIQUE INDEX `booking_code_UNIQUE` (`booking_code` ASC) VISIBLE,
  CONSTRAINT `fk_services_user_technicians1`
    FOREIGN KEY (`user_technician_id`)
    REFERENCES `user_technicians` (`user_id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION,
  CONSTRAINT `fk_services_user_admins1`
    FOREIGN KEY (`user_admin_id`)
    REFERENCES `user_admins` (`user_id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -----------------------------------------------------
-- Table `notifications`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` CHAR(36) DEFAULT (UUID_TO_BIN(UUID())),
  PRIMARY KEY (`id`))
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table `service_payments`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `service_payments` (
  `id` CHAR(36) DEFAULT (UUID_TO_BIN(UUID())),
  `service_id` CHAR(36) NOT NULL,
  `status` INT NULL,
  `total_payment` FLOAT NULL,
  `paid_amount` FLOAT NULL,
  `notes` VARCHAR(45) NULL,
  `method` VARCHAR(45) NULL,
  PRIMARY KEY (`id`, `service_id`),
  INDEX `fk_service_payments_services1_idx` (`service_id` ASC) VISIBLE,
  CONSTRAINT `fk_service_payments_services1`
    FOREIGN KEY (`service_id`)
    REFERENCES `services` (`id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -----------------------------------------------------
-- Table `service_cancels`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `service_cancels` (
  `service_id` CHAR(36) NOT NULL,
  `reason` VARCHAR(45) NULL,
  `cancel_datetime` VARCHAR(45) NULL,
  PRIMARY KEY (`service_id`),
  CONSTRAINT `fk_service_cancels_services1`
    FOREIGN KEY (`service_id`)
    REFERENCES `services` (`id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -----------------------------------------------------
-- Table `machines`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `machines` (
  `id` CHAR(36) DEFAULT (UUID_TO_BIN(UUID())),
  `name` VARCHAR(64) NULL,
  `type` VARCHAR(32) NULL,
  `serial_number` VARCHAR(32) NULL,
  `purchased_date` DATETIME NULL,
  `user_id` CHAR(36) NOT NULL,
  PRIMARY KEY (`id`),
  INDEX `fk_machines_users1_idx` (`user_id` ASC) VISIBLE,
  CONSTRAINT `fk_machines_users1`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -----------------------------------------------------
-- Table `user_profiles`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_profiles` (
  `user_id` CHAR(36) NOT NULL,
  `full_name` VARCHAR(45) NULL,
  `photo` VARCHAR(45) NULL,
  `adress_street` VARCHAR(45) NULL,
  `adress_postal_code` VARCHAR(45) NULL,
  `adress_district` VARCHAR(45) NULL,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_user_profiles_users1`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -----------------------------------------------------
-- Table `service_lists`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `service_lists` (
  `id` CHAR(36) DEFAULT (UUID_TO_BIN(UUID())),
  `service_id` CHAR(36) NOT NULL,
  `sparepart_name` VARCHAR(64) NULL,
  `cost` FLOAT NULL,
  `note` VARCHAR(128) NULL,
  PRIMARY KEY (`id`, `service_id`),
  INDEX `fk_service_lists_services1_idx` (`service_id` ASC) VISIBLE,
  CONSTRAINT `fk_service_lists_services1`
    FOREIGN KEY (`service_id`)
    REFERENCES `services` (`id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table `users_branches`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `users_branches` (
  `user_id` CHAR(36) NOT NULL,
  `branch_id` CHAR(36) NOT NULL,
  INDEX `fk_users_branches_users1_idx` (`user_id` ASC) VISIBLE,
  INDEX `fk_users_branches_branches1_idx` (`branch_id` ASC) VISIBLE,
  CONSTRAINT `fk_users_branches_users1`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION,
  CONSTRAINT `fk_users_branches_branches1`
    FOREIGN KEY (`branch_id`)
    REFERENCES `branches` (`id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -----------------------------------------------------
-- Table `settings`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `settings` (
  `id` CHAR(36)  DEFAULT (UUID_TO_BIN(UUID())),
  `name` VARCHAR(45) NULL,
  `values` VARCHAR(45) NULL,
  PRIMARY KEY (`id`))
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -----------------------------------------------------
-- Table `user_settings`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_settings` (
  `users_id` CHAR(36) NOT NULL,
  `settings_id` CHAR(36) NOT NULL,
  `values` VARCHAR(45) NULL,
  INDEX `fk_user_settings_users1_idx` (`users_id` ASC) VISIBLE,
  INDEX `fk_user_settings_settings1_idx` (`settings_id` ASC) VISIBLE,
  CONSTRAINT `fk_user_settings_users1`
    FOREIGN KEY (`users_id`)
    REFERENCES `users` (`id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION,
  CONSTRAINT `fk_user_settings_settings1`
    FOREIGN KEY (`settings_id`)
    REFERENCES `settings` (`id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -----------------------------------------------------
-- Table `cities`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `cities` (
  `id` CHAR(36) DEFAULT (UUID_TO_BIN(UUID())),
  `name` VARCHAR(45) NULL,
  `provinces` VARCHAR(45) NULL,
  PRIMARY KEY (`id`))
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -----------------------------------------------------
-- Table `branch_cities`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `branch_cities` (
  `id` CHAR(36) DEFAULT (UUID_TO_BIN(UUID())),
  `branches_id` CHAR(36) NOT NULL,
  `city_id` CHAR(36) NOT NULL,
  PRIMARY KEY (`id`),
  INDEX `fk_branch_cities_branches1_idx` (`branches_id` ASC) VISIBLE,
  INDEX `fk_branch_cities_cities1_idx` (`city_id` ASC) VISIBLE,
  CONSTRAINT `fk_branch_cities_branches1`
    FOREIGN KEY (`branches_id`)
    REFERENCES `branches` (`id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION,
  CONSTRAINT `fk_branch_cities_cities1`
    FOREIGN KEY (`city_id`)
    REFERENCES `cities` (`id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -----------------------------------------------------
-- Table `service_logs`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `service_logs` (
  `id` CHAR(36)  DEFAULT (UUID_TO_BIN(UUID())),
  `status` INT NULL,
  `timestamp` DATETIME NULL,
  `service_id` CHAR(36) NOT NULL,
  `user_id` CHAR(36) NOT NULL,
  PRIMARY KEY (`id`, `service_id`, `user_id`),
  INDEX `fk_service_logs_services1_idx` (`service_id` ASC) VISIBLE,
  INDEX `fk_service_logs_users1_idx` (`user_id` ASC) VISIBLE,
  CONSTRAINT `fk_service_logs_services1`
    FOREIGN KEY (`service_id`)
    REFERENCES `services` (`id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION,
  CONSTRAINT `fk_service_logs_users1`
    FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table `service_details`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `service_details` (
  `id` CHAR(36)  DEFAULT (UUID_TO_BIN(UUID())),
  `service_id` CHAR(36) NOT NULL,
  `assign_datetime` DATETIME NULL DEFAULT NULL,
  `tech_departure_datetime` DATETIME NULL DEFAULT NULL,
  `tech_arrive_datetime` DATETIME NULL DEFAULT NULL,
  `start_datetime` DATETIME NULL DEFAULT NULL,
  `finish_datetime` DATETIME NULL DEFAULT NULL,
  `cust_finish_approval_datetime` DATETIME NULL DEFAULT NULL,
  `problem` VARCHAR(128) NULL DEFAULT '',
  `feedback` VARCHAR(255) NULL DEFAULT '',
  PRIMARY KEY (`id`, `service_id`),
  INDEX `fk_service_details_services1_idx` (`service_id` ASC) VISIBLE,
  CONSTRAINT `fk_service_details_services1`
    FOREIGN KEY (`service_id`)
    REFERENCES `services` (`id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -----------------------------------------------------
-- Table `service_photos`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `service_photos` (
  `id` CHAR(36)  DEFAULT (UUID_TO_BIN(UUID())),
  `service_id` CHAR(36) NOT NULL,
  `file_url` VARCHAR(128) NULL,
  `caption` VARCHAR(128) NULL,
  PRIMARY KEY (`id`, `service_id`),
  INDEX `fk_service_photos_services1_idx` (`service_id` ASC) VISIBLE,
  CONSTRAINT `fk_service_photos_services1`
    FOREIGN KEY (`service_id`)
    REFERENCES `services` (`id`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -----------------------------------------------------
-- Table `location_tracking_logs`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `location_tracking_logs` (
  `id` CHAR(36)  DEFAULT (UUID_TO_BIN(UUID())),
  `location_lat` VARCHAR(45) NULL,
  `location_long` VARCHAR(45) NULL,
  PRIMARY KEY (`id`))
ENGINE = InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


SET SQL_MODE=@OLD_SQL_MODE;
SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS;
SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS;
