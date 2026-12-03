<?php

declare(strict_types=1);

namespace Extensions\Invoicing\Database\Factories;

use Extensions\Invoicing\App\Models\Invoice;
use Extensions\Invoicing\App\Models\InvoiceEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceEntry>
 */
class InvoiceEntryFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<InvoiceEntry>
     */
    protected $model = InvoiceEntry::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory(),
            'name' => $this->faker->words(3, true),
            'description' => null,
            'unit_price' => $this->faker->numberBetween(1000, 20000),
            'quantity' => (string) $this->faker->numberBetween(1, 10),
            'order_index' => 0,
            'project_id' => null,
            'task_id' => null,
        ];
    }

    public function forInvoice(Invoice $invoice): self
    {
        return $this->state(fn (array $attributes): array => [
            'invoice_id' => $invoice->getKey(),
        ]);
    }
}
