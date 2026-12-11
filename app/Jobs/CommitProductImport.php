<?php

namespace App\Jobs;

use App\Models\ProductImport;
use App\Models\User;
use App\Services\ProductImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class CommitProductImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public ProductImport $import, public User $actor) {}

    public function handle(ProductImportService $service): void
    {
        // Also runs right after a web response (no queue worker on shared hosting): do not stop
        // half-way because of the web time limit or because the admin closed the page.
        @set_time_limit(0);
        @ignore_user_abort(true);

        $service->commit($this->import, $this->actor);
    }

    public function failed(Throwable $e): void
    {
        $this->import->update([
            'status' => 'completed_with_errors',
            'message' => 'The import stopped unexpectedly. Rows already imported are kept; remaining valid rows can be committed again.',
        ]);
    }
}
