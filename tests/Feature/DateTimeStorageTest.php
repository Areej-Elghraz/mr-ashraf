<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * UTC DATETIME storage (MySQL / MariaDB): no TIMESTAMP column remains, values are stored as
 * the UTC wall clock the application writes (no session time zone conversion), beyond 2038
 * is storable, and the read value does not depend on the session time zone.
 */
class DateTimeStorageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Column types and session time zones are MySQL/MariaDB specific.');
        }
    }

    public function test_no_timestamp_column_remains(): void
    {
        $timestamp = DB::table('information_schema.columns')
            ->where('table_schema', DB::getDatabaseName())
            ->where('data_type', 'timestamp')
            ->get(['table_name', 'column_name'])
            ->map(fn ($c) => "{$c->table_name}.{$c->column_name}")
            ->all();

        $this->assertSame([], $timestamp, 'New columns must use dateTime()/datetimes(), not timestamp()/timestamps().');
    }

    public function test_utc_values_are_stored_as_written_and_survive_any_session_time_zone(): void
    {
        $product = Product::factory()->create([
            'featured_from' => '2039-06-01T10:00:00+03:00',
            'featured_until' => '2040-01-01T00:00:00Z',
        ]);

        foreach (['+00:00', '+03:00', '-05:00'] as $zone) {
            DB::statement('SET time_zone = ?', [$zone]);
            $raw = DB::table('products')->where('id', $product->id)->first(['featured_from', 'featured_until']);
            $this->assertSame(['2039-06-01 07:00:00', '2040-01-01 00:00:00'], [$raw->featured_from, $raw->featured_until], "session {$zone}");
        }

        $this->assertSame('2040-01-01T00:00:00.000000Z', $product->fresh()->featured_until->toJSON());
    }
}
