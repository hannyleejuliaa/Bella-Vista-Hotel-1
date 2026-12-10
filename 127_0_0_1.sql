-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 28, 2026 at 10:32 AM
-- Server version: 10.11.19-MariaDB
-- PHP Version: 8.5.13

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `bella-vista-hotel`
--
CREATE DATABASE IF NOT EXISTS `bella-vista-hotel` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `bella-vista-hotel`;

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `admin_id` int(11) NOT NULL,
  `fullname` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`admin_id`, `fullname`, `email`, `password`) VALUES
(1, 'Russel Hirang', 'russelhirang@admin.com', '$2y$12$56c2NXm0Q3l5YDKWWuXL5uijFf.n7HmtJoU33FCDGACUrHPVNae3K'),
(2, 'Hanny Talan', 'hannytalan@admin.com', '$2y$12$F/JRv5ja1TZcu04kJznYNe8gtrG47jWFJlPNqXDiKB02u7yoSSKjK'),
(3, 'Dave Villapando', 'davevillapando@admin.com', '$2y$12$DkSLZftXxLVut8dbo.gPAeeH344.a135HH9L11kWh91kU4tARgOKO'),
(4, 'Steven Villanueva', 'stevenvillanueva@admin.com', '$2y$12$5ssskmBEN2VdZ2ghkHADuePgSYSeyrqIEpvrk063KWXc2RbORTtLK'),
(5, 'Riell Mendoza', 'riellmendoza@admin.com', '$2y$12$W08bJKoSJbkzAoiqsq0zq.FofPLGIyFqLqzxuqXZCcQIIqqBQVj4a'),
(6, 'Renz Sandoval', 'renzsandoval@admin.com', '$2y$12$byj2h9VXuMtikfHPVe8qlegM8dCgyRepLQRdxNGBEPoLockvr9yKi');

-- --------------------------------------------------------

--
-- Table structure for table `admin_activity_logs`
--

