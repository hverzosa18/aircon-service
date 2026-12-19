<?php

namespace App\Services\Sms;

use App\Jobs\SendSmsMessage;
use App\Models\SmsMessage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Records every SMS in sms_messages and sends it from the queue, with retries.
 * SMS_DRIVER=semaphore sends through Semaphore (PH); anything else writes to the log.
 */
class SmsSender
{
    /** Queues the message. Returns true once it is recorded; delivery happens in the background. */
    public function send(string $to, string $body, ?Model $related = null): bool
    {
        $message = SmsMessage::create([
            'to' => $to,
            'body' => $body,
            'driver' => config('services.sms.driver', 'log'),
            'status' => 'queued',
            'related_type' => $related?->getMorphClass(),
            'related_id' => $related?->getKey(),
        ]);

        try {
            SendSmsMessage::dispatch($message)->afterCommit();
        } catch (\Throwable $e) {
            // Only reachable with QUEUE_CONNECTION=sync: never let an SMS outage break a booking.
            report($e);
        }

        return true;
    }

    public function retry(SmsMessage $message): void
    {
        $message->update(['status' => 'queued', 'error' => null]);

        try {
            SendSmsMessage::dispatch($message);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Called by the queued job. Throws on failure so the job is retried. */
    public function deliver(SmsMessage $message): void
    {
        if ($message->status === 'sent') {
            return;
        }

        $message->increment('attempts');

        try {
            if ($message->driver === 'semaphore') {
                $response = Http::asForm()->timeout(15)->post('https://api.semaphore.co/api/v4/messages', [
                    'apikey' => config('services.sms.semaphore_key'),
                    'number' => $message->to,
                    'message' => $message->body,
                    'sendername' => config('services.sms.sender_name'),
                ])->throw();

                // Semaphore answers 200 with a list of messages on success, or an object of errors.
                if (! isset($response->json()[0]['message_id'])) {
                    throw new RuntimeException('Semaphore did not accept the message: '.mb_substr($response->body(), 0, 300));
                }
            } else {
                Log::info("SMS to {$message->to}: {$message->body}");
            }
        } catch (\Throwable $e) {
            $message->update(['error' => mb_substr($e->getMessage(), 0, 500)]);

            throw $e;
        }

        $message->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);
    }
}
