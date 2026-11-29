<?php

namespace App\Notifications;

use App\Models\KoinTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class NewKoinSetoranNotification extends Notification
{
    use Queueable;

    public KoinTransaction $transaction;

    public function __construct(KoinTransaction $transaction)
    {
        $this->transaction = $transaction;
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
        $nominalFormatted = $this->transaction->formatted_amount;
        $relawanName = $this->transaction->relawan?->nama ?? 'Petugas Relawan';
        $rantingName = $this->transaction->ranting?->name ?? 'Ranting Domisili';
        $mwcName = $this->transaction->mwc?->name ?? 'MWC';
        $periodeName = $this->transaction->penthong?->nama_periode ?? 'Periode Berjalan';

        return [
            'type'           => 'koin_setoran',
            'title'          => 'Setoran Koin Baru Masuk!',
            'message'        => "Setoran {$nominalFormatted} diserahkan oleh Relawan {$relawanName} (Desa {$rantingName}, MWC {$mwcName}) - {$periodeName}.",
            'transaction_id' => $this->transaction->id,
            'nominal'        => $this->transaction->amount,
            'relawan'        => $relawanName,
            'ranting'        => $rantingName,
            'mwc'            => $mwcName,
            'periode'        => $periodeName,
            'url'            => route('transactions.show', $this->transaction->id),
            'icon'           => asset('logo_lazisnu_lmg.png'),
        ];
    }
}
