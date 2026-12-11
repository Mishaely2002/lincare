<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class ComingSoonController extends Controller
{
    /** "Under Development" page for a service listed in config/coming_soon.php. */
    public function __invoke(string $service): View
    {
        $details = config("coming_soon.{$service}");
        abort_unless(is_array($details), 404);

        return view('services.coming-soon', ['service' => $details, 'key' => $service]);
    }
}
