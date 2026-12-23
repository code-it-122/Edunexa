-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: edunexa
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Target Database: `if0_43337830_edunexa`
--



-- (USE database omitted for portable phpMyAdmin import)

--
-- Table structure for table `academic_years`
--

DROP TABLE IF EXISTS `academic_years`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `academic_years` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `label` varchar(20) NOT NULL,
  `is_current` tinyint(1) NOT NULL DEFAULT 0,
  `starts_on` date NOT NULL,
  `ends_on` date NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ay_label` (`label`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `academic_years`
--

LOCK TABLES `academic_years` WRITE;
/*!40000 ALTER TABLE `academic_years` DISABLE KEYS */;
INSERT INTO `academic_years` VALUES (1,'2025-2026',1,'2025-06-01','2026-03-31','2026-10-20 21:38:42');
/*!40000 ALTER TABLE `academic_years` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `announcements`
--

DROP TABLE IF EXISTS `announcements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `announcements` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(200) NOT NULL,
  `body` text NOT NULL,
  `audience` set('principal','admin','teacher','student','parent') NOT NULL DEFAULT 'student,parent',
  `created_by` int(10) unsigned NOT NULL,
  `published_at` datetime DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ann_pub` (`published_at`),
  KEY `fk_ann_creator` (`created_by`),
  CONSTRAINT `fk_ann_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `announcements`
--

