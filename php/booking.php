<?php
/**
 * Обработчик формы бронирования
 */

date_default_timezone_set('Europe/Moscow');

try {
    require_once __DIR__ . '/db.php';
} catch (Throwable $e) {
    error_log("Booking DB error: " . $e->getMessage());
    header('Location: ../index.html?booking=error#bookingAlert');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../index.html');
    exit;
}

$location  = trim($_POST['location'] ?? '');
$startDate = trim($_POST['startDate'] ?? '');
$endDate   = trim($_POST['endDate'] ?? '');
$carClass  = trim($_POST['carClass'] ?? '');
$email     = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
$phone     = preg_replace('/\D/', '', $_POST['phone'] ?? '');

$errors = [];

if (empty($location) || mb_strlen($location) < 3) {
    $errors[] = 'Некорректное место получения';
}
if (empty($startDate) || empty($endDate)) {
    $errors[] = 'Укажите обе даты';
}
if ($startDate && !strtotime($startDate)) {
    $errors[] = 'Некорректная дата начала';
}
if ($endDate && !strtotime($endDate)) {
    $errors[] = 'Некорректная дата окончания';
}
if (strtotime($startDate) && strtotime($endDate) && strtotime($endDate) <= strtotime($startDate)) {
    $errors[] = 'Дата окончания должна быть позже даты начала';
}
if (strtotime($startDate) && strtotime($startDate) < strtotime('today')) {
    $errors[] = 'Дата начала не может быть в прошлом';
}

$allowedClasses = ['economy', 'comfort', 'business', 'premium', 'suv', 'electric'];
if (!in_array($carClass, $allowedClasses, true)) {
    $errors[] = 'Недопустимый класс автомобиля';
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'Некорректный email';
}
if (strlen($phone) !== 11 || $phone[0] !== '7') {
    $errors[] = 'Телефон должен быть в формате +7XXXXXXXXXX';
}

if (!empty($errors)) {
    $query = http_build_query(['errors' => implode('|', $errors)]);
    header('Location: ../index.html?' . $query . '#bookingAlert');
    exit;
}

try {
    $sql = "INSERT INTO bookings (location, start_date, end_date, car_class, email, phone, status, created_at)
            VALUES (:location, :start_date, :end_date, :car_class, :email, :phone, 'pending', datetime('now','localtime'))";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':location'   => $location,
        ':start_date' => $startDate,
        ':end_date'   => $endDate,
        ':car_class'  => $carClass,
        ':email'      => $email,
        ':phone'      => $phone,
    ]);

    $bookingId = $pdo->lastInsertId();
    header('Location: ../index.html?booking=success&id=' . $bookingId . '#bookingAlert');
    exit;
} catch (PDOException $e) {
    error_log("Booking error: " . $e->getMessage());
    header('Location: ../index.html?booking=error#bookingAlert');
    exit;
}