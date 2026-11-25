import { defineConfig } from '@playwright/test';
import { fileURLToPath } from 'node:url';

const apiDirectory = fileURLToPath(new URL('../api/', import.meta.url));

export default defineConfig({
    testDir: './tests/Browser',
    outputDir: './test-results/browser',
    workers: 1,
    use: { baseURL: 'http://127.0.0.1:18765', channel: 'chrome', viewport: { width: 1440, height: 1000 } },
    webServer: {
        command: 'php -d upload_max_filesize=20M -d post_max_size=24M -S 127.0.0.1:18765 -t public',
        cwd: apiDirectory,
        url: 'http://127.0.0.1:18765/up',
        env: { SESSION_DRIVER: 'array', CACHE_STORE: 'array', DB_CONNECTION: 'sqlite', DB_DATABASE: ':memory:', DB_URL: '', APP_CONFIG_CACHE: fileURLToPath(new URL('../api/storage/framework/testing/no-config-cache.php', import.meta.url)) },
        reuseExistingServer: false,
    },
});
