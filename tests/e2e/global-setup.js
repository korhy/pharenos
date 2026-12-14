import { adminAccount } from './support/admin-account.js';
import { runConsole as console_, runSql } from './support/console.js';
import { e2eCategory } from './support/device-category.js';

function fail(step, result) {
    const output = `${result.stdout ?? ''}${result.stderr ?? ''}`;
    throw new Error(`${step} failed (exit code ${result.status}):\n${output}`);
}

/**
 * Prepares the E2E database (created and migrated if needed), then the E2E administrator.
 * An account left by a previous run is tolerated: the command then reports the violation on `email`.
 */
export default async function globalSetup() {
    for (const args of [
        ['doctrine:database:create', '--if-not-exists'],
        ['doctrine:migrations:migrate', '--no-interaction'],
    ]) {
        const result = console_(args);
        if (result.status !== 0) {
            fail(args[0], result);
        }
    }

    runSql(
        `INSERT IGNORE INTO device_category (name, description, price_cents, is_bulky, is_active) VALUES ('${e2eCategory.name}', NULL, ${e2eCategory.priceCents}, 0, 1)`,
    );

    // askHidden reads the password from stdin, in clear, when there is no TTY.
    const result = console_(
        [
            'app:user:create-admin',
            adminAccount.email,
            adminAccount.firstName,
            adminAccount.lastName,
        ],
        `${adminAccount.password}\n`,
    );

    if (result.status === 0) {
        return;
    }

    const output = `${result.stdout ?? ''}${result.stderr ?? ''}`;
    if (/^\s*(\[ERROR\]\s*)?email:/im.test(output)) {
        return;
    }

    fail('Creating the E2E administrator', result);
}
