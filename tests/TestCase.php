<?php

namespace Tests;

use App\Support\BaseDatosPruebas;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        if (! defined('PETDIATRIA_PHPUNIT')) {
            throw new \RuntimeException('La suite debe arrancar con tests/bootstrap.php.');
        }

        $app = parent::createApplication();
        if (! $app->environment('testing')) {
            throw new \RuntimeException('La suite no inició en el entorno de pruebas.');
        }
        BaseDatosPruebas::verificar($app->make('db')->connection());

        return $app;
    }
}
