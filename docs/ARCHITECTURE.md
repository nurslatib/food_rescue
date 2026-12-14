# Архитектура Food Rescue KG — подготовка к защите

Документ рассчитан примерно на час чтения. Читайте по порядку: сначала — как проходит один запрос, потом — где что лежит, дальше — база данных, решения и вопросы.

Пути к файлам указаны от корня репозитория: их удобно открывать в VS Code через Ctrl+P.

---

## 0. Словарик

| Термин | Что это простыми словами |
|---|---|
| **Laravel** | PHP-фреймворк: готовый каркас для сайта (маршруты, база, сессии, вход, письма). Мы пишем только свою логику. |
| **Маршрут (route)** | Строка «адрес → кто его обрабатывает». Например, `/offers/5` → компонент `OfferShow`. Лежат в `routes/*.php`. |
| **Middleware** | Проверка, через которую проходит запрос до обработчика. Например, `auth` (вошёл ли пользователь) или `role:admin`. |
| **Livewire** | Библиотека для интерактивных страниц без отдельного JavaScript-приложения. Страница — PHP-класс (компонент) плюс Blade-шаблон. Нажатие кнопки отправляет запрос на сервер, там вызывается метод класса, сервер присылает обновлённый HTML. |
| **Blade** | Шаблоны HTML с вставками `{{ $переменная }}` и `@if`/`@foreach`. Лежат в `resources/views`. |
| **Flux** | Набор готовых UI-компонентов для Livewire (`<flux:button>`, `<flux:select>`). |
| **Action** | Наш класс «одна бизнес-операция»: `ReserveOffer`, `ConfirmPickup`… Единственный публичный метод — `handle()`. Это соглашение проекта, а не часть Laravel. |
| **Модель (Eloquent)** | PHP-класс, связанный с таблицей: `Offer` ↔ `offers`. Через неё читают и пишут строки, не набирая SQL руками. |
| **Миграция** | PHP-файл, который меняет схему базы (создаёт таблицу, добавляет колонку). Выполняются по порядку имён, каждая один раз. |
| **Policy** | Класс с правилами доступа: «может ли этот пользователь сделать это с этим объектом». |
| **Enum** | Тип с фиксированным набором значений: статусы, роли. |
| **Транзакция** | Группа запросов к базе, которая выполняется целиком или не выполняется вообще. |
| **Блокировка строки** | `SELECT … FOR UPDATE`: строку можно менять только одной транзакции за раз, остальные ждут. |
| **CHECK** | Правило прямо в таблице PostgreSQL. База откажется сохранить строку, которая его нарушает. |
| **Представление (VIEW)** | Сохранённый SQL-запрос, который читается как таблица. |
| **Сиды, фабрики** | Сиды (`database/seeders`) наполняют базу демо-данными. Фабрики (`database/factories`) создают тестовые объекты одной строкой. |
| **Pest** | Фреймворк для тестов: `test('описание', function () { … })`. |
| **Sail** | Готовая Docker-обвязка Laravel: PHP, PostgreSQL и Mailpit в контейнерах. |

---

## 1. Путь одного запроса: покупатель бронирует бокс

Возьмём «Сюрприз-бокс с выпечкой» и нажатие кнопки «Забронировать».

### Шаг 1. Страница открывается (обычный GET-запрос)

1. Браузер запрашивает `GET /offers/7`.
2. **Маршрут** — [routes/web.php](../routes/web.php):
   ```php
   Route::livewire('offers/{offer}', OfferShow::class)->name('offers.show');
   ```
   `{offer}` — параметр. Laravel сам находит в таблице `offers` строку с `id = 7` и передаёт модель `Offer`. Это называется **route model binding**. Если строки нет — ответ 404.
3. Middleware группы `web` подключает сессию (по cookie понятно, кто вы) и CSRF-защиту. `auth` на этом маршруте нет: ленту и карточку видят и гости.
4. **Livewire-компонент** — [app/Livewire/OfferShow.php](../app/Livewire/OfferShow.php). Метод `mount(Offer $offer)` сохраняет офер в свойство и проверяет право смотреть его: `$this->authorize('view', $this->offer)`. Проверку выполняет `OfferPolicy::view`: офер приостановленного или неодобренного заведения отдаёт 404, как будто его нет.
5. **Шаблон** — [resources/views/livewire/offer-show.blade.php](../resources/views/livewire/offer-show.blade.php). Рисует цены (через `Money::format`), окно выдачи и форму:
   ```blade
   <form wire:submit="reserve"> … <flux:select wire:model="quantity"> … </form>
   ```
   `wire:submit="reserve"` значит: при отправке формы вызвать на сервере метод `reserve()` компонента. `wire:model="quantity"` связывает выпадающий список со свойством `$quantity`.

