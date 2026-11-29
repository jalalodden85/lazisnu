<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\KoinTransaction;
use App\Models\Mwc;
use App\Models\OnlineDonation;
use App\Models\Penthong;
use App\Models\ProgramCategory;
use App\Models\Ranting;
use App\Models\Relawan;
use App\Models\Role;
use App\Models\User;
use App\Notifications\NewKoinSetoranNotification;
use App\Notifications\NewOnlineDonationNotification;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ChromeLeadershipNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $ketua;
    protected User $sekretaris;
    protected User $bendahara;
    protected User $adminOnline;
    protected User $adminKoin;
    protected User $rantingUser;

    protected Campaign $campaign;
    protected Penthong $activePenthong;
    protected Relawan $relawan;
    protected Ranting $ranting;
    protected Mwc $mwc;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Buat Roles Pimpinan & Admin
        $roleSuperAdmin  = Role::firstOrCreate(['name' => Role::PC_SUPERADMIN], ['label' => 'Super Admin PC']);
        $roleKetua       = Role::firstOrCreate(['name' => Role::PC_KETUA], ['label' => 'Ketua PC LAZISNU']);
        $roleSekretaris  = Role::firstOrCreate(['name' => Role::PC_SEKRETARIS], ['label' => 'Sekretaris PC']);
        $roleBendahara   = Role::firstOrCreate(['name' => Role::PC_BENDAHARA], ['label' => 'Bendahara PC']);
        $roleAdminOnline = Role::firstOrCreate(['name' => Role::PC_ADMIN_ONLINE], ['label' => 'Admin Donasi Online']);
        $roleAdminKoin   = Role::firstOrCreate(['name' => Role::PC_ADMIN_KOIN], ['label' => 'Admin KOIN NU']);
        $roleRanting     = Role::firstOrCreate(['name' => Role::RANTING], ['label' => 'Admin Ranting']);

        // 2. Buat Users
        $this->superAdmin  = User::factory()->create(['role_id' => $roleSuperAdmin->id, 'is_active' => true]);
        $this->ketua       = User::factory()->create(['role_id' => $roleKetua->id, 'is_active' => true]);
        $this->sekretaris  = User::factory()->create(['role_id' => $roleSekretaris->id, 'is_active' => true]);
        $this->bendahara   = User::factory()->create(['role_id' => $roleBendahara->id, 'is_active' => true]);
        $this->adminOnline = User::factory()->create(['role_id' => $roleAdminOnline->id, 'is_active' => true]);
        $this->adminKoin   = User::factory()->create(['role_id' => $roleAdminKoin->id, 'is_active' => true]);
        $this->rantingUser = User::factory()->create(['role_id' => $roleRanting->id, 'is_active' => true]);

        // 3. Setup Master Data
        $category = ProgramCategory::firstOrCreate(
            ['slug' => 'program-pendidikan'],
            ['name' => 'Program Pendidikan']
        );

        $this->campaign = Campaign::firstOrCreate(
            ['slug' => 'beasiswa-santri-berprestasi'],
            [
                'category_id'       => $category->id,
                'title'             => 'Beasiswa Santri Berprestasi',
                'short_description' => 'Bantuan pendidikan santri berprestasi',
                'story_description' => 'Deskripsi lengkap cerita campaign beasiswa',
                'start_date'        => now()->toDateString(),
                'target_amount'     => 10000000,
                'collected_amount'  => 0,
                'status'            => 'active',
                'is_featured'       => true,
            ]
        );

        $this->mwc = Mwc::firstOrCreate(
            ['code' => 'MWC01'],
            ['name' => 'MWC Babat', 'kecamatan' => 'Babat']
        );

        $this->ranting = Ranting::firstOrCreate(
            ['code' => 'MWC01R01'],
            [
                'mwc_id'    => $this->mwc->id,
                'name'      => 'Ranting Banaran',
                'desa'      => 'Banaran',
                'is_active' => true,
            ]
        );

        $this->activePenthong = Penthong::create([
            'nama_periode' => 'Penthong Periode Uji Coba ' . uniqid(),
            'bulan'        => (int) date('m'),
            'tahun'        => (int) date('Y'),
            'start_date'   => now()->startOfMonth()->toDateString(),
            'end_date'     => now()->endOfMonth()->toDateString(),
            'status'       => Penthong::STATUS_AKTIF,
            'is_active'    => true,
        ]);

        $this->relawan = Relawan::create([
            'ranting_id'   => $this->ranting->id,
            'nama'         => 'Ahmad Mujib',
            'nik'          => '3524010101900001',
            'no_hp'        => '081234567890',
            'area_tugas'   => 'Dusun Krajan',
            'status'       => Relawan::STATUS_ACTIVE,
        ]);
    }

    /**
     * Uji alur donasi online: terdistribusi ke Admin PC, Ketua, Sekretaris, Bendahara, dan Admin Online
     */
    public function test_online_donation_dispatches_notification_to_leadership_and_admin_online(): void
    {
        $response = $this->post(route('donation.store'), [
            'campaign_id'    => $this->campaign->id,
            'kategori'       => 'infaq',
            'donor_name'     => 'H. Abdullah',
            'donor_phone'    => '081299988877',
            'donor_email'    => 'abdullah@example.com',
            'amount'         => 500000,
            'payment_method' => 'transfer_bri',
            'prayer_message' => 'Semoga barokah untuk santri',
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        // 1. Pastikan donasi tersimpan di database
        $donation = OnlineDonation::where('donor_name', 'H. Abdullah')->first();
        $this->assertNotNull($donation);
        $this->assertEquals(500000, $donation->amount);

        // 2. Pastikan notifikasi masuk ke database pimpinan & admin
        $leadershipUsers = [
            $this->superAdmin,
            $this->ketua,
            $this->sekretaris,
            $this->bendahara,
            $this->adminOnline,
        ];

        foreach ($leadershipUsers as $leader) {
            $notif = $leader->notifications()
                ->where('type', NewOnlineDonationNotification::class)
                ->first();

            $this->assertNotNull($notif, "Notifikasi tidak ditemukan untuk {$leader->role?->label}");
            $this->assertEquals('online_donation', $notif->data['type']);
            $this->assertStringContainsString('Donasi Online Baru Masuk', $notif->data['title']);
            $this->assertStringContainsString('H. Abdullah', $notif->data['message']);
            $this->assertEquals($donation->id, $notif->data['donation_id']);
        }

        // 3. Pastikan user ranting TIDAK menerima notifikasi ini
        $this->assertEquals(0, $this->rantingUser->notifications()->count());
    }

    /**
     * Uji alur setoran koin: terdistribusi ke Admin PC, Ketua, Sekretaris, Bendahara, dan Admin Koin
     */
    public function test_koin_setoran_dispatches_notification_to_leadership_and_admin_koin(): void
    {
        $this->actingAs($this->superAdmin);

        $response = $this->post(route('transactions.store'), [
            'penthong_id'     => $this->activePenthong->id,
            'relawan_id'      => $this->relawan->id,
            'amount'          => 750000,
            'collection_date' => now()->toDateString(),
            'notes'           => 'Setoran kaleng RT 01 dan 02',
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        // 1. Pastikan transaksi tersimpan
        $transaction = KoinTransaction::where('relawan_id', $this->relawan->id)->latest()->first();
        $this->assertNotNull($transaction);
        $this->assertEquals(750000, $transaction->amount);

        // 2. Pastikan notifikasi masuk ke database pimpinan & admin koin
        $recipients = [
            $this->superAdmin,
            $this->ketua,
            $this->sekretaris,
            $this->bendahara,
            $this->adminKoin,
        ];

        foreach ($recipients as $recipient) {
            $notif = $recipient->notifications()
                ->where('type', NewKoinSetoranNotification::class)
                ->first();

            $this->assertNotNull($notif, "Notifikasi koin tidak ditemukan untuk {$recipient->role?->label}");
            $this->assertEquals('koin_setoran', $notif->data['type']);
            $this->assertStringContainsString('Setoran Koin Baru Masuk', $notif->data['title']);
            $this->assertStringContainsString('Ahmad Mujib', $notif->data['message']);
            $this->assertEquals($transaction->id, $notif->data['transaction_id']);
        }
    }

    /**
     * Uji endpoint API real-time unread untuk polling Google Chrome
     */
    public function test_notification_unread_realtime_endpoint(): void
    {
        $this->ketua->notify(new class extends \Illuminate\Notifications\Notification {
            public function via($notifiable) { return ['database']; }
            public function toArray($notifiable) {
                return [
                    'type'     => 'online_donation',
                    'title'    => 'Donasi Online Baru Masuk!',
                    'message'  => 'Donasi Rp 1.000.000 diterima',
                    'url'      => 'http://localhost/admin/online-donations/1',
                    'open_url' => 'http://localhost/notifications/1/open',
                    'icon'     => 'http://localhost/logo_lazisnu_lmg.png',
                ];
            }
        });

        $this->actingAs($this->ketua);

        $response = $this->getJson(route('notifications.unread-realtime'));
        $response->assertOk();
        $response->assertJson([
            'success'      => true,
            'unread_count' => 1,
        ]);

        $response->assertJsonStructure([
            'success',
            'unread_count',
            'notifications' => [
                '*' => [
                    'id',
                    'type',
                    'title',
                    'message',
                    'url',
                    'open_url',
                    'icon',
                    'created_at',
                    'timestamp',
                ]
            ]
        ]);
    }

    /**
     * Uji pembukaan notifikasi: menandai terbaca dan redirect ke target URL
     */
    public function test_notification_open_marks_as_read_and_redirects(): void
    {
        $this->bendahara->notify(new class extends \Illuminate\Notifications\Notification {
            public function via($notifiable) { return ['database']; }
            public function toArray($notifiable) {
                return [
                    'type'  => 'koin_setoran',
                    'title' => 'Setoran Koin Baru',
                    'url'   => 'http://localhost:8000/transactions/10',
                ];
            }
        });

        $notification = $this->bendahara->unreadNotifications()->first();
        $this->assertNotNull($notification);
        $this->assertTrue($notification->unread());

        $this->actingAs($this->bendahara);

        $response = $this->get(route('notifications.open', ['id' => $notification->id]));
        $response->assertRedirect('http://localhost:8000/transactions/10');

        $this->assertFalse($notification->fresh()->unread());
    }

    /**
     * Uji AJAX mark-as-read untuk single notification
     */
    public function test_notification_mark_as_read_ajax(): void
    {
        $this->sekretaris->notify(new class extends \Illuminate\Notifications\Notification {
            public function via($notifiable) { return ['database']; }
            public function toArray($notifiable) {
                return ['title' => 'Test', 'message' => 'Uji coba'];
            }
        });

        $notification = $this->sekretaris->unreadNotifications()->first();
        $this->actingAs($this->sekretaris);

        $response = $this->postJson(route('notifications.mark-as-read', ['id' => $notification->id]));
        $response->assertOk();
        $response->assertJson([
            'success'      => true,
            'unread_count' => 0,
        ]);

        $this->assertFalse($notification->fresh()->unread());
    }

    /**
     * Uji mark-all-read
     */
    public function test_notification_mark_all_read(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->superAdmin->notify(new class extends \Illuminate\Notifications\Notification {
                public function via($notifiable) { return ['database']; }
                public function toArray($notifiable) {
                    return ['title' => 'Notif', 'message' => 'Pesan'];
                }
            });
        }

        $this->assertEquals(3, $this->superAdmin->unreadNotifications()->count());

        $this->actingAs($this->superAdmin);
        $response = $this->postJson(route('notifications.mark-all-read'));

        $response->assertOk();
        $response->assertJson([
            'success'      => true,
            'unread_count' => 0,
        ]);

        $this->assertEquals(0, $this->superAdmin->unreadNotifications()->count());
    }

    /**
     * Uji tombol pengujian notifikasi Chrome (send-test)
     */
    public function test_notification_send_test(): void
    {
        $this->actingAs($this->superAdmin);

        $response = $this->postJson(route('notifications.send-test'));
        $response->assertOk();
        $response->assertJson([
            'success'      => true,
            'unread_count' => 1,
        ]);

        $this->assertEquals(1, $this->superAdmin->unreadNotifications()->count());
        $notif = $this->superAdmin->unreadNotifications()->first();
        $this->assertStringContainsString('Notifikasi Google Chrome Aktif', $notif->data['title']);
    }
}
