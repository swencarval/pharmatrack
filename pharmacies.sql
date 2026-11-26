-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Oct 29, 2026 at 11:25 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `pharmatrack`
--

-- --------------------------------------------------------

--
-- Table structure for table `pharmacies`
--

CREATE TABLE `pharmacies` (
  `pharmacy_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `address` varchar(255) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `email` varchar(255) NOT NULL,
  `username` varchar(32) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `password_encrypted` text DEFAULT NULL,
  `status` enum('pending','active','inactive') NOT NULL DEFAULT 'pending',
  `last_login` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pharmacies`
--

INSERT INTO `pharmacies` (`pharmacy_id`, `name`, `address`, `phone`, `email`, `username`, `password_hash`, `password_encrypted`, `status`, `last_login`, `created_at`) VALUES
(5, 'CarePlus Pharmacy', '12 Station Road, Virar West', '9876500001', 'careplus@example.com', 'careplus', '$2y$10$jcQfxFlC5ZtjMB.1Pt21neLjjUTo556C0jcjKdU9AjYOOQuqdE0GO', 'F0t823Jk5Ub33cSWhjafo6XNPwU093Imjr3aSl0ZXu6r8VM=', 'active', '2026-10-29 15:37:52', '2026-10-29 08:47:31'),
(6, 'HealthFirst Chemist', '4 Market Lane, Nalasopara', '9876500002', 'healthfirst@example.com', 'healthfirst', '$2y$10$00Wd2shQ74IDCUsTQMoa9uZ.dJbYUYyDjEmljqgGKfIkfRiwlJNmC', 'bNullQnH7+OXJrRE7Xyfh7wHm7w1aH+x616L6KBc6MzAhrEgYw==', 'active', NULL, '2026-10-29 08:47:31'),
(7, 'MediHub Store', '88 Link Road, Vasai', '9876500003', 'medihub@example.com', 'medihub', '$2y$10$oex0hT7OBgWmpIKJgtzuy.Z4mQ11vi94R2SZaM72enI.n8SHcurMS', 'G2bIXpmIta5m+tuNA3TblG/JyRDELB9XsuJU2lzDUAN8fgQ=', 'inactive', NULL, '2026-10-29 08:47:31'),
(13, 'zipray medi', 'hgcduc, dbdh', '8983815972', 'la519@gmail.com', 'bai', '$2y$10$FDzg.n4sjekB1VQq/Rh77.FOS1DB9Un0CHoSS5I/PW3JM66jw1zya', 'sBVBhDfCY9B7Fr0WE2U6ycavr9NK6t8tfUN1YFadzgKrJ1zQ', 'active', '2026-10-29 14:25:13', '2026-10-29 08:53:25');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `pharmacies`
--
ALTER TABLE `pharmacies`
  ADD PRIMARY KEY (`pharmacy_id`),
  ADD UNIQUE KEY `uq_pharmacies_phone` (`phone`),
  ADD UNIQUE KEY `uq_pharmacies_email` (`email`),
  ADD UNIQUE KEY `uq_pharmacies_username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `pharmacies`
--
ALTER TABLE `pharmacies`
  MODIFY `pharmacy_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
