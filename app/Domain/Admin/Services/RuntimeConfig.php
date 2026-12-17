<?php

namespace App\Domain\Admin\Services;

use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Applies persisted PlatformSettings (General, SMTP, Payment Gateway, AI & Screenshot API)
 * to Laravel's runtime config so notifications, email verification, branding, Stripe billing,
 * AI website enrichment, and screenshot capture reflect admin changes without editing .env.
 */
class RuntimeConfig
{
    public function apply(?Settings $settings = null): void
    {
        $settings ??= app(Settings::class);

        try {
            $this->applyGeneral($settings);
            $this->applyMail($settings);
            $this->applyPayments($settings);
            $this->applyAi($settings);
            $this->applyScreenshots($settings);
        } catch (Throwable) {
            // Safe during migrations / early CLI commands before platform_settings exists.
        }
    }

    private function applyGeneral(Settings $settings): void
    {
        $appName = $settings->get('app_name');
        if (is_string($appName) && trim($appName) !== '') {
            config(['app.name' => trim($appName)]);
        }
    }

    private function applyMail(Settings $settings): void
    {
        $host = $settings->get('smtp_host');
        if (is_string($host) && trim($host) !== '') {
            $port = (int) $settings->get('smtp_port', 587);
            $encryption = (string) $settings->get('smtp_encryption', 'tls');
            $username = $settings->get('smtp_username');
            $password = $settings->get('smtp_password');

            $scheme = match ($encryption) {
                'ssl', 'smtps' => 'smtps',
                default => 'smtp',
            };

            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.host' => trim($host),
                'mail.mailers.smtp.port' => $port > 0 ? $port : 587,
                'mail.mailers.smtp.scheme' => $scheme,
                'mail.mailers.smtp.encryption' => $encryption === 'none' ? null : $encryption,
                'mail.mailers.smtp.username' => is_string($username) && $username !== '' ? $username : null,
                'mail.mailers.smtp.password' => is_string($password) && $password !== '' ? $password : null,
            ]);
        }

        $fromAddress = $settings->get('mail_from_address');
        if (is_string($fromAddress) && trim($fromAddress) !== '') {
            config(['mail.from.address' => trim($fromAddress)]);
        }

        $fromName = $settings->get('mail_from_name');
        if (is_string($fromName) && trim($fromName) !== '') {
            config(['mail.from.name' => trim($fromName)]);
        } elseif (is_string($settings->get('app_name')) && trim((string) $settings->get('app_name')) !== '') {
            config(['mail.from.name' => trim((string) $settings->get('app_name'))]);
        }
    }

    private function applyPayments(Settings $settings): void
    {
        $enabled = $settings->get('monetization_enabled');
        if ($enabled !== null) {
            config(['monetization.enabled' => (bool) $enabled]);
        }

        $gateway = $settings->get('payment_gateway');
        if (is_string($gateway) && trim($gateway) !== '') {
            config(['monetization.gateway' => trim($gateway)]);
        }

        $currency = $settings->get('monetization_currency');
        if (is_string($currency) && trim($currency) !== '') {
            config(['monetization.currency' => strtolower(trim($currency))]);
        }

        $publishable = $settings->get('stripe_publishable_key');
        if (is_string($publishable) && trim($publishable) !== '') {
            config(['monetization.stripe.publishable_key' => trim($publishable)]);
        }

        $secret = $settings->get('stripe_secret');
        if (is_string($secret) && trim($secret) !== '') {
            config(['monetization.stripe.secret' => trim($secret)]);
        }

        $webhookSecret = $settings->get('stripe_webhook_secret');
        if (is_string($webhookSecret) && trim($webhookSecret) !== '') {
            config(['monetization.stripe.webhook_secret' => trim($webhookSecret)]);
        }
    }

    private function applyAi(Settings $settings): void
    {
        $driver = $settings->get('ai_driver');
        if (is_string($driver) && in_array($driver, ['openai', 'none', 'fake'], true)) {
            config(['ai.driver' => $driver]);
        }

        $model = $settings->get('ai_model');
        if (is_string($model) && trim($model) !== '') {
            config(['ai.model' => trim($model)]);
        }

        $apiKey = $settings->get('openai_api_key');
        if (is_string($apiKey) && trim($apiKey) !== '') {
            config(['ai.openai.api_key' => trim($apiKey)]);
        }

        $baseUrl = $settings->get('openai_base_url');
        if (is_string($baseUrl) && trim($baseUrl) !== '') {
            config(['ai.openai.base_url' => trim($baseUrl)]);
        }

        $temperature = $settings->get('ai_temperature');
        if (is_numeric($temperature)) {
            config(['ai.temperature' => max(0.0, min(1.0, (float) $temperature))]);
        }

        $instructions = $settings->get('ai_enrichment_instructions');
        if (is_string($instructions)) {
            config(['ai.enrichment_instructions' => trim($instructions)]);
        }
    }

    private function applyScreenshots(Settings $settings): void
    {
        $enabled = $settings->get('screenshot_enabled');
        if ($enabled !== null) {
            config(['screenshots.driver' => $enabled ? 'http' : 'null']);
        }

        $provider = $settings->get('screenshot_provider');
        if (is_string($provider) && in_array($provider, ['auto', 'apiflash', 'screenshotone', 'microlink', 'playwright'], true)) {
            config(['screenshots.provider' => $provider]);
        }

        $apiKey = $settings->get('screenshot_api_key');
        if (is_string($apiKey) && trim($apiKey) !== '') {
            config(['screenshots.api_key' => trim($apiKey)]);
        }

        $serviceUrl = $settings->get('screenshot_service_url');
        if (is_string($serviceUrl) && trim($serviceUrl) !== '') {
            config(['screenshots.service_url' => trim($serviceUrl)]);
        }

        $token = $settings->get('screenshot_service_token');
        if (is_string($token) && trim($token) !== '') {
            config(['screenshots.token' => trim($token)]);
        }
    }
}
