<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    /**
     * Mengambil daftar notifikasi belum dibaca untuk polling real-time Google Chrome
     */
    public function unreadRealtime(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json([
                'success' => false,
                'unread_count' => 0,
                'notifications' => [],
            ], 401);
        }

        $notifications = $user->unreadNotifications()
            ->latest()
            ->limit(15)
            ->get();

        $items = $notifications->map(function ($item) {
            $data = (array) $item->data;
            return [
                'id'         => (string) $item->id,
                'type'       => $data['type'] ?? 'general',
                'title'      => $data['title'] ?? 'Pemberitahuan Baru',
                'message'    => $data['message'] ?? '',
                'url'        => $data['url'] ?? '#',
                'open_url'   => route('notifications.open', ['id' => $item->id]),
                'icon'       => $data['icon'] ?? asset('logo_lazisnu_lmg.png'),
                'created_at' => $item->created_at?->diffForHumans() ?? 'Baru saja',
                'timestamp'  => $item->created_at?->toIso8601String(),
                'raw_data'   => $data,
            ];
        });

        return response()->json([
            'success'       => true,
            'unread_count'  => $user->unreadNotifications()->count(),
            'notifications' => $items,
        ]);
    }

    /**
     * Membuka notifikasi, menandainya sebagai terbaca, dan meneruskan user ke URL tujuan
     */
    public function openNotification(string $id): RedirectResponse
    {
        $user = Auth::user();
        if (!$user) {
            return redirect()->route('login');
        }

        $notification = $user->notifications()->where('id', $id)->first();

        if ($notification) {
            if ($notification->unread()) {
                $notification->markAsRead();
            }

            $targetUrl = $notification->data['url'] ?? null;
            if ($targetUrl && filter_var($targetUrl, FILTER_VALIDATE_URL)) {
                return redirect()->to($targetUrl);
            }
        }

        return redirect()->route('dashboard');
    }

    /**
     * Menandai satu notifikasi sebagai terbaca via AJAX
     */
    public function markAsRead(string $id): JsonResponse
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        $notification = $user->notifications()->where('id', $id)->first();
        if ($notification) {
            $notification->markAsRead();
        }

        return response()->json([
            'success'      => true,
            'unread_count' => $user->unreadNotifications()->count(),
        ]);
    }

    /**
     * Menandai seluruh notifikasi user saat ini sebagai sudah dibaca
     */
    public function markAllRead(Request $request)
    {
        $user = Auth::user();
        if (!$user) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
            }
            return redirect()->route('login');
        }

        $user->unreadNotifications->markAsRead();

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success'      => true,
                'message'      => 'Semua notifikasi berhasil ditandai sebagai dibaca.',
                'unread_count' => 0,
            ]);
        }

        return back()->with('success', 'Semua notifikasi berhasil ditandai sebagai dibaca.');
    }

    /**
     * Mengirim notifikasi uji coba ke user yang sedang login untuk memverifikasi Google Chrome Desktop Notification
     */
    public function sendTestNotification(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        $testNotification = new class extends Notification {
            public function via(object $notifiable): array
            {
                return ['database'];
            }

            public function toArray(object $notifiable): array
            {
                return [
                    'type'     => 'test_notification',
                    'title'    => '🔔 Notifikasi Google Chrome Aktif!',
                    'message'  => 'Alhamdulillah, integrasi notifikasi real-time desktop Google Chrome LAZISNU Lamongan berhasil dikonfigurasi.',
                    'url'      => route('dashboard'),
                    'icon'     => asset('logo_lazisnu_lmg.png'),
                ];
            }
        };

        $user->notify($testNotification);

        return response()->json([
            'success'      => true,
            'message'      => 'Notifikasi uji coba berhasil dikirim. Periksa notifikasi Google Chrome Anda!',
            'unread_count' => $user->unreadNotifications()->count(),
        ]);
    }
}
