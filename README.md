# Food Rescue KG

Веб-сервис, где пекарни, кофейни и кафе Бишкека продают непроданную к концу дня еду со скидкой от 20%. Покупатель бронирует еду и сам забирает её в указанное окно, оплачивает на месте.

Стек: Laravel 13, Livewire 4 и Flux (starter kit), Tailwind, PostgreSQL 18, Laravel Sail, Pest.

## Запуск

Нужны Docker и Linux, macOS или WSL2. На Windows работайте внутри WSL: Sail из PowerShell не запускается. Проект лучше держать в файловой системе WSL (`~/projects/...`), а не на `/mnt/c` или `/mnt/d`: так он работает заметно быстрее.

```bash
git clone <repo> food-rescue && cd food-rescue
cp .env.example .env

# Ставим PHP-зависимости через одноразовый контейнер: PHP на машине не нужен
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/opt -w /opt \
    laravelsail/php84-composer:latest composer install

./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate:fresh --seed
./vendor/bin/sail npm install
./vendor/bin/sail npm run build      # или `sail npm run dev` во время разработки
```

Удобно завести алиас: `alias sail='./vendor/bin/sail'`.

После запуска доступны:

| Что | Адрес |
|---|---|
| Сайт | http://localhost |
| Mailpit (письма сброса пароля) | http://localhost:8025 |
| PostgreSQL | `localhost:5432`, база `food_rescue`, логин `sail` / `password` |

## Тестовые пользователи

Вход по телефону, у всех пароль `password`. Номер можно вводить в любом формате: `0555 00-00-01`, `555000001` или `+996555000001`.

| Роль | Телефон | Кто |
|---|---|---|
| admin | +996700000001 | Админ |
| partner | +996700000002 | сотрудник «Тёплый тандыр» (у этого заведения есть оферы во всех статусах) |
| partner | +996700000003 | сотрудник «Зерно и пар» |
| buyer | +996555000001 | Айгуль: активные брони, выдача, отзыв |
| buyer | +996555000002 | Бакыт, интерфейс на кыргызском |
| buyer | +996555000003 | Эрмек: заблокирован за 3 no-show |

Сиды создают 10 вымышленных заведений во всех четырёх районах: 8 одобрены, одно ждёт модерации, одно приостановлено. Названия придуманы. Координаты — реальные точки в черте Бишкека, но адреса и районы подобраны приблизительно. Оферы создаются на сегодня, время отсчитывается от момента запуска сида. Чтобы данные снова стали свежими, перезапустите `sail artisan migrate:fresh --seed`.

## Тесты и стиль кода

```bash
sail artisan test     # Pest, на отдельной базе PostgreSQL `testing`
sail pint             # исправить стиль
sail pint --test      # только проверить стиль
```

Тесты работают с настоящим PostgreSQL, а не с SQLite: нужны `lockForUpdate`, `timestamptz` и CHECK-ограничения. Базу `testing` Sail создаёт сам при первом запуске контейнера `pgsql`.

## Где что лежит

| Путь | Что там |
|---|---|
| `config/foodrescue.php` | все числа бизнес-правил: скидка, лимиты, no-show, комиссия |
| `app/Enums` | роли и статусы |
| `app/Actions` | бизнес-операции, одна операция — один класс с методом `handle()` |
| `app/Support` | `Money` (тыйыны → «150,50 сом») и `Phone` (номер → `+996XXXXXXXXX`) |
| `app/Http/Middleware` | `role:...` (доступ по роли) и `SetLocale` (язык) |
| `routes/web.php`, `partner.php`, `admin.php`, `settings.php` | маршруты по разделам |
| `lang/ru`, `lang/ky.json` | переводы. Ключ — русская фраза, `ky.json` — черновик перевода |

Деньги хранятся в тыйынах (целые числа), всё время — в `Asia/Bishkek` и в колонках `timestamptz`.
