<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Feature-тесты работают с настоящей базой PostgreSQL `testing`
| и откатывают её после каждого теста.
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
| Unit-тестам база не нужна, но нужно приложение: переводы, конфиг.
*/
pest()->extend(TestCase::class)
    ->in('Unit');
