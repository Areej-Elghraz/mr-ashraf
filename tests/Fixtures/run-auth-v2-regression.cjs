// A clean child process prevents the local .env or inherited credentials selecting real services.
const fs = require('node:fs');
const path = require('node:path');
const cp = require('node:child_process');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
if (fs.existsSync(path.join(root, 'bootstrap/cache/config.php'))) throw Error('Cached configuration: refused');
const storage = path.join(root, 'storage/framework/testing', 'auth-v2-' + crypto.randomUUID());
for (const dir of ['app/private/catalogs', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs']) {
    fs.mkdirSync(path.join(storage, dir), { recursive: true });
}
const env = {};
for (const [key, value] of Object.entries(process.env)) {
    if (/^(SystemRoot|windir|ComSpec|PATH|PATHEXT|TEMP|TMP|USERPROFILE|APPDATA|LOCALAPPDATA)$/i.test(key)) env[key] = value;
}
Object.assign(env, {
    APP_ENV: 'testing', APP_DEBUG: 'false', APP_KEY: 'base64:' + Buffer.alloc(32, 1).toString('base64'),
    APP_MAINTENANCE_DRIVER: 'file', LARAVEL_STORAGE_PATH: storage,
    DB_CONNECTION: 'sqlite', DB_DATABASE: ':memory:', DB_URL: '', DB_HOST: '127.0.0.1', DB_PORT: '1',
    DB_USERNAME: '', DB_PASSWORD: '', DB_SOCKET: '', SESSION_CONNECTION: 'sqlite', SESSION_DRIVER: 'array',
    CACHE_STORE: 'array', QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'array', LOG_CHANNEL: 'null',
    FCM_ENABLED: 'false', FCM_CREDENTIALS_PATH: '', FCM_PROJECT_ID: '',
    CLOUDFLARE_ACCOUNT_ID: '', CLOUDFLARE_BROWSER_RUN_TOKEN: '', FILESYSTEM_DISK: 'local',
    AUTHV2_INTEGRATION_GUARD: '1', AUTHV2_SQLITE_MEMORY_VERIFY: '1', MARIADB_VERIFY: '0',
    BCRYPT_ROUNDS: '4', AUTH_SESSION_ENABLED: 'true', ADMIN_SPA_ORIGINS: 'https://manage8.mrashraf.net',
});
const args = process.argv[2] === '--preflight' ? ['tests/Fixtures/auth-v2-isolated-bootstrap.php']
    : ['vendor/phpunit/phpunit/phpunit', '--bootstrap', 'tests/Fixtures/auth-v2-isolated-bootstrap.php',
        '--do-not-cache-result', '--colors=never', ...process.argv.slice(2)];
const result = cp.spawnSync('php', args, { cwd: root, env, stdio: 'inherit', windowsHide: true });
if (result.error) throw result.error;
process.exitCode = result.status ?? 1;
