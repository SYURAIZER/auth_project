-- phpMyAdmin SQL Dump
-- version 5.2.3-1.red80
-- https://www.phpmyadmin.net/
--
-- Хост: localhost
-- Время создания: Ноя 12 2026 г., 02:34
-- Версия сервера: 10.11.16-MariaDB
-- Версия PHP: 8.1.32

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- База данных: `project_nemkin`
--

DELIMITER $$
--
-- Процедуры
--
CREATE DEFINER=`admin`@`localhost` PROCEDURE `sp_LoginUser` (IN `p_login` VARCHAR(50))   BEGIN
    -- ДОБАВИЛИ is_test В КОНЕЦ СТРОКИ SELECT
    SELECT id, login, password, email, role, blocked, failed_attempts, is_test, agreement_accepted
    FROM user
    WHERE login = p_login;
END$$

CREATE DEFINER=`admin`@`localhost` PROCEDURE `sp_RecordFailedAttempt` (IN `p_login` VARCHAR(50))   BEGIN
    DECLARE v_attempts INT;
    DECLARE v_role VARCHAR(20);
    
    -- Узнаём роль пользователя
    SELECT role INTO v_role FROM user WHERE login = p_login;
    
    -- Увеличиваем счётчик
    UPDATE user SET failed_attempts = failed_attempts + 1 WHERE login = p_login;
    SELECT failed_attempts INTO v_attempts FROM user WHERE login = p_login;
    
    -- СИСАДМИНА НЕ БЛОКИРУЕМ — иначе он сам себя выкинет
    IF v_attempts >= 3 AND v_role != 'sysadmin' THEN
        UPDATE user SET blocked = 'blocked' WHERE login = p_login;
    END IF;
    
    SELECT failed_attempts AS attempts, blocked FROM user WHERE login = p_login;
END$$

CREATE DEFINER=`admin`@`localhost` PROCEDURE `sp_RegisterUser` (IN `p_login` VARCHAR(50), IN `p_password` VARCHAR(255), IN `p_email` VARCHAR(100), IN `p_captcha` VARCHAR(255), IN `p_agreement` TEXT, OUT `p_result` VARCHAR(255))   BEGIN
    DECLARE v_count INT;
    
    SELECT COUNT(*) INTO v_count 
    FROM `user` 
    WHERE login = p_login OR email = p_email;
    
    IF v_count > 0 THEN
        SET p_result = 'ERROR: Логин или Email уже заняты';
    ELSE
        INSERT INTO `user` (login, password, email, captcha_selected_images, agreement_accepted)
        VALUES (p_login, p_password, p_email, p_captcha, p_agreement);
        
        SET p_result = 'SUCCESS';
    END IF;
END$$

CREATE DEFINER=`admin`@`localhost` PROCEDURE `sp_ResetFailedAttempts` (IN `p_login` VARCHAR(50))   BEGIN
    UPDATE user SET failed_attempts = 0 WHERE login = p_login;
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Структура таблицы `audit_log`
--

CREATE TABLE `audit_log` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(50) NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Дамп данных таблицы `audit_log`
--

INSERT INTO `audit_log` (`id`, `user_id`, `action`, `details`, `created_at`) VALUES
(1, 1, 'REGISTER', 'Зарегистрирован новый пользователь: test_user1', '2026-10-08 10:28:44'),
(2, 2, 'REGISTER', 'Зарегистрирован новый пользователь: test2', '2026-10-08 11:12:40'),
(3, 3, 'REGISTER', 'Зарегистрирован новый пользователь: test3', '2026-10-08 11:15:40'),
(4, 4, 'REGISTER', 'Зарегистрирован новый пользователь: test9', '2026-10-08 11:23:16'),
(5, 5, 'REGISTER', 'Зарегистрирован новый пользователь: root', '2026-10-12 09:41:43'),
(6, 2, 'BLOCK', 'Пользователь test2 был заблокирован.', '2026-10-12 09:49:44'),
(7, 5, 'BLOCK', 'Пользователь root был заблокирован.', '2026-10-12 10:48:33'),
(8, 6, 'REGISTER', 'Зарегистрирован новый пользователь: admin', '2026-10-12 11:19:51'),
(9, 2, 'BLOCK', 'Пользователь test2 был заблокирован.', '2026-10-12 11:21:30');

-- --------------------------------------------------------

--
-- Структура таблицы `notes`
--

