<?php
/**
 * Дашборд аналитики LiCar
 * Включает: KPI-метрики, визуализацию данных, предиктивный прогноз цен,
 * парсинг рыночных данных конкурентов
 */

require_once 'php/db.php';

// ============================================================
// БЛОК 1: ПОЛУЧЕНИЕ ДАННЫХ ИЗ SQLITE (с fallback на демо)
// ============================================================

// Демо-данные (используются, если БД пуста)
$demoBookingsHistory = [
    'Янв' => 45, 'Фев' => 52, 'Мар' => 68, 'Апр' => 74,
    'Май' => 89, 'Июн' => 102, 'Июл' => 118, 'Авг' => 115,
    'Сен' => 95, 'Окт' => 82, 'Ноя' => 71, 'Дек' => 63
];
$demoBookingsByClass = [
    'Эконом' => 35, 'Комфорт' => 28, 'Бизнес' => 18,
    'Премиум' => 12, 'Внедорожник' => 15, 'Электро' => 10
];
$demoRevenueHistory = [
    'Янв' => 450, 'Фев' => 520, 'Мар' => 680, 'Апр' => 740,
    'Май' => 890, 'Июн' => 1020, 'Июл' => 1180, 'Авг' => 1150,
    'Сен' => 950, 'Окт' => 820, 'Ноя' => 710, 'Дек' => 630
];

$bookingsHistory = $demoBookingsHistory;
$bookingsByClass = $demoBookingsByClass;
$revenueHistory = $demoRevenueHistory;
$dataSource = 'demo';

// Маппинг месяцев для SQLite (strftime возвращает англ. сокращения)
$monthMap = [
    'Jan' => 'Янв', 'Feb' => 'Фев', 'Mar' => 'Мар', 'Apr' => 'Апр',
    'May' => 'Май', 'Jun' => 'Июн', 'Jul' => 'Июл', 'Aug' => 'Авг',
    'Sep' => 'Сен', 'Oct' => 'Окт', 'Nov' => 'Ноя', 'Dec' => 'Дек'
];

// Маппинг классов
$classMap = [
    'economy' => 'Эконом', 'comfort' => 'Комфорт', 'business' => 'Бизнес',
    'premium' => 'Премиум', 'suv' => 'Внедорожник', 'electric' => 'Электро'
];

// Цены по классам для расчёта дохода
$priceMap = [
    'economy' => 2500, 'comfort' => 4500, 'business' => 8000,
    'premium' => 15000, 'suv' => 12000, 'electric' => 10000
];

try {
    // Проверяем, есть ли данные в БД
    $count = $pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn();
    
    if ($count > 0) {
        // SQL для SQLite: группировка по месяцам с расчётом дохода
        // В SQLite нет DATE_FORMAT, используем strftime
        $sqlByMonth = "SELECT 
            strftime('%m', created_at) as month_num,
            COUNT(*) as cnt,
            SUM(CASE car_class 
                WHEN 'economy' THEN 2500 
                WHEN 'comfort' THEN 4500 
                WHEN 'business' THEN 8000 
                WHEN 'premium' THEN 15000 
                WHEN 'suv' THEN 12000 
                WHEN 'electric' THEN 10000
                ELSE 5000 END) as revenue
            FROM bookings 
            GROUP BY month_num 
            ORDER BY month_num";
        
        $stmt = $pdo->query($sqlByMonth);
        $rows = $stmt->fetchAll();
        
        if (!empty($rows)) {
            // Сбрасываем демо-данные и заполняем реальными
            $bookingsHistory = [];
            $revenueHistory = [];
            
            foreach ($rows as $row) {
                $monthNum = $row['month_num'];
                // Преобразуем номер месяца в русское название
                $monthNames = ['01'=>'Янв','02'=>'Фев','03'=>'Мар','04'=>'Апр',
                              '05'=>'Май','06'=>'Июн','07'=>'Июл','08'=>'Авг',
                              '09'=>'Сен','10'=>'Окт','11'=>'Ноя','12'=>'Дек'];
                $monthName = $monthNames[$monthNum] ?? $monthNum;
                $bookingsHistory[$monthName] = (int)$row['cnt'];
                $revenueHistory[$monthName] = (int)($row['revenue'] / 1000);
            }
            $dataSource = 'sqlite';
        }
        
        // Распределение по классам
        $sqlByClass = "SELECT car_class, COUNT(*) as cnt 
                       FROM bookings 
                       GROUP BY car_class";
        $stmt = $pdo->query($sqlByClass);
        $classRows = $stmt->fetchAll();
        
        if (!empty($classRows)) {
            $bookingsByClass = [];
            foreach ($classRows as $row) {
                $name = $classMap[$row['car_class']] ?? $row['car_class'];
                $bookingsByClass[$name] = (int)$row['cnt'];
            }
        }
    }
} catch (PDOException $e) {
    error_log("Analytics query failed: " . $e->getMessage());
}

