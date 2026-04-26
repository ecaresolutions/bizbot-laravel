<?php

namespace Bizbot;

use Bizbot\Clients\BizbotApiClient;
use Bizbot\Services\SmsService;
use Bizbot\Services\WhatsAppService;
use Illuminate\Support\ServiceProvider;

/**
 * Class BizbotServiceProvider
 *
 * Registers the BizBot package with the Laravel service container.
 * Automatically discovered via composer.json "extra.laravel.providers".
 *
 * @package Bizbot
 */
class BizbotServiceProvider extends ServiceProvider
{
    /**
     * Register package services into the container.
     *
     * @return void
     */
    public function register(): void
    {
        // Merge package config with the application config.
        // Allows the app to override any value via config/bizbot.php publish.
        $this->mergeConfigFrom(
            __DIR__ . '/../config/bizbot.php',
            'bizbot'
        );

        // Register the shared API client as a singleton
        $this->app->singleton(BizbotApiClient::class, function ($app) {
            $cfg = $app['config']['bizbot'];
            $sms = $cfg['sms'] ?? [];
            $smsTimeout = $sms['timeout'] ?? null;
            $smsTimeout = is_numeric($smsTimeout) && (int) $smsTimeout > 0 ? (int) $smsTimeout : null;

            return new BizbotApiClient(
                $cfg['api_url'] ?? 'https://api.bizbot.one',
                $cfg['api_key'] ?? '',
                $cfg['channel_guid'] ?? '',
                (int) ($cfg['timeout'] ?? 15),
                $smsTimeout,
                $sms['base_url'] ?? 'https://send.ecaresms.com',
                $sms['send_path'] ?? '/api/v3/sms/send',
                $sms['http_send_path'] ?? '/api/http/sms/send'
            );
        });

        // Register WhatsAppService as a singleton
        $this->app->singleton(WhatsAppService::class, function ($app) {
            return new WhatsAppService(
                $app->make(BizbotApiClient::class)
            );
        });

        // Register SmsService as a singleton
        $this->app->singleton(SmsService::class, function ($app) {
            $sms = $app['config']['bizbot']['sms'] ?? [];

            return new SmsService(
                $app->make(BizbotApiClient::class),
                $sms['api_token'] ?? '',
                $sms['sender_id'] ?? '',
                $sms['type'] ?? 'plain'
            );
        });

        // Register the main BizbotManager as a singleton
        $this->app->singleton(BizbotManager::class, function ($app) {
            return new BizbotManager(
                $app->make(WhatsAppService::class),
                $app->make(SmsService::class)
            );
        });
    }

    /**
     * Bootstrap package services.
     * Publishes the config file so users can customize it.
     *
     * @return void
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/bizbot.php' => config_path('bizbot.php'),
            ], 'bizbot-config');
        }
    }
}
