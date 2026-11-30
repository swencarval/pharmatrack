-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 27, 2026 at 01:38 PM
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
-- Table structure for table `medicines`
--

CREATE TABLE `medicines` (
  `medicine_id` int(10) UNSIGNED NOT NULL,
  `medicine_name` varchar(150) NOT NULL,
  `category` varchar(100) NOT NULL DEFAULT 'Uncategorized',
  `description` text DEFAULT NULL,
  `price` decimal(10,2) DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  `manufacturer` varchar(150) DEFAULT NULL,
  `dosage_form` varchar(50) DEFAULT NULL,
  `strength` varchar(50) DEFAULT NULL,
  `requires_prescription` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ;

--
-- Dumping data for table `medicines`
--

INSERT INTO `medicines` (`medicine_id`, `medicine_name`, `category`, `description`, `price`, `image`, `manufacturer`, `dosage_form`, `strength`, `requires_prescription`, `is_active`, `created_at`, `updated_at`) VALUES
(4, 'xxxyz', 'Pain & Fever', 'fff', NULL, NULL, 'aaa', '1-1-1', '200 mg', 0, 1, '2026-11-27 07:27:24', '2026-11-27 07:28:27'),
(5, 'kkkk', 'Hydration', 'll', NULL, NULL, 'dd', 'ssiii', '200 mg', 1, 1, '2026-11-27 07:30:09', '2026-11-27 07:30:09'),
(6, 'ss', 'Digestive', 'ss', NULL, NULL, 'ssss', 'ssiii', '200 mg', 0, 1, '2026-11-27 07:40:45', '2026-11-27 07:40:45'),
(7, 'hhh', 'Supplements', 'll', NULL, NULL, 'ss', 'ssiii', '200 mg', 0, 0, '2026-11-27 07:41:28', '2026-11-27 07:53:18'),
(8, 'aa', 'Pain & Fever', NULL, NULL, NULL, 'aaa', '1-1-1', '200 mg', 0, 0, '2026-11-27 07:42:36', '2026-11-27 07:53:05'),
(9, 'aa', 'Pain & Fever', 'ss', NULL, NULL, 'aa', 'ss', 'ss', 0, 0, '2026-11-27 07:43:27', '2026-11-27 07:53:15'),
(10, 'xyz', 'First Aid', 'ww', NULL, NULL, 'jj', 'ww', 'www', 0, 1, '2026-11-27 07:44:16', '2026-11-27 07:44:16');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `medicines`
--
ALTER TABLE `medicines`
  ADD PRIMARY KEY (`medicine_id`),
  ADD KEY `idx_medicines_name` (`medicine_name`),
  ADD KEY `idx_medicines_category` (`category`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `medicines`
--
ALTER TABLE `medicines`
  MODIFY `medicine_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
