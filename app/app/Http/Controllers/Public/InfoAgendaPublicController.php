<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Agenda;
use App\Models\Announcement;
use App\Services\Agenda\AgendaScheduleService;
use App\Services\Facility\FacilityScheduleService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class InfoAgendaPublicController extends Controller
{
    public function __construct(
        protected AgendaScheduleService $scheduleService
    ) {}

    public function index(Request $request)
    {
        $period = (string) $request->query('periode', 'minggu');
        if (! in_array($period, ['hari_ini', 'minggu', 'bulan'], true)) {
            $period = 'minggu';
        }

        $search = trim((string) $request->query('q', ''));
        $now = Carbon::now('Asia/Jakarta');

        $announcements = Announcement::active()
            ->whereIn('target_type', ['public', 'service'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('title', 'like', "%{$search}%")
                        ->orWhere('content', 'like', "%{$search}%");
                });
            })
            ->orderedByPriority()
            ->get();

        $agendas = collect();
        if (Schema::hasTable('agendas')) {
            $agendaQuery = Agenda::public()->activeSchedule()->ordered();

            if ($period === 'hari_ini') {
                $agendaQuery->forDate($now);
            } elseif ($period === 'bulan') {
                $agendaQuery->whereDate('agenda_date', '>=', $now->toDateString())
                    ->whereDate('agenda_date', '<=', $now->copy()->addDays(30)->toDateString());
            } else {
                $agendaQuery->upcoming(7);
            }

            if ($search !== '') {
                $agendaQuery->where(function ($sub) use ($search) {
                    $sub->where('title', 'like', "%{$search}%")
                        ->orWhere('location', 'like', "%{$search}%")
                        ->orWhere('organizer', 'like', "%{$search}%");
                });
            }

            $agendas = $agendaQuery->limit(50)->get();
        }

        $facilitySummary = [];
        if (Schema::hasTable('facilities') && class_exists(FacilityScheduleService::class)) {
            try {
                $facilitySummary = app(FacilityScheduleService::class)->getTodayFacilitySummary();
            } catch (\Throwable) {
                $facilitySummary = [];
            }
        }

        return view('public.info-agenda', [
            'announcements' => $announcements,
            'agendas' => $agendas,
            'period' => $period,
            'search' => $search,
            'todayLabel' => $now->translatedFormat('l, d F Y'),
            'scheduleService' => $this->scheduleService,
            'facilitySummary' => $facilitySummary,
        ]);
    }
}
