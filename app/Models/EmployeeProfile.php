<?php

namespace App\Models;

use App\Enums\RelationKind;
use Database\Factories\EmployeeProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * The HR record an employee keeps themselves.
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string|null $other_names
 * @property string|null $title
 * @property string|null $gender
 * @property Carbon|null $date_of_birth
 * @property string|null $place_of_birth
 * @property string|null $marital_status
 * @property string|null $mothers_maiden_name
 * @property string|null $avatar_path
 * @property string|null $attendance_id
 * @property string|null $spouse_name
 * @property string|null $spouse_phone
 * @property int|null $number_of_kids
 * @property string|null $blood_group
 * @property string|null $genotype
 * @property string|null $allergies
 * @property string|null $medical_history
 * @property string|null $religion
 * @property string|null $national_id_number
 * @property string|null $country_of_origin
 * @property string|null $state_of_origin
 * @property string|null $local_government
 * @property string|null $alternate_phone
 * @property string|null $alternate_email
 * @property string|null $bank_name
 * @property string|null $bank_code
 * @property string|null $account_number
 * @property string|null $account_name
 * @property string|null $bvn
 * @property string|null $swift_code
 * @property string|null $sort_code
 * @property string|null $annual_rent
 * @property string|null $rsa_number
 * @property string|null $pfa_name
 * @property string|null $tax_identification_number
 * @property string|null $nhf_number
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read User $user
 */
#[Fillable([
    'first_name',
    'last_name',
    'other_names',
    'title',
    'gender',
    'date_of_birth',
    'place_of_birth',
    'marital_status',
    'mothers_maiden_name',
    'avatar_path',
    'attendance_id',
    'spouse_name',
    'spouse_phone',
    'number_of_kids',
    'blood_group',
    'genotype',
    'allergies',
    'medical_history',
    'religion',
    'national_id_number',
    'country_of_origin',
    'state_of_origin',
    'local_government',
    'alternate_phone',
    'alternate_email',
    'bank_name',
    'bank_code',
    'account_number',
    'account_name',
    'bvn',
    'swift_code',
    'sort_code',
    'annual_rent',
    'rsa_number',
    'pfa_name',
    'tax_identification_number',
    'nhf_number',
    'completed_at',
])]
class EmployeeProfile extends Model
{
    /** @use HasFactory<EmployeeProfileFactory> */
    use HasFactory;

    use SoftDeletes;

    /**
     * The "About you" fields someone has to fill in before the app will let
     * them past the profile page. With the phone number, a home address, a
     * next of kin and the bank details below, it is the record the people
     * team needs for HR, payroll and an emergency call-out. Staff ID, pension
     * and tax, and anything that only applies to some people stay optional.
     *
     * @var list<string>
     */
    public const REQUIRED = [
        'first_name',
        'last_name',
        'gender',
        'date_of_birth',
        'title',
        'marital_status',
        'place_of_birth',
        'religion',
        'national_id_number',
        'country_of_origin',
        'state_of_origin',
        'local_government',
    ];

    /**
     * The bank details payroll needs. The account name is typed by the member
     * of staff, exactly as their bank has it.
     *
     * @var list<string>
     */
    public const REQUIRED_BANK = [
        'bank_name',
        'account_number',
        'account_name',
        'bvn',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'number_of_kids' => 'integer',
            'annual_rent' => 'decimal:2',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Everything required is on file: the "About you" fields, the phone and a
     * home address, a next of kin, and the bank details.
     */
    public function isComplete(): bool
    {
        return $this->missingFields() === [];
    }

    /**
     * Which of the three setup steps are finished, so the guided setup can
     * walk someone through them in order and stop them skipping ahead.
     *
     * @return array{profile: bool, family: bool, bank: bool}
     */
    public function stepsComplete(): array
    {
        $missing = $this->missingFields();

        return [
            'profile' => array_intersect($missing, [...self::REQUIRED, 'phone', 'address']) === [],
            'family' => ! in_array('next_of_kin', $missing, true),
            'bank' => array_intersect($missing, self::REQUIRED_BANK) === [],
        ];
    }

    /**
     * The fields still outstanding, so the page can say what is missing rather
     * than just refusing to let go. The phone number, addresses and family
     * live off this record, on the user, so they are checked there.
     *
     * @return array<int, string>
     */
    public function missingFields(): array
    {
        $blank = fn (string $field): bool => blank($this->{$field});

        $missing = array_values(array_filter(self::REQUIRED, $blank));

        if (blank($this->user->phone)) {
            $missing[] = 'phone';
        }

        if (! $this->user->addresses()->exists()) {
            $missing[] = 'address';
        }

        if (! $this->user->relations()->where('kind', RelationKind::NextOfKin)->exists()) {
            $missing[] = 'next_of_kin';
        }

        return [...$missing, ...array_values(array_filter(self::REQUIRED_BANK, $blank))];
    }

    /**
     * The display name users.name should carry, built from the parts the
     * employee gave. Other names sit in the middle where they belong.
     */
    public function displayName(): ?string
    {
        $name = trim(implode(' ', array_filter([
            $this->first_name,
            $this->other_names,
            $this->last_name,
        ])));

        return $name === '' ? null : $name;
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path === null
            ? null
            : Storage::disk('public')->url($this->avatar_path);
    }
}
