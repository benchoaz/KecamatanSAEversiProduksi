<?php

namespace App\Http\Controllers\Hub;

use App\Http\Controllers\Controller;
use App\Models\Hub\HubExternalApp;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ExternalApiController extends Controller
{
    public function index()
    {
        $apps = HubExternalApp::orderBy('name')->get();

        return view('hub.api.index', compact('apps'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'scopes' => 'required|array',
            'base_url' => 'nullable|url',
        ]);

        $plainSecret = 'hub_sec_'.bin2hex(random_bytes(24));

        HubExternalApp::create([
            'name' => $validated['name'],
            'client_id' => 'KAB_'.strtoupper(Str::random(10)),
            'client_secret' => hash('sha256', $plainSecret),
            'base_url' => $validated['base_url'],
            'settings' => [
                'scopes' => $validated['scopes'],
                'secret_prefix' => substr($plainSecret, 0, 12),
                'secret_last4' => substr($plainSecret, -4),
            ],
            'status' => 'active',
        ]);

        return redirect()->back()
            ->with('new_hub_client_secret', $plainSecret)
            ->with('new_hub_app_name', $validated['name'])
            ->with('success', 'Aplikasi Eksternal berhasil didaftarkan! Salin Client Secret sekarang karena hanya ditampilkan sekali.');
    }

    public function toggleStatus($id)
    {
        $app = HubExternalApp::findOrFail($id);
        $app->status = ($app->status == 'active') ? 'inactive' : 'active';
        $app->save();

        return redirect()->back()->with('success', 'Status aplikasi '.$app->name.' berhasil diubah!');
    }
}
