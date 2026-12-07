-- MySQL dump 10.13  Distrib 5.7.24, for Win32 (AMD64)
--
-- Host: 127.0.0.1    Database: dental_clinic_db
-- ------------------------------------------------------
-- Server version	5.7.24

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Current Database: `dental_clinic_db`
--

CREATE DATABASE /*!32312 IF NOT EXISTS*/ `dental_clinic_db` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci */;

USE `dental_clinic_db`;

--
-- Table structure for table `appointment_history`
--

DROP TABLE IF EXISTS `appointment_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `appointment_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `appointment_id` int(11) NOT NULL,
  `previous_status` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `new_status` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `changed_by` int(11) DEFAULT NULL,
  `change_reason` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_appthist_appt` (`appointment_id`),
  CONSTRAINT `fk_appthist_appt` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `appointment_history`
--

LOCK TABLES `appointment_history` WRITE;
/*!40000 ALTER TABLE `appointment_history` DISABLE KEYS */;
INSERT INTO `appointment_history` VALUES (1,2,'Confirmed','Checked-in',4,'Patient checked in at front desk','2026-10-24 17:11:30'),(2,8,NULL,'Pending',6,'Appointment request submitted online by patient','2026-10-26 04:48:47');
/*!40000 ALTER TABLE `appointment_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `appointment_reminders`
--

DROP TABLE IF EXISTS `appointment_reminders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `appointment_reminders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `appointment_id` int(11) NOT NULL,
  `patient_id` int(11) NOT NULL,
  `reminder_type` enum('24_hours','2_hours','custom') COLLATE utf8mb4_unicode_ci NOT NULL,
  `reminder_key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `scheduled_at` datetime NOT NULL,
  `sent_at` datetime DEFAULT NULL,
  `status` enum('scheduled','sent','cancelled','failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'scheduled',
  `channel` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'in_app',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reminder_key` (`reminder_key`),
  KEY `fk_remind_patient` (`patient_id`),
  KEY `idx_remind_status_sched` (`status`,`scheduled_at`),
  KEY `idx_remind_appt` (`appointment_id`),
  CONSTRAINT `fk_remind_appt` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_remind_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `appointment_reminders`
--

