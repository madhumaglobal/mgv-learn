<?php

namespace App\Services;

use CodeIgniter\Email\Email;
use Config\Email as EmailConfig;
use RuntimeException;

/**
 * Outgoing email for the whole site (password resets, contact notifications, test mail).
 *
 * Settings source, in order of precedence:
 *  1. `email.*` values in .env (when a sender is configured there, they are used as-is)
 *  2. Admin → Email settings, stored in the database (SMTP password encrypted)
 *
 * The two sources are never mixed, so a half-filled admin form can never combine
 * with server-level credentials.
 */
class MailService
{
    public const PROTOCOLS = ['smtp' => 'SMTP server', 'mail' => 'PHP mail() (basic hosting)'];

    public const ENCRYPTIONS = ['tls' => 'TLS (STARTTLS, usually port 587)', 'ssl' => 'SSL (implicit, usually port 465)', 'none' => 'None (usually port 25)'];

    public function __construct(private readonly SettingsService $settings)
    {
    }

    /**
     * True when .env already defines a working sender, which then overrides the admin settings.
     */
    public function usesEnvironment(): bool
    {
        return self::isUsable(config(EmailConfig::class));
    }

    public function isConfigured(): bool
    {
        return self::isUsable($this->config());
    }

    /**
     * The effective mail configuration (a copy; the shared config is never modified).
     */
    public function config(): EmailConfig
    {
        $base = clone config(EmailConfig::class);

        if (self::isUsable($base)) {
            return $base;
        }

        $protocol = (string) $this->settings->get('mail_protocol', 'smtp');

        $base->fromEmail = trim((string) $this->settings->get('mail_from_email'));
        $base->fromName  = trim((string) $this->settings->get('mail_from_name'));
        $base->protocol  = $protocol === 'mail' ? 'mail' : 'smtp';

        if ($base->protocol === 'smtp') {
            $encryption = (string) $this->settings->get('smtp_encryption', 'tls');

            $base->SMTPHost    = trim((string) $this->settings->get('smtp_host'));
            $base->SMTPPort    = max(1, (int) $this->settings->get('smtp_port', '587'));
            $base->SMTPUser    = trim((string) $this->settings->get('smtp_username'));
            $base->SMTPPass    = $this->settings->secret('smtp_password');
            $base->SMTPCrypto  = in_array($encryption, ['tls', 'ssl'], true) ? $encryption : '';
            $base->SMTPTimeout = 15;
        }

        return $base;
    }

    public function fromEmail(): string
    {
        return trim($this->config()->fromEmail);
    }

    public function fromName(): string
    {
        $name = trim($this->config()->fromName);

        return $name !== '' ? $name : (string) $this->settings->get('site_name');
    }

    /**
     * A cleared Email instance with the sender already set.
     *
     * @throws RuntimeException When outgoing mail is not configured
     */
    public function newEmail(): Email
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Outgoing email is not configured.');
        }

        $config = $this->config();

        /** @var Email $email */
        $email = service('email', $config);
        $email->initialize($config); // The shared instance may hold an older configuration.
        $email->clear(true);
        $email->setFrom($config->fromEmail, $this->fromName());

        return $email;
    }

    /**
     * Sends a plain-text email.
     *
     * @param array{0: string, 1: string}|null $replyTo [address, name]
     *
     * @throws RuntimeException When mail is not configured or delivery fails
     */
    public function sendText(string $to, string $subject, string $body, ?array $replyTo = null): void
    {
        $email = $this->newEmail();
        $email->setTo($to);
        $email->setSubject(self::singleLine($subject));
        $email->setMailType('text');
        $email->setMessage($body);

        if ($replyTo !== null) {
            $email->setReplyTo($replyTo[0], self::singleLine($replyTo[1]));
        }

        $this->deliver($email, 'Email');
    }

    /**
     * Sends a short message so the admin can confirm the saved settings work.
     */
    public function sendTest(string $to): void
    {
        $siteName = (string) $this->settings->get('site_name');

        $this->sendText(
            $to,
            "[{$siteName}] Test email",
            "This is a test email from {$siteName}.\n\nIf you are reading this, your outgoing email settings work.\n"
        );
    }

    /**
     * Sends the prepared message, logging the server's reply (never credentials) on failure.
     *
     * @throws RuntimeException
     */
    public function deliver(Email $email, string $what): void
    {
        if (! $email->send(false)) {
            $debug = trim(strip_tags($email->printDebugger([])));

            log_message('error', '{what} could not be sent: {debug}', ['what' => $what, 'debug' => $debug]);

            throw new RuntimeException($what . ' could not be sent. ' . self::summarize($debug));
        }
    }

    /**
     * A sender is set and the chosen protocol has what it needs.
     */
    public static function isUsable(EmailConfig $config): bool
    {
        if (trim($config->fromEmail) === '') {
            return false;
        }

        return match ($config->protocol) {
            'smtp'     => trim($config->SMTPHost) !== '',
            'sendmail' => trim($config->mailPath) !== '',
            'mail'     => true,
            default    => false,
        };
    }

    public static function singleLine(string $value): string
    {
        return trim((string) preg_replace('/[\r\n\t]+/', ' ', $value));
    }

    /**
     * Keeps the last meaningful line of the mail server's reply for the admin screen.
     */
    private static function summarize(string $debug): string
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $debug) ?: []), static fn (string $line): bool => $line !== ''));
        $last  = $lines !== [] ? end($lines) : '';

        return mb_substr($last, 0, 240);
    }
}
