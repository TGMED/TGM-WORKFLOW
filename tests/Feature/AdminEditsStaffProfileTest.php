<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\RelationKind;
use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use App\Notifications\ProfileEditedByAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * A super admin keeping a member of staff's whole HR record: the same Profile,
 * Family and Bank Account forms the person fills in themselves, written to
 * that person's record.
 */
class AdminEditsStaffProfileTest extends TestCase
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

    private function admin(): User
    {
        return User::factory()->superAdmin()->withoutProfile()->create();
    }

    /**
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
            'marital_status' => 'Married',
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

    public function test_a_super_admin_can_open_a_staff_members_record(): void
    {
        $staff = $this->staff();

        $this->actingAs($this->admin())
            ->get("/admin/staff/{$staff->id}/profile")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Profile')
                ->where('editing.id', $staff->id)
                ->where('editing.base', "/admin/staff/{$staff->id}/profile")
                ->where('profile.email', $staff->email));
    }

    public function test_the_profile_tab_saves_to_the_staff_member_not_the_admin(): void
    {
        $admin = $this->admin();
        $staff = $this->staff();

        $this->actingAs($admin)
            ->put("/admin/staff/{$staff->id}/profile", $this->payload([
                'employee_id' => 'TGM/VU/1',
                'genotype' => 'AA',
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('toast.message', "Victor Ugwu's profile has been saved.");

        $staff->refresh();

        $this->assertSame('TGM/VU/1', $staff->employee_id);
        $this->assertSame('+2349053003200', $staff->phone);
        $this->assertSame('Married', $staff->profile->marital_status);
        $this->assertSame('AA', $staff->profile->genotype);

        // The admin's own record is untouched.
        $this->assertNull($admin->refresh()->profile);
        $this->assertNotSame('TGM/VU/1', $admin->employee_id);
        $this->assertNotSame('+2349053003200', $admin->phone);
    }

    public function test_the_staff_members_own_staff_id_is_not_a_clash(): void
    {
        $staff = $this->staff();
        $staff->update(['employee_id' => 'TGM/VU/1']);

        $this->actingAs($this->admin())
            ->put("/admin/staff/{$staff->id}/profile", $this->payload(['employee_id' => 'TGM/VU/1']))
            ->assertSessionHasNoErrors();
    }

    public function test_the_bank_tab_saves_to_the_staff_member(): void
    {
        $staff = $this->staff();

        $this->actingAs($this->admin())
            ->put("/admin/staff/{$staff->id}/profile/bank", [
                'bank_code' => '058',
                'account_number' => '0123456789',
                'account_name' => 'Ugwu Victor',
                'bvn' => '22345678901',
                'rsa_number' => 'PEN1',
            ])
            ->assertSessionHasNoErrors();

        $profile = $staff->refresh()->profile;

        $this->assertSame('Guaranty Trust Bank', $profile->bank_name);
        $this->assertSame('0123456789', $profile->account_number);
        $this->assertSame('Ugwu Victor', $profile->account_name);
        $this->assertSame('22345678901', $profile->bvn);
        $this->assertSame('PEN1', $profile->rsa_number);
    }

    public function test_family_can_be_added_changed_and_removed_for_a_staff_member(): void
    {
        $staff = $this->staff();
        $admin = $this->admin();
        $base = "/admin/staff/{$staff->id}/profile";

        $this->actingAs($admin)
            ->post("{$base}/relations", [
                'kind' => RelationKind::Dependant->value,
                'name' => 'Ada Ugwu',
                'relationship' => 'Daughter',
            ])
            ->assertSessionHasNoErrors();

        $relation = $staff->relations()->where('name', 'Ada Ugwu')->firstOrFail();

        $this->actingAs($admin)
            ->put("{$base}/relations/{$relation->id}", [
                'kind' => RelationKind::Dependant->value,
                'name' => 'Adaeze Ugwu',
                'relationship' => 'Daughter',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Adaeze Ugwu', $relation->refresh()->name);

        $this->actingAs($admin)->delete("{$base}/relations/{$relation->id}")->assertSessionHasNoErrors();

        $this->assertSoftDeleted($relation);
    }

    public function test_addresses_can_be_kept_for_a_staff_member(): void
    {
        $staff = $this->staff();
        $admin = $this->admin();
        $base = "/admin/staff/{$staff->id}/profile";

        $this->actingAs($admin)
            ->post("{$base}/addresses", ['label' => 'Residential', 'street' => '12 Ogui Road'])
            ->assertSessionHasNoErrors();

        $address = $staff->addresses()->where('street', '12 Ogui Road')->firstOrFail();

        $this->actingAs($admin)
            ->put("{$base}/addresses/{$address->id}", ['label' => 'Residential', 'street' => '14 Ogui Road'])
            ->assertSessionHasNoErrors();

        $this->assertSame('14 Ogui Road', $address->refresh()->street);

        $this->actingAs($admin)->delete("{$base}/addresses/{$address->id}")->assertSessionHasNoErrors();

        $this->assertSoftDeleted($address);
    }

    public function test_a_relation_or_address_from_another_record_cannot_be_reached_through_this_one(): void
    {
        $staff = $this->staff();
        $other = $this->staff();
        $admin = $this->admin();

        $relation = $other->relations()->where('kind', RelationKind::NextOfKin)->firstOrFail();
        $address = $other->addresses()->firstOrFail();

        $this->actingAs($admin)
            ->delete("/admin/staff/{$staff->id}/profile/relations/{$relation->id}")
            ->assertForbidden();

        $this->actingAs($admin)
            ->delete("/admin/staff/{$staff->id}/profile/addresses/{$address->id}")
            ->assertForbidden();

        $this->assertModelExists($relation);
        $this->assertModelExists($address);
    }

    public function test_a_photo_can_be_set_for_a_staff_member(): void
    {
        Storage::fake('public');

        $staff = $this->staff();

        $this->actingAs($this->admin())
            ->post("/admin/staff/{$staff->id}/profile/photo", [
                'photo' => UploadedFile::fake()->image('face.jpg'),
            ])
            ->assertSessionHasNoErrors();

        $this->assertNotNull($staff->refresh()->profile->avatar_path);
    }

    public function test_finishing_a_record_for_somebody_lets_them_straight_in(): void
    {
        $staff = User::factory()->incompleteProfile()->create(['location_id' => $this->location->id]);

        $this->actingAs($staff)->get('/dashboard')->assertRedirect('/profile/setup');

        $this->actingAs($this->admin())
            ->put("/admin/staff/{$staff->id}/profile", $this->payload())
            ->assertSessionHasNoErrors();

        $this->actingAs($this->admin())
            ->put("/admin/staff/{$staff->id}/profile/bank", [
                'bank_code' => '044',
                'account_number' => '0123456789',
                'account_name' => 'Ugwu Victor',
                'bvn' => '22345678901',
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue($staff->refresh()->hasCompleteProfile());
        $this->assertNotNull($staff->profile->completed_at);
    }

    public function test_only_a_super_admin_may_keep_somebody_elses_record(): void
    {
        $staff = $this->staff();
        $before = $staff->profile->only(['first_name', 'marital_status']);

        $role = Role::query()->create(['slug' => 'people_team', 'name' => 'People team', 'is_system' => false]);
        $role->syncPermissions([Permission::ManageStaff]);
        $hr = User::factory()->roles($role->slug)->create(['location_id' => $this->location->id]);

        foreach ([$hr, $this->staff()] as $user) {
            $this->actingAs($user)->get("/admin/staff/{$staff->id}/profile")->assertForbidden();
            $this->actingAs($user)
                ->put("/admin/staff/{$staff->id}/profile", $this->payload())
                ->assertForbidden();
        }

        $this->assertSame($before, $staff->refresh()->profile->only(['first_name', 'marital_status']));
    }

    public function test_staff_still_keep_their_own_record_at_profile(): void
    {
        $staff = $this->staff();

        $this->actingAs($staff)
            ->put('/profile', $this->payload())
            ->assertSessionHasNoErrors()
            ->assertSessionHas('toast.message', 'Your profile has been saved.');

        $this->actingAs($staff)
            ->get('/profile')
            ->assertInertia(fn ($page) => $page->where('editing', null));
    }

    /**
     * What a super admin's edit emails to the member of staff.
     *
     * @return array<int, string>
     */
    private function changesSentTo(User $staff): array
    {
        $sent = Notification::sent($staff, ProfileEditedByAdmin::class);

        $this->assertCount(1, $sent, 'Expected one email about the change.');

        return $sent->first()->changes();
    }

    public function test_the_staff_member_is_emailed_what_was_changed_on_their_profile(): void
    {
        Notification::fake();

        $staff = $this->staff();
        $staff->profile->update(['marital_status' => 'Single', 'genotype' => 'AS']);

        $this->actingAs($this->admin())
            ->put("/admin/staff/{$staff->id}/profile", [
                ...$this->profileAsItStands($staff),
                'marital_status' => 'Married',
                'genotype' => 'AA',
                'phone' => '+2348000000001',
            ])
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(
            ['Phone number', 'Marital status', 'Genotype'],
            $this->changesSentTo($staff),
        );
    }

    public function test_the_email_names_the_bank_fields_but_never_their_values(): void
    {
        Notification::fake();

        $staff = $this->staff();

        $this->actingAs($this->admin())
            ->put("/admin/staff/{$staff->id}/profile/bank", [
                'bank_code' => '058',
                'account_number' => '0987654321',
                'account_name' => $staff->profile->account_name,
                'bvn' => '22345678901',
                'rsa_number' => $staff->profile->rsa_number,
            ])
            ->assertSessionHasNoErrors();

        $changes = $this->changesSentTo($staff);

        $this->assertContains('Account number', $changes);
        $this->assertContains('BVN', $changes);
        $this->assertContains('Bank', $changes);
        $this->assertNotContains('Account name', $changes);

        $mail = Notification::sent($staff, ProfileEditedByAdmin::class)->first()->toMail($staff)->render();

        $this->assertStringContainsString('BVN', (string) $mail);
        $this->assertStringNotContainsString('0987654321', (string) $mail);
        $this->assertStringNotContainsString('22345678901', (string) $mail);
    }

    public function test_family_and_address_changes_are_emailed(): void
    {
        Notification::fake();

        $staff = $this->staff();
        $base = "/admin/staff/{$staff->id}/profile";

        $this->actingAs($this->admin())
            ->post("{$base}/relations", [
                'kind' => RelationKind::Dependant->value,
                'name' => 'Ada Ugwu',
                'relationship' => 'Daughter',
            ]);

        $this->assertSame(['Dependant added: Ada Ugwu'], $this->changesSentTo($staff));

        Notification::fake();

        $address = $staff->addresses()->firstOrFail();

        $this->actingAs($this->admin())
            ->put("{$base}/addresses/{$address->id}", ['label' => $address->label, 'street' => '1 New Street'])
            ->assertSessionHasNoErrors();

        $this->assertSame(["{$address->label} address updated (Street)"], $this->changesSentTo($staff));
    }

    public function test_a_save_that_changes_nothing_sends_nothing(): void
    {
        Notification::fake();

        $staff = $this->staff();

        $this->actingAs($this->admin())
            ->put("/admin/staff/{$staff->id}/profile", $this->profileAsItStands($staff))
            ->assertSessionHasNoErrors();

        Notification::assertNotSentTo($staff, ProfileEditedByAdmin::class);
    }

    public function test_staff_editing_their_own_record_are_not_emailed(): void
    {
        Notification::fake();

        $staff = $this->staff();

        $this->actingAs($staff)
            ->put('/profile', $this->payload())
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_the_email_cannot_be_switched_off(): void
    {
        Notification::fake();

        $staff = $this->staff();

        $this->actingAs($this->admin())
            ->put("/admin/staff/{$staff->id}/profile", $this->payload(['genotype' => 'SS']))
            ->assertSessionHasNoErrors();

        Notification::assertSentTo(
            $staff,
            ProfileEditedByAdmin::class,
            fn (ProfileEditedByAdmin $notification, array $channels): bool => in_array('mail', $channels, true),
        );
    }

    /**
     * The Profile tab exactly as the staff member's record already holds it.
     *
     * @return array<string, mixed>
     */
    private function profileAsItStands(User $staff): array
    {
        $profile = $staff->profile;

        return [
            ...$profile->only([
                'first_name', 'last_name', 'other_names', 'title', 'gender', 'place_of_birth',
                'marital_status', 'religion', 'national_id_number', 'country_of_origin',
                'state_of_origin', 'local_government', 'genotype', 'blood_group',
                'attendance_id', 'mothers_maiden_name', 'spouse_name', 'spouse_phone',
                'number_of_kids', 'allergies', 'medical_history', 'alternate_phone', 'alternate_email',
            ]),
            'date_of_birth' => $profile->date_of_birth?->toDateString(),
            'employee_id' => $staff->employee_id,
            'phone' => $staff->phone,
        ];
    }
}
