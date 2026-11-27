<?php

declare(strict_types=1);

namespace App\ViewModels\Vaults;

/**
 * The people of a vault as a tree for the graph: the vault's owner at the root, then the places
 * their names give, then the company, school or area inside each place, then the people. Somebody
 * whose name gives no place hangs off "Place not saved", and somebody nobody has identified yet off
 * "Outliers".
 *
 * @phpstan-type Person array{id: string, name: string, url: string, categories: list<string>}
 * @phpstan-type Node array{key: string, name: string, kind: string, count: int, url?: string, categories?: list<string>, children?: list<array<string, mixed>>}
 */
class ContactGraph
{
    private const string PLACE_NOT_SAVED = 'place-not-saved';

    private const string OUTLIERS = 'outliers';

    /**
     * @param  list<Person>  $people
     * @param  array{cities: array<string, string>, localities: array<string, string>, institutions: array<string, string>, kept_apart: list<string>, outlier_categories: list<string>, small_place_size: int, large_group_size: int}  $settings
     */
    public function __construct(
        private readonly string $ownerName,
        private readonly array $people,
        private readonly array $settings,
    ) {}

    /** @return Node */
    public function tree(): array
    {
        $byPlace = [];
        $outliers = [];

        foreach ($this->people as $person) {
            $placed = $this->place($person);

            if ($placed['place'] === self::OUTLIERS) {
                $outliers[] = $placed;

                continue;
            }

            $byPlace[$placed['place']][] = $placed;
        }

        $places = [];
        $unplaced = [];

        foreach ($byPlace as $place => $members) {
            if ($place === self::PLACE_NOT_SAVED) {
                $unplaced = $members;

                continue;
            }

            $places[] = $this->node("place:{$place}", $place, 'place', $members, $this->grouped($members, "place:{$place}"));
        }

        usort($places, fn (array $a, array $b): int => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);

        $small = array_values(array_filter($places, fn (array $place): bool => $place['count'] <= $this->settings['small_place_size']));

        if (count($small) > 1) {
            $places = array_values(array_filter($places, fn (array $place): bool => $place['count'] > $this->settings['small_place_size']));
            $members = array_merge(...array_map(fn (array $place): array => $place['members'], $small));
            $places[] = $this->node('place:other', __('Other places'), 'place', $members, array_map(
                fn (array $place): array => [...$this->withoutMembers($place), 'kind' => 'group'],
                $small,
            ));
        }

        if ($unplaced !== []) {
            $places[] = $this->node('place:unplaced', __('Place not saved'), 'place', $unplaced, $this->grouped($unplaced, 'place:unplaced'));
        }

        if ($outliers !== []) {
            $places[] = $this->node('place:outliers', __('Outliers'), 'place', $outliers, $this->leaves($outliers));
        }

        return [
            'key' => 'owner',
            'name' => $this->ownerName,
            'kind' => 'owner',
            'count' => count($this->people),
            'children' => array_map(fn (array $place): array => $this->withoutMembers($place), $places),
        ];
    }

    /**
     * @param  Person  $person
     * @return array{person: Person, parts: list<string>, place: string, group: string|null}
     */
    private function place(array $person): array
    {
        $parts = array_values(array_filter(array_map(trim(...), explode(',', $person['name'])), fn (string $part): bool => $part !== ''));
        $details = array_slice($parts, 1);

        $keptApart = $this->keptApart($parts);

        if ($keptApart !== null) {
            return ['person' => $person, 'parts' => $parts, 'place' => self::PLACE_NOT_SAVED, 'group' => $keptApart];
        }

        if (array_intersect($person['categories'], $this->settings['outlier_categories']) !== []) {
            return ['person' => $person, 'parts' => $parts, 'place' => self::OUTLIERS, 'group' => null];
        }

        $city = null;
        $locality = null;

        foreach ($details as $part) {
            if (isset($this->settings['localities'][$part])) {
                $locality = $part;
                $city ??= $this->settings['localities'][$part];
            } elseif (isset($this->settings['cities'][$part])) {
                $city = $this->settings['cities'][$part];
            }
        }

        if ($city === null && isset($parts[0], $this->settings['cities'][$parts[0]])) {
            $city = $this->settings['cities'][$parts[0]];
        }

        $institution = $this->institution($details);

        if ($city === null && $institution !== null) {
            $city = $this->settings['institutions'][$institution];
        }

        if ($city === null) {
            return ['person' => $person, 'parts' => $parts, 'place' => self::PLACE_NOT_SAVED, 'group' => $institution ?? $this->identifier($details)];
        }

        $sameCity = $institution !== null && $this->settings['institutions'][$institution] === $city;

        return [
            'person' => $person,
            'parts' => $parts,
            'place' => $city,
            'group' => $locality ?? ($sameCity ? $institution : null) ?? $this->identifier($details),
        ];
    }

