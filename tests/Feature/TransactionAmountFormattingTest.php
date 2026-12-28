<?php

namespace Tests\Feature;

use App\Models\KoinTransaction;
use App\Models\Mwc;
use App\Models\Penthong;
use App\Models\Ranting;
use App\Models\Relawan;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionAmountFormattingTest extends TestCase
{
    use RefreshDatabase;

    protected User $pcUser;
    protected Relawan $relawan;
    protected Penthong $activePenthong;

    protected function setUp(): void
    {
        parent::setUp();

        $rolePc = Role::firstOrCreate(['name' => Role::PC_SUPERADMIN], ['label' => 'Super Admin PC']);
        $this->pcUser = User::factory()->create(['role_id' => $rolePc->id, 'is_active' => true]);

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

        $this->relawan = Relawan::create([
            'ranting_id' => $ranting->id,
            'nama'       => 'Relawan Uji',
            'nik'        => '3524010101900001',
            'no_hp'      => '081234567890',
            'area_tugas' => 'RT 01 RW 01',
            'status'     => Relawan::STATUS_ACTIVE,
        ]);

        $this->activePenthong = Penthong::create([
            'nama_periode' => 'Pentong Desember 2026',
            'bulan'        => (int) date('m'),
            'tahun'        => (int) date('Y'),
            'start_date'   => now()->startOfMonth()->toDateString(),
            'end_date'     => now()->endOfMonth()->toDateString(),
            'status'       => Penthong::STATUS_AKTIF,
            'is_active'    => true,
        ]);
    }

    public function test_create_form_does_not_restrict_step_500_and_supports_formatted_input(): void
    {
        $this->actingAs($this->pcUser);

        $response = $this->get(route('transactions.create'));
        $response->assertOk();
        $response->assertDontSee('step="500"', false);
        $response->assertSee('inputmode="numeric"', false);
    }

    public function test_store_accepts_ratusan_and_formatted_ribuan_amounts(): void
    {
        $this->actingAs($this->pcUser);

        // 1. Pecahan ratusan dengan titik: 45.800
        $res1 = $this->post(route('transactions.store'), [
            'relawan_id'      => $this->relawan->id,
            'amount'          => '45.800',
            'collection_date' => now()->toDateString(),
        ]);
        $res1->assertSessionHasNoErrors();
        $this->assertDatabaseHas('koin_transactions', [
            'relawan_id' => $this->relawan->id,
            'amount'     => 45800,
        ]);

        // 2. Nominal jutaan + ratusan dengan titik: 4.500.700
        $res2 = $this->post(route('transactions.store'), [
            'relawan_id'      => $this->relawan->id,
            'amount'          => '4.500.700',
            'collection_date' => now()->toDateString(),
        ]);
        $res2->assertSessionHasNoErrors();
        $this->assertDatabaseHas('koin_transactions', [
            'relawan_id' => $this->relawan->id,
            'amount'     => 4500700,
        ]);
    }

    public function test_update_accepts_ratusan_and_formatted_ribuan_amounts(): void
    {
        $this->actingAs($this->pcUser);

        $tx = KoinTransaction::create([
            'penthong_id'        => $this->activePenthong->id,
            'periode_pentong_id' => $this->activePenthong->id,
            'relawan_id'         => $this->relawan->id,
            'ranting_id'         => $this->relawan->ranting_id,
            'mwc_id'             => $this->relawan->ranting->mwc_id,
            'user_id'            => $this->pcUser->id,
            'amount'             => 50000,
            'collection_date'    => now()->toDateString(),
            'period'             => now()->format('Y-m'),
            'status'             => KoinTransaction::STATUS_CONFIRMED,
        ]);

        $res = $this->put(route('transactions.update', $tx->id), [
            'amount'          => '123.400',
            'collection_date' => now()->toDateString(),
        ]);
        $res->assertSessionHasNoErrors();
        $this->assertEquals(123400, (int) $tx->fresh()->amount);
    }
}
