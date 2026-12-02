-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 02, 2026 at 07:46 AM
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
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `admin_id` int(10) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `username` varchar(32) DEFAULT NULL,
  `email` varchar(255) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('super_admin','admin') NOT NULL DEFAULT 'admin',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `last_login` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`admin_id`, `name`, `username`, `email`, `password_hash`, `role`, `is_active`, `last_login`, `created_at`) VALUES
(7, 'admin', 'admin', 'admin@gmail.com', '$2y$10$i8AZDIuYhHy17QV5k8NiKuhJOTN2hUMyYHtbYpLpHvIg03IbWNwla', 'super_admin', 1, '2026-12-02 11:55:40', '2026-10-29 08:47:29');

-- --------------------------------------------------------

--
-- Table structure for table `cart`
--

CREATE TABLE `cart` (
  `cart_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `medicine_id` int(10) UNSIGNED NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `added_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `chatbot_faqs`
--

CREATE TABLE `chatbot_faqs` (
  `faq_id` int(10) UNSIGNED NOT NULL,
  `question` varchar(255) NOT NULL,
  `answer` text NOT NULL,
  `category` varchar(100) NOT NULL DEFAULT 'General',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `chatbot_faqs`
--

INSERT INTO `chatbot_faqs` (`faq_id`, `question`, `answer`, `category`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'What is PharmaTrack?', 'PharmaTrack is a website that helps you find medicines and nearby medical stores in one place. It is a final-year diploma project.', 'General', 1, '2026-11-30 04:56:05', '2026-11-30 04:56:05'),
(2, 'How do I search for a medicine?', 'Type the medicine name into the search bar on the home page, or open the Medicines section and browse by category.', 'Medicine Search', 1, '2026-11-30 04:56:05', '2026-11-30 04:56:05'),
(3, 'How do I create a customer account?', 'Click Register at the top of the home page, fill in the requested details, and submit the form. After that you can log in.', 'Account', 1, '2026-11-30 04:56:05', '2026-11-30 04:56:05'),
(4, 'How do I log in?', 'Click Login at the top of the home page and enter the details you used when you registered. After you log in, your name appears in the menu.', 'Account', 1, '2026-11-30 04:56:05', '2026-11-30 04:56:05'),
(5, 'I forgot my password. What should I do?', 'A password reset feature may not be available yet. Please open Customer Support, or contact the PharmaTrack team, and explain the problem so they can help.', 'Account', 1, '2026-11-30 04:56:05', '2026-11-30 04:56:05'),
(6, 'How do I use the pharmacy finder?', 'Open the Nearby Medical Stores section on the home page. Search by area or PIN code, or allow the site to use your location. A store appearing in the list does not confirm that a medicine is in stock, so please contact the store to check.', 'Pharmacy Finder', 1, '2026-11-30 04:56:05', '2026-11-30 04:56:05'),
(7, 'How do I place an order?', 'Search for a medicine, add it to your cart, log in, and continue to checkout. If a step is not available yet, the site will tell you.', 'Orders', 1, '2026-11-30 04:56:05', '2026-11-30 04:56:05'),
(8, 'How do I view my order history?', 'Log in, open your account menu at the top of the page, and choose My Orders.', 'Orders', 1, '2026-11-30 04:56:05', '2026-11-30 04:56:05'),
(9, 'How do I contact customer support?', 'Log in, open your account menu, choose Customer Support, and send your question using the form. Replies from the team appear in the same section.', 'Support', 1, '2026-11-30 04:56:05', '2026-11-30 04:56:05'),
(10, 'How do I report an issue?', 'Open Customer Support from your account menu and describe the problem, such as wrong information or something that is not working. Please do not include your password in the message.', 'Support', 1, '2026-11-30 04:56:05', '2026-11-30 04:56:05'),
(11, 'How do I use the chatbot?', 'Click the chat button at the bottom-right corner and type your question. The chatbot answers general questions about using PharmaTrack. For things that change, such as medicine availability, prices, your orders and your support requests, it looks up the current information.', 'Chatbot', 1, '2026-11-30 04:56:05', '2026-11-30 04:56:05');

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
(10, 'xyz', 'First Aid', 'ww', NULL, NULL, 'jj', 'ww', 'www', 0, 1, '2026-11-27 07:44:16', '2026-11-27 07:44:16'),
(11, 'llllllll', 'Digestive', 'sssssssssssssssssssss', NULL, NULL, 'ee', 'dddddddddd', '300mg', 0, 1, '2026-11-30 10:34:27', '2026-11-30 10:34:27'),
(12, 'tonic', 'Cold & Cough', 'ddddddddddd', NULL, NULL, 'sorrr', '1-1-1', '1000 mg', 0, 1, '2026-11-30 10:49:47', '2026-11-30 10:49:47'),
(13, '5y5y', 'Pain & Fever', 'y', NULL, NULL, 't6y', 't', 'y', 0, 0, '2026-12-02 06:23:19', '2026-12-02 06:26:26');

-- --------------------------------------------------------

--
-- Table structure for table `orders`
--

CREATE TABLE `orders` (
  `order_id` int(10) UNSIGNED NOT NULL,
  `order_number` varchar(24) NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `pharmacy_id` int(10) UNSIGNED DEFAULT NULL,
  `pharmacy_name` varchar(150) DEFAULT NULL,
  `order_date` datetime NOT NULL DEFAULT current_timestamp(),
  `order_status` enum('Order Placed','Confirmed','Preparing','Out for Delivery','Delivered','Cancelled') NOT NULL DEFAULT 'Order Placed',
  `payment_method` varchar(100) NOT NULL,
  `payment_status` enum('Pay on delivery','Paid','Refund initiated','Cancelled') NOT NULL DEFAULT 'Pay on delivery',
  `payment_ref` varchar(100) DEFAULT NULL,
  `delivery_address` varchar(500) NOT NULL,
  `delivery_phone` varchar(20) DEFAULT NULL,
  `expected_delivery` date DEFAULT NULL,
  `delivered_at` datetime DEFAULT NULL,
  `items_total` decimal(10,2) NOT NULL,
  `delivery_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `discount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total_amount` decimal(10,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `orders`
--

INSERT INTO `orders` (`order_id`, `order_number`, `user_id`, `pharmacy_id`, `pharmacy_name`, `order_date`, `order_status`, `payment_method`, `payment_status`, `payment_ref`, `delivery_address`, `delivery_phone`, `expected_delivery`, `delivered_at`, `items_total`, `delivery_fee`, `discount`, `total_amount`, `created_at`, `updated_at`) VALUES
(1, 'PT03D6BF90E554', 9, 5, 'CarePlus Pharmacy', '2026-11-30 12:49:53', 'Order Placed', 'Cash on Delivery', 'Pay on delivery', NULL, 'xyzaaaaaaaaaaaa', NULL, NULL, NULL, 22.00, 0.00, 0.00, 22.00, '2026-11-30 07:19:53', '2026-11-30 07:19:53'),
(2, 'PT189260CAB841', 9, 6, 'HealthFirst Chemist', '2026-11-30 12:49:53', 'Delivered', 'Cash on Delivery', 'Pay on delivery', NULL, 'xyzaaaaaaaaaaaa', NULL, NULL, NULL, 430.00, 0.00, 0.00, 430.00, '2026-11-30 07:19:53', '2026-11-30 07:21:05'),
(3, 'PTFD58F260466E', 9, 5, 'CarePlus Pharmacy', '2026-11-30 16:01:45', 'Cancelled', 'Cash on Delivery', 'Cancelled', NULL, 'xyzaaaaaaaaaaaa', NULL, NULL, NULL, 22.00, 0.00, 0.00, 22.00, '2026-11-30 10:31:45', '2026-11-30 10:32:58'),
(4, 'PTA631B129A17C', 9, 6, 'HealthFirst Chemist', '2026-11-30 16:01:45', 'Out for Delivery', 'Cash on Delivery', 'Pay on delivery', NULL, 'xyzaaaaaaaaaaaa', NULL, NULL, NULL, 198.00, 0.00, 0.00, 198.00, '2026-11-30 10:31:45', '2026-11-30 10:32:38'),
(5, 'PT36C42DD43013', 13, 13, 'zipray medi', '2026-11-30 16:33:13', 'Order Placed', 'Cash on Delivery', 'Pay on delivery', NULL, 'hhhhhhhhhhhhhhhhhhhh', NULL, NULL, NULL, 100.00, 0.00, 0.00, 100.00, '2026-11-30 11:03:13', '2026-11-30 11:03:13'),
(6, 'PT0AAC114ED83F', 13, 16, 'new angle', '2026-11-30 16:33:13', 'Order Placed', 'Cash on Delivery', 'Pay on delivery', NULL, 'hhhhhhhhhhhhhhhhhhhh', NULL, NULL, NULL, 14997.00, 0.00, 0.00, 14997.00, '2026-11-30 11:03:13', '2026-11-30 11:03:13'),
(7, 'PT825378B9A005', 9, 13, 'zipray medi', '2026-11-30 16:40:21', 'Out for Delivery', 'Cash on Delivery', 'Pay on delivery', NULL, 'xyzaaaaaaaaaaaa', NULL, NULL, NULL, 300.00, 0.00, 0.00, 300.00, '2026-11-30 11:10:21', '2026-11-30 11:10:36'),
(8, 'PTE8C51121643A', 9, 6, 'HealthFirst Chemist', '2026-12-02 11:36:54', 'Order Placed', 'Cash on Delivery', 'Pay on delivery', NULL, 'xyzaaaaaaaaaaaa', NULL, NULL, NULL, 430.00, 0.00, 0.00, 430.00, '2026-12-02 06:06:54', '2026-12-02 06:06:54'),
(9, 'PT0C5ED4F02A08', 9, 13, 'zipray medi', '2026-12-02 11:36:54', 'Order Placed', 'Cash on Delivery', 'Pay on delivery', NULL, 'xyzaaaaaaaaaaaa', NULL, NULL, NULL, 100.00, 0.00, 0.00, 100.00, '2026-12-02 06:06:54', '2026-12-02 06:06:54'),
(10, 'PT0701D1A1F24B', 9, 16, 'new angle', '2026-12-02 11:36:54', 'Order Placed', 'Cash on Delivery', 'Pay on delivery', NULL, 'xyzaaaaaaaaaaaa', NULL, NULL, NULL, 4999.00, 0.00, 0.00, 4999.00, '2026-12-02 06:06:54', '2026-12-02 06:06:54'),
(11, 'PTCDD2A6E2914A', 9, 6, 'HealthFirst Chemist', '2026-12-02 11:45:33', 'Order Placed', 'Cash on Delivery', 'Pay on delivery', NULL, 'xyzaaaaaaaaaaaa', NULL, NULL, NULL, 331.00, 0.00, 0.00, 331.00, '2026-12-02 06:15:33', '2026-12-02 06:15:33'),
(12, 'PT556F54F14182', 9, 5, 'CarePlus Pharmacy', '2026-12-02 11:52:01', 'Order Placed', 'Cash on Delivery', 'Pay on delivery', NULL, 'xyzaaaaaaaaaaaa', NULL, NULL, NULL, 22.00, 0.00, 0.00, 22.00, '2026-12-02 06:22:01', '2026-12-02 06:22:01'),
(13, 'PT3912E13D7115', 9, 6, 'HealthFirst Chemist', '2026-12-02 11:52:01', 'Order Placed', 'Cash on Delivery', 'Pay on delivery', NULL, 'xyzaaaaaaaaaaaa', NULL, NULL, NULL, 430.00, 0.00, 0.00, 430.00, '2026-12-02 06:22:01', '2026-12-02 06:22:01'),
(14, 'PTB55F665F7EC2', 9, 13, 'zipray medi', '2026-12-02 11:52:01', 'Order Placed', 'Cash on Delivery', 'Pay on delivery', NULL, 'xyzaaaaaaaaaaaa', NULL, NULL, NULL, 100.00, 0.00, 0.00, 100.00, '2026-12-02 06:22:01', '2026-12-02 06:22:01'),
(15, 'PT0256D930B447', 9, 16, 'new angle', '2026-12-02 11:52:01', 'Order Placed', 'Cash on Delivery', 'Pay on delivery', NULL, 'xyzaaaaaaaaaaaa', NULL, NULL, NULL, 4999.00, 0.00, 0.00, 4999.00, '2026-12-02 06:22:01', '2026-12-02 06:22:01'),
(16, 'PT5F6AAAD90FCD', 9, 6, 'HealthFirst Chemist', '2026-12-02 11:57:35', 'Order Placed', 'Cash on Delivery', 'Pay on delivery', NULL, 'xyzaaaaaaaaaaaa', NULL, NULL, NULL, 331.00, 0.00, 0.00, 331.00, '2026-12-02 06:27:35', '2026-12-02 06:27:35'),
(17, 'PTAC07E8CB534B', 9, 13, 'zipray medi', '2026-12-02 11:57:35', 'Order Placed', 'Cash on Delivery', 'Pay on delivery', NULL, 'xyzaaaaaaaaaaaa', NULL, NULL, NULL, 100.00, 0.00, 0.00, 100.00, '2026-12-02 06:27:35', '2026-12-02 06:27:35'),
(18, 'PT092E9B398930', 9, 16, 'new angle', '2026-12-02 11:57:35', 'Order Placed', 'Cash on Delivery', 'Pay on delivery', NULL, 'xyzaaaaaaaaaaaa', NULL, NULL, NULL, 4999.00, 0.00, 0.00, 4999.00, '2026-12-02 06:27:35', '2026-12-02 06:27:35'),
(19, 'PT61C141CB7E65', 9, 6, 'HealthFirst Chemist', '2026-12-02 11:57:46', 'Delivered', 'Cash on Delivery', 'Pay on delivery', NULL, 'xyzaaaaaaaaaaaa', NULL, NULL, NULL, 331.00, 0.00, 0.00, 331.00, '2026-12-02 06:27:46', '2026-12-02 06:29:11'),
(20, 'PTA0946222952B', 9, 13, 'zipray medi', '2026-12-02 11:57:46', 'Out for Delivery', 'Cash on Delivery', 'Pay on delivery', NULL, 'xyzaaaaaaaaaaaa', NULL, NULL, NULL, 100.00, 0.00, 0.00, 100.00, '2026-12-02 06:27:46', '2026-12-02 06:29:09'),
(21, 'PT508CDABF1DDB', 9, 16, 'new angle', '2026-12-02 11:57:46', 'Cancelled', 'Cash on Delivery', 'Cancelled', NULL, 'xyzaaaaaaaaaaaa', NULL, NULL, NULL, 4999.00, 0.00, 0.00, 4999.00, '2026-12-02 06:27:46', '2026-12-02 06:29:06');

-- --------------------------------------------------------

--
-- Table structure for table `order_items`
--

CREATE TABLE `order_items` (
  `order_item_id` int(10) UNSIGNED NOT NULL,
  `order_id` int(10) UNSIGNED NOT NULL,
  `medicine_id` int(10) UNSIGNED DEFAULT NULL,
  `medicine_name` varchar(150) NOT NULL,
  `quantity` int(10) UNSIGNED NOT NULL,
  `unit_price` decimal(10,2) NOT NULL,
  `line_total` decimal(12,2) GENERATED ALWAYS AS (`quantity` * `unit_price`) STORED,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `order_items`
--

INSERT INTO `order_items` (`order_item_id`, `order_id`, `medicine_id`, `medicine_name`, `quantity`, `unit_price`, `created_at`) VALUES
(1, 1, 4, 'xxxyz', 1, 22.00, '2026-11-30 07:19:53'),
(2, 2, 6, 'ss', 1, 331.00, '2026-11-30 07:19:53'),
(3, 2, 10, 'xyz', 1, 99.00, '2026-11-30 07:19:53'),
(4, 3, 4, 'xxxyz', 1, 22.00, '2026-11-30 10:31:45'),
(5, 4, 10, 'xyz', 2, 99.00, '2026-11-30 10:31:45'),
(6, 5, 11, 'llllllll', 1, 100.00, '2026-11-30 11:03:13'),
(7, 6, 12, 'tonic', 3, 4999.00, '2026-11-30 11:03:13'),
(8, 7, 11, 'llllllll', 3, 100.00, '2026-11-30 11:10:21'),
(9, 8, 6, 'ss', 1, 331.00, '2026-12-02 06:06:54'),
(10, 8, 10, 'xyz', 1, 99.00, '2026-12-02 06:06:54'),
(11, 9, 11, 'llllllll', 1, 100.00, '2026-12-02 06:06:54'),
(12, 10, 12, 'tonic', 1, 4999.00, '2026-12-02 06:06:54'),
(13, 11, 6, 'ss', 1, 331.00, '2026-12-02 06:15:33'),
(14, 12, 4, 'xxxyz', 1, 22.00, '2026-12-02 06:22:01'),
(15, 13, 6, 'ss', 1, 331.00, '2026-12-02 06:22:01'),
(16, 13, 10, 'xyz', 1, 99.00, '2026-12-02 06:22:01'),
(17, 14, 11, 'llllllll', 1, 100.00, '2026-12-02 06:22:01'),
(18, 15, 12, 'tonic', 1, 4999.00, '2026-12-02 06:22:01'),
(19, 16, 6, 'ss', 1, 331.00, '2026-12-02 06:27:35'),
(20, 17, 11, 'llllllll', 1, 100.00, '2026-12-02 06:27:35'),
(21, 18, 12, 'tonic', 1, 4999.00, '2026-12-02 06:27:35'),
(22, 19, 6, 'ss', 1, 331.00, '2026-12-02 06:27:46'),
(23, 20, 11, 'llllllll', 1, 100.00, '2026-12-02 06:27:46'),
(24, 21, 12, 'tonic', 1, 4999.00, '2026-12-02 06:27:46');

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
(5, 'CarePlus Pharmacy', '12 Station Road, Virar West', '9876500001', 'careplus@example.com', 'careplus', '$2y$10$jcQfxFlC5ZtjMB.1Pt21neLjjUTo556C0jcjKdU9AjYOOQuqdE0GO', 'F0t823Jk5Ub33cSWhjafo6XNPwU093Imjr3aSl0ZXu6r8VM=', 'active', '2026-12-02 11:55:24', '2026-10-29 08:47:31'),
(6, 'HealthFirst Chemist', '4 Market Lane, Nalasopara', '9876500002', 'healthfirst@example.com', 'healthfirst', '$2y$10$00Wd2shQ74IDCUsTQMoa9uZ.dJbYUYyDjEmljqgGKfIkfRiwlJNmC', 'bNullQnH7+OXJrRE7Xyfh7wHm7w1aH+x616L6KBc6MzAhrEgYw==', 'active', '2026-11-27 12:59:24', '2026-10-29 08:47:31'),
(13, 'zipray medi', 'hgcduc, dbdh', '8983815972', 'la519@gmail.com', 'bai', '$2y$10$FDzg.n4sjekB1VQq/Rh77.FOS1DB9Un0CHoSS5I/PW3JM66jw1zya', 'sBVBhDfCY9B7Fr0WE2U6ycavr9NK6t8tfUN1YFadzgKrJ1zQ', 'active', '2026-10-29 14:25:13', '2026-10-29 08:53:25'),
(16, 'new angle', '88 Link Road, Vasai', '9876500333', 'newangle@example.com', 'newangle', '$2y$10$sT986z4/gfg8GWWkisGJU.vW2KZAWQ.mp1QhzXvTMvV/LChZt.lam', 'j4eF1tuihltxu6xxkDvF6NN9qiyZ6YPMzm5fKXWWWwIM8gEB', 'active', '2026-11-30 16:18:25', '2026-11-30 10:36:15');

-- --------------------------------------------------------

--
-- Table structure for table `pharmacy_medicines`
--

CREATE TABLE `pharmacy_medicines` (
  `id` int(10) UNSIGNED NOT NULL,
  `pharmacy_id` int(10) UNSIGNED NOT NULL,
  `medicine_id` int(10) UNSIGNED NOT NULL,
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `quantity` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `stock_status` enum('in_stock','low_stock','out_of_stock') NOT NULL DEFAULT 'out_of_stock',
  `last_updated` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pharmacy_medicines`
--

INSERT INTO `pharmacy_medicines` (`id`, `pharmacy_id`, `medicine_id`, `price`, `quantity`, `stock_status`, `last_updated`) VALUES
(4, 5, 4, 22.00, 121, 'in_stock', '2026-12-02 06:22:01'),
(6, 6, 5, 332.50, 33, 'in_stock', '2026-11-27 07:30:09'),
(7, 6, 6, 331.00, 334, 'in_stock', '2026-12-02 06:27:46'),
(11, 6, 10, 99.00, 62, 'in_stock', '2026-12-02 06:22:01'),
(12, 13, 11, 100.00, 62, 'in_stock', '2026-12-02 06:27:46'),
(13, 16, 12, 4999.00, 3, 'low_stock', '2026-12-02 06:27:46');

-- --------------------------------------------------------

--
-- Table structure for table `support_tickets`
--

CREATE TABLE `support_tickets` (
  `ticket_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `subject` varchar(150) NOT NULL,
  `message` text NOT NULL,
  `status` enum('Open','In Progress','Resolved','Closed') NOT NULL DEFAULT 'Open',
  `admin_reply` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `support_tickets`
--

INSERT INTO `support_tickets` (`ticket_id`, `user_id`, `subject`, `message`, `status`, `admin_reply`, `created_at`, `updated_at`) VALUES
(2, 9, 'ssddd', 'jjjjjjjjjjjjjjjjjjjjjjjjjjjjjjjjj', 'Open', 'grgrgrghhghghh', '2026-11-27 09:47:34', '2026-12-02 06:28:42'),
(4, 9, 'sor', 'the medicine was not deliveryed', 'Open', 'huut', '2026-12-02 06:28:23', '2026-12-02 06:29:01');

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
(4, 'bai', 'ghorphad@gmail.com', '7276053707', 'bhuiagon, behind chruch', '$2y$10$YFmyz7UQZFhsJeJc8YUW9OYiIwlqqGtef00A3o2r.w8g3dTtVGGz.', NULL, '2026-10-28 21:12:34', 'active', '2026-10-28 15:41:44'),
(8, 'ggg', 'gg@gmail.com', '6666655555', 'xyzpppppppppppppppp', '$2y$10$mdeJPyRg7RMTxhkK7idv9u9Gia0Q/BPuqev0.sABT8D/NY9WTWYsi', NULL, '2026-10-29 15:26:11', 'blocked', '2026-10-29 09:50:50'),
(9, 'rr', 'rr@gmail.com', '6666655559', 'xyzaaaaaaaaaaaa', '$2y$10$h4LdXswRwIMVOnz7qgmA7uwBT9T1V.ARIbDVu4orL/LJK32jr/7aG', 'vw8ZhdJxZmnU3u+RyNLmg8ZknH3LnnM0pxsCPUaO/ubTdyE7DQ==', '2026-12-02 12:06:27', 'active', '2026-11-27 07:08:00'),
(13, 'ss', 'ss@gmail.com', '9665266774', 'hhhhhhhhhhhhhhhhhhhh', '$2y$10$lvVTj3nCohGPF9I8J59hEeb.TNxb5Y/2VUPCI.WBpQXHHyLZJ.NEK', 'LXud3iHGmjcFjkTKqTjVYq4Gp2475W8Fcx2DGC5gXggReqSudg==', '2026-11-30 16:30:44', 'active', '2026-11-30 11:00:44');

-- --------------------------------------------------------

--
-- Table structure for table `wishlist_items`
--

CREATE TABLE `wishlist_items` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `medicine_id` int(10) UNSIGNED NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `wishlist_items`
--

INSERT INTO `wishlist_items` (`user_id`, `medicine_id`, `created_at`) VALUES
(9, 6, '2026-11-30 10:31:01'),
(9, 10, '2026-11-30 10:31:04');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`admin_id`),
  ADD UNIQUE KEY `uq_admins_email` (`email`),
  ADD UNIQUE KEY `uq_admins_username` (`username`);

--
-- Indexes for table `cart`
--
ALTER TABLE `cart`
  ADD PRIMARY KEY (`cart_id`),
  ADD UNIQUE KEY `uq_cart_user_medicine` (`user_id`,`medicine_id`),
  ADD KEY `idx_cart_medicine` (`medicine_id`);

--
-- Indexes for table `chatbot_faqs`
--
ALTER TABLE `chatbot_faqs`
  ADD PRIMARY KEY (`faq_id`),
  ADD UNIQUE KEY `uq_faq_question` (`question`),
  ADD KEY `idx_faq_active_category` (`is_active`,`category`);

--
-- Indexes for table `medicines`
--
ALTER TABLE `medicines`
  ADD PRIMARY KEY (`medicine_id`),
  ADD KEY `idx_medicines_name` (`medicine_name`),
  ADD KEY `idx_medicines_category` (`category`);

--
-- Indexes for table `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`order_id`),
  ADD UNIQUE KEY `uq_orders_order_number` (`order_number`),
  ADD KEY `idx_orders_user_date` (`user_id`,`order_date`),
  ADD KEY `idx_orders_status_date` (`order_status`,`order_date`),
  ADD KEY `idx_orders_pharmacy_date` (`pharmacy_id`,`order_date`);

--
-- Indexes for table `order_items`
--
ALTER TABLE `order_items`
  ADD PRIMARY KEY (`order_item_id`),
  ADD KEY `idx_order_items_order` (`order_id`),
  ADD KEY `idx_order_items_medicine` (`medicine_id`);

--
-- Indexes for table `pharmacies`
--
ALTER TABLE `pharmacies`
  ADD PRIMARY KEY (`pharmacy_id`),
  ADD UNIQUE KEY `uq_pharmacies_phone` (`phone`),
  ADD UNIQUE KEY `uq_pharmacies_email` (`email`),
  ADD UNIQUE KEY `uq_pharmacies_username` (`username`);

--
-- Indexes for table `pharmacy_medicines`
--
ALTER TABLE `pharmacy_medicines`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_pharmacy_medicine` (`pharmacy_id`,`medicine_id`),
  ADD KEY `idx_pm_medicine_status` (`medicine_id`,`stock_status`);

--
-- Indexes for table `support_tickets`
--
ALTER TABLE `support_tickets`
  ADD PRIMARY KEY (`ticket_id`),
  ADD KEY `idx_tickets_user_created` (`user_id`,`created_at`),
  ADD KEY `idx_tickets_status` (`status`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `uq_users_email` (`email`),
  ADD UNIQUE KEY `uq_users_phone` (`phone`);

--
-- Indexes for table `wishlist_items`
--
ALTER TABLE `wishlist_items`
  ADD PRIMARY KEY (`user_id`,`medicine_id`),
  ADD KEY `idx_wishlist_medicine` (`medicine_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `admin_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `cart`
--
ALTER TABLE `cart`
  MODIFY `cart_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;

--
-- AUTO_INCREMENT for table `chatbot_faqs`
--
ALTER TABLE `chatbot_faqs`
  MODIFY `faq_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `medicines`
--
ALTER TABLE `medicines`
  MODIFY `medicine_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `orders`
--
ALTER TABLE `orders`
  MODIFY `order_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- AUTO_INCREMENT for table `order_items`
--
ALTER TABLE `order_items`
  MODIFY `order_item_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=25;

--
-- AUTO_INCREMENT for table `pharmacies`
--
ALTER TABLE `pharmacies`
  MODIFY `pharmacy_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `pharmacy_medicines`
--
ALTER TABLE `pharmacy_medicines`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `support_tickets`
--
ALTER TABLE `support_tickets`
  MODIFY `ticket_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `cart`
--
ALTER TABLE `cart`
  ADD CONSTRAINT `fk_cart_medicine` FOREIGN KEY (`medicine_id`) REFERENCES `medicines` (`medicine_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_cart_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `orders`
--
ALTER TABLE `orders`
  ADD CONSTRAINT `fk_orders_pharmacy` FOREIGN KEY (`pharmacy_id`) REFERENCES `pharmacies` (`pharmacy_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE;

--
-- Constraints for table `order_items`
--
ALTER TABLE `order_items`
  ADD CONSTRAINT `fk_order_items_medicine` FOREIGN KEY (`medicine_id`) REFERENCES `medicines` (`medicine_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_order_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `pharmacy_medicines`
--
ALTER TABLE `pharmacy_medicines`
  ADD CONSTRAINT `fk_pm_medicine` FOREIGN KEY (`medicine_id`) REFERENCES `medicines` (`medicine_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pm_pharmacy` FOREIGN KEY (`pharmacy_id`) REFERENCES `pharmacies` (`pharmacy_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `support_tickets`
--
ALTER TABLE `support_tickets`
  ADD CONSTRAINT `fk_tickets_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
