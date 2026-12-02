@extends('layouts.app')

@section('title', 'Pembayaran Pesanan - Tix and You')

@section('content')
@php
    $orderCode = $order->order_code ?? $order->order_number ?? ($details['order_code'] ?? 'ORD-' . $order->id);
    $totalAmount = (float) ($order->total_amount ?? ($details['total_amount'] ?? 0));
    $isExpired = $order->is_expired || $order->payment_status === 'expired';
    $expiresTimestamp = $order->expires_at->timestamp * 1000;
    $snapToken = $order->snap_token ?? ('SNAP-' . strtoupper(substr(md5($orderCode), 0, 14)));
@endphp

<div class="max-w-2xl mx-auto space-y-6">
    @if ($errors->any())
        <div class="p-4 rounded-xl bg-red-50 text-red-900 border border-red-200 text-xs font-medium">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="bg-white rounded-2xl p-6 sm:p-8 border border-zinc-200/80 shadow-xs space-y-6">
        @if ($isExpired)
            <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-900 text-xs space-y-1">
                <p class="font-bold">Waktu Pembayaran Habis (Kedaluwarsa) / Pesanan Dibatalkan</p>
                <p>Batas waktu pembayaran 15 menit telah berakhir sehingga kuota tiket otomatis dilepas kembali. Silakan lakukan pemesanan ulang jika tiket masih tersedia.</p>
            </div>
        @else
            <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="space-y-0.5">
                    <p class="font-bold">Kuota Tiket Terkunci &bull; Menunggu Pembayaran</p>
                    <p>Selesaikan pembayaran sebelum waktu habis agar kuota tiket tidak dilepas otomatis.</p>
                </div>
                <div class="px-3.5 py-2 rounded-xl bg-amber-900 text-white text-center shrink-0">
                    <p class="text-[10px] uppercase tracking-wider text-amber-200">Sisa Waktu</p>
                    <p id="payment-countdown" data-expires="{{ $expiresTimestamp }}" class="text-base font-mono font-extrabold">15:00</p>
                </div>
            </div>
        @endif

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 border-b border-zinc-100">
            <div>
                <p class="text-xs text-[#52525B]">Kode Pesanan</p>
                <h1 class="text-lg font-bold text-[#0A0A0A]">{{ $orderCode }}</h1>
                <p class="text-xs text-[#52525B] mt-0.5">Event: <strong class="text-[#0A0A0A]">{{ $order->event->title ?? '-' }}</strong></p>
            </div>
            <div class="sm:text-right">
                <p class="text-xs text-[#52525B]">Total Tagihan</p>
                <p class="text-xl font-bold text-[#0A0A0A]">
                    Rp {{ number_format($totalAmount, 0, ',', '.') }}
                </p>
            </div>
        </div>

        @if ($isExpired)
            <div class="flex items-center justify-between gap-3">
                <a href="{{ route('home') }}" class="w-full text-center py-3 text-xs font-semibold text-white bg-[#0A0A0A] hover:bg-zinc-800 rounded-xl transition">
                    Kembali ke Beranda
                </a>
            </div>
        @else
            <form id="payment-confirm-form" action="{{ route('checkout.payment.confirm', $order->id) }}" method="POST" class="space-y-4">
                @csrf
                <p class="text-xs font-bold uppercase tracking-wider text-[#52525B]">Pilih Metode Pembayaran (Midtrans Snap)</p>

                <div class="space-y-2.5">
                    @foreach ([
                        ['value' => 'QRIS Instan', 'label' => 'QRIS (GoPay, OVO, DANA, ShopeePay, Mobile Banking)', 'tag' => 'Otomatis', 'type' => 'qris'],
                        ['value' => 'BCA Virtual Account', 'label' => 'BCA Virtual Account (Nomor VA Otomatis)', 'tag' => 'Instan', 'type' => 'va'],
                        ['value' => 'Mandiri Virtual Account', 'label' => 'Mandiri Virtual Account (Nomor VA Otomatis)', 'tag' => 'Instan', 'type' => 'va'],
                        ['value' => 'BNI Virtual Account', 'label' => 'BNI Virtual Account (Nomor VA Otomatis)', 'tag' => 'Instan', 'type' => 'va'],
                    ] as $index => $method)
                        <label class="flex items-center justify-between p-4 rounded-xl border border-zinc-200/80 bg-[#FAFAFA] hover:border-[#0A0A0A] cursor-pointer transition">
                            <div class="flex items-center gap-3">
                                <input type="radio" name="payment_method" value="{{ $method['value'] }}"
                                       data-method-type="{{ $method['type'] }}"
                                       {{ $index === 0 ? 'checked' : '' }}
                                       class="w-4 h-4 accent-[#0A0A0A]">
                                <div>
                                    <p class="text-sm font-bold text-[#0A0A0A]">{{ $method['value'] }}</p>
                                    <p class="text-[11px] text-[#52525B]">{{ $method['label'] }}</p>
                                </div>
                            </div>
                            <span class="px-2.5 py-0.5 text-[11px] font-semibold bg-white border border-zinc-200 rounded-full text-[#0A0A0A]">
                                {{ $method['tag'] }}
                            </span>
                        </label>
                    @endforeach
                </div>

                <div class="pt-2 flex flex-col sm:flex-row gap-3">
                    <button type="button" onclick="openMidtransSnapModal()"
                            class="flex-1 py-3.5 px-5 text-xs sm:text-sm font-semibold text-white bg-[#0A0A0A] hover:bg-zinc-800 rounded-xl transition cursor-pointer">
                        Bayar Sekarang via Midtrans Snap
                    </button>
                </div>
            </form>

            <!-- Tombol Batalkan Pesanan -->
            <form action="{{ route('checkout.payment.cancel', $order->id) }}" method="POST"
                  onsubmit="return confirm('Batalkan pesanan ini? Kuota tiket yang dipesan akan dikembalikan.');"
                  class="pt-2 border-t border-zinc-100 flex justify-between items-center">
                @csrf
                <span class="text-[11px] text-[#52525B]">Ingin mengubah jumlah atau kategori tiket?</span>
                <button type="submit" class="text-xs font-semibold text-red-600 hover:text-red-700 underline cursor-pointer">
                    Batalkan Pesanan
                </button>
            </form>
        @endif
    </div>
