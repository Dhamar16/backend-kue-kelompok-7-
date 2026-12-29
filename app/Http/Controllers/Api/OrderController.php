<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    // Menampilkan semua pesanan
    public function index(Request $request)
    {
        $query = Order::with(['user', 'items.product'])->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return response()->json($query->get());
    }

    // Membuat pesanan baru
    public function store(Request $request)
    {
        // Cegah akun yang diblokir membuat pesanan
        if ($request->user()->is_blocked) {
            return response()->json([
                'message' => 'Akun Anda sedang diblokir dan tidak dapat membuat pesanan.',
            ], 403);
        }

        $validated = $request->validate([
            'pickup_date' => 'required|date|after:today',
            'fulfillment_method' => 'required|in:ambil_sendiri,diantar',
            'delivery_address' => 'required_if:fulfillment_method,diantar|nullable|string',
            'payment_method' => 'nullable|in:qris',
            'payment_scheme' => 'nullable|in:full,dp',
            'notes' => 'nullable|string',
            'is_urgent' => 'nullable|boolean',

            'payment_proof' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',

            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1|max:1000',
        ], [
            'pickup_date.after' => 'Tanggal pengambilan/pengiriman minimal H+1 (besok).',
            'payment_method.in' => 'Saat ini pembayaran hanya tersedia melalui QRIS.',
            'payment_proof.required' => 'Bukti pembayaran QRIS wajib diunggah.',
        ]);

        // Hitung total kuantitas pesanan baru
        $totalQuantity = collect($validated['items'])->sum('quantity');
        $pickupDate = Carbon::parse($validated['pickup_date'])->toDateString();

        // Skema pembayaran: default DP 50% untuk > 20 pcs, metode selalu QRIS
        $paymentScheme = $validated['payment_scheme'] ?? ($totalQuantity > 20 ? 'dp' : 'full');
        $paymentMethod = 'qris';

        // Bypass khusus jika diinput Admin untuk pesanan dadakan yang sudah disetujui
        $isAdminOverride = $request->user()->role === 'admin' && $request->boolean('is_urgent');

        if (!$isAdminOverride) {
            // 1. Cek batas waktu berdasarkan jumlah item
            if ($totalQuantity >= 100) {
                $minSuperBulkDate = Carbon::today()->addDays(7)->toDateString(); // H+7
                if ($pickupDate < $minSuperBulkDate) {
                    return response()->json([
                        'message' => 'Pesanan 100 pcs atau lebih memerlukan persiapan minimal H+7 (' . $minSuperBulkDate . '). Untuk jadwal lebih cepat, silakan hubungi Admin via WhatsApp.',
                    ], 422);
                }
            } elseif ($totalQuantity > 20) {
                $minBulkDate = Carbon::today()->addDays(5)->toDateString(); // H+5
                if ($pickupDate < $minBulkDate) {
                    return response()->json([
                        'message' => 'Pesanan di atas 20 pcs memerlukan persiapan minimal H+5 (' . $minBulkDate . '). Untuk pesanan dadakan, silakan hubungi Admin via WhatsApp.',
                    ], 422);
                }
            }

            // 2. Cek kapasitas total dapur di tanggal yang sama
            $dailyCapacity = 100;
            $existingQtyOnDate = Order::whereDate('pickup_date', $pickupDate)
                ->where('status', '!=', 'batal')
                ->withSum('items', 'quantity')
                ->get()
                ->sum('items_sum_quantity');

            if (($existingQtyOnDate + $totalQuantity) > $dailyCapacity) {
                $remainingSlot = max(0, $dailyCapacity - $existingQtyOnDate);

                return response()->json([
                    'message' => "Slot produksi tanggal {$pickupDate} sudah penuh (sisa kapasitas: {$remainingSlot} pcs). Silakan pilih tanggal lain atau hubungi Admin.",
                ], 422);
            }
        }

        // Variabel penampung data untuk pesan WhatsApp di luar transaksi
        $itemLinesForWa = [];
        $totalPrice = 0;
        $dpAmount = 0;
        $remainingAmount = 0;

        $order = DB::transaction(function () use (
            $request,
            $validated,
            $paymentScheme,
            $paymentMethod,
            &$itemLinesForWa,
            &$totalPrice,
            &$dpAmount,
            &$remainingAmount
        ) {
            $orderItemsData = [];

            // Cek ketersediaan semua produk terlebih dahulu sebelum menyimpan file
            foreach ($validated['items'] as $item) {
                $product = Product::findOrFail($item['product_id']);

                if ($product->status !== 'tersedia') {
                    abort(422, 'Produk ' . $product->name . ' sedang tidak tersedia.');
                }

                $subtotal = $product->price * $item['quantity'];
                $totalPrice += $subtotal;

                $orderItemsData[] = [
                    'product_id' => $product->id,
                    'quantity' => $item['quantity'],
                    'subtotal' => $subtotal,
                ];

                $itemLinesForWa[] = "- {$item['quantity']}x {$product->name}";
            }

            // File bukti bayar baru disimpan setelah semua produk dipastikan tersedia
            $proofPath = $request->file('payment_proof')->store('payments', 'public');

            $dpAmount = $paymentScheme === 'dp' ? (int) round($totalPrice * 0.5) : 0;
            $remainingAmount = $paymentScheme === 'dp' ? ($totalPrice - $dpAmount) : $totalPrice;

            $newOrder = Order::create([
                'invoice_code' => 'INV-' . date('Ymd') . '-' . strtoupper(Str::random(4)),
                'user_id' => $request->user()->id,
                'pickup_date' => $validated['pickup_date'],
                'fulfillment_method' => $validated['fulfillment_method'],
                'delivery_address' => $validated['delivery_address'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'total_price' => $totalPrice,
                'payment_method' => $paymentMethod,
                'payment_scheme' => $paymentScheme,
                'payment_status' => 'unpaid',
                'dp_amount' => $dpAmount,
                'remaining_amount' => $remainingAmount,
                'payment_proof' => $proofPath,
                'status' => 'menunggu',
            ]);

            $newOrder->items()->createMany($orderItemsData);

            return $newOrder;
        }); // <-- Transaksi database selesai & kunci dilepas di sini

        // Kirim notifikasi WhatsApp otomatis ke Admin SETELAH transaksi database selesai
        $fonnteToken = config('services.fonnte.token');
        $adminWa = config('services.fonnte.admin_whatsapp');

        if ($fonnteToken && $adminWa) {
            try {
                $metodeTeks = $order->fulfillment_method === 'diantar'
                    ? 'Diantar (' . ($order->delivery_address ?? '-') . ')'
                    : 'Ambil di Toko';

                $urgentBadge = $isAdminOverride
                    ? "⚡ *(PESANAN DADAKAN - OVERRIDE ADMIN)*\n"
                    : '';

                $skemaTeks = $paymentScheme === 'dp'
                    ? 'DP 50% (Rp ' . number_format($dpAmount, 0, ',', '.') . ' | Sisa: Rp ' . number_format($remainingAmount, 0, ',', '.') . ')'
                    : 'Lunas 100%';

                $pesanWa = "🔔 *PESANAN BARU - LINDS KIT'CHEN*\n"
                    . $urgentBadge . "\n"
                    . "No. Invoice: *{$order->invoice_code}*\n"
                    . "Pemesan: {$request->user()->name}\n"
                    . "Tgl Ambil/Kirim: {$order->pickup_date}\n"
                    . "Metode: {$metodeTeks}\n"
                    . "Pembayaran: QRIS - {$skemaTeks}\n\n"
                    . "*Rincian Kue:*\n" . implode("\n", $itemLinesForWa) . "\n\n"
                    . "*Total:* Rp " . number_format($totalPrice, 0, ',', '.') . "\n"
                    . "Catatan: " . ($order->notes ?? '-');

                $waResponse = Http::withHeaders([
                    'Authorization' => $fonnteToken,
                ])->post('https://api.fonnte.com/send', [
                    'target' => $adminWa,
                    'message' => $pesanWa,
                ]);

                Log::info('Fonnte WA order response', [
                    'invoice' => $order->invoice_code,
                    'status' => $waResponse->status(),
                    'body' => $waResponse->body(),
                ]);
            } catch (\Exception $e) {
                Log::error('Fonnte WA order failed', [
                    'invoice' => $order->invoice_code,
                    'error' => $e->getMessage(),
                ]);
            }
        } else {
            Log::warning('Fonnte WA skipped: FONNTE_TOKEN atau ADMIN_WHATSAPP kosong.', [
                'invoice' => $order->invoice_code,
            ]);
        }

        return response()->json([
            'message' => 'Pesanan berhasil dibuat',
            'data' => $order->load(['user', 'items.product']),
        ], 201);
    }

    // Menampilkan detail pesanan (Khusus Admin)
    public function show(Order $order)
    {
        return response()->json(
            $order->load(['user', 'items.product'])
        );
    }

    // Lacak pesanan publik berdasarkan nomor invoice (tanpa membocorkan data pribadi pelanggan)
    public function checkByInvoice($invoiceCode)
    {
        $order = Order::with(['items.product:id,name,price'])
            ->where('invoice_code', $invoiceCode)
            ->firstOrFail();

        return response()->json([
            'id' => $order->id,
            'invoice_code' => $order->invoice_code,
            'pickup_date' => $order->pickup_date,
            'fulfillment_method' => $order->fulfillment_method,
            'status' => $order->status,
            'payment_scheme' => $order->payment_scheme,
            'payment_status' => $order->payment_status,
            'total_price' => $order->total_price,
            'dp_amount' => $order->dp_amount,
            'remaining_amount' => $order->remaining_amount,
            'cancelled_by' => $order->cancelled_by,
            'cancel_reason' => $order->cancel_reason,
            'settlement_proof' => (bool) $order->settlement_proof,
            'items' => $order->items,
        ]);
    }

    // Menampilkan riwayat pesanan milik pelanggan yang sedang login
    public function myOrders(Request $request)
    {
        $orders = Order::with(['user', 'items.product', 'review'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return response()->json($orders);
    }

    // Pembatalan pesanan khusus oleh pelanggan pemilik pesanan (hanya jika status masih 'menunggu')
    public function cancelByCustomer(Request $request, Order $order)
    {
        if ($order->user_id !== $request->user()->id) {
            return response()->json([
                'message' => 'Anda tidak memiliki akses untuk membatalkan pesanan ini.',
            ], 403);
        }

        if ($order->status !== 'menunggu') {
            return response()->json([
                'message' => 'Pesanan tidak dapat dibatalkan karena sudah dalam tahap ' . $order->status . '.',
            ], 422);
        }

        $order->update([
            'status' => 'batal',
            'cancelled_by' => 'user',
            'cancel_reason' => $request->input('cancel_reason') ?: 'Dibatalkan oleh pelanggan.',
        ]);

        // Beri tahu Admin via WhatsApp jika pelanggan membatalkan pesanan
        $fonnteToken = config('services.fonnte.token');
        $adminWa = config('services.fonnte.admin_whatsapp');

        if ($fonnteToken && $adminWa) {
            try {
                $pesanWa = "❌ *PESANAN DIBATALKAN PELANGGAN*\n\n"
                    . "No. Invoice: *{$order->invoice_code}*\n"
                    . "Pemesan: {$request->user()->name}\n"
                    . "Total: Rp " . number_format($order->total_price, 0, ',', '.') . "\n"
                    . "Status diubah menjadi *BATAL*.";

                $waResponse = Http::withHeaders([
                    'Authorization' => $fonnteToken,
                ])->post('https://api.fonnte.com/send', [
                    'target' => $adminWa,
                    'message' => $pesanWa,
                ]);

                Log::info('Fonnte WA cancel response', [
                    'invoice' => $order->invoice_code,
                    'status' => $waResponse->status(),
                    'body' => $waResponse->body(),
                ]);
            } catch (\Exception $e) {
                Log::error('Fonnte WA cancel failed', [
                    'invoice' => $order->invoice_code,
                    'error' => $e->getMessage(),
                ]);
            }
        } else {
            Log::warning('Fonnte WA cancel skipped: FONNTE_TOKEN atau ADMIN_WHATSAPP kosong.', [
                'invoice' => $order->invoice_code,
            ]);
        }

        return response()->json([
            'message' => 'Pesanan berhasil dibatalkan.',
            'data' => $order,
        ]);
    }

    // Memperbarui status pesanan (Khusus Admin)
    public function updateStatus(Request $request, Order $order)
    {
        if ($order->status === 'batal') {
            $pelaku = $order->cancelled_by === 'admin' ? 'admin' : 'pelanggan';
            return response()->json([
                'message' => "Pesanan ini sudah dibatalkan oleh {$pelaku} dan tidak dapat diproses.",
            ], 422);
        }

        $validated = $request->validate([
            'status' => 'required|in:menunggu,diproses,selesai,batal',
            'cancel_reason' => 'required_if:status,batal|nullable|string|max:500',
        ], [
            'cancel_reason.required_if' => 'Alasan pembatalan wajib diisi oleh admin.',
        ]);

        if ($validated['status'] === 'batal') {
            if ($order->status !== 'menunggu') {
                return response()->json([
                    'message' => 'Admin hanya dapat membatalkan pesanan yang masih berstatus menunggu.',
                ], 422);
            }

            $order->update([
                'status' => 'batal',
                'cancelled_by' => 'admin',
                'cancel_reason' => $validated['cancel_reason'],
            ]);

            $fonnteToken = config('services.fonnte.token');
            $customerPhone = $order->user?->phone;

            if ($fonnteToken && $customerPhone) {
                try {
                    $pesanWa = "❌ *PESANAN DIBATALKAN - LINDS KIT'CHEN*\n\n"
                        . "Halo {$order->user->name},\n"
                        . "Pesanan dengan nomor invoice *{$order->invoice_code}* telah dibatalkan oleh admin.\n\n"
                        . "*Alasan:* {$validated['cancel_reason']}\n\n"
                        . "Jika ada pertanyaan, silakan hubungi kami kembali.";

                    $waResponse = Http::withHeaders([
                        'Authorization' => $fonnteToken,
                    ])->post('https://api.fonnte.com/send', [
                        'target' => $customerPhone,
                        'message' => $pesanWa,
                    ]);

                    Log::info('Fonnte WA admin cancel response', [
                        'invoice' => $order->invoice_code,
                        'status' => $waResponse->status(),
                        'body' => $waResponse->body(),
                    ]);
                } catch (\Exception $e) {
                    Log::error('Fonnte WA admin cancel failed', [
                        'invoice' => $order->invoice_code,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return response()->json([
                'message' => 'Pesanan berhasil dibatalkan oleh admin.',
                'data' => $order->load(['user', 'items.product']),
            ]);
        }

        $order->update([
            'status' => $validated['status'],
        ]);

        return response()->json([
            'message' => 'Status pesanan berhasil diperbarui',
            'data' => $order->load(['user', 'items.product']),
        ]);
    }

    // Memperbarui status pembayaran (Khusus Admin: tandai DP diterima atau Lunas)
    public function updatePaymentStatus(Request $request, Order $order)
    {
        $validated = $request->validate([
            'payment_status' => 'required|in:unpaid,dp_paid,paid',
        ]);

        $remainingAmount = match ($validated['payment_status']) {
            'paid' => 0,
            'dp_paid' => max(0, $order->total_price - $order->dp_amount),
            default => $order->payment_scheme === 'dp'
                ? max(0, $order->total_price - $order->dp_amount)
                : $order->total_price,
        };

        $order->update([
            'payment_status' => $validated['payment_status'],
            'remaining_amount' => $remainingAmount,
        ]);

        return response()->json([
            'message' => 'Status pembayaran berhasil diperbarui.',
            'data' => $order->load(['user', 'items.product']),
        ]);
    }

    // Pelanggan mengunggah bukti pelunasan QRIS saat pesanan masih berstatus dp_paid
    public function submitSettlement(Request $request, Order $order)
    {
        if ($order->user_id !== $request->user()->id) {
            return response()->json([
                'message' => 'Anda tidak memiliki akses ke pesanan ini.',
            ], 403);
        }

        if ($order->payment_status !== 'dp_paid') {
            return response()->json([
                'message' => 'Pesanan ini tidak dalam tahap menunggu pelunasan.',
            ], 422);
        }

        if (!in_array($order->status, ['diproses', 'selesai'])) {
            return response()->json([
                'message' => 'Pelunasan hanya dapat dilakukan saat pesanan diproses atau selesai.',
            ], 422);
        }

        $request->validate([
            'settlement_method' => 'nullable|in:qris',
            'settlement_proof' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
        ], [
            'settlement_method.in' => 'Saat ini pelunasan hanya tersedia melalui QRIS.',
            'settlement_proof.required' => 'Bukti pembayaran pelunasan QRIS wajib diunggah.',
        ]);

        $proofPath = $request->file('settlement_proof')->store('payments', 'public');

        $order->update([
            'settlement_method' => 'qris',
            'settlement_proof' => $proofPath,
        ]);

        return response()->json([
            'message' => 'Bukti pelunasan QRIS berhasil dikirim, menunggu konfirmasi admin.',
            'data' => $order->load(['user', 'items.product', 'review']),
        ]);
    }
}