LOCK TABLES `appointment_reminders` WRITE;
/*!40000 ALTER TABLE `appointment_reminders` DISABLE KEYS */;
/*!40000 ALTER TABLE `appointment_reminders` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `appointments`
--

DROP TABLE IF EXISTS `appointments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `appointments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `appointment_code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `patient_id` int(11) NOT NULL,
  `dentist_id` int(11) NOT NULL,
  `appointment_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `service_type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('Pending','Approved','Confirmed','Checked-in','In Progress','Completed','Cancelled','Rejected','Rescheduled','No-Show') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `cancellation_reason` text COLLATE utf8mb4_unicode_ci,
  `rejection_reason` text COLLATE utf8mb4_unicode_ci,
  `check_in_time` datetime DEFAULT NULL,
  `checked_in_by` int(11) DEFAULT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `appointment_code` (`appointment_code`),
  KEY `fk_appt_patient` (`patient_id`),
  KEY `fk_appt_dentist` (`dentist_id`),
  KEY `idx_appt_reviewed_by` (`reviewed_by`),
  CONSTRAINT `fk_appt_dentist` FOREIGN KEY (`dentist_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_appt_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `appointments`
--

LOCK TABLES `appointments` WRITE;
/*!40000 ALTER TABLE `appointments` DISABLE KEYS */;
INSERT INTO `appointments` VALUES (1,'APT-2026-001',1,2,'2026-10-24','09:30:00','10:00:00','Routine Dental Cleaning & Scaling','Checked-in','Routine annual prophylaxis.',NULL,NULL,'2026-10-24 19:31:27',4,NULL,NULL,1,'2026-10-24 08:38:44','2026-10-24 11:56:27'),(2,'APT-2026-002',2,2,'2026-10-24','10:30:00','11:00:00','Orthodontic Bracket Adjustment','Checked-in','Monthly adjustment visit.',NULL,NULL,'2026-10-25 01:11:30',4,NULL,NULL,1,'2026-10-24 08:38:44','2026-10-24 17:11:30'),(3,'APT-2026-003',3,3,'2026-10-24','14:00:00','14:45:00','Root Canal Therapy Evaluation','Confirmed','Tooth #30 lower right sensitivity.',NULL,NULL,NULL,NULL,NULL,NULL,1,'2026-10-24 08:38:44','2026-10-24 08:38:44'),(4,'APT-2026-004',4,2,'2026-10-25','11:00:00','11:30:00','Composite Tooth Filling','Pending','Cavity preparation on tooth #14.',NULL,NULL,NULL,NULL,NULL,NULL,1,'2026-10-24 08:38:44','2026-10-24 08:38:44'),(5,'APT-2026-005',1,3,'2026-10-27','15:00:00','15:45:00','Consultation & Oral Examination','Confirmed','Follow up after cleaning.',NULL,NULL,NULL,NULL,NULL,NULL,1,'2026-10-24 08:38:44','2026-10-24 08:38:44'),(6,'APT-2026-006',2,3,'2026-10-22','09:30:00','10:15:00','Wisdom Tooth Extraction Consultation','Completed','Procedure completed successfully.',NULL,NULL,NULL,NULL,NULL,NULL,1,'2026-10-24 08:38:44','2026-10-24 08:38:44'),(7,'APT-2026-007',3,2,'2026-10-23','16:00:00','16:30:00','Teeth Whitening Session','Cancelled','Patient requested reschedule due to work.',NULL,NULL,NULL,NULL,NULL,NULL,1,'2026-10-24 08:38:44','2026-10-24 08:38:44'),(8,'APT-2026-0008',7,3,'2026-10-27','09:00:00','09:45:00','In-Clinic Laser Teeth Whitening','Pending','',NULL,NULL,NULL,NULL,NULL,NULL,6,'2026-10-26 04:48:47','2026-10-26 04:48:47');
/*!40000 ALTER TABLE `appointments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `audit_logs`
--

DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `audit_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `user_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `action` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `record_type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `record_id` int(11) DEFAULT NULL,
  `details` text COLLATE utf8mb4_unicode_ci,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=118 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `audit_logs`
--

LOCK TABLES `audit_logs` WRITE;
/*!40000 ALTER TABLE `audit_logs` DISABLE KEYS */;
INSERT INTO `audit_logs` VALUES (1,1,'Dr. Alexander Vance','USER_LOGIN','users',1,'Admin user logged in to the management system.','127.0.0.1','2026-10-24 08:38:44'),(2,1,'Dr. Alexander Vance','PATIENT_REGISTER','patients',1,'Registered new patient Juan Dela Cruz (PT-2026-001).','127.0.0.1','2026-10-24 08:38:44'),(3,1,'Dr. Alexander Vance','APPOINTMENT_CREATE','appointments',1,'Scheduled appointment APT-2026-001 for Juan Dela Cruz.','127.0.0.1','2026-10-24 08:38:44'),(4,NULL,'System','LOGIN_FAILED','users',NULL,'Failed login attempt for identifier: admin','127.0.0.1','2026-10-24 08:40:00'),(5,NULL,'System','LOGIN_FAILED','users',NULL,'Failed login attempt for identifier: admin','127.0.0.1','2026-10-24 08:51:38'),(6,NULL,'System','LOGIN_FAILED','users',NULL,'Failed login attempt for identifier: admin','127.0.0.1','2026-10-24 08:51:57'),(7,NULL,'System','LOGIN_FAILED','users',NULL,'Failed login attempt for identifier: admin','127.0.0.1','2026-10-24 08:52:26'),(8,1,'Dr. Alexander Vance (Administrator)','USER_LOGIN','users',1,'Administrator logged in successfully.','127.0.0.1','2026-10-24 08:53:37'),(9,1,'Dr. Alexander Vance (Administrator)','USER_LOGOUT','users',1,'Administrator logged out securely.','127.0.0.1','2026-10-24 09:00:53'),(10,1,'Dr. Alexander Vance (Administrator)','USER_LOGIN','users',1,'Administrator logged in successfully.','127.0.0.1','2026-10-24 09:02:11'),(11,1,'Dr. Alexander Vance (Administrator)','USER_LOGOUT','users',1,'Administrator logged out securely.','127.0.0.1','2026-10-24 09:03:35'),(12,1,'Dr. Alexander Vance (Administrator)','USER_LOGIN','users',1,'Administrator logged in successfully.','127.0.0.1','2026-10-24 09:03:56'),(13,1,'Dr. Alexander Vance (Administrator)','USER_LOGOUT','users',1,'Administrator logged out securely.','127.0.0.1','2026-10-24 09:28:05'),(14,1,'Dr. Alexander Vance (Administrator)','USER_LOGIN','users',1,'Administrator logged in successfully.','127.0.0.1','2026-10-24 09:29:58'),(15,1,'Dr. Alexander Vance (Administrator)','USER_LOGOUT','users',1,'Administrator logged out securely.','127.0.0.1','2026-10-24 09:48:53'),(16,1,'Dr. Alexander Vance (Administrator)','USER_LOGIN','users',1,'Administrator logged in successfully.','127.0.0.1','2026-10-24 09:50:50'),(17,1,'Dr. Alexander Vance (Administrator)','USER_LOGOUT','users',1,'Administrator logged out securely.','127.0.0.1','2026-10-24 09:50:53'),(18,1,'Dr. Alexander Vance (Administrator)','USER_LOGIN','users',1,'Administrator logged in successfully.','127.0.0.1','2026-10-24 09:52:30'),(19,1,'Dr. Alexander Vance (Administrator)','USER_LOGOUT','users',1,'Administrator logged out securely.','127.0.0.1','2026-10-24 09:52:33'),(20,1,'Dr. Alexander Vance (Administrator)','USER_LOGIN','users',1,'Administrator logged in successfully.','127.0.0.1','2026-10-24 09:52:40'),(21,1,'Dr. Alexander Vance (Administrator)','USER_LOGOUT','users',1,'Administrator logged out securely.','127.0.0.1','2026-10-24 09:52:51'),(22,1,'Dr. Alexander Vance (Administrator)','USER_LOGIN','users',1,'Administrator logged in successfully.','127.0.0.1','2026-10-24 09:53:26'),(23,1,'Dr. Alexander Vance (Administrator)','USER_LOGOUT','users',1,'Administrator logged out securely.','127.0.0.1','2026-10-24 09:58:00'),(24,1,'Dr.Angelo Saclote','USER_LOGIN','users',1,'Administrator logged in successfully.','127.0.0.1','2026-10-24 09:58:01'),(25,1,'Dr.Angelo Saclote','PATIENT_UPDATE','patients',4,'Updated patient record for Beatrice ddd','127.0.0.1','2026-10-24 10:31:46'),(26,1,'Dr.Angelo Saclote','PATIENT_UPDATE','patients',4,'Updated patient record for Beatrice sdsd','127.0.0.1','2026-10-24 10:31:56'),(27,1,'Dr.Angelo Saclote','PATIENT_UPDATE','patients',4,'Updated patient record for Beatrice sdsd','127.0.0.1','2026-10-24 10:32:09'),(28,1,'Dr.Angelo Saclote','PATIENT_UPDATE','patients',4,'Updated patient record for Mark Laren Pass','127.0.0.1','2026-10-24 10:34:00'),(29,1,'Dr.Angelo Saclote','PATIENT_UPDATE','patients',4,'Updated patient record for Mark Laren Pass','127.0.0.1','2026-10-24 10:34:07'),(30,1,'Dr.Angelo Saclote','USER_UPDATE','users',2,'Updated profile for dr.smith (Role: Dentist, Status: Inactive)','127.0.0.1','2026-10-24 10:59:38'),(31,1,'Dr.Angelo Saclote','USER_UPDATE','users',2,'Updated profile for dr.smith (Role: Dentist, Status: Active)','127.0.0.1','2026-10-24 10:59:43'),(32,1,'Dr.Angelo Saclote','USER_LOGOUT','users',1,'Admin logged out securely.','127.0.0.1','2026-10-24 11:35:21'),(33,3,'Dr. Miguel Reyes, DMD (Endodontist)','USER_LOGIN','users',3,'Dentist user \'dr.reyes\' logged in successfully.','127.0.0.1','2026-10-24 11:35:35'),(34,3,'Dr. Miguel Reyes, DMD (Endodontist)','USER_LOGOUT','users',3,'Dentist logged out securely.','127.0.0.1','2026-10-24 11:38:00'),(35,4,'Maria Clara Santos (Front Desk)','USER_LOGIN','users',4,'Receptionist user \'receptionist\' logged in successfully.','127.0.0.1','2026-10-24 12:19:49'),(36,4,'Maria Clara Santos (Front Desk)','USER_LOGOUT','users',4,'Receptionist logged out securely.','127.0.0.1','2026-10-24 12:53:39'),(37,NULL,'System','LOGIN_FAILED','users',NULL,'Failed login attempt for identifier: cashier','127.0.0.1','2026-10-24 12:53:59'),(38,NULL,'System','LOGIN_FAILED','users',NULL,'Failed login attempt for identifier: cashier','127.0.0.1','2026-10-24 12:54:08'),(39,5,'Elena Ramos (Cashier)','USER_LOGIN','users',5,'Cashier user \'cashier\' logged in successfully.','127.0.0.1','2026-10-24 12:54:42'),(40,5,'Elena Ramos (Cashier)','USER_LOGOUT','users',5,'Cashier logged out securely.','127.0.0.1','2026-10-24 13:39:42'),(41,6,'Juan Dela Cruz','USER_LOGIN','users',6,'Patient user \'patient.demo\' logged in successfully.','127.0.0.1','2026-10-24 14:11:19'),(42,6,'Juan Dela Cruz','USER_LOGOUT','users',6,'Patient logged out securely.','127.0.0.1','2026-10-24 14:45:59'),(43,6,'Juan Dela Cruz','USER_LOGIN','users',6,'Patient user \'patient.demo\' logged in successfully.','127.0.0.1','2026-10-24 14:46:16'),(44,1,'Dr.Angelo Saclote','USER_LOGIN','users',1,'Admin user \'admin\' logged in successfully.','127.0.0.1','2026-10-24 15:38:05'),(45,1,'Dr.Angelo Saclote','USER_LOGOUT','users',1,'Admin logged out securely.','127.0.0.1','2026-10-24 15:38:17'),(46,3,'Dr. Miguel Reyes, DMD (Endodontist)','USER_LOGIN','users',3,'Dentist user \'dr.reyes\' logged in successfully.','127.0.0.1','2026-10-24 15:38:37'),(47,3,'Dr. Miguel Reyes, DMD (Endodontist)','USER_LOGOUT','users',3,'Dentist logged out securely.','127.0.0.1','2026-10-24 15:38:45'),(48,4,'Maria Clara Santos (Front Desk)','USER_LOGIN','users',4,'Receptionist user \'receptionist\' logged in successfully.','127.0.0.1','2026-10-24 15:39:01'),(49,4,'Maria Clara Santos (Front Desk)','USER_LOGOUT','users',4,'Receptionist logged out securely.','127.0.0.1','2026-10-24 15:39:06'),(50,5,'Elena Ramos (Cashier)','USER_LOGIN','users',5,'Cashier user \'cashier\' logged in successfully.','127.0.0.1','2026-10-24 15:39:12'),(51,5,'Elena Ramos (Cashier)','USER_LOGOUT','users',5,'Cashier logged out securely.','127.0.0.1','2026-10-24 15:39:19'),(52,6,'Juan Dela Cruz','USER_LOGIN','users',6,'Patient user \'patient.demo\' logged in successfully.','127.0.0.1','2026-10-24 15:39:27'),(53,6,'Juan Dela Cruz','USER_LOGOUT','users',6,'Patient logged out securely.','127.0.0.1','2026-10-24 16:58:09'),(54,1,'Dr.Angelo Saclote','USER_LOGIN','users',1,'Admin user \'admin\' logged in successfully.','127.0.0.1','2026-10-24 16:58:12'),(55,1,'Dr.Angelo Saclote','USER_LOGOUT','users',1,'Admin logged out securely.','127.0.0.1','2026-10-24 16:59:18'),(56,4,'Maria Clara Santos (Front Desk)','USER_LOGIN','users',4,'Receptionist user \'receptionist\' logged in successfully.','127.0.0.1','2026-10-24 16:59:28'),(57,4,'Maria Clara Santos (Front Desk)','USER_LOGOUT','users',4,'Receptionist logged out securely.','127.0.0.1','2026-10-24 17:00:22'),(58,3,'Dr. Miguel Reyes, DMD (Endodontist)','USER_LOGIN','users',3,'Dentist user \'dr.reyes\' logged in successfully.','127.0.0.1','2026-10-24 17:00:35'),(59,3,'Dr. Miguel Reyes, DMD (Endodontist)','USER_LOGOUT','users',3,'Dentist logged out securely.','127.0.0.1','2026-10-24 17:01:49'),(60,5,'Elena Ramos (Cashier)','USER_LOGIN','users',5,'Cashier user \'cashier\' logged in successfully.','127.0.0.1','2026-10-24 17:01:57'),(61,5,'Elena Ramos (Cashier)','USER_LOGOUT','users',5,'Cashier logged out securely.','127.0.0.1','2026-10-24 17:02:29'),(62,6,'Juan Dela Cruz','USER_LOGIN','users',6,'Patient user \'patient.demo\' logged in successfully.','127.0.0.1','2026-10-24 17:03:08'),(63,6,'Juan Dela Cruz','USER_LOGOUT','users',6,'Patient logged out securely.','127.0.0.1','2026-10-24 17:03:29'),(64,1,'Dr.Angelo Saclote','USER_LOGIN','users',1,'Admin user \'admin\' logged in successfully.','127.0.0.1','2026-10-24 17:03:33'),(65,1,'Dr.Angelo Saclote','USER_LOGIN','users',1,'Admin user \'admin\' logged in successfully.','127.0.0.1','2026-10-24 17:08:16'),(66,1,'Dr.Angelo Saclote','USER_LOGOUT','users',1,'Admin logged out securely.','127.0.0.1','2026-10-24 17:09:21'),(67,3,'Dr. Miguel Reyes, DMD (Endodontist)','USER_LOGIN','users',3,'Dentist user \'dr.reyes\' logged in successfully.','127.0.0.1','2026-10-24 17:09:32'),(68,3,'Dr. Miguel Reyes, DMD (Endodontist)','USER_LOGOUT','users',3,'Dentist logged out securely.','127.0.0.1','2026-10-24 17:10:47'),(69,4,'Maria Clara Santos (Front Desk)','USER_LOGIN','users',4,'Receptionist user \'receptionist\' logged in successfully.','127.0.0.1','2026-10-24 17:10:56'),(70,4,'Maria Clara Santos (Front Desk)','PATIENT_CHECKIN','appointments',2,'Patient checked in for appointment APT-2026-002','127.0.0.1','2026-10-24 17:11:30'),(71,4,'Maria Clara Santos (Front Desk)','USER_LOGOUT','users',4,'Receptionist logged out securely.','127.0.0.1','2026-10-24 17:13:50'),(72,5,'Elena Ramos (Cashier)','USER_LOGIN','users',5,'Cashier user \'cashier\' logged in successfully.','127.0.0.1','2026-10-24 17:13:57'),(73,5,'Elena Ramos (Cashier)','USER_LOGOUT','users',5,'Cashier logged out securely.','127.0.0.1','2026-10-24 17:15:53'),(74,6,'Juan Dela Cruz','USER_LOGIN','users',6,'Patient user \'patient.demo\' logged in successfully.','127.0.0.1','2026-10-24 17:16:06'),(75,6,'Juan Dela Cruz','USER_LOGOUT','users',6,'Patient logged out securely.','127.0.0.1','2026-10-24 17:17:24'),(76,1,'Dr.Angelo Saclote','USER_LOGIN','users',1,'Admin user \'admin\' logged in successfully.','127.0.0.1','2026-10-24 17:17:36'),(77,1,'Dr.Angelo Saclote','USER_LOGOUT','users',1,'Admin logged out securely.','127.0.0.1','2026-10-24 17:19:23'),(78,3,'Dr. Miguel Reyes, DMD (Endodontist)','USER_LOGIN','users',3,'Dentist user \'dr.reyes\' logged in successfully.','127.0.0.1','2026-10-24 17:19:33'),(79,3,'Dr. Miguel Reyes, DMD (Endodontist)','USER_LOGOUT','users',3,'Dentist logged out securely.','127.0.0.1','2026-10-24 17:20:03'),(80,1,'Dr.Angelo Saclote','USER_LOGIN','users',1,'Admin user \'admin\' logged in successfully.','127.0.0.1','2026-10-24 17:20:04'),(81,1,'Dr.Angelo Saclote','USER_LOGOUT','users',1,'Admin logged out securely.','127.0.0.1','2026-10-24 17:20:26'),(82,3,'Dr. Miguel Reyes, DMD (Endodontist)','USER_LOGIN','users',3,'Dentist user \'dr.reyes\' logged in successfully.','127.0.0.1','2026-10-24 17:20:32'),(83,3,'Dr. Miguel Reyes, DMD (Endodontist)','USER_LOGOUT','users',3,'Dentist logged out securely.','127.0.0.1','2026-10-24 17:21:44'),(84,4,'Maria Clara Santos (Front Desk)','USER_LOGIN','users',4,'Receptionist user \'receptionist\' logged in successfully.','127.0.0.1','2026-10-24 17:22:01'),(85,4,'Maria Clara Santos (Front Desk)','USER_LOGOUT','users',4,'Receptionist logged out securely.','127.0.0.1','2026-10-24 17:23:03'),(86,5,'Elena Ramos (Cashier)','USER_LOGIN','users',5,'Cashier user \'cashier\' logged in successfully.','127.0.0.1','2026-10-24 17:23:18'),(87,5,'Elena Ramos (Cashier)','USER_LOGOUT','users',5,'Cashier logged out securely.','127.0.0.1','2026-10-24 17:24:16'),(88,6,'Juan Dela Cruz','USER_LOGIN','users',6,'Patient user \'patient.demo\' logged in successfully.','127.0.0.1','2026-10-24 17:24:32'),(89,6,'Juan Dela Cruz','USER_LOGOUT','users',6,'Patient logged out securely.','127.0.0.1','2026-10-24 17:24:45'),(90,1,'Dr.Angelo Saclote','USER_LOGIN','users',1,'Admin user \'admin\' logged in successfully.','127.0.0.1','2026-10-25 04:32:19'),(91,1,'Dr.Angelo Saclote','USER_LOGOUT','users',1,'Admin logged out securely.','127.0.0.1','2026-10-25 04:40:33'),(92,1,'Dr.Angelo Saclote','USER_LOGIN','users',1,'Admin user \'admin\' logged in successfully.','127.0.0.1','2026-10-26 02:19:40'),(93,1,'Dr.Angelo Saclote','USER_LOGOUT','users',1,'Admin logged out securely.','127.0.0.1','2026-10-26 02:21:58'),(94,1,'Dr.Angelo Saclote','USER_LOGIN','users',1,'Admin user \'admin\' logged in successfully.','127.0.0.1','2026-10-26 04:10:40'),(95,1,'Dr.Angelo Saclote','USER_LOGOUT','users',1,'Admin logged out securely.','127.0.0.1','2026-10-26 04:15:54'),(96,3,'Dr. Miguel Reyes, DMD (Endodontist)','USER_LOGIN','users',3,'Dentist user \'dr.reyes\' logged in successfully.','127.0.0.1','2026-10-26 04:16:00'),(97,3,'Dr. Miguel Reyes, DMD (Endodontist)','USER_LOGOUT','users',3,'Dentist logged out securely.','127.0.0.1','2026-10-26 04:17:09'),(98,4,'Maria Clara Santos (Front Desk)','USER_LOGIN','users',4,'Receptionist user \'receptionist\' logged in successfully.','127.0.0.1','2026-10-26 04:17:14'),(99,4,'Maria Clara Santos (Front Desk)','USER_LOGOUT','users',4,'Receptionist logged out securely.','127.0.0.1','2026-10-26 04:17:57'),(100,1,'Dr.Angelo Saclote','USER_LOGIN','users',1,'Admin user \'admin\' logged in successfully.','127.0.0.1','2026-10-26 04:17:58'),(101,1,'Dr.Angelo Saclote','USER_LOGOUT','users',1,'Admin logged out securely.','127.0.0.1','2026-10-26 04:18:06'),(102,5,'Elena Ramos (Cashier)','USER_LOGIN','users',5,'Cashier user \'cashier\' logged in successfully.','127.0.0.1','2026-10-26 04:18:09'),(103,5,'Elena Ramos (Cashier)','USER_LOGOUT','users',5,'Cashier logged out securely.','127.0.0.1','2026-10-26 04:18:57'),(104,6,'Juan Dela Cruz','USER_LOGIN','users',6,'Patient user \'patient.demo\' logged in successfully.','127.0.0.1','2026-10-26 04:19:05'),(105,6,'Juan Dela Cruz','USER_LOGOUT','users',6,'Patient logged out securely.','127.0.0.1','2026-10-26 04:44:54'),(106,1,'Dr.Angelo Saclote','USER_LOGIN','users',1,'Admin user \'admin\' logged in successfully.','127.0.0.1','2026-10-26 04:44:56'),(107,1,'Dr.Angelo Saclote','USER_LOGOUT','users',1,'Admin logged out securely.','127.0.0.1','2026-10-26 04:45:10'),(108,5,'Elena Ramos (Cashier)','USER_LOGIN','users',5,'Cashier user \'cashier\' logged in successfully.','127.0.0.1','2026-10-26 04:45:14'),(109,5,'Elena Ramos (Cashier)','USER_LOGOUT','users',5,'Cashier logged out securely.','127.0.0.1','2026-10-26 04:45:26'),(110,1,'Dr.Angelo Saclote','USER_LOGIN','users',1,'Admin user \'admin\' logged in successfully.','127.0.0.1','2026-10-26 04:45:46'),(111,1,'Dr.Angelo Saclote','USER_LOGOUT','users',1,'Admin logged out securely.','127.0.0.1','2026-10-26 04:47:10'),(112,6,'Juan Dela Cruz','USER_LOGIN','users',6,'Patient user \'patient.demo\' logged in successfully.','127.0.0.1','2026-10-26 04:47:15'),(113,6,'Juan Dela Cruz','APPOINTMENT_REQUEST','appointments',8,'Patient requested appointment APT-2026-0008 for 2026-10-27','127.0.0.1','2026-10-26 04:48:47'),(114,6,'Juan Dela Cruz','USER_LOGOUT','users',6,'Patient logged out securely.','127.0.0.1','2026-10-26 14:14:36'),(115,1,'Dr.Angelo Saclote','USER_LOGIN','users',1,'Admin user \'admin\' logged in successfully.','127.0.0.1','2026-10-26 14:14:38'),(116,1,'Dr.Angelo Saclote','USER_LOGOUT','users',1,'Admin logged out securely.','127.0.0.1','2026-10-26 14:25:26'),(117,1,'Dr.Angelo Saclote','USER_LOGIN','users',1,'Admin user \'admin\' logged in successfully.','127.0.0.1','2026-10-26 14:25:27');
/*!40000 ALTER TABLE `audit_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bill_items`
--

DROP TABLE IF EXISTS `bill_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bill_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bill_id` int(11) NOT NULL,
  `service_id` int(11) DEFAULT NULL,
  `treatment_record_id` int(11) DEFAULT NULL,
  `description` varchar(255) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT '1',
  `unit_price` decimal(10,2) NOT NULL DEFAULT '0.00',
  `subtotal` decimal(10,2) NOT NULL DEFAULT '0.00',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_bill` (`bill_id`),
  CONSTRAINT `fk_bill_items_bill` FOREIGN KEY (`bill_id`) REFERENCES `bills` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bill_items`
--

LOCK TABLES `bill_items` WRITE;
/*!40000 ALTER TABLE `bill_items` DISABLE KEYS */;
INSERT INTO `bill_items` VALUES (1,1,NULL,NULL,'Dental Cleaning (Oral Prophylaxis)',1,1200.00,1200.00,'2026-10-24 12:33:28'),(2,2,NULL,NULL,'Composite Tooth Filling',1,1800.00,1800.00,'2026-10-24 12:33:28'),(3,3,NULL,NULL,'Tooth Extraction (Simple)',1,1500.00,1500.00,'2026-10-24 12:33:28'),(4,4,NULL,NULL,'Root Canal Therapy',1,6000.00,6000.00,'2026-10-24 12:33:28'),(5,5,NULL,NULL,'Comprehensive Oral Examination & Cleaning',1,1500.00,1500.00,'2026-10-24 12:50:14');
/*!40000 ALTER TABLE `bill_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bills`
--

DROP TABLE IF EXISTS `bills`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bills` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bill_number` varchar(30) NOT NULL,
  `patient_id` int(11) NOT NULL,
  `appointment_id` int(11) DEFAULT NULL,
  `dentist_id` int(11) DEFAULT NULL,
  `total_amount` decimal(10,2) NOT NULL DEFAULT '0.00',
  `discount_amount` decimal(10,2) NOT NULL DEFAULT '0.00',
  `paid_amount` decimal(10,2) NOT NULL DEFAULT '0.00',
  `balance_amount` decimal(10,2) NOT NULL DEFAULT '0.00',
  `status` enum('Unpaid','Partially Paid','Paid') NOT NULL DEFAULT 'Unpaid',
  `notes` text,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `bill_number` (`bill_number`),
  KEY `idx_patient` (`patient_id`),
  KEY `idx_appointment` (`appointment_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bills`
--

LOCK TABLES `bills` WRITE;
/*!40000 ALTER TABLE `bills` DISABLE KEYS */;
INSERT INTO `bills` VALUES (1,'BILL-2026-0001',1,1,2,1200.00,200.00,1000.00,0.00,'Paid','Standard clinical charge',1,'2026-10-24 12:33:28','2026-10-24 12:33:28'),(2,'BILL-2026-0002',2,2,2,1800.00,0.00,1000.00,800.00,'Partially Paid','Standard clinical charge',1,'2026-10-24 12:33:28','2026-10-24 12:33:28'),(3,'BILL-2026-0003',3,3,3,1500.00,0.00,0.00,1500.00,'Unpaid','Standard clinical charge',1,'2026-10-24 12:33:28','2026-10-24 12:33:28'),(4,'BILL-2026-0004',4,4,2,6000.00,0.00,6000.00,0.00,'Paid','Standard clinical charge',1,'2026-10-24 12:33:28','2026-10-24 12:33:28'),(5,'TEST-BILL-1792846214',1,NULL,NULL,1500.00,0.00,0.00,1500.00,'Unpaid',NULL,5,'2026-10-24 12:50:14','2026-10-24 12:50:14');
/*!40000 ALTER TABLE `bills` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `clinic_settings`
--

DROP TABLE IF EXISTS `clinic_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `clinic_settings` (
  `setting_key` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `setting_value` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `clinic_settings`
--

LOCK TABLES `clinic_settings` WRITE;
/*!40000 ALTER TABLE `clinic_settings` DISABLE KEYS */;
INSERT INTO `clinic_settings` VALUES ('clinic_address','Suite 402, Medical Plaza, Metro Manila, Philippines'),('clinic_email','Doc.Clinic@gmail.com'),('clinic_hours','Monday - Saturday: 8:00 AM - 5:00 PM'),('clinic_name','D.O.C Clinic'),('clinic_phone','09177409909'),('currency_symbol','PHP ');
/*!40000 ALTER TABLE `clinic_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `dental_records`
--

DROP TABLE IF EXISTS `dental_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `dental_records` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `record_code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `patient_id` int(11) NOT NULL,
  `dentist_id` int(11) NOT NULL,
  `appointment_id` int(11) DEFAULT NULL,
  `examination_date` date NOT NULL,
  `chief_complaint` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `diagnosis` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `treatment_rendered` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `prescriptions` text COLLATE utf8mb4_unicode_ci,
  `tooth_numbers` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `follow_up_date` date DEFAULT NULL,
  `cost` decimal(10,2) DEFAULT '0.00',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `record_code` (`record_code`),
  KEY `fk_drec_patient` (`patient_id`),
  KEY `fk_drec_dentist` (`dentist_id`),
  CONSTRAINT `fk_drec_dentist` FOREIGN KEY (`dentist_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_drec_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `dental_records`
--

LOCK TABLES `dental_records` WRITE;
/*!40000 ALTER TABLE `dental_records` DISABLE KEYS */;
INSERT INTO `dental_records` VALUES (1,'REC-2026-001',1,2,6,'2026-10-22','Mild toothache on upper right premolar and gum bleeding.','Class II Moderate Dental Caries, Generalized Gingivitis','Prophylaxis performed, ultrasonic scaling, polished with pumice paste.','Chlorhexidine mouthwash 0.12% 2x daily for 7 days','#14, #15','2026-11-07',2500.00,'Advised soft-bristle brush and flossing daily.','2026-10-24 08:38:44','2026-10-24 08:38:44'),(2,'REC-2026-002',2,3,NULL,'2026-10-19','Throbbing pain radiating to ear on lower right jaw.','Irreversible Pulpitis tooth #46','Initiated emergency pulpectomy under 2% Lidocaine 1:100k epi, temporary Cavit seal.','Amoxicillin 500mg TID 7 days; Mefenamic Acid 500mg PRN pain','#46','2026-10-31',4500.00,'Scheduled for second-stage root canal instrumentation.','2026-10-24 08:38:44','2026-10-24 08:38:44');
/*!40000 ALTER TABLE `dental_records` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `dentist_schedules`
--

DROP TABLE IF EXISTS `dentist_schedules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `dentist_schedules` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dentist_id` int(11) NOT NULL,
  `day_of_week` enum('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday') COLLATE utf8mb4_unicode_ci NOT NULL,
  `start_time` time NOT NULL DEFAULT '09:00:00',
  `end_time` time NOT NULL DEFAULT '17:00:00',
  `slot_duration_minutes` int(11) NOT NULL DEFAULT '60',
  `break_start` time DEFAULT '12:00:00',
  `break_end` time DEFAULT '13:00:00',
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_sched_dentist` (`dentist_id`),
  CONSTRAINT `fk_sched_dentist` FOREIGN KEY (`dentist_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `dentist_schedules`
--

LOCK TABLES `dentist_schedules` WRITE;
/*!40000 ALTER TABLE `dentist_schedules` DISABLE KEYS */;
INSERT INTO `dentist_schedules` VALUES (1,2,'Monday','09:00:00','17:00:00',60,'12:00:00','13:00:00',1,'2026-10-24 08:38:44','2026-10-24 08:38:44'),(2,2,'Wednesday','09:00:00','17:00:00',60,'12:00:00','13:00:00',1,'2026-10-24 08:38:44','2026-10-24 08:38:44'),(3,2,'Friday','09:00:00','17:00:00',60,'12:00:00','13:00:00',1,'2026-10-24 08:38:44','2026-10-24 08:38:44'),(4,3,'Tuesday','09:00:00','17:00:00',60,'12:00:00','13:00:00',1,'2026-10-24 08:38:44','2026-10-24 08:38:44'),(5,3,'Thursday','09:00:00','17:00:00',60,'12:00:00','13:00:00',1,'2026-10-24 08:38:44','2026-10-24 08:38:44'),(6,3,'Saturday','08:30:00','15:00:00',60,'12:00:00','13:00:00',1,'2026-10-24 08:38:44','2026-10-24 08:38:44');
/*!40000 ALTER TABLE `dentist_schedules` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary table structure for view `dentists`
--

DROP TABLE IF EXISTS `dentists`;
/*!50001 DROP VIEW IF EXISTS `dentists`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `dentists` AS SELECT 
 1 AS `id`,
 1 AS `full_name`,
 1 AS `username`,
 1 AS `email`,
 1 AS `contact_number`,
 1 AS `status`,
 1 AS `created_at`*/;
