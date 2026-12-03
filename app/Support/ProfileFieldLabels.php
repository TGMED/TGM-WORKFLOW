<?php

namespace App\Support;

/**
 * Plain names for the fields on somebody's HR record, for telling them what
 * was changed. The frontend keeps its own copy in lib/profileFields.ts.
 */
class ProfileFieldLabels
{
    protected const LABELS = [
        'employee_id' => 'Staff ID',
        'attendance_id' => 'Attendance ID',
        'title' => 'Title',
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'other_names' => 'Other names',
        'gender' => 'Gender',
        'date_of_birth' => 'Date of birth',
        'place_of_birth' => 'Place of birth',
        'marital_status' => 'Marital status',
        'mothers_maiden_name' => "Mother's maiden name",
        'spouse_name' => 'Spouse name',
        'spouse_phone' => 'Spouse phone',
        'number_of_kids' => 'Number of children',
        'blood_group' => 'Blood group',
        'genotype' => 'Genotype',
        'religion' => 'Religion',
        'allergies' => 'Allergies',
        'medical_history' => 'Medical history',
        'national_id_number' => 'National ID number (NIN)',
        'country_of_origin' => 'Country of origin',
        'state_of_origin' => 'State of origin',
        'local_government' => 'Local government',
        'phone' => 'Phone number',
        'alternate_phone' => 'Alternate phone',
        'alternate_email' => 'Alternate email',
        'bank_name' => 'Bank',
        'bank_code' => 'Bank',
        'account_number' => 'Account number',
        'account_name' => 'Account name',
        'bvn' => 'BVN',
        'swift_code' => 'SWIFT code',
        'sort_code' => 'Sort code',
        'annual_rent' => 'Annual rent',
        'rsa_number' => 'RSA number',
        'pfa_name' => 'Pension administrator (PFA)',
        'tax_identification_number' => 'Tax ID (TIN)',
        'nhf_number' => 'NHF number',
        // Family members and addresses.
        'kind' => 'Type',
        'name' => 'Name',
        'relationship' => 'Relationship',
        'email' => 'Email',
        'occupation' => 'Occupation',
        'address' => 'Address',
        'label' => 'Address type',
        'street' => 'Street',
        'city' => 'City',
        'state' => 'State',
        'country' => 'Country',
        'postal_code' => 'Postal code',
    ];

    /**
     * The names of the fields given, once each, in the order given. Anything
     * without a name here is bookkeeping (timestamps and the like) and left
     * out.
     *
     * @param  array<int, string>  $fields
     * @return array<int, string>
     */
    public static function for(array $fields): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn (string $field): ?string => self::LABELS[$field] ?? null,
            $fields,
        ))));
    }
}
