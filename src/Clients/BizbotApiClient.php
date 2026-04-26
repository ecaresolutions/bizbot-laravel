<?php

namespace Bizbot\Clients;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;

/**
 * Class BizbotApiClient
 *
 * Handles all HTTP communication with the BizBot API and Ecare SMS provider
 * using GuzzleHttp. This replaces WordPress wp_remote_post/wp_remote_get.
 *
 * @package Bizbot\Clients
 */
class BizbotApiClient
{
    /**
     * @var Client
     */
    protected Client $http;

    /**
     * @var string
     */
    protected string $apiUrl;

    /**
     * @var string
     */
    protected string $apiKey;

    /**
     * @var string
     */
    protected string $channelGuid;

    /**
     * @var int
     */
    protected int $timeout;

    /**
     * @var int|null
     */
    protected ?int $smsTimeout;

    /**
     * @var string
     */
    protected string $smsBaseUrl;

    /**
     * @var string
     */
    protected string $smsSendPath;

    /**
     * @var string
     */
    protected string $smsHttpSendPath;

    /**
     * BizbotApiClient constructor.
     *
     * @param string $apiUrl      BizBot API base URL.
     * @param string $apiKey      BizBot API key.
     * @param string $channelGuid BizBot WhatsApp channel GUID.
     * @param int    $timeout     HTTP request timeout in seconds.
     * @param int|null $smsTimeout Optional SMS-only timeout in seconds.
     * @param string $smsBaseUrl  Ecare SMS API base URL.
     * @param string $smsSendPath Ecare OAuth API send path.
     * @param string $smsHttpSendPath Ecare HTTP API send path.
     */
    public function __construct(
        string $apiUrl,
        string $apiKey,
        string $channelGuid,
        int $timeout = 15,
        ?int $smsTimeout = null,
        string $smsBaseUrl = 'https://send.ecaresms.com',
        string $smsSendPath = '/api/v3/sms/send',
        string $smsHttpSendPath = '/api/http/sms/send'
    )
    {
        $this->apiUrl = rtrim($apiUrl, '/');
        $this->apiKey = $apiKey;
        $this->channelGuid = $channelGuid;
        $this->timeout = $timeout;
        $this->smsTimeout = $smsTimeout;
        $this->smsBaseUrl = rtrim($smsBaseUrl, '/');
        $this->smsSendPath = $this->normalizePath($smsSendPath);
        $this->smsHttpSendPath = $this->normalizePath($smsHttpSendPath);
        $this->http = new Client(['timeout' => $this->timeout]);
    }

