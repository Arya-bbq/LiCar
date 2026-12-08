<?php
/**
 * Экспорт аналитических данных в CSV
 * Генерирует файл с данными бронирований, прогнозом цен и рыночной аналитикой
 * для дальнейшей обработки в Excel/Python
 *
 * ВАЖНО: в этом скрипте данные демонстрационные.
 * Если понадобится читать из БД — раскомментируйте блок ниже.
 */

date_default_timezone_set('Europe/Moscow');

// Опционально: подключение к БД (для будущего расширения)
// try {
//     require_once __DIR__ . '/db.php';
//     $dbAvailable = true;
// } catch (Throwable $e) {
//     $dbAvailable = false;
//     error_log("CSV export DB warning: " . $e->getMessage());
// }

// Заголовки CSV-файла
$headers = [
    'Класс автомобиля',
    'Наша цена (₽)',
    'Средняя по рынку (₽)',
    'AutoRent (₽)',
    'DriveNow (₽)',
    'CarPro (₽)',
    'Отклонение от рынка (%)',
    'Прогноз цены на след. месяц (₽)',
    'Изменение цены (%)'
];

// Данные парсера рынка (в реальном проекте — запрос к БД)
$marketData = [
    ['class' => 'Эконом',       'our_price' => 2500,  'market_avg' => 2800,  'competitors' => ['AutoRent' => 2700,  'DriveNow' => 2900,  'CarPro' => 2600]],
    ['class' => 'Комфорт',      'our_price' => 4500,  'market_avg' => 4200,  'competitors' => ['AutoRent' => 4300,  'DriveNow' => 4100,  'CarPro' => 4400]],
    ['class' => 'Бизнес',       'our_price' => 8000,  'market_avg' => 8500,  'competitors' => ['AutoRent' => 8700,  'DriveNow' => 8200,  'CarPro' => 8600]],
    ['class' => 'Премиум',      'our_price' => 15000, 'market_avg' => 16200, 'competitors' => ['AutoRent' => 16500, 'DriveNow' => 15800, 'CarPro' => 16300]],
    ['class' => 'Внедорожник',  'our_price' => 12000, 'market_avg' => 11500, 'competitors' => ['AutoRent' => 11800, 'DriveNow' => 11200, 'CarPro' => 11600]],
    ['class' => 'Электро',      'our_price' => 10000, 'market_avg' => 11000, 'competitors' => ['AutoRent' => 11200, 'DriveNow' => 10800, 'CarPro' => 11000]]
];

// Предиктивный алгоритм (копия из analytics.php)
function predictTrendCSV($history) {
    $values = array_values($history);
    if (count($values) < 6) return 0.0;
    $recent      = array_slice($values, -3);
    $previous    = array_slice($values, -6, 3);
    $recentAvg   = array_sum($recent) / 3;
    $previousAvg = array_sum($previous) / 3;
    if ($previousAvg == 0) return 0.0;
    return round((($recentAvg - $previousAvg) / $previousAvg) * 100, 1);
}

function predictPriceCSV($currentPrice, $trend) {
    $adjustment = $trend * 0.5;
    return round($currentPrice * (1 + $adjustment / 100));
}

// Исторические данные (в реальном проекте — запрос к БД)
$bookingsHistory = [
    'Янв' => 45, 'Фев' => 52, 'Мар' => 68, 'Апр' => 74,
    'Май' => 89, 'Июн' => 102, 'Июл' => 118, 'Авг' => 115,
    'Сен' => 95, 'Окт' => 82, 'Ноя' => 71, 'Дек' => 63
];

$trend = predictTrendCSV($bookingsHistory);

// Открываем поток вывода
$filename = 'licar_analytics_' . date('Y-m-d') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

// BOM для корректного отображения кириллицы в Excel
echo "\xEF\xBB\xBF";

$output = fopen('php://output', 'w');

// Записываем заголовок отчёта
fputcsv($output, ['Отчёт по аналитике LiCar', 'Дата формирования: ' . date('d.m.Y H:i')], ';');
fputcsv($output, [], ';');

// Записываем заголовки столбцов
fputcsv($output, $headers, ';');

// Записываем данные
foreach ($marketData as $item) {
    $diff           = round((($item['our_price'] - $item['market_avg']) / $item['market_avg']) * 100, 1);
    $predictedPrice = predictPriceCSV($item['our_price'], $trend);
    $change         = round((($predictedPrice - $item['our_price']) / $item['our_price']) * 100, 1);

    fputcsv($output, [
        $item['class'],
        $item['our_price'],
        $item['market_avg'],
        $item['competitors']['AutoRent'],
        $item['competitors']['DriveNow'],
        $item['competitors']['CarPro'],
        $diff,
        $predictedPrice,
        $change
    ], ';');
}

// Пустая строка
fputcsv($output, [], ';');

// Сводная статистика
fputcsv($output, ['СВОДНАЯ СТАТИСТИКА'], ';');
$totalBookings = array_sum($bookingsHistory);
$totalRevenue  = array_sum([450, 520, 680, 740, 890, 1020, 1180, 1150, 950, 820, 710, 630]) * 1000;
$avgCheck      = $totalBookings > 0 ? round($totalRevenue / $totalBookings) : 0;

fputcsv($output, ['Всего бронирований за год', $totalBookings], ';');
fputcsv($output, ['Общий доход (₽)', $totalRevenue], ';');
fputcsv($output, ['Средний чек (₽)', $avgCheck], ';');
fputcsv($output, ['Прогноз тренда (%)', round($trend, 1)], ';');

fclose($output);
exit;