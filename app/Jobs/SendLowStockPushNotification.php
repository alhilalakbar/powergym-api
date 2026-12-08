<?php

namespace App\Jobs;

use App\Models\AppNotification;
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

class SendLowStockPushNotification implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public readonly int $notificationId) {}

    public function uniqueId(): string
    {
        return 'low-stock-notification:'.$this->notificationId;
    }

    public function handle(): void
    {
        $config = config('services.firebase.credentials');
        if (! is_string($config) || trim($config) === '') {
            return;
        }

        $notification = AppNotification::query()->find($this->notificationId);
        if ($notification === null || $notification->type !== 'stock_minimum') {
            return;
        }

        $tokens = FcmDeviceToken::query()
            ->where('id_pengguna', $notification->id_pengguna)
            ->where('platform', 'android')
            ->whereNull('revoked_at')
            ->pluck('token');
        if ($tokens->isEmpty()) {
            return;
        }

        $body = "Stok {$notification->product_name} tinggal {$notification->stock_actual} unit. Jumlah ini sudah mencapai atau berada di bawah batas stok minimum ({$notification->stock_minimum} unit). Segera lakukan pengadaan produk.";
        $messaging = (new Factory)->withServiceAccount($config)->createMessaging();
        $message = CloudMessage::new()
            ->withNotification(Notification::create('Stok Produk Mencapai Batas Minimum', $body))
            ->withData([
                'type' => 'stock_minimum',
                'entity_type' => 'produk',
                'entity_id' => (string) $notification->entity_id,
                'event_key' => $notification->event_key,
            ]);

        foreach ($tokens as $token) {
            try {
                $messaging->send($message->withChangedTarget('token', $token));
            } catch (\Throwable $error) {
                $messageText = strtolower($error->getMessage());
                if (str_contains($messageText, 'registration-token-not-registered') || str_contains($messageText, 'invalid-registration-token')) {
                    FcmDeviceToken::where('token', $token)->update(['revoked_at' => now()]);
                }
                throw $error;
            }
        }
    }
}
