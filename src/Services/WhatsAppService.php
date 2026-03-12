<?php

namespace Bizbot\Services;

use Bizbot\Clients\BizbotApiClient;

/**
 * Class WhatsAppService
 *
 * Handles sending WhatsApp messages via the BizBot API.
 *
 * @package Bizbot\Services
 */
class WhatsAppService
{
    /**
     * @var BizbotApiClient
     */
    protected BizbotApiClient $client;

    /**
     * WhatsAppService constructor.
     *
     * @param BizbotApiClient $client
     */
    public function __construct(BizbotApiClient $client)
    {
        $this->client = $client;
    }

    /**
     * Send a WhatsApp message to a phone number.
     *
     * @param string $phone   Recipient phone number (any format - will be normalized).
     * @param string $message Message text to send.
     * @return array{ok: bool, body?: array, error?: string}
     *
     * @example
     * $whatsapp->send('+8801711111111', 'Your order has been confirmed!');
     */
    public function send(string $phone, string $message): array
    {
        return $this->client->sendWhatsApp($phone, $message);
    }
}
