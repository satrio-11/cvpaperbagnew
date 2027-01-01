<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;

abstract class TestCase extends BaseTestCase
{
    /** Senin pukul 09.00: hasil tes tidak bergantung pada hari libur saat tes dijalankan. */
    protected const TEST_NOW = '2027-01-04 09:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse(static::TEST_NOW));
    }
}
