<?php

namespace App\Http\Controllers\Admin\Cms;

use App\Models\CancellationReason;

/** Reasons offered when a rider or driver cancels a ride (GET /api/v1/content/cancellation-reasons). */
class CancellationReasonController extends ContentListController
{
    /** The list is stored as CancellationReason rows. */
    protected function model(): string
    {
        return CancellationReason::class;
    }

    /** Each reason's text is kept in the "reason" column. */
    protected function field(): string
    {
        return 'reason';
    }

    /** The pages' route names start with admin.cms.cancellation-reasons. */
    protected function routeName(): string
    {
        return 'admin.cms.cancellation-reasons';
    }

    /** Page title and subtitle, button and field labels, empty-list text and the activity-log name for cancellation reasons. */
    protected function wording(): array
    {
        return [
            'title' => __('Cancellation reasons'),
            'subtitle' => __('Reasons riders and drivers choose from when they cancel a ride.'),
            'add' => __('Add reason'),
            'label' => __('Reason'),
            'empty' => __('No cancellation reasons yet.'),
            'log' => 'cancellation reason',
        ];
    }
}
