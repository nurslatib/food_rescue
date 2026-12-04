<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
| Тесты блокировок открывают второе соединение к базе. Оно не видит данных
| внутри транзакции RefreshDatabase, поэтому здесь база очищается TRUNCATE.
*/
pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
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
