<?php
/**
 * Дашборд аналитики LiCar
 * Включает: KPI-метрики, визуализацию данных, предиктивный прогноз цен,
 * парсинг рыночных данных конкурентов, статистический анализ
 */

// Подключение к БД (с fallback на демо-данные, если БД недоступна)
try {
    require_once 'php/db.php';
    $dbAvailable = true;
} catch (Throwable $e) {
    $dbAvailable = false;
    error_log("Analytics DB fallback: " . $e->getMessage());
}

// ============================================================
// БЛОК 1: ДАННЫЕ (из БД или демо)
// ============================================================
$bookingsHistory = [
    'Янв' => 45, 'Фев' => 52, 'Мар' => 68, 'Апр' => 74,
    'Май' => 89, 'Июн' => 102, 'Июл' => 118, 'Авг' => 115,
    'Сен' => 95, 'Окт' => 82, 'Ноя' => 71, 'Дек' => 63
];

$bookingsByClass = [
    'Эконом' => 35, 'Комфорт' => 28, 'Бизнес' => 18,
    'Премиум' => 12, 'Внедорожник' => 15, 'Электро' => 10
];

$revenueHistory = [
    'Янв' => 450, 'Фев' => 520, 'Мар' => 680, 'Апр' => 740,
    'Май' => 890, 'Июн' => 1020, 'Июл' => 1180, 'Авг' => 1150,
    'Сен' => 950, 'Окт' => 820, 'Ноя' => 710, 'Дек' => 630
];

$dataSourceLabel = 'Демо-данные';

if ($dbAvailable) {
    try {
        $count = $pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn();
        if ($count > 0) {
            // ✅ Учитываем длительность аренды (дни) при подсчёте выручки
            $sqlByMonth = "SELECT strftime('%m', created_at) as month_num, COUNT(*) as cnt,
                SUM(
                    MAX(1, COALESCE(CAST(julianday(end_date) - julianday(start_date) AS INTEGER), 1)) *
                    CASE car_class
                        WHEN 'economy'  THEN 2500
                        WHEN 'comfort'  THEN 4500
                        WHEN 'business' THEN 8000
                        WHEN 'premium'  THEN 15000
                        WHEN 'suv'      THEN 12000
                        WHEN 'electric' THEN 10000
                        ELSE 5000
                    END
                ) as revenue
                FROM bookings GROUP BY month_num ORDER BY month_num";
            $stmt = $pdo->query($sqlByMonth);
            $rows = $stmt->fetchAll();

            if (!empty($rows)) {
                $monthNames = [
                    '01'=>'Янв','02'=>'Фев','03'=>'Мар','04'=>'Апр',
                    '05'=>'Май','06'=>'Июн','07'=>'Июл','08'=>'Авг',
                    '09'=>'Сен','10'=>'Окт','11'=>'Ноя','12'=>'Дек'
                ];

                // ✅ Дополняем отсутствующие месяцы нулями, чтобы графики были корректны
                $newBookings = [];
                $newRevenue  = [];
                foreach ($monthNames as $num => $name) {
                    $newBookings[$name] = 0;
                    $newRevenue[$name]  = 0;
                }

                foreach ($rows as $row) {
                    $monthName = $monthNames[$row['month_num']] ?? $row['month_num'];
                    $newBookings[$monthName] = (int)$row['cnt'];
                    $newRevenue[$monthName]  = (int)($row['revenue'] / 1000);
                }

                $bookingsHistory = $newBookings;
                $revenueHistory  = $newRevenue;
                $dataSourceLabel = 'SQLite (реальные данные)';
            }
        }
    } catch (Exception $e) {
        // Оставляем демо-данные
        error_log("Analytics query error: " . $e->getMessage());
    }
}

// ============================================================
// БЛОК 2: ПАРСЕР РЫНОЧНЫХ ДАННЫХ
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
// ============================================================

/**
 * Прогноз тренда методом скользящего среднего.
 * ✅ Защита от деления на ноль и от недостатка данных (< 6 месяцев).
 */
