<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Services\InventoryService;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'sku' => strtoupper($this->faker->unique()->bothify('SKU-####??')),
            'name' => ucfirst($this->faker->unique()->words(3, true)),
            'category_id' => Category::factory(),
            'unit_id' => Unit::factory(),
            'price' => $this->faker->numberBetween(500, 50000),
            'status' => Product::STATUS_DRAFT,
        ];
    }

    public function published(): static
    {
        return $this->state(['status' => Product::STATUS_PUBLISHED]);
    }

    public function withStock(int $quantity): static
    {
        return $this->afterCreating(fn (Product $p) => app(InventoryService::class)->record($p, 'received', $quantity, 'Test stock'));
    }
}
