<?php

namespace Tests\Unit;

use App\Support\Catalog\Html\CatalogFormatter;
use PHPUnit\Framework\TestCase;

class CatalogFormatterTest extends TestCase
{
    public function test_prices_use_thousands_separators_and_keep_real_fractions(): void
    {
        $this->assertSame('25,000', CatalogFormatter::price('25000.00'));
        $this->assertSame('2,500.50', CatalogFormatter::price('2500.50'));
        $this->assertSame('2,500.05', CatalogFormatter::price('2500.05'));
        $this->assertSame('99,999,999.99', CatalogFormatter::price('99999999.99'));
        $this->assertSame('999', CatalogFormatter::price('999.00'));
        $this->assertSame('1,000', CatalogFormatter::price('1000'));
        $this->assertSame('0', CatalogFormatter::price('0.00'));
        $this->assertSame('0.75', CatalogFormatter::price('0.75'));
    }

    public function test_membership_wording(): void
    {
        $this->assertSame('أقل من سنة', CatalogFormatter::membership(0));
        $this->assertSame('سنة', CatalogFormatter::membership(1));
        $this->assertSame('سنتين', CatalogFormatter::membership(2));
        $this->assertSame('3 سنوات', CatalogFormatter::membership(3));
        $this->assertSame('10 سنوات', CatalogFormatter::membership(10));
        $this->assertSame('11 سنة', CatalogFormatter::membership(11));
        $this->assertSame('25 سنة', CatalogFormatter::membership(25));
    }

    public function test_two_digit_numbers(): void
    {
        $this->assertSame('01', CatalogFormatter::number(1));
        $this->assertSame('12', CatalogFormatter::number(12));
        $this->assertSame('105', CatalogFormatter::number(105));
    }
}
