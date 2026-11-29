<?php

namespace HackGreenville\Api\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Org;
use HackGreenville\Api\Http\Requests\OrgsApiV1Request;
use HackGreenville\Api\Resources\Orgs\V1\OrganizationCollection;
use Illuminate\Database\Eloquent\Builder;

class OrgsApiV1Controller extends Controller
{
    /**
     * Organizations API v1
     *
     * This API provides access to organization data stored in the HackGreenville database.
     *
     * * Please see the [Organization API docs](https://github.com/hackgvl/hackgreenville-com/blob/develop/docs/ORGS_API.md) for more information about the organization API.
     *
     * @apiResource HackGreenville\Api\Resources\Orgs\V1\OrganizationCollection
     * @apiResourceModel App\Models\Org states=forDocumentation
     * @queryParam established_from integer The year the organization was established. Must be at least 1900. Must not be greater than current year. Example: null
     * @queryParam established_to integer The year the organization was dissolved. Must be at least 1900. Must not be greater than current year. Example: null
     */
    public function __invoke(OrgsApiV1Request $request)
    {
        $validated = $request->safe();

        $query = Org::query()
            ->when($validated->filled('tags'), function (Builder $query) use ($validated) {
                $query->whereHas('tags', function (Builder $query) use ($validated) {
                    $query->whereIn('id', $validated->input('tags'));
                });
            })
            ->when($validated->filled('title'), function (Builder $query) use ($validated) {
                $query->where('title', 'like', '%' . $validated->input('title') . '%');
            })
            ->when($validated->filled('city'), function (Builder $query) use ($validated) {
                $query->where('city', 'like', '%' . $validated->input('city') . '%');
            })
            ->when($validated->filled('focus_area'), function (Builder $query) use ($validated) {
                $query->where('focus_area', 'like', '%' . $validated->input('focus_area') . '%');
            })
            ->when($validated->filled('organization_type'), function (Builder $query) use ($validated) {
                $query->where('organization_type', $validated->input('organization_type'));
            })
            ->when($validated->filled('status'), function (Builder $query) use ($validated) {
                $query->where('status', $validated->input('status'));
            })
            ->when($validated->filled('established_from'), function (Builder $query) use ($validated) {
                $query->whereYear('established_at', '>=', $validated->input('established_from'));
            })
            ->when($validated->filled('established_to'), function (Builder $query) use ($validated) {
                $query->whereYear('established_at', '<=', $validated->input('established_to'));
            })
            ->when($validated->filled('sort_by'), function (Builder $query) use ($validated) {
                $query->orderBy($validated->input('sort_by'), $validated->input('sort_direction') ?? 'asc');
            }, function (Builder $query) {
                $query->orderBy('title', 'asc');
            });

        $perPage = $validated->input('per_page', 15);
        $organizations = $query->paginate($perPage);

        return new OrganizationCollection($organizations);
    }
}
