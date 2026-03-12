<?php

namespace Bizbot;

use Bizbot\Services\WhatsAppService;
use Bizbot\Services\SmsService;

/**
 * Class BizbotManager
 *
 * The main interface for the BizBot Laravel package.
 * Use this class to send WhatsApp messages, SMS, or both with automatic fallback.
 *
 * @package Bizbot
 *
 * @example Resolve from the container:
 *   $bizbot = app(\Bizbot\BizbotManager::class);
 *   $bizbot->sendWhatsApp('+8801711111111', 'Hello!');
 *   $bizbot->sendSms('+8801711111111', 'Your OTP is 1234');
 *   $bizbot->deliver('+8801711111111', 'Your order is confirmed!');
 */
class BizbotManager
{
    /**
     * @var WhatsAppService
     */
    protected WhatsAppService $whatsapp;

    /**
     * @var SmsService
     */
    protected SmsService $sms;

    /**
     * BizbotManager constructor.
     *
     * @param WhatsAppService $whatsapp
     * @param SmsService      $sms
     */
    public function __construct(WhatsAppService $whatsapp, SmsService $sms)
    {
        $this->whatsapp = $whatsapp;
        $this->sms = $sms;
    }

    /**
     * Send a WhatsApp message.
     *
     * @param string $phone   Recipient phone number.
     * @param string $message Message text.
     * @return array{ok: bool, body?: array, error?: string}
     */
    public function sendWhatsApp(string $phone, string $message): array
    {
        return $this->whatsapp->send($phone, $message);
    }

    /**
     * Send an SMS message.
     *
     * @param string $phone   Recipient phone number.
     * @param string $message Message text.
     * @return array{ok: bool, body?: mixed, error?: string}
     */
    public function sendSms(string $phone, string $message): array
    {
        return $this->sms->send($phone, $message);
    }

    /**
     * Deliver a message using WhatsApp first, then fall back to SMS if WhatsApp fails.
     *
     * Result array keys:
     *  - whatsapp  (bool)   Whether WhatsApp was sent successfully.
     *  - sms       (bool)   Whether SMS was sent successfully.
     *  - success   (bool)   Whether at least one channel succeeded.
     *  - errors    (array)  Error messages from failed channels.
     *
     * @param string $phone   Recipient phone number.
     * @param string $message Message text.
     * @return array{whatsapp: bool, sms: bool, success: bool, errors: string[]}
     */
    public function deliver(string $phone, string $message): array
    {
        $result = [
            'whatsapp' => false,
            'sms' => false,
            'success' => false,
            'errors' => [],
        ];

        // Step 1: Attempt WhatsApp delivery
        $waResult = $this->whatsapp->send($phone, $message);

        if ($waResult['ok']) {
            $result['whatsapp'] = true;
            $result['success'] = true;
            return $result;
        }

        // WhatsApp failed - log the error and try SMS fallback
        $result['errors'][] = 'WhatsApp: ' . ($waResult['error'] ?? 'Unknown error');

        // Step 2: Fallback to SMS
        $smsResult = $this->sms->send($phone, $message);

        if ($smsResult['ok']) {
            $result['sms'] = true;
            $result['success'] = true;
        } else {
            $result['errors'][] = 'SMS: ' . ($smsResult['error'] ?? 'Unknown error');
        }

        return $result;
    }
}
