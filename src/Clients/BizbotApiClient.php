<?php

namespace Bizbot\Clients;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Class BizbotApiClient
 *
 * Handles all HTTP communication with the BizBot API and SMS providers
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
     * BizbotApiClient constructor.
     *
     * @param string $apiUrl      BizBot API base URL.
     * @param string $apiKey      BizBot API key.
     * @param string $channelGuid BizBot WhatsApp channel GUID.
     * @param int    $timeout     HTTP request timeout in seconds.
     * @param int|null $smsTimeout Optional SMS-only timeout in seconds.
     */
    public function __construct(
        string $apiUrl,
        string $apiKey,
        string $channelGuid,
        int $timeout = 15,
        ?int $smsTimeout = null
    )
    {
        $this->apiUrl = rtrim($apiUrl, '/');
        $this->apiKey = $apiKey;
        $this->channelGuid = $channelGuid;
        $this->timeout = $timeout;
        $this->smsTimeout = $smsTimeout;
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
     * Send an SMS message via BulkSMSBD or GreenWeb provider.
     *
     * @param string $phone      Recipient phone number.
     * @param string $message    Message text to send.
     * @param string $apiKey     SMS provider API key / token.
     * @param string $senderId   Sender ID (required for BulkSMSBD).
     * @param string $provider   SMS provider: 'bulksmsbd' or 'greenweb'.
     * @return array{ok: bool, body?: mixed, error?: string}
     */
    public function sendSms(string $phone, string $message, string $apiKey, string $senderId = '', string $provider = 'bulksmsbd'): array
    {
        if (empty($apiKey)) {
            return ['ok' => false, 'error' => 'Missing SMS API Key/Token.'];
        }

        if ($provider === 'bulksmsbd' && empty($senderId)) {
            return ['ok' => false, 'error' => 'Sender ID is required for BulkSMSBD.'];
        }

        if (empty($phone)) {
            return ['ok' => false, 'error' => 'Phone number is required.'];
        }

        $phone = $this->formatPhoneE164($phone);

        if ($provider === 'greenweb') {
            return $this->sendGreenWeb($phone, $message, $apiKey);
        }

        return $this->sendBulkSmsBd($phone, $message, $apiKey, $senderId);
    }

    /**
     * Send SMS via BulkSMSBD API.
     *
     * @param string $phone    Formatted phone number.
     * @param string $message  Message text.
     * @param string $apiKey   BulkSMSBD API key.
     * @param string $senderId Approved sender ID.
     * @return array
     */
    protected function sendBulkSmsBd(string $phone, string $message, string $apiKey, string $senderId): array
    {
        $httpsUrl = 'https://bulksmsbd.net/api/smsapi?' . http_build_query([
            'api_key' => $apiKey,
            'senderid' => $senderId,
            'number' => $phone,
            'type' => 'text',
            'message' => $message,
        ]);
        $httpUrl = 'http://bulksmsbd.net/api/smsapi?' . http_build_query([
            'api_key' => $apiKey,
            'senderid' => $senderId,
            'number' => $phone,
            'type' => 'text',
            'message' => $message,
        ]);

        try {
            $response = $this->http->get($httpsUrl, ['timeout' => $this->smsTimeout ?? $this->timeout]);
            $statusCode = $response->getStatusCode();
            $body = json_decode($response->getBody()->getContents(), true);

            // BulkSMSBD returns response_code 202 for success
            if ($statusCode === 200 && isset($body['response_code']) && (int) $body['response_code'] === 202) {
                return ['ok' => true, 'body' => $body];
            }

            $errorMsg = $body['error_message'] ?? 'Unknown error';
            if (is_array($errorMsg)) {
                $errorMsg = implode(', ', $errorMsg);
            }

            if (isset($body['response_code']) && (int) $body['response_code'] !== 202) {
                $errorMsg = $this->bulkSmsBdErrorMessage((int) $body['response_code']);
            }

            return ['ok' => false, 'error' => $errorMsg, 'response' => $body];

        } catch (ConnectException $e) {
            // If HTTPS fails to connect, retry over HTTP once
            try {
                $response = $this->http->get($httpUrl, ['timeout' => $this->smsTimeout ?? $this->timeout]);
                $statusCode = $response->getStatusCode();
                $body = json_decode($response->getBody()->getContents(), true);

                if ($statusCode === 200 && isset($body['response_code']) && (int) $body['response_code'] === 202) {
                    return ['ok' => true, 'body' => $body];
                }

                $errorMsg = $body['error_message'] ?? 'Unknown error';
                if (is_array($errorMsg)) {
                    $errorMsg = implode(', ', $errorMsg);
                }

                if (isset($body['response_code']) && (int) $body['response_code'] !== 202) {
                    $errorMsg = $this->bulkSmsBdErrorMessage((int) $body['response_code']);
                }

                return ['ok' => false, 'error' => $errorMsg, 'response' => $body];
            } catch (GuzzleException $retryException) {
                return ['ok' => false, 'error' => $retryException->getMessage()];
            }
        } catch (GuzzleException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Send SMS via GreenWeb API.
     *
     * @param string $phone   Formatted phone number.
     * @param string $message Message text.
     * @param string $token   GreenWeb token.
     * @return array
     */
    protected function sendGreenWeb(string $phone, string $message, string $token): array
    {
        $httpsUrl = 'https://api.greenweb.com.bd/api.php?json';
        $httpUrl = 'http://api.greenweb.com.bd/api.php?json';

        try {
            $response = $this->http->post($httpsUrl, [
                'form_params' => [
                    'to' => $phone,
                    'message' => $message,
                    'token' => $token,
                ],
                'timeout' => $this->smsTimeout ?? $this->timeout,
            ]);

            $rawBody = $response->getBody()->getContents();
            $json = json_decode($rawBody, true);

            if (is_array($json)) {
                $first = is_array($json[0] ?? null) ? $json[0] : $json;
                $status = strtoupper($first['status'] ?? '');

                if ($status === 'SENT' || $status === 'OK') {
                    return ['ok' => true, 'body' => $json];
                }

                return ['ok' => false, 'error' => $status ?: 'API Error', 'response' => $json];
            }

            if (stripos($rawBody, 'Ok') !== false || stripos($rawBody, 'SENT') !== false) {
                return ['ok' => true, 'body' => $rawBody];
            }

            return ['ok' => false, 'error' => $rawBody ?: 'Empty response from GreenWeb'];

        } catch (ConnectException $e) {
            // If HTTPS fails to connect, retry over HTTP once
            try {
                $response = $this->http->post($httpUrl, [
                    'form_params' => [
                        'to' => $phone,
                        'message' => $message,
                        'token' => $token,
                    ],
                    'timeout' => $this->smsTimeout ?? $this->timeout,
                ]);

                $rawBody = $response->getBody()->getContents();
                $json = json_decode($rawBody, true);

                if (is_array($json)) {
                    $first = is_array($json[0] ?? null) ? $json[0] : $json;
                    $status = strtoupper($first['status'] ?? '');

                    if ($status === 'SENT' || $status === 'OK') {
                        return ['ok' => true, 'body' => $json];
                    }

                    return ['ok' => false, 'error' => $status ?: 'API Error', 'response' => $json];
                }

                if (stripos($rawBody, 'Ok') !== false || stripos($rawBody, 'SENT') !== false) {
                    return ['ok' => true, 'body' => $rawBody];
                }

                return ['ok' => false, 'error' => $rawBody ?: 'Empty response from GreenWeb'];
            } catch (GuzzleException $retryException) {
                return ['ok' => false, 'error' => $retryException->getMessage()];
            }
        } catch (GuzzleException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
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

    /**
     * Get human-readable error message from BulkSMSBD response code.
     *
     * @param int $code Response code.
     * @return string   Error message.
     */
    protected function bulkSmsBdErrorMessage(int $code): string
    {
        $errors = [
            202 => 'SMS sent successfully',
            1002 => 'Sender ID not correct / Sender ID not approved',
            1003 => 'API key is not correct',
            1004 => 'Phone number is not correct',
            1005 => 'Internal error',
            1006 => 'Balance not available',
            1007 => 'Message too long or contains invalid characters',
            1008 => 'Number is blacklisted',
            1009 => 'Duplicate message content within short time',
            1010 => 'Message rate limit exceeded',
        ];

        return $errors[$code] ?? "Unknown error (code: {$code})";
    }
}