### Шаг 2. Нажатие «Забронировать» (запрос Livewire)

6. JavaScript Livewire отправляет `POST /livewire/update`. В запросе — «снимок» компонента (состояние свойств и подпись, чтобы его нельзя было подделать) и имя вызываемого метода `reserve`.
   Важно: это **общий адрес** для всех компонентов. Поэтому ограничение частоты (rate limiting) нельзя повесить middleware на маршрут страницы — его считаем в самом компоненте (шаг 8).
7. Livewire восстанавливает компонент. Модель `Offer` хранилась в снимке только как id, поэтому она **заново читается из базы**. Потом вызывается `OfferShow::reserve()`:
   ```php
   $this->authorize('reserve', $this->offer);       // Policy: кто может бронировать
   $this->rateLimit('reserve', 'reservation');      // не чаще N раз в минуту
   $reserveOffer->handle(Auth::user(), $this->offer, $this->quantity);
   $this->redirectRoute('reservations.index', navigate: true);
   ```
   Объект `ReserveOffer $reserveOffer` в параметре создаёт сам Laravel. Это **внедрение зависимостей**: метод просит объект нужного класса, фреймворк его передаёт.
8. **Policy** — [app/Policies/OfferPolicy.php](../app/Policies/OfferPolicy.php), метод `reserve()`: покупатель может бронировать, сотрудник заведения тоже, но не оферы своего заведения, админ не может. При отказе — ответ 403.
   **Rate limiting** — трейт [app/Livewire/Concerns/RateLimitsActions.php](../app/Livewire/Concerns/RateLimitsActions.php): считает попытки в `RateLimiter` по ключу `reserve:<id пользователя>`. Лимит берётся из `config/foodrescue.php`.

### Шаг 3. Бизнес-операция

9. **Action** — [app/Actions/Reservations/ReserveOffer.php](../app/Actions/Reservations/ReserveOffer.php):
   1. Проверяет количество: от 1 до 2 (`config('foodrescue.reservation.max_quantity_per_reservation')`).
   2. Открывает транзакцию `DB::transaction(function () { … }, attempts: 3)`.
   3. **Блокирует строку покупателя** (`User::lockForUpdate()`). Так две параллельные брони одного человека на разные оферы не обойдут вместе лимит в 3 активные брони.
   4. Проверяет покупателя: не заблокирован ли (`blocked_until`), нет ли уже брони этого офера, меньше ли 3 активных броней. Активные считает скоуп `Reservation::active()`.
   5. **Блокирует строку офера** (`Offer::lockForUpdate()`) и проверяет: офер активен, окно не закончилось, остатка хватает.
   6. Создаёт `Reservation`: цена за штуку копируется из офера, итог считается в тыйынах, генерируется 6-значный код, уникальный в пределах офера.
   7. Уменьшает `quantity_available`. Если остаток стал 0 — статус офера `sold_out`.
   8. Транзакция фиксируется (COMMIT), блокировки снимаются.

   Если какое-то правило нарушено, Action бросает `ValidationException`. Транзакция откатывается, а Livewire показывает текст ошибки под формой (`@error('reservation')` в шаблоне).

### Шаг 4. Модель и база

10. **Модели** — [app/Models/Reservation.php](../app/Models/Reservation.php) и [app/Models/Offer.php](../app/Models/Offer.php). В `casts()` указано, что `status` — это enum `ReservationStatus`, а даты — объекты `CarbonImmutable`. `$reservation->save()` превращается в `INSERT INTO reservations …` с параметрами (не конкатенацией строк).
11. **PostgreSQL** проверяет CHECK-ограничения (`quantity > 0`, `quantity_available BETWEEN 0 AND quantity_total`), внешние ключи и уникальность пары `(offer_id, pickup_code)`. Если код по ошибке нарушит правило, база откажет, и транзакция откатится.

### Шаг 5. Ответ

12. Livewire отвечает командой «перейти на `/reservations`». `navigate: true` значит, что страница сменится без полной перезагрузки.
13. Открывается [app/Livewire/Buyer/MyReservations.php](../app/Livewire/Buyer/MyReservations.php) — «Мои брони» с крупным кодом выдачи. Маршрут защищён `auth` и `role:buyer,partner` (middleware [app/Http/Middleware/EnsureUserHasRole.php](../app/Http/Middleware/EnsureUserHasRole.php)).

Кратко:

