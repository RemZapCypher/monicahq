<?php

declare(strict_types=1);

namespace Tests\Unit\ViewModels\Vaults;

use App\ViewModels\Vaults\ContactGraph;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContactGraphTest extends TestCase
{
    #[Test]
    public function it_groups_people_by_the_city_and_the_company_their_names_give(): void
    {
        $tree = $this->tree([
            'Jim Halpert, Dunder Mifflin, Scranton',
            'Dwight Schrute, Dunder Mifflin, Scranton',
            'Mose Schrute, Schrute Farms, Scranton',
        ]);

        $scranton = $this->child($tree, 'Scranton');

        $this->assertSame(3, $scranton['count']);
        $this->assertSame(['Dwight Schrute, Dunder Mifflin, Scranton', 'Jim Halpert, Dunder Mifflin, Scranton'], $this->names($this->child($scranton, 'Dunder Mifflin')));
        $this->assertContains('Mose Schrute, Schrute Farms, Scranton', $this->names($scranton));
    }

    #[Test]
    public function it_places_an_institution_in_its_city_even_when_the_name_gives_no_city(): void
    {
        $tree = $this->tree([
            'Pam Beesly, Pratt Alumni',
            'Jan Levinson, Pratt',
            'Kelly Kapoor, Pratt',
            'Toby Flenderson, Scranton',
            'Holly Flax, Scranton',
        ]);

        $newYork = $this->child($tree, 'New York');

        $this->assertSame(['Jan Levinson, Pratt', 'Kelly Kapoor, Pratt', 'Pam Beesly, Pratt Alumni'], $this->names($this->child($newYork, 'Pratt')));
    }

    #[Test]
    public function it_keeps_a_tagged_person_on_a_branch_of_its_own_whatever_place_they_name(): void
    {
        $tree = $this->tree([
            'Creed Bratton, Scranton, POM',
            'POM 2',
            'Meredith Palmer, Scranton',
            'Kevin Malone, Scranton',
        ]);

        $unplaced = $this->child($tree, 'Place not saved');

        $this->assertSame(['Creed Bratton, Scranton, POM', 'POM 2'], $this->names($this->child($unplaced, 'POM')));
        $this->assertSame(2, $this->child($tree, 'Scranton')['count']);
    }

    #[Test]
    public function it_hangs_somebody_nobody_has_identified_off_the_outliers(): void
    {
        $tree = $this->tree([
            ['name' => 'The number she gave', 'categories' => ['Unknown / Needs Identification']],
            'Oscar Martinez, Scranton',
            'Angela Martin, Scranton',
        ]);

        $this->assertSame(['The number she gave'], $this->names($this->child($tree, 'Outliers')));
    }

    #[Test]
    public function it_gathers_places_holding_few_people_under_other_places(): void
    {
        $tree = $this->tree([
            'David Wallace, New York',
            'Robert California, Tallahassee',
            'Andy Bernard, Scranton',
            'Erin Hannon, Scranton',
            'Phyllis Vance, Scranton',
        ]);

        $other = $this->child($tree, 'Other places');

        $this->assertSame(['New York', 'Tallahassee'], array_column($other['children'], 'name'));
        $this->assertSame('Scranton', $tree['children'][0]['name']);
    }

    /**
     * @param  list<string|array{name: string, categories: list<string>}>  $people
     * @return array<string, mixed>
     */
    private function tree(array $people): array
    {
        $rows = array_map(fn (string|array $person, int $index): array => [
            'id' => "person-{$index}",
            'name' => is_string($person) ? $person : $person['name'],
            'url' => "/people/{$index}",
            'categories' => is_string($person) ? [] : $person['categories'],
        ], $people, array_keys($people));

        return new ContactGraph(ownerName: 'Michael Scott', people: $rows, settings: [
            'cities' => ['Scranton' => 'Scranton', 'New York' => 'New York', 'Tallahassee' => 'Tallahassee'],
            'localities' => [],
            'institutions' => ['Pratt' => 'New York'],
            'kept_apart' => ['POM'],
            'outlier_categories' => ['Unknown / Needs Identification'],
            'small_place_size' => 2,
            'large_group_size' => 24,
        ])->tree();
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function child(array $node, string $name): array
    {
        foreach ($node['children'] ?? [] as $child) {
            if ($child['name'] === $name) {
                return $child;
            }
        }

        $this->fail("No branch named {$name}.");
    }

    /**
     * @param  array<string, mixed>  $node
     * @return list<string>
     */
    private function names(array $node): array
    {
        return array_values(array_map(
            fn (array $child): string => $child['name'],
            array_filter($node['children'] ?? [], fn (array $child): bool => $child['kind'] === 'person'),
        ));
    }
}
