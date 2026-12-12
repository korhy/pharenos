import { defineConfig, devices } from '@playwright/test';

/**
 * Functional (E2E) tests. See tests/e2e.
 * The app is served by the Symfony CLI in the test env with debug off and the
 * production asset build — "an application built like production" (CDC §9).
 * Override the base URL with BASE_URL.
 */
const baseURL = process.env.BASE_URL || 'http://127.0.0.1:8100';

export default defineConfig({
    testDir: './tests/e2e',
    globalSetup: './tests/e2e/global-setup.js',
    // The suite hits a real (non-transactional) database: keep tests within a file serial.
    fullyParallel: false,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    workers: process.env.CI ? 2 : undefined,
    reporter: process.env.CI ? [['github'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL,
        trace: 'on-first-retry',
        screenshot: 'only-on-failure',
    },
    projects: [
        // Mobile first (CDC §4): the collector uses the app on the field from a phone.
        { name: 'mobile', use: { ...devices['Pixel 7'] } },
        { name: 'desktop', use: { ...devices['Desktop Chrome'] } },
    ],
    webServer: {
        command: 'symfony server:start --no-tls --port=8100',
        url: baseURL,
        reuseExistingServer: !process.env.CI,
        timeout: 120_000,
        // The Symfony CLI streams a per-request access log; failures stay diagnosable
        // through Playwright's screenshots and traces.
        stdout: 'ignore',
        stderr: 'ignore',
        env: {
            APP_ENV: process.env.APP_ENV || 'test',
            APP_DEBUG: '0',
            // Own database (doctrine.yaml `dbname_suffix`): PHPUnit's stays empty.
            TEST_TOKEN: 'e2e',
        },
    },
});
