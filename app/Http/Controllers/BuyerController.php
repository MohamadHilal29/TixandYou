<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class BuyerController extends Controller
{
    public function home(Request $request): View
    {
        Event::syncPastDueEvents();
        Order::expireStaleOrders();

        $query = Event::with(['eo', 'ticketCategories'])
            ->whereIn('status', ['published', 'completed']);

        $search = trim((string) ($request->query('q') ?? $request->query('search') ?? ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('venue_name', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $events = $query->orderBy('event_date', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->sortBy(function (Event $event) {
                $isPastDue = $event->is_past_due || $event->status === 'completed';
                if ($isPastDue) {
                    return [2, -($event->event_date?->timestamp ?? 0), $event->id];
                }

                $totalQuota = (int) $event->ticketCategories->sum('quota');
                $totalSold = (int) $event->ticketCategories->sum('sold');
                $isSoldOut = $totalQuota > 0 && ($totalQuota - $totalSold) <= 0;

                if ($isSoldOut) {
                    return [1, $event->event_date?->timestamp ?? 0, $event->id];
                }

                return [0, $event->event_date?->timestamp ?? 0, $event->id];
            })
            ->values();

        $defaultCategories = ['Musik & Konser', 'Festival', 'Workshop'];
        $dbCategories = Schema::hasColumn('events', 'category')
            ? $events->pluck('category')->filter()->unique()->values()->all()
            : [];

        $categories = collect(array_merge($defaultCategories, $dbCategories))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return view('buyer.home', compact('events', 'categories'));
    }

    public function detail(Event $event): View|RedirectResponse
    {
        Event::syncPastDueEvents();
        Order::expireStaleOrders();
        $event->refresh();

        abort_if(! in_array($event->status, ['published', 'completed', 'cancelled'], true), 404);

        if ($event->status === 'completed' || $event->is_past_due) {
            return redirect()
                ->route('home')
                ->withErrors(['event' => "Event '{$event->title}' telah berakhir sehingga halaman detail tidak lagi dapat diakses."]);
        }

        $event->load(['eo', 'ticketCategories']);

        return view('buyer.detail', compact('event'));
    }

    public function tickets(Event $event): View|RedirectResponse
    {
        Event::syncPastDueEvents();
        Order::expireStaleOrders();
        $event->refresh();

        abort_if(! in_array($event->status, ['published', 'completed', 'cancelled'], true), 404);

        if ($event->status === 'completed' || $event->is_past_due) {
            return redirect()
                ->route('home')
                ->withErrors(['event' => "Event '{$event->title}' telah berakhir."]);
        }

        if ($event->status !== 'published' || $event->is_cancelled) {
            return redirect()
                ->route('event.detail', $event->slug)
                ->withErrors(['tickets' => 'Penjualan tiket untuk event ini sudah ditutup.']);
        }

        $event->load(['eo', 'ticketCategories']);

        return view('buyer.ticket-select', compact('event'));
    }
}