```
GET /offers/7 → routes/web.php → OfferShow::mount → OfferPolicy::view → offer-show.blade.php
кнопка → POST /livewire/update → OfferShow::reserve
       → OfferPolicy::reserve → RateLimitsActions → ReserveOffer::handle
       → транзакция: lock users → lock offers → INSERT reservations → UPDATE offers
       → redirect → MyReservations
```

Выдача по коду устроена так же: `Partner/Pickup` → `ReservationPolicy` → [ConfirmPickup](../app/Actions/Reservations/ConfirmPickup.php) (блокировка брони, сравнение кода через `hash_equals`, расчёт комиссии).

---

## 2. Карта папок

| Папка / файл | Что там и зачем |
|---|---|
| `CLAUDE.md` | Техническое задание: правила, модель данных, этапы. Главный документ проекта. |
| `config/foodrescue.php` | **Все числа бизнес-правил**: скидка 20 %, лимиты броней, 120 минут на неявку, окно спора 48 ч, комиссия 12 %, лимиты частоты. В коде числа не «зашиты». |
| `app/Actions/` | Бизнес-операции, по папкам: `Offers` (опубликовать, остановить продажу, истечь), `Reservations` (бронь, отмена, выдача, неявки, спор), `Partners` (заявка, модерация), `Products` (каталог: сохранить, архив, обработка фото), `Reviews`, `Users` (блокировка, сброс пароля), `Fortify` (регистрация из стартового набора). |
| `app/Livewire/` | Экраны. `Feed`, `OfferShow` — публичные; `Buyer/` — «Мои брони»; `Partner/` — кабинет заведения (в том числе `Products` и `ProductForm` — «Мои товары»); `Admin/` — админка; `Settings/` — профиль. `Concerns/RateLimitsActions.php` — общий трейт. |
| `resources/views/livewire/` | Blade-шаблоны этих экранов, по тем же именам. |
| `resources/views/components/` | Общие куски шаблонов: `buyer/offer-card` (карточка в ленте), `buyer/nav` (шапка и нижняя навигация покупателя), `buyer/video-background` (видео-фон покупателя) и другие куски экранов покупателя в `buyer/`. |
| `app/Models/` | Модели `User`, `Partner`, `Product`, `Offer`, `Reservation`, `Review`: связи, приведение типов, скоупы (`Offer::visibleToBuyers`, `Reservation::active`). |
| `app/Enums/` | Статусы и роли: `OfferStatus`, `ReservationStatus`, `PartnerStatus`, `UserRole`, `CancelReasonCode`, `DisputeOutcome`… У каждого — `label()` с переводом. |
| `app/Policies/` | Права доступа: `OfferPolicy`, `ReservationPolicy`, `PartnerPolicy`, `ProductPolicy`, `UserPolicy`. |
| `app/Http/Middleware/` | `EnsureUserHasRole` (`role:admin`) и `SetLocale` (язык ru/ky). |
| `app/Http/Controllers/` | Почти пусто: всё делают Livewire-компоненты. Есть смена языка и выгрузка CSV (`Admin/CommissionCsvController`). |
| `app/Support/` | Помощники: `Money` (тыйыны ↔ «150,50 сом»), `Phone` (→ `+996XXXXXXXXX`), `Distance` (гаверсинус), `Percent`, `ReportMonth`. |
| `routes/` | `web.php` (публичное и покупатель), `partner.php`, `admin.php`, `settings.php`, `console.php` (планировщик). |
| `database/migrations/` | Схема базы по шагам, 21 файл. Последние две — каталог товаров и поля фото у оферов. |
| `database/factories/`, `database/seeders/` | Фабрики для тестов, демо-данные для показа. `CatalogSeeder` — товары «Тёплого тандыра», `DemoOffersSeeder` — 5 демо-оферов с окном «30 минут назад (не раньше полуночи) – 23:59 сегодня» (можно запускать отдельно; логика — в `App\Actions\Demo\RefreshDemoOffers`, её же вызывает команда `demo:refresh`). |
| `public/videos/` | Видео-фон покупателя: вертикальный и горизонтальный ролик и постеры к ним. |
| `public/images/defaults/` | 6 SVG-картинок по типу заведения — когда у офера нет фото. |
| `storage/app/public/products/` | Загруженные фото товаров (WebP). Доступны через ссылку `public/storage` (`storage:link`). |
| `lang/ru/`, `lang/ky.json` | Переводы. Ключ — русская фраза, `ky.json` — кыргызский. |
| `tests/Feature/` | Тесты по разделам: `Buyer`, `Partner`, `Admin`, `Catalog`, `Database`, `Metrics`, `Scheduler`… |
| `tests/Concurrency/` | Тесты гонок: два настоящих соединения к базе одновременно. |
| `tests/Unit/` | Тесты помощников `Money`, `Phone`, `Distance`, `Percent`. |
| `compose.yaml`, `.env.example` | Контейнеры Sail и шаблон настроек. |

