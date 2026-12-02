<?php

namespace Tests\Integration;

use Tests\TestCase;

abstract class IntegrationTestCase extends TestCase
{
    public function createApplication()
    {
        $this->traitsUsedByTest = class_uses_recursive(static::class);
        return Safety::boot();
    }
}
