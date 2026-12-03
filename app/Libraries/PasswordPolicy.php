<?php

namespace App\Libraries;

/**
 * Shared password validation rules for registration, reset, and profile changes.
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 8;

    /**
     * @return array{label: string, rules: list<string>, errors: array<string, string>}
     */
    public static function rules(string $label = 'Password'): array
    {
        return [
            'label'  => $label,
            'rules'  => [
                'required',
                'string',
                'min_length[' . self::MIN_LENGTH . ']',
                'max_length[128]',
                'regex_match[/^(?=.*[A-Za-z])(?=.*\d).+$/]',
            ],
            'errors' => [
                'regex_match' => '{field} must contain at least one letter and one number.',
            ],
        ];
    }
}