    /** @param  list<string>  $parts */
    private function keptApart(array $parts): ?string
    {
        foreach ($this->settings['kept_apart'] as $tag) {
            $word = mb_strtolower($tag);

            foreach ($parts as $part) {
                $part = mb_strtolower($part);

                if ($part === $word || str_starts_with($part, "{$word} ") || str_ends_with($part, " {$word}")) {
                    return $tag;
                }
            }
        }

        return null;
    }

    /** @param  list<string>  $details */
    private function institution(array $details): ?string
    {
        foreach ($details as $part) {
            foreach (array_keys($this->settings['institutions']) as $institution) {
                if ($part === $institution || str_starts_with($part, "{$institution} ")) {
                    return $institution;
                }
            }
        }

        return null;
    }

    /** @param  list<string>  $details */
    private function identifier(array $details): ?string
    {
        foreach ($details as $part) {
            if (! isset($this->settings['cities'][$part]) && ! isset($this->settings['localities'][$part]) && $part !== 'India' && ! str_starts_with($part, 'Ph. No')) {
                return $part;
            }
        }

        return null;
    }

    /**
     * People sharing a group of two or more become a node; everybody else hangs off the parent.
     *
     * @param  list<array{person: Person, parts: list<string>, place: string, group: string|null}>  $members
     * @return list<array<string, mixed>>
     */
    private function grouped(array $members, string $parentKey): array
    {
        $groups = [];

        foreach ($members as $member) {
            $groups[$member['group'] ?? ''][] = $member;
        }

        uksort($groups, fn (int|string $a, int|string $b): int => [count($groups[$b]), (string) $a] <=> [count($groups[$a]), (string) $b]);

        $nodes = [];
        $loose = [];

        foreach ($groups as $name => $people) {
            $name = (string) $name;

            if ($name === '' || count($people) < 2) {
                $loose = array_merge($loose, $people);

                continue;
            }

            $key = "{$parentKey}/{$name}";
            $children = count($people) > $this->settings['large_group_size']
                ? $this->subgrouped($people, $name, $key)
                : $this->leaves($people);

            $nodes[] = $this->withoutMembers($this->node($key, $name, 'group', $people, $children));
        }

        return [...$nodes, ...$this->leaves($loose)];
    }

    /**
     * @param  list<array{person: Person, parts: list<string>, place: string, group: string|null}>  $people
     * @return list<array<string, mixed>>
     */
    private function subgrouped(array $people, string $groupName, string $parentKey): array
    {
        $subgroups = [];

        foreach ($people as $member) {
            $rest = array_values(array_filter(
                array_slice($member['parts'], 1),
                fn (string $part): bool => ! str_starts_with($part, $groupName) && ! isset($this->settings['cities'][$part]) && ! isset($this->settings['localities'][$part]),
            ));
            $isAlumnus = array_filter(array_slice($member['parts'], 1), fn (string $part): bool => str_ends_with($part, 'Alumni') || str_contains($part, 'Alumni ')) !== [];

            $subgroups[$isAlumnus ? __('Alumni') : ($rest[0] ?? '')][] = $member;
        }

        uksort($subgroups, fn (int|string $a, int|string $b): int => [count($subgroups[$b]), (string) $a] <=> [count($subgroups[$a]), (string) $b]);

        $nodes = [];
        $loose = [];

        foreach ($subgroups as $name => $members) {
            $name = (string) $name;

            if ($name === '' || count($members) < 2) {
                $loose = array_merge($loose, $members);

                continue;
            }

            $nodes[] = $this->withoutMembers($this->node("{$parentKey}/{$name}", $name, 'subgroup', $members, $this->leaves($members)));
        }

        return [...$nodes, ...$this->leaves($loose)];
    }

    /**
     * @param  list<array{person: Person, parts: list<string>, place: string, group: string|null}>  $members
     * @return list<array<string, mixed>>
     */
    private function leaves(array $members): array
    {
        usort($members, fn (array $a, array $b): int => strcasecmp($a['person']['name'], $b['person']['name']));

        return array_map(fn (array $member): array => [
            'key' => "person:{$member['person']['id']}",
            'name' => $member['person']['name'],
            'kind' => 'person',
            'count' => 1,
            'url' => $member['person']['url'],
            'categories' => $member['person']['categories'],
        ], $members);
    }

    /**
     * @param  list<array{person: Person, parts: list<string>, place: string, group: string|null}>  $members
     * @param  list<array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private function node(string $key, string $name, string $kind, array $members, array $children): array
    {
        return ['key' => $key, 'name' => $name, 'kind' => $kind, 'count' => count($members), 'members' => $members, 'children' => $children];
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function withoutMembers(array $node): array
    {
        unset($node['members']);

        return $node;
    }
}