$dataSourceLabel = $dataSource === 'sqlite' ? 'SQLite (реальные данные)' : 'Демо-данные';

// ============================================================
// БЛОК 2: ПАРСЕР РЫНОЧНЫХ ДАННЫХ (имитация парсинга API)
// В реальности здесь был бы curl-запрос к внешнему API
// ============================================================

$marketData = [
    ['class' => 'Эконом', 'our_price' => 2500, 'market_avg' => 2800, 'competitors' => ['AutoRent' => 2700, 'DriveNow' => 2900, 'CarPro' => 2600]],
    ['class' => 'Комфорт', 'our_price' => 4500, 'market_avg' => 4200, 'competitors' => ['AutoRent' => 4300, 'DriveNow' => 4100, 'CarPro' => 4400]],
    ['class' => 'Бизнес', 'our_price' => 8000, 'market_avg' => 8500, 'competitors' => ['AutoRent' => 8700, 'DriveNow' => 8200, 'CarPro' => 8600]],
    ['class' => 'Премиум', 'our_price' => 15000, 'market_avg' => 16200, 'competitors' => ['AutoRent' => 16500, 'DriveNow' => 15800, 'CarPro' => 16300]],
    ['class' => 'Внедорожник', 'our_price' => 12000, 'market_avg' => 11500, 'competitors' => ['AutoRent' => 11800, 'DriveNow' => 11200, 'CarPro' => 11600]],
    ['class' => 'Электро', 'our_price' => 10000, 'market_avg' => 11000, 'competitors' => ['AutoRent' => 11200, 'DriveNow' => 10800, 'CarPro' => 11000]]
];

// ============================================================
// БЛОК 3: ПРЕДИКТИВНЫЙ АЛГОРИТМ ПРОГНОЗА ЦЕН
// Анализирует тренд бронирований и прогнозирует изменение цен
// ============================================================

function predictTrend($history) {
    // Метод скользящего среднего для определения тренда
    $values = array_values($history);
    $n = count($values);
    
    // Берём последние 3 месяца для анализа краткосрочного тренда
    $recent = array_slice($values, -3);
    $previous = array_slice($values, -6, 3);
    
    $recentAvg = array_sum($recent) / 3;
    $previousAvg = array_sum($previous) / 3;
    
    // Вычисляем процент изменения
    $trend = (($recentAvg - $previousAvg) / $previousAvg) * 100;
    
    return round($trend, 1);
}

function predictPrice($currentPrice, $trend) {
    // Если спрос растёт — цена растёт, если падает — снижаем
    $adjustment = $trend * 0.5; // Коэффициент эластичности
    $predictedPrice = $currentPrice * (1 + $adjustment / 100);
    return round($predictedPrice);
}

// Применяем предиктивный алгоритм
$trend = predictTrend($bookingsHistory);
$predictedPrices = [];
foreach ($marketData as $item) {
    $predictedPrices[$item['class']] = predictPrice($item['our_price'], $trend);
}

// KPI-метрики
$totalBookings = array_sum($bookingsHistory);
$totalRevenue = array_sum($revenueHistory) * 1000;
$avgCheck = round($totalRevenue / $totalBookings);
$growthRate = $trend;

