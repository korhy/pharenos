/**
 * A SIRET belongs to a single account: each run needs its own. 13 random digits and the Luhn key.
 */
export function randomSiret() {
    const digits = Array.from({ length: 13 }, () => Math.floor(Math.random() * 10));
    const sum = digits.reduce((total, digit, index) => {
        const value = index % 2 === 1 ? digit : digit * 2;
        return total + (value > 9 ? value - 9 : value);
    }, 0);

    return [...digits, (10 - (sum % 10)) % 10].join('');
}
