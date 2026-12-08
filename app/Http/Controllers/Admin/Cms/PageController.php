<?php

namespace App\Http\Controllers\Admin\Cms;

use App\Enums\AppTarget;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Cms\PageRequest;
use App\Models\ActivityLog;
use App\Models\Page;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** About, terms, privacy and other pages the apps load by slug (GET /api/v1/content/pages/{slug}). */
class PageController extends Controller
{
    /** Every content page by title, in one list without pagination. */
    public function index(): View
    {
        return view('admin.cms.pages.index', ['pages' => Page::orderBy('title')->get()]);
    }

    /** Blank form for a new page: both apps, active. */
    public function create(): View
    {
        return $this->form(new Page(['app' => AppTarget::Both, 'is_active' => true]));
    }

    /** Creates the page (HTML cleaned of scripts and unsafe tags) with its translations, and logs it; a blank slug comes from the title. */
    public function store(PageRequest $request): RedirectResponse
    {
        $page = Page::create($request->pageData());
        ActivityLog::record('created', "Created page “{$page->title}”", $page);

        return redirect()->route('admin.cms.pages.index')->with('success', __('Page created.'));
    }

    /** Edit form for the page's title, slug, target app, content and translations. */
    public function edit(Page $page): View
    {
        return $this->form($page);
    }

    /** Saves the page and logs it; the slug must stay unique, and languages not on the form keep their translations. */
    public function update(PageRequest $request, Page $page): RedirectResponse
    {
        $page->update($request->pageData($page));
        ActivityLog::record('updated', "Updated page “{$page->title}”", $page);

        return redirect()->route('admin.cms.pages.index')->with('success', __('Page updated.'));
    }

    /** Deletes the page for good and logs it; the apps then get "not found" for its slug. */
    public function destroy(Page $page): RedirectResponse
    {
        $page->delete();
        ActivityLog::record('deleted', "Deleted page “{$page->title}”", $page);

        return redirect()->route('admin.cms.pages.index')->with('success', __('Page deleted.'));
    }

    /** Shared create / edit form with the target-app choices. */
    private function form(Page $page): View
    {
        return view('admin.cms.pages.form', ['page' => $page, 'apps' => AppTarget::options()]);
    }
}
