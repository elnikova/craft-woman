<?php

namespace Modules\Identity\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\Search;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Identity\Application\Contracts\MakerWorkIndex;
use Modules\Identity\Infrastructure\Persistence\MakerProfile;
use Modules\Identity\Presentation\Http\Resources\MakerProfileResource;

/** Public Maker directory. */
class MakerController extends Controller
{
    public function __construct(private readonly MakerWorkIndex $work) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'size:2'],
            'city' => ['nullable', 'string', 'max:120'],
            'craft' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:newest,rating,name'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:48'],
        ]);

        $query = MakerProfile::query()->approved();

        if ($term = trim($request->string('q')->toString())) {
            // Name, short bio, story in every language, city, and the tags and crafts of their work
            $query->where(fn ($q) => Search::where($q, ['display_name', 'bio', 'story', 'city', ...Search::translations(['bio', 'story'])], $term)
                ->orWhereIn('uuid', $this->work->makerUuidsMatching($term)));
        }
        if ($country = $request->string('country')->upper()->toString()) {
            $query->where('country_code', $country);
        }
        if ($city = trim($request->string('city')->toString())) {
            Search::where($query, ['city'], $city, Search::EXACT);
        }
        if ($craft = $request->string('craft')->toString()) {
            $query->whereIn('uuid', $this->work->makerUuidsInCategory($craft));
        }

        match ($request->string('sort')->toString()) {
            'rating' => $query->orderByRaw('rating_avg is null')->orderByDesc('rating_avg')->orderByDesc('rating_count'),
            'name' => $query->orderBy('display_name'),
            default => $query->orderByDesc('approved_at'),
        };
        // A stable order, so "show more" never repeats or skips a Maker with the same date, rating or name
        $query->orderBy('uuid');

        // Administrators also see the owner of each profile
        if ($request->user()?->isAdmin()) {
            $query->with('user');
        }

        $page = $query->paginate($request->integer('per_page', 12) ?: 12)->withQueryString();

        // Filter options don't depend on the page, so "show more" doesn't recount them
        return MakerProfileResource::collection($page)
            ->additional($page->currentPage() === 1 ? ['meta' => ['filters' => $this->filters()]] : []);
    }

    /**
     * Options for the directory filters, over all public Makers so choices don't vanish while filtering.
     *
     * @return array{countries: list<array{code: string, count: int}>, cities: list<array{name: string, country_code: string, count: int}>, crafts: list<array{slug: string, name: string, count: int}>}
     */
    private function filters(): array
    {
        $public = fn () => MakerProfile::query()->approved()->toBase();

        return [
            'countries' => $public()->whereNotNull('country_code')
                ->groupBy('country_code')->orderByDesc(DB::raw('count(*)'))->orderBy('country_code')
                ->get(['country_code as code', DB::raw('count(*) as count')])
                ->map(fn ($r) => ['code' => $r->code, 'count' => (int) $r->count])->all(),
            'cities' => $public()->whereNotNull('city')->where('city', '!=', '')
                ->groupBy('city', 'country_code')->orderBy('city')
                ->get(['city as name', 'country_code', DB::raw('count(*) as count')])
                ->map(fn ($r) => ['name' => $r->name, 'country_code' => $r->country_code, 'count' => (int) $r->count])->all(),
            'crafts' => $this->work->crafts($public()->select('uuid')),
        ];
    }

    public function show(Request $request, string $slug): MakerProfileResource
    {
        $profile = MakerProfile::query()->where('slug', $slug)->firstOrFail();

        // Unapproved profiles are hidden from the public: 404, not 403, so their existence isn't revealed.
        abort_unless(Gate::forUser($request->user())->allows('view', $profile), 404);

        return MakerProfileResource::make($profile);
    }
}
