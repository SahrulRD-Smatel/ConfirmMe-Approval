<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Document;
use App\Models\Budget;
use App\Models\PurchaseOrder;
use App\Traits\PdfPageCounter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class InvoiceController extends Controller
{
    use PdfPageCounter;
    /**
     * Display a listing of invoices.
     */
    public function index(Request $request)
    {
        $invoices = Invoice::with(['document', 'creator'])
            ->when($request->filled('status'), function ($q) use ($request) {
                $q->where('status', $request->status);
            })
            ->when($request->filled('search'), function ($q) use ($request) {
                $q->where('invoice_number', 'like', '%' . $request->search . '%');
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $unpaidAmount = Invoice::whereNotIn('status', ['paid', 'cancelled'])->sum('total_amount') - Invoice::whereNotIn('status', ['paid', 'cancelled'])->sum('paid_amount');
        $paidAmount = Invoice::where('status', 'paid')->sum('total_amount');
        $overdueCount = Invoice::whereNotIn('status', ['paid', 'cancelled'])->where('due_date', '<', now())->count();

        // Get approved documents that need Invoice generation
        $pendingDocuments = Document::where('status', 'approved')
            ->where('approval_type', 'invoice')
            ->whereDoesntHave('invoice')
            ->with('user')
            ->latest()
            ->get();

        return view('finance.invoices.index', compact('invoices', 'unpaidAmount', 'paidAmount', 'overdueCount', 'pendingDocuments'));
    }

    /**
     * Show the form for creating a new invoice.
     */
    public function create(Request $request)
    {
        abort_unless(auth()->user()->can('create-invoice'), 403, 'Akses terbatas untuk membuat Invoice.');

        $document = null;
        if ($request->filled('document_id')) {
            $document = Document::findOrFail($request->document_id);
        }

        $documents = Document::where('approval_type', 'invoice')
            ->where('status', 'approved')
            ->whereDoesntHave('invoice')
            ->get();

        return view('finance.invoices.create', compact('document', 'documents'));
    }

    /**
     * Store a newly created invoice.
     */
    public function store(Request $request)
    {
        abort_unless(auth()->user()->can('create-invoice'), 403, 'Akses terbatas untuk membuat Invoice.');

        // Sanitize currency inputs (strip thousand separators)
        $this->sanitizeMoneyFields($request, ['subtotal', 'tax_amount']);

        $validated = $request->validate([
            'document_id' => 'required|exists:documents,id',
            'purchase_order_id' => 'nullable|exists:purchase_orders,id',
            'vendor_name' => 'required|string|max:255',
            'vendor_address' => 'nullable|string',
            'invoice_date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:invoice_date',
            'subtotal' => 'required|numeric|min:0',
            'tax_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        $result = DB::transaction(function () use ($validated) {
            $document = Document::whereKey($validated['document_id'])->lockForUpdate()->firstOrFail();

            if ($document->status !== 'approved') {
                return ['error' => 'Hanya dokumen berstatus Disetujui yang dapat dibuatkan Invoice.'];
            }

            if ($document->approval_type !== 'invoice' && empty($validated['purchase_order_id'])) {
                return ['error' => 'Hanya dokumen bertipe Invoice atau lanjutan Purchase Order yang dapat dibuatkan Invoice.'];
            }

            $alreadyActive = Invoice::where('document_id', $document->id)
                ->where('status', '!=', 'cancelled')
                ->exists();
            if ($alreadyActive) {
                return ['error' => 'Invoice aktif untuk dokumen ini sudah ada.'];
            }

            $taxAmount = $validated['tax_amount'] ?? 0;
            $invoice = Invoice::create([
                ...$validated,
                'tax_amount' => $taxAmount,
                'total_amount' => $validated['subtotal'] + $taxAmount,
                'status' => 'issued',
                'created_by' => auth()->id(),
            ]);

            return ['invoice' => $invoice];
        });

        if (!empty($result['error'])) {
            return back()->withInput()->with('error', $result['error']);
        }

        $invoice = $result['invoice'];

        return redirect()->route('finance.invoices.show', $invoice)
            ->with('success', 'Invoice berhasil dibuat!');
    }

    /**
     * Create invoice from issued PO
     */
    public function createFromPO(PurchaseOrder $po)
    {
        abort_unless(auth()->user()->can('create-invoice'), 403, 'Akses terbatas untuk membuat Invoice dari PO.');

        $result = DB::transaction(function () use ($po) {
            $lockedPo = PurchaseOrder::whereKey($po->id)->lockForUpdate()->firstOrFail();

            if ($lockedPo->status !== 'issued') {
                return ['error' => 'Hanya PO yang sudah diterbitkan yang bisa dibuat invoice!'];
            }

            if ($lockedPo->invoices()->exists()) {
                return ['error' => 'Invoice untuk PO ini sudah ada!'];
            }

            $invoice = Invoice::create([
                'document_id' => $lockedPo->document_id,
                'purchase_order_id' => $lockedPo->id,
                'vendor_name' => $lockedPo->vendor_name,
                'vendor_address' => $lockedPo->vendor_address,
                'invoice_date' => now(),
                'due_date' => now()->addDays(30),
                'subtotal' => $lockedPo->subtotal,
                'tax_amount' => $lockedPo->tax_amount,
                'total_amount' => $lockedPo->total_amount,
                'notes' => 'Invoice dari ' . $lockedPo->po_number,
                'status' => 'issued',
                'created_by' => auth()->id(),
            ]);

            $lockedPo->update(['status' => 'completed']);

            return ['invoice' => $invoice, 'po_number' => $lockedPo->po_number];
        });

        if (!empty($result['error'])) {
            return back()->with('error', $result['error']);
        }

        return redirect()->route('finance.invoices.show', $result['invoice'])
            ->with('success', 'Invoice berhasil dibuat dari PO ' . $result['po_number'] . '!');
    }

    /**
     * Display the specified invoice.
     */
    public function show(Invoice $invoice)
    {
        $invoice->load(['document', 'purchaseOrder', 'creator']);
        return view('finance.invoices.show', compact('invoice'));
    }

    /**
     * Show the form for editing the invoice.
     */
    public function edit(Invoice $invoice)
    {
        abort_unless(auth()->user()->can('create-invoice'), 403, 'Akses terbatas untuk mengubah Invoice.');

        return view('finance.invoices.edit', compact('invoice'));
    }

    /**
     * Update the specified invoice.
     */
    public function update(Request $request, Invoice $invoice)
    {
        abort_unless(auth()->user()->can('create-invoice'), 403, 'Akses terbatas untuk mengubah Invoice.');

        if ($invoice->status === 'paid') {
            return back()->with('error', 'Invoice yang sudah lunas tidak dapat diubah!');
        }

        // Sanitize currency inputs (strip thousand separators)
        $this->sanitizeMoneyFields($request, ['subtotal', 'tax_amount']);

        $validated = $request->validate([
            'vendor_name' => 'required|string|max:255',
            'vendor_address' => 'nullable|string',
            'invoice_date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:invoice_date',
            'subtotal' => 'required|numeric|min:0',
            'tax_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        $invoice->update([
            ...$validated,
            'total_amount' => $validated['subtotal'] + ($validated['tax_amount'] ?? 0),
        ]);

        return redirect()->route('finance.invoices.show', $invoice)
            ->with('success', 'Invoice berhasil diperbarui!');
    }

    /**
     * Remove the specified invoice.
     */
    public function destroy(Invoice $invoice)
    {
        abort_unless(auth()->user()->can('create-invoice'), 403, 'Akses terbatas untuk menghapus Invoice.');

        if ($invoice->status !== 'draft') {
            return back()->with('error', 'Invoice yang sudah diterbitkan tidak dapat dihapus!');
        }

        $invoice->delete();

        return redirect()->route('finance.invoices.index')
            ->with('success', 'Invoice berhasil dihapus!');
    }

    /**
     * Record payment for invoice (or mark as fully paid)
     * Fix #9: Wrapped in DB::transaction for data consistency
     * Fix #10: Budget update now incremental per payment
     */
    public function recordPayment(Request $request, Invoice $invoice)
    {
        abort_unless(auth()->user()->canAny(['create-invoice', 'manage-budget']), 403, 'Akses terbatas untuk mencatat pembayaran Invoice.');

        return DB::transaction(function () use ($request, $invoice) {
            // If no amount provided, mark as fully paid
            if (!$request->filled('amount')) {
                $paymentAmount = $invoice->total_amount - $invoice->paid_amount;

                $invoice->update([
                    'paid_amount' => $invoice->total_amount,
                    'status' => 'paid',
                    'paid_at' => now(),
                ]);

                // Update document status
                $linkedDoc = $invoice->document ?? $invoice->purchaseOrder?->document;
                if ($linkedDoc) {
                    $linkedDoc->update(['status' => 'paid']);
                }

                // Update budget: move from committed to used
                $this->updateBudgetOnPayment($invoice, $paymentAmount);

                return back()->with('success', 'Invoice berhasil ditandai lunas!');
            }

            // Partial payment with amount
            $validated = $request->validate([
                'amount' => 'required|numeric|min:0.01|max:' . $invoice->outstanding_amount,
            ]);

            $paymentAmount = (float) $validated['amount'];

            $invoice->recordPayment($paymentAmount);

            // Update budget incrementally per payment
            $this->updateBudgetOnPayment($invoice, $paymentAmount);

            // Update document status if fully paid
            $linkedDoc = $invoice->document ?? $invoice->purchaseOrder?->document;
            if ($invoice->isFullyPaid() && $linkedDoc) {
                $linkedDoc->update(['status' => 'paid']);
            }

            return back()->with('success', 'Pembayaran berhasil dicatat!');
        });
    }

    /**
     * Cancel/Void an invoice (Fix #8)
     *
     * Allows cancellation of issued/partial invoices.
     * Reverts budget committed/used amounts accordingly.
     */
    public function cancel(Request $request, Invoice $invoice)
    {
        abort_unless(auth()->user()->canAny(['create-invoice', 'manage-budget']), 403, 'Akses terbatas untuk membatalkan Invoice.');

        $request->validate([
            'cancellation_reason' => 'required|string|max:500',
        ], [
            'cancellation_reason.required' => 'Alasan pembatalan wajib diisi.',
        ]);

        // Prevent cancelling already paid or cancelled invoices
        if ($invoice->status === 'paid') {
            return back()->with('error', 'Invoice yang sudah lunas tidak dapat dibatalkan. Gunakan proses refund.');
        }

        if ($invoice->status === 'cancelled') {
            return back()->with('error', 'Invoice ini sudah dibatalkan sebelumnya.');
        }

        return DB::transaction(function () use ($request, $invoice) {
            $previousPaidAmount = $invoice->paid_amount;

            // Update invoice status
            $invoice->update([
                'status' => 'cancelled',
                'notes' => ($invoice->notes ? $invoice->notes . "\n\n" : '') .
                    '[DIBATALKAN ' . now()->format('d/m/Y H:i') . '] ' . $request->cancellation_reason,
            ]);

            // Revert budget changes if there was budget impact
            $linkedDoc = $invoice->document ?? $invoice->purchaseOrder?->document;
            if ($linkedDoc) {
                $budget = Budget::resolveForDocument($linkedDoc);

                if ($budget) {
                    // Revert used_amount (jika ada partial payment sebelumnya)
                    if ($previousPaidAmount > 0) {
                        $budget->decrement('used_amount', min($previousPaidAmount, $budget->used_amount));
                    }

                    // Only restore/revert committed_budget when this invoice actually drew from a committed budget (PO/budget_commit)
                    $hadBudgetCommitment = $invoice->purchase_order_id !== null
                        || $linkedDoc->isBudgetCommittedType();
                    if ($hadBudgetCommitment) {
                        $outstandingBeforeCancel = $invoice->total_amount - $previousPaidAmount;
                        if ($outstandingBeforeCancel > 0) {
                            $budget->decrement('committed_budget', min($outstandingBeforeCancel, $budget->committed_budget));
                        }
                    }
                }

                // Reset document status back to approved
                $linkedDoc->update(['status' => 'approved']);
            }

            return back()->with('success', 'Invoice berhasil dibatalkan.');
        });
    }

    /**
     * Update budget when payment is recorded
     * Fix #10: Now called incrementally per payment, not just on full payment
     */
    protected function updateBudgetOnPayment(Invoice $invoice, float $amount): void
    {
        $linkedDoc = $invoice->document ?? $invoice->purchaseOrder?->document;
        if (!$linkedDoc || $amount <= 0) {
            return;
        }

        $budget = Budget::resolveForDocument($linkedDoc);

        if ($budget) {
            // Increment used_budget (money spent)
            $budget->increment('used_amount', $amount);

            // Release committed_budget ONLY if this document previously committed budget (PO / budget_commit),
            // never eroding unrelated documents' committed_budget on direct non-PO invoices.
            $hasPriorCommitment = $invoice->purchase_order_id !== null
                || $linkedDoc->isBudgetCommittedType();

            if ($hasPriorCommitment) {
                $currentCommitted = (float) ($budget->committed_budget ?? 0);
                $decrementAmount = min($amount, $currentCommitted);
                if ($decrementAmount > 0) {
                    $budget->decrement('committed_budget', $decrementAmount);
                }
            }
        }
    }

    /**
     * Print invoice
     */
    public function print(Invoice $invoice)
    {
        $invoice->load(['document', 'purchaseOrder']);

        $verifyUrl = route('verify.show', $invoice->approval_hash ?? $invoice->document->approval_hash ?? 'invalid');
        $qrCode = base64_encode(QrCode::format('svg')->size(300)->margin(1)->generate($verifyUrl));

        // Force Indonesian locale for PDF
        app()->setLocale('id');

        return $this->renderPdfWithPageCounter('pdf.invoice', [
            'invoice' => $invoice,
            'qrCode' => $qrCode,
        ], $invoice->invoice_number . '.pdf');
    }
}
