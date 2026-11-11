<?php

namespace Tests\Feature\Endpoints\v1\Product;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class IndexEndpointTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var non-empty-string
     */
    private const ROUTE = 'api.v1.products.index';

    #[Test]
    public function it_returns_products_list_when_no_params_provided(): void
    {
        $count = 3;
        Product::factory()->count($count)->create();

        $this->getJson(route(self::ROUTE))
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'name',
                        'category_name',
                        'price',
                        'category_id',
                        'description',
                        'category_description',
                        'created_at',
                        'updated_at',
                    ],
                ],
            ])
            ->assertJsonCount($count, 'data')
            ->assertHeader('Content-Type', 'application/json')
            ->assertOk();
    }

    #[Test]
    #[TestWith(data: ['limit', 'two'])]
    #[TestWith(data: ['sorted_by', 'abc'])]
    public function it_returns_error_when_invalid_params_are_provided(string $param, string $value): void
    {
        Product::factory()->count(3)->create();

        $this->getJson(route(self::ROUTE, [
            $param => $value,
        ]))
            ->assertInvalid([$param])
            ->assertUnprocessable();
    }

    #[Test]
    public function it_limits_products_when_limit_param_is_given(): void
    {
        Product::factory()->count(3)->create();
        $limit = 1;

        $this->getJson(route(self::ROUTE, [
            'limit' => $limit,
        ]))
            ->assertJsonCount($limit, 'data')
            ->assertOk();
    }

    #[Test]
    #[TestWith(data: ['xiaom', 1])]
    #[TestWith(data: ['автоваз', 0])]
    #[TestWith(data: ['0000', 2])]
    #[TestWith(data: ['цена', 1])]
    #[TestWith(data: ['sa', 3])]
    #[TestWith(data: [null, 3])]
    public function it_filters_products_by_search_param(?string $search, int $resultCount): void
    {
        $data = [
            ['name' => 'Xiaomi', 'description' => 'лучшая цена на рынке', 'price' => 1500000],
            ['name' => 'samsung', 'description' => 'корейское качество', 'price' => 950000],
            ['name' => 'электрогитара', 'description' => 'отличный звук', 'price' => 999900],
        ];

        foreach ($data as $elem) {
            Product::factory()
                ->withName($elem['name'])
                ->withDescription($elem['description'])
                ->withPrice($elem['price'])
                ->create();
        }

        $this->getJson(route(self::ROUTE, [
            'search' => $search,
        ]))
            ->assertJsonCount($resultCount, 'data')
            ->assertOk();
    }

    #[Test]
    public function it_sorts_products_by_id_desc(): void
    {
        Product::factory()->count(4)->create();
        $lastProduct = Product::query()->latest('id')->first();

        $this->getJson(route(self::ROUTE))
            ->assertJsonPath('data.0.id', $lastProduct->id)
            ->assertOk();
    }

    #[Test]
    public function it_sorts_products_by_id_asc(): void
    {
        $firstProduct = Product::factory()
            ->count(3)
            ->create()
            ->first();

        $this->getJson(route(self::ROUTE, [
            'sorted_by' => 'asc',
        ]))
            ->assertJsonPath('data.0.id', $firstProduct->id)
            ->assertOk();
    }
}
