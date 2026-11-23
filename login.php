<?php
/**
 * ТОЧКА ВХОДА. Только связывает три слоя.
 * Ни SQL, ни логики, ни HTML.
 */
session_start();
require 'db.php';
require 'controllers/AuthController.php';

$controller = new AuthController($pdo);
$data = $controller->handle();

extract($data);              // ключи массива → переменные для шаблона
require 'views/login.php';