<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        if (! $app->environment('testing')) {
            throw new RuntimeException(
                'Testing dihentikan: environment bukan testing.'
            );
        }

        $connection = $app->make('db')->connection();

        $driver = $connection->getDriverName();

        $database = $connection->getDatabaseName();

        if (
            $driver === 'sqlite'
            && $database === ':memory:'
        ) {
            return $app;
        }

        if (
            $driver === 'mysql'
            && $database === 'db_cbt_system_testing'
            && $connection->getConfig('username') === 'cbt_test'
            && in_array(
                $connection->getConfig('host'),
                ['127.0.0.1', 'localhost'],
                true
            )
        ) {
            $actual = $connection->selectOne(
                'SELECT DATABASE() AS database_name'
            );

            if (
                $actual?->database_name
                === 'db_cbt_system_testing'
            ) {
                return $app;
            }
        }

        throw new RuntimeException(
            'Testing dihentikan: koneksi database tidak aman.'
        );
    }
}