<?php

namespace App\Http\Controllers\Admin\Cms;

use App\Enums\AppTarget;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Support\Translations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Short, ordered, translatable lists the apps offer (quick chat replies, cancellation reasons). Subclasses name
 * the model, its text column, their route and wording; the pages and validation are shared.
 */
abstract class ContentListController extends Controller
{
    /** @return class-string<Model> */
    abstract protected function model(): string;

    abstract protected function field(): string;

    /** Route name prefix, e.g. "admin.cms.quick-messages". */
    abstract protected function routeName(): string;

    /** @return array{title: string, subtitle: string, add: string, label: string, empty: string, log: string} */
    abstract protected function wording(): array;

    /** The entries grouped by app, then in display order, on tabs by target app: all, rider, driver or both. */
    public function index(Request $request): View
    {
        $app = in_array($request->query('app'), AppTarget::values(), true) ? $request->query('app') : 'all';

        return view('admin.cms.lists.index', $this->shared() + [
            'items' => $this->model()::query()->when($app !== 'all', fn ($query) => $query->where('app', $app))
                ->orderBy('app')->orderBy('sort_order')->orderBy('id')
                ->paginate((int) setting('admin.per_page'))->withQueryString(),
            'app' => $app,
            'tabs' => ['all' => __('All')] + AppTarget::options(),
        ]);
    }

    /** Blank form for a new entry: both apps, sort order 0, active. */
    public function create(): View
    {
        return view('admin.cms.lists.form', $this->shared() + ['item' => new ($this->model())(['app' => AppTarget::Both, 'sort_order' => 0, 'is_active' => true])]);
    }

    /** Adds the entry with its translations and logs it. */
    public function store(Request $request): RedirectResponse
    {
        $item = $this->model()::create($this->validated($request));
        $this->log('created', $item);

        return redirect()->route($this->routeName().'.index')->with('success', __('Saved.'));
    }

    /** Edit form for one entry; 404 when the id does not exist. */
    public function edit(string $item): View
    {
        return view('admin.cms.lists.form', $this->shared() + ['item' => $this->model()::findOrFail($item)]);
    }

    /** Saves the text, app, order, active switch and translations, and logs the change; 404 for an unknown id. */
    public function update(Request $request, string $item): RedirectResponse
    {
        $model = $this->model()::findOrFail($item);
        $model->update($this->validated($request, $model));
        $this->log('updated', $model);

        return redirect()->route($this->routeName().'.index')->with('success', __('Saved.'));
    }

    /** Deletes the entry for good and logs it; 404 for an unknown id. */
    public function destroy(string $item): RedirectResponse
    {
        $model = $this->model()::findOrFail($item);
        $model->delete();
        $this->log('deleted', $model);

        return redirect()->route($this->routeName().'.index')->with('success', __('Deleted.'));
    }

    /** Validates the text (up to 255 characters), target app, sort order and active switch; languages not on the form keep their translations. */
    private function validated(Request $request, ?Model $item = null): array
    {
        $field = $this->field();
        $data = $request->validate([
            $field => ['required', 'string', 'max:255'],
            'app' => ['required', Rule::enum(AppTarget::class)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['boolean'],
        ] + Translations::rules([$field => ['max:255']]));

        return [
            $field => $data[$field],
            'app' => $data['app'],
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active'),
            'translations' => Translations::fromRequest($request, [$field], $item?->translations),
        ];
    }

    /** Records the change on the activity log, quoting the first 60 characters of the text. */
    private function log(string $action, Model $item): void
    {
        ActivityLog::record($action, ucfirst($action).' '.$this->wording()['log'].' “'.str($item->{$this->field()})->limit(60).'”', $item);
    }

    /** View data both pages need: the text column, route prefix, the subclass's wording and the app choices. */
    private function shared(): array
    {
        return ['field' => $this->field(), 'routeName' => $this->routeName(), 'wording' => $this->wording(), 'apps' => AppTarget::options()];
    }
}