</div>

@if (! $isExpired)
<!-- Modal Simulasi Midtrans Snap Gateway -->
<div id="midtrans-snap-modal" class="hidden fixed inset-0 z-50 bg-black/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full overflow-hidden shadow-2xl border border-zinc-200">
        <!-- Header Snap -->
        <div class="bg-[#002855] text-white px-5 py-4 flex items-center justify-between">
            <div>
                <div class="flex items-center gap-2">
                    <span class="text-xs font-extrabold tracking-wide uppercase">Midtrans Snap</span>
                    <span class="px-2 py-0.5 text-[9px] font-bold bg-amber-400 text-[#002855] rounded">SANDBOX</span>
                </div>
                <p class="text-[11px] text-blue-200 mt-0.5">Tix and You &bull; {{ $orderCode }}</p>
            </div>
            <button type="button" onclick="closeMidtransSnapModal()" class="text-blue-200 hover:text-white text-sm font-bold cursor-pointer">&#10005;</button>
        </div>

        <!-- Ringkasan Nominal & Timer -->
        <div class="px-5 py-3.5 bg-[#F8FAFC] border-b border-zinc-200 flex items-center justify-between">
            <div>
                <p class="text-[11px] text-[#52525B]">Total Pembayaran</p>
                <p class="text-lg font-extrabold text-[#0A0A0A]">Rp {{ number_format($totalAmount, 0, ',', '.') }}</p>
            </div>
            <div class="text-right">
                <p class="text-[10px] text-[#52525B]">Bayar sebelum</p>
                <p id="snap-modal-timer" class="text-xs font-mono font-bold text-amber-700">15:00</p>
            </div>
        </div>

        <!-- Body Instruksi Dinamis -->
        <div class="p-5 space-y-4 text-xs">
            <div class="flex items-center justify-between">
                <span class="text-[#52525B]">Metode Dipilih:</span>
                <span id="snap-selected-method" class="font-bold text-[#0A0A0A]">QRIS Instan</span>
            </div>

            <!-- Panel QRIS -->
            <div id="snap-qris-panel" class="p-4 rounded-xl bg-[#FAFAFA] border border-zinc-200 text-center space-y-2.5">
                <p class="text-[11px] font-bold text-[#0A0A0A]">Scan QRIS untuk Membayar</p>
                <div class="w-40 h-40 mx-auto bg-white p-2.5 rounded-xl border border-zinc-300 flex items-center justify-center">
                    <svg viewBox="0 0 100 100" class="w-full h-full text-[#0A0A0A]" fill="currentColor">
                        <rect x="5" y="5" width="28" height="28" fill="none" stroke="currentColor" stroke-width="6"/>
                        <rect x="13" y="13" width="12" height="12"/>
                        <rect x="67" y="5" width="28" height="28" fill="none" stroke="currentColor" stroke-width="6"/>
                        <rect x="75" y="13" width="12" height="12"/>
                        <rect x="5" y="67" width="28" height="28" fill="none" stroke="currentColor" stroke-width="6"/>
                        <rect x="13" y="75" width="12" height="12"/>
                        <rect x="42" y="8" width="8" height="8"/><rect x="52" y="18" width="8" height="8"/>
                        <rect x="40" y="38" width="10" height="10"/><rect x="56" y="42" width="8" height="8"/>
                        <rect x="12" y="44" width="12" height="8"/><rect x="74" y="46" width="14" height="8"/>
                        <rect x="44" y="62" width="8" height="12"/><rect x="60" y="68" width="12" height="8"/>
                        <rect x="78" y="76" width="12" height="12"/><rect x="42" y="84" width="14" height="8"/>
                    </svg>
                </div>
                <p class="text-[10px] font-mono text-[#52525B]">NMID: ID1026008819241 &bull; Token: {{ $snapToken }}</p>
            </div>

            <!-- Panel Virtual Account -->
            <div id="snap-va-panel" class="hidden p-4 rounded-xl bg-[#FAFAFA] border border-zinc-200 space-y-2.5">
                <p class="text-[11px] text-[#52525B]">Nomor Virtual Account</p>
                <div class="flex items-center justify-between gap-2 p-3 bg-white rounded-lg border border-zinc-300">
                    <span id="snap-va-number" class="font-mono text-sm font-extrabold text-[#0A0A0A]">88010{{ str_pad((string) $order->id, 11, '0', STR_PAD_LEFT) }}</span>
                    <button type="button" onclick="copySnapVa()" class="px-2.5 py-1 text-[10px] font-bold bg-zinc-100 hover:bg-zinc-200 rounded cursor-pointer">
                        Salin
                    </button>
                </div>
                <p class="text-[11px] text-[#52525B]">Transfer tepat sesuai nominal tagihan. Sistem akan memverifikasi secara otomatis.</p>
            </div>

            <div class="pt-2 space-y-2">
                <button type="button" onclick="document.getElementById('payment-confirm-form').submit()"
                        class="w-full py-3 px-4 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl transition cursor-pointer">
                    Simulasikan Pembayaran Berhasil (Lunas)
                </button>
                <button type="button" onclick="closeMidtransSnapModal()"
                        class="w-full py-2.5 px-4 text-xs font-semibold text-[#52525B] hover:text-[#0A0A0A] cursor-pointer">
                    Tutup / Ubah Metode Pembayaran
                </button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const timerEl = document.getElementById('payment-countdown');
        const snapTimerEl = document.getElementById('snap-modal-timer');
        if (!timerEl) return;

        const expiresAt = parseInt(timerEl.getAttribute('data-expires'), 10);

        function tickCountdown() {
            const diffMs = expiresAt - Date.now();
            if (diffMs <= 0) {
                timerEl.textContent = '00:00';
                if (snapTimerEl) snapTimerEl.textContent = '00:00';
                window.location.reload();
                return;
            }
            const totalSec = Math.floor(diffMs / 1000);
            const mins = String(Math.floor(totalSec / 60)).padStart(2, '0');
            const secs = String(totalSec % 60).padStart(2, '0');
            const formatted = `${mins}:${secs}`;
            timerEl.textContent = formatted;
            if (snapTimerEl) snapTimerEl.textContent = formatted;
        }

        tickCountdown();
        setInterval(tickCountdown, 1000);
    });

    function openMidtransSnapModal() {
        const selected = document.querySelector('input[name="payment_method"]:checked');
        const methodName = selected ? selected.value : 'QRIS Instan';
        const methodType = selected ? selected.getAttribute('data-method-type') : 'qris';

        document.getElementById('snap-selected-method').textContent = methodName;
        const qrisPanel = document.getElementById('snap-qris-panel');
        const vaPanel = document.getElementById('snap-va-panel');

        if (methodType === 'va') {
            qrisPanel.classList.add('hidden');
            vaPanel.classList.remove('hidden');
        } else {
            vaPanel.classList.add('hidden');
            qrisPanel.classList.remove('hidden');
        }

        document.getElementById('midtrans-snap-modal').classList.remove('hidden');
    }

    function closeMidtransSnapModal() {
        document.getElementById('midtrans-snap-modal').classList.add('hidden');
    }

    function copySnapVa() {
        const vaText = document.getElementById('snap-va-number').textContent.trim();
        navigator.clipboard?.writeText(vaText);
        alert('Nomor Virtual Account berhasil disalin: ' + vaText);
    }
</script>
@endpush
@endif
@endsection
