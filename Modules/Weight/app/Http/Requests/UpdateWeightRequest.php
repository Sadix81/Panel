<?php

namespace Modules\Weight\Http\Requests;

use Illuminate\Validation\Rule;

class UpdateWeightRequest extends CreateWeightRequest
{
    protected function legacyRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:20', Rule::unique('weights')->ignore($this->route('weight'))],
            'weight_value' => ['sometimes', 'numeric', 'min:0'],
        ];
    }
}
