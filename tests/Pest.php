<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests boot the Laravel application on a fresh Postgres "testing"
| database (RefreshDatabase). Unit tests stay plain PHP.
|
*/

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
