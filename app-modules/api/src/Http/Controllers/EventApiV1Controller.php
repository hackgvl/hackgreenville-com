<?php

namespace HackGreenville\Api\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Event;
use HackGreenville\Api\Http\Requests\EventApiV1Request;
use HackGreenville\Api\Resources\Events\V1\EventCollection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class EventApiV1Controller extends Controller
{
    /**
     * Events API v1
     *
     * This API provides access to event data stored in the HackGreenville database.
     *
     * * Please see the [Event API docs](https://github.com/hackgvl/hackgreenville-com/blob/develop/docs/EVENTS_API.md) for more information about the event API.
     *
     * @apiResource HackGreenville\Api\Resources\Events\V1\EventCollection
     * @apiResourceModel App\Models\Event states=forDocumentation
     */
    public function __invoke(EventApiV1Request $request)
    {
        $validated = $request->safe();

        $query = Event::query()
            ->with(['organization', 'venue'])
            ->published()
            ->withActiveOrganization()
            ->filterByDateRange($validated->date('start_date'), $validated->date('end_date'))
            ->when($validated->filled('tags'), function (Builder $query) use ($validated) {
                $query->whereHas('organization.tags', function (Builder $query) use ($validated) {
                    $query->whereIn('id', $validated->input('tags'));
                });
            })
            ->when($validated->filled('name'), function (Builder $query) use ($validated) {
                $query->where('event_name', 'like', '%' . $validated->input('name') . '%');
            })
            ->when($validated->filled('org_id'), function (Builder $query) use ($validated) {
                $query->where('organization_id', $validated->integer('org_id'));
            })
            ->when($validated->filled('org_name'), function (Builder $query) use ($validated) {
                $query->where('group_name', 'like', '%' . $validated->input('org_name') . '%');
            })
            ->when($validated->filled('service'), function (Builder $query) use ($validated) {
                $query->where('service', $validated->input('service'));
            })
            ->when($validated->filled('min_rsvp'), function (Builder $query) use ($validated) {
                $query->where('rsvp_count', '>=', $validated->integer('min_rsvp'));
            })
            ->when($validated->filled('max_rsvp'), function (Builder $query) use ($validated) {
                $query->where('rsvp_count', '<=', $validated->integer('max_rsvp'));
            })
            ->when($validated->filled('venue_slug'), function (Builder $query) use ($validated) {
                // Str::slug() also strips LIKE metacharacters (% and _), so extra wildcard escaping is unnecessary.
                $normalized = Str::slug($validated->input('venue_slug'));

                if ($normalized === '') {
                    return $query->whereRaw('0 = 1');
                }

                $query->whereHas('venue', function (Builder $query) use ($normalized) {
                    $query->whereLike('slug', '%' . $normalized . '%');
                });
            })
            ->when($validated->filled('venue_city'), function (Builder $query) use ($validated) {
                $query->whereHas('venue', function (Builder $query) use ($validated) {
                    $query->where('city', 'like', '%' . $validated->input('venue_city') . '%');
                });
            })
            ->when($validated->filled('venue_state'), function (Builder $query) use ($validated) {
                $query->whereHas('venue', function (Builder $query) use ($validated) {
                    $query->where('state', $validated->input('venue_state'));
                });
            })
            ->when($validated->filled('sort_by'), function (Builder $query) use ($validated) {
                $query->orderBy($validated->input('sort_by'), $validated->input('sort_direction') ?? 'asc');
            }, function (Builder $query) {
                $query->orderBy('active_at', 'asc');
            })
            ->when($validated->filled('is_paid'), function (Builder $query) use ($validated) {
                $param = $validated->input('is_paid');
                $is_null = $param === "null";

                if ($is_null) {
                    return $query->whereNull('is_paid');
                }

                $query->where('is_paid', $param === "true");
            });

        $perPage = $validated->input('per_page', 15);
        $events = $query->paginate($perPage);

        return new EventCollection($events);
    }
}
