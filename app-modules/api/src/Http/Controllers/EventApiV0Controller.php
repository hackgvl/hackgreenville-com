<?php

namespace HackGreenville\Api\Http\Controllers;

use App\Models\Event;
use HackGreenville\Api\Http\Requests\EventApiV0Request;
use HackGreenville\Api\Resources\Events\V0\EventCollection;
use Illuminate\Database\Eloquent\Builder;

class EventApiV0Controller
{
    /**
     * Events API v0
     *
     * This API provides access to event data stored in the HackGreenville database.
     *
     * Please see the [Event API docs](https://github.com/hackgvl/hackgreenville-com/blob/develop/docs/EVENTS_API.md) for more information about the event API.
     *
     * @apiResource HackGreenville\Api\Resources\Events\V0\EventCollection
     * @apiResourceModel App\Models\Event states=forDocumentation
     */
    public function __invoke(EventApiV0Request $request)
    {
        $validated = $request->safe();

        return new EventCollection(
            resource: Event::query()
                ->with(['organization.tags', 'venue'])
                ->published()
                ->withActiveOrganization()
                ->filterByDateRange($validated->date('start_date'), $validated->date('end_date'))
                ->when($validated->filled('tags'), function (Builder $query) use ($validated) {
                    $query->whereHas('organization.tags', function (Builder $query) use ($validated) {
                        $query->where('id', $validated->integer('tags'));
                    });
                })
                ->oldest('active_at')
                ->get()
        );
    }
}
