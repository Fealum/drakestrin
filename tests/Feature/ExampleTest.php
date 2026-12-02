<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_guest_home_page_introduces_drachenstein(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('Sali Vuz,');
        $response->assertSee('Seit 2003 schreiben wir gemeinsam an der Geschichte dieser Welt.');
        $response->assertSee('Das Kaiserreich entdecken');
        $response->assertDontSee('Beiträge in den letzten 24 Stunden');
    }
}
