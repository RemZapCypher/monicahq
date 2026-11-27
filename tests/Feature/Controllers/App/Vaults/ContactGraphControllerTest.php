<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\App\Vaults;

use App\Models\Contact;
use App\Models\User;
use App\Models\Vault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContactGraphControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_shows_the_people_of_the_vault_on_the_graph(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id]);
        Contact::factory()->create(['vault_id' => $vault->id, 'first_name' => 'Dwight Schrute, Schrute Farms', 'last_name' => null]);

        $this->actingAs($user)->get(route('contactGraph.index', $vault))
            ->assertOk()
            ->assertSee('Graph')
            ->assertSee('Dwight Schrute, Schrute Farms');
    }

    #[Test]
    public function it_answers_not_found_for_a_vault_that_holds_no_people(): void
    {
        $user = User::factory()->create();
        $vault = Vault::factory()->create(['account_id' => $user->account_id, 'shows_people' => false]);

        $this->actingAs($user)->get(route('contactGraph.index', $vault))
            ->assertNotFound();
    }
}
