<?php
/**
 * Подключение к SQLite базе данных
 */

$dbPath = __DIR__ . '/../data/licar.db';

if (!is_dir(__DIR__ . '/../data')) {
    mkdir(__DIR__ . '/../data', 0755, true);
}

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];

try {
    $pdo = new PDO('sqlite:' . $dbPath, null, null, $options);
    $pdo->exec('PRAGMA foreign_keys = ON');
} catch (PDOException $e) {
    error_log("Ошибка подключения к SQLite: " . $e->getMessage());
    // ВАЖНО: throw, а не die — чтобы вызывающий код мог обработать
    throw new RuntimeException("Ошибка подключения к базе данных", 0, $e);
}