CREATE TABLE `notes` (
  `id` int(11) NOT NULL COMMENT 'Первичный ключ',
  `title` varchar(255) NOT NULL COMMENT 'Заголовок',
  `content` text NOT NULL COMMENT 'Содержание',
  `id_user` int(11) NOT NULL COMMENT 'Внешний ключ на user.id',
  `created_at` datetime DEFAULT current_timestamp() COMMENT 'Дата создания'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Дамп данных таблицы `notes`
--

INSERT INTO `notes` (`id`, `title`, `content`, `id_user`, `created_at`) VALUES
(1, 'Конференция ИТ', 'Обсуждение новых технологий в области веб-разработки', 1, '2027-03-15 10:30:00'),
(2, 'Отчёт за квартал', 'Подготовить финансовый отчёт по итогам первого квартала', 4, '2027-03-20 14:15:00'),
(3, 'Встреча с клиентом', 'Обсудить детали нового проекта и сроки реализации', 1, '2027-04-01 09:00:00'),
(4, 'Обновление сервера', 'Плановое обновление PHP до версии 8.2 и MySQL', 4, '2027-04-05 18:45:00'),
(5, 'Идея для стартапа', 'Разработать мобильное приложение для учёта личных финансов', 1, '2027-04-10 12:00:00');

-- --------------------------------------------------------

--
-- Структура таблицы `unblock_requests`
--

CREATE TABLE `unblock_requests` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `user_login` varchar(50) NOT NULL,
  `user_email` varchar(100) NOT NULL,
  `message` text NOT NULL,
  `status` enum('new','resolved') NOT NULL DEFAULT 'new',
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Дамп данных таблицы `unblock_requests`
--

INSERT INTO `unblock_requests` (`id`, `user_id`, `user_login`, `user_email`, `message`, `status`, `created_at`) VALUES
(1, 2, 'test2', 'test2@mail.ru', 'привет поменяйте пароль пж', 'resolved', '2026-10-12 10:31:44'),
(2, 2, 'test2', 'test2@mail.ru', 'ааа', 'resolved', '2026-10-12 11:21:45');

-- --------------------------------------------------------

--
-- Структура таблицы `user`
--

CREATE TABLE `user` (
  `id` int(11) NOT NULL,
  `login` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) NOT NULL,
  `captcha_selected_images` varchar(255) DEFAULT NULL,
  `password_created_at` datetime DEFAULT current_timestamp(),
  `blocked` enum('active','blocked') NOT NULL DEFAULT 'active',
  `failed_attempts` int(11) NOT NULL DEFAULT 0 COMMENT 'Счётчик неверных попыток входа',
  `role` enum('sysadmin','admin','user','guest') NOT NULL DEFAULT 'guest',
  `agreement_accepted` text DEFAULT NULL,
  `is_test` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Дамп данных таблицы `user`
--

INSERT INTO `user` (`id`, `login`, `password`, `email`, `captcha_selected_images`, `password_created_at`, `blocked`, `failed_attempts`, `role`, `agreement_accepted`, `is_test`) VALUES
(1, 'test_user1', '$2y$10$E/fPB/keTmXSooLcZ1/Vd.utZIsOR0TMH4f3BPZHgd6h4BRmEkK1m', 'test1@mail.ru', 'test_captcha', '2026-11-09 10:07:35', 'active', 0, 'guest', 'Принято', 0),
(2, 'test2', '$2y$10$rB86Aa5AekZYVHUJozmMO.4pounBAuPLpKisJPMBzillCKhslK8U.', 'test2@mail.ru', 'images/transport/bike.jpg,images/transport/car.jpg', '2026-10-08 11:12:40', 'active', 0, 'user', 'Принято', 0),
(4, 'test9', '$2y$10$YK0brAl1HSWxXYOYO04LRORWhbS2LtO2MGCet0U5xAX9zcqiplhDK', 'test9@mail.ru', 'images/food/apple.jpg,images/food/cake.jpg', '2026-11-09 10:07:21', 'active', 0, 'guest', 'Принято', 1),
(5, 'root', '$2y$10$X5rlsmEhdys.oTDLs3PkoefB0WHYyHqrMqjruvdwTNniRa8H1C8Qa', 'rootadmim@mail.ru', 'images/transport/bike.jpg,images/transport/bus.jpg', '2026-10-12 09:41:43', 'active', 0, 'sysadmin', 'Принято', 1),
(6, 'admin', '$2y$10$x1XOHSa.MzJb3e9ozmCh7ezqmxp64qOd/kxaSWK1K6.BOXXEifXR.', 'admin@mail.ru', NULL, '2026-11-09 10:07:15', 'active', 0, 'admin', 'Создан администратором', 1);

--
-- Триггеры `user`
--
DELIMITER $$
CREATE TRIGGER `trg_log_user_block` AFTER UPDATE ON `user` FOR EACH ROW BEGIN
    IF NEW.blocked = 'blocked' AND OLD.blocked = 'active' THEN
        INSERT INTO audit_log (user_id, action, details)
        VALUES (NEW.id, 'BLOCK', CONCAT('Пользователь ', NEW.login, ' был заблокирован.'));
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_log_user_registration` AFTER INSERT ON `user` FOR EACH ROW BEGIN
    INSERT INTO audit_log (user_id, action, details)
    VALUES (NEW.id, 'REGISTER', CONCAT('Зарегистрирован новый пользователь: ', NEW.login));
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_protect_sysadmin_delete` BEFORE DELETE ON `user` FOR EACH ROW BEGIN
    IF OLD.role = 'sysadmin' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ошибка: Невозможно удалить системного администратора!';
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_update_password_date` BEFORE UPDATE ON `user` FOR EACH ROW BEGIN
    IF NEW.password != OLD.password THEN
        SET NEW.password_created_at = NOW();
    END IF;
END
$$
DELIMITER ;

--
-- Индексы сохранённых таблиц
--

--
-- Индексы таблицы `audit_log`
--
ALTER TABLE `audit_log`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `notes`
--
ALTER TABLE `notes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user` (`id_user`);

--
-- Индексы таблицы `unblock_requests`
--
ALTER TABLE `unblock_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_user_id` (`user_id`);

--
-- Индексы таблицы `user`
--
ALTER TABLE `user`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `login_UNIQUE` (`login`),
  ADD UNIQUE KEY `password_UNIQUE` (`password`),
  ADD UNIQUE KEY `email_UNIQUE` (`email`);

--
-- AUTO_INCREMENT для сохранённых таблиц
--

--
-- AUTO_INCREMENT для таблицы `audit_log`
--
ALTER TABLE `audit_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT для таблицы `notes`
--
ALTER TABLE `notes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Первичный ключ', AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT для таблицы `unblock_requests`
--
ALTER TABLE `unblock_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT для таблицы `user`
--
ALTER TABLE `user`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- Ограничения внешнего ключа сохраненных таблиц
--

--
-- Ограничения внешнего ключа таблицы `notes`
--
ALTER TABLE `notes`
  ADD CONSTRAINT `fk_notes_user` FOREIGN KEY (`id_user`) REFERENCES `user` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
