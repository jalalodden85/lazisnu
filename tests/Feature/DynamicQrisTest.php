<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\OnlineDonation;
use App\Models\ProgramCategory;
use App\Services\QrisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DynamicQrisTest extends TestCase
{
    use RefreshDatabase;

    protected Campaign $campaign;

    protected function setUp(): void
    {
        parent::setUp();

        $category = ProgramCategory::firstOrCreate(
            ['slug' => 'infaq-kemanusiaan'],
            ['name' => 'Infaq & Kemanusiaan']
        );

        $this->campaign = Campaign::firstOrCreate(
            ['slug' => 'program-peduli-umat'],
            [
                'category_id'       => $category->id,
                'title'             => 'Program Peduli Umat',
                'short_description' => 'Program peduli umat LAZISNU',
                'story_description' => 'Deskripsi lengkap program peduli umat',
                'start_date'        => now()->toDateString(),
                'target_amount'     => 50000000,
                'collected_amount'  => 0,
                'status'            => 'active',
                'is_featured'       => true,
            ]
        );
    }

    /**
     * Verifikasi CRC16-CCITT cocok 100% dengan payload resmi BRI dan BSI
     */
    public function test_crc16_matches_official_static_qris_strings(): void
    {
        $service = app(QrisService::class);

        $briWithoutCrc = substr(QrisService::STATIC_QRIS_BRI, 0, -4);
        $briExpectedCrc = substr(QrisService::STATIC_QRIS_BRI, -4);
        $this->assertEquals($briExpectedCrc, $service->crc16Ccitt($briWithoutCrc));

        $bsiWithoutCrc = substr(QrisService::STATIC_QRIS_BSI, 0, -4);
        $bsiExpectedCrc = substr(QrisService::STATIC_QRIS_BSI, -4);
        $this->assertEquals($bsiExpectedCrc, $service->crc16Ccitt($bsiWithoutCrc));
    }

    /**
     * Verifikasi konversi QRIS Statis ke Dinamis menyuntikkan Tag 01=12, Tag 54=nominal, dan CRC valid
     */
    public function test_convert_static_to_dynamic_qris_injects_amount_and_valid_crc(): void
    {
        $service = app(QrisService::class);
        $amount = 125432;

        $dynamic = $service->convertToDynamic(QrisService::STATIC_QRIS_BRI, $amount);

        // 1. Point of Initiation Method harus berubah menjadi 12 (Dynamic)
        $this->assertStringStartsWith('000201010212', $dynamic);

        // 2. Tag 54 harus terisi nominal tepat sebelum 5802ID
        $this->assertStringContainsString('530336054061254325802ID', $dynamic);

        // 3. Checksum 4 karakter terakhir harus valid sesuai CRC16-CCITT
        $withoutCrc = substr($dynamic, 0, -4);
        $actualCrc = substr($dynamic, -4);
        $this->assertEquals($service->crc16Ccitt($withoutCrc), $actualCrc);
    }

    /**
     * Verifikasi alur donasi QRIS BRI menghasilkan payload dinamis dengan total nominal unik
     */
    public function test_online_donation_with_qris_bri_generates_dynamic_qris_with_locked_amount(): void
    {
        $response = $this->post(route('donation.store'), [
            'campaign_id'    => $this->campaign->id,
            'kategori'       => 'infaq',
            'donor_name'     => 'H. Ahmad Fauzi',
            'donor_phone'    => '081234567890',
            'amount'         => 100000,
            'payment_method' => 'qris_bri',
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $donation = OnlineDonation::where('donor_name', 'H. Ahmad Fauzi')->first();
        $this->assertNotNull($donation);
        $this->assertNotNull($donation->qris_url);

        $totalInt = (string) (int) round($donation->total_amount);
        $expectedTag54 = '54' . str_pad((string) strlen($totalInt), 2, '0', STR_PAD_LEFT) . $totalInt;

        $payloadData = json_decode($donation->payment_gateway_payload, true);
        $this->assertIsArray($payloadData);
        $this->assertArrayHasKey('dynamic_qris_payload', $payloadData);
        $this->assertStringStartsWith('000201010212', $payloadData['dynamic_qris_payload']);
        $this->assertStringContainsString($expectedTag54, $payloadData['dynamic_qris_payload']);

        // Cek halaman instruksi pembayaran menampilkan QRIS Dinamis & nominal
        $pageResponse = $this->get(route('donation.success', $donation->donation_code));
        $pageResponse->assertOk();
        $pageResponse->assertSee('QRIS Dinamis Bank BRI');
        $pageResponse->assertSee('ID1026559758341');
        $pageResponse->assertSee('Nominal Otomatis Terkunci');
        $pageResponse->assertSee($payloadData['dynamic_qris_payload']);
    }

    /**
     * Verifikasi alur donasi Zakat via QRIS BSI menghasilkan payload dinamis BSI
     */
    public function test_online_donation_with_qris_bsi_zakat_generates_dynamic_bsi_qris(): void
    {
        $response = $this->post(route('donation.store'), [
            'campaign_id'    => $this->campaign->id,
            'kategori'       => 'zakat',
            'donor_name'     => 'Siti Aminah',
            'donor_phone'    => '085612345678',
            'amount'         => 250000,
            'payment_method' => 'qris_bsi',
        ]);

        $response->assertSessionHasNoErrors();
        $donation = OnlineDonation::where('donor_name', 'Siti Aminah')->first();
        $this->assertNotNull($donation);

        $totalInt = (string) (int) round($donation->total_amount);
        $expectedTag54 = '54' . str_pad((string) strlen($totalInt), 2, '0', STR_PAD_LEFT) . $totalInt;

        $payloadData = json_decode($donation->payment_gateway_payload, true);
        $this->assertStringStartsWith('000201010212', $payloadData['dynamic_qris_payload']);
        $this->assertStringContainsString($expectedTag54, $payloadData['dynamic_qris_payload']);
        $this->assertStringContainsString('ID1026582784843', $payloadData['dynamic_qris_payload']);
    }
}
