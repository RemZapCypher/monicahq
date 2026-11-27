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

        $people = $contacts
            ->reject(fn (Contact $contact): bool => $contact->is_me)
            ->map(fn (Contact $contact): array => [
                'id' => (string) $contact->uuid,
                'name' => $contact->name,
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
