<?php

namespace App\Support;

use App\Services\Paystack\PaystackClient;

/**
 * The banks a member of staff can pick from on their profile.
 *
 * Paystack's list is used when it can be had, keyed by the bank's code. When
 * it cannot (no key, Paystack down), the built-in list in config/profile.php
 * stands in, keyed by the bank's name, so the bank step, which is required,
 * never leaves anybody with an empty dropdown and no way through.
 */
class BankOptions
{
    public function __construct(protected PaystackClient $paystack) {}

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function options(): array
    {
        $banks = $this->paystack->banks();

        if ($banks !== []) {
            return array_map(
                fn (array $bank): array => ['value' => $bank['code'], 'label' => $bank['name']],
                $banks,
            );
        }

        return array_map(
            fn (string $name): array => ['value' => $name, 'label' => $name],
            $this->fallback(),
        );
    }

    /**
     * @return array<int, string>
     */
    public function values(): array
    {
        return array_column($this->options(), 'value');
    }

    /**
     * What a picked value means: a Paystack code with the bank's name, or a
     * name from the built-in list with no code.
     *
     * @return array{bank_code: string|null, bank_name: string|null}
     */
    public function resolve(?string $value): array
    {
        if ($value === null || $value === '') {
            return ['bank_code' => null, 'bank_name' => null];
        }

        $name = $this->paystack->bankName($value);

        if ($name !== null) {
            return ['bank_code' => $value, 'bank_name' => $name];
        }

        return in_array($value, $this->fallback(), true)
            ? ['bank_code' => null, 'bank_name' => $value]
            : ['bank_code' => null, 'bank_name' => null];
    }

    /**
     * The option a saved record should start from: its code where the list is
     * Paystack's, matching an older name-only row to a code where it can, and
     * the name itself where the built-in list is showing.
     */
    public function selected(?string $code, ?string $name): ?string
    {
        $options = $this->options();
        $values = array_column($options, 'value');

        if ($code !== null && in_array($code, $values, true)) {
            return $code;
        }

        if ($name === null) {
            return null;
        }

        $wanted = mb_strtolower(trim($name));

        foreach ($options as $option) {
            if (mb_strtolower($option['label']) === $wanted) {
                return $option['value'];
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    protected function fallback(): array
    {
        /** @var array<int, string> $banks */
        $banks = config('profile.banks', []);

        return $banks;
    }
}
