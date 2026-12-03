/**
 * Plain names for the profile items the server reports as still missing, so
 * the profile pages can say exactly what is owed rather than just refusing to
 * let anybody past.
 */
const labels: Record<string, string> = {
    first_name: 'first name',
    last_name: 'last name',
    gender: 'gender',
    date_of_birth: 'date of birth',
    title: 'title',
    marital_status: 'marital status',
    place_of_birth: 'place of birth',
    religion: 'religion',
    national_id_number: 'NIN',
    country_of_origin: 'country of origin',
    state_of_origin: 'state of origin',
    local_government: 'local government',
    phone: 'phone number',
    address: 'a home address',
    next_of_kin: 'a next of kin',
    bank_name: 'bank',
    account_number: 'account number',
    account_name: 'account name',
    bvn: 'BVN',
};

export function missingLabel(field: string): string {
    return labels[field] ?? field.replaceAll('_', ' ');
}

/** "a, b and c" */
export function describeMissing(fields: string[]): string {
    const names = fields.map(missingLabel);

    if (names.length <= 1) {
        return names.join('');
    }

    return `${names.slice(0, -1).join(', ')} and ${names[names.length - 1]}`;
}
