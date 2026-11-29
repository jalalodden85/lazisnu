<?php

namespace Tests\Feature;

use App\Models\Mwc;
use App\Models\Ranting;
use App\Models\Relawan;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RelawanMwcFilterTest extends TestCase
{
    use RefreshDatabase;

    protected User $pcUser;
    protected User $mwcUser;
    protected User $rantingUser;

    protected Mwc $mwc1;
    protected Mwc $mwc2;

    protected Ranting $ranting1A;
    protected Ranting $ranting1B;
    protected Ranting $ranting2A;

    protected Relawan $relawan1A;
    protected Relawan $relawan1B;
    protected Relawan $relawan2A;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Roles
        $rolePc = Role::firstOrCreate(['name' => Role::PC_SUPERADMIN], ['label' => 'Super Admin PC']);
        $roleMwc = Role::firstOrCreate(['name' => Role::MWC], ['label' => 'Admin MWC']);
        $roleRanting = Role::firstOrCreate(['name' => Role::RANTING], ['label' => 'Admin Ranting']);

        // 2. MWCs
        $this->mwc1 = Mwc::create([
            'code'      => 'MWC01',
            'name'      => 'MWC Babat',
            'kecamatan' => 'Babat',
        ]);

        $this->mwc2 = Mwc::create([
            'code'      => 'MWC02',
            'name'      => 'MWC Lamongan',
            'kecamatan' => 'Lamongan',
        ]);

        // 3. Rantings
        $this->ranting1A = Ranting::create([
            'mwc_id'    => $this->mwc1->id,
            'code'      => 'MWC01R01',
            'name'      => 'Ranting Banaran',
            'desa'      => 'Banaran',
            'is_active' => true,
        ]);

        $this->ranting1B = Ranting::create([
            'mwc_id'    => $this->mwc1->id,
            'code'      => 'MWC01R02',
            'name'      => 'Ranting Datinawong',
            'desa'      => 'Datinawong',
            'is_active' => true,
        ]);

        $this->ranting2A = Ranting::create([
            'mwc_id'    => $this->mwc2->id,
            'code'      => 'MWC02R01',
            'name'      => 'Ranting Sidorejo',
            'desa'      => 'Sidorejo',
            'is_active' => true,
        ]);

        // 4. Users
        $this->pcUser = User::factory()->create([
            'role_id'   => $rolePc->id,
            'is_active' => true,
        ]);

        $this->mwcUser = User::factory()->create([
            'role_id'   => $roleMwc->id,
            'mwc_id'    => $this->mwc1->id,
            'is_active' => true,
        ]);

        $this->rantingUser = User::factory()->create([
            'role_id'    => $roleRanting->id,
            'ranting_id' => $this->ranting1A->id,
            'is_active'  => true,
        ]);

        // Attach menu access for non-superadmin users (CheckMenuAccess middleware)
        $menu = \App\Models\Menu::firstOrCreate(
            ['route_name' => 'relawans.index'],
            ['name' => 'Manajemen Relawan', 'category' => 'operasional', 'is_active' => true]
        );
        $this->mwcUser->menus()->sync([$menu->id]);
        $this->rantingUser->menus()->sync([$menu->id]);

        // 5. Relawans
        $this->relawan1A = Relawan::create([
            'ranting_id' => $this->ranting1A->id,
            'nama'       => 'Relawan Ahmad Babat 1A',
            'nik'        => '3524010101900001',
            'no_hp'      => '081234567891',
            'area_tugas' => 'RT 01 RW 01',
            'status'     => Relawan::STATUS_ACTIVE,
        ]);

        $this->relawan1B = Relawan::create([
            'ranting_id' => $this->ranting1B->id,
            'nama'       => 'Relawan Budi Babat 1B',
            'nik'        => '3524010101900002',
            'no_hp'      => '081234567892',
            'area_tugas' => 'RT 02 RW 01',
            'status'     => Relawan::STATUS_ACTIVE,
        ]);

        $this->relawan2A = Relawan::create([
            'ranting_id' => $this->ranting2A->id,
            'nama'       => 'Relawan Candra Lamongan 2A',
            'nik'        => '3524010101900003',
            'no_hp'      => '081234567893',
            'area_tugas' => 'RT 01 RW 02',
            'status'     => Relawan::STATUS_ACTIVE,
        ]);
    }

    /**
     * Pengujian tampilan awal PC: Melihat filter MWC sebelum Ranting dan seluruh relawan
     */
    public function test_pc_user_sees_mwc_filter_and_all_relawans(): void
    {
        $this->actingAs($this->pcUser);

        $response = $this->get(route('relawans.index'));

        $response->assertOk();
        $response->assertSee('Filter MWC');
        $response->assertSee('Filter Ranting');
        $response->assertSee('Relawan Ahmad Babat 1A');
        $response->assertSee('Relawan Budi Babat 1B');
        $response->assertSee('Relawan Candra Lamongan 2A');

        // Pastikan opsi MWC tampil
        $response->assertSee($this->mwc1->name);
        $response->assertSee($this->mwc2->name);
    }

    /**
     * Pengujian filter berdasarkan MWC: Data Ranting dan Relawan terseleksi berdasarkan MWC yang dipilih
     */
    public function test_filter_by_mwc_shows_only_relawans_and_rantings_of_selected_mwc(): void
    {
        $this->actingAs($this->pcUser);

        $response = $this->get(route('relawans.index', ['mwc_id' => $this->mwc1->id]));

        $response->assertOk();

        // 1. Relawan di MWC 1 harus tampil
        $response->assertSee('Relawan Ahmad Babat 1A');
        $response->assertSee('Relawan Budi Babat 1B');

        // 2. Relawan di MWC 2 TIDAK boleh tampil
        $response->assertDontSee('Relawan Candra Lamongan 2A');

        // 3. Dropdown ranting hanya menampilkan ranting milik MWC 1
        $viewRantings = $response->viewData('rantings');
        $this->assertTrue($viewRantings->contains('id', $this->ranting1A->id));
        $this->assertTrue($viewRantings->contains('id', $this->ranting1B->id));
        $this->assertFalse($viewRantings->contains('id', $this->ranting2A->id));
    }

    /**
     * Pengujian filter spesifik MWC dan Ranting
     */
    public function test_filter_by_mwc_and_specific_ranting(): void
    {
        $this->actingAs($this->pcUser);

        $response = $this->get(route('relawans.index', [
            'mwc_id'     => $this->mwc1->id,
            'ranting_id' => $this->ranting1A->id,
        ]));

        $response->assertOk();
        $response->assertSee('Relawan Ahmad Babat 1A');
        $response->assertDontSee('Relawan Budi Babat 1B');
        $response->assertDontSee('Relawan Candra Lamongan 2A');
    }

    /**
     * Pengujian hak akses MWC: Otomatis terisolasi ke MWC-nya sendiri
     */
    public function test_mwc_user_is_scoped_to_their_mwc(): void
    {
        $this->actingAs($this->mwcUser);

        $response = $this->get(route('relawans.index'));

        $response->assertOk();
        $response->assertSee('Relawan Ahmad Babat 1A');
        $response->assertSee('Relawan Budi Babat 1B');
        $response->assertDontSee('Relawan Candra Lamongan 2A');

        // Dropdown ranting hanya untuk MWC miliknya
        $viewRantings = $response->viewData('rantings');
        $this->assertTrue($viewRantings->contains('id', $this->ranting1A->id));
        $this->assertFalse($viewRantings->contains('id', $this->ranting2A->id));
    }

    /**
     * Pengujian hak akses Ranting: Otomatis terisolasi ke Ranting-nya sendiri
     */
    public function test_ranting_user_is_scoped_to_their_ranting(): void
    {
        $this->actingAs($this->rantingUser);

        $response = $this->get(route('relawans.index'));

        $response->assertOk();
        $response->assertSee('Relawan Ahmad Babat 1A');
        $response->assertDontSee('Relawan Budi Babat 1B');
        $response->assertDontSee('Relawan Candra Lamongan 2A');
    }
}
