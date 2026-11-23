<?php
/**
 * ТОЧКА ВХОДА. Только связывает слои.
 * db.php не нужен — обращений к БД нет.
 */
session_start();
require 'controllers/DashboardController.php';

$controller = new DashboardController();
extract($controller->handle());
require 'views/dashboard.php';