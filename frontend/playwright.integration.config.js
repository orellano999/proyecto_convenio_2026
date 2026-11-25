import { defineConfig } from '@playwright/test';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const apiDirectory = fileURLToPath(new URL('../api/', import.meta.url));
const databaseDirectory = resolve(apiDirectory, 'storage/framework/testing');
const database = resolve(databaseDirectory, `browser-${process.pid}-${Date.now()}.sqlite`);
const env = { APP_ENV: 'testing', DB_CONNECTION: 'sqlite', DB_DATABASE: database, DB_URL: '', SESSION_DRIVER: 'array', CACHE_STORE: 'array', BCRYPT_ROUNDS: '4', APP_CONFIG_CACHE: resolve(databaseDirectory, 'no-config-cache.php') };
export default defineConfig({
    testDir: './tests/BrowserIntegration', workers: 1, timeout: 90000,
    outputDir: './test-results/integration',
    globalSetup: './tests/BrowserIntegration/setup.js',
    metadata: { apiDirectory, database, databaseDirectory, env },
    use: { baseURL: 'http://127.0.0.1:18766', channel: 'chrome', viewport: { width: 1440, height: 1000 } },
    webServer: { command: 'php -d max_execution_time=120 -d upload_max_filesize=20M -d post_max_size=24M -S 127.0.0.1:18766 -t public', cwd: apiDirectory, url: 'http://127.0.0.1:18766/up', env, timeout: 120000, reuseExistingServer: false },
});
