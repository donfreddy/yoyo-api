<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** The audit trail of admin actions and important app and system events, newest first. Read-only. */
class ActivityLogController extends Controller
{
    /** "Who" filter values; any other value is an admin id. */
    private const BY_SYSTEM = 'system';

    private const BY_APP_USERS = 'app';

    /** Log entries, newest first, filtered by text, action, record type, dates, and who acted (system, riders & drivers, or an admin). */
    public function index(Request $request): View
    {
        $causer = (string) $request->query('causer');

        return view('admin.activity-logs.index', [
            'logs' => ActivityLog::withCauser()
                ->when($request->filled('search'), fn (Builder $query) => $query->where('description', 'like', '%'.trim($request->string('search')).'%'))
                ->when($request->filled('action'), fn (Builder $query) => $query->where('action', $request->string('action')->value()))
                ->when($request->filled('type'), fn (Builder $query) => $query->where('subject_type', $request->string('type')->value()))
                ->when($causer === self::BY_SYSTEM, fn (Builder $query) => $query->whereNull('causer_type'))
                ->when($causer === self::BY_APP_USERS, fn (Builder $query) => $query->where('causer_type', (new User)->getMorphClass()))
                ->when(ctype_digit($causer), fn (Builder $query) => $query->where('causer_type', (new Admin)->getMorphClass())->where('causer_id', (int) $causer))
                ->when($request->filled('from'), fn (Builder $query) => $query->whereDate('created_at', '>=', $request->date('from')))
                ->when($request->filled('to'), fn (Builder $query) => $query->whereDate('created_at', '<=', $request->date('to')))
                ->latest('id')
                ->paginate((int) setting('admin.per_page'))->withQueryString(),
            'actions' => $this->labels(ActivityLog::distinct()->orderBy('action')->pluck('action')->all()),
            'types' => $this->labels(ActivityLog::whereNotNull('subject_type')->distinct()->orderBy('subject_type')->pluck('subject_type')->all()),
            'causers' => [self::BY_SYSTEM => __('System'), self::BY_APP_USERS => __('Riders & drivers')]
                + Admin::withTrashed()->orderBy('name')->get(['id', 'name', 'deleted_at'])
                    ->mapWithKeys(fn (Admin $admin) => [$admin->id => $admin->trashed() ? __(':name (deleted)', ['name' => $admin->name]) : $admin->name])->all(),
        ]);
    }

    /** "wallet_adjusted" => "Wallet adjusted", keyed by the stored value. */
    private function labels(array $values): array
    {
        return array_combine($values, array_map(fn (string $value) => __(Str::ucfirst(str_replace('_', ' ', $value))), $values));
    }
}
