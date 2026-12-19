<?php

namespace App\Http\Controllers;

use App\Models\JobOrder;
use App\Services\SignatureStore;

class ReceiptController extends Controller
{
    public function __invoke(JobOrder $job, SignatureStore $signatures)
    {
        abort_unless($job->status === 'completed' && $job->receipt_number, 404);

        $job->load(['customer', 'technician', 'quote.lines', 'payments', 'extras' => fn ($q) => $q->where('approved', true)]);

        return view('receipt', [
            'job' => $job,
            'signature' => $signatures->dataUri($job->completion_signature_path),
        ]);
    }
}
