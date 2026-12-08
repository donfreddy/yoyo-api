<?php

namespace App\Http\Controllers\Admin\Cms;

use App\Models\QuickMessage;

/** One-tap replies in the trip chat (GET /api/v1/content/quick-messages). */
class QuickMessageController extends ContentListController
{
    /** The list is stored as QuickMessage rows. */
    protected function model(): string
    {
        return QuickMessage::class;
    }

    /** Each reply's text is kept in the "message" column. */
    protected function field(): string
    {
        return 'message';
    }

    /** The pages' route names start with admin.cms.quick-messages. */
    protected function routeName(): string
    {
        return 'admin.cms.quick-messages';
    }

    /** Page title and subtitle, button and field labels, empty-list text and the activity-log name for quick messages. */
    protected function wording(): array
    {
        return [
            'title' => __('Quick messages'),
            'subtitle' => __('One-tap replies riders and drivers can send in the trip chat.'),
            'add' => __('Add message'),
            'label' => __('Message'),
            'empty' => __('No quick messages yet.'),
            'log' => 'quick message',
        ];
    }
}
