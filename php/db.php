<?php
/**
 * Подключение к SQLite базе данных
 * + Установка таймзоны для корректной работы с датами
 */

date_default_timezone_set('Europe/Moscow');

$dbPath = __DIR__ . '/../data/licar.db';

if (!is_dir(__DIR__ . '/../data')) {
    if (!mkdir(__DIR__ . '/../data', 0755, true) && !is_dir(__DIR__ . '/../data')) {
        throw new RuntimeException("Не удалось создать каталог data/");
    }
}

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];

try {
    $pdo = new PDO('sqlite:' . $dbPath, null, null, $options);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');
} catch (PDOException $e) {
    error_log("Ошибка подключения к SQLite: " . $e->getMessage());
    throw new RuntimeException("Ошибка подключения к базе данных", 0, $e);
}