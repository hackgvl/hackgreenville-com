<?php

namespace HackGreenville\Api\Tests\Feature;

use App\Models\Event;
use App\Models\Org;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EventApiV1Test extends TestCase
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
            'sort_by unlisted column' => [['sort_by' => 'organization_id'], 'sort_by'],
            'sort_by sql fragment' => [['sort_by' => 'event_name; drop table events'], 'sort_by'],
            'sort_by array' => [['sort_by' => ['event_name']], 'sort_by'],
            'sort_direction sql fragment' => [['sort_by' => 'event_name', 'sort_direction' => 'asc, id desc'], 'sort_direction'],
            'per_page above max' => [['per_page' => 101], 'per_page'],
        ];
    }

    public function test_can_get_events_list()
    {
        $org = Org::factory()->create();
        $venue = Venue::factory()->create();

        $event = Event::factory()->create([
            'organization_id' => $org->id,
            'venue_id' => $venue->id,
            'active_at' => now(),
            'expire_at' => now()->addDays(1),
        ]);

        $response = $this->getJson('/api/v1/events');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'name',
                    'description',
                    'url',
                    'starts_at',
                    'ends_at',
                    'rsvp_count',
                    'status',
                    'is_paid',
                    'organization',
                    'venue',
                    'service',
                    'created_at',
                    'updated_at',
                ]
            ],
            'links',
            'meta',
        ]);

        $response->assertJsonPath('data.0.id', $event->event_uuid);
        $response->assertJsonPath('data.0.starts_at', $event->active_at->toISOString());
        $response->assertJsonPath('data.0.ends_at', $event->expire_at->toISOString());
    }

    public function test_can_filter_events_by_date_range()
    {
        $org = Org::factory()->create();
        $venue = Venue::factory()->create();

        $pastEvent = Event::factory()->create([
            'organization_id' => $org->id,
            'venue_id' => $venue->id,
            'active_at' => now()->subDays(10),
            'expire_at' => now()->subDays(9),
        ]);

        $futureEvent = Event::factory()->create([
            'organization_id' => $org->id,
            'venue_id' => $venue->id,
            'active_at' => now()->addDays(5),
            'expire_at' => now()->addDays(6),
        ]);

        $response = $this->getJson('/api/v1/events?start_date=' . now()->addDays(1)->format('Y-m-d'));

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $futureEvent->event_uuid);
    }

    public function test_can_paginate_events()
    {
        $org = Org::factory()->create();
        $venue = Venue::factory()->create();

        Event::factory()->count(20)->create([
            'organization_id' => $org->id,
            'venue_id' => $venue->id,
            'active_at' => now(),
            'expire_at' => now()->addDays(1),
        ]);

        $response = $this->getJson('/api/v1/events?per_page=10');

        $response->assertStatus(200);
        $response->assertJsonCount(10, 'data');
        $response->assertJsonPath('meta.per_page', 10);
        $response->assertJsonPath('meta.current_page', 1);
        $response->assertJsonPath('meta.last_page', 2);
    }

    public function test_can_filter_events_by_is_paid()
    {
        $org = Org::factory()->create();
        $venue = Venue::factory()->create();

        $free_event = Event::factory()->create([
            'organization_id' => $org->id,
            'venue_id' => $venue->id,
            'active_at' => now(),
            'expire_at' => now()->addDays(1),
            'is_paid' => false,
        ]);

        $paid_event = Event::factory()->create([
            'organization_id' => $org->id,
            'venue_id' => $venue->id,
            'active_at' => now(),
            'expire_at' => now()->addDays(1),
            'is_paid' => true,
        ]);

        // Test filtering for paid events
        $response = $this->getJson('/api/v1/events?is_paid=true');
        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $paid_event->event_uuid);
        $response->assertJsonPath('data.0.is_paid', true);

        // Test filtering for free events
        $response = $this->getJson('/api/v1/events?is_paid=false');
        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $free_event->event_uuid);
        $response->assertJsonPath('data.0.is_paid', false);
    }

    public function test_can_filter_events_by_is_paid_null()
    {
        $org = Org::factory()->create();
        $venue = Venue::factory()->create();

        $paid_event = Event::factory()->create([
            'organization_id' => $org->id,
            'venue_id' => $venue->id,
            'active_at' => now(),
            'expire_at' => now()->addDays(1),
            'is_paid' => true,
        ]);

        $free_event = Event::factory()->create([
            'organization_id' => $org->id,
            'venue_id' => $venue->id,
            'active_at' => now(),
            'expire_at' => now()->addDays(1),
            'is_paid' => false,
        ]);

        $unknown_event = Event::factory()->create([
            'organization_id' => $org->id,
            'venue_id' => $venue->id,
            'active_at' => now(),
            'expire_at' => now()->addDays(1),
            'is_paid' => null,
        ]);

        $response = $this->getJson('/api/v1/events?is_paid=null');
        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $unknown_event->event_uuid);
        $response->assertJsonPath('data.0.is_paid', null);
    }

    public function test_events_include_venue_slug()
    {
        $org = Org::factory()->create();
        $venue = Venue::factory()->create([
            'name' => 'Open Works',
            'slug' => 'openworks',
        ]);

        Event::factory()->create([
            'organization_id' => $org->id,
            'venue_id' => $venue->id,
            'active_at' => now(),
            'expire_at' => now()->addDays(1),
        ]);

        $response = $this->getJson('/api/v1/events');

        $response->assertStatus(200);
        $response->assertJsonPath('data.0.venue.name', 'Open Works');
        $response->assertJsonPath('data.0.venue.slug', 'openworks');
    }

    public function test_can_filter_events_by_venue_slug()
    {
        $org = Org::factory()->create();

        $matchingEvent = Event::factory()->create([
            'organization_id' => $org->id,
            'venue_id' => Venue::factory()->create([
                'name' => 'SynergyMill',
                'slug' => 'synergy-mill',
            ])->id,
            'active_at' => now(),
            'expire_at' => now()->addDays(1),
        ]);

        Event::factory()->create([
            'organization_id' => $org->id,
            'venue_id' => Venue::factory()->create([
                'name' => 'The Commons',
                'slug' => 'the-commons',
            ])->id,
            'active_at' => now(),
            'expire_at' => now()->addDays(1),
        ]);

        $response = $this->getJson('/api/v1/events?venue_slug=synergy');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $matchingEvent->event_uuid);
        $response->assertJsonPath('data.0.venue.name', 'SynergyMill');
        $response->assertJsonPath('data.0.venue.slug', 'synergy-mill');
    }

    public function test_venue_slug_filter_matches_custom_admin_slug()
    {
        $org = Org::factory()->create();

        $openWorksEvent = Event::factory()->create([
            'organization_id' => $org->id,
            'venue_id' => Venue::factory()->create([
                'name' => 'Open Works',
                'slug' => 'openworks',
            ])->id,
            'active_at' => now(),
            'expire_at' => now()->addDays(1),
        ]);

        Event::factory()->create([
            'organization_id' => $org->id,
            'venue_id' => Venue::factory()->create([
                'name' => 'The Commons',
                'slug' => 'the-commons',
            ])->id,
            'active_at' => now(),
            'expire_at' => now()->addDays(1),
        ]);

        $response = $this->getJson('/api/v1/events?venue_slug=openworks');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $openWorksEvent->event_uuid);
        $response->assertJsonPath('data.0.venue.name', 'Open Works');
        $response->assertJsonPath('data.0.venue.slug', 'openworks');
    }

    public function test_venue_slug_filter_normalizes_spaced_names()
    {
        $org = Org::factory()->create();

        $openWorksEvent = Event::factory()->create([
            'organization_id' => $org->id,
            'venue_id' => Venue::factory()->create([
                'name' => 'Open Works',
                'slug' => 'open-works',
            ])->id,
            'active_at' => now(),
            'expire_at' => now()->addDays(1),
        ]);

        Event::factory()->create([
            'organization_id' => $org->id,
            'venue_id' => Venue::factory()->create([
                'name' => 'The Commons',
                'slug' => 'the-commons',
            ])->id,
            'active_at' => now(),
            'expire_at' => now()->addDays(1),
        ]);

        $response = $this->getJson('/api/v1/events?venue_slug=Open%20Works');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $openWorksEvent->event_uuid);
        $response->assertJsonPath('data.0.venue.slug', 'open-works');
    }

    public function test_unslugable_venue_slug_filter_matches_nothing()
    {
        $org = Org::factory()->create();

        Event::factory()->create([
            'organization_id' => $org->id,
            'venue_id' => Venue::factory()->create([
                'name' => 'Open Works',
                'slug' => 'openworks',
            ])->id,
            'active_at' => now(),
            'expire_at' => now()->addDays(1),
        ]);

        $response = $this->getJson('/api/v1/events?venue_slug=---');

        $response->assertStatus(200);
        $response->assertJsonCount(0, 'data');
    }

    public function test_deleted_org_events_do_not_show()
    {
        $active_org = Org::factory()->create();
        $deleted_org = Org::factory()->create();
        $deleted_org->delete();

        $active_event = Event::factory()->create([
            'organization_id' => $active_org->id,
        ]);

        $deleted_event = Event::factory()->create([
            'organization_id' => $deleted_org->id,
        ]);

        $response = $this->getJson('/api/v1/events')
            ->assertSessionDoesntHaveErrors()
            ->assertStatus(200)
            ->assertDontSeeText($deleted_event->event_name)
            ->assertSeeText($active_event->event_name);

    }

    public function test_events_org_id_filter_matches_correct_org()
    {
        $org_1 = Org::factory()->create();
        $org_2 = Org::factory()->create();

        $org_1_event = Event::factory()->create([
            'organization_id' => $org_1->id,
        ]);
        $org_2_event = Event::factory()->create([
            'organization_id' => $org_2->id,
        ]);

        $this->getJson('/api/v1/events?org_id=' . $org_1->id . '')
            ->assertSessionDoesntHaveErrors()
            ->assertStatus(200)
            ->assertSeeText($org_1_event->event_name)
            ->assertDontSeeText($org_2_event->event_name);
    }

    public function test_events_org_id_filter_matches_on_exact_id()
    {
        $org_1 = Org::factory()->create([
            'id' => 9999,
        ]);
        $org_2 = Org::factory()->create([
            'id' => 999,
        ]);

        $org_1_event = Event::factory()->create([
            'organization_id' => $org_1->id,
        ]);
        $org_2_event = Event::factory()->create([
            'organization_id' => $org_2->id,
        ]);

        $this->getJson('/api/v1/events?org_id=' . 999 . '')
            ->assertSessionDoesntHaveErrors()
            ->assertStatus(200)
            ->assertDontSeeText($org_1_event->event_name)
            ->assertSeeText($org_2_event->event_name);
    }

    public function test_events_org_id_filter_errors_on_non_existent_org()
    {
        $non_existent_org_id = 9999;

        $this->getJson('/api/v1/events?org_id=' . $non_existent_org_id . '')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['org_id' => 'The selected organization does not exist.']);
    }

    public function test_empty_sort_direction_defaults_to_ascending()
    {
        $org = Org::factory()->create();
        $venue = Venue::factory()->create();

        foreach (['Z Event', 'A Event'] as $name) {
            Event::factory()->create([
                'event_name' => $name,
                'organization_id' => $org->id,
                'venue_id' => $venue->id,
                'active_at' => now(),
                'expire_at' => now()->addDays(1),
            ]);
        }

        $this->getJson('/api/v1/events?sort_by=event_name&sort_direction=')
            ->assertStatus(200)
            ->assertJsonPath('data.0.name', 'A Event');

        $this->getJson('/api/v1/events?sort_by=event_name')
            ->assertStatus(200)
            ->assertJsonPath('data.0.name', 'A Event');
    }

    #[DataProvider('invalidQueryParametersProvider')]
    public function test_rejects_invalid_query_parameters(array $params, string $error_key)
    {
        $this->getJson('/api/v1/events?' . http_build_query($params))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$error_key]);
    }
}