---

## 3. Таблицы и связи

```mermaid
erDiagram
    partners ||--o{ users : "сотрудники (users.partner_id)"
    partners ||--o{ offers : "публикует"
    partners ||--o{ products : "каталог"
    products |o--o{ offers : "снимок товара (product_id)"
    offers ||--o{ reservations : "бронируют"
    users ||--o{ reservations : "бронирует"
    reservations ||--o| reviews : "не больше одного отзыва"
    users ||--o{ reviews : "пишет"
    partners ||--o{ reviews : "получает"
    users |o--o{ reservations : "админ разобрал спор (dispute_resolved_by)"
    users |o--o{ users : "админ заблокировал (blocked_by)"

    partners {
        bigint id PK
        string name
        string type "bakery, coffee, ..."
        string district
        decimal lat
        decimal lng
        string status "pending, active, rejected, suspended"
        timestamptz approved_at
        timestamptz rejected_at
        timestamptz suspended_at
        int commission_rate_bp "1200 = 12%"
        decimal rating_avg
        int rating_count
    }
    users {
        bigint id PK
        string phone UK "+996XXXXXXXXX"
        string email "нужен сотруднику заведения"
        string role "buyer, partner, admin"
        bigint partner_id FK "только у partner"
        string locale "ru, ky"
        timestamptz blocked_until
        timestamptz blocked_at
        bigint blocked_by FK
    }
    products {
        bigint id PK
        bigint partner_id FK
        string name
        text description
        string image_path "WebP 1200 px"
        string thumb_path "WebP 400 px"
        int default_original_price "тыйын"
        timestamptz archived_at
    }
    offers {
        bigint id PK
        bigint partner_id FK
        bigint product_id FK "только item"
        string kind "surprise_box, item"
        string title "снимок из товара"
        string image_path "снимок из товара"
        string thumb_path "снимок из товара"
        int original_price "тыйын"
        int price "тыйын"
        smallint quantity_total
        smallint quantity_available
        timestamptz pickup_start
        timestamptz pickup_end
        date best_before "только item"
        string status "active, sold_out, expired, cancelled"
        timestamptz cancelled_at
    }
    reservations {
        bigint id PK
        bigint offer_id FK
        bigint user_id FK
        smallint quantity
        int unit_price
        int total_price
        int commission_amount "при выдаче"
        string pickup_code "6 цифр"
        string status "reserved, picked_up, cancelled, no_show, disputed"
        timestamptz reserved_at
        timestamptz picked_up_at
        timestamptz cancelled_at
        string cancelled_by "buyer, partner, admin"
        string cancel_reason_code
        timestamptz no_show_at
        timestamptz disputed_at
        timestamptz dispute_resolved_at
        bigint dispute_resolved_by FK
    }
    reviews {
        bigint id PK
        bigint reservation_id FK, UK
        bigint user_id FK
        bigint partner_id FK
        smallint rating "1-5"
        text comment
    }
```

Как читать связи:
- У **заведения** много сотрудников и много оферов. Сотрудник — обычный пользователь с ролью `partner` и заполненным `partner_id`.
- **Товар** — запись каталога заведения («Мои товары»). Не удаляется, а уходит в архив: на него ссылаются оферы.
- **Офер** — одно предложение на один вечер. У него много броней. Офер-товар (`item`) ссылается на товар и хранит **копию** его названия, описания и фото; у сюрприз-бокса товара нет (CHECK).
- **Бронь** связывает покупателя и офер. Это центральная таблица: в ней цена, код, статус и все времена событий.
- **Отзыв** — не больше одного на бронь (`reservation_id` уникален). `partner_id` хранится в нём повторно, чтобы считать рейтинг без лишнего JOIN.
- Внешние ключи стоят с `restrictOnDelete`: нельзя удалить офер, у которого есть брони. История не теряется.

Служебные таблицы Laravel: `sessions` (сессии входа), `cache` (в том числе счётчики rate limiting), `jobs` (очередь), `password_reset_tokens`.

**Представления для аналитики** (читают таблицы, ничего не хранят):

