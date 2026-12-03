<?php

namespace App\Services;

use App\Models\ContactMessageModel;
use RuntimeException;
use Throwable;

/**
 * Handles contact-form enquiries.
 *
 * Every enquiry is stored in the database first. Emailing the site owner and
 * sending the visitor an acknowledgement are optional extras controlled from
 * Admin → Email settings; a mail failure never loses an enquiry.
 */
class ContactService
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly MailService $mail,
        private readonly ContactMessageModel $messages,
    ) {
    }

    /**
     * The public support address shown on the Contact page, if one is set.
     */
    public function supportEmail(): ?string
    {
        return self::validEmail((string) $this->settings->get('support_email'));
    }

    /**
     * Where enquiry notifications go: the dedicated address, else the support email.
     */
    public function notificationRecipient(): ?string
    {
        return self::validEmail((string) $this->settings->get('contact_notify_email')) ?? $this->supportEmail();
    }

    public function notificationsEnabled(): bool
    {
        return $this->settings->get('contact_notify') === '1';
    }

    public function autoReplyEnabled(): bool
    {
        return $this->settings->get('contact_autoreply') === '1';
    }

    /**
     * Stores an enquiry, then attempts the configured emails.
     *
     * @param array{name: string, email: string, subject: string, message: string} $data Validated input
     *
     * @return int The new enquiry ID
     *
     * @throws RuntimeException When the enquiry could not be stored
     */
    public function submit(array $data, ?int $userId, string $ipAddress): int
    {
        $row = [
            'name'                => mb_substr(MailService::singleLine($data['name']), 0, 100),
            'email'               => strtolower(trim($data['email'])),
            'subject'             => mb_substr(MailService::singleLine($data['subject']), 0, 150),
            'message'             => trim($data['message']),
            'status'              => ContactMessageModel::STATUS_NEW,
            'notification_status' => ContactMessageModel::NOTIFY_SKIPPED,
            'user_id'             => $userId,
            'ip_address'          => mb_substr($ipAddress, 0, 45),
        ];

        $id = $this->messages->insert($row, true);

        if (! is_int($id) && ! ctype_digit((string) $id)) {
            throw new RuntimeException('The enquiry could not be saved.');
        }

        $id = (int) $id;

        $this->messages->update($id, ['notification_status' => $this->notifyOwner($id, $row)]);

        if ($this->autoReplyEnabled()) {
            $this->acknowledge($row);
        }

        return $id;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return string One of ContactMessageModel::NOTIFY_*
     */
    private function notifyOwner(int $id, array $row): string
    {
        $to = $this->notificationRecipient();

        if (! $this->notificationsEnabled() || $to === null || ! $this->mail->isConfigured()) {
            return ContactMessageModel::NOTIFY_SKIPPED;
        }

        $siteName = (string) $this->settings->get('site_name');
        $subject  = (string) $row['subject'] !== '' ? (string) $row['subject'] : 'Website enquiry';

        try {
            $this->mail->sendText(
                $to,
                "[{$siteName}] {$subject}",
                "New message from the {$siteName} contact form.\n\n"
                . "Name: {$row['name']}\n"
                . "Email: {$row['email']}\n"
                . "Subject: {$subject}\n\n"
                . $row['message'] . "\n\n"
                . "View in admin: " . url_to('admin.enquiries.show', $id) . "\n",
                [(string) $row['email'], (string) $row['name']]
            );
        } catch (Throwable $e) {
            return ContactMessageModel::NOTIFY_FAILED;
        }

        return ContactMessageModel::NOTIFY_SENT;
    }

    /**
     * Confirms receipt to the visitor. Failures are logged by MailService and otherwise ignored.
     *
     * @param array<string, mixed> $row
     */
    private function acknowledge(array $row): void
    {
        if (! $this->mail->isConfigured()) {
            return;
        }

        $siteName = (string) $this->settings->get('site_name');
        $replyTo  = $this->supportEmail();

        try {
            $this->mail->sendText(
                (string) $row['email'],
                "We received your message — {$siteName}",
                "Hello {$row['name']},\n\n"
                . "Thank you for contacting {$siteName}. We have received your message and will get back to you soon.\n\n"
                . "Your message:\n" . $row['message'] . "\n\n"
                . "— {$siteName}\n",
                $replyTo !== null ? [$replyTo, $siteName] : null
            );
        } catch (Throwable $e) {
            // Already logged; the visitor's enquiry is stored either way.
        }
    }

    private static function validEmail(string $value): ?string
    {
        $value = trim($value);

        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? $value : null;
    }
}
