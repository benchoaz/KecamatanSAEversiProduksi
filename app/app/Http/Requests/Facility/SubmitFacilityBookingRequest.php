<?php

namespace App\Http\Requests\Facility;

use App\Models\FacilityBooking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitFacilityBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'facility_id' => ['required', 'integer', 'exists:facilities,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'applicant_type' => ['required', Rule::in(array_keys(FacilityBooking::APPLICANT_TYPES))],
            'applicant_name' => ['required', 'string', 'min:2', 'max:120'],
            'organization_name' => ['nullable', 'string', 'max:150'],
            'applicant_phone' => ['required', 'string', 'min:9', 'max:25'],
            'desa_id' => ['nullable', 'integer', 'exists:desa,id'],
            'outside_region_label' => ['nullable', 'string', 'max:120'],
            'event_title' => ['required', 'string', 'min:3', 'max:180'],
            'event_category' => ['nullable', 'string', 'max:60'],
            'estimated_attendees' => ['nullable', 'integer', 'min:1', 'max:50000'],
            'requested_amenities' => ['nullable', 'array'],
            'requested_amenities.*' => ['string', 'max:80'],
            'event_notes' => ['nullable', 'string', 'max:1000'],
            'is_public_activity' => ['nullable', 'boolean'],
            'agreed_rules' => ['accepted'],
            'letter_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:3072'],
        ];
    }
}
