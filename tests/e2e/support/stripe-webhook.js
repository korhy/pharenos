import { createHmac, randomBytes } from 'node:crypto';

// Public test secret, same value as STRIPE_WEBHOOK_SECRET in .env.test.
export const webhookSecret = 'whsec_test_pharenos';
export const connectWebhookSecret = 'whsec_test_pharenos_connect';

function sign(payload, secret, timestamp) {
    const signature = createHmac('sha256', secret).update(`${timestamp}.${payload}`).digest('hex');

    return { payload, signature: `t=${timestamp},v1=${signature}` };
}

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

    return sign(payload, webhookSecret, Math.floor(stamp / 1000));
}

/**
 * Builds a signed `account.updated` webhook for a collector's account (Connect endpoint).
 */
export function signedAccountUpdated(accountId) {
    const payload = JSON.stringify({
        id: `evt_e2e_${Date.now()}_${randomBytes(4).toString('hex')}`,
        object: 'event',
        type: 'account.updated',
        account: accountId,
        data: { object: { id: accountId, object: 'account' } },
    });

    return sign(payload, connectWebhookSecret, Math.floor(Date.now() / 1000));
}

/**
 * Builds a signed `refund.updated` webhook (succeeded) for the refund of a payment.
 */
export function signedRefundUpdated(paymentIntentId, refundId, amountCents) {
    const stamp = Date.now();
    const payload = JSON.stringify({
        id: `evt_e2e_${stamp}_${randomBytes(4).toString('hex')}`,
        object: 'event',
        type: 'refund.updated',
        data: {
            object: {
                id: refundId,
                object: 'refund',
                payment_intent: paymentIntentId,
                status: 'succeeded',
                amount: amountCents,
            },
        },
    });

    return sign(payload, webhookSecret, Math.floor(stamp / 1000));
}