    /**
     * Send a WhatsApp message via BizBot API.
     *
     * @param string $phone   Recipient phone number (E.164 format, digits only).
     * @param string $message Message text to send.
     * @return array{ok: bool, body?: array, error?: string}
     */
    public function sendWhatsApp(string $phone, string $message): array
    {
        if (empty($this->apiKey) || empty($this->channelGuid)) {
            return ['ok' => false, 'error' => 'Missing API key or Channel GUID.'];
        }

        $phone = $this->formatPhoneE164($phone);

        $payload = [
            'channel' => $this->channelGuid,
            'phone' => '+' . $phone,
            'message' => $message,
        ];

        try {
            $response = $this->http->post($this->apiUrl . '/public/v1/chat', [
                'headers' => [
                    'x-api-key' => $this->apiKey,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ],
                'json' => $payload,
            ]);

            $statusCode = $response->getStatusCode();
            $body = json_decode($response->getBody()->getContents(), true);

            if ($statusCode === 200 && isset($body['id'])) {
                return ['ok' => true, 'body' => $body];
            }

            $errorMsg = $body['message'] ?? $body['error'] ?? 'Unexpected response';
            if (is_array($errorMsg)) {
                $errorMsg = json_encode($errorMsg);
            }

            return ['ok' => false, 'error' => "HTTP {$statusCode}: {$errorMsg}", 'response' => $body];

        } catch (GuzzleException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Send an SMS message via Ecare SMS API.
     *
     * @param string $phone      Recipient phone number.
     * @param string $message    Message text to send.
     * @param string $apiToken   Ecare SMS API token.
     * @param string $senderId   Ecare sender ID.
     * @param string $type       Ecare SMS type. Use "plain" for text.
     * @return array{ok: bool, body?: mixed, error?: string}
     */
    public function sendSms(string $phone, string $message, string $apiToken, string $senderId, string $type = 'plain'): array
    {
        if (empty($apiToken)) {
            return ['ok' => false, 'error' => 'Missing Ecare SMS API token.'];
        }

        if (empty($senderId)) {
            return ['ok' => false, 'error' => 'Missing Ecare SMS sender ID.'];
        }

        if (empty($phone)) {
            return ['ok' => false, 'error' => 'Phone number is required.'];
        }

        if (empty($message)) {
            return ['ok' => false, 'error' => 'Message is required.'];
        }

        $phone = $this->formatPhoneE164($phone);

        $payload = [
            'recipient' => $phone,
            'sender_id' => $senderId,
            'type' => $type,
            'message' => $message,
        ];

        $v3Result = $this->sendSmsViaV3($payload, $apiToken);
        if ($v3Result['ok']) {
            return $v3Result;
        }

        // Fallback for providers/accounts where OAuth path is unavailable.
        if (($v3Result['status_code'] ?? 0) === 404) {
            $httpResult = $this->sendSmsViaHttp($payload, $apiToken);
            if ($httpResult['ok']) {
                return $httpResult;
            }
            return $httpResult;
        }

        return $v3Result;
    }

    /**
     * Send SMS using OAuth v3 endpoint.
     *
     * @param array<string, string> $payload
     * @param string $apiToken
     * @return array{ok: bool, body?: mixed, error?: string, response?: mixed, status_code?: int}
     */
    protected function sendSmsViaV3(array $payload, string $apiToken): array
    {
        return $this->performSmsRequest(
            $this->smsBaseUrl . $this->smsSendPath,
            [
                'Authorization' => 'Bearer ' . $apiToken,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            $payload
        );
    }

    /**
     * Send SMS using HTTP endpoint.
     *
     * @param array<string, string> $payload
     * @param string $apiToken
     * @return array{ok: bool, body?: mixed, error?: string, response?: mixed, status_code?: int}
     */
    protected function sendSmsViaHttp(array $payload, string $apiToken): array
    {
        $httpPayload = $payload;
        $httpPayload['api_token'] = $apiToken;

        return $this->performSmsRequest(
            $this->smsBaseUrl . $this->smsHttpSendPath,
            [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            $httpPayload
        );
    }

    /**
     * Execute SMS request and normalize success/error structure.
     *
     * @param string $endpoint
     * @param array<string, string> $headers
     * @param array<string, string> $payload
     * @return array{ok: bool, body?: mixed, error?: string, response?: mixed, status_code?: int}
     */
    protected function performSmsRequest(string $endpoint, array $headers, array $payload): array
    {
        try {
            $response = $this->http->post($endpoint, [
                'headers' => $headers,
                'json' => $payload,
                'timeout' => $this->smsTimeout ?? $this->timeout,
            ]);

            $statusCode = $response->getStatusCode();
            $body = json_decode($response->getBody()->getContents(), true);

            if ($statusCode >= 200 && $statusCode < 300 && is_array($body)) {
                $status = strtolower((string) ($body['status'] ?? ''));
                if ($status === 'success') {
                    return ['ok' => true, 'body' => $body, 'status_code' => $statusCode];
                }
            }

            $errorMsg = is_array($body)
                ? (string) ($body['message'] ?? $body['error'] ?? 'Unexpected SMS API response.')
                : 'Unexpected SMS API response.';

            return ['ok' => false, 'error' => "HTTP {$statusCode}: {$errorMsg}", 'response' => $body, 'status_code' => $statusCode];
        } catch (RequestException $e) {
            $response = $e->getResponse();
            $statusCode = $response ? $response->getStatusCode() : 0;
            $rawBody = $response ? $response->getBody()->getContents() : '';
            $body = json_decode($rawBody, true);
            $errorMsg = is_array($body)
                ? (string) ($body['message'] ?? $body['error'] ?? $e->getMessage())
                : ($rawBody !== '' ? $rawBody : $e->getMessage());

            return [
                'ok' => false,
                'error' => ($statusCode > 0 ? "HTTP {$statusCode}: " : '') . $errorMsg,
                'response' => $body,
                'status_code' => $statusCode,
            ];
        } catch (GuzzleException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Ensure endpoint paths always start with "/".
     *
     * @param string $path
     * @return string
     */
    protected function normalizePath(string $path): string
    {
        $trimmed = trim($path);
        if ($trimmed === '') {
            return '/';
        }

        return '/' . ltrim($trimmed, '/');
    }

    /**
     * Format phone number to E.164 digits-only format.
     * Handles Bangladesh-specific number formats.
     *
     * @param string $phone Raw phone number.
     * @return string       Formatted digits-only phone number.
     */
    public function formatPhoneE164(string $phone): string
    {
        // Strip everything except digits
        $phone = preg_replace('/\D/', '', $phone);

        // Bangladesh: 11 digits starting with 0 -> add 88 prefix
        if (strlen($phone) === 11 && strpos($phone, '0') === 0) {
            $phone = '88' . $phone;
        }
        // Bangladesh: 10 digits starting with 1 -> add 880 prefix
        elseif (strlen($phone) === 10 && strpos($phone, '1') === 0) {
            $phone = '880' . $phone;
        }

        return $phone;
    }

}