| Представление | Одна строка = | Что внутри |
|---|---|---|
| `metrics_partner_daily` | заведение × день офера | опубликовано, забронировано, выдано, неявки, споры, отмены заведением, GMV, комиссия |
| `metrics_partner_publish_days` | заведение × день публикации | сколько оферов опубликовано — для «активных заведений» |
| `metrics_buyer_daily_pickups` | покупатель × день выдачи | сколько выдач — для «повторных покупателей» |
| `commission_monthly` | заведение × учётный месяц | выдачи, сумма, комиссия, отдельно по спорам |

---

## 4. Ключевые решения и почему так

### Деньги в тыйынах

Все суммы хранятся целыми числами в тыйынах (150,50 сом = 15050). Дробные числа (`float`) хранят значения приближённо: `0.1 + 0.2` в PHP даёт `0.30000000000000004`, и в деньгах такие ошибки накапливаются. Целые числа складываются точно. В сомы переводит только одно место — `Money::format()`. Комиссию считаем целочисленно: `intdiv(total × ставка + 5000, 10000)` — это округление до ближайшего тыйына без float.

### Транзакции и блокировки

Бронирование — классическая гонка. Двое одновременно видят остаток 1, оба уменьшают его, и остаток становится −1. Поэтому Action берёт строку офера с `lockForUpdate()` (`SELECT … FOR UPDATE`): вторая транзакция ждёт, пока первая не закончится, и видит уже 0. Блокировки всегда берутся в одном порядке: **user → offer → reservation → partner**. Иначе две транзакции могут ждать друг друга вечно (deadlock). Если PostgreSQL всё же оборвёт одну из них, `attempts: 3` выполнит её заново. Внешних действий внутри транзакций в MVP пока нет. Правило на будущее (Telegram-уведомления): всё внешнее — только через `DB::afterCommit`, после фиксации транзакции, иначе при повторе уведомление уйдёт дважды, а при откате — уйдёт о брони, которой нет.

### CHECK-ограничения

Правила проверяются дважды: в коде (Action) и в самой базе (CHECK). Код даёт понятное сообщение пользователю. База — последний рубеж: даже ошибка в коде, ручной SQL или будущий второй сервис не запишут `price >= original_price`, отрицательный остаток или отмену заведением без причины. Примеры: `offers_price_check`, `offers_quantity_available_check`, `reservations_partner_cancel_reason_check`, `reservations_dispute_resolved_check`. Нарушения ловят тесты в `tests/Feature/Database/ConstraintsTest.php`.

### «Время важнее статуса»

Статус говорит, что с бронью **сейчас**, а временные метки — **когда** что случилось: `reserved_at`, `picked_up_at`, `cancelled_at`, `no_show_at`, `disputed_at`, `dispute_resolved_at`. Их не перезаписываем, на них построена вся аналитика. Второй смысл: активность брони определяется временем, а не только статусом. Бронь `reserved` после `pickup_end + 120 мин` уже не активна, даже если планировщик ещё не успел поставить `no_show`. Это одно определение в двух видах — скоуп `Reservation::active()` для SQL и метод `isActive()` для одной модели, — и их согласованность проверяет тест.

### Комиссия и споры

Комиссия считается **в момент выдачи** по ставке заведения и записывается в бронь (`commission_amount`). Если ставка позже изменится, старые выдачи не пересчитаются. Оплата на месте, поэтому «неявка» может означать, что сотрудник просто забыл ввести код. Покупатель 48 часов может открыть спор, решает админ (`ResolveDispute`). В колонках событий — время события: при исходе «выдано» `picked_up_at` = конец окна выдачи. Время решения админа — только в `dispute_resolved_at`. В финансовом отчёте выдача по спору попадает в **месяц разбора** (`COALESCE(dispute_resolved_at, picked_up_at)`): закрытый месяц задним числом не меняется.

### SQL-представления

Метрики считаются в PostgreSQL представлениями, а не в PHP. Агрегаты по тысячам строк база посчитает быстрее, а те же представления сможет читать внешний инструмент, например Power BI. Дни считаются как `(ts AT TIME ZONE 'Asia/Bishkek')::date`: результат не зависит от часового пояса подключения. Оферы и брони агрегируются по отдельности и только потом соединяются: JOIN «офер × брони» размножил бы строки офера, и сумма опубликованных штук удвоилась бы. Каждое число проверено тестом-спецификацией `tests/Feature/Metrics/MetricsViewsSpecTest.php` с ловушками: полночь, граница месяца, пояс сессии UTC.

### Снимок товара в офере