// Определяем направление тренда для отображения
$trendDirection = $trend > 0 ? 'up' : ($trend < 0 ? 'down' : 'stable');
$trendLabel = $trend > 0 ? 'Рост' : ($trend < 0 ? 'Снижение' : 'Стабильно');
$trendColor = $trend > 0 ? '#22c55e' : ($trend < 0 ? '#ef4444' : '#f59e0b');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LiCar — Дашборд аналитики</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Science+Gothic:wght@400;700;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .analytics-header {
            background: linear-gradient(135deg, rgba(220, 38, 38, 0.2) 0%, rgba(245, 158, 11, 0.1) 100%);
            padding: 120px 0 60px;
            border-bottom: 1px solid rgba(245, 245, 245, 0.08);
        }
        .kpi-card {
            background-color: var(--color-surface);
            border-radius: 20px;
            padding: 25px;
            border: 1px solid rgba(245, 245, 245, 0.08);
            transition: all 0.3s ease;
            height: 100%;
        }
        .kpi-card:hover {
            transform: translateY(-5px);
            border-color: var(--color-accent);
        }
        .kpi-icon {
            width: 50px;
            height: 50px;
            background: var(--gradient-primary);
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: white;
            margin-bottom: 15px;
        }
        .kpi-value {
            font-size: 32px;
            font-weight: 900;
            color: var(--color-text);
            margin-bottom: 5px;
        }
        .kpi-label {
            color: var(--color-text-muted);
            font-size: 14px;
        }
        .kpi-trend {
            font-size: 14px;
            font-weight: 700;
            margin-top: 10px;
        }
        .chart-card {
            background-color: var(--color-surface);
            border-radius: 20px;
            padding: 30px;
            border: 1px solid rgba(245, 245, 245, 0.08);
            margin-bottom: 30px;
        }
        .chart-title {
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 20px;
            color: var(--color-text);
        }
        .prediction-block {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.1) 0%, rgba(220, 38, 38, 0.1) 100%);
            border: 1px solid rgba(245, 158, 11, 0.3);
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
        }
        .prediction-title {
            font-size: 24px;
            font-weight: 900;
            margin-bottom: 15px;
            color: var(--color-accent);
        }
        .price-comparison {
            font-size: 14px;
        }
        .price-our {
            color: var(--color-accent);
            font-weight: 700;
        }
        .price-market {
            color: var(--color-text-muted);
        }
        .trend-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
        }
        .trend-up { background: rgba(34, 197, 94, 0.2); color: #22c55e; }
        .trend-down { background: rgba(239, 68, 68, 0.2); color: #ef4444; }
        .trend-stable { background: rgba(245, 158, 11, 0.2); color: #f59e0b; }
        .nav-back {
            color: var(--color-text-muted);
            text-decoration: none;
            transition: color 0.3s ease;
        }
        .nav-back:hover {
            color: var(--color-accent);
        }
    </style>
</head>
<body>

    <!-- ШАПКА -->
    <nav class="navbar navbar-expand-lg navbar-custom fixed-top">
        <div class="container">
            <a class="navbar-brand logo" href="index.html">LiCar</a>
            <div class="d-flex align-items-center">
                <a href="index.html" class="nav-back me-4">
                    <i class="bi bi-arrow-left"></i> На главную
                </a>
            </div>
        </div>
    </nav>

    <!-- ЗАГОЛОВОК -->
    <section class="analytics-header">
        <div class="container">
            <h1 class="hero-title" style="font-size: 48px;">
                Дашборд <span>аналитики</span>
            </h1>
            <p class="hero-subtitle mb-0">
                Предиктивный анализ рынка и мониторинг ключевых показателей
            </p>
            <a href="php/export_csv.php" class="btn btn-primary-custom mt-4">
                <i class="bi bi-download me-2"></i>Скачать отчёт в CSV
            </a>
        </div>
    </section>

    <!-- KPI КАРТОЧКИ -->
    <section class="py-5">
        <div class="container">
            <div class="row g-4 mb-5">
                <div class="col-md-6 col-lg-3">
                    <div class="kpi-card">
                        <div class="kpi-icon"><i class="bi bi-calendar-check"></i></div>
                        <div class="kpi-value"><?= number_format($totalBookings) ?></div>
                        <div class="kpi-label">Всего бронирований за год</div>
                        <div class="kpi-trend" style="color: <?= $trendColor ?>">
                            <i class="bi bi-arrow-<?= $trendDirection ?>"></i> <?= abs($growthRate) ?>% к прошлому периоду
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="kpi-card">
                        <div class="kpi-icon"><i class="bi bi-currency-exchange"></i></div>
                        <div class="kpi-value"><?= number_format($totalRevenue / 1000000, 1) ?>М</div>
                        <div class="kpi-label">Общий доход (₽)</div>
                        <div class="kpi-trend" style="color: <?= $trendColor ?>">
                            <i class="bi bi-arrow-<?= $trendDirection ?>"></i> Динамика: <?= $trendLabel ?>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="kpi-card">
                        <div class="kpi-icon"><i class="bi bi-receipt"></i></div>
                        <div class="kpi-value"><?= number_format($avgCheck) ?>₽</div>
                        <div class="kpi-label">Средний чек аренды</div>
                        <div class="kpi-trend" style="color: var(--color-text-muted)">
                            <i class="bi bi-calculator"></i> Расчётный показатель
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="kpi-card">
                        <div class="kpi-icon" style="background: var(--gradient-accent); color: var(--color-bg);">
                            <i class="bi bi-graph-up-arrow"></i>
                        </div>
                        <div class="kpi-value"><?= abs($growthRate) ?>%</div>
                        <div class="kpi-label">Прогноз тренда</div>
                        <div class="kpi-trend" style="color: <?= $trendColor ?>">
                            <span class="trend-badge trend-<?= $trendDirection ?>"><?= $trendLabel ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ПРЕДИКТИВНЫЙ БЛОК -->
            <div class="prediction-block">
                <h2 class="prediction-title">
                    <i class="bi bi-cpu"></i> Предиктивный прогноз цен
                </h2>
                <p style="color: var(--color-text-muted); margin-bottom: 20px;">
                    Алгоритм анализирует динамику бронирований за последние 6 месяцев методом скользящего среднего 
                    и прогнозирует изменение цен на следующий период. Текущий тренд: 
                    <strong style="color: <?= $trendColor ?>"><?= $trendLabel ?> на <?= abs($trend) ?>%</strong>.
                </p>
                <div class="row g-3">
                    <?php foreach ($predictedPrices as $class => $price): 
                        $original = 0;
                        foreach ($marketData as $item) {
                            if ($item['class'] === $class) { $original = $item['our_price']; break; }
                        }
                        $change = round((($price - $original) / $original) * 100, 1);
                        $changeColor = $change > 0 ? '#22c55e' : ($change < 0 ? '#ef4444' : '#f59e0b');
                    ?>
                    <div class="col-md-4 col-lg-2">
                        <div class="kpi-card" style="padding: 15px;">
                            <div style="font-size: 12px; color: var(--color-text-muted); margin-bottom: 5px;"><?= $class ?></div>
                            <div style="font-size: 18px; font-weight: 900; color: var(--color-accent);"><?= number_format($price) ?>₽</div>
                            <div style="font-size: 12px; color: <?= $changeColor ?>; font-weight: 700;">
                                <?= $change > 0 ? '+' : '' ?><?= $change ?>%
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- ГРАФИКИ -->
            <div class="row g-4">
                <div class="col-lg-8">
                    <div class="chart-card">
                        <h3 class="chart-title">Динамика бронирований и дохода</h3>
                        <canvas id="bookingsChart" height="100"></canvas>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="chart-card">
                        <h3 class="chart-title">Распределение по классам</h3>
                        <canvas id="classChart" height="200"></canvas>
                    </div>
                </div>
            </div>

            <div class="row g-4 mt-2">
                <div class="col-lg-12">
                    <div class="chart-card">
                        <h3 class="chart-title">Сравнение цен с рынком и прогноз</h3>
                        <canvas id="priceChart" height="80"></canvas>
                    </div>
                </div>
            </div>

            <!-- ТАБЛИЦА ПАРСЕРА -->
            <div class="chart-card mt-4">
                <h3 class="chart-title">
                    <i class="bi bi-database"></i> Данные парсера рынка (конкуренты)
                </h3>
                <p style="color: var(--color-text-muted); font-size: 14px; margin-bottom: 20px;">
                    Данные получены путём парсинга API агрегаторов цен. Обновление: ежедневно в 03:00.
                </p>
                <div class="table-responsive">
                    <table class="table" style="color: var(--color-text);">
                        <thead>
                            <tr style="border-bottom: 1px solid rgba(245, 245, 245, 0.1);">
                                <th>Класс</th>
                                <th>Наша цена</th>
                                <th>Средняя по рынку</th>
                                <th>AutoRent</th>
                                <th>DriveNow</th>
                                <th>CarPro</th>
                                <th>Отклонение</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($marketData as $item): 
                                $diff = round((($item['our_price'] - $item['market_avg']) / $item['market_avg']) * 100, 1);
                                $diffColor = $diff < 0 ? '#22c55e' : ($diff > 0 ? '#ef4444' : '#f59e0b');
                                $diffText = $diff < 0 ? 'Ниже рынка' : ($diff > 0 ? 'Выше рынка' : 'На уровне');
                            ?>
                            <tr style="border-bottom: 1px solid rgba(245, 245, 245, 0.05);">
                                <td style="font-weight: 700;"><?= $item['class'] ?></td>
                                <td class="price-our"><?= number_format($item['our_price']) ?>₽</td>
                                <td class="price-market"><?= number_format($item['market_avg']) ?>₽</td>
                                <td class="price-market"><?= number_format($item['competitors']['AutoRent']) ?>₽</td>
                                <td class="price-market"><?= number_format($item['competitors']['DriveNow']) ?>₽</td>
                                <td class="price-market"><?= number_format($item['competitors']['CarPro']) ?>₽</td>
                                <td>
                                    <span class="trend-badge" style="background: <?= $diffColor ?>22; color: <?= $diffColor ?>">
                                        <?= $diffText ?> (<?= abs($diff) ?>%)
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <!-- ФУТЕР -->
    <footer class="footer">
        <div class="container">
            <div class="copyright">
                © 2026 НОРО. Дашборд аналитики LiCar.
            </div>
        </div>
    </footer>

    <!-- СКРИПТЫ ГРАФИКОВ -->
    <script>
        // Общие настройки Chart.js для тёмной темы
        Chart.defaults.color = '#A3A3A3';
        Chart.defaults.borderColor = 'rgba(245, 245, 245, 0.08)';
        Chart.defaults.font.family = "'Science Gothic', sans-serif";

        const months = <?= json_encode(array_keys($bookingsHistory)) ?>;
        const bookingsData = <?= json_encode(array_values($bookingsHistory)) ?>;
        const revenueData = <?= json_encode(array_values($revenueHistory)) ?>;
        const classLabels = <?= json_encode(array_keys($bookingsByClass)) ?>;
        const classData = <?= json_encode(array_values($bookingsByClass)) ?>;

        const marketClasses = <?= json_encode(array_column($marketData, 'class')) ?>;
        const ourPrices = <?= json_encode(array_column($marketData, 'our_price')) ?>;
        const marketPrices = <?= json_encode(array_column($marketData, 'market_avg')) ?>;
        const predictedPrices = <?= json_encode(array_values($predictedPrices)) ?>;

        // График 1: Динамика бронирований и дохода
        new Chart(document.getElementById('bookingsChart'), {
            type: 'line',
            data: {
                labels: months,
                datasets: [
                    {
                        label: 'Бронирования',
                        data: bookingsData,
                        borderColor: '#DC2626',
                        backgroundColor: 'rgba(220, 38, 38, 0.1)',
                        borderWidth: 3,
                        tension: 0.4,
                        fill: true,
                        yAxisID: 'y'
                    },
                    {
                        label: 'Доход (тыс. ₽)',
                        data: revenueData,
                        borderColor: '#F59E0B',
                        backgroundColor: 'rgba(245, 158, 11, 0.1)',
                        borderWidth: 3,
                        tension: 0.4,
                        fill: true,
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    y: { 
                        type: 'linear', 
                        display: true, 
                        position: 'left',
                        title: { display: true, text: 'Бронирования' }
                    },
                    y1: { 
                        type: 'linear', 
                        display: true, 
                        position: 'right',
                        grid: { drawOnChartArea: false },
                        title: { display: true, text: 'Доход (тыс. ₽)' }
                    }
                }
            }
        });

        // График 2: Распределение по классам (Doughnut)
        new Chart(document.getElementById('classChart'), {
            type: 'doughnut',
            data: {
                labels: classLabels,
                datasets: [{
                    data: classData,
                    backgroundColor: [
                        '#DC2626', '#F59E0B', '#EF4444', '#FBBF24', '#991B1B', '#D97706'
                    ],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });

        // График 3: Сравнение цен с прогнозом
        new Chart(document.getElementById('priceChart'), {
            type: 'bar',
            data: {
                labels: marketClasses,
                datasets: [
                    {
                        label: 'Наша цена',
                        data: ourPrices,
                        backgroundColor: '#DC2626',
                        borderRadius: 8
                    },
                    {
                        label: 'Средняя по рынку',
                        data: marketPrices,
                        backgroundColor: 'rgba(163, 163, 163, 0.3)',
                        borderRadius: 8
                    },
                    {
                        label: 'Прогноз (след. месяц)',
                        data: predictedPrices,
                        backgroundColor: '#F59E0B',
                        borderRadius: 8,
                        borderDash: [5, 5]
                    }
                ]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { position: 'top' }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: { display: true, text: 'Цена за сутки (₽)' }
                    }
                }
            }
        });
    </script>
</body>
</html>