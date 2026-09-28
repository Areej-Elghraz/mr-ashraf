<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Bug1Test extends TestCase
{
    use RefreshDatabase;

    public function test_bug_1(): void
    {
        $req = request();
        $req->merge(['featured_reference_time' => 12345]);
        $this->assertTrue(request()->has('featured_reference_time'));

        $this->assertEquals(12345, request('featured_reference_time'));
    }
}
