<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Services\MailService;
use CodeIgniter\HTTP\RedirectResponse;
use Throwable;

/**
 * Admin → Email: outgoing mail (SMTP) and contact-form email options.
 */
class EmailSettingsController extends BaseController
{
    public function index(): string
    {
        $mail = service('siteMail');

        return $this->render('admin/email/index', [
            'pageTitle'    => 'Email settings',
            'pageSubtitle' => 'Outgoing email for password resets, enquiry alerts, and other messages.',
            'activeNav'    => 'email',
            'values'       => $this->settings->all(),
            'envLocked'    => $mail->usesEnvironment(),
            'configured'   => $mail->isConfigured(),
            'hasPassword'  => $this->settings->hasSecret('smtp_password'),
            'canEncrypt'   => $this->settings->canEncryptSecrets(),
            'protocols'    => MailService::PROTOCOLS,
            'encryptions'  => MailService::ENCRYPTIONS,
            'testTo'       => (string) ($this->auth->user()['email'] ?? ''),
        ]);
    }

    public function update(): RedirectResponse
    {
        $formUrl = url_to('admin.email');
        $mail    = service('siteMail');
        $raw     = (array) $this->request->getPost();
        $text    = static fn (string $key): string => is_string($raw[$key] ?? null) ? trim($raw[$key]) : '';
        $flag    = static fn (string $key): string => ($raw[$key] ?? '0') === '1' ? '1' : '0';

        $post = [
            'contact_notify'       => $flag('contact_notify'),
            'contact_notify_email' => $text('contact_notify_email'),
            'contact_autoreply'    => $flag('contact_autoreply'),
        ];

        $emailRules = [
            'contact_notify'       => ['label' => 'Email me new enquiries', 'rules' => 'required|in_list[0,1]'],
            'contact_notify_email' => ['label' => 'Notification email', 'rules' => 'permit_empty|valid_email|max_length[191]'],
            'contact_autoreply'    => ['label' => 'Auto-reply', 'rules' => 'required|in_list[0,1]'],
        ];

        $smtpInput = '';
        $clearPass = false;
        $rules     = $emailRules;

        // When .env defines the sender, the saved SMTP fields would be ignored, so they stay untouched.
        if (! $mail->usesEnvironment()) {
            $post += [
                'mail_protocol'   => strtolower($text('mail_protocol')),
                'mail_from_email' => $text('mail_from_email'),
                'mail_from_name'  => $text('mail_from_name'),
                'smtp_host'       => $text('smtp_host'),
                'smtp_port'       => $text('smtp_port'),
                'smtp_username'   => $text('smtp_username'),
                'smtp_encryption' => strtolower($text('smtp_encryption')),
            ];

            $smtpInput = is_string($raw['smtp_password'] ?? null) ? (string) $raw['smtp_password'] : '';
            $clearPass = ($raw['clear_smtp_password'] ?? '0') === '1';

            $singleLine = 'regex_match[/^[^\r\n]*$/]';
            $rules     += [
                'mail_protocol'   => ['label' => 'Send method', 'rules' => 'required|in_list[' . implode(',', array_keys(MailService::PROTOCOLS)) . ']'],
                'mail_from_email' => ['label' => 'From email', 'rules' => 'permit_empty|valid_email|max_length[191]'],
                'mail_from_name'  => ['label' => 'From name', 'rules' => "permit_empty|string|max_length[100]|{$singleLine}"],
                'smtp_host'       => [
                    'label'  => 'SMTP host',
                    'rules'  => 'permit_empty|max_length[255]|regex_match[/^[A-Za-z0-9]([A-Za-z0-9.\-]*[A-Za-z0-9])?$/]',
                    'errors' => ['regex_match' => 'Enter just the server name, e.g. smtp.gmail.com.'],
                ],
                'smtp_port'       => ['label' => 'SMTP port', 'rules' => 'permit_empty|is_natural_no_zero|less_than_equal_to[65535]'],
                'smtp_username'   => ['label' => 'SMTP username', 'rules' => "permit_empty|string|max_length[191]|{$singleLine}"],
                'smtp_encryption' => ['label' => 'Encryption', 'rules' => 'required|in_list[' . implode(',', array_keys(MailService::ENCRYPTIONS)) . ']'],
            ];
        }

        $errors = $this->validateData($post, $rules) ? [] : $this->validator->getErrors();

        if (! $mail->usesEnvironment()) {
            if ($post['mail_from_email'] !== '' && $post['mail_protocol'] === 'smtp' && $post['smtp_host'] === '' && ! isset($errors['smtp_host'])) {
                $errors['smtp_host'] = 'Enter the SMTP host, or switch the send method to PHP mail().';
            }

            if ($post['mail_protocol'] === 'smtp' && $post['smtp_port'] === '' && ! isset($errors['smtp_port'])) {
                $post['smtp_port'] = '587';
            }

            if (mb_strlen($smtpInput) > 200) {
                $errors['smtp_password'] = 'The SMTP password must be 200 characters or fewer.';
            }

            if (preg_match('/[\r\n]/', $smtpInput) === 1) {
                $errors['smtp_password'] = 'The SMTP password cannot contain line breaks.';
            }

            if ($smtpInput !== '' && ! $this->settings->canEncryptSecrets()) {
                $errors['smtp_password'] = 'Set encryption.key in .env before storing the SMTP password in the database.';
            }
        }

        if ($errors !== []) {
            return $this->redirectWithInput($formUrl, $errors);
        }

        $secrets = [];

        if ($smtpInput !== '') {
            $secrets['smtp_password'] = $smtpInput;
        } elseif ($clearPass) {
            $secrets['smtp_password'] = '';
        }

        try {
            $this->settings->save($post, null, $secrets);
        } catch (Throwable $e) {
            log_message('error', 'Saving email settings failed: {message}', ['message' => $e->getMessage()]);

            return $this->redirectWithInput($formUrl, [], 'Email settings could not be saved. Please try again.');
        }

        return redirect()->to($formUrl)->with('success', 'Email settings saved.');
    }

    public function test(): RedirectResponse
    {
        $formUrl = url_to('admin.email');
        $to      = trim((string) $this->request->getPost('test_to'));

        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false || strlen($to) > 191) {
            return redirect()->to($formUrl)->with('error', 'Enter a valid email address to send the test to.');
        }

        $mail = service('siteMail');

        if (! $mail->isConfigured()) {
            return redirect()->to($formUrl)->with('error', 'Save a From email and SMTP host first, then send a test.');
        }

        try {
            $mail->sendTest($to);
        } catch (Throwable $e) {
            return redirect()->to($formUrl)->with('error', 'The test email failed. ' . $e->getMessage());
        }

        return redirect()->to($formUrl)->with('success', 'Test email sent to ' . $to . '. Check the inbox (and spam folder).');
    }
}
