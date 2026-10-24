<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // テストでは CSS・JS のビルド結果(Vite)に依存しない。
        // npm run dev の起動状態や npm run build の有無で、テストの結果が変わらないようにする
        $this->withoutVite();
    }
}
