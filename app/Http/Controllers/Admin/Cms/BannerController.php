<?php

namespace App\Http\Controllers\Admin\Cms;

use App\Enums\AppTarget;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Cms\BannerRequest;
use App\Models\ActivityLog;
use App\Models\Banner;
use App\Models\Zone;
use App\Services\Media\FileUploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Home-screen banners, optionally limited to a zone and a time window (GET /api/v1/content/banners). */
class BannerController extends Controller
{
    private const DIRECTORY = 'banners';

    /** Saves and removes the banner images on the public upload disk. */
    public function __construct(private readonly FileUploadService $files) {}

    /** Banners in display order (newest first on ties) with their zone, on tabs by target app: all, rider, driver or both. */
    public function index(Request $request): View
    {
        $app = in_array($request->query('app'), AppTarget::values(), true) ? $request->query('app') : 'all';

        return view('admin.cms.banners.index', [
            'banners' => Banner::with('zone:id,name')->when($app !== 'all', fn ($query) => $query->where('app', $app))
                ->orderBy('sort_order')->orderByDesc('id')
                ->paginate((int) setting('admin.per_page'))->withQueryString(),
            'app' => $app,
            'tabs' => ['all' => __('All')] + AppTarget::options(),
        ]);
    }

    /** Blank form for a new banner: rider app, sort order 0, active. */
    public function create(): View
    {
        return $this->form(new Banner(['app' => AppTarget::Rider, 'sort_order' => 0, 'is_active' => true]));
    }

    /** Creates the banner, saves its image (required for a new banner) on the public disk, and logs it. */
    public function store(BannerRequest $request): RedirectResponse
    {
        $banner = new Banner($request->safe()->except('image'));
        $banner->image = $this->files->storePublic($request->file('image'), self::DIRECTORY);
        $banner->save();
        ActivityLog::record('created', "Created banner “{$banner->title}”", $banner);

        return redirect()->route('admin.cms.banners.index')->with('success', __('Banner created.'));
    }

    /** Edit form with a preview of the current image. */
    public function edit(Banner $banner): View
    {
        return $this->form($banner);
    }

    /** Saves the banner and logs it; a new upload replaces the old image file, and no upload keeps it. */
    public function update(BannerRequest $request, Banner $banner): RedirectResponse
    {
        $banner->fill($request->safe()->except('image'));
        if ($request->hasFile('image')) {
            $banner->image = $this->files->storePublic($request->file('image'), self::DIRECTORY, $banner->getOriginal('image'));
        }
        $banner->save();
        ActivityLog::record('updated', "Updated banner “{$banner->title}”", $banner);

        return redirect()->route('admin.cms.banners.index')->with('success', __('Banner updated.'));
    }

    /** Deletes the banner for good, together with its image file, and logs it. */
    public function destroy(Banner $banner): RedirectResponse
    {
        $banner->delete();
        $this->files->deletePublic($banner->image);
        ActivityLog::record('deleted', "Deleted banner “{$banner->title}”", $banner);

        return redirect()->route('admin.cms.banners.index')->with('success', __('Banner deleted.'));
    }

    /** Shared create / edit form with the target apps, zones, tap actions and the app screens a banner can open. */
    private function form(Banner $banner): View
    {
        return view('admin.cms.banners.form', [
            'banner' => $banner,
            'apps' => AppTarget::options(),
            'zones' => Zone::selectOptions(),
            'actions' => Banner::actionLabels(),
            'screens' => [
                __('Both apps') => Banner::SCREENS[AppTarget::Both->value],
                __('Rider app only') => Banner::SCREENS[AppTarget::Rider->value],
                __('Driver app only') => Banner::SCREENS[AppTarget::Driver->value],
            ],
        ]);
    }
}
