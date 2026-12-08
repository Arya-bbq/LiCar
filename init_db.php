<?php
/**
 * Скрипт инициализации базы данных SQLite
 * Запускается ОДИН РАЗ при первом развёртывании
 */

require_once __DIR__ . '/php/db.php';

echo "<h1>🚀 Инициализация базы данных LiCar</h1>";

try {
    // Таблица бронирований
    $pdo->exec("CREATE TABLE IF NOT EXISTS bookings (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        location TEXT NOT NULL,
        start_date TEXT NOT NULL,
        end_date TEXT NOT NULL,
        car_class TEXT NOT NULL CHECK(car_class IN ('economy','comfort','business','premium','suv','electric')),
        email TEXT NOT NULL,
        phone TEXT NOT NULL,
        status TEXT DEFAULT 'pending' CHECK(status IN ('pending','confirmed','cancelled')),
        created_at TEXT DEFAULT (datetime('now','localtime'))
    )");
    echo "✅ Таблица <b>bookings</b> создана<br>";

    // Таблица автомобилей
    $pdo->exec("CREATE TABLE IF NOT EXISTS cars (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        class TEXT NOT NULL CHECK(class IN ('economy','comfort','business','premium','suv','electric')),
        transmission TEXT NOT NULL,
        fuel_type TEXT NOT NULL,
        seats INTEGER NOT NULL,
        price_per_day REAL NOT NULL,
        available INTEGER DEFAULT 1
    )");
    echo "✅ Таблица <b>cars</b> создана<br>";

    // Таблица рыночных цен (парсер)
    $pdo->exec("CREATE TABLE IF NOT EXISTS market_prices (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        car_class TEXT NOT NULL,
        our_price REAL NOT NULL,
        market_avg REAL NOT NULL,
        competitor_autorent REAL,
        competitor_drivenow REAL,
        competitor_carpro REAL,
        scraped_at TEXT DEFAULT (datetime('now','localtime'))
    )");
    echo "✅ Таблица <b>market_prices</b> создана<br>";

    // Индексы
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_bookings_email ON bookings(email)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_bookings_dates ON bookings(start_date, end_date)");
    echo "✅ Индексы созданы<br>";

    // Проверяем, есть ли данные
    $count = $pdo->query("SELECT COUNT(*) FROM cars")->fetchColumn();

    if ($count == 0) {
        // Тестовые автомобили
        $cars = [
            ['Kia Rio', 'economy', 'Автомат', 'Бензин', 5, 2500],
            ['Toyota Camry', 'comfort', 'Автомат', 'Бензин', 5, 4500],
            ['BMW 5 Series', 'business', 'Автомат', 'Бензин', 5, 8000],
            ['Mercedes S-Class', 'premium', 'Автомат', 'Бензин', 5, 15000],
            ['Toyota Land Cruiser', 'suv', 'Автомат', 'Дизель', 7, 12000],
            ['Tesla Model 3', 'electric', 'Автомат', 'Электро', 5, 10000],
        ];

        $stmt = $pdo->prepare("INSERT INTO cars (name, class, transmission, fuel_type, seats, price_per_day) VALUES (?, ?, ?, ?, ?, ?)");
        foreach ($cars as $car) {
            $stmt->execute($car);
        }
        echo "✅ Добавлено 6 тестовых автомобилей<br>";

        // Тестовые бронирования
        $bookings = [
            ['Москва, Шереметьево', '2026-01-15', '2026-01-20', 'economy', 'test1@mail.ru', '79991112233', 'confirmed', '2026-01-10 12:00:00'],
            ['СПб, Пулково', '2026-02-01', '2026-02-10', 'comfort', 'test2@mail.ru', '79992223344', 'confirmed', '2026-01-25 12:00:00'],
            ['Москва, Казанский', '2026-03-05', '2026-03-15', 'business', 'test3@mail.ru', '79993334455', 'pending', '2026-03-01 12:00:00'],
            ['Сочи, Аэропорт', '2026-04-10', '2026-04-20', 'premium', 'test4@mail.ru', '79994445566', 'confirmed', '2026-04-05 12:00:00'],
            ['Москва, Домодедово', '2026-05-15', '2026-05-25', 'suv', 'test5@mail.ru', '79995556677', 'confirmed', '2026-05-10 12:00:00'],
            ['Казань, Центр', '2026-06-01', '2026-06-10', 'economy', 'test6@mail.ru', '79996667788', 'pending', '2026-05-25 12:00:00'],
        ];

        $stmt = $pdo->prepare("INSERT INTO bookings (location, start_date, end_date, car_class, email, phone, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($bookings as $b) {
            $stmt->execute($b);
        }
        echo "✅ Добавлено 6 тестовых бронирований<br>";

        // Рыночные данные
        $market = [
            ['economy', 2500, 2800, 2700, 2900, 2600],
            ['comfort', 4500, 4200, 4300, 4100, 4400],
            ['business', 8000, 8500, 8700, 8200, 8600],
            ['premium', 15000, 16200, 16500, 15800, 16300],
            ['suv', 12000, 11500, 11800, 11200, 11600],
            ['electric', 10000, 11000, 11200, 10800, 11000],
        ];

        $stmt = $pdo->prepare("INSERT INTO market_prices (car_class, our_price, market_avg, competitor_autorent, competitor_drivenow, competitor_carpro) VALUES (?, ?, ?, ?, ?, ?)");
        foreach ($market as $m) {
            $stmt->execute($m);
        }
        echo "✅ Добавлены рыночные данные<br>";
    } else {
        echo "ℹ️ Тестовые данные уже существуют<br>";
    }

    echo "<hr><h2>✅ База данных инициализирована!</h2>";
    echo "<p><a href='index.html'>Перейти на сайт</a> | <a href='analytics.php'>Дашборд</a></p>";

} catch (PDOException $e) {
    echo "<h2 style='color:red'>❌ Ошибка: " . htmlspecialchars($e->getMessage()) . "</h2>";
}