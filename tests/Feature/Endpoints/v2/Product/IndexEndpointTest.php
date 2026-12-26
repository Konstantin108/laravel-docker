<?php

namespace Tests\Feature\Endpoints\v2\Product;

use App\Clients\Elasticsearch\Contracts\ElasticsearchClientContract;
use App\Clients\Elasticsearch\Exceptions\ElasticsearchApiException;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\Fluent\AssertableJson;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

#[Group(name: 'Feature')]
#[Group(name: 'API')]
#[Group(name: 'v2')]
#[Group(name: 'Product')]
final class IndexEndpointTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var non-empty-string
     */
    private const ROUTE = 'api.v2.products.index';

    #[Test]
    public function it_returns_paginated_products_when_no_params_provided(): void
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
            ->assertOk();
    }

    #[Test]
    #[TestWith(data: ['page', '2s'])]
    #[TestWith(data: ['per_page', 's'])]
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
    public function it_sorts_products_by_id_asc(): void
    {
        $products = Product::factory()->count(3)->create()->first();

        $this->getJson(route(self::ROUTE, [
            'sorted_by' => 'asc',
        ]))
            ->assertJsonPath('data.0.id', $products->min('id'))
            ->assertOk();
    }

    #[Test]
    public function it_paginates_products_when_page_param_is_given(): void
    {
        $count = 13;
        Product::factory()->count($count)->create();

        $page = 2;
        $perPage = 9;

        $response = $this->getJson(route(self::ROUTE, [
            'page' => $page,
            'per_page' => $perPage,
        ]))
            ->assertJsonCount($count - $perPage, 'data')
            ->assertOk();

        foreach ($response->json('data') as $elem) {
            $this->assertGreaterThan($count - $perPage, $elem['id']);
        }
    }

    #[Test]
    public function it_limits_products_per_page_when_per_page_param_is_given(): void
    {
        Product::factory()->count(3)->create();
        $perPage = 1;

        $this->getJson(route(self::ROUTE, [
            'per_page' => $perPage,
        ]))
            ->assertJsonCount($perPage, 'data')
            ->assertOk();
    }

    #[Test]
    public function it_throws_exception_with_stack_trace_when_elasticsearch_fails_in_development_environment(): void
    {
        Product::factory()->count(3)->create();

        $exceptionMessage = 'Index search error.';

        $this->mock(
            ElasticsearchClientContract::class,
            static function (MockInterface $client) use ($exceptionMessage): void {
                $client->shouldReceive('search')
                    ->once()
                    ->andThrow(new ElasticsearchApiException($exceptionMessage));
            });

        $this->expectException(ElasticsearchApiException::class);
        $this->expectExceptionMessage($exceptionMessage);

        $this->withoutExceptionHandling()
            ->getJson(route(self::ROUTE))
            ->assertInternalServerError();
    }

    #[Test]
    public function it_returns_json_error_when_elasticsearch_fails_in_production_environment(): void
    {
        config(['app.debug' => false]);

        Product::factory()->count(3)->create();
        $exceptionMessage = 'Index search error.';

        $this->mock(
            ElasticsearchClientContract::class,
            static function (MockInterface $client) use ($exceptionMessage): void {
                $client->shouldReceive('search')
                    ->once()
                    ->andThrow(new ElasticsearchApiException($exceptionMessage));
            });

        $this->getJson(route(self::ROUTE))
            ->assertJson(['message' => 'Server Error'])
            ->assertHeader('Content-Type', 'application/json')
            ->assertInternalServerError();
    }

    #[Test]
    public function it_returns_paginated_products_with_valid_structure(): void
    {
        Product::factory()->count(4)->create();

        $this->getJson(route(self::ROUTE))
            ->assertJson(static function (AssertableJson $json): AssertableJson {
                return $json->has('data', static function (AssertableJson $data): void {
                    $data->each(static function (AssertableJson $item): void {
                        $item->whereAllType([
                            'id' => ['integer'],
                            'name' => ['string'],
                            'category_name' => ['string'],
                            'price' => ['integer'],
                            'category_id' => ['integer'],
                            'description' => ['string', 'null'],
                            'category_description' => ['string', 'null'],
                            'created_at' => ['string', 'null'],
                            'updated_at' => ['string', 'null'],
                        ]);
                    });
                })
                    ->etc();
            })
            ->assertOk();
    }
}
