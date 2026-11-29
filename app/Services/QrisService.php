<?php

namespace App\Services;

use App\Models\OnlineDonation;
use App\Models\SiteSetting;

class QrisService
{
    /**
     * Payload QRIS Statis Resmi Bank BRI (LAZISNU PCNU, LAMONGAN - NMID: ID1026559758341)
     */
    public const STATIC_QRIS_BRI = '00020101021126580013ID.CO.BRI.WWW01189360000200430713080208430713080303UMI51440014ID.CO.QRIS.WWW0215ID10265597583410303UMI5204839853033605802ID5922LAZISNU PCNU, LAMONGAN6008LAMONGAN61056221162070703A0163048CD3';

    /**
     * Payload QRIS Statis Resmi Bank BSI (LAZISNU PCNU LAMONGAN - NMID: ID1026582784843)
     */
    public const STATIC_QRIS_BSI = '00020101021162070703A0126640017ID.CO.BANKBSI.WWW0118936004510000723959021000009992100303URE51440014ID.CO.QRIS.WWW0215ID10265827848430303URE5204866153033605802ID5921LAZISNU PCNU LAMONGAN6008LAMONGAN6105622136304F2E9';

    /**
     * Mengonversi string QRIS Statis menjadi QRIS Dinamis berstandar EMVCo / ASPI
     * dengan menyuntikkan Tag 01 = 12 (Dynamic) dan Tag 54 (Nominal Transaksi)
     * serta menghitung ulang checksum CRC16-CCITT (Tag 63).
     *
     * @param string $staticQris
     * @param int|float $amount
     * @return string
     */
    public function convertToDynamic(string $staticQris, int|float $amount): string
    {
        $amountInt = (int) round($amount);
        if ($amountInt <= 0) {
            return $staticQris;
        }

        // 1. Hapus checksum lama di bagian akhir (6304XXXX)
        $payload = preg_replace('/6304[A-Fa-f0-9]{4}$/', '', trim($staticQris));

        // 2. Ubah Point of Initiation Method dari 11 (Statis) menjadi 12 (Dinamis)
        if (str_starts_with($payload, '000201010211')) {
            $payload = '000201010212' . substr($payload, 12);
        } else {
            $payload = preg_replace('/^0002010102\d{2}/', '000201010212', $payload);
        }

        // 3. Buat Tag 54 (Transaction Amount): 54 + panjang digit (2 digit) + nilai nominal
        $amountStr = (string) $amountInt;
        $amountLength = str_pad((string) strlen($amountStr), 2, '0', STR_PAD_LEFT);
        $tag54 = '54' . $amountLength . $amountStr;

        // 4. Pastikan Tag 54 ditempatkan sebelum Tag 58 (Country Code: 5802ID)
        //    Jika sudah ada Tag 54 sebelumnya, perbarui nilainya
        if (preg_match('/530336054\d{2}\d+/', $payload)) {
            $payload = preg_replace('/(5303360)54\d{2}\d+/', '$1' . $tag54, $payload, 1);
        } else {
            $pos58 = strpos($payload, '5802ID');
            if ($pos58 !== false) {
                $payload = substr($payload, 0, $pos58) . $tag54 . substr($payload, $pos58);
            } else {
                $payload .= $tag54;
            }
        }

        // 5. Tambahkan Tag 6304 dan hitung checksum CRC16-CCITT terbaru
        $payloadWithTag63 = $payload . '6304';
        $crc = $this->crc16Ccitt($payloadWithTag63);

        return $payloadWithTag63 . $crc;
    }

    /**
     * Menghasilkan data lengkap QRIS Dinamis untuk sebuah transaksi OnlineDonation.
     *
     * @param OnlineDonation $donation
     * @return array
     */
    public function generateForDonation(OnlineDonation $donation): array
    {
        $isZakat = $donation->payment_method === 'qris_bsi'
            || preg_match('/zakat/i', (string) ($donation->kategori ?? ''));

        $baseQris = $isZakat
            ? (SiteSetting::where('key', 'qris_static_bsi')->value('value') ?: self::STATIC_QRIS_BSI)
            : (SiteSetting::where('key', 'qris_static_bri')->value('value') ?: self::STATIC_QRIS_BRI);

        $amount = (int) round($donation->total_amount);
        $dynamicPayload = $this->convertToDynamic($baseQris, $amount);

        $qrImageUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=350x350&margin=10&data=' . urlencode($dynamicPayload);

        return [
            'bank'          => $isZakat ? 'BSI' : 'BRI',
            'is_zakat'      => (bool) $isZakat,
            'merchant_name' => $isZakat ? 'LAZISNU PCNU LAMONGAN' : 'LAZISNU PCNU, LAMONGAN',
            'nmid'          => $isZakat ? 'ID1026582784843' : 'ID1026559758341',
            'amount'        => $amount,
            'payload'       => $dynamicPayload,
            'qr_image_url'  => $qrImageUrl,
        ];
    }

    /**
     * Perhitungan Checksum CRC16-CCITT (0xFFFF, Polynomial 0x1021) sesuai standar EMVCo QRIS.
     *
     * @param string $data
     * @return string 4 karakter hex huruf kapital
     */
    public function crc16Ccitt(string $data): string
    {
        $crc = 0xFFFF;
        $length = strlen($data);

        for ($i = 0; $i < $length; $i++) {
            $crc ^= (ord($data[$i]) << 8);
            for ($j = 0; $j < 8; $j++) {
                if ($crc & 0x8000) {
                    $crc = (($crc << 1) ^ 0x1021) & 0xFFFF;
                } else {
                    $crc = ($crc << 1) & 0xFFFF;
                }
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
