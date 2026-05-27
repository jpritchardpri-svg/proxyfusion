<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Input validation helpers.
 */
final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $rules
     * @return array<string, mixed>
     */
    public function validate(array $data, array $rules): array
    {
        $this->errors = [];
        $validated = [];

        foreach ($rules as $field => $ruleString) {
            $value = $data[$field] ?? null;
            $rulesList = explode('|', $ruleString);

            foreach ($rulesList as $rule) {
                if ($rule === 'required') {
                    if ($value === null || (is_string($value) && trim($value) === '')) {
                        $this->errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' is required.';
                        continue 2;
                    }
                }

                if ($rule === 'string' && $value !== null && !is_string($value)) {
                    $this->errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' must be a string.';
                    continue 2;
                }

                if (str_starts_with($rule, 'max:')) {
                    $max = (int) substr($rule, 4);
                    if (is_string($value) && mb_strlen($value) > $max) {
                        $this->errors[$field] = ucfirst(str_replace('_', ' ', $field)) . " must not exceed {$max} characters.";
                        continue 2;
                    }
                }

                if (str_starts_with($rule, 'min:')) {
                    $min = (int) substr($rule, 4);
                    if (is_string($value) && mb_strlen($value) < $min) {
                        $this->errors[$field] = ucfirst(str_replace('_', ' ', $field)) . " must be at least {$min} characters.";
                        continue 2;
                    }
                }

                if ($rule === 'integer') {
                    if ($value !== null && filter_var($value, FILTER_VALIDATE_INT) === false) {
                        $this->errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' must be an integer.';
                        continue 2;
                    }
                    $value = $value !== null ? (int) $value : null;
                }

                if ($rule === 'boolean') {
                    $value = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($value === null) {
                        $this->errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' must be true or false.';
                        continue 2;
                    }
                }

                if ($rule === 'username') {
                    if (is_string($value) && !preg_match('/^[a-zA-Z0-9_.-]{1,64}$/', $value)) {
                        $this->errors[$field] = 'Username may only contain letters, numbers, underscore, dot, and hyphen.';
                        continue 2;
                    }
                }

                if ($rule === 'host') {
                    if (is_string($value) && !filter_var($value, FILTER_VALIDATE_IP) && !preg_match('/^[a-zA-Z0-9.-]{1,253}$/', $value)) {
                        $this->errors[$field] = 'Invalid host address.';
                        continue 2;
                    }
                }

                if ($rule === 'port') {
                    $port = filter_var($value, FILTER_VALIDATE_INT);
                    if ($port === false || $port < 1 || $port > 65535) {
                        $this->errors[$field] = 'Port must be between 1 and 65535.';
                        continue 2;
                    }
                    $value = $port;
                }
            }

            if (!isset($this->errors[$field])) {
                $validated[$field] = $value;
            }
        }

        return $validated;
    }

    /**
     * @return array<string, string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }
}
