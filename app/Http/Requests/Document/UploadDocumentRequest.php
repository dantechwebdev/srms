<?php

namespace App\Http\Requests\Document;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UploadDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->is_admin;
    }

    public function rules(): array
    {
        return [
            'file'        => ['required', 'file', 'max:10240'], // 10MB, matches DocumentService::MAX_SIZE_MB
            'title'       => ['required', 'string', 'max:255'],
            'category'    => ['required', Rule::in(['admission', 'testimonial', 'staff_credential', 'notice', 'policy', 'certificate', 'other'])],
            'visibility'  => ['required', Rule::in(['owner_only', 'staff', 'public'])],
            'owner_type'  => ['nullable', Rule::in(['student', 'teacher'])],
            'owner_id'    => ['nullable', 'integer', 'required_with:owner_type',
                Rule::exists($this->input('owner_type') === 'teacher' ? 'teachers' : 'students', 'id')],
        ];
    }
}
