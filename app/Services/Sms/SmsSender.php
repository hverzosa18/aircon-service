<?php

namespace App\Services\Sms;

use App\Models\SmsMessage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends SMS through Semaphore (PH) when SMS_DRIVER=semaphore, otherwise writes
 * to the log. Every message is recorded in sms_messages either way.
 */
class SmsSender
{
    public function send(string $to, string $body, ?Model $related = null): bool
    {
        $driver = config('services.sms.driver', 'log');
        $status = 'sent';
        $error = null;

        try {
            if ($driver === 'semaphore') {
                Http::asForm()->timeout(15)->post('https://api.semaphore.co/api/v4/messages', [
                    'apikey' => config('services.sms.semaphore_key'),
                    'number' => $to,
                    'message' => $body,
                    'sendername' => config('services.sms.sender_name'),
                ])->throw();
            } else {
                Log::info("SMS to {$to}: {$body}");
            }
        } catch (Throwable $e) {
            $status = 'failed';
            $error = $e->getMessage();
            report($e);
        }

        SmsMessage::create([
            'to' => $to,
            'body' => $body,
            'driver' => $driver,
            'status' => $status,
            'error' => $error,
            'related_type' => $related?->getMorphClass(),
            'related_id' => $related?->getKey(),
        ]);

        return $status === 'sent';
    }
}
