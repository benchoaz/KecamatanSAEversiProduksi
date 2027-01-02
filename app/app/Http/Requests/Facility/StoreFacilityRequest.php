<?php

namespace App\Http\Requests\Facility;

use App\Models\Facility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFacilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'category' => ['required', Rule::in(array_keys(Facility::CATEGORIES))],
            'description' => ['nullable', 'string', 'max:2000'],
            'location_detail' => ['nullable', 'string', 'max:255'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'open_time' => ['required', 'date_format:H:i'],
            'close_time' => ['required', 'date_format:H:i', 'after:open_time'],
            'allow_night_slot' => ['nullable', 'boolean'],
            'buffer_minutes' => ['required', 'integer', 'min:0', 'max:360'],
            'min_lead_days' => ['required', 'integer', 'min:0', 'max:30'],
            'max_advance_days' => ['required', 'integer', 'min:1', 'max:365'],
            'max_duration_days' => ['required', 'integer', 'min:1', 'max:30'],
            'require_letter' => ['nullable', 'boolean'],
            'amenities_text' => ['nullable', 'string', 'max:1000'],
            'rules_text' => ['nullable', 'string', 'max:3000'],
            'status' => ['required', Rule::in(array_keys(Facility::STATUSES))],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ];
    }
}
