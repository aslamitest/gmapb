<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;

class DownloadController extends Controller
{
    public function apk()
    {
        $path = 'downloads/gmap.apk';
        if (!Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return response()->download(
            Storage::disk('local')->path($path),
            'gmap.apk',
            ['Content-Type' => 'application/vnd.android.package-archive']
        );
    }
}