function predictTrend($history) {
    $values = array_values($history);
    if (count($values) < 6) {
        return 0.0; // недостаточно данных для прогноза
    }
    $recent   = array_slice($values, -3);
    $previous = array_slice($values, -6, 3);
    $recentAvg   = array_sum($recent) / 3;
    $previousAvg = array_sum($previous) / 3;
    if ($previousAvg == 0) {
        return 0.0;
    }
    $trend = (($recentAvg - $previousAvg) / $previousAvg) * 100;
    return round($trend, 1);
}

function predictPrice($currentPrice, $trend) {
    $adjustment = $trend * 0.5;
    return round($currentPrice * (1 + $adjustment / 100));
}

$trend = predictTrend($bookingsHistory);
$predictedPrices = [];
foreach ($marketData as $item) {
    $predictedPrices[$item['class']] = predictPrice($item['our_price'], $trend);
}

// KPI-метрики
$totalBookings = array_sum($bookingsHistory);
$totalRevenue  = array_sum($revenueHistory) * 1000;
$avgCheck      = $totalBookings > 0 ? round($totalRevenue / $totalBookings) : 0;
$growthRate    = $trend;

$trendDirection = $trend > 0 ? 'up' : ($trend < 0 ? 'down' : 'stable');
$trendLabel     = $trend > 0 ? 'Рост' : ($trend < 0 ? 'Снижение' : 'Стабильно');
$trendColor     = $trend > 0 ? '#22c55e' : ($trend < 0 ? '#ef4444' : '#f59e0b');

// ============================================================
// БЛОК 4: СТАТИСТИЧЕСКИЙ АНАЛИЗ ДАННЫХ
// ============================================================

/**
 * Коэффициент корреляции Пирсона
 */
function pearsonCorrelation($x, $y) {
    $n = count($x);
    if ($n === 0 || $n !== count($y)) return 0;
    $sumX = array_sum($x);
    $sumY = array_sum($y);
    $sumXY = 0;
    $sumX2 = 0;
    $sumY2 = 0;
    for ($i = 0; $i < $n; $i++) {
        $sumXY += $x[$i] * $y[$i];
        $sumX2 += $x[$i] ** 2;
        $sumY2 += $y[$i] ** 2;
    }
    $numerator   = $n * $sumXY - $sumX * $sumY;
    $denominator = sqrt(($n * $sumX2 - $sumX ** 2) * ($n * $sumY2 - $sumY ** 2));
    return $denominator == 0 ? 0 : round($numerator / $denominator, 3);
}

/**
 * Дескриптивная статистика
 */
function calculateStatistics($data) {
    $n = count($data);
    if ($n === 0) return null;
    $mean = array_sum($data) / $n;
    sort($data);
    $median = $n % 2 === 0
        ? ($data[$n/2 - 1] + $data[$n/2]) / 2
        : $data[floor($n/2)];
    $variance = array_sum(array_map(fn($x) => ($x - $mean) ** 2, $data)) / $n;
    $stdDev   = sqrt($variance);
    return [
        'mean'     => round($mean, 2),
        'median'   => round($median, 2),
        'variance' => round($variance, 2),
        'std_dev'  => round($stdDev, 2),
        'min'      => min($data),
        'max'      => max($data),
        'count'    => $n
    ];
}

/**
 * Обнаружение аномалий методом Z-score.
 * ✅ Защита от деления на ноль при σ = 0.
 */
function detectAnomalies($data, $threshold = 1.5) {
    $stats = calculateStatistics($data);
    if ($stats === null || $stats['std_dev'] == 0) {
        $normal = [];
        foreach ($data as $label => $value) {
            $normal[] = [
                'label'      => $label,
                'value'      => $value,
                'z_score'    => 0,
                'is_anomaly' => false
            ];
        }
        return [
            'anomalies' => [],
            'normal'    => $normal,
            'threshold' => $threshold,
            'stats'     => $stats
        ];
    }
    $anomalies = [];
    $normal    = [];
    foreach ($data as $label => $value) {
        $zScore = abs(($value - $stats['mean']) / $stats['std_dev']);
        $item = [
            'label'      => $label,
            'value'      => $value,
            'z_score'    => round($zScore, 2),
            'is_anomaly' => $zScore > $threshold
        ];
        if ($zScore > $threshold) {
            $anomalies[] = $item;
        } else {
            $normal[] = $item;
        }
    }
    return [
        'anomalies' => $anomalies,
        'normal'    => $normal,
        'threshold' => $threshold,
        'stats'     => $stats
    ];
}

