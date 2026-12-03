<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Все Feature-тесты работают с настоящей базой PostgreSQL `testing`
| и откатывают её после каждого теста.
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');
