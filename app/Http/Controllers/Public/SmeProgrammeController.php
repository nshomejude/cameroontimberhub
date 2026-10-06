<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\View\View;

/**
 * Public landing page for Cameroonian small and medium timber businesses.
 *
 * Every claim on the page is tied to something the platform really does: the
 * "free plan" line only renders when an active zero-price supplier plan exists,
 * the mobile app link only when an APK is configured, and the phone/WhatsApp
 * lines come from config/contact.php. There is no government or ministry
 * endorsement language anywhere on the page, by design.
 */
class SmeProgrammeController extends Controller
{
    public function show(): View
    {
        $hasFreePlan = Plan::active()
            ->forSegment('sell')
            ->where('price_amount', 0)
            ->exists();

        return view('public.sme-programme', [
            'hasFreePlan' => $hasFreePlan,
            'phone' => config('contact.phones.0'),
            'whatsapp' => config('contact.whatsapp'),
            'hasApp' => filled(config('mobile.apk_url')),
        ]);
    }
}
