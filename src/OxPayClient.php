<?php
/**
 * OxPay REST API & HMAC Webhook Client for Drupal Commerce.
 *
 * @copyright Copyright (c) 2026 OxWallet / OxLabs (https://oxwallet.app/oxpay)
 * @license   MIT
 */

declare(strict_types=1);

namespace Drupal\commerce_oxpay;

use RuntimeException;

class OxPayClient
{
    public const PLUGIN_VERSION = '1.0.0';
    public const DEFAULT_API_URL = 'https://oxwallet.app';

    private string $apiUrl;
    private string $apiKey;
    private string $webhookSecret;

    public function __construct(
        string $apiUrl,
        string $apiKey,
        string $webhookSecret = ''
    ) {
        $cleanUrl = trim($apiUrl);
        $this->apiUrl = rtrim($cleanUrl !== '' ? $cleanUrl : self::DEFAULT_API_URL, '/');
        $this->apiKey = trim($apiKey);
        $this->webhookSecret = trim($webhookSecret);
    }

    /**
     * Create an OxPay invoice via POST {api_url}/v1/pay/invoices.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createInvoice(array $payload): array
    {
        if ($this->apiKey === '') {
            throw new RuntimeException('OxPay API Key is not configured.');
        }

        if (!isset($payload['metadata']) || !is_array($payload['metadata'])) {
            $payload['metadata'] = [];
        }
        $payload['metadata']['platform'] = 'drupal-commerce';
        $payload['metadata']['pluginVersion'] = self::PLUGIN_VERSION;

        $endpoint = $this->apiUrl . '/v1/pay/invoices';
        $response = $this->request('POST', $endpoint, $payload);

        if (empty($response['ok']) || empty($response['invoice']['checkoutUrl'])) {
            $error = isset($response['error']) ? (string) $response['error'] : 'Failed to create OxPay invoice.';
            throw new RuntimeException($error);
        }

        return (array) $response['invoice'];
    }

    /**
     * Retrieve an OxPay invoice via GET {api_url}/v1/pay/invoices/{invoiceCode}.
     *
     * @param string $invoiceCode
     * @return array<string, mixed>
     */
    public function getInvoice(string $invoiceCode): array
    {
        if ($this->apiKey === '') {
            throw new RuntimeException('OxPay API Key is not configured.');
        }

        $endpoint = $this->apiUrl . '/v1/pay/invoices/' . rawurlencode($invoiceCode);
        $response = $this->request('GET', $endpoint);

        if (empty($response['ok']) || empty($response['invoice'])) {
            $error = isset($response['error']) ? (string) $response['error'] : 'Failed to fetch OxPay invoice.';
            throw new RuntimeException($error);
        }

        return (array) $response['invoice'];
    }

    /**
     * Verify HMAC-SHA256 webhook signature using constant-time comparison.
     */
    public function verifyWebhookSignature(string $rawBody, string $timestamp, string $signature): bool
    {
        if (trim($this->webhookSecret) === '') {
            return false;
        }
        if ($timestamp === '' || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $this->webhookSecret);
        return hash_equals($expected, $signature);
    }

    /**
     * @param string $method
     * @param string $url
     * @param array<string, mixed>|null $payload
     * @return array<string, mixed>
     */
    private function request(string $method, string $url, ?array $payload = null): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Unable to initialize cURL session.');
        }

        $headers = [
            'Accept: application/json',
            'X-OxPay-Key: ' . $this->apiKey,
        ];

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CUSTOMREQUEST => $method,
        ];

        if ($payload !== null) {
            $jsonBody = json_encode($payload, JSON_UNESCAPED_SLASHES);
            if ($jsonBody === false) {
                curl_close($ch);
                throw new RuntimeException('Failed to encode OxPay request payload.');
            }
            $headers[] = 'Content-Type: application/json';
            $options[CURLOPT_POSTFIELDS] = $jsonBody;
        }

        $options[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $options);

        $rawResponse = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($rawResponse === false) {
            throw new RuntimeException('OxPay API connection error: ' . $curlError);
        }

        $decoded = json_decode((string) $rawResponse, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('OxPay API returned invalid JSON (HTTP ' . $httpCode . ').');
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            $message = isset($decoded['error']) ? (string) $decoded['error'] : 'OxPay API HTTP error ' . $httpCode;
            throw new RuntimeException($message);
        }

        return $decoded;
    }
}
