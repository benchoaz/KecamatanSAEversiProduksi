<?php

namespace App\Http\Controllers\Kecamatan;

use App\Actions\Agenda\CancelAgendaAction;
use App\Actions\Agenda\SaveAgendaAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agenda\StoreAgendaRequest;
use App\Http\Requests\Agenda\UpdateAgendaRequest;
use App\Models\Agenda;
use App\Models\Facility;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class AgendaAdminController extends Controller
{
    public function __construct(
        protected SaveAgendaAction $saveAgendaAction,
        protected CancelAgendaAction $cancelAgendaAction
    ) {}

    public function index(Request $request)
    {
        $filter = (string) $request->query('filter', 'upcoming');
        $search = trim((string) $request->query('q', ''));
        $today = Carbon::now('Asia/Jakarta')->toDateString();

        $query = Agenda::with('creator')->orderBy('agenda_date')->orderBy('start_time');

        if ($filter === 'today') {
            $query->whereDate('agenda_date', $today)->whereIn('status', [Agenda::STATUS_SCHEDULED, Agenda::STATUS_ONGOING]);
        } elseif ($filter === 'upcoming') {
            $query->whereDate('agenda_date', '>=', $today)->whereIn('status', [Agenda::STATUS_SCHEDULED, Agenda::STATUS_ONGOING]);
        } elseif ($filter === 'completed') {
            $query->where('status', Agenda::STATUS_COMPLETED)->latest('agenda_date');
        } elseif ($filter === 'cancelled') {
            $query->where('status', Agenda::STATUS_CANCELLED)->latest('updated_at');
        } else {
            $query->latest('agenda_date');
        }

        if ($search !== '') {
            $query->where(function ($sub) use ($search) {
                $sub->where('title', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%")
                    ->orWhere('organizer', 'like', "%{$search}%");
            });
        }

        $agendas = $query->paginate(15)->withQueryString();
        $facilityOptions = $this->getFacilityOptions();

        return view('kecamatan.agendas.index', compact('agendas', 'filter', 'search', 'facilityOptions'));
    }

    public function create()
    {
        $facilityOptions = $this->getFacilityOptions();

        return view('kecamatan.agendas.create', compact('facilityOptions'));
    }

    public function store(StoreAgendaRequest $request)
    {
        $data = $request->validated();
        $data['is_public'] = $request->boolean('is_public', true);
        $data['blocks_facility_slot'] = $request->boolean('blocks_facility_slot', false);
        $data['source_channel'] = Agenda::SOURCE_WEB;

        $result = $this->saveAgendaAction->execute(
            $data,
            auth()->user(),
            null,
            $request->boolean('force_resolve_conflicts', false)
        );

        if (! ($result['success'] ?? false)) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', $result['message'] ?? 'Terjadi bentrok jadwal fasilitas.');
        }

        return redirect()->route('kecamatan.agendas.index')->with('success', 'Agenda kegiatan berhasil disimpan.');
    }

    public function edit(Agenda $agenda)
    {
        $facilityOptions = $this->getFacilityOptions();

        return view('kecamatan.agendas.edit', compact('agenda', 'facilityOptions'));
    }

    public function update(UpdateAgendaRequest $request, Agenda $agenda)
    {
        $data = $request->validated();
        $data['is_public'] = $request->boolean('is_public');
        $data['blocks_facility_slot'] = $request->boolean('blocks_facility_slot');

        $result = $this->saveAgendaAction->execute(
            $data,
            auth()->user(),
            $agenda,
            $request->boolean('force_resolve_conflicts', false)
        );

        if (! ($result['success'] ?? false)) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', $result['message'] ?? 'Terjadi bentrok jadwal fasilitas.');
        }

        return redirect()->route('kecamatan.agendas.index')->with('success', 'Agenda kegiatan berhasil diperbarui.');
    }

    public function destroy(Agenda $agenda)
    {
        $this->cancelAgendaAction->execute($agenda, auth()->user());

        return redirect()->route('kecamatan.agendas.index')->with('success', 'Agenda kegiatan berhasil dibatalkan.');
    }

    /**
     * @return array<string, string>
     */
    protected function getFacilityOptions(): array
    {
        if (Schema::hasTable('facilities') && class_exists(Facility::class)) {
            $fromDb = Facility::where('status', '!=', 'nonaktif')->orderBy('sort_order')->pluck('name', 'slug')->all();
            if ($fromDb !== []) {
                return $fromDb;
            }
        }

        return [
            'aula-pendopo-kantor' => 'Aula / Pendopo Kantor',
            'lapangan-kecamatan' => 'Lapangan Kecamatan',
        ];
    }
}