CREATE TABLE `admin_activity_logs` (
  `log_id` int(11) NOT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `admin_name` varchar(120) NOT NULL,
  `event` varchar(40) NOT NULL,
  `details` varchar(255) NOT NULL DEFAULT '',
  `ip_address` varchar(45) NOT NULL DEFAULT '',
  `device` varchar(80) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admin_activity_logs`
--

INSERT INTO `admin_activity_logs` (`log_id`, `admin_id`, `admin_name`, `event`, `details`, `ip_address`, `device`, `created_at`) VALUES
(1, 3, 'Dave Villapando', 'Logout', 'Signed out of the admin portal', 'localhost', 'Edge on Windows', '2026-11-27 19:58:07'),
(2, 1, 'Russel Hirang', 'Logout', 'Signed out of the admin portal', 'localhost', 'Edge on Windows', '2026-11-27 20:00:13'),
(3, 1, 'Russel Hirang', 'Logout', 'Signed out of the admin portal', 'localhost', 'Edge on Windows', '2026-11-27 20:10:25'),
(4, 1, 'Russel Hirang', 'Reservation', 'Changed reservation #14 from Pending to Confirmed', 'localhost', 'Edge on Windows', '2026-11-28 03:55:27'),
(5, 1, 'Russel Hirang', 'Reservation', 'Changed reservation #14 from Confirmed to Completed', 'localhost', 'Edge on Windows', '2026-11-28 03:56:25'),
(6, 1, 'Russel Hirang', 'Reservation', 'Security deposit of reservation #14 marked as Refunded', 'localhost', 'Edge on Windows', '2026-11-28 03:56:38'),
(7, 1, 'Russel Hirang', 'Reservation', 'Security deposit of reservation #13 marked as Refunded', 'localhost', 'Edge on Windows', '2026-11-28 03:56:41'),
(8, 1, 'Russel Hirang', 'Reservation', 'Security deposit of reservation #12 marked as Withheld', 'localhost', 'Edge on Windows', '2026-11-28 03:56:47'),
(9, 1, 'Russel Hirang', 'Reservation', 'Changed reservation #15 from Pending to Confirmed', 'localhost', 'Chrome on Windows', '2026-11-28 16:05:43'),
(10, 1, 'Russel Hirang', 'Reservation', 'Changed reservation #15 from Confirmed to Completed', 'localhost', 'Chrome on Windows', '2026-11-28 16:05:47'),
(11, 1, 'Russel Hirang', 'Logout', 'Signed out of the admin portal', 'localhost', 'Chrome on Windows', '2026-11-28 16:05:50'),
(12, 1, 'Russel Hirang', 'Reservation', 'Changed reservation #16 from Pending to Confirmed', 'localhost', 'Chrome on Windows', '2026-11-28 16:23:16'),
(13, 1, 'Russel Hirang', 'Logout', 'Signed out of the admin portal', 'localhost', 'Chrome on Windows', '2026-11-28 16:23:20'),
(14, 1, 'Russel Hirang', 'Reservation', 'Changed reservation #17 from Pending to Confirmed', 'localhost', 'Chrome on Windows', '2026-11-28 16:24:53'),
(15, 1, 'Russel Hirang', 'Reservation', 'Changed reservation #17 from Confirmed to Completed', 'localhost', 'Chrome on Windows', '2026-11-28 16:25:01'),
(16, 1, 'Russel Hirang', 'Logout', 'Signed out of the admin portal', 'localhost', 'Chrome on Windows', '2026-11-28 16:25:03'),
(17, 1, 'Russel Hirang', 'Reservation', 'Changed reservation #18 from Pending to Confirmed', 'localhost', 'Chrome on Windows', '2026-11-28 16:50:17'),
(18, 1, 'Russel Hirang', 'Logout', 'Signed out of the admin portal', 'localhost', 'Chrome on Windows', '2026-11-28 16:50:20');

-- --------------------------------------------------------

--
-- Table structure for table `admin_presence`
--

CREATE TABLE `admin_presence` (
  `admin_id` int(11) NOT NULL,
  `logged_in` tinyint(1) NOT NULL DEFAULT 0,
  `last_seen` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admin_presence`
--

INSERT INTO `admin_presence` (`admin_id`, `logged_in`, `last_seen`) VALUES
(1, 0, '2026-11-28 16:50:20'),
(2, 1, '2026-11-27 19:56:36'),
(3, 0, '2026-11-27 19:58:07');

-- --------------------------------------------------------

--
-- Table structure for table `invoices`
--

CREATE TABLE `invoices` (
  `invoice_id` int(11) NOT NULL,
  `reservation_id` int(11) NOT NULL,
  `invoice_date` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `payment_id` int(11) NOT NULL,
  `reservation_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` varchar(50) DEFAULT NULL,
  `payment_status` varchar(30) DEFAULT 'Pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `reservations`
--

CREATE TABLE `reservations` (
  `reservation_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `room_id` int(11) NOT NULL,
  `fullname` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `contact` varchar(30) NOT NULL,
  `check_in` date NOT NULL,
  `check_out` date NOT NULL,
  `guests` int(11) NOT NULL,
  `total_amount` decimal(10,2) NOT NULL,
  `extra_fee_total` decimal(10,2) NOT NULL DEFAULT 0.00,
  `downpayment` decimal(10,2) NOT NULL DEFAULT 0.00,
  `balance` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` varchar(30) DEFAULT 'Pending',
  `security_deposit` decimal(10,2) NOT NULL DEFAULT 0.00,
  `deposit_status` varchar(20) NOT NULL DEFAULT 'Held'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `reservations`
--

INSERT INTO `reservations` (`reservation_id`, `user_id`, `room_id`, `fullname`, `email`, `contact`, `check_in`, `check_out`, `guests`, `total_amount`, `extra_fee_total`, `downpayment`, `balance`, `status`, `security_deposit`, `deposit_status`) VALUES
(1, 3, 1, 'dave villapando', 'daverusselvillapando667@gmail.com', '09938591534', '2026-11-22', '2026-11-26', 1, 6000.00, 0.00, 3000.00, 3000.00, 'Completed', 0.00, 'Held'),
(2, 1, 7, 'Dave Russel Villapando', 'daverusselvillapando667@gmail.com', '09123456692', '2026-11-24', '2026-11-25', 12, 18750.00, 0.00, 9375.00, 9375.00, 'Completed', 0.00, 'Held'),
(3, 1, 4, 'Dave Russel Villapando', 'daverusselvillapando667@gmail.com', '09123456692', '2026-11-24', '2026-11-25', 2, 7500.00, 0.00, 3750.00, 3750.00, 'Completed', 0.00, 'Held'),
(4, 5, 4, 'Jake D. Dog', 'qwerty@gmail.com', '09123456692', '2026-11-26', '2026-11-28', 2, 16500.00, 0.00, 8250.00, 8250.00, 'Completed', 0.00, 'Held'),
(5, NULL, 7, 'Jake D. Dog', 'qwerty@gmail.com', '09123456692', '2026-11-25', '2026-11-26', 2, 18750.00, 0.00, 9375.00, 9375.00, 'Completed', 0.00, 'Held'),
(6, NULL, 3, 'Jake D. Dog', 'qwerty@gmail.com', '09123456692', '2026-11-25', '2026-11-26', 2, 5125.00, 0.00, 2562.50, 2562.50, 'Completed', 0.00, 'Held'),
(7, 5, 4, 'Jake D. Dog', 'qwerty@gmail.com', '09123456692', '2026-11-25', '2026-11-26', 2, 8250.00, 0.00, 4125.00, 4125.00, 'Completed', 0.00, 'Held'),
(8, NULL, 1, 'Jake D. Dog', 'qwerty@gmail.com', '09123456692', '2026-11-25', '2026-11-26', 2, 4375.00, 0.00, 2187.50, 2187.50, 'Completed', 0.00, 'Held'),
(9, NULL, 4, 'Jake D. Dog', 'qwerty@gmail.com', '09123456692', '2026-11-25', '2026-11-26', 2, 7500.00, 0.00, 3750.00, 3750.00, 'Completed', 0.00, 'Held'),
(10, NULL, 7, 'darren', 'hirangrussel@gmail.com', '+639705629910', '2026-11-27', '2026-11-28', 3, 18750.00, 0.00, 9375.00, 9375.00, 'Completed', 0.00, 'Held'),
(11, NULL, 4, 'darren', 'hirangrussel@gmail.com', '+639705629910', '2026-12-04', '2026-12-05', 5, 9375.00, 0.00, 4687.50, 4687.50, 'Cancelled', 0.00, 'Held'),
(12, NULL, 6, 'darren', 'hirangrussel@gmail.com', '+639705629910', '2026-11-28', '2026-11-29', 1, 7875.00, 0.00, 3150.00, 3150.00, 'Completed', 2000.00, 'Withheld'),
(13, NULL, 4, 'darren', 'hirangrussel@gmail.com', '+639705629910', '2026-11-27', '2026-11-28', 3, 7500.00, 0.00, 3000.00, 3000.00, 'Completed', 2000.00, 'Refunded'),
(14, NULL, 4, 'darren', 'hirangrussel@gmail.com', '+639705629910', '2026-11-28', '2026-11-29', 7, 11375.00, 1000.00, 4550.00, 4550.00, 'Completed', 2000.00, 'Refunded'),
(15, 6, 1, 'villanueva mark steven m', 'qwertyui@gmail.com', '09938591534', '2026-11-28', '2026-11-29', 1, 4375.00, 0.00, 1750.00, 1750.00, 'Completed', 2000.00, 'Held'),
(16, 6, 1, 'villanueva mark steven m', 'qwertyui@gmail.com', '09938591534', '2026-11-28', '2026-11-29', 2, 4375.00, 0.00, 1750.00, 1750.00, 'Confirmed', 2000.00, 'Held'),
(18, 6, 3, 'villanueva mark steven m', 'qwertyui@gmail.com', '09938591534', '2026-11-28', '2026-12-17', 2, 83125.00, 0.00, 33250.00, 33250.00, 'Confirmed', 2000.00, 'Held');

-- --------------------------------------------------------

--
-- Table structure for table `rooms`
--

CREATE TABLE `rooms` (
  `room_id` int(11) NOT NULL,
  `room_name` varchar(100) NOT NULL,
  `room_type` varchar(50) NOT NULL DEFAULT 'Standard',
  `description` text DEFAULT NULL,
  `price` decimal(10,2) NOT NULL,
  `base_capacity` int(11) NOT NULL,
  `max_capacity` int(11) NOT NULL DEFAULT 1,
  `extra_after` int(11) NOT NULL DEFAULT 0,
  `extra_fee` decimal(10,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `rooms`
--

INSERT INTO `rooms` (`room_id`, `room_name`, `room_type`, `description`, `price`, `base_capacity`, `max_capacity`, `extra_after`, `extra_fee`) VALUES
(1, 'Standard Room(A)', 'Standard', 'Cozy room for couples, friends, or small groups', 3500.00, 2, 3, 2, 0.00),
(2, 'Standard Room(B)', 'Standard', 'Cozy room for couples, friends, or small groups', 3500.00, 2, 3, 2, 0.00),
(3, 'Standard Room(C)', 'Standard', 'Cozy room for couples, friends, or small groups', 3500.00, 2, 3, 2, 0.00),
(4, 'Family Room(A)', 'Family', 'Spacious room for families and larger groups', 6000.00, 4, 5, 4, 0.00),
(5, 'Family Room(B)', 'Family', 'Spacious room for families and larger groups', 6000.00, 4, 5, 4, 0.00),
(6, 'Family Room(C)', 'Family', 'Spacious room for families and larger groups', 6000.00, 4, 5, 4, 0.00),
(7, 'Event Hall', 'Event Hall', 'Open-air hall for gatherings and celebrations', 15000.00, 30, 40, 30, 0.00);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `fullname` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `user_type` enum('guest','member') DEFAULT 'member'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `fullname`, `email`, `password`, `user_type`) VALUES
(1, 'Villapando Dave russel', 'daverusselvillapando667@gmail.com', '$2y$10$fnK2Xm72dxuK9wbena4Gx.uHbn2A/KPyNKu5Jr4QKA0fVycwtz7R2', 'member'),
(2, 'steven Villanueva', 'villanuevasteven@gmail.com', '$2y$10$qaM1WvOC1SXhyH3W5UQKcuDMctrznhEuGm8Za10v/QCbzm0dvGN8u', 'member'),
(3, 'Villanueva, Mark Steven M', 'arcccc@gmail.com', '$2y$10$XDqmfN2c/MsumnyU5ex9yOW89Nfd4d/j.dPO/l8zfZQW.uiXkh7mi', 'member'),
(4, 'Dave Russel Villapando', 'hirangrussel@gmail.com', '$2y$10$iM.hTIQuE7ryyDVWqwuIiOW91rYHEd3me7f0rRkYeTDUNzpSz.VSy', 'member'),
(5, 'Jake D. Dog', 'qwerty@gmail.com', '$2y$10$e4rWapey7EvbAIpLha4vgeYp.ihwowRNW6W3zsXPLSVzR7MMTv1bW', 'member'),
(6, 'villanueva mark steven m', 'qwertyui@gmail.com', '$2y$12$9ArTPtiW7lC6UkVgfrdn2.RiYeTB4lS5ugLKWmRPyMTTq7xS0RlDq', 'member');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`admin_id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `admin_activity_logs`
--
ALTER TABLE `admin_activity_logs`
  ADD PRIMARY KEY (`log_id`),
  ADD KEY `idx_created` (`created_at`),
  ADD KEY `idx_admin` (`admin_id`);

--
-- Indexes for table `admin_presence`
--
ALTER TABLE `admin_presence`
  ADD PRIMARY KEY (`admin_id`);

--
-- Indexes for table `invoices`
--
ALTER TABLE `invoices`
  ADD PRIMARY KEY (`invoice_id`),
  ADD KEY `reservation_id` (`reservation_id`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`payment_id`),
  ADD KEY `reservation_id` (`reservation_id`);

--
-- Indexes for table `reservations`
--
ALTER TABLE `reservations`
  ADD PRIMARY KEY (`reservation_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `room_id` (`room_id`);

--
-- Indexes for table `rooms`
--
ALTER TABLE `rooms`
  ADD PRIMARY KEY (`room_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `admin_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1591;

--
-- AUTO_INCREMENT for table `admin_activity_logs`
--
ALTER TABLE `admin_activity_logs`
  MODIFY `log_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT for table `invoices`
--
ALTER TABLE `invoices`
  MODIFY `invoice_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `payment_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `reservations`
--
ALTER TABLE `reservations`
  MODIFY `reservation_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT for table `rooms`
--
ALTER TABLE `rooms`
  MODIFY `room_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `invoices`
--
ALTER TABLE `invoices`
  ADD CONSTRAINT `invoices_ibfk_1` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`reservation_id`);

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`reservation_id`);

--
-- Constraints for table `reservations`
--
ALTER TABLE `reservations`
  ADD CONSTRAINT `reservations_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `reservations_ibfk_2` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`room_id`);
--
-- Database: `phpmyadmin`
--
CREATE DATABASE IF NOT EXISTS `phpmyadmin` DEFAULT CHARACTER SET utf8mb3 COLLATE utf8mb3_bin;
USE `phpmyadmin`;

-- --------------------------------------------------------

--
-- Table structure for table `pma__bookmark`
--

CREATE TABLE `pma__bookmark` (
  `id` int(10) UNSIGNED NOT NULL,
  `dbase` varchar(255) NOT NULL DEFAULT '',
  `user` varchar(255) NOT NULL DEFAULT '',
  `label` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL DEFAULT '',
  `query` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Bookmarks';

-- --------------------------------------------------------

--
-- Table structure for table `pma__central_columns`
--

CREATE TABLE `pma__central_columns` (
  `db_name` varchar(64) NOT NULL,
  `col_name` varchar(64) NOT NULL,
  `col_type` varchar(64) NOT NULL,
  `col_length` text DEFAULT NULL,
  `col_collation` varchar(64) NOT NULL,
  `col_isNull` tinyint(1) NOT NULL,
  `col_extra` varchar(255) DEFAULT '',
  `col_default` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Central list of columns';

-- --------------------------------------------------------

--
-- Table structure for table `pma__column_info`
--

CREATE TABLE `pma__column_info` (
  `id` int(5) UNSIGNED NOT NULL,
  `db_name` varchar(64) NOT NULL DEFAULT '',
  `table_name` varchar(64) NOT NULL DEFAULT '',
  `column_name` varchar(64) NOT NULL DEFAULT '',
  `comment` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL DEFAULT '',
  `mimetype` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL DEFAULT '',
  `transformation` varchar(255) NOT NULL DEFAULT '',
  `transformation_options` varchar(255) NOT NULL DEFAULT '',
  `input_transformation` varchar(255) NOT NULL DEFAULT '',
  `input_transformation_options` varchar(255) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Column information for phpMyAdmin';

-- --------------------------------------------------------

--
-- Table structure for table `pma__designer_settings`
--

CREATE TABLE `pma__designer_settings` (
  `username` varchar(64) NOT NULL,
  `settings_data` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Settings related to Designer';

-- --------------------------------------------------------

--
-- Table structure for table `pma__export_templates`
--

CREATE TABLE `pma__export_templates` (
  `id` int(5) UNSIGNED NOT NULL,
  `username` varchar(64) NOT NULL,
  `export_type` varchar(10) NOT NULL,
  `template_name` varchar(64) NOT NULL,
  `template_data` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Saved export templates';

-- --------------------------------------------------------

--
-- Table structure for table `pma__favorite`
--

CREATE TABLE `pma__favorite` (
  `username` varchar(64) NOT NULL,
  `tables` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Favorite tables';

-- --------------------------------------------------------

--
-- Table structure for table `pma__history`
--

CREATE TABLE `pma__history` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `username` varchar(64) NOT NULL DEFAULT '',
  `db` varchar(64) NOT NULL DEFAULT '',
  `table` varchar(64) NOT NULL DEFAULT '',
  `timevalue` timestamp NOT NULL DEFAULT current_timestamp(),
  `sqlquery` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='SQL history for phpMyAdmin';

-- --------------------------------------------------------

--
-- Table structure for table `pma__navigationhiding`
--

CREATE TABLE `pma__navigationhiding` (
  `username` varchar(64) NOT NULL,
  `item_name` varchar(64) NOT NULL,
  `item_type` varchar(64) NOT NULL,
  `db_name` varchar(64) NOT NULL,
  `table_name` varchar(64) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Hidden items of navigation tree';

-- --------------------------------------------------------

--
-- Table structure for table `pma__pdf_pages`
--

CREATE TABLE `pma__pdf_pages` (
  `db_name` varchar(64) NOT NULL DEFAULT '',
  `page_nr` int(10) UNSIGNED NOT NULL,
  `page_descr` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='PDF relation pages for phpMyAdmin';

-- --------------------------------------------------------

--
-- Table structure for table `pma__recent`
--

CREATE TABLE `pma__recent` (
  `username` varchar(64) NOT NULL,
  `tables` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Recently accessed tables';

--
-- Dumping data for table `pma__recent`
--

INSERT INTO `pma__recent` (`username`, `tables`) VALUES
('root', '[{\"db\":\"bella-vista-hotel\",\"table\":\"reservations\"},{\"db\":\"bella-vista-hotel\",\"table\":\"payments\"},{\"db\":\"bella-vista-hotel\",\"table\":\"invoices\"},{\"db\":\"bella-vista-hotel\",\"table\":\"users\"},{\"db\":\"bella-vista-hotel\",\"table\":\"rooms\"},{\"db\":\"bella-vista-hotel\",\"table\":\"admins\"}]');

-- --------------------------------------------------------

--
-- Table structure for table `pma__relation`
--

CREATE TABLE `pma__relation` (
  `master_db` varchar(64) NOT NULL DEFAULT '',
  `master_table` varchar(64) NOT NULL DEFAULT '',
  `master_field` varchar(64) NOT NULL DEFAULT '',
  `foreign_db` varchar(64) NOT NULL DEFAULT '',
  `foreign_table` varchar(64) NOT NULL DEFAULT '',
  `foreign_field` varchar(64) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Relation table';

-- --------------------------------------------------------

--
-- Table structure for table `pma__savedsearches`
--

CREATE TABLE `pma__savedsearches` (
  `id` int(5) UNSIGNED NOT NULL,
  `username` varchar(64) NOT NULL DEFAULT '',
  `db_name` varchar(64) NOT NULL DEFAULT '',
  `search_name` varchar(64) NOT NULL DEFAULT '',
  `search_data` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Saved searches';

-- --------------------------------------------------------

--
-- Table structure for table `pma__table_coords`
--

CREATE TABLE `pma__table_coords` (
  `db_name` varchar(64) NOT NULL DEFAULT '',
  `table_name` varchar(64) NOT NULL DEFAULT '',
  `pdf_page_number` int(11) NOT NULL DEFAULT 0,
  `x` float UNSIGNED NOT NULL DEFAULT 0,
  `y` float UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Table coordinates for phpMyAdmin PDF output';

-- --------------------------------------------------------

--
-- Table structure for table `pma__table_info`
--

CREATE TABLE `pma__table_info` (
  `db_name` varchar(64) NOT NULL DEFAULT '',
  `table_name` varchar(64) NOT NULL DEFAULT '',
  `display_field` varchar(64) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Table information for phpMyAdmin';

-- --------------------------------------------------------

--
-- Table structure for table `pma__table_uiprefs`
--

CREATE TABLE `pma__table_uiprefs` (
  `username` varchar(64) NOT NULL,
  `db_name` varchar(64) NOT NULL,
  `table_name` varchar(64) NOT NULL,
  `prefs` text NOT NULL,
  `last_update` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Tables'' UI preferences';

-- --------------------------------------------------------

--
-- Table structure for table `pma__tracking`
--

CREATE TABLE `pma__tracking` (
  `db_name` varchar(64) NOT NULL,
  `table_name` varchar(64) NOT NULL,
  `version` int(10) UNSIGNED NOT NULL,
  `date_created` datetime NOT NULL,
  `date_updated` datetime NOT NULL,
  `schema_snapshot` text NOT NULL,
  `schema_sql` text DEFAULT NULL,
  `data_sql` longtext DEFAULT NULL,
  `tracking` set('UPDATE','REPLACE','INSERT','DELETE','TRUNCATE','CREATE DATABASE','ALTER DATABASE','DROP DATABASE','CREATE TABLE','ALTER TABLE','RENAME TABLE','DROP TABLE','CREATE INDEX','DROP INDEX','CREATE VIEW','ALTER VIEW','DROP VIEW') DEFAULT NULL,
  `tracking_active` int(1) UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Database changes tracking for phpMyAdmin';

-- --------------------------------------------------------

--
-- Table structure for table `pma__userconfig`
--

CREATE TABLE `pma__userconfig` (
  `username` varchar(64) NOT NULL,
  `timevalue` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `config_data` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='User preferences storage for phpMyAdmin';

--
-- Dumping data for table `pma__userconfig`
--

INSERT INTO `pma__userconfig` (`username`, `timevalue`, `config_data`) VALUES
('root', '2026-11-28 09:32:31', '{\"Console\\/Mode\":\"collapse\"}');

-- --------------------------------------------------------

--
-- Table structure for table `pma__usergroups`
--

CREATE TABLE `pma__usergroups` (
  `usergroup` varchar(64) NOT NULL,
  `tab` varchar(64) NOT NULL,
  `allowed` enum('Y','N') NOT NULL DEFAULT 'N'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='User groups with configured menu items';

-- --------------------------------------------------------

--
-- Table structure for table `pma__users`
--

CREATE TABLE `pma__users` (
  `username` varchar(64) NOT NULL,
  `usergroup` varchar(64) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin COMMENT='Users and their assignments to user groups';

--
-- Indexes for dumped tables
--

--
-- Indexes for table `pma__bookmark`
--
ALTER TABLE `pma__bookmark`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `pma__central_columns`
--
ALTER TABLE `pma__central_columns`
  ADD PRIMARY KEY (`db_name`,`col_name`);

--
-- Indexes for table `pma__column_info`
--
ALTER TABLE `pma__column_info`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `db_name` (`db_name`,`table_name`,`column_name`);

--
-- Indexes for table `pma__designer_settings`
--
ALTER TABLE `pma__designer_settings`
  ADD PRIMARY KEY (`username`);

--
-- Indexes for table `pma__export_templates`
--
ALTER TABLE `pma__export_templates`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `u_user_type_template` (`username`,`export_type`,`template_name`);

--
-- Indexes for table `pma__favorite`
--
ALTER TABLE `pma__favorite`
  ADD PRIMARY KEY (`username`);

--
-- Indexes for table `pma__history`
--
ALTER TABLE `pma__history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `username` (`username`,`db`,`table`,`timevalue`);

--
-- Indexes for table `pma__navigationhiding`
--
ALTER TABLE `pma__navigationhiding`
  ADD PRIMARY KEY (`username`,`item_name`,`item_type`,`db_name`,`table_name`);

--
-- Indexes for table `pma__pdf_pages`
--
ALTER TABLE `pma__pdf_pages`
  ADD PRIMARY KEY (`page_nr`),
  ADD KEY `db_name` (`db_name`);

--
-- Indexes for table `pma__recent`
--
ALTER TABLE `pma__recent`
  ADD PRIMARY KEY (`username`);

--
-- Indexes for table `pma__relation`
--
ALTER TABLE `pma__relation`
  ADD PRIMARY KEY (`master_db`,`master_table`,`master_field`),
  ADD KEY `foreign_field` (`foreign_db`,`foreign_table`);

--
-- Indexes for table `pma__savedsearches`
--
ALTER TABLE `pma__savedsearches`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `u_savedsearches_username_dbname` (`username`,`db_name`,`search_name`);

--
-- Indexes for table `pma__table_coords`
--
ALTER TABLE `pma__table_coords`
  ADD PRIMARY KEY (`db_name`,`table_name`,`pdf_page_number`);

--
-- Indexes for table `pma__table_info`
--
ALTER TABLE `pma__table_info`
  ADD PRIMARY KEY (`db_name`,`table_name`);

--
-- Indexes for table `pma__table_uiprefs`
--
ALTER TABLE `pma__table_uiprefs`
  ADD PRIMARY KEY (`username`,`db_name`,`table_name`);

--
-- Indexes for table `pma__tracking`
--
ALTER TABLE `pma__tracking`
  ADD PRIMARY KEY (`db_name`,`table_name`,`version`);

--
-- Indexes for table `pma__userconfig`
--
ALTER TABLE `pma__userconfig`
  ADD PRIMARY KEY (`username`);

--
-- Indexes for table `pma__usergroups`
--
ALTER TABLE `pma__usergroups`
  ADD PRIMARY KEY (`usergroup`,`tab`,`allowed`);

--
-- Indexes for table `pma__users`
--
ALTER TABLE `pma__users`
  ADD PRIMARY KEY (`username`,`usergroup`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `pma__bookmark`
--
ALTER TABLE `pma__bookmark`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pma__column_info`
--
ALTER TABLE `pma__column_info`
  MODIFY `id` int(5) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pma__export_templates`
--
ALTER TABLE `pma__export_templates`
  MODIFY `id` int(5) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pma__history`
--
ALTER TABLE `pma__history`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pma__pdf_pages`
--
ALTER TABLE `pma__pdf_pages`
  MODIFY `page_nr` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pma__savedsearches`
--
ALTER TABLE `pma__savedsearches`
  MODIFY `id` int(5) UNSIGNED NOT NULL AUTO_INCREMENT;
--
-- Database: `test`
--
CREATE DATABASE IF NOT EXISTS `test` DEFAULT CHARACTER SET latin1 COLLATE latin1_swedish_ci;
USE `test`;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
