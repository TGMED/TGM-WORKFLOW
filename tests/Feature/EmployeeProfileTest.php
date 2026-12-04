<?php

namespace Tests\Feature;

use App\Enums\RelationKind;
use App\Models\EmployeeRelation;
use App\Models\Location;
use App\Models\User;
use App\Services\Paystack\PaystackClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EmployeeProfileTest extends TestCase
{
    use RefreshDatabase;

    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->location = Location::factory()->create();
    }

    private function staff(): User
    {
        return User::factory()->create(['location_id' => $this->location->id]);
    }

    /**
     * The fields a complete Profile tab submission carries.
     *
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'first_name' => 'Victor',
            'last_name' => 'Ugwu',
            'gender' => 'Male',
            'date_of_birth' => '1996-07-31',
            'title' => 'Mr',
            'marital_status' => 'Single',
            'place_of_birth' => 'Enugu',
            'religion' => 'Christianity',
            'national_id_number' => '12345678901',
            'country_of_origin' => 'NG',
            'state_of_origin' => 'Enugu State',
            'local_government' => 'Udi',
            'phone' => '+2349053003200',
            ...$overrides,
        ];
    }

    public function test_staff_can_reach_their_profile(): void
    {
        $this->actingAs($this->staff())->get('/profile')->assertOk();
    }

    public function test_saving_the_profile_splits_across_the_user_and_the_profile(): void
    {
        $staff = $this->staff();

        $this->actingAs($staff)
            ->put('/profile', $this->payload([
                'other_names' => 'Chinonso',
                'employee_id' => 'TGM/VU/251013',
                'genotype' => 'AS',
                'local_government' => 'Udi',
                'alternate_email' => 'spare@example.com',
            ]))
            ->assertRedirect();

        $staff->refresh();

        // The staff ID, phone and display name belong to the user record.
        $this->assertSame('TGM/VU/251013', $staff->employee_id);
        $this->assertSame('+2349053003200', $staff->phone);
        $this->assertSame('Victor Chinonso Ugwu', $staff->name);

        // Everything else belongs to the profile.
        $this->assertSame('Enugu State', $staff->profile->state_of_origin);
        $this->assertSame('AS', $staff->profile->genotype);
        $this->assertSame('spare@example.com', $staff->profile->alternate_email);
        $this->assertNotNull($staff->profile->completed_at);
    }

    public function test_the_sign_in_email_cannot_be_changed_here(): void
    {
        $staff = $this->staff();

        $this->actingAs($staff)
            ->put('/profile', $this->payload(['email' => 'someone.else@example.com']))
            ->assertRedirect();

        $this->assertNotSame('someone.else@example.com', $staff->refresh()->email);
    }

    public function test_the_staff_id_is_optional_but_has_to_be_unique(): void
    {
        $taken = $this->staff();
        $taken->update(['employee_id' => 'TGM/001']);

        $staff = $this->staff();

        $this->actingAs($staff)
            ->put('/profile', $this->payload(['employee_id' => null]))
            ->assertSessionHasNoErrors();

        $this->actingAs($staff)
            ->put('/profile', $this->payload(['employee_id' => 'TGM/001']))
            ->assertSessionHasErrors('employee_id');
    }

    public function test_the_required_fields_are_enforced(): void
    {
        $this->actingAs($this->staff())
            ->put('/profile', [
                'first_name' => 'Victor',
                'place_of_birth' => 'Lagos',
            ])
            ->assertSessionHasErrors([
                'last_name', 'gender', 'date_of_birth',
                'country_of_origin', 'state_of_origin', 'phone',
            ]);
    }

    public function test_a_pick_list_only_takes_values_from_its_list(): void
    {
        $this->actingAs($this->staff())
            ->put('/profile', $this->payload([
                'gender' => 'Martian',
                'country_of_origin' => 'ZZ',
                'genotype' => 'ZZ',
            ]))
            ->assertSessionHasErrors(['gender', 'country_of_origin', 'genotype']);
    }

    /**
     * The gate.
     */
    public function test_an_unfinished_profile_is_sent_to_the_guided_setup(): void
    {
        $staff = User::factory()->withoutProfile()->create([
            'location_id' => $this->location->id,
        ]);

        $this->actingAs($staff)->get('/dashboard')->assertRedirect('/profile/setup');
        $this->actingAs($staff)->get('/leave')->assertRedirect('/profile/setup');
        $this->actingAs($staff)->get('/attendance')->assertRedirect('/profile/setup');
    }

    /**
     * The whole point of the gate: someone signing in with an unfinished
     * record ends up on the profile page rather than the dashboard.
     */
    public function test_signing_in_with_an_unfinished_profile_lands_on_the_setup(): void
    {
        $staff = User::factory()->withoutProfile()->create([
            'location_id' => $this->location->id,
            'email' => 'victor@example.com',
        ]);

        $this->post('/login', [
            'email' => 'victor@example.com',
            'password' => 'password',
        ])->assertRedirect('/dashboard');

        // The hop the browser makes next is where the gate turns them around.
        $this->get('/dashboard')->assertRedirect('/profile/setup');
        $this->get('/profile')->assertOk();

        $this->assertAuthenticatedAs($staff);
    }

    public function test_signing_in_with_a_finished_profile_goes_straight_through(): void
    {
        User::factory()->create([
            'location_id' => $this->location->id,
            'email' => 'done@example.com',
        ]);

        $this->post('/login', [
            'email' => 'done@example.com',
            'password' => 'password',
        ])->assertRedirect('/dashboard');

        $this->get('/dashboard')->assertOk();
    }

    public function test_an_unfinished_profile_cannot_write_anywhere_else(): void
    {
        $staff = User::factory()->incompleteProfile()->create([
            'location_id' => $this->location->id,
        ]);

        $this->actingAs($staff)->post('/clock/in')->assertForbidden();
    }

    public function test_the_account_name_lookup_works_while_the_profile_is_unfinished(): void
    {
        $this->fakeAccountLookup('UGWU VICTOR CHIDI');

        $staff = User::factory()->incompleteProfile()->create([
            'location_id' => $this->location->id,
        ]);

        // The bank details are part of what has to be finished, so the lookup
        // that fills the account name in cannot be behind the same gate.
        $this->actingAs($staff)
            ->postJson('/bank-accounts/resolve', ['bank_code' => '058', 'account_number' => '0123456789'])
            ->assertOk()
            ->assertJsonPath('account_name', 'UGWU VICTOR CHIDI');
    }

    public function test_the_profile_and_password_pages_stay_reachable_while_it_is_unfinished(): void
    {
        $staff = User::factory()->withoutProfile()->create([
            'location_id' => $this->location->id,
        ]);

        $this->actingAs($staff)->get('/profile')->assertOk();
        $this->actingAs($staff)->get('/settings/password')->assertOk();
        $this->actingAs($staff)->post('/logout')->assertRedirect('/login');
    }

    public function test_finishing_every_step_opens_the_rest_of_the_app(): void
    {
        $this->fakeAccountLookup('UGWU VICTOR CHIDI');

        $staff = User::factory()->withoutProfile()->create([
            'location_id' => $this->location->id,
        ]);

        $this->actingAs($staff)->get('/dashboard')->assertRedirect('/profile/setup');

        // About you alone is not enough any more: the bank details are owed.
        $this->actingAs($staff)->put('/profile', $this->payload());
        $this->actingAs($staff->refresh())->get('/dashboard')->assertRedirect('/profile/setup');

        $this->actingAs($staff)->put('/profile/bank', [
            'bank_code' => '058',
            'account_number' => '0123456789',
            'account_name' => 'Ugwu Victor Chidi',
            'bvn' => '12345678901',
        ])->assertSessionHasNoErrors();

        $this->actingAs($staff->refresh())->get('/dashboard')->assertOk();
    }

    public function test_someone_let_in_under_the_old_rules_is_stopped_for_the_new_fields(): void
    {
        $staff = $this->staff();
        $staff->profile->update(['place_of_birth' => null, 'account_name' => null]);

        $this->actingAs($staff->refresh())->get('/dashboard')->assertRedirect('/profile/setup');

        $this->actingAs($staff)->get('/profile/setup')
            ->assertInertia(fn ($page) => $page
                ->where('is_complete', false)
                ->where('steps_complete.profile', false)
                ->where('steps_complete.family', true)
                ->where('steps_complete.bank', false)
                ->where('missing_fields', fn (Collection $missing): bool => $missing->contains('place_of_birth')
                    && $missing->contains('account_name')));
    }

    public function test_the_nin_and_bvn_are_optional(): void
    {
        $staff = $this->staff();
        $staff->profile->update(['national_id_number' => null, 'bvn' => null]);

        // A record without either is still complete, so nobody is held back.
        $this->assertTrue($staff->refresh()->hasCompleteProfile());
        $this->actingAs($staff)->get('/dashboard')->assertOk();

        // And both forms save with them left blank.
        $this->actingAs($staff)
            ->put('/profile', $this->payload(['national_id_number' => null]))
            ->assertSessionHasNoErrors();

        $this->actingAs($staff)
            ->put('/profile/bank', [
                'bank_code' => '058',
                'account_number' => '0123456789',
                'account_name' => 'Ugwu Victor Chidi',
                'bvn' => null,
            ])
            ->assertSessionHasNoErrors();

        $this->assertNull($staff->refresh()->profile->bvn);
        $this->assertNull($staff->profile->national_id_number);
    }

    public function test_a_missing_next_of_kin_or_address_holds_someone_back(): void
    {
        $staff = $this->staff();
        $staff->relations()->delete();

        $this->actingAs($staff)->get('/dashboard')->assertRedirect('/profile/setup');

        $other = $this->staff();
        $other->addresses()->delete();

        $this->actingAs($other)->get('/dashboard')->assertRedirect('/profile/setup');
    }

    public function test_a_missing_phone_number_alone_holds_someone_back(): void
    {
        $staff = User::factory()->create([
            'location_id' => $this->location->id,
            'phone' => null,
        ]);

        $this->actingAs($staff)->get('/dashboard')->assertRedirect('/profile/setup');
    }

    /**
     * Admins run the system rather than appear on the payroll, so they have no
     * HR record to keep and nothing to be held back for.
     */
    public function test_super_admins_are_not_gated(): void
    {
        $admin = User::factory()->superAdmin()->withoutProfile()->create();

        $this->actingAs($admin)->get('/dashboard')->assertOk();
        $this->actingAs($admin)->get('/admin/staff')->assertOk();
    }

    /**
     * The Bank Account tab.
     */
    public function test_bank_details_are_required_and_save(): void
    {
        $staff = $this->staff();

        $this->actingAs($staff)->put('/profile/bank', [])
            ->assertSessionHasErrors(['bank_code', 'account_number', 'account_name'])
            ->assertSessionDoesntHaveErrors('bvn');

        $this->actingAs($staff)
            ->put('/profile/bank', [
                'bank_code' => '057',
                'account_number' => '1234567890',
                'account_name' => 'Ugwu Victor Chidi',
                'bvn' => '12345678901',
                'rsa_number' => 'PEN100200300',
                'nhf_number' => 'NHF/44',
            ])
            ->assertSessionHasNoErrors();

        $profile = $staff->refresh()->profile;

        $this->assertSame('Zenith Bank', $profile->bank_name);
        $this->assertSame('057', $profile->bank_code);
        $this->assertSame('1234567890', $profile->account_number);
        $this->assertSame('NHF/44', $profile->nhf_number);
    }

    public function test_the_account_name_is_what_the_staff_member_types(): void
    {
        $staff = $this->staff();

        $this->actingAs($staff)
            ->put('/profile/bank', [
                'bank_code' => '058',
                'account_number' => '0123456789',
                'account_name' => '  Ugwu Victor Chidi ',
                'bvn' => '12345678901',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Ugwu Victor Chidi', $staff->refresh()->profile->account_name);

        // Nothing is looked up at the bank: only the bank list was asked for.
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/bank/resolve'));
    }

    public function test_an_account_number_needs_its_bank(): void
    {
        $this->actingAs($this->staff())
            ->put('/profile/bank', ['account_number' => '0123456789'])
            ->assertSessionHasErrors('bank_code');
    }

    public function test_the_built_in_bank_list_stands_in_when_paystack_cannot_be_reached(): void
    {
        $this->partialMock(PaystackClient::class, fn ($mock) => $mock->shouldReceive('banks')->andReturn([]));

        $staff = $this->staff();

        $this->actingAs($staff)->get('/profile/setup?step=bank')
            ->assertInertia(fn ($page) => $page
                ->where('options.banks', fn (Collection $banks): bool => $banks->contains('value', 'Access Bank')));

        $this->actingAs($staff)
            ->put('/profile/bank', [
                'bank_code' => 'Access Bank',
                'account_number' => '0123456789',
                'account_name' => 'Ugwu Victor Chidi',
                'bvn' => '12345678901',
            ])
            ->assertSessionHasNoErrors();

        $profile = $staff->refresh()->profile;

        $this->assertSame('Access Bank', $profile->bank_name);
        $this->assertNull($profile->bank_code);
    }

    public function test_the_form_can_look_an_account_up_as_it_is_typed(): void
    {
        $this->fakeAccountLookup('UGWU VICTOR CHIDI');

        $this->actingAs($this->staff())
            ->postJson('/bank-accounts/resolve', ['bank_code' => '058', 'account_number' => '0123456789'])
            ->assertOk()
            ->assertJson(['account_name' => 'UGWU VICTOR CHIDI']);
    }

    public function test_the_lookup_says_plainly_when_the_bank_does_not_know_the_account(): void
    {
        $this->fakeAccountLookup(null);

        $this->actingAs($this->staff())
            ->postJson('/bank-accounts/resolve', ['bank_code' => '058', 'account_number' => '0123456789'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'That account number was not found at this bank. Check both and try again.');
    }

    public function test_the_lookup_says_so_when_paystack_is_rate_limiting(): void
    {
        Http::fake([
            'api.paystack.co/bank/resolve*' => Http::response(['status' => false, 'message' => 'Test mode daily limit of 3 live bank resolves exceeded.'], 429),
        ]);

        $this->actingAs($this->staff())
            ->postJson('/bank-accounts/resolve', ['bank_code' => '058', 'account_number' => '0123456789'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Too many account checks have been made for now. Try again later, or ask HR to check the Paystack key.');
    }

    public function test_a_malformed_account_number_or_bvn_is_rejected(): void
    {
        $this->actingAs($this->staff())
            ->put('/profile/bank', [
                'account_number' => '12345',
                'bvn' => '123',
                'bank_code' => '999',
            ])
            ->assertSessionHasErrors(['account_number', 'bvn', 'bank_code']);
    }

    /**
     * The Family tab.
     */
    public function test_family_members_can_be_added_changed_and_removed(): void
    {
        $staff = $this->staff();

        $this->actingAs($staff)->post('/profile/relations', [
            'kind' => 'next_of_kin',
            'name' => 'Ugwu Angela',
            'relationship' => 'Mother',
            'phone' => '+2348012345678',
        ])->assertSessionHasNoErrors();

        $relation = $staff->relations()->where('name', 'Ugwu Angela')->sole();
        $this->assertSame(RelationKind::NextOfKin, $relation->kind);

        $this->actingAs($staff)->put("/profile/relations/{$relation->id}", [
            'kind' => 'next_of_kin',
            'name' => 'Ugwu Angela',
            'relationship' => 'Sister',
            'phone' => '+2348012345678',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Sister', $relation->refresh()->relationship);

        $this->actingAs($staff)->delete("/profile/relations/{$relation->id}");

        $this->assertFalse($staff->relations()->where('name', 'Ugwu Angela')->exists());
    }

    public function test_a_next_of_kin_needs_a_phone_number_but_a_dependant_does_not(): void
    {
        $staff = $this->staff();

        $this->actingAs($staff)->post('/profile/relations', [
            'kind' => 'next_of_kin',
            'name' => 'Ugwu Angela',
            'relationship' => 'Mother',
        ])->assertSessionHasErrors('phone');

        $this->actingAs($staff)->post('/profile/relations', [
            'kind' => 'dependant',
            'name' => 'Ugwu Junior',
            'relationship' => 'Son',
        ])->assertSessionHasNoErrors();
    }

    public function test_nobody_can_touch_someone_elses_family_record(): void
    {
        $mine = $this->staff();
        $theirs = $this->staff();

        $relation = EmployeeRelation::factory()->create([
            'user_id' => $theirs->id,
            'kind' => RelationKind::NextOfKin,
        ]);

        $this->actingAs($mine)
            ->put("/profile/relations/{$relation->id}", [
                'kind' => 'next_of_kin',
                'name' => 'Impostor',
                'relationship' => 'Father',
                'phone' => '+2348012345678',
            ])
            ->assertForbidden();

        $this->actingAs($mine)
            ->delete("/profile/relations/{$relation->id}")
            ->assertForbidden();

        $this->assertNotSame('Impostor', $relation->refresh()->name);
    }

    /**
     * Addresses.
     */
    public function test_addresses_can_be_kept_and_belong_to_their_owner(): void
    {
        $mine = $this->staff();
        $theirs = $this->staff();

        $this->actingAs($mine)->post('/profile/addresses', [
            'label' => 'Residential',
            'street' => '12 Ademola Street',
            'city' => 'Lagos',
            'state' => 'Lagos State',
            'country' => 'NG',
        ])->assertSessionHasNoErrors();

        $address = $mine->addresses()->where('street', '12 Ademola Street')->sole();

        $this->assertStringContainsString('Nigeria', $address->oneLine());

        $this->actingAs($theirs)
            ->delete("/profile/addresses/{$address->id}")
            ->assertForbidden();
    }

    /**
     * Photos.
     */
    public function test_a_photo_replaces_the_one_before_it(): void
    {
        Storage::fake('public');

        $staff = $this->staff();

        $this->actingAs($staff)
            ->post('/profile/photo', ['photo' => UploadedFile::fake()->image('me.jpg')])
            ->assertSessionHasNoErrors();

        $first = $staff->refresh()->profile->avatar_path;
        Storage::disk('public')->assertExists($first);

        $this->actingAs($staff)
            ->post('/profile/photo', ['photo' => UploadedFile::fake()->image('newer.png')]);

        $second = $staff->refresh()->profile->avatar_path;

        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);
    }

    public function test_a_file_that_is_not_an_image_is_turned_away(): void
    {
        Storage::fake('public');

        $this->actingAs($this->staff())
            ->post('/profile/photo', ['photo' => UploadedFile::fake()->create('payroll.pdf', 20)])
            ->assertSessionHasErrors('photo');
    }

    /**
     * Completeness.
     */
    public function test_completed_at_records_when_and_is_not_moved_by_later_edits(): void
    {
        $staff = User::factory()->withoutProfile()->create([
            'location_id' => $this->location->id,
        ]);

        $this->fakeAccountLookup('UGWU VICTOR CHIDI');

        $this->actingAs($staff)->put('/profile', $this->payload());

        // Not finished until the bank details are in.
        $this->assertNull($staff->refresh()->profile->completed_at);

        $this->actingAs($staff)->put('/profile/bank', [
            'bank_code' => '058',
            'account_number' => '0123456789',
            'account_name' => 'Ugwu Victor Chidi',
            'bvn' => '12345678901',
        ]);

        $stamped = $staff->refresh()->profile->completed_at;
        $this->assertNotNull($stamped);

        $this->travel(1)->days();

        $this->actingAs($staff)->put('/profile', $this->payload(['place_of_birth' => 'Lagos']));

        $this->assertTrue($stamped->equalTo($staff->refresh()->profile->completed_at));
    }

    public function test_the_page_names_what_is_still_missing(): void
    {
        $staff = User::factory()->incompleteProfile()->create([
            'location_id' => $this->location->id,
        ]);

        $this->actingAs($staff)
            ->get('/profile')
            ->assertInertia(fn ($page) => $page
                ->where('is_complete', false)
                ->where('missing_fields', fn (Collection $missing): bool => $missing->contains('gender')
                    && $missing->contains('country_of_origin'))
            );
    }

    public function test_a_profile_with_every_required_field_reads_as_complete(): void
    {
        $user = $this->staff();

        $this->assertTrue($user->hasCompleteProfile());
        $this->assertSame([], $user->profileRecord()->missingFields());
    }
}