Офер-товар создаётся из каталога, но название, описание и фото **копируются** в офер в момент публикации. Если бы офер только ссылался на товар, то после правки товара у вчерашних броней и в отчётах изменилось бы название, а покупатель увидел бы не то, что бронировал. Поэтому товар не удаляется (только `archived_at`), и при замене фото старый файл остаётся: на него может ссылаться снимок. Правило «офер-товар — только из своего неархивного товара» проверяет `PublishOffer`, а «у бокса нет товара» — ещё и CHECK. «Повторить вчерашний» берёт данные из **текущего** товара: обычную цену — из товара, если задана, цену со скидкой — из вчерашнего офера; если скидка стала меньше 20 %, `PublishOffer` вернёт обычную ошибку.

### Фото товаров

Фото с телефона нельзя показывать как есть: оно весит мегабайты, может лежать «на боку» (поворот записан в EXIF) и содержит GPS — где снимали. `ProcessProductPhoto` (пакет Intervention Image 4, драйвер GD) поворачивает картинку по EXIF, уменьшает до 1200 px и 400 px (миниатюра для ленты) и сохраняет в WebP — метаданные в файл не попадают. Перед разбором проверяем разрешение (не больше 50 Мп), чтобы огромный файл не съел память. Имена файлов случайные: по ним нельзя угадать чужие. Все числа — в `config/foodrescue.php`, раздел `media`. Тесты собирают настоящий JPEG с EXIF-поворотом и GPS и проверяют результат.

### Картинки по умолчанию

Если фото нет (и всегда у сюрприз-бокса), показывается SVG по типу заведения из `public/images/defaults`. Цвет и путь к картинке заданы в одном месте — `PartnerType::color()` и `defaultImageUrl()`. В ленте — миниатюра с `loading="lazy"` (грузится, только когда видна), у каждой картинки есть `alt`.

### Видео-фон покупателя

Компонент `<x-buyer.video-background>` стоит только в layout'е покупателя (`layouts::buyer`); в кабинете, админке и заявке заведения его нет. В разметке один `<video>` без `src`, а пути к обоим файлам лежат в данных Alpine. Скрипт `resources/js/video-background.js` смотрит `matchMedia('(orientation: portrait)')` и ставит `src` вертикального или горизонтального ролика — поэтому браузер скачивает ровно один файл. Выбор по ориентации, а не по ширине или User-Agent: повёрнутый телефон получает горизонтальный ролик. При повороте экрана срабатывает событие `change`, и файл меняется. Если в системе включено «уменьшить движение» или экономия трафика, `src` не ставится вовсе — остаётся постер. Фон обёрнут в `@persist`: при переходах `wire:navigate` видео не начинается заново. Слои без отрицательного `z-index`: видео `z-0`, контент `z-10`, шапка `z-20`; поверх видео — затемняющий градиент, контент — на плотной панели.

### Тонкие компоненты, логика в Actions

Компонент Livewire только принимает ввод, проверяет права и вызывает Action. Правила живут в Action, поэтому действуют при любом вызове: из формы, из сида, из теста, из планировщика. Пример: сиды разбирают споры тем же `ResolveDispute`, что и админка.

### Планировщик без автоблокировки

Каждые 5 минут две команды (`routes/console.php`): истёкшие оферы → `expired`, просроченные брони → `no_show`. Каждая — один `UPDATE … WHERE status = 'reserved'`, поэтому гонка с одновременной выдачей невозможна. Покупателей автоматически не блокируем: неявка может быть ошибкой сотрудника, а не покупателя. Блокирует админ вручную.

---

## 5. Возможности PHP в проекте