LOCK TABLES `announcements` WRITE;
/*!40000 ALTER TABLE `announcements` DISABLE KEYS */;
INSERT INTO `announcements` VALUES (1,'[DEMO] Welcome to CASPA School OS 2025-2026','The academic year 2025-2026 has begun. All students and parents please check the timetable.','principal,admin,teacher,student,parent',1,'2026-10-20 21:38:42',NULL,'2026-10-20 21:38:42'),(2,'[DEMO] PTM Scheduled ΓÇô 25 October 2025','Parent-Teacher Meetings will be held on 25 October 2025 between 10 AM and 1 PM. Parents must bring ID.','student,parent',2,'2026-10-20 21:38:42',NULL,'2026-10-20 21:38:42'),(3,'[DEMO] Mid-Term Examination Timetable','Mid-term exams start 5 November 2025. Mathematics on Day 1, Science on Day 2, English on Day 3.','teacher,student,parent',1,'2026-10-20 21:38:42',NULL,'2026-10-20 21:38:42');
/*!40000 ALTER TABLE `announcements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `assignments`
--

DROP TABLE IF EXISTS `assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `assignments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `class_subject_id` int(10) unsigned NOT NULL,
  `title` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `due_date` date NOT NULL,
  `max_marks` decimal(6,2) NOT NULL DEFAULT 100.00,
  `created_by` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_asgn_cs` (`class_subject_id`),
  KEY `idx_asgn_due` (`due_date`),
  KEY `fk_asgn_creator` (`created_by`),
  CONSTRAINT `fk_asgn_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_asgn_cs` FOREIGN KEY (`class_subject_id`) REFERENCES `class_subjects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `assignments`
--

LOCK TABLES `assignments` WRITE;
/*!40000 ALTER TABLE `assignments` DISABLE KEYS */;
INSERT INTO `assignments` VALUES (3,1,'Algebra & Polynomials Problem Set','Complete exercises 3.1 to 3.4 on page 78 of the textbook.','2026-10-26',25.00,3,'2026-10-23 10:14:46'),(4,2,'Essay: Technology in Modern Education','Write a structured essay of 600 words arguing both pros and cons.','2026-10-30',50.00,3,'2026-10-23 10:14:46'),(5,7,'Lab Report: Photosynthesis & Respiration','Submit experimental observations and conclusions with labelled diagrams.','2026-10-28',30.00,4,'2026-10-23 10:14:46');
/*!40000 ALTER TABLE `assignments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `attendance`
--

DROP TABLE IF EXISTS `attendance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendance` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` int(10) unsigned NOT NULL,
  `class_subject_id` int(10) unsigned NOT NULL,
  `date` date NOT NULL,
  `status` enum('present','absent','late','excused') NOT NULL DEFAULT 'present',
  `recorded_by` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_attendance` (`student_id`,`class_subject_id`,`date`),
  KEY `idx_att_date` (`date`),
  KEY `fk_att_cs` (`class_subject_id`),
  KEY `fk_att_rec` (`recorded_by`),
  CONSTRAINT `fk_att_cs` FOREIGN KEY (`class_subject_id`) REFERENCES `class_subjects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_att_rec` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_att_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `attendance`
--

LOCK TABLES `attendance` WRITE;
/*!40000 ALTER TABLE `attendance` DISABLE KEYS */;
INSERT INTO `attendance` VALUES (1,1,1,'2026-10-18','late',3,'2026-10-20 23:09:31'),(3,1,2,'2026-10-20','present',3,'2026-10-20 23:47:07'),(4,1,1,'2026-10-22','present',3,'2026-10-23 10:14:46'),(5,1,1,'2026-10-21','present',3,'2026-10-23 10:14:46'),(6,1,1,'2026-10-20','present',3,'2026-10-23 10:14:46'),(7,1,1,'2026-10-19','late',3,'2026-10-23 10:14:46'),(9,1,1,'2026-10-17','present',3,'2026-10-23 10:14:46'),(10,1,1,'2026-10-16','absent',3,'2026-10-23 10:14:46'),(11,1,1,'2026-10-15','present',3,'2026-10-23 10:14:46'),(12,11,6,'2026-10-22','present',4,'2026-10-23 10:14:46'),(13,11,6,'2026-10-21','present',4,'2026-10-23 10:14:46'),(14,11,6,'2026-10-20','late',4,'2026-10-23 10:14:46'),(15,11,6,'2026-10-19','present',4,'2026-10-23 10:14:46'),(16,11,6,'2026-10-18','present',4,'2026-10-23 10:14:46'),(17,11,6,'2026-10-17','present',4,'2026-10-23 10:14:46'),(18,11,6,'2026-10-16','present',4,'2026-10-23 10:14:46');
/*!40000 ALTER TABLE `attendance` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `class_subjects`
--

DROP TABLE IF EXISTS `class_subjects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `class_subjects` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `class_id` int(10) unsigned NOT NULL,
  `subject_id` int(10) unsigned NOT NULL,
  `teacher_id` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cs_class_subject` (`class_id`,`subject_id`),
  KEY `idx_cs_teacher` (`teacher_id`),
  KEY `fk_cs_subject` (`subject_id`),
  CONSTRAINT `fk_cs_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cs_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cs_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `class_subjects`
--

LOCK TABLES `class_subjects` WRITE;
/*!40000 ALTER TABLE `class_subjects` DISABLE KEYS */;
INSERT INTO `class_subjects` VALUES (1,1,1,3),(2,1,2,3),(3,1,3,3),(4,1,4,5),(5,1,5,NULL),(6,2,1,4),(7,2,3,4),(8,2,5,4),(9,2,2,3),(10,2,4,NULL);
/*!40000 ALTER TABLE `class_subjects` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `classes`
--

DROP TABLE IF EXISTS `classes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `classes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` int(10) unsigned NOT NULL,
  `name` varchar(80) NOT NULL,
  `section` varchar(10) NOT NULL DEFAULT 'A',
  `class_teacher_id` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_class_year_name_section` (`academic_year_id`,`name`,`section`),
  KEY `idx_classes_teacher` (`class_teacher_id`),
  CONSTRAINT `fk_classes_ay` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `fk_classes_teacher` FOREIGN KEY (`class_teacher_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `classes`
--

LOCK TABLES `classes` WRITE;
/*!40000 ALTER TABLE `classes` DISABLE KEYS */;
INSERT INTO `classes` VALUES (1,1,'Grade 8','A',3,'2026-10-20 21:38:42'),(2,1,'Grade 9','A',4,'2026-10-20 21:38:42'),(3,1,'Grade 10','TEST-231',3,'2026-10-20 21:58:09'),(4,1,'Grade 10','TEST-928',3,'2026-10-20 22:11:24'),(5,1,'Grade 10','SEC-3758',5,'2026-10-20 22:20:56'),(6,1,'Grade 10','SEC-5725',5,'2026-10-20 22:36:10');
/*!40000 ALTER TABLE `classes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `exam_marks`
--

DROP TABLE IF EXISTS `exam_marks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `exam_marks` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `exam_subject_id` int(10) unsigned NOT NULL,
  `student_id` int(10) unsigned NOT NULL,
  `marks` decimal(6,2) DEFAULT NULL COMMENT 'NULL = absent or not yet entered',
  `remarks` varchar(200) DEFAULT NULL,
  `entered_by` int(10) unsigned NOT NULL,
  `entered_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mark` (`exam_subject_id`,`student_id`),
  KEY `fk_em_student` (`student_id`),
  KEY `fk_em_entered` (`entered_by`),
  CONSTRAINT `fk_em_entered` FOREIGN KEY (`entered_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_em_es` FOREIGN KEY (`exam_subject_id`) REFERENCES `exam_subjects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_em_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=47 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `exam_marks`
--

LOCK TABLES `exam_marks` WRITE;
/*!40000 ALTER TABLE `exam_marks` DISABLE KEYS */;
INSERT INTO `exam_marks` VALUES (1,1,1,94.00,'Live test updated score',1,'2026-10-30 18:56:13'),(2,1,2,85.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(3,1,3,92.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(4,1,4,68.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(5,1,5,75.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(6,1,6,82.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(7,1,7,89.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(8,1,8,96.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(9,1,9,72.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(10,1,10,79.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(11,1,21,94.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(12,1,22,70.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(13,1,23,77.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(14,1,24,88.50,'Verified by Principal QA',1,'2026-11-02 21:53:35'),(15,2,1,81.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(16,2,2,88.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(17,2,3,95.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(18,2,4,71.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(19,2,5,78.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(20,2,6,85.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(21,2,7,92.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(22,2,8,68.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(23,2,9,75.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(24,2,10,82.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(25,2,21,97.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(26,2,22,73.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(27,2,23,80.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(28,2,24,87.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(29,3,1,84.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(30,3,2,91.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(31,3,3,98.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(32,3,4,74.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(33,3,5,81.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(34,3,6,88.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(35,3,7,95.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(36,3,8,71.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(37,3,9,78.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(38,3,10,85.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(39,3,21,69.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(40,3,22,76.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(41,3,23,83.00,'Evaluated and verified.',3,'2026-10-30 15:44:01'),(42,3,24,90.00,'Evaluated and verified.',3,'2026-10-30 15:44:01');
/*!40000 ALTER TABLE `exam_marks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `exam_subjects`
--

DROP TABLE IF EXISTS `exam_subjects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `exam_subjects` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `exam_id` int(10) unsigned NOT NULL,
  `class_subject_id` int(10) unsigned NOT NULL,
  `max_marks` decimal(6,2) NOT NULL DEFAULT 100.00,
  `exam_date` date NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_exam_cs` (`exam_id`,`class_subject_id`),
  KEY `fk_es_cs` (`class_subject_id`),
  CONSTRAINT `fk_es_cs` FOREIGN KEY (`class_subject_id`) REFERENCES `class_subjects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_es_exam` FOREIGN KEY (`exam_id`) REFERENCES `exams` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `exam_subjects`
--

LOCK TABLES `exam_subjects` WRITE;
/*!40000 ALTER TABLE `exam_subjects` DISABLE KEYS */;
INSERT INTO `exam_subjects` VALUES (1,1,1,100.00,'2026-10-15'),(2,1,2,100.00,'2026-10-16'),(3,1,3,100.00,'2026-10-17');
/*!40000 ALTER TABLE `exam_subjects` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `exams`
--

DROP TABLE IF EXISTS `exams`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `exams` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` int(10) unsigned NOT NULL,
  `name` varchar(100) NOT NULL,
  `term` varchar(30) NOT NULL DEFAULT 'Term 1',
  `exam_type` enum('midterm','final','unit','other') NOT NULL DEFAULT 'midterm',
  `is_published` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_exam_ay` (`academic_year_id`),
  KEY `fk_exam_creator` (`created_by`),
  CONSTRAINT `fk_exam_ay` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `fk_exam_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `exams`
--

LOCK TABLES `exams` WRITE;
/*!40000 ALTER TABLE `exams` DISABLE KEYS */;
INSERT INTO `exams` VALUES (1,1,'Term 1 Mid-Term Examination 2025-2026','Term 1','midterm',1,1,'2026-10-30 15:41:27');
/*!40000 ALTER TABLE `exams` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `fee_categories`
--

DROP TABLE IF EXISTS `fee_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fee_categories` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `category` varchar(50) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `academic_year_id` int(10) unsigned DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `fee_categories`
--

LOCK TABLES `fee_categories` WRITE;
/*!40000 ALTER TABLE `fee_categories` DISABLE KEYS */;
INSERT INTO `fee_categories` VALUES (1,'Term 1 Tuition Fee','tuition',1200.00,NULL,'Standard instructional tuition for Term 1','2026-10-30 15:55:36'),(2,'Science & Computer Laboratory','lab',250.00,NULL,'Practical lab equipment, kits, and software access','2026-10-30 15:55:36'),(3,'Athletics & Student Activities','activity',150.00,NULL,'Sports facility usage, club activities, and student council','2026-10-30 15:55:36'),(4,'Library & Digital Curriculum','curriculum',180.00,NULL,'Digital textbooks, online databases, and library resources','2026-10-30 15:55:36');
/*!40000 ALTER TABLE `fee_categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `grade_bands`
--

DROP TABLE IF EXISTS `grade_bands`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `grade_bands` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` int(10) unsigned NOT NULL,
  `min_pct` decimal(5,2) NOT NULL,
  `max_pct` decimal(5,2) NOT NULL,
  `grade_letter` varchar(5) NOT NULL,
  `description` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_gb_ay` (`academic_year_id`),
  CONSTRAINT `fk_gb_ay` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `grade_bands`
--

LOCK TABLES `grade_bands` WRITE;
/*!40000 ALTER TABLE `grade_bands` DISABLE KEYS */;
INSERT INTO `grade_bands` VALUES (1,1,90.00,100.00,'A+','Outstanding'),(2,1,80.00,90.00,'A','Excellent'),(3,1,70.00,80.00,'B+','Very Good'),(4,1,60.00,70.00,'B','Good'),(5,1,50.00,60.00,'C','Average'),(6,1,40.00,50.00,'D','Below Average'),(7,1,0.00,40.00,'F','Fail');
/*!40000 ALTER TABLE `grade_bands` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `grades`
--

DROP TABLE IF EXISTS `grades`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `grades` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `assignment_id` int(10) unsigned NOT NULL,
  `student_id` int(10) unsigned NOT NULL,
  `marks` decimal(6,2) DEFAULT NULL,
  `feedback` text DEFAULT NULL,
  `graded_by` int(10) unsigned NOT NULL,
  `graded_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_grades` (`assignment_id`,`student_id`),
  KEY `idx_grades_student` (`student_id`),
  KEY `fk_grades_grader` (`graded_by`),
  CONSTRAINT `fk_grades_asgn` FOREIGN KEY (`assignment_id`) REFERENCES `assignments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_grades_grader` FOREIGN KEY (`graded_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_grades_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `grades`
--

LOCK TABLES `grades` WRITE;
/*!40000 ALTER TABLE `grades` DISABLE KEYS */;
INSERT INTO `grades` VALUES (4,3,1,24.50,'Excellent work during live test',3,'2026-10-30 18:56:13'),(5,4,1,46.00,'Very well-structured essay with strong balanced arguments.',3,'2026-10-30 14:45:44'),(6,3,2,21.00,'Good effort, review question 3 sign change rule.',3,'2026-10-30 14:45:44'),(7,4,2,42.00,'Good arguments, could expand on modern AI applications in schools.',3,'2026-10-30 14:45:44');
/*!40000 ALTER TABLE `grades` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `lesson_plans`
--

DROP TABLE IF EXISTS `lesson_plans`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `lesson_plans` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `class_subject_id` int(10) unsigned NOT NULL,
  `syllabus_id` int(10) unsigned DEFAULT NULL,
  `title` varchar(200) NOT NULL,
  `planned_date` date NOT NULL,
  `objectives` text DEFAULT NULL,
  `content` text DEFAULT NULL,
  `materials` text DEFAULT NULL,
  `status` enum('draft','submitted','approved','rejected') NOT NULL DEFAULT 'draft',
  `reviewed_by` int(10) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `review_notes` text DEFAULT NULL,
  `created_by` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_lp_cs` (`class_subject_id`),
  KEY `idx_lp_status` (`status`),
  KEY `fk_lp_syl` (`syllabus_id`),
  KEY `fk_lp_creator` (`created_by`),
  KEY `fk_lp_reviewer` (`reviewed_by`),
  CONSTRAINT `fk_lp_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_lp_cs` FOREIGN KEY (`class_subject_id`) REFERENCES `class_subjects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_lp_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_lp_syl` FOREIGN KEY (`syllabus_id`) REFERENCES `syllabus` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `lesson_plans`
--

LOCK TABLES `lesson_plans` WRITE;
/*!40000 ALTER TABLE `lesson_plans` DISABLE KEYS */;
INSERT INTO `lesson_plans` VALUES (1,1,1,'Polynomial Factors & Grouping','2026-10-30','Master factoring by grouping and difference of squares','Step-by-step factorization techniques with board demonstrations.','NCERT Grade 8 Math Textbook Ch 3; Worksheet 3A (PDF)','approved',NULL,NULL,NULL,3,'2026-10-30 14:45:29','2026-10-30 14:45:29'),(2,1,2,'Linear Equation Word Problems','2026-11-01','Formulate algebraic equations from real-world scenarios','Word problems on age, distance, and coin distributions.','Practice Workbook Exercises 2.2 - 2.4; Graphing calculator','approved',NULL,NULL,NULL,3,'2026-10-30 14:45:29','2026-10-30 14:45:29'),(3,3,4,'Plant Cell vs Animal Cell Structures','2026-11-02','Identify organelles under microscope and diagram cellular membrane','Microscopic examination of onion peel and cheek cells.','Science Lab Manual Unit 2; Biology Cell Explorer Simulation','approved',NULL,NULL,NULL,3,'2026-10-30 14:45:29','2026-10-30 14:45:29'),(4,1,3,'Geometry: Quadrilaterals & Proofs','2026-11-03','Construct special parallelograms and prove diagonal bisector properties.','Interactive compass and straightedge construction drills.','Geometry Sets; Geogebra digital worksheets','approved',1,'2026-10-30 18:56:13','Verified and approved during live test at 2026-10-30 14:26:13',3,'2026-10-30 15:42:51','2026-10-30 18:56:13'),(5,2,NULL,'Poetry Analysis: Robert Frost & Metaphors','2026-11-04','Examine imagery and rhyme scheme in modern lyric poetry.','Read The Road Not Taken and analyze dual paths symbolism.','English Anthology Book II, Audio Recitation Track','approved',1,'2026-11-02 21:53:35','Reviewed and approved by Principal QA',3,'2026-10-30 15:42:51','2026-11-02 21:53:35');
/*!40000 ALTER TABLE `lesson_plans` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `messages`
--

DROP TABLE IF EXISTS `messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `messages` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `sender_id` int(10) unsigned NOT NULL,
  `receiver_id` int(10) unsigned NOT NULL,
  `student_id` int(10) unsigned DEFAULT NULL,
  `subject` varchar(200) NOT NULL,
  `body` text NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `sent_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_msg_receiver` (`receiver_id`),
  KEY `idx_msg_sender` (`sender_id`),
  KEY `idx_msg_student` (`student_id`),
  CONSTRAINT `fk_msg_receiver` FOREIGN KEY (`receiver_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_msg_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_msg_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `messages`
--

LOCK TABLES `messages` WRITE;
/*!40000 ALTER TABLE `messages` DISABLE KEYS */;
INSERT INTO `messages` VALUES (1,3,6,1,'Welcome to Grade 8 Mathematics','Hello Aarav,\n\nWelcome to the new academic term. Please make sure to complete exercises 3.1 to 3.4 in Chapter 3 by this Friday. Feel free to reach out if you have questions on polynomials.\n\nBest regards,\nMs. Ananya Sharma',1,'2026-10-29 10:14:01'),(2,1,6,1,'Commendation on Science Project','Dear Aarav,\n\nCongratulations on your excellent work during the preliminary Science Exhibition. Keep up the high standard of academic effort!\n\nDr. Priya Nair\nPrincipal',1,'2026-10-27 10:14:01'),(3,3,8,1,'Monthly Progress Update - Aarav','Dear Mr. Mehta,\n\nAarav has shown commendable focus in Mathematics and English this month. His attendance is 100% and his homework submissions are consistently thorough. Please encourage him to keep this momentum.\n\nWarm regards,\nMs. Ananya Sharma',1,'2026-10-28 10:14:01'),(4,8,3,1,'Re: Monthly Progress Update - Aarav','Thank you Ms. Sharma. We are very glad to hear this. Please let us know if there are any specific enrichment books he should read.\n\nBest regards,\nRaj Mehta',1,'2026-10-29 10:14:01'),(5,6,3,1,'Integration Test: Question on Homework','Hello Ms. Sharma, this is an automated integration test message from Student1.',0,'2026-10-30 14:55:37'),(6,6,3,1,'Integration Test: Question on Homework','Hello Ms. Sharma, this is an automated integration test message from Student1.',0,'2026-10-30 14:57:05'),(7,6,3,1,'Integration Test: Question on Homework','Hello Ms. Sharma, this is an automated integration test message from Student1.',0,'2026-10-30 14:58:32'),(8,3,8,NULL,'Math Assessment Preparation','Dear Mr. Mehta, Aarav has been doing well in class. Please ensure he practices Chapter 3 formulas.',0,'2026-10-30 15:38:46'),(9,3,6,1,'TEST-TCH-MSG-1793366374','Hello Aarav, this is an automated live verification message sent at 2026-10-30 14:19:34',1,'2026-10-30 18:49:35'),(10,6,3,1,'TEST-STU-MSG-1793366375','Hello Teacher, asking about tomorrow science homework: 2026-10-30 14:19:35',0,'2026-10-30 18:49:35'),(11,3,6,1,'TEST-TCH-MSG-1793366716','Hello Aarav, this is an automated live verification message sent at 2026-10-30 14:25:16',1,'2026-10-30 18:55:16'),(12,6,3,1,'TEST-STU-MSG-1793366716','Hello Teacher, asking about tomorrow science homework: 2026-10-30 14:25:16',0,'2026-10-30 18:55:16'),(13,3,6,1,'TEST-TCH-MSG-1793366772','Hello Aarav, this is an automated live verification message sent at 2026-10-30 14:26:12',1,'2026-10-30 18:56:12'),(14,6,3,1,'TEST-STU-MSG-1793366772','Hello Teacher, asking about tomorrow science homework: 2026-10-30 14:26:12',0,'2026-10-30 18:56:12');
/*!40000 ALTER TABLE `messages` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `parent_student`
--

DROP TABLE IF EXISTS `parent_student`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `parent_student` (
  `parent_id` int(10) unsigned NOT NULL,
  `student_id` int(10) unsigned NOT NULL,
  `relation` varchar(30) NOT NULL DEFAULT 'guardian',
  PRIMARY KEY (`parent_id`,`student_id`),
  KEY `fk_ps_student` (`student_id`),
  CONSTRAINT `fk_ps_parent` FOREIGN KEY (`parent_id`) REFERENCES `parents` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ps_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `parent_student`
--

LOCK TABLES `parent_student` WRITE;
/*!40000 ALTER TABLE `parent_student` DISABLE KEYS */;
INSERT INTO `parent_student` VALUES (1,1,'father'),(1,2,'father'),(2,11,'mother');
/*!40000 ALTER TABLE `parent_student` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `parents`
--

DROP TABLE IF EXISTS `parents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `parents` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `occupation` varchar(100) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_parents_user` (`user_id`),
  CONSTRAINT `fk_parents_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `parents`
--

LOCK TABLES `parents` WRITE;
/*!40000 ALTER TABLE `parents` DISABLE KEYS */;
INSERT INTO `parents` VALUES (1,8,'+91-9800000001','Engineer','2026-10-20 21:38:42'),(2,9,'+91-9800000002','Doctor','2026-10-20 21:38:42');
/*!40000 ALTER TABLE `parents` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `periods`
--

DROP TABLE IF EXISTS `periods`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `periods` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `period_number` tinyint(4) NOT NULL,
  `label` varchar(30) NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `is_break` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_period_num` (`period_number`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `periods`
--

LOCK TABLES `periods` WRITE;
/*!40000 ALTER TABLE `periods` DISABLE KEYS */;
INSERT INTO `periods` VALUES (1,1,'Period 1','08:00:00','08:45:00',0),(2,2,'Period 2','08:45:00','09:30:00',0),(3,3,'Period 3','09:30:00','10:15:00',0),(4,4,'Break','10:15:00','10:30:00',1),(5,5,'Period 4','10:30:00','11:15:00',0),(6,6,'Period 5','11:15:00','12:00:00',0),(7,7,'Period 6','12:00:00','12:45:00',0);
/*!40000 ALTER TABLE `periods` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `school_events`
--

DROP TABLE IF EXISTS `school_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `school_events` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `event_type` enum('holiday','exam','meeting','event','other') NOT NULL DEFAULT 'event',
  `starts_on` date NOT NULL,
  `ends_on` date DEFAULT NULL,
  `audience` set('principal','admin','teacher','student','parent') NOT NULL DEFAULT 'student,parent',
  `created_by` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ev_start` (`starts_on`),
  KEY `fk_ev_creator` (`created_by`),
  CONSTRAINT `fk_ev_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `school_events`
--

LOCK TABLES `school_events` WRITE;
/*!40000 ALTER TABLE `school_events` DISABLE KEYS */;
INSERT INTO `school_events` VALUES (1,'Mid-Term Assessment Week','All grades mid-term periodic assessments in designated classrooms.','exam','2026-10-15','2026-10-20','principal,admin,teacher,student,parent',1,'2026-10-30 14:44:01'),(2,'Annual Science & Innovation Fair','Student project showcases in the Main Auditorium.','event','2026-10-25','2026-10-25','principal,admin,teacher,student,parent',1,'2026-10-30 14:44:01'),(3,'Parent-Teacher Conference','Discussion of academic performance and term goals.','meeting','2026-10-28','2026-10-28','principal,admin,teacher,student,parent',1,'2026-10-30 14:44:01'),(4,'National Education Day Holiday','School closed in observance of National Education Day.','holiday','2026-10-11','2026-10-11','principal,admin,teacher,student,parent',1,'2026-10-30 14:44:01');
/*!40000 ALTER TABLE `school_events` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `student_fees`
--

DROP TABLE IF EXISTS `student_fees`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `student_fees` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` int(10) unsigned NOT NULL,
  `fee_category_id` int(10) unsigned NOT NULL,
  `amount_due` decimal(10,2) NOT NULL,
  `amount_paid` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` enum('paid','partial','unpaid') NOT NULL DEFAULT 'unpaid',
  `paid_date` date DEFAULT NULL,
  `receipt_number` varchar(50) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_student` (`student_id`),
  KEY `idx_category` (`fee_category_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=97 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `student_fees`
--

LOCK TABLES `student_fees` WRITE;
/*!40000 ALTER TABLE `student_fees` DISABLE KEYS */;
INSERT INTO `student_fees` VALUES (1,1,1,1200.00,0.00,'unpaid',NULL,NULL,'2026-10-30 15:55:36','2026-10-30 15:55:36'),(2,1,2,250.00,0.00,'unpaid',NULL,NULL,'2026-10-30 15:55:36','2026-10-30 15:55:36'),(3,1,3,150.00,150.00,'paid','2026-10-06','REC-1001','2026-10-30 15:55:36','2026-10-30 15:55:36'),(4,1,4,180.00,0.00,'unpaid',NULL,NULL,'2026-10-30 15:55:36','2026-10-30 15:55:36'),(5,11,1,1200.00,1200.00,'paid','2026-10-05','REC-1002','2026-10-30 15:55:36','2026-10-30 15:55:36'),(6,11,2,250.00,250.00,'paid','2026-10-06','REC-1003','2026-10-30 15:55:36','2026-10-30 15:55:36'),(7,11,3,150.00,150.00,'paid','2026-10-06','REC-1004','2026-10-30 15:55:36','2026-10-30 15:55:36'),(8,11,4,180.00,180.00,'paid','2026-10-07','REC-1005','2026-10-30 15:55:36','2026-10-30 15:55:36'),(9,2,1,1200.00,1200.00,'paid','2026-10-05','REC-1006','2026-10-30 15:55:36','2026-10-30 15:55:36'),(10,2,2,250.00,250.00,'paid','2026-10-06','REC-1007','2026-10-30 15:55:36','2026-10-30 15:55:36'),(11,2,3,150.00,150.00,'paid','2026-10-06','REC-1008','2026-10-30 15:55:36','2026-10-30 15:55:36'),(12,2,4,180.00,180.00,'paid','2026-10-07','REC-1009','2026-10-30 15:55:36','2026-10-30 15:55:36'),(13,3,1,1200.00,1200.00,'paid','2026-10-05','REC-1010','2026-10-30 15:55:36','2026-10-30 15:55:36'),(14,3,2,250.00,0.00,'unpaid',NULL,NULL,'2026-10-30 15:55:36','2026-10-30 15:55:36'),(15,3,3,150.00,150.00,'paid','2026-10-06','REC-1011','2026-10-30 15:55:36','2026-10-30 15:55:36'),(16,3,4,180.00,180.00,'paid','2026-10-07','REC-1012','2026-10-30 15:55:36','2026-10-30 15:55:36'),(17,4,1,1200.00,600.00,'partial','2026-10-10','REC-1013','2026-10-30 15:55:36','2026-10-30 15:55:36'),(18,4,2,250.00,250.00,'paid','2026-10-06','REC-1014','2026-10-30 15:55:36','2026-10-30 15:55:36'),(19,4,3,150.00,150.00,'paid','2026-10-06','REC-1015','2026-10-30 15:55:36','2026-10-30 15:55:36'),(20,4,4,180.00,180.00,'paid','2026-10-07','REC-1016','2026-10-30 15:55:36','2026-10-30 15:55:36'),(21,5,1,1200.00,0.00,'unpaid',NULL,NULL,'2026-10-30 15:55:36','2026-10-30 15:55:36'),(22,5,2,250.00,250.00,'paid','2026-10-06','REC-1017','2026-10-30 15:55:36','2026-10-30 15:55:36'),(23,5,3,150.00,150.00,'paid','2026-10-06','REC-1018','2026-10-30 15:55:36','2026-10-30 15:55:36'),(24,5,4,180.00,180.00,'paid','2026-10-07','REC-1019','2026-10-30 15:55:36','2026-10-30 15:55:36'),(25,6,1,1200.00,1200.00,'paid','2026-10-05','REC-1020','2026-10-30 15:55:36','2026-10-30 15:55:36'),(26,6,2,250.00,0.00,'unpaid',NULL,NULL,'2026-10-30 15:55:36','2026-10-30 15:55:36'),(27,6,3,150.00,150.00,'paid','2026-10-06','REC-1021','2026-10-30 15:55:36','2026-10-30 15:55:36'),(28,6,4,180.00,0.00,'unpaid',NULL,NULL,'2026-10-30 15:55:36','2026-10-30 15:55:36'),(29,7,1,1200.00,1200.00,'paid','2026-10-05','REC-1022','2026-10-30 15:55:36','2026-10-30 15:55:36'),(30,7,2,250.00,250.00,'paid','2026-10-06','REC-1023','2026-10-30 15:55:36','2026-10-30 15:55:36'),(31,7,3,150.00,150.00,'paid','2026-10-06','REC-1024','2026-10-30 15:55:36','2026-10-30 15:55:36'),(32,7,4,180.00,180.00,'paid','2026-10-07','REC-1025','2026-10-30 15:55:36','2026-10-30 15:55:36'),(33,8,1,1200.00,600.00,'partial','2026-10-10','REC-1026','2026-10-30 15:55:36','2026-10-30 15:55:36'),(34,8,2,250.00,250.00,'paid','2026-10-06','REC-1027','2026-10-30 15:55:36','2026-10-30 15:55:36'),(35,8,3,150.00,150.00,'paid','2026-10-06','REC-1028','2026-10-30 15:55:36','2026-10-30 15:55:36'),(36,8,4,180.00,180.00,'paid','2026-10-07','REC-1029','2026-10-30 15:55:36','2026-10-30 15:55:36'),(37,9,1,1200.00,1200.00,'paid','2026-10-05','REC-1030','2026-10-30 15:55:36','2026-10-30 15:55:36'),(38,9,2,250.00,0.00,'unpaid',NULL,NULL,'2026-10-30 15:55:36','2026-10-30 15:55:36'),(39,9,3,150.00,150.00,'paid','2026-10-06','REC-1031','2026-10-30 15:55:36','2026-10-30 15:55:36'),(40,9,4,180.00,180.00,'paid','2026-10-07','REC-1032','2026-10-30 15:55:36','2026-10-30 15:55:36'),(41,10,1,1200.00,0.00,'unpaid',NULL,NULL,'2026-10-30 15:55:36','2026-10-30 15:55:36'),(42,10,2,250.00,250.00,'paid','2026-10-06','REC-1033','2026-10-30 15:55:36','2026-10-30 15:55:36'),(43,10,3,150.00,150.00,'paid','2026-10-06','REC-1034','2026-10-30 15:55:36','2026-10-30 15:55:36'),(44,10,4,180.00,180.00,'paid','2026-10-07','REC-1035','2026-10-30 15:55:36','2026-10-30 15:55:36'),(45,12,1,1200.00,1200.00,'paid','2026-10-05','REC-1036','2026-10-30 15:55:36','2026-10-30 15:55:36'),(46,12,2,250.00,250.00,'paid','2026-10-06','REC-1037','2026-10-30 15:55:36','2026-10-30 15:55:36'),(47,12,3,150.00,150.00,'paid','2026-10-06','REC-1038','2026-10-30 15:55:36','2026-10-30 15:55:36'),(48,12,4,180.00,180.00,'paid','2026-10-07','REC-1039','2026-10-30 15:55:36','2026-10-30 15:55:36'),(49,13,1,1200.00,600.00,'partial','2026-10-10','REC-1040','2026-10-30 15:55:36','2026-10-30 15:55:36'),(50,13,2,250.00,0.00,'unpaid',NULL,NULL,'2026-10-30 15:55:36','2026-10-30 15:55:36'),(51,13,3,150.00,150.00,'paid','2026-10-06','REC-1041','2026-10-30 15:55:36','2026-10-30 15:55:36'),(52,13,4,180.00,0.00,'unpaid',NULL,NULL,'2026-10-30 15:55:36','2026-10-30 15:55:36'),(53,14,1,1200.00,1200.00,'paid','2026-10-05','REC-1042','2026-10-30 15:55:36','2026-10-30 15:55:36'),(54,14,2,250.00,250.00,'paid','2026-10-06','REC-1043','2026-10-30 15:55:36','2026-10-30 15:55:36'),(55,14,3,150.00,150.00,'paid','2026-10-06','REC-1044','2026-10-30 15:55:36','2026-10-30 15:55:36'),(56,14,4,180.00,180.00,'paid','2026-10-07','REC-1045','2026-10-30 15:55:36','2026-10-30 15:55:36'),(57,15,1,1200.00,1200.00,'paid','2026-10-05','REC-1046','2026-10-30 15:55:36','2026-10-30 15:55:36'),(58,15,2,250.00,250.00,'paid','2026-10-06','REC-1047','2026-10-30 15:55:36','2026-10-30 15:55:36'),(59,15,3,150.00,150.00,'paid','2026-10-06','REC-1048','2026-10-30 15:55:36','2026-10-30 15:55:36'),(60,15,4,180.00,180.00,'paid','2026-10-07','REC-1049','2026-10-30 15:55:36','2026-10-30 15:55:36'),(61,16,1,1200.00,0.00,'unpaid',NULL,NULL,'2026-10-30 15:55:36','2026-10-30 15:55:36'),(62,16,2,250.00,0.00,'unpaid',NULL,NULL,'2026-10-30 15:55:36','2026-10-30 15:55:36'),(63,16,3,150.00,150.00,'paid','2026-10-06','REC-1050','2026-10-30 15:55:36','2026-10-30 15:55:36'),(64,16,4,180.00,180.00,'paid','2026-10-07','REC-1051','2026-10-30 15:55:36','2026-10-30 15:55:36'),(65,17,1,1200.00,600.00,'partial','2026-10-10','REC-1052','2026-10-30 15:55:36','2026-10-30 15:55:36'),(66,17,2,250.00,250.00,'paid','2026-10-06','REC-1053','2026-10-30 15:55:36','2026-10-30 15:55:36'),(67,17,3,150.00,150.00,'paid','2026-10-06','REC-1054','2026-10-30 15:55:36','2026-10-30 15:55:36'),(68,17,4,180.00,180.00,'paid','2026-10-07','REC-1055','2026-10-30 15:55:36','2026-10-30 15:55:36'),(69,18,1,1200.00,1200.00,'paid','2026-10-05','REC-1056','2026-10-30 15:55:36','2026-10-30 15:55:36'),(70,18,2,250.00,250.00,'paid','2026-10-06','REC-1057','2026-10-30 15:55:36','2026-10-30 15:55:36'),(71,18,3,150.00,150.00,'paid','2026-10-06','REC-1058','2026-10-30 15:55:36','2026-10-30 15:55:36'),(72,18,4,180.00,180.00,'paid','2026-10-07','REC-1059','2026-10-30 15:55:36','2026-10-30 15:55:36'),(73,19,1,1200.00,1200.00,'paid','2026-10-05','REC-1060','2026-10-30 15:55:36','2026-10-30 15:55:36'),(74,19,2,250.00,0.00,'unpaid',NULL,NULL,'2026-10-30 15:55:36','2026-10-30 15:55:36'),(75,19,3,150.00,150.00,'paid','2026-10-06','REC-1061','2026-10-30 15:55:36','2026-10-30 15:55:36'),(76,19,4,180.00,0.00,'unpaid',NULL,NULL,'2026-10-30 15:55:36','2026-10-30 15:55:36'),(77,20,1,1200.00,1200.00,'paid','2026-10-05','REC-1062','2026-10-30 15:55:36','2026-10-30 15:55:36'),(78,20,2,250.00,250.00,'paid','2026-10-06','REC-1063','2026-10-30 15:55:36','2026-10-30 15:55:36'),(79,20,3,150.00,150.00,'paid','2026-10-06','REC-1064','2026-10-30 15:55:36','2026-10-30 15:55:36'),(80,20,4,180.00,180.00,'paid','2026-10-07','REC-1065','2026-10-30 15:55:36','2026-10-30 15:55:36'),(81,21,1,1200.00,0.00,'unpaid',NULL,NULL,'2026-10-30 15:55:36','2026-10-30 15:55:36'),(82,21,2,250.00,250.00,'paid','2026-10-06','REC-1066','2026-10-30 15:55:36','2026-10-30 15:55:36'),(83,21,3,150.00,150.00,'paid','2026-10-06','REC-1067','2026-10-30 15:55:36','2026-10-30 15:55:36'),(84,21,4,180.00,180.00,'paid','2026-10-07','REC-1068','2026-10-30 15:55:36','2026-10-30 15:55:36'),(85,22,1,1200.00,1200.00,'paid','2026-10-05','REC-1069','2026-10-30 15:55:36','2026-10-30 15:55:36'),(86,22,2,250.00,0.00,'unpaid',NULL,NULL,'2026-10-30 15:55:36','2026-10-30 15:55:36'),(87,22,3,150.00,150.00,'paid','2026-10-06','REC-1070','2026-10-30 15:55:36','2026-10-30 15:55:36'),(88,22,4,180.00,180.00,'paid','2026-10-07','REC-1071','2026-10-30 15:55:36','2026-10-30 15:55:36'),(89,23,1,1200.00,1200.00,'paid','2026-10-05','REC-1072','2026-10-30 15:55:36','2026-10-30 15:55:36'),(90,23,2,250.00,250.00,'paid','2026-10-06','REC-1073','2026-10-30 15:55:36','2026-10-30 15:55:36'),(91,23,3,150.00,150.00,'paid','2026-10-06','REC-1074','2026-10-30 15:55:36','2026-10-30 15:55:36'),(92,23,4,180.00,180.00,'paid','2026-10-07','REC-1075','2026-10-30 15:55:36','2026-10-30 15:55:36'),(93,24,1,1200.00,1200.00,'paid','2026-10-05','REC-1076','2026-10-30 15:55:36','2026-10-30 15:55:36'),(94,24,2,250.00,250.00,'paid','2026-10-06','REC-1077','2026-10-30 15:55:36','2026-10-30 15:55:36'),(95,24,3,150.00,150.00,'paid','2026-10-06','REC-1078','2026-10-30 15:55:36','2026-10-30 15:55:36'),(96,24,4,180.00,180.00,'paid','2026-10-07','REC-1079','2026-10-30 15:55:36','2026-10-30 15:55:36');
/*!40000 ALTER TABLE `student_fees` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `students`
--

DROP TABLE IF EXISTS `students`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `students` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `class_id` int(10) unsigned DEFAULT NULL,
  `admission_number` varchar(40) NOT NULL,
  `date_of_birth` date DEFAULT NULL,
  `gender` enum('male','female','other') DEFAULT NULL,
  `address` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_students_user` (`user_id`),
  UNIQUE KEY `uq_students_adm_no` (`admission_number`),
  KEY `idx_students_class` (`class_id`),
  CONSTRAINT `fk_students_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_students_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=25 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `students`
--

LOCK TABLES `students` WRITE;
/*!40000 ALTER TABLE `students` DISABLE KEYS */;
INSERT INTO `students` VALUES (1,6,1,'DEMO-0001',NULL,'male',NULL,'2026-10-20 21:38:42'),(2,10,1,'DEMO-0002',NULL,'female',NULL,'2026-10-20 21:38:42'),(3,11,1,'DEMO-0003',NULL,'male',NULL,'2026-10-20 21:38:42'),(4,12,1,'DEMO-0004',NULL,'male',NULL,'2026-10-20 21:38:42'),(5,13,1,'DEMO-0005',NULL,'female',NULL,'2026-10-20 21:38:42'),(6,14,1,'DEMO-0006',NULL,'male',NULL,'2026-10-20 21:38:42'),(7,15,1,'DEMO-0007',NULL,'female',NULL,'2026-10-20 21:38:42'),(8,16,1,'DEMO-0008',NULL,'male',NULL,'2026-10-20 21:38:42'),(9,17,1,'DEMO-0009',NULL,'female',NULL,'2026-10-20 21:38:42'),(10,18,1,'DEMO-0010',NULL,'female',NULL,'2026-10-20 21:38:42'),(11,7,2,'DEMO-0011',NULL,'male',NULL,'2026-10-20 21:38:42'),(12,19,2,'DEMO-0012',NULL,'female',NULL,'2026-10-20 21:38:42'),(13,20,2,'DEMO-0013',NULL,'male',NULL,'2026-10-20 21:38:42'),(14,21,2,'DEMO-0014',NULL,'male',NULL,'2026-10-20 21:38:42'),(15,22,2,'DEMO-0015',NULL,'female',NULL,'2026-10-20 21:38:42'),(16,23,2,'DEMO-0016',NULL,'male',NULL,'2026-10-20 21:38:42'),(17,24,2,'DEMO-0017',NULL,'female',NULL,'2026-10-20 21:38:42'),(18,25,2,'DEMO-0018',NULL,'male',NULL,'2026-10-20 21:38:42'),(19,26,2,'DEMO-0019',NULL,'female',NULL,'2026-10-20 21:38:42'),(20,27,2,'DEMO-0020',NULL,'female',NULL,'2026-10-20 21:38:42'),(21,28,1,'ADM-TEST-3848','2010-05-14','female','12 Park Street, City','2026-10-20 21:58:10'),(22,29,1,'ADM-TEST-6574','2010-05-14','female','12 Park Street, City','2026-10-20 22:11:25'),(23,30,1,'ADM-T-46284','2011-03-21','female','77 Lake View Road','2026-10-20 22:20:57'),(24,31,1,'ADM-T-12486','2011-03-21','female','77 Lake View Road','2026-10-20 22:36:11');
/*!40000 ALTER TABLE `students` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `subjects`
--

DROP TABLE IF EXISTS `subjects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `subjects` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `code` varchar(20) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_subjects_code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `subjects`
--

LOCK TABLES `subjects` WRITE;
/*!40000 ALTER TABLE `subjects` DISABLE KEYS */;
INSERT INTO `subjects` VALUES (1,'Mathematics','DEMO-MATH','2026-10-20 21:38:42'),(2,'English Language','DEMO-ENG','2026-10-20 21:38:42'),(3,'Science','DEMO-SCI','2026-10-20 21:38:42'),(4,'Social Studies','DEMO-SOC','2026-10-20 21:38:42'),(5,'Computer Science','DEMO-CS','2026-10-20 21:38:42');
/*!40000 ALTER TABLE `subjects` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `syllabus`
--

DROP TABLE IF EXISTS `syllabus`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `syllabus` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `class_subject_id` int(10) unsigned NOT NULL,
  `unit_number` tinyint(3) unsigned NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `created_by` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_syl` (`class_subject_id`,`unit_number`),
  KEY `fk_syl_creator` (`created_by`),
  CONSTRAINT `fk_syl_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_syl_cs` FOREIGN KEY (`class_subject_id`) REFERENCES `class_subjects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `syllabus`
--

LOCK TABLES `syllabus` WRITE;
/*!40000 ALTER TABLE `syllabus` DISABLE KEYS */;
INSERT INTO `syllabus` VALUES (1,1,1,'Algebraic Expressions & Identities','Variables, constants, monomial/binomial multiplication, and standard algebraic identities.',3,'2026-10-30 14:44:39'),(2,1,2,'Linear Equations in One Variable','Solving linear equations with variables on both sides, word problems.',3,'2026-10-30 14:44:39'),(3,1,3,'Understanding Quadrilaterals & Geometry','Polygons, angle sum property, parallelograms and special quadrilaterals.',3,'2026-10-30 14:44:39'),(4,3,1,'Crop Production & Management','Agricultural practices, irrigation techniques, crop protection and storage.',3,'2026-10-30 14:44:39'),(5,3,2,'Microorganisms: Friend and Foe','Classification of bacteria, fungi, viruses, and antibiotic applications.',3,'2026-10-30 14:44:39');
/*!40000 ALTER TABLE `syllabus` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `timetable_slots`
--

DROP TABLE IF EXISTS `timetable_slots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `timetable_slots` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `class_id` int(10) unsigned NOT NULL,
  `class_subject_id` int(10) unsigned DEFAULT NULL,
  `period_id` int(10) unsigned NOT NULL,
  `day_of_week` tinyint(4) NOT NULL COMMENT '1=Mon 2=Tue 3=Wed 4=Thu 5=Fri',
  `academic_year_id` int(10) unsigned NOT NULL,
  `room` varchar(40) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_slot` (`class_id`,`period_id`,`day_of_week`,`academic_year_id`),
  KEY `idx_ts_cs` (`class_subject_id`),
  KEY `idx_ts_ay` (`academic_year_id`),
  KEY `fk_ts_period` (`period_id`),
  CONSTRAINT `fk_ts_ay` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ts_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ts_cs` FOREIGN KEY (`class_subject_id`) REFERENCES `class_subjects` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ts_period` FOREIGN KEY (`period_id`) REFERENCES `periods` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=61 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `timetable_slots`
--

LOCK TABLES `timetable_slots` WRITE;
/*!40000 ALTER TABLE `timetable_slots` DISABLE KEYS */;
INSERT INTO `timetable_slots` VALUES (1,1,1,1,1,1,'Room 201'),(2,1,2,2,1,1,'Room 201'),(3,1,3,3,1,1,'Room 201'),(4,1,4,5,1,1,'Room 201'),(5,1,5,6,1,1,'Room 201'),(6,1,1,7,1,1,'Room 201'),(7,1,2,1,2,1,'Room 201'),(8,1,3,2,2,1,'Room 201'),(9,1,1,3,2,1,'Room 201'),(10,1,5,5,2,1,'Room 201'),(11,1,4,6,2,1,'Room 201'),(12,1,2,7,2,1,'Room 201'),(13,1,3,1,3,1,'Room 201'),(14,1,1,2,3,1,'Room 201'),(15,1,2,3,3,1,'Room 201'),(16,1,4,5,3,1,'Room 201'),(17,1,1,6,3,1,'Room 201'),(18,1,3,7,3,1,'Room 201'),(19,1,1,1,4,1,'Room 201'),(20,1,4,2,4,1,'Room 201'),(21,1,5,3,4,1,'Room 201'),(22,1,2,5,4,1,'Room 201'),(23,1,3,6,4,1,'Room 201'),(24,1,4,7,4,1,'Room 201'),(25,1,5,1,5,1,'Room 201'),(26,1,2,2,5,1,'Room 201'),(27,1,3,3,5,1,'Room 201'),(28,1,1,5,5,1,'Room 201'),(29,1,4,6,5,1,'Room 201'),(30,1,5,7,5,1,'Room 201'),(31,2,6,1,1,1,'Room 304'),(32,2,7,2,1,1,'Room 304'),(33,2,8,3,1,1,'Room 304'),(34,2,9,5,1,1,'Room 304'),(35,2,10,6,1,1,'Room 304'),(36,2,6,7,1,1,'Room 304'),(37,2,7,1,2,1,'Room 304'),(38,2,8,2,2,1,'Room 304'),(39,2,6,3,2,1,'Room 304'),(40,2,10,5,2,1,'Room 304'),(41,2,9,6,2,1,'Room 304'),(42,2,7,7,2,1,'Room 304'),(43,2,8,1,3,1,'Room 304'),(44,2,6,2,3,1,'Room 304'),(45,2,7,3,3,1,'Room 304'),(46,2,9,5,3,1,'Room 304'),(47,2,6,6,3,1,'Room 304'),(48,2,8,7,3,1,'Room 304'),(49,2,6,1,4,1,'Room 304'),(50,2,9,2,4,1,'Room 304'),(51,2,10,3,4,1,'Room 304'),(52,2,7,5,4,1,'Room 304'),(53,2,8,6,4,1,'Room 304'),(54,2,9,7,4,1,'Room 304'),(55,2,10,1,5,1,'Room 304'),(56,2,7,2,5,1,'Room 304'),(57,2,8,3,5,1,'Room 304'),(58,2,6,5,5,1,'Room 304'),(59,2,9,6,5,1,'Room 304'),(60,2,10,7,5,1,'Room 304');
/*!40000 ALTER TABLE `timetable_slots` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `email` varchar(180) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('principal','admin','teacher','student','parent') NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role` (`role`)
) ENGINE=InnoDB AUTO_INCREMENT=32 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'Dr. Priya Nair','principal@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','principal',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(2,'Ravi Menon','admin@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','admin',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(3,'Ms. Ananya Sharma','teacher1@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','teacher',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(4,'Mr. Kiran Bose','teacher2@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','teacher',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(5,'Ms. Divya Pillai','teacher3@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','teacher',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(6,'Aarav Mehta','student1@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(7,'Sanya Kapoor','student2@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(8,'Raj Mehta','parent1@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','parent',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(9,'Sunita Kapoor','parent2@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','parent',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(10,'Arjun Singh','stu_arjun_singh@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(11,'Pooja Desai','stu_pooja_desai@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(12,'Rohan Verma','stu_rohan_verma@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(13,'Meera Iyer','stu_meera_iyer@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(14,'Siddharth Rao','stu_siddharth_rao@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(15,'Ananya Gupta','stu_ananya_gupta@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(16,'Kabir Joshi','stu_kabir_joshi@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(17,'Priya Kumar','stu_priya_kumar@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(18,'Riya Shah','stu_riya_shah@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(19,'Dev Malhotra','stu_dev_malhotra@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(20,'Tanya Bose','stu_tanya_bose@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(21,'Ishaan Nair','stu_ishaan_nair@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(22,'Kavya Pillai','stu_kavya_pillai@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(23,'Aditya Sharma','stu_aditya_sharma@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(24,'Nisha Patel','stu_nisha_patel@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(25,'Vikram Menon','stu_vikram_menon@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(26,'Lavanya Das','stu_lavanya_das@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(27,'Rahul Tiwari','stu_rahul_tiwari@demo.caspa','$2y$10$9TGaSbSfB8rKRYgaVRR6U.kAZY58.eiHhCR5m72AIXdLcc7.VrEBe','student',1,'2026-10-20 21:38:42','2026-10-20 21:38:42'),(28,'Kavita Roy','newstudent.1836@demo.caspa','$2y$10$iR0qV5TwD2qBtYWSa6tWKeBtSxW7mB30rSI5fNuMqJlm1pH8z7Eby','student',1,'2026-10-20 21:58:10','2026-10-20 21:58:10'),(29,'Kavita Roy','newstudent.3803@demo.caspa','$2y$10$4xdIttxEp1R7Nt6gon0ns.Ot/SjA5reA3zCqp.bu9x977cFm2yeky','student',1,'2026-10-20 22:11:25','2026-10-20 22:11:25'),(30,'Deepika Patel','student.30662@demo.caspa','$2y$10$nY0jy/m4w/Yt0o4FdqjwgeqjWruI/773bjQndAY0keZreEHcjuMmu','student',1,'2026-10-20 22:20:57','2026-10-20 22:20:57'),(31,'Deepika Patel','student.64012@demo.caspa','$2y$10$6n/.6kR2pAP3/dcJ2Zd/cu1yU5aWpXuP9sdismwOdgWhF3G2z4Acy','student',1,'2026-10-20 22:36:11','2026-10-20 22:36:11');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping routines for database 'edunexa'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-11-02 23:18:57
