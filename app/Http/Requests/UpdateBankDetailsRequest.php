<?php

namespace App\Http\Requests;

use App\Support\BankOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The Bank Account tab. The bank, account number, account name and BVN are
 * required: payroll cannot pay anybody without them, and the profile gate
 * holds staff until they are on file. Pension, tax and the rest are optional.
 *
 * The account name is typed by the member of staff, exactly as it appears on
 * their bank account. It is not looked up from the bank.
 */
class UpdateBankDetailsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // A Paystack bank code, or a bank name from the built-in list
            // when Paystack's list cannot be had.
            'bank_code' => ['required', 'string', Rule::in(app(BankOptions::class)->values())],
            // A NUBAN, which is the only kind of number a Nigerian bank issues.
            'account_number' => ['required', 'digits:10'],
            'account_name' => ['required', 'string', 'max:120'],
            'bvn' => ['required', 'digits:11'],
            'swift_code' => ['nullable', 'string', 'max:20'],
            'sort_code' => ['nullable', 'string', 'max:20'],
            'annual_rent' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],

            'rsa_number' => ['nullable', 'string', 'max:30'],
            'pfa_name' => ['nullable', 'string', Rule::in(config('profile.pension_administrators'))],

            'tax_identification_number' => ['nullable', 'string', 'max:30'],
            'nhf_number' => ['nullable', 'string', 'max:30'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'bank_code' => 'bank',
            'bvn' => 'BVN',
            'rsa_number' => 'RSA number',
            'pfa_name' => 'PFA',
            'tax_identification_number' => 'tax identification number',
            'nhf_number' => 'NHF number',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'bank_code.required' => 'Pick your bank.',
            'bank_code.in' => 'Pick a bank from the list.',
            'account_number.required' => 'Give your account number at this bank.',
            'account_number.digits' => 'An account number is 10 digits, numbers only.',
            'account_name.required' => 'Give the name on the account, exactly as your bank has it.',
            'bvn.required' => 'Give your BVN. It is 11 digits.',
            'bvn.digits' => 'A BVN is exactly 11 digits.',
            'pfa_name.in' => 'Pick a pension administrator from the list.',
        ];
    }

    /**
     * What goes onto the profile row: the form as validated, with the bank
     * picked turned into its code and name.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return [
            ...$this->validated(),
            ...app(BankOptions::class)->resolve($this->validated('bank_code')),
            'account_name' => trim((string) $this->validated('account_name')),
        ];
    }
}
