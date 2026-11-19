<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_la_racine_redirige_vers_le_tableau_de_bord(): void
    {
        $this->get('/')->assertRedirect('/tableau-de-bord');
    }
}