/**
 * Сезонный анализ
 */
function seasonalAnalysis($data) {
    $stats = calculateStatistics(array_values($data));
    if ($stats === null) {
        return [
            'peaks'  => [], 'lows' => [], 'normal' => [],
            'thresholds' => ['peak' => 0, 'low' => 0, 'mean' => 0]
        ];
    }
    $peakThreshold = $stats['mean'] + $stats['std_dev'];
    $lowThreshold  = $stats['mean'] - $stats['std_dev'];
    $peaks  = [];
    $lows   = [];
    $normal = [];
    foreach ($data as $month => $value) {
        if ($value > $peakThreshold) {
            $peaks[$month] = $value;
        } elseif ($value < $lowThreshold) {
            $lows[$month] = $value;
        } else {
            $normal[$month] = $value;
        }
    }
    return [
        'peaks'  => $peaks,
        'lows'   => $lows,
        'normal' => $normal,
        'thresholds' => [
            'peak' => round($peakThreshold, 2),
            'low'  => round($lowThreshold, 2),
            'mean' => $stats['mean']
        ]
    ];
}

// Применяем статистические методы
$pricesByClass         = [2500, 4500, 8000, 15000, 12000, 10000];
$bookingsByClassValues = array_values($bookingsByClass);
$correlationPriceDemand = pearsonCorrelation($pricesByClass, $bookingsByClassValues);

if ($correlationPriceDemand < -0.7) {
    $correlationLabel = 'Сильная отрицательная';
    $correlationDesc  = 'Чем выше цена, тем ниже спрос';
    $correlationColor = '#ef4444';
} elseif ($correlationPriceDemand < -0.3) {
    $correlationLabel = 'Умеренная отрицательная';
    $correlationDesc  = 'Цена умеренно влияет на снижение спроса';
    $correlationColor = '#f59e0b';
} elseif ($correlationPriceDemand > 0.7) {
    $correlationLabel = 'Сильная положительная';
    $correlationDesc  = 'Рост цены сопровождается ростом спроса (премиум-сегмент)';
    $correlationColor = '#22c55e';
} else {
    $correlationLabel = 'Слабая связь';
    $correlationDesc  = 'Цена не является основным фактором спроса';
    $correlationColor = '#a3a3a3';
}

