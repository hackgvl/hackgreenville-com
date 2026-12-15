<?php

namespace HackGreenville\Api\Tests\Feature;

use App\Models\Event;
use App\Models\Tag;
use Tests\DatabaseTestCase;

class EventApiV0Test extends DatabaseTestCase
{
    public function test_event_api_v0_return_correct_data(): void
    {
        // Lock-in the time
        $this->travelTo(now());

        $event = Event::factory()->create([
            'cancelled_at' => now(),
        ]);

        $tag = Tag::factory()->create();

        $event->organization->tags()->attach($tag->id);

        $this->getJson(route('api.v0.events.index'))
            ->assertSessionDoesntHaveErrors()
            ->assertExactJson([
                [
                    'event_name' => $event->event_name,
                    'group_name' => $event->group_name,
                    'group_url' => $event->organization->uri,
                    'is_paid' => $event->is_paid,
                    'url' => $event->url(),
                    'time' => $event->active_at->toISOString(),
                    'tags' => $event->organization->tags->first()->id,
                    'rsvp_count' => $event->rsvp_count,
                    'created_at' => $event->created_at->toISOString(),
                    'description' => $event->description,
                    'uuid' => $event->event_uuid,
                    'data_as_of' => now()->toISOString(),
                    'status' => 'cancelled',
                    'service_id' => $event->service_id,
                    'service' => $event->service->value,
                    'venue' => [
                        'name' => $event->venue->name,
                        'address' => $event->venue->address,
                        'city' => $event->venue->city,
                        'state' => $event->venue->state,
                        'zip' => $event->venue->zipcode,
                        'country' => $event->venue->country,
                        'lat' => $event->venue->lat,
                        'lon' => $event->venue->lng,
                    ],
                ],
            ]);
    }

    public function test_event_api_v0_deleted_organization_event_does_not_show(): void
    {
        // Lock-in the time
        $this->travelTo(now());

        $event_org_deleted = Event::factory()->create([
            'cancelled_at' => now(),
        ]);
        $event_org_deleted->organization->delete();

        $event_org_active = Event::factory()->create([
            'cancelled_at' => now(),
        ]);

        $this->getJson(route('api.v0.events.index'))
            ->assertSessionDoesntHaveErrors()
            ->assertStatus(200)
            ->assertDontSeeText($event_org_deleted->event_name)
            ->assertSeeText($event_org_active->event_name);
    }

    public function test_event_api_v0_can_filter_by_tag(): void
    {
        $tag = Tag::factory()->create();

        $tagged_event = Event::factory()->create();
        $tagged_event->organization->tags()->attach($tag->id);

        $untagged_event = Event::factory()->create();

        $this->getJson(route('api.v0.events.index', ['tags' => $tag->id]))
            ->assertSessionDoesntHaveErrors()
            ->assertStatus(200)
            ->assertJsonCount(1)
            ->assertSeeText($tagged_event->event_name)
            ->assertDontSeeText($untagged_event->event_name);
    }

    public function test_event_api_v0_can_filter_by_date_range(): void
    {
        $in_range_event = Event::factory()->create([
            'active_at' => '2026-03-15 18:00:00',
        ]);
        $before_range_event = Event::factory()->create([
            'active_at' => '2026-02-28 18:00:00',
        ]);
        $after_range_event = Event::factory()->create([
            'active_at' => '2026-04-01 18:00:00',
        ]);

        $this->getJson(route('api.v0.events.index', [
            'start_date' => '2026-03-01',
            'end_date' => '2026-03-31',
        ]))
            ->assertSessionDoesntHaveErrors()
            ->assertStatus(200)
            ->assertJsonCount(1)
            ->assertSeeText($in_range_event->event_name)
            ->assertDontSeeText($before_range_event->event_name)
            ->assertDontSeeText($after_range_event->event_name);
    }

    public function test_event_api_v0_rejects_invalid_filters(): void
    {
        $this->getJson(route('api.v0.events.index', ['tags' => 'abc']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tags']);

        $this->getJson(route('api.v0.events.index', [
            'start_date' => '2026-03-31',
            'end_date' => '2026-03-01',
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['start_date', 'end_date']);
    }
}
