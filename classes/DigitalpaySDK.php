<?php
/**
 * DigitalPaye API SDK for PrestaShop
 * Mirrors the logic of the WooCommerce plugin's SDK class.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DigitalpaySDK
{
    /** @var string */
    private $publicKey;
    /** @var string */
    private $secret;
    /** @var string */
    private $baseUrl;
    /** @var string|null */
    private $accessToken;
    /** @var float */
    private $tokenExpiresAt = 0;

    public function __construct($publicKey, $secret, $baseUrl = 'https://api.digitalpaye.com')
    {
        $this->publicKey = (string) $publicKey;
        $this->secret    = (string) $secret;
        $this->baseUrl   = rtrim((string) $baseUrl, '/');
    }

    // ── Auth ──────────────────────────────────────────────────
    private function authenticate()
    {
        $res = $this->request('POST', '/v1/auth/token', array(), true);
        if (empty($res['data']['access_token'])) {
            throw new Exception('DigitalPaye authentication failed. Please check your API keys.');
        }
        $this->accessToken    = $res['data']['access_token'];
        $this->tokenExpiresAt = microtime(true) + (isset($res['data']['expires_in']) ? (float) $res['data']['expires_in'] : 600) - 30;
    }

    private function ensureToken()
    {
        if (!$this->accessToken || microtime(true) > $this->tokenExpiresAt) {
            $this->authenticate();
        }
    }

    // ── Create an order with line items ───────────────────────
    public function createOrder(array $data)
    {
        $this->ensureToken();
        return $this->request('POST', '/v1/orders', $data);
    }

    // ── Create a payment link ──────────────────────────────────
    public function createPaymentLink(array $data)
    {
        $this->ensureToken();
        return $this->request('POST', '/v1/payment-links', $data);
    }

    // ── Collect ───────────────────────────────────────────────
    public function collect(array $data)
    {
        $this->ensureToken();
        return $this->request('POST', '/v1/transactions/collect', $data);
    }

    // ── Transaction status ────────────────────────────────────
    public function transactionStatus($reference)
    {
        $this->ensureToken();
        return $this->request('GET', '/v1/transactions/' . rawurlencode($reference));
    }

    // ── Operators ─────────────────────────────────────────────
    public function operators($country = 'CI')
    {
        $this->ensureToken();
        return $this->request('GET', '/v1/operators?country=' . rawurlencode($country));
    }

    // ── Verify webhook signature ──────────────────────────────
    public static function verifySignature($payload, $signature, $secret)
    {
        $expected = 'sha256=' . hash_hmac('sha256', $payload, $secret);
        return hash_equals($expected, (string) $signature);
    }

    // ── HTTP request (cURL) ────────────────────────────────────
    private function request($method, $path, array $body = array(), $basicAuth = false)
    {
        $url = $this->baseUrl . $path;

        $headers = array(
            'Content-Type: application/json',
            'Accept: application/json',
        );

        if ($basicAuth) {
            $headers[] = 'Authorization: Basic ' . base64_encode($this->publicKey . ':' . $this->secret);
        } elseif ($this->accessToken) {
            $headers[] = 'Authorization: Bearer ' . $this->accessToken;
        }

        $ch = curl_init($url);
        $opts = array(
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
        );

        if (strtoupper($method) !== 'GET' && !empty($body)) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($body);
        }

        curl_setopt_array($ch, $opts);
        $raw     = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            throw new Exception(sprintf('Network error: %s', $curlErr));
        }

        $data = json_decode($raw, true);

        if ($httpCode >= 400) {
            $msg = isset($data['message']) ? $data['message']
                 : (isset($data['error']) ? $data['error']
                 : sprintf('DigitalPaye API error (HTTP %d)', $httpCode));
            throw new Exception($msg, $httpCode);
        }

        if (!is_array($data)) {
            throw new Exception('Invalid API response.');
        }

        return $data;
    }
}
