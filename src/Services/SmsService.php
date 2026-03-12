<?php

namespace Bizbot\Services;

use Bizbot\Clients\BizbotApiClient;

/**
 * Class SmsService
 *
 * Handles sending SMS messages via BulkSMSBD or GreenWeb provider.
 *
 * @package Bizbot\Services
 */
class SmsService
{
    /**
     * @var BizbotApiClient
     */
    protected BizbotApiClient $client;

    /**
     * @var string
     */
    protected string $provider;

    /**
     * @var string
     */
    protected string $smsApiKey;

    /**
     * @var string
     */
    protected string $senderId;

    /**
     * SmsService constructor.
     *
     * @param BizbotApiClient $client    Shared API client.
     * @param string          $provider  SMS provider: 'bulksmsbd' or 'greenweb'.
     * @param string          $smsApiKey SMS provider API key / token.
     * @param string          $senderId  Approved sender ID (required for BulkSMSBD).
     */
    public function __construct(BizbotApiClient $client, string $provider, string $smsApiKey, string $senderId = '')
    {
        $this->client = $client;
        $this->provider = $provider;
        $this->smsApiKey = $smsApiKey;
        $this->senderId = $senderId;
    }

    /**
     * Send an SMS message to a phone number.
     *
     * @param string $phone   Recipient phone number (any format - will be normalized).
     * @param string $message Message text to send.
     * @return array{ok: bool, body?: mixed, error?: string}
     *
     * @example
     * $sms->send('+8801711111111', 'Your OTP is 1234');
     */
    public function send(string $phone, string $message): array
    {
        return $this->client->sendSms(
            $phone,
            $message,
            $this->smsApiKey,
            $this->senderId,
            $this->provider
        );
    }
}