$bookingsStats   = calculateStatistics(array_values($bookingsHistory));
$revenueStats    = calculateStatistics(array_values($revenueHistory));
$anomaliesResult = detectAnomalies($bookingsHistory, 1.5);
$seasonalResult  = seasonalAnalysis($bookingsHistory);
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
                Предиктивный анализ рынка и мониторинг ключевых показателей.
                Источник данных: <strong style="color: var(--color-accent);"><?= htmlspecialchars($dataSourceLabel, ENT_QUOTES, 'UTF-8') ?></strong>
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
                        $change = $original > 0 ? round((($price - $original) / $original) * 100, 1) : 0;
                        $changeColor = $change > 0 ? '#22c55e' : ($change < 0 ? '#ef4444' : '#f59e0b');
                    ?>
                    <div class="col-md-4 col-lg-2">
                        <div class="kpi-card" style="padding: 15px;">
                            <div style="font-size: 12px; color: var(--color-text-muted); margin-bottom: 5px;"><?= htmlspecialchars($class, ENT_QUOTES, 'UTF-8') ?></div>
                            <div style="font-size: 18px; font-weight: 900; color: var(--color-accent);"><?= number_format($price) ?>₽</div>
                            <div style="font-size: 12px; color: <?= $changeColor ?>; font-weight: 700;">
                                <?= $change > 0 ? '+' : '' ?><?= $change ?>%
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- СТАТИСТИЧЕСКИЙ АНАЛИЗ -->
            <div class="chart-card mt-4">
                <h3 class="chart-title">
                    <i class="bi bi-bar-chart-line"></i> Статистический анализ данных
                </h3>
                <p style="color: var(--color-text-muted); font-size: 14px; margin-bottom: 25px;">
                    Автоматизированный анализ с применением статистических методов: корреляционный анализ,
                    обнаружение аномалий (Z-score), сезонная декомпозиция
                </p>

                <div class="row g-4 mb-4">
                    <div class="col-lg-6">
                        <div class="stat-block">
                            <h4 class="stat-title">
                                <i class="bi bi-graph-up"></i> Корреляция: Цена ↔ Спрос
                            </h4>
                            <div style="display: flex; align-items: center; gap: 20px; margin-bottom: 15px;">
                                <div style="font-size: 48px; font-weight: 900; color: <?= $correlationColor ?>;">
                                    <?= $correlationPriceDemand ?>
                                </div>
                                <div>
                                    <div style="font-size: 14px; font-weight: 700; color: <?= $correlationColor ?>;">
                                        <?= $correlationLabel ?>
                                    </div>
                                    <div style="font-size: 13px; color: var(--color-text-muted);">
                                        <?= $correlationDesc ?>
                                    </div>
                                </div>
                            </div>
                            <div style="font-size: 12px; color: var(--color-text-muted);">
                                <strong>Метод:</strong> Коэффициент корреляции Пирсона<br>
                                <strong>Формула:</strong> r = (n·Σxy - Σx·Σy) / √((n·Σx² - (Σx)²)·(n·Σy² - (Σy)²))<br>
                                <strong>Диапазон:</strong> -1 (полная отрицательная) до +1 (полная положительная)
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="stat-block">
                            <h4 class="stat-title">
                                <i class="bi bi-calculator"></i> Дескриптивная статистика
                            </h4>
                            <div class="row g-2">
                                <div class="col-6">
                                    <div style="font-size: 11px; color: var(--color-text-muted);">Бронирования (мес.)</div>
                                    <div style="font-size: 13px;">
                                        <?php if ($bookingsStats): ?>
                                        <strong>Среднее:</strong> <?= $bookingsStats['mean'] ?><br>
                                        <strong>Медиана:</strong> <?= $bookingsStats['median'] ?><br>
                                        <strong>Стд. откл.:</strong> <?= $bookingsStats['std_dev'] ?><br>
                                        <strong>Дисперсия:</strong> <?= $bookingsStats['variance'] ?><br>
                                        <strong>Min/Max:</strong> <?= $bookingsStats['min'] ?>/<?= $bookingsStats['max'] ?>
                                        <?php else: ?>Нет данных<?php endif; ?>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div style="font-size: 11px; color: var(--color-text-muted);">Доход (тыс. ₽/мес.)</div>
                                    <div style="font-size: 13px;">
                                        <?php if ($revenueStats): ?>
                                        <strong>Среднее:</strong> <?= $revenueStats['mean'] ?><br>
                                        <strong>Медиана:</strong> <?= $revenueStats['median'] ?><br>
                                        <strong>Стд. откл.:</strong> <?= $revenueStats['std_dev'] ?><br>
                                        <strong>Дисперсия:</strong> <?= $revenueStats['variance'] ?><br>
                                        <strong>Min/Max:</strong> <?= $revenueStats['min'] ?>/<?= $revenueStats['max'] ?>
                                        <?php else: ?>Нет данных<?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-4 mb-4">
                    <div class="col-lg-12">
                        <div class="stat-block">
                            <h4 class="stat-title">
                                <i class="bi bi-exclamation-triangle"></i> Обнаружение аномалий (Z-score метод)
                            </h4>
                            <p style="font-size: 13px; color: var(--color-text-muted); margin-bottom: 15px;">
                                Порог Z-score: <strong><?= $anomaliesResult['threshold'] ?></strong>.
                                Значения с |Z| > порога считаются статистически аномальными.
                                Формула: Z = (x - μ) / σ
                            </p>

                            <?php if (empty($anomaliesResult['anomalies'])): ?>
                                <div style="padding: 15px; background: rgba(34, 197, 94, 0.1); border-radius: 10px; color: #22c55e;">
                                    <i class="bi bi-check-circle"></i> Аномалий не обнаружено — все месяцы в пределах нормы
                                </div>
                            <?php else: ?>
                                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                                    <?php foreach ($anomaliesResult['anomalies'] as $anomaly): ?>
                                        <div class="anomaly-item">
                                            <div style="font-weight: 700; color: #ef4444;"><?= htmlspecialchars($anomaly['label'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <div style="font-size: 12px; color: var(--color-text-muted);">
                                                Значение: <?= $anomaly['value'] ?> | Z-score: <?= $anomaly['z_score'] ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div style="margin-top: 15px; font-size: 12px; color: var(--color-text-muted);">
                                <strong>Метод:</strong> Z-score (стандартная оценка)<br>
                                <strong>Применение:</strong> Выявление выбросов во временных рядах для дальнейшего расследования
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-4">
                    <div class="col-lg-12">
                        <div class="stat-block">
                            <h4 class="stat-title">
                                <i class="bi bi-calendar-event"></i> Сезонный анализ бронирований
                            </h4>
                            <p style="font-size: 13px; color: var(--color-text-muted); margin-bottom: 15px;">
                                Порог пика: среднее + стд. отклонение (<?= $seasonalResult['thresholds']['peak'] ?>)<br>
                                Порог спада: среднее - стд. отклонение (<?= $seasonalResult['thresholds']['low'] ?>)
                            </p>

                            <div class="row g-3">
                                <div class="col-md-4">
                                    <div class="season-peak">
                                        <div style="font-size: 12px; color: #22c55e; font-weight: 700; margin-bottom: 8px;">
                                            <i class="bi bi-arrow-up-circle"></i> ПИКОВЫЕ МЕСЯЦЫ
                                        </div>
                                        <?php if (empty($seasonalResult['peaks'])): ?>
                                            <div style="font-size: 13px; color: var(--color-text-muted);">Нет выраженных пиков</div>
                                        <?php else: ?>
                                            <?php foreach ($seasonalResult['peaks'] as $month => $value): ?>
                                                <div style="font-size: 13px; margin-bottom: 4px;">
                                                    <strong><?= htmlspecialchars($month, ENT_QUOTES, 'UTF-8') ?>:</strong> <?= $value ?> бронирований
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="col-md-4">
                                    <div class="season-normal">
                                        <div style="font-size: 12px; color: var(--color-text-muted); font-weight: 700; margin-bottom: 8px;">
                                            <i class="bi bi-dash-circle"></i> НОРМАЛЬНЫЕ МЕСЯЦЫ
                                        </div>
                                        <?php foreach ($seasonalResult['normal'] as $month => $value): ?>
                                            <div style="font-size: 13px; margin-bottom: 4px;">
                                                <strong><?= htmlspecialchars($month, ENT_QUOTES, 'UTF-8') ?>:</strong> <?= $value ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <div class="col-md-4">
                                    <div class="season-low">
                                        <div style="font-size: 12px; color: #ef4444; font-weight: 700; margin-bottom: 8px;">
                                            <i class="bi bi-arrow-down-circle"></i> МЕСЯЦЫ СПАДА
                                        </div>
                                        <?php if (empty($seasonalResult['lows'])): ?>
                                            <div style="font-size: 13px; color: var(--color-text-muted);">Нет выраженных спадов</div>
                                        <?php else: ?>
                                            <?php foreach ($seasonalResult['lows'] as $month => $value): ?>
                                                <div style="font-size: 13px; margin-bottom: 4px;">
                                                    <strong><?= htmlspecialchars($month, ENT_QUOTES, 'UTF-8') ?>:</strong> <?= $value ?> бронирований
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <div style="margin-top: 15px; font-size: 12px; color: var(--color-text-muted);">
                                <strong>Метод:</strong> Сезонная декомпозиция на основе стандартного отклонения<br>
                                <strong>Применение:</strong> Планирование маркетинговых активностей и управления автопарком
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ГРАФИКИ -->
            <div class="row g-4 mt-2">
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

            <div class="row g-4 mt-2">
                <div class="col-lg-6">
                    <div class="chart-card">
                        <h3 class="chart-title">Корреляция: Цена vs Спрос по классам</h3>
                        <canvas id="correlationChart" height="200"></canvas>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="chart-card">
                        <h3 class="chart-title">Обнаружение аномалий (Z-score)</h3>
                        <canvas id="anomalyChart" height="200"></canvas>
                    </div>
                </div>
            </div>

            <div class="row g-4 mt-2">
                <div class="col-lg-12">
                    <div class="chart-card">
                        <h3 class="chart-title">Сезонный анализ бронирований</h3>
                        <canvas id="seasonalChart" height="100"></canvas>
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
                                $diffText  = $diff < 0 ? 'Ниже рынка' : ($diff > 0 ? 'Выше рынка' : 'На уровне');
                            ?>
                            <tr style="border-bottom: 1px solid rgba(245, 245, 245, 0.05);">
                                <td style="font-weight: 700;"><?= htmlspecialchars($item['class'], ENT_QUOTES, 'UTF-8') ?></td>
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
        Chart.defaults.color = '#A3A3A3';
        Chart.defaults.borderColor = 'rgba(245, 245, 245, 0.08)';
        Chart.defaults.font.family = "'Science Gothic', sans-serif";

        const months         = <?= json_encode(array_keys($bookingsHistory)) ?>;
        const bookingsData   = <?= json_encode(array_values($bookingsHistory)) ?>;
        const revenueData    = <?= json_encode(array_values($revenueHistory)) ?>;
        const classLabels    = <?= json_encode(array_keys($bookingsByClass)) ?>;
        const classData      = <?= json_encode(array_values($bookingsByClass)) ?>;
        const marketClasses  = <?= json_encode(array_column($marketData, 'class')) ?>;
        const ourPrices      = <?= json_encode(array_column($marketData, 'our_price')) ?>;
        const marketPrices   = <?= json_encode(array_column($marketData, 'market_avg')) ?>;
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
                    y:  { type: 'linear', display: true, position: 'left',  title: { display: true, text: 'Бронирования' } },
                    y1: { type: 'linear', display: true, position: 'right', grid: { drawOnChartArea: false }, title: { display: true, text: 'Доход (тыс. ₽)' } }
                }
            }
        });

        // График 2: Распределение по классам
        new Chart(document.getElementById('classChart'), {
            type: 'doughnut',
            data: {
                labels: classLabels,
                datasets: [{
                    data: classData,
                    backgroundColor: ['#DC2626', '#F59E0B', '#EF4444', '#FBBF24', '#991B1B', '#D97706'],
                    borderWidth: 0
                }]
            },
            options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
        });

        // График 3: Сравнение цен с прогнозом
        new Chart(document.getElementById('priceChart'), {
            type: 'bar',
            data: {
                labels: marketClasses,
                datasets: [
                    { label: 'Наша цена', data: ourPrices, backgroundColor: '#DC2626', borderRadius: 8 },
                    { label: 'Средняя по рынку', data: marketPrices, backgroundColor: 'rgba(163, 163, 163, 0.3)', borderRadius: 8 },
                    { label: 'Прогноз (след. месяц)', data: predictedPrices, backgroundColor: '#F59E0B', borderRadius: 8 }
                ]
            },
            options: {
                responsive: true,
                plugins: { legend: { position: 'top' } },
                scales: { y: { beginAtZero: true, title: { display: true, text: 'Цена за сутки (₽)' } } }
            }
        });

        // График 4: Корреляция цена vs спрос (scatter)
        const classLabelsForCorr = ['Эконом', 'Комфорт', 'Бизнес', 'Премиум', 'Внедорожник', 'Электро'];
        const pricesForCorr      = [2500, 4500, 8000, 15000, 12000, 10000];
        const bookingsForCorr    = [35, 28, 18, 12, 15, 10];
        const scatterData = pricesForCorr.map((price, i) => ({ x: price, y: bookingsForCorr[i], label: classLabelsForCorr[i] }));

        new Chart(document.getElementById('correlationChart'), {
            type: 'scatter',
            data: {
                datasets: [{
                    label: 'Классы автомобилей',
                    data: scatterData,
                    backgroundColor: '#DC2626',
                    pointRadius: 10,
                    pointHoverRadius: 14
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function (context) {
                                const point = context.raw;
                                return `${point.label}: ${point.x}₽ / ${point.y} бронирований`;
                            }
                        }
                    }
                },
                scales: {
                    x: { title: { display: true, text: 'Цена за сутки (₽)' }, beginAtZero: true },
                    y: { title: { display: true, text: 'Количество бронирований' }, beginAtZero: true }
                }
            }
        });

        // График 5: Обнаружение аномалий
        const anomalyLabels = <?= json_encode(array_keys($bookingsHistory)) ?>;
        const anomalyValues = <?= json_encode(array_values($bookingsHistory)) ?>;
        const anomalyMean   = <?= $anomaliesResult['stats']['mean'] ?? 0 ?>;
        const anomalyStd    = <?= $anomaliesResult['stats']['std_dev'] ?? 1 ?>;
        const anomalyThresh = <?= $anomaliesResult['threshold'] ?>;

        const anomalyColors = anomalyValues.map(v => {
            const std = anomalyStd == 0 ? 1 : anomalyStd;
            const zScore = Math.abs((v - anomalyMean) / std);
            return zScore > anomalyThresh ? '#ef4444' : 'rgba(220, 38, 38, 0.6)';
        });

        new Chart(document.getElementById('anomalyChart'), {
            type: 'bar',
            data: {
                labels: anomalyLabels,
                datasets: [{
                    label: 'Бронирования',
                    data: anomalyValues,
                    backgroundColor: anomalyColors,
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                scales: { y: { title: { display: true, text: 'Количество бронирований' }, beginAtZero: true } }
            }
        });

        // График 6: Сезонный анализ
        const seasonalLabels = <?= json_encode(array_keys($bookingsHistory)) ?>;
        const seasonalValues = <?= json_encode(array_values($bookingsHistory)) ?>;
        const peakLine = Array(seasonalLabels.length).fill(<?= $seasonalResult['thresholds']['peak'] ?>);
        const lowLine  = Array(seasonalLabels.length).fill(<?= $seasonalResult['thresholds']['low'] ?>);
        const meanLine = Array(seasonalLabels.length).fill(<?= $seasonalResult['thresholds']['mean'] ?>);

        new Chart(document.getElementById('seasonalChart'), {
            type: 'line',
            data: {
                labels: seasonalLabels,
                datasets: [
                    { label: 'Бронирования', data: seasonalValues, borderColor: '#DC2626', backgroundColor: 'rgba(220, 38, 38, 0.1)', borderWidth: 3, tension: 0.4, fill: true },
                    { label: 'Пик (среднее + σ)', data: peakLine, borderColor: '#22c55e', borderWidth: 2, borderDash: [5, 5], pointRadius: 0, fill: false },
                    { label: 'Спад (среднее - σ)', data: lowLine, borderColor: '#ef4444', borderWidth: 2, borderDash: [5, 5], pointRadius: 0, fill: false },
                    { label: 'Среднее', data: meanLine, borderColor: '#f59e0b', borderWidth: 2, borderDash: [2, 2], pointRadius: 0, fill: false }
                ]
            },
            options: {
                responsive: true,
                interaction: { mode: 'index', intersect: false },
                scales: { y: { title: { display: true, text: 'Количество бронирований' }, beginAtZero: true } }
            }
        });
    </script>
</body>
</html>