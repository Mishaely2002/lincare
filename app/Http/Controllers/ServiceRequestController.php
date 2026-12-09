<?php

namespace App\Http\Controllers;

use App\Models\ServiceRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ServiceRequestController extends Controller
{
    public function create(Request $request)
    {
        $service = $request->query('service');

        return view('service-request', [
            'service' => array_key_exists((string) $service, ServiceRequest::SERVICES) ? $service : null,
        ]);
    }

    public function store(Request $request)
    {
        // Honeypot: silently accept and discard bot submissions.
        if (filled($request->input('website'))) {
            return redirect()->route('service-request.create')->with('status', 'Thank you. We will be in touch soon.');
        }

        $data = $request->validate([
            'service' => ['required', Rule::in(array_keys(ServiceRequest::SERVICES))],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ]{9,15}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'preferred_date' => ['nullable', 'date', 'after_or_equal:today'],
            'preferred_time' => ['nullable', Rule::in(['Morning', 'Afternoon', 'Evening'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'phone.regex' => 'Enter a valid phone number, e.g. 0712 345 678.',
        ]);

        ServiceRequest::create($data + ['status' => 'new']);

        return redirect()->route('service-request.create')
            ->with('status', 'Thank you, '.$data['name'].'. Our team will contact you on '.$data['phone'].' to confirm the details.');
    }
}
