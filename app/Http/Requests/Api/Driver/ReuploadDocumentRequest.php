<?php

namespace App\Http\Requests\Api\Driver;

use Illuminate\Foundation\Http\FormRequest;

/** Replace a rejected / expiring document; type and vehicle come from the original. */
class ReuploadDocumentRequest extends FormRequest
{
    /** Driver replacing a document: the file, number and expiry rules of the original document's type. */
    public function rules(): array
    {
        return StoreDocumentRequest::fileRules($this->route('document')?->document_type);
    }
}