| Возможность | Что это | Где посмотреть |
|---|---|---|
| **Enum с значениями** (PHP 8.1) | `enum OfferStatus: string { case Active = 'active'; … }` — набор допустимых значений вместо «магических строк». Модель сама превращает строку из базы в enum (`casts`). | [app/Enums/OfferStatus.php](../app/Enums/OfferStatus.php), [app/Enums/CancelReasonCode.php](../app/Enums/CancelReasonCode.php) |
| **Методы у enum** | `label()` (подпись с переводом), `color()`, статические `forPartner()`. | там же |
| **match** (PHP 8.0) | Как `switch`, но возвращает значение, сравнивает строго и падает, если вариант не учтён. | `CancelReasonCode::label()`, `ResolveDispute`, `OfferSeeder::reserve()` |
| **Атрибуты** `#[...]` (PHP 8.0) | Метаданные прямо над классом, свойством или методом. Laravel и Livewire их читают. | `#[Scope]` — скоуп модели ([Offer.php](../app/Models/Offer.php)); `#[Fillable]`, `#[Hidden]` — какие поля можно заполнять и какие скрывать ([User.php](../app/Models/User.php)); `#[Computed]` — вычисляемое свойство с кэшем на запрос; `#[Url]` — свойство в адресной строке (фильтры ленты, [Feed.php](../app/Livewire/Feed.php)); `#[Locked]` — клиент не может подменить значение ([Partner/Today.php](../app/Livewire/Partner/Today.php)); `#[Layout]`, `#[Title]` |
| **Трейты** | Кусок кода, который «вклеивается» в несколько классов. | [RateLimitsActions](../app/Livewire/Concerns/RateLimitsActions.php) в компонентах; [HasOptions](../app/Enums/Concerns/HasOptions.php) в enum'ах; `HasFactory` в моделях |
| **Типы параметров и результатов** | `public function handle(User $user, Offer $offer, int $quantity): Reservation`, nullable `?int`, `void`. | все Actions |
| **Строгие типы** | `declare(strict_types=1)` в проекте **не используется**: так устроен шаблон Laravel. Без него PHP может сам привести `"5"` к `5` при вызове. Ошибки типов ловим статическим анализатором PHPStan (Larastan) и аннотациями `@property`, `@return array<string, int>`. | [Reservation.php](../app/Models/Reservation.php) (блок `@property`), `phpstan.neon` |
| **Именованные аргументы** (PHP 8.0) | Аргумент по имени, а не по позиции: понятнее при чтении. | `DB::transaction(…, attempts: 3)`, `redirectRoute(…, navigate: true)`, `Flux::toast(variant: 'success', …)` |
| **Стрелочные функции** `fn` | Короткая анонимная функция, видит внешние переменные без `use`. | скоупы в [Offer.php](../app/Models/Offer.php), [HasOptions](../app/Enums/Concerns/HasOptions.php) |
| **Nullsafe** `?->` (PHP 8.0) | `$user?->role`: если `$user` — null, результат null, без ошибки. | [EnsureUserHasRole.php](../app/Http/Middleware/EnsureUserHasRole.php), `User::blockedNotice()` |
| **First-class callable** `f(...)` (PHP 8.1) | Ссылка на функцию как на значение: `array_map(intval(...), $row)`. | [Admin/Metrics.php](../app/Livewire/Admin/Metrics.php) |
| **Распаковка массива** `...$a` | `[...$defaults, ...$attributes]` — склеить массивы. | [OfferSeeder.php](../database/seeders/OfferSeeder.php), метод `offer()` |
| **Heredoc** `<<<'SQL'` | Многострочная строка без подстановок — удобно для SQL. | [fill_metrics_views](../database/migrations/2026_12_10_000001_fill_metrics_views.php) |
| **Анонимный класс** | `return new class extends Migration { … }` — класс без имени, так Laravel оформляет миграции. | любая миграция |
| **Неизменяемые даты** | `CarbonImmutable`: `$start->addHour()` возвращает новый объект и не меняет `$start`. Включено в [AppServiceProvider.php](../app/Providers/AppServiceProvider.php). | там же |
| **Целочисленная арифметика** | `intdiv()`, `%` вместо деления с float. | [Money.php](../app/Support/Money.php), `ConfirmPickup::commission()` |

---

## 6. 15 вероятных вопросов и короткие ответы

1. **Почему не SPA (React/Vue) и не отдельный API?**
   Для MVP достаточно серверного рендера с Livewire: один язык (PHP), один проект, меньше кода. Мобильное приложение не нужно — сайт адаптивный.

2. **Как вы не даёте двум людям забронировать последний бокс?**
   Транзакция и `lockForUpdate` на строке офера: вторая бронь ждёт, пока первая не закончится, и видит актуальный остаток. Плюс CHECK `quantity_available >= 0` в базе. Это проверяет тест с двумя соединениями (`tests/Concurrency/ReservationLockTest.php`).

3. **Что такое deadlock и как вы его избегаете?**
   Две транзакции держат по блокировке и ждут друг друга. Избегаем единым порядком блокировок (user → offer → reservation → partner). Если PostgreSQL всё же оборвёт транзакцию, `attempts: 3` повторит её (`tests/Concurrency/TransactionRetryTest.php`).

4. **Почему деньги в целых числах?**
   float неточен (`0.1 + 0.2 ≠ 0.3`), в деньгах ошибки недопустимы. Тыйыны — целые, считаются точно, форматируются в одном месте (`Money::format`).

5. **Зачем CHECK в базе, если всё проверяет код?**
   Код можно обойти: ошибка, ручной SQL, другой сервис. База — последний рубеж, она не даст сохранить неверные данные.

6. **Где проверяются права? Что, если подделать запрос?**
   В Policies, на сервере, перед каждым действием (`$this->authorize(...)`). Скрытая кнопка — только удобство: запрос в обход интерфейса всё равно получит 403. Плюс `#[Locked]` на свойствах, которые клиент не должен менять.

