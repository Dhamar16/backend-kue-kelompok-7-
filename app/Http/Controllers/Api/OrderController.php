<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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
        $validated = $request->validate([
            'pickup_date' => 'required|date|after:today',
            'fulfillment_method' => 'required|in:ambil_sendiri,diantar',
            'delivery_address' => 'required_if:fulfillment_method,diantar|nullable|string',
            'payment_method' => 'nullable|in:cod,qris',
            'notes' => 'nullable|string',

            'payment_proof' => 'required_if:payment_method,qris|nullable|image|mimes:jpg,jpeg,png,webp|max:2048',

            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1|max:1000',
        ], [
            'pickup_date.after' => 'Tanggal pengambilan/pengiriman minimal H+1 (besok).',
            'payment_proof.required_if' => 'Bukti pembayaran QRIS wajib diunggah.',
        ]);

        // Hitung total kuantitas item untuk validasi tenggat waktu berjenjang
        $totalQuantity = collect($validated['items'])->sum('quantity');

        if ($totalQuantity > 50) {
            $minSuperBulkDate = Carbon::today()->addDays(5)->toDateString(); // H+5
            if (Carbon::parse($validated['pickup_date'])->toDateString() < $minSuperBulkDate) {
                return response()->json([
                    'message' => 'Pesanan di atas 50 pcs memerlukan waktu persiapan dapur minimal H+5 (' . $minSuperBulkDate . ').',
                ], 422);
            }
        } elseif ($totalQuantity >= 20) {
            $minBulkDate = Carbon::today()->addDays(2)->toDateString(); // H+2
            if (Carbon::parse($validated['pickup_date'])->toDateString() < $minBulkDate) {
                return response()->json([
                    'message' => 'Pesanan 20–50 pcs memerlukan waktu persiapan dapur minimal H+2 (' . $minBulkDate . ').',
                ], 422);
            }
        }

        $order = DB::transaction(function () use ($request, $validated) {
            $proofPath = null;

            if ($request->hasFile('payment_proof')) {
                $proofPath = $request->file('payment_proof')
                    ->store('payments', 'public');
            }

            $totalPrice = 0;
            $orderItemsData = [];
            $itemLinesForWa = [];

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

            $newOrder = Order::create([
                'invoice_code' => 'INV-' . date('Ymd') . '-' . strtoupper(Str::random(4)),
                'user_id' => $request->user()->id,
                'pickup_date' => $validated['pickup_date'],
                'fulfillment_method' => $validated['fulfillment_method'],
                'delivery_address' => $validated['delivery_address'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'total_price' => $totalPrice,
                'payment_proof' => $proofPath,
                'status' => 'menunggu',
            ]);

            $newOrder->items()->createMany($orderItemsData);

            // Kirim notifikasi WhatsApp otomatis ke Admin jika FONNTE_TOKEN dikonfigurasi di .env
            if (env('FONNTE_TOKEN') && env('ADMIN_WHATSAPP')) {
                try {
                    $metodeTeks = $newOrder->fulfillment_method === 'diantar'
                        ? 'Diantar (' . ($newOrder->delivery_address ?? '-') . ')'
                        : 'Ambil di Toko';

                    $pesanWa = "🔔 *PESANAN BARU - LINDS KIT'CHEN*\n\n"
                        . "No. Invoice: *{$newOrder->invoice_code}*\n"
                        . "Pemesan: {$request->user()->name}\n"
                        . "Tgl Ambil/Kirim: {$newOrder->pickup_date}\n"
                        . "Metode: {$metodeTeks}\n\n"
                        . "*Rincian Kue:*\n" . implode("\n", $itemLinesForWa) . "\n\n"
                        . "*Total:* Rp " . number_format($totalPrice, 0, ',', '.') . "\n"
                        . "Catatan: " . ($newOrder->notes ?? '-');

                    Http::withHeaders([
                        'Authorization' => env('FONNTE_TOKEN'),
                    ])->post('https://api.fonnte.com/send', [
                        'target' => env('ADMIN_WHATSAPP'),
                        'message' => $pesanWa,
                    ]);
                } catch (\Exception $e) {
                    // Abaikan jika gateway WA sedang gangguan agar pesanan tetap berhasil
                }
            }

            return $newOrder;
        });

        return response()->json([
            'message' => 'Pesanan berhasil dibuat',
            'data' => $order->load(['user', 'items.product']),
        ], 201);
    }

    // Menampilkan detail pesanan
    public function show(Order $order)
    {
        return response()->json(
            $order->load(['user', 'items.product'])
        );
    }

    public function checkByInvoice($invoiceCode)
    {
        $order = Order::with(['user', 'items.product'])
            ->where('invoice_code', $invoiceCode)
            ->firstOrFail();

        return response()->json($order);
    }

    public function simulateQrisPay($invoiceCode)
    {
        $order = Order::where('invoice_code', $invoiceCode)->firstOrFail();

        if ($order->status === 'menunggu') {
            $order->update([
                'status' => 'diproses',
            ]);
        }

        return response()->json([
            'message' => 'Pembayaran QRIS berhasil diverifikasi',
            'data' => $order,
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
        ]);

        // Beri tahu Admin via WhatsApp jika pelanggan membatalkan pesanan
        if (env('FONNTE_TOKEN') && env('ADMIN_WHATSAPP')) {
            try {
                $pesanWa = "❌ *PESANAN DIBATALKAN PELANGGAN*\n\n"
                    . "No. Invoice: *{$order->invoice_code}*\n"
                    . "Pemesan: {$request->user()->name}\n"
                    . "Total: Rp " . number_format($order->total_price, 0, ',', '.') . "\n"
                    . "Status diubah menjadi *BATAL*.";

                Http::withHeaders([
                    'Authorization' => env('FONNTE_TOKEN'),
                ])->post('https://api.fonnte.com/send', [
                    'target' => env('ADMIN_WHATSAPP'),
                    'message' => $pesanWa,
                ]);
            } catch (\Exception $e) {
                // Abaikan jika gateway WA sedang gangguan
            }
        }

        return response()->json([
            'message' => 'Pesanan berhasil dibatalkan.',
            'data' => $order,
        ]);
    }

    // Memperbarui status pesanan (Khusus Admin: hanya menunggu / diproses / selesai)
    public function updateStatus(Request $request, Order $order)
    {
        if ($order->status === 'batal') {
            return response()->json([
                'message' => 'Pesanan ini sudah dibatalkan oleh pelanggan dan tidak dapat diproses.',
            ], 422);
        }

        $validated = $request->validate([
            'status' => 'required|in:menunggu,diproses,selesai',
        ]);

        $order->update([
            'status' => $validated['status'],
        ]);

        return response()->json([
            'message' => 'Status pesanan berhasil diperbarui',
            'data' => $order,
        ]);
    }
}