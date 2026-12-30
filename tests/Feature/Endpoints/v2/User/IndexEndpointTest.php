<?php

namespace Tests\Feature\Endpoints\v2\User;

// TODO kpstya добавить изображение в письма

use App\Clients\Elasticsearch\Contracts\ElasticsearchClientContract;
use App\Clients\Elasticsearch\Exceptions\ElasticsearchApiException;
use App\Models\User;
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
#[Group(name: 'User')]
final class IndexEndpointTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var non-empty-string
     */
    private const ROUTE = 'api.v2.users.index';

    #[Test]
    public function it_returns_paginated_users_when_no_params_provided(): void
    {
        $count = 3;
        User::factory()->count($count)->hasContact()->create();

        $this->getJson(route(self::ROUTE))
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'name',
                        'email',
                        'reserve_email',
                        'phone',
                        'telegram',
                        'email_verified_at',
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
        User::factory()->count(3)->hasContact()->create();

        $this->getJson(route(self::ROUTE, [
            $param => $value,
        ]))
            ->assertInvalid([$param])
            ->assertUnprocessable();
    }

    #[Test]
    public function it_sorts_users_by_id_desc(): void
    {
        $users = User::factory()->count(5)->create();

        $this->getJson(route(self::ROUTE))
            ->assertJsonPath('data.0.id', $users->max('id'))
            ->assertOk();
    }

    #[Test]
    public function it_sorts_users_by_id_asc(): void
    {
        $users = User::factory()->count(3)->create();

        $this->getJson(route(self::ROUTE, [
            'sorted_by' => 'asc',
        ]))
            ->assertJsonPath('data.0.id', $users->min('id'))
            ->assertOk();
    }

    #[Test]
    public function it_paginates_users_when_page_param_is_given(): void
    {
        $count = 13;
        User::factory()->count($count)->hasContact()->create();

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
    public function it_limits_users_per_page_when_per_page_param_is_given(): void
    {
        User::factory()->count(3)->hasContact()->create();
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
        User::factory()->count(3)->hasContact()->create();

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

        User::factory()->count(3)->hasContact()->create();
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
    public function it_returns_paginated_users_with_valid_structure(): void
    {
        User::factory()->count(4)->hasContact()->create();

        $this->getJson(route(self::ROUTE))
            ->assertJson(static function (AssertableJson $json): AssertableJson {
                return $json->has('data', static function (AssertableJson $data): void {
                    $data->each(static function (AssertableJson $item): void {
                        $item->whereAllType([
                            'id' => ['integer'],
                            'name' => ['string'],
                            'email' => ['string'],
                            'reserve_email' => ['string', 'null'],
                            'phone' => ['string', 'null'],
                            'telegram' => ['string', 'null'],
                            'email_verified_at' => ['string', 'null'],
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
