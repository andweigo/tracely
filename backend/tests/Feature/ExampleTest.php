<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * The bare address opens the portal, not a framework page.
     */
    public function test_the_home_address_opens_the_portal(): void
    {
        $this->get('/')->assertRedirect('/admin');
    }
}
