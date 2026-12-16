<?php

namespace App\Domain\Admin\Services;

use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Applies persisted PlatformSettings (General, SMTP, Payment Gateway) to Laravel's
 * runtime config so notifications, email verification, branding, and Stripe billing
 * reflect admin changes without restarting workers or editing .env.
 */
class RuntimeConfig
{
    public function apply(?Settings $settings = null): void
    {
        try {
            if (! Schema::hasTable('platform_settings')) {
                return;
            }
        } catch (Throwable) {
            return;
        }

        $settings ??= app(Settings::class);

        $this->applyGeneral($settings);
        $this->applyMail($settings);
        $this->applyPayments($settings);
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
}
