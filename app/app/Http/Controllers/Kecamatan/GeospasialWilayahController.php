<?php

namespace App\Http\Controllers\Kecamatan;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

class GeospasialWilayahController extends Controller
{
    public function index()
    {
        $geoPath = public_path('data/geo');
        $files = [];

        if (File::exists($geoPath)) {
            foreach (File::files($geoPath) as $file) {
                $files[] = [
                    'name' => $file->getFilename(),
                    'size' => number_format($file->getSize() / 1024, 2).' KB',
                    'last_modified' => date('Y-m-d H:i:s', $file->getMTime()),
                ];
            }
        }

        return view('kecamatan.settings.geospasial', compact('files'));
    }

    public function upload(Request $request)
    {
        $request->validate([
            'geojson_file' => 'required|file|max:10240|mimes:json,geojson,txt',
            'type' => 'required|in:kecamatan,desa,poi',
        ]);

        $rawContent = file_get_contents($request->file('geojson_file')->getRealPath());
        $decoded = json_decode((string) $rawContent, true);
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            return redirect()->back()->withErrors(['geojson_file' => 'File harus berupa format JSON/GeoJSON yang valid.']);
        }

        $geoPath = public_path('data/geo');
        if (! File::exists($geoPath)) {
            File::makeDirectory($geoPath, 0755, true);
        }

        $filename = 'layer_'.$request->type.'.geojson';
        $request->file('geojson_file')->move($geoPath, $filename);

        return redirect()->back()->with('success', 'File GeoJSON '.$request->type.' berhasil diperbarui.');
    }
}
