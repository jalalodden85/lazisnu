<?php

namespace Tests\Feature;

use App\Models\KoinTransaction;
use App\Models\Mwc;
use App\Models\Penthong;
use App\Models\Ranting;
use App\Models\Relawan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FrontendKoinBreakdownTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_displays_15_mwc_comparison_and_readonly_koin_transactions(): void
    {
        $mwc = Mwc::create([
            'code'      => 'MWC01',
            'name'      => 'MWC Babat',
            'kecamatan' => 'Babat',
        ]);

        $ranting = Ranting::create([
            'mwc_id'    => $mwc->id,
            'code'      => 'MWC01R01',
            'name'      => 'Ranting Banaran',
            'desa'      => 'Banaran',
            'is_active' => true,
        ]);

        $relawan = Relawan::create([
            'ranting_id' => $ranting->id,
            'nama'       => 'Ustadz Ahmad Mujib',
            'nik'        => '3524010101900001',
            'no_hp'      => '081234567890',
            'area_tugas' => 'RT 01 RW 02',
            'status'     => Relawan::STATUS_ACTIVE,
        ]);

        $penthong = Penthong::create([
            'nama_periode' => 'Pentong Desember 2026',
            'bulan'        => (int) date('m'),
            'tahun'        => (int) date('Y'),
            'start_date'   => now()->startOfMonth()->toDateString(),
            'end_date'     => now()->endOfMonth()->toDateString(),
            'status'       => Penthong::STATUS_AKTIF,
            'is_active'    => true,
        ]);

        $tx = KoinTransaction::create([
            'penthong_id'        => $penthong->id,
            'periode_pentong_id' => $penthong->id,
            'relawan_id'         => $relawan->id,
            'ranting_id'         => $ranting->id,
            'mwc_id'             => $mwc->id,
            'user_id'            => 1,
            'amount'             => 1250000,
            'collection_date'    => now()->toDateString(),
            'period'             => now()->format('Y-m'),
            'status'             => KoinTransaction::STATUS_CONFIRMED,
        ]);

        $response = $this->get(route('home'));
        $response->assertOk();

        // 1. Cek section Grafik & Rekapitulasi 15 MWC
        $response->assertSee('Grafik Performa Komparasi 15 Majelis Wakil Cabang (MWC)');
        $response->assertSee('Rekapitulasi &amp; Peringkat Perolehan 15 MWC', false);
        $response->assertSee('publicMwcComparisonChart');
        $response->assertSee('MWC Babat');
        $response->assertSee('1.250.000');

        // 2. Cek section Riwayat Transaksi Pengumpulan Koin Infaq (Read-Only)
        $response->assertSee('Riwayat Transaksi Pengumpulan Koin Infaq');
        $response->assertSee($tx->invoice_code);
        $response->assertSee('Ustadz Ahmad Mujib');
        $response->assertSee('Ranting Banaran');
        $response->assertSee('RT 01 RW 02');

        // 3. Pastikan tidak ada tombol input setoran ataupun kolom aksi edit/hapus di halaman depan
        $response->assertDontSee('Input Setoran Baru');
        $response->assertDontSee('Catat Setoran Relawan');
    }
}
