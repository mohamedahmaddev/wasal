<?php

namespace Tests\Feature;

use App\Notifications\SocialActivity;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The notification filters read a key out of the stored payload, and each
 * database spells that differently. The code used to assume Postgres for
 * everything that was not SQLite.
 */
class NotificationJsonDriverTest extends TestCase
{
    public function test_every_driver_gets_sql_it_can_run(): void
    {
        $expected = [
            'sqlite' => 'json_extract(data',
            'mysql' => 'json_unquote(json_extract(data',
        ];

        foreach ($expected as $connection => $needle) {
            $query = DB::connection($connection)->table('notifications');
            SocialActivity::whereKind($query, 'like');

            $sql = $query->toSql();

            $this->assertStringContainsString($needle, $sql, "driver {$connection} got: {$sql}");
            $this->assertStringNotContainsString('::json', $sql, "driver {$connection} got a Postgres cast: {$sql}");
        }
    }
}
