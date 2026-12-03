<?php

declare(strict_types=1);

namespace Extensions\Invoicing\Database\Factories;

use App\Models\Client;
use App\Models\Organization;
use Extensions\Invoicing\App\Models\InvoiceRecipient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceRecipient>
 */
class InvoiceRecipientFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<InvoiceRecipient>
     */
    protected $model = InvoiceRecipient::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'client_id' => null,
            'name' => $this->faker->company(),
            'vatin' => null,
            'address_line_1' => $this->faker->streetAddress(),
            'address_line_2' => null,
            'address_line_3' => null,
            'address_post_code' => $this->faker->postcode(),
            'address_city' => $this->faker->city(),
            'address_country' => 'DE',
            'phone' => null,
            'email' => $this->faker->companyEmail(),
            'archived_at' => null,
        ];
    }

    public function forOrganization(Organization $organization): self
    {
        return $this->state(fn (array $attributes): array => [
            'organization_id' => $organization->getKey(),
        ]);
    }

    public function forClient(Client $client): self
    {
        return $this->state(fn (array $attributes): array => [
            'client_id' => $client->getKey(),
        ]);
    }

    public function archived(): self
    {
        return $this->state(fn (array $attributes): array => [
            'archived_at' => $this->faker->dateTime(),
        ]);
    }

    public function randomCreatedAt(): self
    {
        return $this->state(fn (array $attributes): array => [
            'created_at' => $this->faker->dateTimeBetween('-1 day', 'now'),
        ]);
    }
}
