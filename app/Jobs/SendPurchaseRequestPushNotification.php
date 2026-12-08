<?php

namespace App\Jobs;

use App\Models\FcmDeviceToken;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Kreait\Firebase\Factory;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification;

class SendPurchaseRequestPushNotification implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        public readonly int $recipientId,
        public readonly int $requestId,
        public readonly string $eventType,
        public readonly string $eventKey,
    ) {}

    public function uniqueId(): string
    {
        return $this->eventKey.':'.$this->recipientId;
    }

    public function handle(): void
    {
        $config = config('services.firebase.credentials');
        if (! is_string($config) || trim($config) === '') {
            return;
        }
        $tokens = FcmDeviceToken::query()
            ->where('id_pengguna', $this->recipientId)
            ->where('platform', 'android')
            ->whereNull('revoked_at')
            ->pluck('token');
        if ($tokens->isEmpty()) {
            return;
        }

        [$title, $body] = match ($this->eventType) {
            'purchase_request_pending' => ['Permintaan Pembelian Baru', 'Ada permintaan pembelian yang menunggu persetujuan Anda.'],
            'purchase_request_approved' => ['Permintaan Pembelian Disetujui', 'Permintaan pembelian Anda telah disetujui oleh Owner.'],
            default => ['Permintaan Pembelian Ditolak', 'Permintaan pembelian Anda telah ditolak oleh Owner.'],
        };
        $messaging = (new Factory)->withServiceAccount($config)->createMessaging();
        $message = CloudMessage::new()
            ->withNotification(Notification::create($title, $body))
            ->withData([
                'type' => $this->eventType,
                'entity_type' => 'permintaan_pembelian',
                'entity_id' => (string) $this->requestId,
                'event_key' => $this->eventKey,
            ]);
        foreach ($tokens as $token) {
            try {
                $messaging->send($message->withChangedTarget('token', $token));
            } catch (\Throwable $error) {
                if (str_contains(strtolower($error->getMessage()), 'registration-token-not-registered') || str_contains(strtolower($error->getMessage()), 'invalid-registration-token')) {
                    FcmDeviceToken::where('token', $token)->update(['revoked_at' => now()]);
                }
                throw $error;
            }
        }
    }
}
