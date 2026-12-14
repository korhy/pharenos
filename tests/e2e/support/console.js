import process from 'node:process';
import { spawnSync } from 'node:child_process';

// Same value as `webServer.env.TEST_TOKEN` in playwright.config.js: a database apart from PHPUnit's.
const env = { ...process.env, APP_ENV: 'test', TEST_TOKEN: 'e2e' };

/**
 * Runs `php bin/console <args> --env=test` against the E2E database.
 * `input` is written to stdin (hidden prompts read it in clear when there is no TTY).
 */
export function runConsole(args, input) {
    return spawnSync('php', ['bin/console', ...args, '--env=test'], {
        input,
        encoding: 'utf8',
        env,
    });
}

/**
 * Executes a SQL statement on the E2E database. Only for data the application cannot create
 * (a verified email, a known device category); never against another base.
 */
export function runSql(sql) {
    const result = runConsole(['dbal:run-sql', sql]);
    if (result.status !== 0) {
        throw new Error(
            `dbal:run-sql failed (exit code ${result.status}):\n${result.stdout ?? ''}${result.stderr ?? ''}`,
        );
    }
}
