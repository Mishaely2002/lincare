<?php

namespace App\Jobs;

use App\Models\ProductImport;
use App\Services\ProductImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ValidateProductImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public ProductImport $import) {}

    public function handle(ProductImportService $service): void
    {
        // Also runs right after a web response (no queue worker on shared hosting): do not stop
        // half-way because of the web time limit or because the admin closed the page.
        @set_time_limit(0);
        @ignore_user_abort(true);

        $service->validate($this->import);
    }

    public function failed(Throwable $e): void
    {
        $this->import->update(['status' => 'failed', 'message' => 'Validation stopped unexpectedly. Please try again.']);
    }
}
