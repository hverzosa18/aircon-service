<?php

namespace App\Jobs;

use App\Models\SmsMessage;
use App\Services\Sms\SmsSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendSmsMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** Seconds between attempts: 30s, 2min, 10min. */
    public array $backoff = [30, 120, 600];

    public function __construct(public SmsMessage $message) {}

    public function handle(SmsSender $sms): void
    {
        $sms->deliver($this->message);
    }

    public function failed(?Throwable $e): void
    {
        $this->message->update(['status' => 'failed', 'error' => mb_substr((string) $e?->getMessage(), 0, 500)]);
    }
}
