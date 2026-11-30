-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 27, 2026 at 01:39 PM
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
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(255) NOT NULL,
  `phone` varchar(15) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `password_encrypted` text DEFAULT NULL,
  `last_login` datetime DEFAULT NULL,
  `account_status` enum('active','blocked') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `name`, `email`, `phone`, `address`, `password_hash`, `password_encrypted`, `last_login`, `account_status`, `created_at`) VALUES
(3, 'hdhd', 'dyswgd@gmail.com', '8983815971', 'fgmkjhdc, dbhvbd', '$2y$10$ecDrEiNhp7Gf8EhZH6drnuC32ksK68hQE7k.kMHCVXxT9A.lWKH82', NULL, '2026-10-28 21:00:03', 'active', '2026-10-28 15:28:11'),
(4, 'bai', 'ghorphad@gmail.com', '7276053707', 'bhuiagon, behind chruch', '$2y$10$YFmyz7UQZFhsJeJc8YUW9OYiIwlqqGtef00A3o2r.w8g3dTtVGGz.', NULL, '2026-10-28 21:12:34', 'active', '2026-10-28 15:41:44'),
(8, 'ggg', 'gg@gmail.com', '6666655555', 'xyzpppppppppppppppp', '$2y$10$mdeJPyRg7RMTxhkK7idv9u9Gia0Q/BPuqev0.sABT8D/NY9WTWYsi', NULL, '2026-10-29 15:26:11', 'active', '2026-10-29 09:50:50'),
(9, 'rr', 'rr@gmail.com', '6666655559', 'xyzaaaaaaaaaaaa', '$2y$10$h4LdXswRwIMVOnz7qgmA7uwBT9T1V.ARIbDVu4orL/LJK32jr/7aG', NULL, '2026-11-27 14:54:39', 'active', '2026-11-27 07:08:00');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `uq_users_email` (`email`),
  ADD UNIQUE KEY `uq_users_phone` (`phone`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
