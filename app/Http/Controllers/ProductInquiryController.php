<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductInquiry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class ProductInquiryController extends Controller
{
    public function store(Request $request, Product $product)
    {
        // Honeypot
        if (filled($request->input('website'))) {
            return back()->with('status', 'Thank you. We will be in touch soon.');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ]{9,15}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'message' => ['required', 'string', 'max:1000'],
        ], [
            'phone.regex' => 'Enter a valid phone number, e.g. 0712 345 678.',
        ]);

        $inquiry = DB::transaction(function () use ($product, $data, $request) {
            $inquiry = ProductInquiry::create([
                'product_id' => $product->id,
                'user_id' => Auth::id(),
                'session_id' => Auth::id() ? null : $request->session()->get(\App\Services\CartService::SESSION_KEY),
                'name' => $data['name'],
                'phone' => $data['phone'],
                'email' => $data['email'],
                'message' => $data['message'],
                'status' => 'new',
            ]);

            \App\Services\AuditLogger::log('product.inquiry', $product, null, [
                'inquiry_id' => $inquiry->id,
                'customer_name' => $data['name'],
                'customer_phone' => $data['phone'],
            ]);

            return $inquiry;
        });

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => 'Your inquiry has been sent. We will contact you soon.']);
        }

        return back()->with('status', 'Thank you, ' . $data['name'] . '. Our team will contact you about ' . $product->name . ' soon.');
    }

    public function index(Request $request)
    {
        $query = ProductInquiry::with(['product', 'user'])->latest();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $inquiries = $query->paginate(25)->withQueryString();

        return view('admin.inquiries.index', [
            'inquiries' => $inquiries,
            'statuses' => ProductInquiry::STATUSES,
            'currentStatus' => $request->query('status'),
        ]);
    }

    public function respond(Request $request, ProductInquiry $inquiry)
    {
        $data = $request->validate([
            'staff_response' => ['required', 'string', 'max:2000'],
            'status' => ['required', Rule::in(array_keys(ProductInquiry::STATUSES))],
        ]);

        $inquiry->update([
            'staff_response' => $data['staff_response'],
            'status' => $data['status'],
            'responded_at' => now(),
        ]);

        \App\Services\AuditLogger::log('product.inquiry.responded', $inquiry->product, null, [
            'inquiry_id' => $inquiry->id,
            'response' => $data['staff_response'],
            'status' => $data['status'],
        ]);

        return back()->with('status', 'Response sent to ' . $inquiry->name . '.');
    }
}
