<?php

namespace Bizbot\Services;

use Bizbot\Clients\BizbotApiClient;

/**
 * Class SmsService
 *
 * Handles sending SMS messages via Ecare SMS provider.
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
    protected string $smsApiToken;

    /**
     * @var string
     */
    protected string $senderId;

    /**
     * @var string
     */
    protected string $smsType;

    /**
     * SmsService constructor.
     *
     * @param BizbotApiClient $client      Shared API client.
     * @param string          $smsApiToken Ecare SMS API token.
     * @param string          $senderId    Ecare sender ID.
     * @param string          $smsType     Ecare SMS type. Default: plain
     */
    public function __construct(BizbotApiClient $client, string $smsApiToken, string $senderId, string $smsType = 'plain')
    {
        $this->client = $client;
        $this->smsApiToken = $smsApiToken;
        $this->senderId = $senderId;
        $this->smsType = $smsType;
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
            $this->smsApiToken,
            $this->senderId,
            $this->smsType
        );
    }
}
