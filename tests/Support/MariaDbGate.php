<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Safety gate for the opt-in MariaDB integration tests (CatalogGenerationMariaDbTest and its
 * worker). It runs before any migration or write and throws unless EVERYTHING matches the
 * isolated scratch instance named by the MARIADB_EXPECTED_* environment variables:
 *
 * - MARIADB_VERIFY=1, APP_ENV=testing, configuration not cached;
 * - the default connection is mysql on 127.0.0.1 with the expected port, database and user, no
 *   URL and no socket (so .env cannot redirect it);
 * - the live server reports that port, data directory, database, account, version and bind
 *   address;
 * - the account's grants are USAGE plus ALL on the scratch database only, and it sees no other
 *   database;
 * - optionally: no external credentials (Cloudflare token, FCM) and the array mailer.
 *
 * The expected database name must contain "scratch" and the port must not be 3306, so the gate
 * can never be configured for the development database.
 */
final class MariaDbGate
{
    public static function enabled(): bool
    {
        return getenv('MARIADB_VERIFY') === '1';
    }

    /** @return array<string, mixed> the verified server identity */
    public static function assert(bool $requireNoExternalServices = true): array
    {
        if (! self::enabled()) {
            self::fail('MARIADB_VERIFY is not 1');
        }

        $expected = [];
        foreach (['PORT', 'DATABASE', 'USER', 'DATADIR', 'VERSION'] as $key) {
            $value = getenv('MARIADB_EXPECTED_'.$key);
            if ($value === false || $value === '') {
                self::fail("MARIADB_EXPECTED_{$key} is missing");
            }
            $expected[$key] = $value;
        }
        if ((int) $expected['PORT'] === 3306 || ! str_contains($expected['DATABASE'], 'scratch')) {
            self::fail('the expected target is not a scratch instance');
        }

        if (app()->configurationIsCached()) {
            self::fail('configuration is cached');
        }
        if (! app()->environment('testing')) {
            self::fail('APP_ENV is not testing');
        }

        $name = config('database.default');
        $connection = (array) config("database.connections.{$name}");
        $settings = [
            'name' => [$name, 'mysql'],
            'driver' => [$connection['driver'] ?? null, 'mysql'],
            'host' => [$connection['host'] ?? null, '127.0.0.1'],
            'port' => [(string) ($connection['port'] ?? ''), $expected['PORT']],
            'database' => [$connection['database'] ?? null, $expected['DATABASE']],
            'username' => [$connection['username'] ?? null, $expected['USER']],
            'url' => [(string) ($connection['url'] ?? ''), ''],
            'unix_socket' => [(string) ($connection['unix_socket'] ?? ''), ''],
        ];
        foreach ($settings as $setting => [$actual, $wanted]) {
            if ($actual !== $wanted) {
                self::fail("connection setting {$setting}");
            }
        }

        if ($requireNoExternalServices) {
            if ((string) config('services.cloudflare_browser_run.token') !== '' || (string) config('services.cloudflare_browser_run.account_id') !== ''
                || config('services.fcm.enabled') || config('mail.default') !== 'array') {
                self::fail('external services are configured');
            }
        }

        $db = DB::connection($name);
        $id = (array) $db->selectOne('SELECT @@port AS port, @@datadir AS datadir, DATABASE() AS db, CURRENT_USER() AS account, @@version AS version, @@bind_address AS bind');
        $normalize = fn (string $path) => rtrim(strtolower(str_replace('\\', '/', $path)), '/');

        if ((string) $id['port'] !== $expected['PORT']
            || $normalize((string) $id['datadir']) !== $normalize($expected['DATADIR'])
            || $id['db'] !== $expected['DATABASE']
            || $id['account'] !== $expected['USER'].'@127.0.0.1'
            || $id['version'] !== $expected['VERSION']
            || $id['bind'] !== '127.0.0.1') {
            $db->disconnect();
            self::fail('live server identity mismatch');
        }

        $grants = array_map(fn ($row) => (string) array_values((array) $row)[0], $db->select('SHOW GRANTS'));
        $quoted = preg_quote('`'.$expected['DATABASE'].'`', '/');
        foreach ($grants as $grant) {
            if (preg_match('/^GRANT USAGE ON \*\.\* TO /', $grant) !== 1 && preg_match('/^GRANT ALL PRIVILEGES ON '.$quoted.'\.\* TO /', $grant) !== 1) {
                $db->disconnect();
                self::fail('unexpected grant');
            }
        }
        $databases = array_map(fn ($row) => (string) array_values((array) $row)[0], $db->select('SHOW DATABASES'));
        sort($databases);
        if ($databases !== ['information_schema', $expected['DATABASE']]) {
            $db->disconnect();
            self::fail('the account can see other databases');
        }

        return $id + ['grants' => count($grants)];
    }

    private static function fail(string $reason): never
    {
        throw new RuntimeException('MariaDB safety gate refused: '.$reason.'. Nothing was migrated or written.');
    }
}
