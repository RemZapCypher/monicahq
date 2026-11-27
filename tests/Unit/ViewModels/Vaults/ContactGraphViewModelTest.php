<?php

declare(strict_types=1);

namespace Tests\Unit\ViewModels\Vaults;

use App\Models\Contact;
use App\Models\Field;
use App\Models\FieldValue;
use App\Models\User;
use App\Models\Vault;
use App\ViewModels\Vaults\ContactGraphViewModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContactGraphViewModelTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_places_a_person_by_the_organisation_and_the_address_their_fields_hold(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        $dwight = Contact::factory()->create(['vault_id' => $vault->id, 'first_name' => 'Dwight', 'last_name' => 'Schrute']);
        Contact::factory()->create(['vault_id' => $vault->id, 'first_name' => 'Jim Halpert, Dunder Mifflin, Mysore', 'last_name' => null]);
        Contact::factory()->create(['vault_id' => $vault->id, 'first_name' => 'Kevin Malone, Mysore', 'last_name' => null]);

        FieldValue::factory()->create([
            'valuable_id' => $dwight->id,
            'field_id' => Field::factory()->create(['key' => 'organisation'])->id,
            'value_string' => 'Dunder Mifflin',
        ]);
        FieldValue::factory()->create([
            'valuable_id' => $dwight->id,
            'field_id' => Field::factory()->create(['key' => 'address'])->id,
            'value_string' => null,
            'value_json' => ['street' => '', 'city' => 'Mysore', 'region' => 'Karnataka', 'country' => 'India'],
        ]);

        $tree = new ContactGraphViewModel(user: $user, vault: $vault)->graph();

        $mysore = collect($tree['children'])->firstWhere('name', 'Mysore');
        $dunderMifflin = collect($mysore['children'])->firstWhere('name', 'Dunder Mifflin');

        $this->assertSame(
            ['Dwight Schrute, Dunder Mifflin, Mysore', 'Jim Halpert, Dunder Mifflin, Mysore'],
            collect($dunderMifflin['children'])->pluck('name')->sort()->values()->all(),
        );
    }
}