SET character_set_client = @saved_cs_client;

--
-- Table structure for table `diagnoses`
--

DROP TABLE IF EXISTS `diagnoses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `diagnoses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `diagnosis_code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `patient_id` int(11) NOT NULL,
  `dentist_id` int(11) NOT NULL,
  `appointment_id` int(11) DEFAULT NULL,
  `diagnosis_date` date NOT NULL,
  `chief_complaint` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `clinical_findings` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `diagnosis_title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `affected_teeth` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `severity` enum('Mild','Moderate','Severe','Acute') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Moderate',
  `clinical_notes` text COLLATE utf8mb4_unicode_ci,
  `status` enum('Draft','Finalized','Amended') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Finalized',
  `amendment_notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `diagnosis_code` (`diagnosis_code`),
  KEY `fk_diag_patient` (`patient_id`),
  KEY `fk_diag_dentist` (`dentist_id`),
  CONSTRAINT `fk_diag_dentist` FOREIGN KEY (`dentist_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_diag_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `diagnoses`
--

LOCK TABLES `diagnoses` WRITE;
/*!40000 ALTER TABLE `diagnoses` DISABLE KEYS */;
INSERT INTO `diagnoses` VALUES (1,'DX-2026-0001',1,2,1,'2026-10-24','Occasional bleeding gums while brushing and sensitivity on upper right molar.','Marginal gingival erythema, probing depths 3-4mm, mesial caries on #14.','Mild Chronic Marginal Gingivitis & Class II Caries','14, 16','Moderate','Patient instructed on proper bass brushing technique and interdental flossing.','Finalized',NULL,'2026-10-24 11:11:57','2026-10-24 11:11:57'),(2,'DX-2026-0002',2,2,2,'2026-10-24','Routine orthodontic bracket adjustment visit.','Class II Division 1 malocclusion, crowding in mandibular anterior region.','Malocclusion Angle Class II Div 1','13, 12, 11, 21, 22, 23','Mild','Alignment progressing favorably. Wire upgraded to 0.016 NiTi.','Finalized',NULL,'2026-10-24 11:11:57','2026-10-24 11:11:57'),(3,'DX-2026-0003',3,3,3,'2026-10-24','Spontaneous throbbing pain in lower right jaw exacerbated by cold drinks.','Deep occlusal breakdown, positive response to electric pulp tester, lingering cold sensitivity > 30s.','Irreversible Pulpitis tooth #30','30','Severe','Root canal therapy required to eliminate pulpal infection.','Finalized',NULL,'2026-10-24 11:11:57','2026-10-24 11:11:57');
/*!40000 ALTER TABLE `diagnoses` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `medical_histories`
--

DROP TABLE IF EXISTS `medical_histories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `medical_histories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `patient_id` int(11) NOT NULL,
  `blood_type` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `allergies` text COLLATE utf8mb4_unicode_ci,
  `existing_conditions` text COLLATE utf8mb4_unicode_ci,
  `current_medications` text COLLATE utf8mb4_unicode_ci,
  `past_surgeries` text COLLATE utf8mb4_unicode_ci,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `patient_id` (`patient_id`),
  CONSTRAINT `fk_medhist_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `medical_histories`
--

LOCK TABLES `medical_histories` WRITE;
/*!40000 ALTER TABLE `medical_histories` DISABLE KEYS */;
INSERT INTO `medical_histories` VALUES (1,1,'O+','Penicillin','Mild Hypertension','Amlodipine 5mg','Appendectomy (2018)','Patient experiences slight dental anxiety.','2026-10-24 08:38:44'),(2,2,'A+','None reported','None','Multivitamins','None','Good oral hygiene compliance.','2026-10-24 08:38:44'),(3,3,'B+','Latex','Type 2 Diabetes','Metformin 500mg','None','Advised to take morning appointments.','2026-10-24 08:38:44'),(4,4,'AB+','sa hipon','Asthma','Salbutamol Inhaler PRN','None','Bring inhaler to all appointments.','2026-10-24 10:34:00'),(5,5,'O-','Sulfa drugs','None','None','None','Archived record test.','2026-10-24 08:38:44'),(12,7,NULL,'Penicillin','None reported',NULL,NULL,NULL,'2026-10-24 13:23:27');
/*!40000 ALTER TABLE `medical_histories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `patient_id` int(11) NOT NULL,
  `appointment_id` int(11) DEFAULT NULL,
  `notification_type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `channel` enum('in_app','email','sms') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'in_app',
  `delivery_status` enum('pending','sent','failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'sent',
  `read_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_notif_appt` (`appointment_id`),
  KEY `idx_notif_patient` (`patient_id`),
  KEY `idx_notif_user` (`user_id`),
  KEY `idx_notif_read` (`read_at`),
  KEY `idx_notif_type` (`notification_type`),
  CONSTRAINT `fk_notif_appt` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_notif_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
INSERT INTO `notifications` VALUES (1,6,7,8,'REQUEST_SUBMITTED','Appointment Request Submitted','Your dental appointment request for \'In-Clinic Laser Teeth Whitening\' with Dra. Jhela Elorde (Endodontist) on Oct 27, 2026 at 09:00 AM has been submitted and is awaiting approval by our reception team. Reference: APT-2026-0008.','in_app','sent',NULL,'2026-10-26 04:48:47');
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `odontogram_entries`
--

DROP TABLE IF EXISTS `odontogram_entries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `odontogram_entries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `patient_id` int(11) NOT NULL,
  `dentist_id` int(11) NOT NULL,
  `appointment_id` int(11) DEFAULT NULL,
  `tooth_number` int(11) NOT NULL,
  `dentition_type` enum('Permanent','Primary') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Permanent',
  `surface` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'General',
  `condition_state` enum('Sound/Healthy','Caries','Filled/Restored','Missing','Extracted','Crown','Bridge','Root Canal','Fractured','Impacted','Other') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Sound/Healthy',
  `diagnosis_id` int(11) DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `is_latest` tinyint(1) NOT NULL DEFAULT '1',
  `entry_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_odon_patient` (`patient_id`),
  KEY `fk_odon_dentist` (`dentist_id`),
  CONSTRAINT `fk_odon_dentist` FOREIGN KEY (`dentist_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_odon_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `odontogram_entries`
--

LOCK TABLES `odontogram_entries` WRITE;
/*!40000 ALTER TABLE `odontogram_entries` DISABLE KEYS */;
INSERT INTO `odontogram_entries` VALUES (1,1,2,NULL,16,'Permanent','O','Filled/Restored',NULL,'Composite restoration done 2024. Margins intact.',1,'2026-10-24 11:11:57','2026-10-24 11:11:57','2026-10-24 11:11:57'),(2,1,2,NULL,14,'Permanent','M','Caries',NULL,'Active enamel caries detected on mesial surface.',1,'2026-10-24 11:11:57','2026-10-24 11:11:57','2026-10-24 11:11:57'),(3,1,2,NULL,26,'Permanent','General','Sound/Healthy',NULL,'Intact occlusal pit.',1,'2026-10-24 11:11:57','2026-10-24 11:11:57','2026-10-24 11:11:57'),(4,1,2,NULL,36,'Permanent','General','Filled/Restored',NULL,'Amalgam restoration intact.',1,'2026-10-24 11:11:57','2026-10-24 11:11:57','2026-10-24 11:11:57'),(5,1,2,NULL,46,'Permanent','General','Caries',NULL,'Cavitation into dentin.',1,'2026-10-24 11:11:57','2026-10-24 11:11:57','2026-10-24 11:11:57'),(6,2,2,NULL,11,'Permanent','General','Sound/Healthy',NULL,'Bracket bonded.',1,'2026-10-24 11:11:57','2026-10-24 11:11:57','2026-10-24 11:11:57'),(7,2,2,NULL,21,'Permanent','General','Sound/Healthy',NULL,'Bracket bonded.',1,'2026-10-24 11:11:57','2026-10-24 11:11:57','2026-10-24 11:11:57'),(8,2,2,NULL,18,'Permanent','General','Missing',NULL,'Congenitally absent.',1,'2026-10-24 11:11:57','2026-10-24 11:11:57','2026-10-24 11:11:57'),(9,2,2,NULL,28,'Permanent','General','Missing',NULL,'Congenitally absent.',1,'2026-10-24 11:11:57','2026-10-24 11:11:57','2026-10-24 11:11:57'),(10,3,3,NULL,30,'Permanent','O','Caries',NULL,'Deep caries approaching pulp chamber.',1,'2026-10-24 11:11:57','2026-10-24 11:11:57','2026-10-24 11:11:57'),(11,3,3,NULL,46,'Permanent','General','Root Canal',NULL,'Previous obturation visible on periapical X-ray.',1,'2026-10-24 11:11:57','2026-10-24 11:11:57','2026-10-24 11:11:57');
/*!40000 ALTER TABLE `odontogram_entries` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `patient_assignments`
--

DROP TABLE IF EXISTS `patient_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `patient_assignments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `patient_id` int(11) NOT NULL,
  `dentist_id` int(11) NOT NULL,
  `assigned_by` int(11) DEFAULT NULL,
  `assignment_date` date NOT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `status` enum('Active','Inactive') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_patient_dentist` (`patient_id`,`dentist_id`),
  KEY `fk_pa_dentist` (`dentist_id`),
  CONSTRAINT `fk_pa_dentist` FOREIGN KEY (`dentist_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pa_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `patient_assignments`
--

LOCK TABLES `patient_assignments` WRITE;
/*!40000 ALTER TABLE `patient_assignments` DISABLE KEYS */;
INSERT INTO `patient_assignments` VALUES (1,1,2,1,'2026-10-24','Assigned for primary orthodontic monitoring and cleaning.','Active','2026-10-24 11:11:57','2026-10-24 11:11:57'),(2,2,2,1,'2026-10-24','Assigned for full fixed orthodontic appliance therapy.','Active','2026-10-24 11:11:57','2026-10-24 11:11:57'),(3,3,3,1,'2026-10-24','Referred for endodontic evaluation on lower right quadrant.','Active','2026-10-24 11:11:57','2026-10-24 11:11:57'),(4,4,2,1,'2026-10-24','Restorative filling and routine recall.','Active','2026-10-24 11:11:57','2026-10-24 11:11:57');
/*!40000 ALTER TABLE `patient_assignments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `patients`
--

DROP TABLE IF EXISTS `patients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `patients` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `patient_code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `first_name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `middle_name` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `date_of_birth` date NOT NULL,
  `gender` enum('Male','Female','Other') COLLATE utf8mb4_unicode_ci NOT NULL,
  `contact_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci,
  `emergency_contact_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `emergency_contact_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_archived` tinyint(1) DEFAULT '0',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `patient_code` (`patient_code`),
  KEY `idx_patients_user_id` (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `patients`
--

LOCK TABLES `patients` WRITE;
/*!40000 ALTER TABLE `patients` DISABLE KEYS */;
INSERT INTO `patients` VALUES (1,'PT-2026-001',NULL,'Juan',NULL,'Dela Cruz','1992-05-14','Male','+63 912 345 6789','juan.delacruz@example.com','123 Rizal Ave, Sampaloc, Manila','Maria Dela Cruz','+63 912 345 6788',0,NULL,'2026-10-24 08:38:44','2026-10-24 08:38:44'),(2,'PT-2026-002',NULL,'Angela',NULL,'Rosario','1998-11-20','Female','+63 922 456 7890','angela.rosario@example.com','45 Quezon Blvd, Quezon City','Roberto Rosario','+63 922 456 7891',0,NULL,'2026-10-24 08:38:44','2026-10-24 08:38:44'),(3,'PT-2026-003',NULL,'Carlos',NULL,'Mendoza','1985-03-08','Male','+63 933 567 8901','carlos.mendoza@example.com','78 Makati Ave, Makati City','Elena Mendoza','+63 933 567 8902',0,NULL,'2026-10-24 08:38:44','2026-10-24 08:38:44'),(4,'PT-2026-004',NULL,'Mark Laren',NULL,'Pass','2001-08-30','Male','+63 945 678 9012','beatrice.tan@example.com','12 Ortigas Center, Pasig City','David Tan','+63 945 678 9013',0,NULL,'2026-10-24 08:38:44','2026-10-24 10:34:00'),(5,'PT-2026-005',NULL,'Archived',NULL,'Sample Patient','1980-01-01','Other','+63 955 000 1111','archived@example.com','Old Address, Manila','Contact Person','+63 955 000 1112',1,NULL,'2026-10-24 08:38:44','2026-10-24 08:38:44'),(7,'PT-2026-0099',6,'Juan',NULL,'Dela Cruz','1995-06-15','Male','09171234567','patient@example.com','Block 1 Lot 10, Sampaguita St. Maligaya Park, Quezon City',NULL,NULL,0,NULL,'2026-10-24 13:23:27','2026-10-24 13:23:27');
/*!40000 ALTER TABLE `patients` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payment_adjustments`
--

DROP TABLE IF EXISTS `payment_adjustments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `payment_adjustments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `payment_id` int(11) DEFAULT NULL,
  `bill_id` int(11) NOT NULL,
  `adjustment_type` enum('Void','Discount','Correction') NOT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT '0.00',
  `reason` text NOT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_bill` (`bill_id`),
  KEY `idx_payment` (`payment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payment_adjustments`
--

LOCK TABLES `payment_adjustments` WRITE;
/*!40000 ALTER TABLE `payment_adjustments` DISABLE KEYS */;
/*!40000 ALTER TABLE `payment_adjustments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payments`
--

DROP TABLE IF EXISTS `payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transaction_number` varchar(30) NOT NULL,
  `bill_id` int(11) NOT NULL,
  `patient_id` int(11) NOT NULL,
  `cashier_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT '0.00',
  `payment_method` enum('Cash','GCash','Bank Transfer','Credit Card','Debit Card') NOT NULL DEFAULT 'Cash',
  `payment_reference` varchar(100) DEFAULT NULL,
  `payment_date` datetime NOT NULL,
  `status` enum('Valid','Voided') NOT NULL DEFAULT 'Valid',
  `notes` text,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transaction_number` (`transaction_number`),
  KEY `idx_bill` (`bill_id`),
  KEY `idx_patient` (`patient_id`),
  KEY `idx_cashier` (`cashier_id`),
  KEY `idx_status` (`status`),
  KEY `idx_date` (`payment_date`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payments`
--

LOCK TABLES `payments` WRITE;
/*!40000 ALTER TABLE `payments` DISABLE KEYS */;
INSERT INTO `payments` VALUES (1,'PAY-2026-0001',1,1,5,1000.00,'Cash',NULL,'2026-10-24 10:33:28','Valid','Standard cashier collection','2026-10-24 12:33:28'),(2,'PAY-2026-0002',2,2,5,1000.00,'GCash','GC-952761437','2026-10-24 09:33:28','Valid','Standard cashier collection','2026-10-24 12:33:28'),(3,'PAY-2026-0003',4,4,5,6000.00,'GCash','GC-673447093','2026-10-24 07:33:28','Valid','Standard cashier collection','2026-10-24 12:33:28');
/*!40000 ALTER TABLE `payments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `receipts`
--

DROP TABLE IF EXISTS `receipts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `receipts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `receipt_number` varchar(30) NOT NULL,
  `payment_id` int(11) NOT NULL,
  `bill_id` int(11) NOT NULL,
  `patient_id` int(11) NOT NULL,
  `issued_by` int(11) NOT NULL,
  `issued_at` datetime NOT NULL,
  `reprint_count` int(11) NOT NULL DEFAULT '0',
  `last_reprinted_at` datetime DEFAULT NULL,
  `notes` text,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `receipt_number` (`receipt_number`),
  KEY `idx_payment` (`payment_id`),
  KEY `idx_bill` (`bill_id`),
  KEY `idx_patient` (`patient_id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `receipts`
--

LOCK TABLES `receipts` WRITE;
/*!40000 ALTER TABLE `receipts` DISABLE KEYS */;
INSERT INTO `receipts` VALUES (1,'OR-2026-0001',1,1,1,5,'2026-10-24 10:33:28',0,NULL,NULL,'2026-10-24 12:33:28'),(2,'OR-2026-0002',2,2,2,5,'2026-10-24 09:33:28',0,NULL,NULL,'2026-10-24 12:33:28'),(3,'OR-2026-0003',3,4,4,5,'2026-10-24 07:33:28',0,NULL,NULL,'2026-10-24 12:33:28');
/*!40000 ALTER TABLE `receipts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `services`
--

DROP TABLE IF EXISTS `services`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `services` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `service_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'General Dentistry',
  `standard_fee` decimal(10,2) DEFAULT '0.00',
  `duration_minutes` int(11) NOT NULL DEFAULT '30',
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `service_name` (`service_name`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `services`
--

LOCK TABLES `services` WRITE;
/*!40000 ALTER TABLE `services` DISABLE KEYS */;
INSERT INTO `services` VALUES (1,'Routine Dental Cleaning & Scaling','Preventive',1500.00,30,1,'2026-10-24 11:56:27'),(2,'Composite Tooth Filling (Light-Cured)','Restorative',1800.00,45,1,'2026-10-24 11:56:27'),(3,'Orthodontic Consultation & Evaluation','Orthodontics',1000.00,30,1,'2026-10-24 11:56:27'),(4,'Orthodontic Bracket Adjustment','Orthodontics',1200.00,30,1,'2026-10-24 11:56:27'),(5,'Simple Tooth Extraction','Oral Surgery',2000.00,45,1,'2026-10-24 11:56:27'),(6,'Surgical Wisdom Tooth Removal','Oral Surgery',7500.00,60,1,'2026-10-24 11:56:27'),(7,'Root Canal Therapy Evaluation','Endodontics',1500.00,45,1,'2026-10-24 11:56:27'),(8,'Complete Root Canal Therapy (Molar)','Endodontics',8500.00,60,1,'2026-10-24 11:56:27'),(9,'In-Clinic Laser Teeth Whitening','Cosmetic',9500.00,60,1,'2026-10-24 11:56:27'),(10,'Porcelain Dental Crown & Bridge Prep','Prosthodontics',12000.00,60,1,'2026-10-24 11:56:27'),(11,'Comprehensive Oral Examination & X-Ray','Diagnostic',800.00,30,1,'2026-10-24 11:56:27');
/*!40000 ALTER TABLE `services` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `treatment_plans`
--

DROP TABLE IF EXISTS `treatment_plans`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `treatment_plans` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `plan_code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `patient_id` int(11) NOT NULL,
  `dentist_id` int(11) NOT NULL,
  `diagnosis_id` int(11) DEFAULT NULL,
  `appointment_id` int(11) DEFAULT NULL,
  `procedure_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `affected_tooth` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `estimated_cost` decimal(10,2) DEFAULT '0.00',
  `recommended_date` date DEFAULT NULL,
  `status` enum('Planned','In Progress','Completed','Cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Planned',
  `clinical_notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `plan_code` (`plan_code`),
  KEY `fk_tp_patient` (`patient_id`),
  KEY `fk_tp_dentist` (`dentist_id`),
  CONSTRAINT `fk_tp_dentist` FOREIGN KEY (`dentist_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tp_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `treatment_plans`
--

LOCK TABLES `treatment_plans` WRITE;
/*!40000 ALTER TABLE `treatment_plans` DISABLE KEYS */;
INSERT INTO `treatment_plans` VALUES (1,'TP-2026-0001',1,2,1,1,'Composite Resin Restoration (Tooth #14)','14',1800.00,'2026-10-31','Planned','Isolate tooth with rubber dam; excavate caries and place shade A2 composite.','2026-10-24 11:11:57','2026-10-24 11:11:57'),(2,'TP-2026-0002',1,2,1,1,'Prophylaxis and Fluoride Varnish Application','Full Mouth',1500.00,'2026-10-24','Completed','Ultrasonic scaling and remineralizing fluoride varnish applied.','2026-10-24 11:11:57','2026-10-24 11:11:57'),(3,'TP-2026-0003',2,2,2,2,'Orthodontic Archwire Activation & Ligature Replacement','Upper & Lower',1200.00,'2026-11-23','Planned','Next visit: assess canine retraction and evaluate space closure.','2026-10-24 11:11:57','2026-10-24 11:11:57'),(4,'TP-2026-0004',3,3,3,3,'Complete Root Canal Therapy - 3 Canals','30',6500.00,'2026-10-26','In Progress','Canal debridement completed; scheduled for obturation.','2026-10-24 11:11:57','2026-10-24 11:11:57');
/*!40000 ALTER TABLE `treatment_plans` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `treatment_records`
--

DROP TABLE IF EXISTS `treatment_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `treatment_records` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `record_code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `patient_id` int(11) NOT NULL,
  `dentist_id` int(11) NOT NULL,
  `appointment_id` int(11) DEFAULT NULL,
  `treatment_plan_id` int(11) DEFAULT NULL,
  `diagnosis_id` int(11) DEFAULT NULL,
  `procedure_performed` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tooth_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `procedure_date` date NOT NULL,
  `clinical_notes` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `materials_used` text COLLATE utf8mb4_unicode_ci,
  `anesthesia` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `prescriptions` text COLLATE utf8mb4_unicode_ci,
  `cost` decimal(10,2) DEFAULT '0.00',
  `follow_up_recommended` tinyint(1) DEFAULT '0',
  `recommended_follow_up_date` date DEFAULT NULL,
  `status` enum('Completed','Follow-up Needed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Completed',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `record_code` (`record_code`),
  KEY `fk_tr_patient` (`patient_id`),
  KEY `fk_tr_dentist` (`dentist_id`),
  CONSTRAINT `fk_tr_dentist` FOREIGN KEY (`dentist_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tr_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `treatment_records`
--

LOCK TABLES `treatment_records` WRITE;
/*!40000 ALTER TABLE `treatment_records` DISABLE KEYS */;
INSERT INTO `treatment_records` VALUES (1,'TR-2026-0001',1,2,1,2,1,'Complete Ultrasonic Scaling & Polishing','Full mouth','2026-10-24','Supragingival and subgingival calculus removed without trauma. Polished with fine pumice.','Pumice paste, prophy cup, 0.12% Chlorhexidine rinse','None','Prescribed warm salt water rinses TID',1500.00,1,'2026-10-31','Completed','2026-10-24 11:11:57','2026-10-24 11:11:57'),(2,'TR-2026-0002',2,2,2,NULL,2,'Archwire Replacement and Power Chain Placement','Upper arch','2026-10-24','Replaced 0.014 NiTi with 0.016 NiTi upper arch. Activated elastic chain from tooth #13 to #23.','0.016 NiTi archwire, gray elastic ligature rings','None','None',1200.00,1,'2026-11-21','Completed','2026-10-24 11:11:57','2026-10-24 11:11:57');
/*!40000 ALTER TABLE `treatment_records` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `full_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `username` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contact_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `google_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `auth_provider` enum('local','google') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'local',
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `role` enum('Admin','Dentist','Receptionist','Cashier','Patient') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Patient',
  `status` enum('Active','Inactive') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `google_id` (`google_id`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'Dra. Julie B. Surara','admin','admin@brightsmileclinic.com','+63 917 111 2233','$2y$10$XTxH6FQw9IHvoFF4g03vNe7oKBjk2oT19P7fMyd5cQaDSac7bEY9y',NULL,'local',NULL,'Admin','Active','2026-10-24 08:38:44','2026-10-24 09:57:14'),(2,'Dra. Julie B. Surara (Orthodontist)','dr.smith','sarah.smith@brightsmileclinic.com','+63 918 222 3344','$2y$10$XTxH6FQw9IHvoFF4g03vNe7oKBjk2oT19P7fMyd5cQaDSac7bEY9y',NULL,'local',NULL,'Dentist','Active','2026-10-24 08:38:44','2026-10-24 10:59:43'),(3,'Dra. Jhela Elorde (Endodontist)','dr.reyes','miguel.reyes@brightsmileclinic.com','+63 919 333 4455','$2y$10$XTxH6FQw9IHvoFF4g03vNe7oKBjk2oT19P7fMyd5cQaDSac7bEY9y',NULL,'local',NULL,'Dentist','Active','2026-10-24 08:38:44','2026-10-24 08:53:29'),(4,'Maria Clara Santos (Front Desk)','receptionist','reception@brightsmileclinic.com','+63 920 444 5566','$2y$10$XTxH6FQw9IHvoFF4g03vNe7oKBjk2oT19P7fMyd5cQaDSac7bEY9y',NULL,'local',NULL,'Receptionist','Active','2026-10-24 08:38:44','2026-10-24 08:53:29'),(5,'Elena Ramos (Cashier)','cashier','cashier@brightsmile.com','09175558899','$2y$10$G3wt6JGSm5jIqq3unx.0l.xXYfvzntgOmyhHTon9xb7oPBnIJqDHO',NULL,'local',NULL,'Cashier','Active','2026-10-24 12:33:28','2026-10-24 12:33:28'),(6,'Juan Dela Cruz','patient.demo','patient@example.com','09171234567','$2y$10$IL3dNi7dkYxUfr3SYIdLwOgJFDt5RV60UojjtzKNUcarGas55Z5lK',NULL,'local','2026-10-24 13:23:27','Patient','Active','2026-10-24 13:23:27','2026-10-24 13:23:27');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Current Database: `dental_clinic_db`
--

USE `dental_clinic_db`;

--
-- Final view structure for view `dentists`
--

/*!50001 DROP VIEW IF EXISTS `dentists`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 SQL SECURITY INVOKER */
/*!50001 VIEW `dentists` AS select `users`.`id` AS `id`,`users`.`full_name` AS `full_name`,`users`.`username` AS `username`,`users`.`email` AS `email`,`users`.`contact_number` AS `contact_number`,`users`.`status` AS `status`,`users`.`created_at` AS `created_at` from `users` where (`users`.`role` = 'Dentist') */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-10-26 22:42:15
