<?php
/**
 * Подключение к SQLite базе данных
 * Файл БД хранится в папке data/ внутри проекта
 * Работает без MySQL-сервера — автономно
 */

// Путь к файлу базы данных
$dbPath = __DIR__ . '/../data/licar.db';

// Создаём папку data, если её нет
if (!is_dir(__DIR__ . '/../data')) {
    mkdir(__DIR__ . '/../data', 0755, true);
}

// Опции PDO для SQLite
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];

try {
    // Подключение к SQLite (файл создастся автоматически)
    $pdo = new PDO('sqlite:' . $dbPath, null, null, $options);
    
    // Включаем поддержку внешних ключей
    $pdo->exec('PRAGMA foreign_keys = ON');
    
} catch (PDOException $e) {
    error_log("Ошибка подключения к SQLite: " . $e->getMessage());
    die("Ошибка подключения к базе данных. Попробуйте позже.");
}
?>