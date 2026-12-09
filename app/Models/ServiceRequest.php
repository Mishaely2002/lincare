<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceRequest extends Model
{
    public const SERVICES = [
        'car_wash' => 'Car wash booking',
        'barber' => 'Barber shop booking',
        'supermarket' => 'Supermarket enquiry',
        'general' => 'General enquiry',
    ];

    public const STATUSES = [
        'new' => 'New',
        'contacted' => 'Contacted',
        'confirmed' => 'Confirmed',
        'closed' => 'Closed',
    ];

    protected $fillable = [
        'service', 'name', 'phone', 'email', 'preferred_date', 'preferred_time', 'notes', 'status', 'staff_notes',
    ];

    protected function casts(): array
    {
        return ['preferred_date' => 'date'];
    }
}
