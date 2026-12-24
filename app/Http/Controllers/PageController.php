<?php

namespace App\Http\Controllers;

use App\Models\Contactus;
use Illuminate\Support\Facades\Log;

class PageController extends Controller
{
    public function home()
    {
        try {
            // Get the 6 latest messages an admin has published
            // (debug queries + per-request debug logging removed: they ran on every homepage visit)
            $testimonials = Contactus::where('is_published', true)->orderBy('created_at', 'desc')->take(6)->get();

            return view('homepage', [
                'testimonials' => $testimonials,
            ]);

        } catch (\Exception $e) {
            Log::error('❌ Error in homepage controller: ' . $e->getMessage());
            Log::error('Stack trace: ' . $e->getTraceAsString());

            // Return with empty collection
            return view('homepage', [
                'testimonials' => collect([]),
            ]);
        }
    }
}
