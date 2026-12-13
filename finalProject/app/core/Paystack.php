<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - Security layer: CSRF tokens, input validation and whitespace trimming, rate limiting, login lockout, password rules, security headers.
 * - Database, mail and payment wrapper classes and routing.
 *
 * Independently developed:
 * - Built on the weekly lab outline code and refactored into this MVC structure.
 * - Business rules decided with the owner (password policy, admin sign-in without an email code).
 * - Configuration (.env, Paystack test keys, APP_KEY), testing in the browser and on the school server.
 */
declare(strict_types=1);

/*
 * Paystack.php: server-side Paystack integration for Ghana (GHS: MoMo and card).
 * Every payment is initialised and verified on the server using PAYSTACK_SECRET_KEY.
 * The browser never decides whether a payment succeeded or how much it cost.
 */
final class Paystack
{
    private const API_BASE = 'https://api.paystack.co';

    public static function isConfigured(): bool
    {
        return trim((string) env('PAYSTACK_SECRET_KEY', '')) !== '';
    }

    public static function isTestMode(): bool
    {
        return str_starts_with(trim((string) env('PAYSTACK_SECRET_KEY', '')), 'sk_test_');
    }

    /**
     * Ask Paystack to create a checkout session and return its hosted authorization_url.
     *
     * @return array{ok: bool, authorization_url?: string, reference?: string, error?: string}
     */
    public static function initialize(string $email, int $amountPesewas, string $reference, string $callbackUrl, array $metadata = []): array
    {
        $payload = [
            'email' => $email,
            'amount' => $amountPesewas,
            'currency' => 'GHS',
            'reference' => $reference,
            'callback_url' => $callbackUrl,
            'channels' => ['card', 'mobile_money'],
            'metadata' => $metadata,
        ];
        $res = self::request('POST', '/transaction/initialize', $payload);
        if (!$res['ok']) {
            return $res;
        }
        $url = (string) ($res['body']['data']['authorization_url'] ?? '');
        if ($url === '' || !str_starts_with($url, 'https://')) {
            return ['ok' => false, 'error' => 'Paystack did not return a valid payment link.'];
        }
        return ['ok' => true, 'authorization_url' => $url, 'reference' => $reference];
    }

    /**
     * Verify a transaction directly with Paystack's server.
     *
     * @return array{ok: bool, data?: array<string, mixed>, error?: string}
     */
    public static function verify(string $reference): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{8,80}$/', $reference)) {
            return ['ok' => false, 'error' => 'Invalid payment reference.'];
        }
        $res = self::request('GET', '/transaction/verify/' . rawurlencode($reference));
        if (!$res['ok']) {
            return $res;
        }
        $data = $res['body']['data'] ?? null;
        if (!is_array($data)) {
            return ['ok' => false, 'error' => 'Unexpected response from Paystack.'];
        }
        return ['ok' => true, 'data' => $data];
    }

    /** Verify Paystack's HMAC-SHA512 webhook signature against the raw request body. */
    public static function validWebhookSignature(string $rawBody, ?string $signatureHeader): bool
    {
        $secret = trim((string) env('PAYSTACK_SECRET_KEY', ''));
        if ($secret === '' || !is_string($signatureHeader) || $signatureHeader === '') {
            return false;
        }
        $expected = hash_hmac('sha512', $rawBody, $secret);
        return hash_equals($expected, strtolower(trim($signatureHeader)));
    }

    /** @return array{ok: bool, body?: array<string, mixed>, error?: string} */
    private static function request(string $method, string $path, ?array $payload = null): array
    {
        $secret = trim((string) env('PAYSTACK_SECRET_KEY', ''));
        if ($secret === '') {
            return ['ok' => false, 'error' => 'Paystack is not configured yet. Add PAYSTACK_SECRET_KEY in .env.'];
        }
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'error' => 'PHP cURL extension is required for Paystack payments.'];
        }

        $ch = curl_init(self::API_BASE . $path);
        if ($ch === false) {
            return ['ok' => false, 'error' => 'Could not start payment connection.'];
        }

        $headers = [
            'Authorization: Bearer ' . $secret,
            'Accept: application/json',
        ];
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];
        if ($method === 'POST') {
            $headers[] = 'Content-Type: application/json';
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = json_encode($payload ?? [], JSON_THROW_ON_ERROR);
        }
        $options[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $options);

        $raw = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if (!is_string($raw) || $raw === '') {
            error_log('Paystack request failed (' . $path . '): ' . $curlErr);
            return ['ok' => false, 'error' => 'Could not reach Paystack right now. Please try again.'];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            error_log('Paystack invalid JSON (' . $path . ', HTTP ' . $httpCode . ')');
            return ['ok' => false, 'error' => 'Received an invalid response from Paystack.'];
        }
        if ($httpCode < 200 || $httpCode >= 300 || empty($decoded['status'])) {
            $msg = is_string($decoded['message'] ?? null) ? $decoded['message'] : 'Payment provider rejected the request.';
            error_log('Paystack API error (' . $path . ', HTTP ' . $httpCode . '): ' . $msg);
            return ['ok' => false, 'error' => 'Payment could not be started: ' . $msg];
        }
        return ['ok' => true, 'body' => $decoded];
    }
}
