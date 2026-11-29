<?php

namespace App\Notifications;

use App\Models\OnlineDonation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class NewOnlineDonationNotification extends Notification
{
    use Queueable;

    public OnlineDonation $donation;

    public function __construct(OnlineDonation $donation)
    {
        $this->donation = $donation;
    }

    /**
     * Kanal pengiriman notifikasi (database)
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Representasi data array yang disimpan di tabel notifications
     */
    public function toArray(object $notifiable): array
    {
        $donorName = $this->donation->is_anonymous ? 'Hamba Allah' : ($this->donation->donor_name ?: 'Donatur');
        $nominalFormatted = 'Rp ' . number_format($this->donation->total_amount, 0, ',', '.');
        $programName = $this->donation->campaign?->title ?? $this->donation->kategori_label ?? 'Donasi Online';

        return [
            'type'        => 'online_donation',
            'title'       => 'Donasi Online Baru Masuk!',
            'message'     => "Alhamdulillah, donasi {$nominalFormatted} dari {$donorName} untuk program \"{$programName}\".",
            'donation_id' => $this->donation->id,
            'code'        => $this->donation->donation_code,
            'nominal'     => $this->donation->total_amount,
            'donor_name'  => $donorName,
            'program'     => $programName,
            'url'         => route('admin.online-donations.show', $this->donation->id),
            'icon'        => asset('logo_lazisnu_lmg.png'),
        ];
    }
}
