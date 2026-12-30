<?php

namespace App\Http\Controllers;

use App\Enums\CourseLevel;
use App\Enums\CourseStatus;
use App\Enums\ProductType;
use App\Models\Course;
use App\Models\Product;
use App\Models\Video;
use App\Models\VideoProgress;
use App\Services\Access\Access;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The public website, generated from the one catalogue in the database
 * (no more copy-pasted course pages, and no drift between the site and the Excel).
 */
class CatalogueController extends Controller
{
    public function home(): View
    {
        return view('site.home', [
            'courses' => $this->published()->orderByDesc('published_on')->limit(6)->get(),
            'products' => $this->plans(),
            'courseCount' => Course::where('status', CourseStatus::Published)->count(),
        ]);
    }

    public function index(Request $request): View
    {
        $query = $this->published();
        $q = trim((string) $request->query('q', ''));
        $level = CourseLevel::tryFrom((string) $request->query('level', ''));

        if ($level !== null) {
            $query->where('level', $level);
        }

        if ($q !== '') {
            $query->whereRaw("search_vector @@ websearch_to_tsquery('english', ?)", [$q])
                ->orderByRaw("ts_rank(search_vector, websearch_to_tsquery('english', ?)) DESC", [$q]);
        }

        return view('site.courses', [
            'courses' => $query->orderBy('title')->paginate(12)->withQueryString(),
            'levels' => CourseLevel::cases(),
            'level' => $level,
            'q' => $q,
        ]);
    }

    public function show(Request $request, Course $course, Access $access): View
    {
        $user = $request->user();
        $canWatch = $access->canWatch($user, $course);

        // Drafts are only visible to the staff who may watch them (admin, content).
        abort_if($course->status !== CourseStatus::Published && ! $canWatch, 404);

        $videos = $course->videos()->orderBy('position')->get();

        return view('site.course', [
            'course' => $course,
            'videos' => $videos,
            'completed' => $user === null ? collect() : VideoProgress::where('user_id', $user->id)
                ->whereIn('video_id', $videos->pluck('id'))->whereNotNull('completed_at')->pluck('video_id'),
            'canWatch' => $canWatch,
            'single' => Product::where('type', ProductType::Single)->where('active', true)->first(),
            'plans' => $this->plans(),
        ]);
    }

    public function pricing(): View
    {
        return view('site.pricing', ['products' => $this->plans()]);
    }

    /** Full-text search over course titles and descriptions, and lesson titles, summaries and descriptions (Postgres, ranked). */
    public function search(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $courses = collect();
        $videos = collect();

        if ($q !== '') {
            $courses = $this->published()
                ->whereRaw("search_vector @@ websearch_to_tsquery('english', ?)", [$q])
                ->orderByRaw("ts_rank(search_vector, websearch_to_tsquery('english', ?)) DESC", [$q])
                ->limit(10)->get();

            $videos = Video::query()
                ->with('course')
                ->whereHas('course', fn (Builder $c) => $c->where('status', CourseStatus::Published))
                ->whereRaw("search_vector @@ websearch_to_tsquery('english', ?)", [$q])
                ->orderByRaw("ts_rank(search_vector, websearch_to_tsquery('english', ?)) DESC", [$q])
                ->limit(20)->get();
        }

        return view('site.search', ['q' => $q, 'courses' => $courses, 'videos' => $videos]);
    }

    /** @return Builder<Course> */
    private function published(): Builder
    {
        return Course::query()
            ->where('status', CourseStatus::Published)
            ->withCount('videos')
            ->withSum('videos', 'duration_seconds');
    }

    /** @return Collection<int, Product> monthly, yearly, team: what the pricing table shows */
    private function plans(): Collection
    {
        return Product::query()->where('active', true)
            ->whereIn('type', [ProductType::Monthly, ProductType::Yearly, ProductType::Team])
            ->orderBy('price_excl_cents')->get();
    }
}
