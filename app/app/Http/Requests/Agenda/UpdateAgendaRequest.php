<?php

namespace App\Http\Requests\Agenda;

use App\Models\Agenda;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAgendaRequest extends FormRequest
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
            'title' => ['required', 'string', 'min:3', 'max:180'],
            'category' => ['required', Rule::in(array_keys(Agenda::CATEGORIES))],
            'description' => ['nullable', 'string', 'max:2000'],
            'agenda_date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i', 'after:start_time'],
            'location' => ['required', 'string', 'min:2', 'max:180'],
            'organizer' => ['nullable', 'string', 'max:120'],
            'is_public' => ['nullable', 'boolean'],
            'status' => ['required', Rule::in(array_keys(Agenda::STATUSES))],
            'facility_slug' => ['nullable', 'string', 'max:140'],
            'blocks_facility_slot' => ['nullable', 'boolean'],
        ];
    }
}
