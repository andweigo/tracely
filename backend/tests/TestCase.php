<?php

namespace Tests;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    /** Signs up the way the apps do: ask for the emailed code, then send it with the form. */
    protected function register(array $data): TestResponse
    {
        $code = $this->postJson('/api/v1/auth/register/code', ['email' => $data['email']])->json('dev_code');

        return $this->postJson('/api/v1/auth/register', $data + ['email_code' => $code]);
    }

    /** Admin portal changes need the admin's password each time, like the confirm box in the browser. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        if ($method !== 'GET' && str_starts_with($uri, '/admin/') && ! in_array($uri, ['/admin/login', '/admin/logout'], true)) {
            $parameters += ['admin_password' => DatabaseSeeder::DEV_DEFAULT_PASSWORD];
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
