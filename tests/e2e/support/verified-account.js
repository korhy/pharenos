import { runSql } from './console.js';

export const verifiedAccountPassword = 'un-mot-de-passe-e2e';
// bcrypt hash of the password above (public test value).
const passwordHash = '$2y$04$mJnHpzLgOLe74IAoa8TyT.p/LCR9tz2pfbEgvw11WhX/AQ92ZINom';

/**
 * Inserts a verified account. Specs whose subject is not the sign-up use it rather than /register,
 * which is limited to 5 attempts per hour and per IP: the whole suite shares that allowance.
 */
export function createVerifiedAccount(email) {
    runSql(
        `INSERT INTO \`user\` (email, roles, password, first_name, last_name, is_verified, status, created_at) VALUES ('${email}', '[]', '${passwordHash}', 'Camille', 'Martin', 1, 'active', NOW())`,
    );
}
