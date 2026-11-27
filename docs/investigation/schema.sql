-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: database
-- Generation Time: Nov 24, 2026 at 09:38 PM
-- Server version: 5.7.43
-- PHP Version: 8.3.37

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `lamp`
--

-- --------------------------------------------------------

--
-- Table structure for table `phsite_c_content`
--

CREATE TABLE `phsite_c_content` (
  `content_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL DEFAULT '1',
  `site_id` int(10) UNSIGNED NOT NULL DEFAULT '1',
  `parent_id` int(10) NOT NULL DEFAULT '0',
  `type_id` int(10) UNSIGNED NOT NULL,
  `type_uri_name` text NOT NULL,
  `date_created` date NOT NULL,
  `date_end_expiry` date DEFAULT NULL,
  `date_updated` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `publish` tinyint(1) NOT NULL,
  `show_in_nav` tinyint(1) NOT NULL,
  `sort_order` int(10) UNSIGNED DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for table `phsite_c_media`
--

CREATE TABLE `phsite_c_media` (
  `media_id` int(10) UNSIGNED NOT NULL,
  `site_id` int(10) UNSIGNED NOT NULL DEFAULT '1',
  `file_uri` text,
  `external` tinyint(1) NOT NULL DEFAULT '0',
  `mime_type` varchar(100) DEFAULT 'image/jpeg',
  `date_created` datetime NOT NULL,
  `publish` tinyint(1) NOT NULL DEFAULT '1'
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for table `phsite_c_metadata`
--

CREATE TABLE `phsite_c_metadata` (
  `meta_id` int(10) UNSIGNED NOT NULL,
  `site_id` int(10) UNSIGNED NOT NULL DEFAULT '1',
  `scope` text NOT NULL,
  `rel_id` int(10) UNSIGNED NOT NULL,
  `field_id` int(10) UNSIGNED NOT NULL,
  `field_ref_name` text NOT NULL,
  `value` text NOT NULL,
  `lang_ISO_639_3` varchar(3) DEFAULT NULL,
  `date_updated` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for table `phsite_c_titles`
--

CREATE TABLE `phsite_c_titles` (
  `title_id` int(10) UNSIGNED NOT NULL,
  `site_id` int(10) UNSIGNED NOT NULL DEFAULT '1',
  `scope` text NOT NULL,
  `title` text NOT NULL,
  `uri_title` text NOT NULL,
  `subtitle` text,
  `keywords` text,
  `lang_ISO_639_3` varchar(3) NOT NULL,
  `date_updated` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `rel_id` int(10) NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for table `phsite_ISO_639_LANG`
--

CREATE TABLE `phsite_ISO_639_LANG` (
  `ISO_639_3` char(3) NOT NULL,
  `ISO_639_2B` char(3) DEFAULT NULL,
  `ISO_639_2T` char(3) DEFAULT NULL,
  `ISO_639_1` char(2) DEFAULT NULL,
  `Scope` char(1) NOT NULL,
  `Type` text NOT NULL,
  `Ref_Name` text NOT NULL,
  `Inverted_Name` text NOT NULL,
  `Native_Name` text NOT NULL,
  `CI_Name` text NOT NULL,
  `activated` tinyint(1) NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for table `phsite_r_attachments`
--

CREATE TABLE `phsite_r_attachments` (
  `a_id` int(10) UNSIGNED NOT NULL,
  `content_id` int(10) UNSIGNED NOT NULL,
  `media_id` int(10) UNSIGNED NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for table `phsite_r_fields`
--

CREATE TABLE `phsite_r_fields` (
  `rf_id` int(10) UNSIGNED NOT NULL,
  `scope` text NOT NULL,
  `rf_rel_id` int(10) UNSIGNED DEFAULT NULL,
  `rf_rel_ref_name` text,
  `field_id` int(10) UNSIGNED NOT NULL,
  `field_ref_name` text,
  `required` tinyint(1) NOT NULL DEFAULT '0',
  `sort_order` int(10) DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for table `phsite_r_list_vals`
--

CREATE TABLE `phsite_r_list_vals` (
  `val_id` int(10) UNSIGNED NOT NULL,
  `list_id` int(10) NOT NULL,
  `list_ref_name` text NOT NULL,
  `value` text NOT NULL,
  `label` text NOT NULL,
  `lang_ISO_639_3` char(3) DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for table `phsite_r_sites_users`
--

CREATE TABLE `phsite_r_sites_users` (
  `rel_id` int(10) UNSIGNED NOT NULL,
  `site_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `admin` tinyint(1) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `phsite_s_fields`
--

CREATE TABLE `phsite_s_fields` (
  `field_id` int(10) UNSIGNED NOT NULL,
  `field_ref_name` text NOT NULL,
  `field_input_type` varchar(9) NOT NULL,
  `field_validation` text,
  `field_needs_lang` tinyint(1) UNSIGNED NOT NULL DEFAULT '1',
  `list_id` int(10) UNSIGNED NOT NULL,
  `field_allow_multiple` tinyint(1) UNSIGNED NOT NULL DEFAULT '0'
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for table `phsite_s_labels`
--

CREATE TABLE `phsite_s_labels` (
  `label_id` int(10) UNSIGNED NOT NULL,
  `scope` text NOT NULL,
  `rel_id` int(10) UNSIGNED NOT NULL,
  `rel_name` text NOT NULL,
  `label` text NOT NULL,
  `lang_ISO_639_3` varchar(3) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `phsite_s_lists`
--

CREATE TABLE `phsite_s_lists` (
  `list_id` int(10) UNSIGNED NOT NULL,
  `list_ref_name` text NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for table `phsite_s_site_prefs`
--

CREATE TABLE `phsite_s_site_prefs` (
  `site_id` int(10) UNSIGNED NOT NULL,
  `theme` text NOT NULL,
  `timezone` varchar(100) NOT NULL DEFAULT 'America/Toronto',
  `default_lang` varchar(3) NOT NULL,
  `default_content_type` int(10) UNSIGNED NOT NULL,
  `date_created` date NOT NULL,
  `date_updated` date DEFAULT NULL,
  `home_content_id` int(10) UNSIGNED NOT NULL,
  `home_content_type` tinyint(10) UNSIGNED NOT NULL,
  `site_admin_id` int(10) UNSIGNED NOT NULL,
  `site_editor_id` int(10) UNSIGNED NOT NULL,
  `img_size_th` smallint(5) UNSIGNED NOT NULL,
  `img_size_sm` smallint(5) UNSIGNED NOT NULL,
  `img_size_md` smallint(5) UNSIGNED NOT NULL,
  `img_size_lg` smallint(5) UNSIGNED NOT NULL,
  `limit_posts` smallint(20) NOT NULL,
  `limit_thumbs` smallint(5) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `phsite_s_types`
--

CREATE TABLE `phsite_s_types` (
  `type_id` int(10) UNSIGNED NOT NULL,
  `scope` text NOT NULL,
  `type_uri_name` text NOT NULL,
  `is_index` tinyint(1) UNSIGNED NOT NULL DEFAULT '0',
  `parent_type` int(10) UNSIGNED NOT NULL DEFAULT '0',
  `index_home` tinyint(1) UNSIGNED NOT NULL DEFAULT '0',
  `index_rss` tinyint(1) UNSIGNED NOT NULL DEFAULT '1',
  `menu_children` tinyint(1) UNSIGNED NOT NULL DEFAULT '1'
) ENGINE=MyISAM DEFAULT CHARSET=utf8;

-- --------------------------------------------------------

--
-- Table structure for table `phsite_s_users`
--

CREATE TABLE `phsite_s_users` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `name_first` varchar(20) NOT NULL,
  `name_last` varchar(20) NOT NULL,
  `username` varchar(20) NOT NULL,
  `password` varchar(255) NOT NULL,
  `timezone` varchar(100) NOT NULL DEFAULT 'America/Toronto',
  `default_lang` varchar(3) NOT NULL DEFAULT 'eng',
  `email` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `phsite_c_content`
--
ALTER TABLE `phsite_c_content`
  ADD PRIMARY KEY (`content_id`);

--
-- Indexes for table `phsite_c_media`
--
ALTER TABLE `phsite_c_media`
  ADD PRIMARY KEY (`media_id`);

--
-- Indexes for table `phsite_c_metadata`
--
ALTER TABLE `phsite_c_metadata`
  ADD PRIMARY KEY (`meta_id`);
ALTER TABLE `phsite_c_metadata` ADD FULLTEXT KEY `value` (`value`);

--
-- Indexes for table `phsite_c_titles`
--
ALTER TABLE `phsite_c_titles`
  ADD PRIMARY KEY (`title_id`);
ALTER TABLE `phsite_c_titles` ADD FULLTEXT KEY `title` (`title`,`subtitle`);
ALTER TABLE `phsite_c_titles` ADD FULLTEXT KEY `keywords` (`keywords`);

--
-- Indexes for table `phsite_ISO_639_LANG`
--
ALTER TABLE `phsite_ISO_639_LANG`
  ADD KEY `639_3` (`ISO_639_3`);

--
-- Indexes for table `phsite_r_attachments`
--
ALTER TABLE `phsite_r_attachments`
  ADD PRIMARY KEY (`a_id`);

--
-- Indexes for table `phsite_r_fields`
--
ALTER TABLE `phsite_r_fields`
  ADD PRIMARY KEY (`rf_id`);

--
-- Indexes for table `phsite_r_list_vals`
--
ALTER TABLE `phsite_r_list_vals`
  ADD PRIMARY KEY (`val_id`);

--
-- Indexes for table `phsite_r_sites_users`
--
ALTER TABLE `phsite_r_sites_users`
  ADD PRIMARY KEY (`rel_id`);

--
-- Indexes for table `phsite_s_fields`
--
ALTER TABLE `phsite_s_fields`
  ADD PRIMARY KEY (`field_id`);

--
-- Indexes for table `phsite_s_labels`
--
ALTER TABLE `phsite_s_labels`
  ADD PRIMARY KEY (`label_id`);

--
-- Indexes for table `phsite_s_lists`
--
ALTER TABLE `phsite_s_lists`
  ADD PRIMARY KEY (`list_id`);

--
-- Indexes for table `phsite_s_site_prefs`
--
ALTER TABLE `phsite_s_site_prefs`
  ADD PRIMARY KEY (`site_id`);

--
-- Indexes for table `phsite_s_types`
--
ALTER TABLE `phsite_s_types`
  ADD PRIMARY KEY (`type_id`);

--
-- Indexes for table `phsite_s_users`
--
ALTER TABLE `phsite_s_users`
  ADD PRIMARY KEY (`user_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `phsite_c_content`
--
ALTER TABLE `phsite_c_content`
  MODIFY `content_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `phsite_c_media`
--
ALTER TABLE `phsite_c_media`
  MODIFY `media_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `phsite_c_metadata`
--
ALTER TABLE `phsite_c_metadata`
  MODIFY `meta_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `phsite_c_titles`
--
ALTER TABLE `phsite_c_titles`
  MODIFY `title_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `phsite_r_attachments`
--
ALTER TABLE `phsite_r_attachments`
  MODIFY `a_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `phsite_r_fields`
--
ALTER TABLE `phsite_r_fields`
  MODIFY `rf_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `phsite_r_list_vals`
--
ALTER TABLE `phsite_r_list_vals`
  MODIFY `val_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `phsite_r_sites_users`
--
ALTER TABLE `phsite_r_sites_users`
  MODIFY `rel_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `phsite_s_fields`
--
ALTER TABLE `phsite_s_fields`
  MODIFY `field_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `phsite_s_labels`
--
ALTER TABLE `phsite_s_labels`
  MODIFY `label_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `phsite_s_lists`
--
ALTER TABLE `phsite_s_lists`
  MODIFY `list_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `phsite_s_site_prefs`
--
ALTER TABLE `phsite_s_site_prefs`
  MODIFY `site_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `phsite_s_types`
--
ALTER TABLE `phsite_s_types`
  MODIFY `type_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `phsite_s_users`
--
ALTER TABLE `phsite_s_users`
  MODIFY `user_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;