<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/*
| Feature-тесты работают с настоящей базой PostgreSQL `testing`
| и откатывают её после каждого теста.
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
| Тесты блокировок и гонок открывают второе соединение к базе. Оно не видит
| данных внутри транзакции RefreshDatabase, поэтому здесь база очищается TRUNCATE.
| Группа concurrency: быстрый прогон — `--exclude-group=concurrency`,
| полный прогон перед коммитом — со всеми тестами.
*/
pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->group('concurrency')
    ->in('Concurrency');

/*
| Unit-тестам база не нужна, но нужно приложение: переводы, конфиг.
*/
pest()->extend(TestCase::class)
    ->in('Unit');

/*
| Проверяет, что вызов бросил ошибку валидации именно по этому полю.
| Actions бросают ValidationException, и важно, к какому полю формы она относится.
*/
function expectValidationError(Closure $call, string $field): void
{
    try {
        $call();
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($field);

        return;
    }

    test()->fail("Ожидалась ошибка валидации поля «{$field}».");
}

/*
| Подменяет SQL-представление метрик таблицей с теми же колонками и типами
| и кладёт в неё строки. Так страницы метрик и отчётов проверяются на данных,
| не завися от запросов представлений. В PostgreSQL DDL транзакционный,
| и RefreshDatabase откатывает подмену после теста.
|
| Имя представления подставляется в SQL, поэтому принимаются только известные имена.
*/
function fillView(string $view, array $rows): void
{
    $views = ['metrics_partner_daily', 'metrics_partner_publish_days', 'metrics_buyer_daily_pickups', 'commission_monthly'];

    if (! in_array($view, $views, true)) {
        throw new InvalidArgumentException("Неизвестное представление {$view}.");
    }

    DB::statement("CREATE TABLE {$view}_rows AS SELECT * FROM {$view} WITH NO DATA");
    DB::statement("DROP VIEW {$view}");
    DB::statement("ALTER TABLE {$view}_rows RENAME TO {$view}");

    // Незаданные колонки — нули: так в тесте видно только то, что важно.
    $columns = array_fill_keys(Schema::getColumnListing($view), 0);

    DB::table($view)->insert(array_map(fn (array $row) => [...$columns, ...$row], $rows));
}
