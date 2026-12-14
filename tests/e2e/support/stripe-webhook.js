import { createHmac, randomBytes } from 'node:crypto';

// Public test secret, same value as STRIPE_WEBHOOK_SECRET in .env.test.
export const webhookSecret = 'whsec_test_pharenos';

/**
 * Builds a signed `checkout.session.completed` webhook (paid) for a Checkout session.
 * Returns the raw body and the `Stripe-Signature` header value: `t=<seconds>,v1=<HMAC-SHA256>`.
 */
export function signedCheckoutCompleted(sessionId) {
    const stamp = Date.now();
    // Mobile and desktop run in parallel on the same base: the ids must not collide.
    const unique = `${stamp}_${randomBytes(4).toString('hex')}`;
    const payload = JSON.stringify({
        id: `evt_e2e_${unique}`,
        object: 'event',
        type: 'checkout.session.completed',
        data: {
            object: {
                id: sessionId,
                object: 'checkout.session',
                payment_status: 'paid',
                payment_intent: `pi_e2e_${unique}`,
            },
        },
    });
    const timestamp = Math.floor(stamp / 1000);
    const signature = createHmac('sha256', webhookSecret)
        .update(`${timestamp}.${payload}`)
        .digest('hex');

    return { payload, signature: `t=${timestamp},v1=${signature}` };
}
