<?php

namespace HackGreenville\Api\Tests\Feature;

use App\Models\Org;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrganizationApiV1Test extends TestCase
{
    use RefreshDatabase;

    /**
     * Only parameters whose values end up in the SQL itself (column names, sort
     * direction) or that bound how much work a request does (page size) need a
     * rejection case here. Plain where() filters are bound as parameters and are
     * covered by Laravel's own validation rules, so they don't need one.
     */
    public static function invalidQueryParametersProvider(): array
    {
        return [
            'sort_by unlisted column' => [['sort_by' => 'service_api_key'], 'sort_by'],
            'sort_by sql fragment' => [['sort_by' => 'title; drop table orgs'], 'sort_by'],
            'sort_by array' => [['sort_by' => ['title']], 'sort_by'],
            'sort_direction sql fragment' => [['sort_by' => 'title', 'sort_direction' => 'asc, id desc'], 'sort_direction'],
            'per_page above max' => [['per_page' => 101], 'per_page'],
        ];
    }

    public function test_can_get_organizations_list()
    {
        $org = Org::factory()->create();
        $tag = Tag::factory()->create();
        $org->tags()->attach($tag);

        $response = $this->getJson('/api/v1/organizations');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'title',
                    'path',
                    'city',
                    'service',
                    'service_api_key',
                    'focus_area',
                    'website_url',
                    'event_calendar_url',
                    'primary_contact',
                    'status',
                    'organization_type',
                    'established_year',
                    'tags',
                    'created_at',
                    'updated_at',
                ]
            ],
            'links',
            'meta',
        ]);

        $response->assertJsonPath('data.0.id', $org->id);
        $response->assertJsonPath('data.0.tags.0.id', $tag->id);
    }

    public function test_can_filter_organizations_by_tags()
    {
        $tag1 = Tag::factory()->create();
        $tag2 = Tag::factory()->create();

        $org1 = Org::factory()->create(['title' => 'Org with Tag 1']);
        $org1->tags()->attach($tag1);

        $org2 = Org::factory()->create(['title' => 'Org with Tag 2']);
        $org2->tags()->attach($tag2);

        $response = $this->getJson('/api/v1/organizations?tags[]=' . $tag1->id);

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $org1->id);
        $response->assertJsonPath('data.0.title', 'Org with Tag 1');
    }

    public function test_can_filter_organizations_by_title()
    {
        Org::factory()->create(['title' => 'First Organization']);
        Org::factory()->create(['title' => 'Second Organization']);
        Org::factory()->create(['title' => 'Different Name']);

        $response = $this->getJson('/api/v1/organizations?title=Organization');

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'data');
    }

    public function test_can_paginate_organizations()
    {
        Org::factory()->count(20)->create();

        $response = $this->getJson('/api/v1/organizations?per_page=10');

        $response->assertStatus(200);
        $response->assertJsonCount(10, 'data');
        $response->assertJsonPath('meta.per_page', 10);
        $response->assertJsonPath('meta.current_page', 1);
        $response->assertJsonPath('meta.last_page', 2);
    }

    public function test_can_sort_organizations()
    {
        Org::factory()->create(['title' => 'Z Organization']);
        Org::factory()->create(['title' => 'A Organization']);

        $response = $this->getJson('/api/v1/organizations?sort_by=title&sort_direction=asc');

        $response->assertStatus(200);
        $response->assertJsonPath('data.0.title', 'A Organization');

        $response = $this->getJson('/api/v1/organizations?sort_by=title&sort_direction=desc');

        $response->assertStatus(200);
        $response->assertJsonPath('data.0.title', 'Z Organization');
    }

    public function test_empty_sort_direction_defaults_to_ascending()
    {
        Org::factory()->create(['title' => 'Z Organization']);
        Org::factory()->create(['title' => 'A Organization']);

        $this->getJson('/api/v1/organizations?sort_by=title&sort_direction=')
            ->assertStatus(200)
            ->assertJsonPath('data.0.title', 'A Organization');

        $this->getJson('/api/v1/organizations?sort_by=title')
            ->assertStatus(200)
            ->assertJsonPath('data.0.title', 'A Organization');
    }

    #[DataProvider('invalidQueryParametersProvider')]
    public function test_rejects_invalid_query_parameters(array $params, string $error_key)
    {
        $this->getJson('/api/v1/organizations?' . http_build_query($params))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$error_key]);
    }
}