7. **Как защищён ввод кода выдачи от перебора?**
   Rate limiting: N попыток в минуту на пользователя (`RateLimiter`). Сравнение через `hash_equals`, время ответа не зависит от совпадения. Выдать можно только бронь своего заведения.

8. **Почему rate limiting в компоненте, а не middleware?**
   Действия Livewire приходят на общий адрес `/livewire/update`, мимо middleware маршрута страницы. Поэтому лимит считает трейт `RateLimitsActions` прямо в компоненте.

9. **Как защищены от SQL-инъекций?**
   Eloquent и Query Builder передают значения параметрами (prepared statements). Единственный «сырой» SQL — расстояние (`selectRaw` с плейсхолдерами `?`) и представления без пользовательских данных.

10. **Что если покупатель не пришёл?**
    Через 120 минут после конца окна планировщик ставит `no_show` одним UPDATE. Автоматической блокировки нет: при оплате на месте неявка может быть ошибкой сотрудника. Админ видит покупателей с 3+ неявками за 30 дней и блокирует вручную.

11. **Как считается комиссия и что со спорами?**
    При выдаче: `round(сумма × ставка / 10000)`, ставка в базисных пунктах (1200 = 12 %). Сумма записывается в бронь. Выдача, подтверждённая по спору, попадает в отчёт месяца разбора, чтобы закрытые месяцы не менялись.

12. **Почему метрики в SQL-представлениях?**
    Агрегаты считает база — быстро и одним запросом. Их может читать Power BI. Дни считаются по Бишкеку через `AT TIME ZONE`, поэтому результат не зависит от пояса подключения. Числа проверены тестом-спецификацией.

13. **Как вы тестируете?**
    Pest, больше 460 тестов на настоящем PostgreSQL, а не SQLite: нужны блокировки, `timestamptz` и CHECK. Отдельная группа `concurrency` с двумя соединениями. Плюс Pint (стиль кода) и PHPStan (статический анализ).

14. **Как работают часовые пояса?**
    Приложение в `Asia/Bishkek`, колонки — `timestamptz` (момент времени с поясом). Даты в отчётах — через `AT TIME ZONE 'Asia/Bishkek'`. Ловушку «00:40 1 декабря по Бишкеку = 30 ноября по UTC» проверяет тест.

15. **Что дальше и как масштабировать?**
    Онлайн-оплата (ELQR), Telegram-уведомления заведениям, PWA. Для роста хватит индексов (`offers(status, pickup_end)` и др.) и одного PostgreSQL. Redis и микросервисы сознательно не добавляли: для MVP это лишняя сложность.

Ещё вопросы, к которым стоит быть готовым: «зачем копировать данные товара в офер» (чтобы правка каталога не меняла прошлые брони и отчёты); «что делаете с GPS в фото» (не сохраняем: перекодируем в WebP без метаданных); «зачем Actions, а не логика в моделях» (одна операция — один файл, легко найти и протестировать); «почему отмена заведением не возвращает количество» (причина обычно «закончилось», бокс не должен снова появиться в ленте); «как работает лента по расстоянию» (формула гаверсинуса в `selectRaw`, координаты из браузера или центр Бишкека).

---

## 7. Пять файлов, которые стоит прочитать первыми

1. **[CLAUDE.md](../CLAUDE.md)** — что строим, правила, модель данных. Всё остальное — реализация этого текста.
2. **[app/Livewire/OfferShow.php](../app/Livewire/OfferShow.php)** вместе с [resources/views/livewire/offer-show.blade.php](../resources/views/livewire/offer-show.blade.php) — как устроен экран Livewire и как он вызывает Action.
3. **[app/Actions/Reservations/ReserveOffer.php](../app/Actions/Reservations/ReserveOffer.php)** — главная бизнес-операция: транзакция, блокировки, правила, `ValidationException`.
4. **[app/Models/Reservation.php](../app/Models/Reservation.php)** — модель: `casts`, связи, скоуп `active()` и метод `isActive()`.
5. **[database/migrations/2026_12_10_000001_fill_metrics_views.php](../database/migrations/2026_12_10_000001_fill_metrics_views.php)** — SQL метрик с комментариями к каждой колонке; рядом держите [MetricsViewsSpecTest.php](../tests/Feature/Metrics/MetricsViewsSpecTest.php).

Если останется время — [config/foodrescue.php](../config/foodrescue.php) (все числа правил) и [app/Actions/Reservations/ConfirmPickup.php](../app/Actions/Reservations/ConfirmPickup.php) (выдача и комиссия).
