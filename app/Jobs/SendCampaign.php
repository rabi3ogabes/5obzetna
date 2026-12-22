<?php

namespace App\Jobs;

use App\Mail\CampaignMail;
use App\Models\Campaign;
use App\Models\Subscriber;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendCampaign implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public function __construct(public Campaign $campaign) {}

    public function handle(): void
    {
        $sent = 0;
        Subscriber::query()->active()->whereNotNull('email')->chunkById(200, function ($subscribers) use (&$sent) {
            foreach ($subscribers as $subscriber) {
                try {
                    Mail::to($subscriber->email)->send(new CampaignMail($this->campaign, $subscriber));
                    $sent++;
                } catch (Throwable $e) {
                    Log::warning("Campaign {$this->campaign->id}: failed for subscriber {$subscriber->id}: {$e->getMessage()}");
                }
            }
            $this->campaign->update(['recipients_count' => $sent]);
        });

        $this->campaign->update(['status' => 'sent', 'sent_at' => now(), 'recipients_count' => $sent]);
    }

    public function failed(Throwable $e): void
    {
        $this->campaign->update(['status' => 'draft']);
    }
}
