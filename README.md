Я — студент, увлекаюсь автомобилями, и я хочу создать сайт аренды автомобилей
с аналитикой, чтобы показать, как можно совместить удобный сервис бронирования
и умный дашборд с прогнозом цен.

В проекте будет один сайт с главной страницей (каталог авто и форма
бронирования) и отдельной страницей аналитики.

Основные возможности проекта для знакомства с ним:
На главной странице пользователь выбирает место получения, даты аренды,
класс автомобиля, вводит email и телефон. Форма проверяет данные на клиенте
(HTML5) и на сервере (PHP), после отправки заявка сохраняется в базу,
а пользователь видит сообщение с номером бронирования.

На странице аналитики собраны ключевые показатели: количество бронирований,
общий доход, средний чек и прогноз тренда. Прогноз считается методом
скользящего среднего по последним 6 месяцам. Также на дашборде есть
статистический анализ: корреляция цены и спроса (коэффициент Пирсона),
обнаружение аномалий методом Z-score, сезонный анализ (пики и спады)
и сравнение наших цен с конкурентами (AutoRent, DriveNow, CarPro).

Формат работы с данными будет следующим:
Все бронирования сохраняются в базе SQLite в таблице bookings.
Аналитика читает эти данные и строит графики (Chart.js).
Если данных нет — дашборд работает на демо-данных.
Отчёт можно скачать в CSV и открыть в Excel.

Это информационный сервис, но каждая бронь
увеличивает показатели на дашборде в реальном времени.

Среда разработки: XAMPP (Apache + PHP).
Язык программирования: PHP, JavaScript, SQL.
База данных: SQLite.
Операционная система: Windows.
----------------------------------------------------------------------------------
I am a student with a passion for cars, and I want to build a car rental website
that includes analytics—demonstrating how to combine a user-friendly booking service
with a smart dashboard featuring price forecasting.

The project will consist of a single website featuring a main page (with a vehicle catalog and a booking form) and a separate analytics page.

Key features of the project to help you get acquainted with it:
On the main page, the user selects a pickup location, rental dates, and vehicle class, and enters their email address and phone number. The form validates the data both on the client side (using HTML5) and on the server side (using PHP). Once submitted, the request is saved to the database, and the user is shown a confirmation message containing a booking number.

The analytics page brings together key metrics: the number of bookings, total revenue, average transaction value, and trend forecasts. Forecasts are calculated using a moving average method based on the last six months. The dashboard also features statistical analysis, including the correlation between price and demand (Pearson coefficient), anomaly detection via the Z-score method, seasonal analysis (identifying peaks and troughs), and a comparison of our pricing against that of competitors (AutoRent, DriveNow, and CarPro).

The data workflow will be as follows:
All bookings are stored in an SQLite database within a table named `bookings`.
The analytics component reads this data and generates charts (using Chart.js).
If no data is available, the dashboard uses demo data.
Reports can be downloaded in CSV format and opened in Excel.

This is an informational service, but every booking updates the metrics on the dashboard in real time.

Development environment: XAMPP (Apache + PHP).
Programming languages: PHP, JavaScript, SQL.
Database: SQLite.
Operating system: Windows.
