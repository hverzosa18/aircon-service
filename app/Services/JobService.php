<?php

namespace App\Services;

use App\Models\JobOrder;
use App\Services\Sms\SmsSender;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class JobService
{
    public function __construct(private SmsSender $sms, private ReminderService $reminders) {}

    public function start(JobOrder $job): void
    {
        if ($job->status === 'scheduled') {
            $job->update(['status' => 'in_progress', 'started_at' => now()]);
        }
    }

    /** The customer approves all pending on-site charges by signing. */
    public function approveExtras(JobOrder $job, string $signaturePath, string $signedBy): void
    {
        DB::transaction(function () use ($job, $signaturePath, $signedBy) {
            $job->pendingExtras()->get()->each->update(['approved' => true]);
            $job->update([
                'extras_signature_path' => $signaturePath,
                'extras_approved_at' => now(),
                'signed_by' => $signedBy,
            ]);
        });
    }

    public function complete(JobOrder $job, string $paymentMethod, float $amountPaid, ?string $signaturePath = null, ?string $signedBy = null): void
    {
        if ($job->status === 'cancelled') {
            throw new \RuntimeException('This job was cancelled.');
        }

        if ($job->status === 'completed') {
            throw new RuntimeException('Job is already completed.');
        }

        DB::transaction(function () use ($job, $paymentMethod, $amountPaid, $signaturePath, $signedBy) {
            // Charges the customer never approved are not billed.
            $job->pendingExtras()->delete();
            $job->refreshExtraTotal();

            $job->update([
                'status' => 'completed',
                'payment_method' => $paymentMethod,
                'amount_paid' => $amountPaid,
                'paid_at' => now(),
                'completed_at' => now(),
                'completion_signature_path' => $signaturePath ?? $job->completion_signature_path,
                'signed_by' => $signedBy ?: $job->signed_by,
                'receipt_number' => $job->receipt_number ?? 'AR-'.now()->format('ym').'-'.str_pad((string) $job->id, 5, '0', STR_PAD_LEFT),
            ]);

            $job->quote?->inquiry?->update(['status' => 'closed']);
        });

        $job->loadMissing('customer');
        $this->reminders->scheduleAfter($job->fresh());

        $this->sms->send(
            $job->customer->phone,
            sprintf(
                'Thank you! We received PHP %s via %s for job %s. Your receipt: %s',
                number_format($amountPaid, 2),
                JobOrder::PAYMENT_METHODS[$paymentMethod] ?? $paymentMethod,
                $job->number,
                $job->receiptUrl(),
            ),
            $job,
        );
    }
}
