<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ProductionPreflight extends Command
{
    protected $signature = 'app:production-preflight';
    protected $description = 'Check critical environment configuration before deploying the school SaaS.';

    public function handle(): int
    {
        $this->failures = 0;
        $this->check('APP_ENV is production', config('app.env') === 'production', 'Set APP_ENV=production.');
        $this->check('APP_DEBUG is disabled', config('app.debug') === false, 'Set APP_DEBUG=false.');
        $this->check('APP_KEY is configured', filled(config('app.key')), 'Generate and configure a unique APP_KEY.');
        $this->check('APP_URL uses HTTPS', str_starts_with((string) config('app.url'), 'https://'), 'Set APP_URL to the final HTTPS domain.');
        $this->check('Database driver is PostgreSQL', config('database.default') === 'pgsql', 'Configure DB_CONNECTION=pgsql for production.');
        $this->check('Super Admin email is configured', filter_var((string) config('school_platform.admin_email'), FILTER_VALIDATE_EMAIL) !== false, 'Set SUPER_ADMIN_EMAIL to the intended platform administrator.');
        $this->check('Super Admin password is strong enough', mb_strlen((string) config('school_platform.admin_password')) >= 16, 'Set a unique SUPER_ADMIN_PASSWORD with at least 16 characters.');
        $this->check('Mail is not using the log driver', config('mail.default') !== 'log', 'Configure a real mail provider before relying on password reset and email notifications.');

        $smsEnabled = (bool) config('school_sms.enabled', false);
        if ($smsEnabled) {
            $endpoint = (string) config('school_sms.endpoint', '');
            $this->check('Enabled SMS gateway uses HTTPS', str_starts_with($endpoint, 'https://'), 'Set SCHOOL_SMS_ENDPOINT to the provider HTTPS API URL.');
            $this->check('Enabled SMS gateway has a token', filled(config('school_sms.token')), 'Set SCHOOL_SMS_TOKEN or disable SMS until credentials are ready.');
        } else {
            $this->line('<fg=yellow>WARN</> SMS delivery is disabled; this is safe until an SMS provider is configured.');
        }

        $this->line('');
        if ($this->failures > 0) {
            $this->error("Preflight failed with {$this->failures} critical configuration issue(s). Do not deploy until they are resolved.");
            return self::FAILURE;
        }

        $this->info('Critical configuration checks passed. This does not replace staging, migration, backup/restore, or browser verification.');
        return self::SUCCESS;
    }

    private function check(string $label, bool $passed, string $remedy): void
    {
        if ($passed) {
            $this->line("<fg=green>PASS</> {$label}");
            return;
        }

        $this->line("<fg=red>FAIL</> {$label} — {$remedy}");
        $this->failures++;
    }

    private int $failures = 0;
}
