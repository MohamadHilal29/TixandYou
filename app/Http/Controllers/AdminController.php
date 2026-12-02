<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Order;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function dashboard(): View
    {
        Event::syncPastDueEvents();
        Order::expireStaleOrders();

        $pendingEos = collect();
        if (Schema::hasColumn('users', 'eo_status')) {
            $pendingEos = User::where('eo_status', 'pending')
                ->whereIn('role', ['user'])
                ->latest()
                ->get();
        }

        $pendingEvents = Event::with(['eo', 'ticketCategories'])
            ->where('status', 'pending')
            ->latest()
            ->get();

        $allEvents = Event::with(['eo', 'ticketCategories'])
            ->latest()
            ->get();

        $paidOrdersCount = DB::table('orders')
            ->when(Schema::hasColumn('orders', 'payment_status'), function ($q) {
                $q->whereIn('payment_status', ['paid', 'completed', 'confirmed', 'settlement']);
            })
            ->count();

        return view('admin.dashboard', compact('pendingEos', 'pendingEvents', 'allEvents', 'paidOrdersCount'));
    }

    public function approveEo(Request $request, User $user): RedirectResponse
    {
        $update = ['role' => 'eo'];
        if (Schema::hasColumn('users', 'eo_status')) {
            $update['eo_status'] = 'approved';
        }
        $user->update($update);

        $admin = Auth::user();
        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'EO_APPLICATION_APPROVED',
            'description' => "Admin {$admin->name} menyetujui pendaftaran EO untuk {$user->name} ({$user->email}).",
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', "Akun {$user->name} resmi diaktifkan menjadi Event Organizer (EO).");
    }

    public function rejectEo(Request $request, User $user): RedirectResponse
    {
        if (Schema::hasColumn('users', 'eo_status')) {
            $user->update(['eo_status' => 'rejected']);
        }

        $admin = Auth::user();
        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'EO_APPLICATION_REJECTED',
            'description' => "Admin {$admin->name} menolak pendaftaran EO untuk {$user->name} ({$user->email}).",
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', "Pengajuan pendaftaran EO dari {$user->name} telah ditolak.");
    }

    public function approveEvent(Request $request, Event $event): RedirectResponse
    {
        $event->update(['status' => 'published']);

        $admin = Auth::user();
        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'EVENT_APPROVED',
            'description' => "Admin {$admin->name} menyetujui dan menayangkan event '{$event->title}'.",
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', "Event '{$event->title}' berhasil disetujui dan langsung tayang di homepage.");
    }

    public function rejectEvent(Request $request, Event $event): RedirectResponse
    {
        $event->update(['status' => 'rejected']);

        $admin = Auth::user();
        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'EVENT_REJECTED',
            'description' => "Admin {$admin->name} menolak pengajuan event '{$event->title}'.",
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', "Event '{$event->title}' telah ditolak.");
    }

    public function cancelEvent(Request $request, Event $event): RedirectResponse
    {
        $validated = $request->validate([
            'cancellation_reason' => ['nullable', 'string', 'max:500'],
        ]);

        if ($event->status === 'cancelled') {
            return back()->with('error', "Event '{$event->title}' sudah berstatus dibatalkan.");
        }

        $reason = trim((string) ($validated['cancellation_reason'] ?? '')) ?: 'Event dibatalkan oleh penyelenggara/admin. Seluruh tiket lunas otomatis masuk proses refund.';
        $admin = Auth::user();

        $stats = DB::transaction(function () use ($event, $reason, $admin, $request) {
            // 1. Batalkan pesanan pending agar kuota dilepas
            $pendingOrders = Order::where('event_id', $event->id)
                ->where('payment_status', 'pending')
                ->get();

            foreach ($pendingOrders as $pendingOrder) {
                $pendingOrder->releaseQuotaAndMark('expired');
            }

            // 2. Ubah seluruh pesanan lunas menjadi refunded
            $paidOrderIds = Order::where('event_id', $event->id)
                ->where('payment_status', 'paid')
                ->pluck('id');

            $refundedOrdersCount = 0;
            if ($paidOrderIds->isNotEmpty()) {
                $refundedOrdersCount = Order::whereIn('id', $paidOrderIds)->update([
                    'payment_status' => 'refunded',
                    'updated_at' => now(),
                ]);
            }

            // 3. Ubah status seluruh tiket terkait menjadi refunded (diblokir di Web Scanner)
            $refundedTicketsCount = DB::table('tickets')
                ->where(function ($q) use ($event, $paidOrderIds) {
                    $q->where('event_id', $event->id);
                    if ($paidOrderIds->isNotEmpty()) {
                        $q->orWhereIn('order_id', $paidOrderIds);
                    }
                })
                ->update([
                    'status' => 'refunded',
                    'updated_at' => now(),
                ]);

            // 4. Reset kuota terjual pada kategori tiket event ini
            TicketCategory::where('event_id', $event->id)->update(['sold' => 0]);

            // 5. Update status event menjadi cancelled
            $event->update([
                'status' => 'cancelled',
                'rejection_reason' => $reason,
            ]);

            AuditLog::create([
                'user_id' => $admin->id,
                'action' => 'EVENT_CANCELLED_MASS_REFUND',
                'description' => "Admin {$admin->name} membatalkan event '{$event->title}' dan memicu refund massal ({$refundedOrdersCount} pesanan, {$refundedTicketsCount} tiket). Alasan: {$reason}",
                'ip_address' => $request->ip(),
            ]);

            return [
                'orders' => $refundedOrdersCount,
                'tickets' => $refundedTicketsCount,
            ];
        });

        return back()->with('success', "Event '{$event->title}' resmi dibatalkan. {$stats['orders']} pesanan lunas & {$stats['tickets']} tiket diubah menjadi REFUNDED.");
    }
}