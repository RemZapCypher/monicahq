<?php

declare(strict_types=1);

namespace App\ViewModels\Vaults;

use App\Enums\ContactGroupingEnum;
use App\Enums\ValueListEnum;
use App\Models\Contact;
use App\Models\Field;
use App\Models\FieldValue;
use App\Models\User;
use App\Models\ValueList;
use App\Models\ValueListItem;
use App\Models\Vault;

/**
 * The graph of a vault's people: everybody it holds, placed by what their name says, around the
 * person the vault belongs to.
 */
class ContactGraphViewModel
{
    public function __construct(
        private readonly User $user,
        private readonly Vault $vault,
    ) {}

    public function user(): User
    {
        return $this->user;
    }

    public function vault(): Vault
    {
        return $this->vault;
    }

    /** @return array<string, mixed> */
    public function graph(): array
    {
        $contacts = Contact::query()
            ->where('vault_id', $this->vault->id)
            ->inGrouping(ContactGroupingEnum::Everyone)
            ->get();

        $owner = $contacts->firstWhere('is_me', true);
        $categories = $this->categoriesByContact();
        $details = $this->detailsByContact();

        $people = $contacts
            ->reject(fn (Contact $contact): bool => $contact->is_me)
            ->map(fn (Contact $contact): array => [
                'id' => (string) $contact->uuid,
                'name' => $this->describedName($contact->name, $details[$contact->id] ?? []),
                'url' => route('contacts.show', ['vault' => $this->vault, 'contact' => $contact]),
                'categories' => $categories[$contact->id] ?? [],
            ])
            ->values()
            ->all();

        /** @var array{cities: array<string, string>, localities: array<string, string>, institutions: array<string, string>, kept_apart: list<string>, outlier_categories: list<string>, small_place_size: int, large_group_size: int} $settings */
        $settings = config('contact-graph');

        return new ContactGraph(
            ownerName: $owner->name ?? $this->user->name,
            people: $people,
            settings: $settings,
        )->tree();
    }

    /**
     * The person's name followed by what their fields say, in the order the graph reads a name:
     * company or college, role, context, then the area and the city of their address.
     *
     * @param  array<string, mixed>  $values
     */
    private function describedName(string $name, array $values): string
    {
        /** @var array<string, string> $cities */
        $cities = config('contact-graph.cities');
        $address = is_array($values['address'] ?? null) ? $values['address'] : [];
        $city = (string) ($address['city'] ?? '');

        $parts = [
            $name,
            $values['organisation'] ?? null,
            $values['school'] ?? null,
            ...explode(', ', (string) ($values['job_role'] ?? '')),
            ...explode(', ', (string) ($values['met_context'] ?? '')),
            $address['street'] ?? null,
            $city === '' ? null : (array_search($city, $cities, true) ?: $city),
        ];

        return implode(', ', array_values(array_filter(array_map(fn ($part): string => trim((string) $part), $parts), fn (string $part): bool => $part !== '')));
    }

    /** @return array<int, array<string, mixed>> */
    private function detailsByContact(): array
    {
        $details = [];

        FieldValue::query()
            ->where('vault_id', $this->vault->id)
            ->where('valuable_type', new Contact()->getMorphClass())
            ->whereIn('field_key', ['organisation', 'school', 'job_role', 'met_context', 'address'])
            ->where('is_detached', false)
            ->orderBy('id')
            ->get(['valuable_id', 'field_key', 'value_string', 'value_text', 'value_json'])
            ->each(function (FieldValue $value) use (&$details): void {
                $details[$value->valuable_id][$value->field_key] ??= $value->field_key === 'address'
                    ? $value->value_json
                    : ($value->value_string ?? $value->value_text);
            });

        return $details;
    }

    /** @return array<int, list<string>> */
    private function categoriesByContact(): array
    {
        $list = ValueList::query()
            ->where('account_id', $this->vault->account_id)
            ->where('key', ValueListEnum::ContactCategories->value)
            ->first();

        if ($list === null) {
            return [];
        }

        $labels = ValueListItem::query()
            ->where('value_list_id', $list->id)
            ->get()
            ->mapWithKeys(fn (ValueListItem $item): array => [$item->id => (string) $item->label]);

        return FieldValue::query()
            ->where('vault_id', $this->vault->id)
            ->where('valuable_type', new Contact()->getMorphClass())
            ->whereIn('field_id', Field::query()->where('value_list_id', $list->id)->select('id'))
            ->where('is_detached', false)
            ->whereNotNull('value_list_item_ids')
            ->get(['valuable_id', 'value_list_item_ids'])
            ->groupBy('valuable_id')
            ->map(fn ($values): array => $values
                ->flatMap(fn (FieldValue $value): array => array_map(intval(...), $value->value_list_item_ids ?? []))
                ->unique()
                ->map(fn (int $id): ?string => $labels->get($id))
                ->filter()
                ->values()
                ->all())
            ->all();
    }
}
