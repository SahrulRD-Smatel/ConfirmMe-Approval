<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentAttachment;
use App\Models\DocumentTemplate;
use App\Models\ApprovalLog;
use App\Notifications\DocumentNotification;
use App\Services\ApprovalWorkflowService;
use App\Traits\PdfPageCounter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Barryvdh\DomPDF\Facade\Pdf;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\DB;

class DocumentController extends Controller
{
    use PdfPageCounter;
    protected $workflowService;

    public function __construct(ApprovalWorkflowService $workflowService)
    {
        $this->workflowService = $workflowService;
    }

    /**
     * Display a listing of the documents.
     */
    public function index(Request $request)
    {
        $user = auth()->user();

        // "Default Pengajuan" should only show MY documents
        $query = Document::with(['user', 'currentApprover'])
            ->where('user_id', $user->id)
            ->when($request->filled('status'), function ($q) use ($request) {
                $q->where('status', $request->status);
            })
            ->when($request->filled('approval_type'), function ($q) use ($request) {
                $q->where('approval_type', $request->approval_type);
            })
            ->when($request->filled('search'), function ($q) use ($request) {
                $q->where(function ($query) use ($request) {
                    $query->where('title', 'like', '%' . $request->search . '%')
                        ->orWhere('document_number', 'like', '%' . $request->search . '%');
                });
            })
            ->latest();

        $documents = $query->paginate(15)->withQueryString();

        return view('documents.index', compact('documents'));
    }

    /**
     * Show the form for creating a new document.
     */
    public function create()
    {
        $this->authorize('create', Document::class);

        // Determine which approval types this user can create based on department
        $typeAccess = \App\Models\WorkflowSetting::getTypeAccess();
        $user = auth()->user();
        $userDept = $user->department;
        $allowedTypes = [];

        foreach ($typeAccess as $type => $departments) {
            $isAllowed = in_array('*', $departments)
                || collect($departments)->contains(fn($d) => strcasecmp(trim((string) $d), trim((string) $userDept)) === 0);
            if (!$isAllowed) {
                if ($type === 'invoice' && ($user->can('create-invoice') || is_finance_department($userDept))) {
                    $isAllowed = true;
                } elseif (($type === 'po' || $type === 'po_internal') && ($user->can('create-po') || $user->can('manage-purchasing'))) {
                    $isAllowed = true;
                }
            }
            if ($isAllowed) {
                $allowedTypes[] = $type;
            }
        }

        // Apply global feature toggles
        if (!feature_active('module_loan')) {
            $allowedTypes = array_diff($allowedTypes, ['loan']);
        }
        if (!feature_active('module_finance')) {
            $allowedTypes = array_diff($allowedTypes, ['po', 'invoice']);
        }

        // Fetch active templates that belong to the allowed approval types
        $templates = DocumentTemplate::active()
            ->whereIn('approval_type', $allowedTypes)
            ->get();

        return view('documents.create', compact('templates', 'allowedTypes'));
    }

    /**
     * Get template data as JSON for auto-fill.
     */
    public function getTemplate(string $code)
    {
        $template = DocumentTemplate::where('code', $code)->where('is_active', true)->first();

        if (!$template) {
            return response()->json(['error' => 'Template not found'], 404);
        }

        return response()->json([
            'name' => $template->name,
            'approval_type' => $template->approval_type,
            'description' => $template->description,
            'fields' => $template->fields ?? [],
        ]);
    }

    /**
     * Store newly created documents in storage (Bulk Request).
     */
    public function store(Request $request)
    {
        $this->authorize('create', Document::class);

        // We wrap everything in a transaction for bulk requests
        return DB::transaction(function () use ($request) {
            // First, validate the array of documents
            $rules = [
                'documents' => 'required|array|min:1|max:10',
                'documents.*.title' => 'required|string|max:255',
                'documents.*.description' => 'required|string',
                'documents.*.approval_type' => 'required|in:only,po,invoice,loan',
                'documents.*.po_category' => 'nullable|in:internal,external',
                'documents.*.priority' => 'required|in:low,normal,high,urgent',
                'documents.*.template' => 'nullable|string',
                // Type-specific fields
                'documents.*.document_category' => 'nullable|string',
                'documents.*.effective_date' => 'nullable|date',
                'documents.*.expiry_date' => 'nullable|date',
                'documents.*.related_department' => 'nullable|string',
                'documents.*.vendor_name' => 'nullable|string|max:255',
                'documents.*.vendor_npwp' => 'nullable|string|max:50',
                'documents.*.item_description' => 'nullable|string',
                'documents.*.subtotal' => 'nullable|numeric|min:0',
                'documents.*.tax_amount' => 'nullable|numeric|min:0',
                'documents.*.budget_code' => 'nullable|string|max:50',
                'documents.*.expected_delivery' => 'nullable|date',
                'documents.*.invoice_number' => 'nullable|string|max:100',
                'documents.*.invoice_date' => 'nullable|date',
                'documents.*.related_po_number' => 'nullable|string|max:100',
                'documents.*.vendor_name_invoice' => 'nullable|string|max:255',
                'documents.*.invoice_amount' => 'nullable|numeric|min:0',
                'documents.*.payment_due_date' => 'nullable|date',
                'documents.*.bank_account' => 'nullable|string|max:255',
                'documents.*.tax_invoice' => 'nullable|string|max:100',
                'documents.*.loan_type' => 'nullable|string',
                'documents.*.loan_amount' => 'nullable|numeric|min:0',
                'documents.*.installment_count' => 'nullable|integer|min:1',
                'documents.*.repayment_start' => 'nullable|string',
                'documents.*.loan_reason' => 'nullable|string',
                'documents.*.metadata' => 'nullable|array',
                'documents.*.metadata_files' => 'nullable|array',
                'documents.*.metadata_files.*' => 'nullable|file|max:10240',
                
                // Attachments are indexed by document index
                'attachments' => 'nullable|array|max:10',
                'attachments.*' => 'nullable|array',
                'attachments.*.*' => 'nullable|file|max:10240|mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png',
            ];

            $validated = $request->validate($rules, [
                'documents.*.title.required' => 'Judul dokumen wajib diisi.',
                'documents.*.description.required' => 'Deskripsi dokumen wajib diisi.',
            ]);

            $typeAccess = \App\Models\WorkflowSetting::getTypeAccess();
            $user = auth()->user();
            $userDept = $user->department;
            
            // Validate department access for ALL requested documents
            foreach ($validated['documents'] as $docData) {
                $requestedType = $docData['approval_type'];
                $allowedDepts = $typeAccess[$requestedType] ?? ['*'];

                $isAllowed = in_array('*', $allowedDepts)
                    || collect($allowedDepts)->contains(fn($d) => strcasecmp(trim((string) $d), trim((string) $userDept)) === 0);
                if (!$isAllowed) {
                    if ($requestedType === 'invoice' && ($user->can('create-invoice') || is_finance_department($userDept))) {
                        $isAllowed = true;
                    } elseif (($requestedType === 'po' || $requestedType === 'po_internal') && ($user->can('create-po') || $user->can('manage-purchasing'))) {
                        $isAllowed = true;
                    }
                }

                if (!$isAllowed) {
                    abort(403, 'Departemen Anda tidak memiliki akses untuk membuat pengajuan tipe ini.');
                }
            }

            foreach ($validated['documents'] as $index => $docData) {
                // Sanitize currency inputs for this specific document
                $moneyFields = ['subtotal', 'tax_amount', 'invoice_amount', 'loan_amount'];
                foreach ($moneyFields as $field) {
                    if (isset($docData[$field])) {
                        $docData[$field] = str_replace('.', '', $docData[$field]);
                    }
                }

                // Build metadata based on approval type
                $metadata = $docData['metadata'] ?? []; // Start with dynamic metadata from builder
                switch ($docData['approval_type']) {
                    case 'only':
                        $onlyData = array_filter([
                            'document_category' => $docData['document_category'] ?? null,
                            'effective_date' => $docData['effective_date'] ?? null,
                            'expiry_date' => $docData['expiry_date'] ?? null,
                            'related_department' => $docData['related_department'] ?? null,
                        ], fn($val) => $val !== null);
                        $metadata = array_merge($metadata, $onlyData);
                        break;
                    case 'po':
                        $poData = array_filter([
                            'vendor_name' => $docData['vendor_name'] ?? null,
                            'vendor_npwp' => $docData['vendor_npwp'] ?? null,
                            'item_description' => $docData['item_description'] ?? null,
                            'subtotal' => $docData['subtotal'] ?? 0,
                            'tax_amount' => $docData['tax_amount'] ?? 0,
                            'budget_code' => $docData['budget_code'] ?? null,
                            'expected_delivery' => $docData['expected_delivery'] ?? null,
                        ], fn($val) => $val !== null);
                        
                        $metadata = array_merge($metadata, $poData);
                        break;
                    case 'invoice':
                        $invoiceData = array_filter([
                            'invoice_number' => $docData['invoice_number'] ?? null,
                            'invoice_date' => $docData['invoice_date'] ?? null,
                            'related_po_number' => $docData['related_po_number'] ?? null,
                            'vendor_name' => $docData['vendor_name_invoice'] ?? null,
                            'invoice_amount' => $docData['invoice_amount'] ?? 0,
                            'payment_due_date' => $docData['payment_due_date'] ?? null,
                            'bank_account' => $docData['bank_account'] ?? null,
                            'tax_invoice' => $docData['tax_invoice'] ?? null,
                        ], fn($val) => $val !== null);
                        $metadata = array_merge($metadata, $invoiceData);
                        break;
                    case 'loan':
                        $loanAmount = $docData['loan_amount'] ?? 0;
                        if (!$loanAmount && !empty($metadata)) {
                            foreach ($metadata as $mKey => $mVal) {
                                if (is_scalar($mVal) && !is_array($mVal)) {
                                    $mKeyLow = strtolower(trim((string)$mKey));
                                    if (preg_match('/loan_amount|jumlah_pengajuan_pinjaman|jumlah_pinjaman|nominal_pinjaman|besar_pinjaman|nilai_pinjaman|pengajuan_pinjaman|^pinjaman$/i', $mKeyLow)) {
                                        $parsed = (float) preg_replace('/[^\d]/', '', (string)$mVal);
                                        if ($parsed > 0) {
                                            $loanAmount = $parsed;
                                            break;
                                        }
                                    }
                                }
                            }
                        }

                        $installmentCount = $docData['installment_count'] ?? null;
                        if (!$installmentCount && !empty($metadata)) {
                            foreach ($metadata as $mKey => $mVal) {
                                if (is_scalar($mVal)) {
                                    $mKeyLow = strtolower(trim((string)$mKey));
                                    if (preg_match('/jangka_waktu|tenor|lama_pinjaman|durasi|cicilan|bulan|installment/i', $mKeyLow)) {
                                        if (preg_match('/\d+/', (string)$mVal, $matches)) {
                                            $parsed = (int) $matches[0];
                                            if ($parsed > 0) {
                                                $installmentCount = $parsed;
                                                break;
                                            }
                                        }
                                    }
                                }
                            }
                        }

                        $loanData = array_filter([
                            'loan_type' => $docData['loan_type'] ?? null,
                            'loan_amount' => $loanAmount ?: null,
                            'installment_count' => $installmentCount ?: 1,
                            'installment_months' => $installmentCount ?: 1,
                            'repayment_start' => $docData['repayment_start'] ?? null,
                            'loan_reason' => $docData['loan_reason'] ?? null,
                        ], fn($val) => $val !== null);
                        $metadata = array_merge($metadata, $loanData);
                        break;
                }

                // Auto-calculate estimated_budget
                $estimatedBudget = match ($docData['approval_type']) {
                    'po' => (($docData['subtotal'] ?? 0) + ($docData['tax_amount'] ?? 0)),
                    'invoice' => $docData['invoice_amount'] ?? 0,
                    'loan' => $loanAmount ?? ($docData['loan_amount'] ?? 0),
                    default => null,
                };

                // Fallback: Check dynamic metadata and calculate any empty auto-sum fields
                $templateModel = !empty($docData['template']) 
                    ? \App\Models\DocumentTemplate::where('code', $docData['template'])->first() 
                    : null;
                $dynFields = $templateModel ? ($templateModel->fields['dynamic_fields'] ?? []) : [];

                if (!empty($dynFields) && is_array($metadata)) {
                    foreach ($dynFields as $dIdx => $dField) {
                        $dName = $dField['name'] ?? '';
                        $dNameLow = strtolower(trim((string)$dName));
                        $dLabelLow = strtolower(trim((string)($dField['label'] ?? '')));
                        $isExcluded = (bool)preg_match('/uang_saku|insidental|per_hari|\bjam\b|\bhari\b|\bpeserta\b|\borang\b|\bcuti\b|\bqty\b|\bkuantitas\b/i', $dNameLow) ||
                                      (bool)preg_match('/uang\s*saku|insidental|per\s*hari|\bjam\b|\bhari\b|\bpeserta\b|\borang\b|\bcuti\b|\bqty\b|\bkuantitas\b/i', $dLabelLow);
                        
                        $isTotalField = false;
                        if (isset($dField['auto_sum'])) {
                            $isTotalField = (bool)$dField['auto_sum'];
                        } elseif (!empty($dField['is_total'])) {
                            $isTotalField = true;
                        } elseif (!$isExcluded) {
                            // Fallback hanya untuk template lama yang belum memiliki konfigurasi auto_sum
                            $isTotalField = (bool)preg_match('/^(?:total|grand_total|jumlah_total|total_biaya|total_estimasi|estimasi_total|total_keseluruhan)/i', $dNameLow) ||
                                            (bool)preg_match('/^(?:\d+[\.\)]\s*)?(?:total\b|grand\s*total|jumlah\s*total|jumlah\s*keseluruhan)/i', $dLabelLow);
                        }

                        if ($isTotalField) {
                            $currentVal = $metadata[$dName] ?? null;
                            $calcNumberSum = 0;
                            $calcTableSum = 0;
                            for ($k = 0; $k < $dIdx; $k++) {
                                $prevF = $dynFields[$k] ?? null;
                                if (!$prevF) continue;

                                if (($prevF['type'] ?? '') === 'number') {
                                    $prevNameLow = strtolower(trim((string)($prevF['name'] ?? '')));
                                    $prevLabelLow = strtolower(trim((string)($prevF['label'] ?? '')));
                                    if (preg_match('/umur|usia|\banak\b|persen|percent/i', $prevNameLow) || preg_match('/umur|usia|\banak\b|persen/i', $prevLabelLow)) continue;
                                    if (!empty($prevF['auto_sum']) || !empty($prevF['is_total']) ||
                                        preg_match('/^(?:total|grand_total|jumlah_total|total_biaya|total_estimasi|estimasi_total|total_keseluruhan)/i', $prevNameLow) ||
                                        preg_match('/^(?:\d+[\.\)]\s*)?(?:total\b|grand\s*total|jumlah\s*total|jumlah\s*keseluruhan)/i', $prevLabelLow)) continue;
                                    
                                    $rawP = str_replace(['.', ',', ' '], '', (string)($metadata[$prevF['name']] ?? '0'));
                                    if (is_numeric($rawP)) {
                                        $calcNumberSum += (float)$rawP;
                                    }
                                }

                                if (($prevF['type'] ?? '') === 'table') {
                                    $tRows = $metadata[$prevF['name']] ?? [];
                                    if (is_array($tRows)) {
                                        $calcTableSum += $this->calculateDynamicTableSum($tRows);
                                    }
                                }
                            }

                            $grandCalc = $calcNumberSum + $calcTableSum;
                            $currNum = (float)str_replace(['.', ',', ' '], '', (string)$currentVal);
                            if ($grandCalc > 0 && (empty($currentVal) || $currentVal === '-' || $currNum == 0 || ($grandCalc > $currNum && $calcTableSum > 0))) {
                                $metadata[$dName] = $grandCalc;
                                $currNum = $grandCalc;
                            }
                            if (empty($estimatedBudget) && $currNum > 0) {
                                $estimatedBudget = $currNum;
                            }
                        }
                    }
                }

                // Fallback: Check dynamic metadata for any explicit Total or table monetary sums
                if (empty($estimatedBudget) && !empty($metadata) && is_array($metadata)) {
                    foreach ($metadata as $mKey => $mVal) {
                        if (is_scalar($mVal) && is_numeric(str_replace(['.', ',', ' '], '', (string)$mVal))) {
                            $mKeyLow = strtolower(trim((string)$mKey));
                            $isExcludedKey = (bool)preg_match('/uang_saku|insidental|per_hari|\bjam\b|\bhari\b|\bpeserta\b|\borang\b|\bcuti\b|\bqty\b|\bkuantitas\b/i', $mKeyLow);
                            if (!$isExcludedKey && preg_match('/^(?:total|grand_total|jumlah_total|total_biaya|total_estimasi|estimasi_total|total_keseluruhan|jumlah_pengajuan_pinjaman|nominal_pinjaman|jumlah_pinjaman|loan_amount)/i', $mKeyLow)) {
                                $candidate = (float)str_replace(['.', ',', ' '], '', (string)$mVal);
                                if ($candidate > 0) {
                                    $estimatedBudget = $candidate;
                                    break;
                                }
                            }
                        }
                    }

                    if (empty($estimatedBudget)) {
                        foreach ($metadata as $mKey => $mVal) {
                            if (is_array($mVal) && !empty($mVal)) {
                                $tableSum = $this->calculateDynamicTableSum($mVal);
                                if ($tableSum > 0) {
                                    $estimatedBudget = ($estimatedBudget ?? 0) + $tableSum;
                                }
                            }
                        }
                    }
                }

                $document = Document::create([
                    'title' => $docData['title'],
                    'description' => $docData['description'],
                    'approval_type' => $docData['approval_type'],
                    'po_category' => $docData['po_category'] ?? 'external',
                    'priority' => $docData['priority'],
                    'estimated_budget' => $estimatedBudget ?: 0,
                    'template' => $docData['template'] ?? null,
                    'user_id' => auth()->id(),
                    'department' => auth()->user()->department,
                    'status' => 'draft',
                    'metadata' => $metadata,
                ]);

                // Handle file uploads for this specific document index
                if ($request->hasFile("attachments.{$index}")) {
                    $files = $request->file("attachments.{$index}");
                    if (!is_array($files)) {
                        $files = [$files];
                    }

                    foreach ($files as $fileIndex => $file) {
                        try {
                            if (!$file || !($file instanceof \Illuminate\Http\UploadedFile) || !$file->isValid()) continue;

                            $tempPath = $file->getRealPath() ?: $file->getPathname() ?: $file->path();
                            if (empty($tempPath) || !file_exists($tempPath)) continue;

                            $extension = $file->getClientOriginalExtension();
                            $filename = uniqid() . '_' . time() . '.' . $extension;
                            $storagePath = 'documents/' . $document->id . '/' . $filename;

                            $contents = file_get_contents($tempPath);
                            if ($contents === false) continue;

                            if (Storage::disk('public')->put($storagePath, $contents)) {
                                DocumentAttachment::create([
                                    'document_id' => $document->id,
                                    'filename' => $filename,
                                    'original_filename' => $file->getClientOriginalName(),
                                    'file_path' => $storagePath,
                                    'file_type' => $extension,
                                    'file_size' => $file->getSize() ?: filesize($tempPath),
                                    'uploaded_by' => auth()->id(),
                                ]);
                            }
                        } catch (\Exception $e) {
                            \Log::error("Failed to upload file for doc index {$index}: " . $e->getMessage());
                        }
                    }
                }
                
                // Handle dynamic file uploads
                if ($request->hasFile("documents.{$index}.metadata_files")) {
                    $dynamicFiles = $request->file("documents.{$index}.metadata_files");
                    foreach ($dynamicFiles as $fieldName => $file) {
                        try {
                            if (!$file || !($file instanceof \Illuminate\Http\UploadedFile) || !$file->isValid()) continue;
                            $tempPath = $file->getRealPath() ?: $file->getPathname() ?: $file->path();
                            if (empty($tempPath) || !file_exists($tempPath)) continue;

                            $extension = $file->getClientOriginalExtension();
                            $filename = uniqid() . '_df_' . time() . '.' . $extension;
                            $storagePath = 'documents/' . $document->id . '/' . $filename;
                            
                            $contents = file_get_contents($tempPath);
                            if ($contents !== false && Storage::disk('public')->put($storagePath, $contents)) {
                                $metadata[$fieldName] = $storagePath;
                            }
                        } catch (\Exception $e) {
                            \Log::error("Failed to upload dynamic file for doc index {$index}: " . $e->getMessage());
                        }
                    }
                    // Update metadata with the new file paths
                    $document->update(['metadata' => $metadata]);
                }
                
                // Automatically assign workflow based on template or legacy rules
                try {
                    $this->workflowService->initializeWorkflow($document);
                } catch (\Throwable $e) {
                    \Log::error("Workflow initialization warning for document #{$document->id}: " . $e->getMessage());
                }
            }

            return redirect()->route('documents.index')
                ->with('success', count($validated['documents']) . ' Dokumen pengajuan berhasil dibuat dan disimpan sebagai draft.');
        });
    }

    /**
     * Display the specified document.
     */
    public function show(Document $document)
    {
        $this->authorize('view', $document);

        // Auto-synchronize document status if related to employee loan
        if ($document->approval_type === 'loan') {
            $document->load('employeeLoan');
            if ($loan = $document->employeeLoan) {
                if ($loan->isPaidOff() && $document->status !== 'paid') {
                    $document->update(['status' => 'paid']);
                    $document->status = 'paid';
                } elseif ($loan->status === 'disbursed' && $document->status === 'waiting_disbursement') {
                    $document->update(['status' => 'disbursed']);
                    $document->status = 'disbursed';
                } elseif ($loan->status === 'repaying' && in_array($document->status, ['waiting_disbursement', 'disbursed'])) {
                    $document->update(['status' => 'repaying']);
                    $document->status = 'repaying';
                }
            }
        }

        $document->load(['user', 'attachments', 'approvals.approver']);
        
        // Add debugging to see why actions aren't showing
        // \Log::info('Document Status: ' . $document->status);
        // \Log::info('Current Approver ID: ' . $document->current_approver_id);
        // \Log::info('Auth ID: ' . auth()->id());
        
        $canApprove = $document->isInApproval() && (int) $document->current_approver_id === (int) auth()->id();
        $isCreator = $document->user_id === auth()->id();

        // Check if current user has permission to override approvals (e.g. Admin)
        $canOverride = auth()->user()->can('manage-users') || auth()->user()->can('view-all-documents');

        return view('documents.show', compact('document', 'canApprove', 'isCreator', 'canOverride'));
    }

    /**
     * Show the form for editing the specified document.
     */
    public function edit(Document $document)
    {
        $this->authorize('update', $document);

        $isApproverEdit = $document->canApproverEdit(auth()->user());

        // Finalized / locked documents can never be edited
        if ($document->isFinalized()) {
            return redirect()->route('documents.show', $document)
                ->with('error', __('Dokumen yang telah selesai atau disetujui bersifat final dan tidak dapat diubah.'));
        }

        // Only draft, revision, pending confirmation, or active review documents can be edited
        if (!$document->canEdit() && !$isApproverEdit) {
            return redirect()->route('documents.show', $document)
                ->with('error', __('Hanya dokumen berstatus Draft, Perlu Revisi, atau yang sedang menunggu review Anda dengan izin penyesuaian yang dapat diedit.'));
        }

        // Fetch active templates, ensuring the document's current template is always included
        $templates = DocumentTemplate::active()->get();
        if ($document->documentTemplate && !$templates->contains('id', $document->documentTemplate->id)) {
            $templates->push($document->documentTemplate);
        }

        return view('documents.edit', compact('document', 'templates', 'isApproverEdit'));
    }

    /**
     * Update the specified document in storage.
     */
    public function update(Request $request, Document $document)
    {
        $this->authorize('update', $document);

        $isApproverEdit = $document->canApproverEdit(auth()->user());

        // Finalized / locked documents can never be edited
        if ($document->isFinalized()) {
            return redirect()->route('documents.show', $document)
                ->with('error', __('Dokumen yang telah selesai atau disetujui bersifat final dan tidak dapat diubah.'));
        }

        if (!$document->canEdit() && !$isApproverEdit) {
            return redirect()->route('documents.show', $document)
                ->with('error', __('Dokumen tidak dapat diubah pada status saat ini.'));
        }

        $rules = [
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'approval_type' => 'required|in:only,po,invoice,loan',
            'po_category' => 'nullable|in:internal,external',
            'priority' => 'required|in:low,normal,high,urgent',
            'template' => 'nullable|string',
            // ... (keep rest of update rules as they were, flat structure for edit)
            'document_category' => 'nullable|string',
            'effective_date' => 'nullable|date',
            'expiry_date' => 'nullable|date',
            'related_department' => 'nullable|string',
            'vendor_name' => 'nullable|string|max:255',
            'vendor_npwp' => 'nullable|string|max:50',
            'item_description' => 'nullable|string',
            'subtotal' => 'nullable|numeric|min:0',
            'tax_amount' => 'nullable|numeric|min:0',
            'budget_code' => 'nullable|string|max:50',
            'expected_delivery' => 'nullable|date',
            'invoice_number' => 'nullable|string|max:100',
            'invoice_date' => 'nullable|date',
            'related_po_number' => 'nullable|string|max:100',
            'vendor_name_invoice' => 'nullable|string|max:255',
            'invoice_amount' => 'nullable|numeric|min:0',
            'payment_due_date' => 'nullable|date',
            'bank_account' => 'nullable|string|max:255',
            'tax_invoice' => 'nullable|string|max:100',
            'loan_type' => 'nullable|string',
            'loan_amount' => 'nullable|numeric|min:0',
            'installment_count' => 'nullable|integer|min:1',
            'repayment_start' => 'nullable|string',
            'loan_reason' => 'nullable|string',
            'metadata' => 'nullable|array',
            'metadata_files' => 'nullable|array',
            'metadata_files.*' => 'nullable|file|max:10240',
            'attachments' => 'nullable|array',
            'attachments.*' => 'nullable|file|max:10240|mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png',
        ];

        $validated = $request->validate($rules);
        $this->sanitizeMoneyFields($request, ['subtotal', 'tax_amount', 'invoice_amount', 'loan_amount']);

        $metadata = $validated['metadata'] ?? []; // Start with dynamic metadata
        
        // Preserve existing dynamic file paths in metadata if not overwritten
        if (is_array($document->metadata)) {
            foreach ($document->metadata as $key => $value) {
                if (!isset($metadata[$key]) && is_string($value) && str_starts_with($value, 'documents/')) {
                    $metadata[$key] = $value;
                }
            }
        }

        switch ($validated['approval_type']) {
            case 'only':
                $onlyData = array_filter([
                    'document_category' => $request->input('document_category'),
                    'effective_date' => $request->input('effective_date'),
                    'expiry_date' => $request->input('expiry_date'),
                    'related_department' => $request->input('related_department'),
                ], fn($val) => $val !== null);
                $metadata = array_merge($metadata, $onlyData);
                break;
            case 'po':
                $poData = array_filter([
                    'vendor_name' => $request->input('vendor_name'),
                    'vendor_npwp' => $request->input('vendor_npwp'),
                    'item_description' => $request->input('item_description'),
                    'subtotal' => $request->input('subtotal'),
                    'tax_amount' => $request->input('tax_amount'),
                    'budget_code' => $request->input('budget_code'),
                    'expected_delivery' => $request->input('expected_delivery'),
                ], fn($val) => $val !== null);
                
                $metadata = array_merge($metadata, $poData);
                break;
            case 'invoice':
                $invoiceData = array_filter([
                    'invoice_number' => $request->input('invoice_number'),
                    'invoice_date' => $request->input('invoice_date'),
                    'related_po_number' => $request->input('related_po_number'),
                    'vendor_name' => $request->input('vendor_name_invoice'),
                    'invoice_amount' => $request->input('invoice_amount'),
                    'payment_due_date' => $request->input('payment_due_date'),
                    'bank_account' => $request->input('bank_account'),
                    'tax_invoice' => $request->input('tax_invoice'),
                ], fn($val) => $val !== null);
                $metadata = array_merge($metadata, $invoiceData);
                break;
            case 'loan':
                $loanAmount = $request->input('loan_amount') ?: 0;
                if (!$loanAmount && !empty($metadata)) {
                    foreach ($metadata as $mKey => $mVal) {
                        if (is_scalar($mVal) && !is_array($mVal)) {
                            $mKeyLow = strtolower(trim((string)$mKey));
                            if (preg_match('/loan_amount|jumlah_pengajuan_pinjaman|jumlah_pinjaman|nominal_pinjaman|besar_pinjaman|nilai_pinjaman|pengajuan_pinjaman|^pinjaman$/i', $mKeyLow)) {
                                $parsed = (float) preg_replace('/[^\d]/', '', (string)$mVal);
                                if ($parsed > 0) {
                                    $loanAmount = $parsed;
                                    break;
                                }
                            }
                        }
                    }
                }

                $installmentCount = $request->input('installment_count');
                if (!$installmentCount && !empty($metadata)) {
                    foreach ($metadata as $mKey => $mVal) {
                        if (is_scalar($mVal)) {
                            $mKeyLow = strtolower(trim((string)$mKey));
                            if (preg_match('/jangka_waktu|tenor|lama_pinjaman|durasi|cicilan|bulan|installment/i', $mKeyLow)) {
                                if (preg_match('/\d+/', (string)$mVal, $matches)) {
                                    $parsed = (int) $matches[0];
                                    if ($parsed > 0) {
                                        $installmentCount = $parsed;
                                        break;
                                    }
                                }
                            }
                        }
                    }
                }

                $loanData = array_filter([
                    'loan_type' => $request->input('loan_type'),
                    'loan_amount' => $loanAmount ?: null,
                    'installment_count' => $installmentCount ?: 1,
                    'installment_months' => $installmentCount ?: 1,
                    'repayment_start' => $request->input('repayment_start'),
                    'loan_reason' => $request->input('loan_reason'),
                ], fn($val) => $val !== null);
                $metadata = array_merge($metadata, $loanData);
                break;
        }

        $estimatedBudget = match ($validated['approval_type']) {
            'po' => ($request->input('subtotal', 0) + $request->input('tax_amount', 0)),
            'invoice' => $request->input('invoice_amount', 0) ?: 0,
            'loan' => $loanAmount ?? ($request->input('loan_amount', 0) ?: 0),
            default => null,
        };

        // Fallback: Check dynamic metadata and calculate any empty auto-sum fields
        $templateModel = !empty($document->template) 
            ? \App\Models\DocumentTemplate::where('code', $document->template)->first() 
            : null;
        $dynFields = $templateModel ? ($templateModel->fields['dynamic_fields'] ?? []) : [];

        if (!empty($dynFields) && is_array($metadata)) {
            foreach ($dynFields as $dIdx => $dField) {
                $dName = $dField['name'] ?? '';
                $dNameLow = strtolower(trim((string)$dName));
                $dLabelLow = strtolower(trim((string)($dField['label'] ?? '')));
                $isExcluded = (bool)preg_match('/uang_saku|insidental|per_hari|\bjam\b|\bhari\b|\bpeserta\b|\borang\b|\bcuti\b|\bqty\b|\bkuantitas\b/i', $dNameLow) ||
                              (bool)preg_match('/uang\s*saku|insidental|per\s*hari|\bjam\b|\bhari\b|\bpeserta\b|\borang\b|\bcuti\b|\bqty\b|\bkuantitas\b/i', $dLabelLow);
                
                $isTotalField = false;
                if (isset($dField['auto_sum'])) {
                    $isTotalField = (bool)$dField['auto_sum'];
                } elseif (!empty($dField['is_total'])) {
                    $isTotalField = true;
                } elseif (!$isExcluded) {
                    // Fallback hanya untuk template lama yang belum memiliki konfigurasi auto_sum
                    $isTotalField = (bool)preg_match('/^(?:total|grand_total|jumlah_total|total_biaya|total_estimasi|estimasi_total|total_keseluruhan)/i', $dNameLow) ||
                                    (bool)preg_match('/^(?:\d+[\.\)]\s*)?(?:total\b|grand\s*total|jumlah\s*total|jumlah\s*keseluruhan)/i', $dLabelLow);
                }

                if ($isTotalField) {
                    $currentVal = $metadata[$dName] ?? null;
                    $calcNumberSum = 0;
                    $calcTableSum = 0;
                    for ($k = 0; $k < $dIdx; $k++) {
                        $prevF = $dynFields[$k] ?? null;
                        if (!$prevF) continue;

                        if (($prevF['type'] ?? '') === 'number') {
                            $prevNameLow = strtolower(trim((string)($prevF['name'] ?? '')));
                            $prevLabelLow = strtolower(trim((string)($prevF['label'] ?? '')));
                            if (preg_match('/umur|usia|\banak\b|persen|percent/i', $prevNameLow) || preg_match('/umur|usia|\banak\b|persen/i', $prevLabelLow)) continue;
                            if (!empty($prevF['auto_sum']) || !empty($prevF['is_total']) ||
                                preg_match('/^(?:total|grand_total|jumlah_total|total_biaya|total_estimasi|estimasi_total|total_keseluruhan)/i', $prevNameLow) ||
                                preg_match('/^(?:\d+[\.\)]\s*)?(?:total\b|grand\s*total|jumlah\s*total|jumlah\s*keseluruhan)/i', $prevLabelLow)) continue;
                            
                            $rawP = str_replace(['.', ',', ' '], '', (string)($metadata[$prevF['name']] ?? '0'));
                            if (is_numeric($rawP)) {
                                $calcNumberSum += (float)$rawP;
                            }
                        }

                        if (($prevF['type'] ?? '') === 'table') {
                            $tRows = $metadata[$prevF['name']] ?? [];
                            if (is_array($tRows)) {
                                $calcTableSum += $this->calculateDynamicTableSum($tRows);
                            }
                        }
                    }

                    $grandCalc = $calcNumberSum + $calcTableSum;
                    $currNum = (float)str_replace(['.', ',', ' '], '', (string)$currentVal);
                    if ($grandCalc > 0 && (empty($currentVal) || $currentVal === '-' || $currNum == 0 || ($grandCalc > $currNum && $calcTableSum > 0))) {
                        $metadata[$dName] = $grandCalc;
                        $currNum = $grandCalc;
                    }
                    if (empty($estimatedBudget) && $currNum > 0) {
                        $estimatedBudget = $currNum;
                    }
                }
            }
        }

        // Fallback: Check dynamic metadata for any explicit Total or table monetary sums
        if (empty($estimatedBudget) && !empty($metadata) && is_array($metadata)) {
            foreach ($metadata as $mKey => $mVal) {
                if (is_scalar($mVal) && is_numeric(str_replace(['.', ',', ' '], '', (string)$mVal))) {
                    $mKeyLow = strtolower(trim((string)$mKey));
                    $isExcludedKey = (bool)preg_match('/uang_saku|insidental|per_hari|\bjam\b|\bhari\b|\bpeserta\b|\borang\b|\bcuti\b|\bqty\b|\bkuantitas\b/i', $mKeyLow);
                    if (!$isExcludedKey && preg_match('/^(?:total|grand_total|jumlah_total|total_biaya|total_estimasi|estimasi_total|total_keseluruhan|jumlah_pengajuan_pinjaman|nominal_pinjaman|jumlah_pinjaman|loan_amount)/i', $mKeyLow)) {
                        $candidate = (float)str_replace(['.', ',', ' '], '', (string)$mVal);
                        if ($candidate > 0) {
                            $estimatedBudget = $candidate;
                            break;
                        }
                    }
                }
            }

            if (empty($estimatedBudget)) {
                foreach ($metadata as $mKey => $mVal) {
                    if (is_array($mVal) && !empty($mVal)) {
                        $tableSum = $this->calculateDynamicTableSum($mVal);
                        if ($tableSum > 0) {
                            $estimatedBudget = ($estimatedBudget ?? 0) + $tableSum;
                        }
                    }
                }
            }
        }

        $document->update([
            'title' => $validated['title'],
            'description' => $validated['description'],
            'approval_type' => $validated['approval_type'],
            'po_category' => $validated['po_category'] ?? 'external',
            'priority' => $validated['priority'],
            'estimated_budget' => $estimatedBudget ?: 0,
            'template' => !empty($validated['template']) ? $validated['template'] : $document->template,
            'metadata' => $metadata,
        ]);

        if ($document->approval_type === 'loan' && $document->employeeLoan) {
            $document->employeeLoan->syncFromDocument();
        }

        if ($request->hasFile('attachments')) {
            $files = $request->file('attachments');
            if (!is_array($files)) {
                $files = [$files];
            }

            foreach ($files as $file) {
                try {
                    if (!$file || !($file instanceof \Illuminate\Http\UploadedFile) || !$file->isValid()) continue;
                    $tempPath = $file->getRealPath() ?: $file->getPathname() ?: $file->path();
                    if (empty($tempPath) || !file_exists($tempPath)) continue;

                    $extension = $file->getClientOriginalExtension();
                    $filename = uniqid() . '_' . time() . '.' . $extension;
                    $storagePath = 'documents/' . $document->id . '/' . $filename;
                    
                    $contents = file_get_contents($tempPath);
                    if ($contents === false) continue;

                    if (Storage::disk('public')->put($storagePath, $contents)) {
                        DocumentAttachment::create([
                            'document_id' => $document->id,
                            'filename' => $filename,
                            'original_filename' => $file->getClientOriginalName(),
                            'file_path' => $storagePath,
                            'file_type' => $extension,
                            'file_size' => $file->getSize() ?: filesize($tempPath),
                            'uploaded_by' => auth()->id(),
                        ]);
                    }
                } catch (\Exception $e) {
                    \Log::error('Failed to upload file during update: ' . $e->getMessage());
                }
            }
        }

        // Handle dynamic file uploads on edit
        if ($request->hasFile('metadata_files')) {
            $dynamicFiles = $request->file('metadata_files');
            foreach ($dynamicFiles as $fieldName => $file) {
                try {
                    if (!$file || !($file instanceof \Illuminate\Http\UploadedFile) || !$file->isValid()) continue;
                    $tempPath = $file->getRealPath() ?: $file->getPathname() ?: $file->path();
                    if (empty($tempPath) || !file_exists($tempPath)) continue;

                    $extension = $file->getClientOriginalExtension();
                    $filename = uniqid() . '_df_' . time() . '.' . $extension;
                    $storagePath = 'documents/' . $document->id . '/' . $filename;
                    
                    $contents = file_get_contents($tempPath);
                    if ($contents !== false && Storage::disk('public')->put($storagePath, $contents)) {
                        $metadata[$fieldName] = $storagePath;
                    }
                } catch (\Exception $e) {
                    \Log::error("Failed to upload dynamic file during update: " . $e->getMessage());
                }
            }
            $document->update(['metadata' => $metadata]);
        }

        if ($isApproverEdit) {
            \App\Models\DocumentComment::create([
                'document_id' => $document->id,
                'user_id' => auth()->id(),
                'comment' => __('Rincian dokumen disesuaikan oleh :name (:role) pada tahap review.', [
                    'name' => auth()->user()->name,
                    'role' => auth()->user()->position ?? auth()->user()->getRoleNames()->first() ?? 'Approver',
                ]),
                'is_internal' => true,
            ]);

            return redirect()->route('approvals.show', $document)
                ->with('success', 'Rincian dokumen berhasil diperbarui. Anda sekarang dapat melanjutkan persetujuan.');
        }

        return redirect()->route('documents.show', $document)
            ->with('success', 'Dokumen berhasil diperbarui.');
    }

    /**
     * Submit a draft document for approval.
     */
    public function submit(Request $request, Document $document)
    {
        $this->authorize('submit', $document);

        if (!$document->canSubmit()) {
            return back()->with('error', __('Hanya dokumen berstatus Draft atau Perlu Revisi yang dapat disubmit.'));
        }

        // Handle Resubmit after revision
        if ($document->status === 'revision') {
            $this->workflowService->resubmitAfterRevision($document);
            
            return redirect()->route('documents.show', $document)
                ->with('success', 'Dokumen revisi berhasil disubmit ulang dan akan mengulang proses approval.');
        }

        // Standard Submit (from Draft)
        // Validate that workflow is assigned
        if (!$document->current_approver_id) {
            // Try to assign it now
            $this->workflowService->initializeWorkflow($document);
            $document->refresh();

            if (!$document->current_approver_id) {
                return back()->with('error', 'Gagal submit: Tidak ada alur approval yang tersedia untuk tipe dokumen ini. Silakan hubungi Administrator.');
            }
        }

        $document->update([
            'status' => 'pending',
            'submitted_at' => now()
        ]);

        return redirect()->route('documents.show', $document)
            ->with('success', 'Dokumen berhasil disubmit untuk approval.');
    }

    /**
     * Handle requester confirmation (Accept) for nominal changes.
     */
    public function confirmAmount(Request $request, Document $document)
    {
        if ($document->user_id !== auth()->id()) {
            abort(403, 'Hanya pembuat pengajuan yang dapat melakukan konfirmasi ini.');
        }

        if ($document->status !== 'pending_requester_confirmation') {
            return back()->with('error', 'Dokumen tidak dalam status konfirmasi nominal.');
        }

        try {
            $this->workflowService->processRequesterConfirmation($document, 'accept');
            
            return redirect()->route('documents.show', $document)
                ->with('success', 'Nominal baru telah disetujui, pengajuan dilanjutkan ke tahap berikutnya.');
        } catch (\Exception $e) {
            \Log::error('Error in confirmAmount: ' . $e->getMessage());
            return back()->with('error', 'Terjadi kesalahan saat memproses konfirmasi.');
        }
    }

    /**
     * Handle requester confirmation (Reject) for nominal changes.
     */
    public function rejectAmount(Request $request, Document $document)
    {
        if ($document->user_id !== auth()->id()) {
            abort(403, 'Hanya pembuat pengajuan yang dapat melakukan konfirmasi ini.');
        }

        if ($document->status !== 'pending_requester_confirmation') {
            return back()->with('error', 'Dokumen tidak dalam status konfirmasi nominal.');
        }

        try {
            $this->workflowService->processRequesterConfirmation($document, 'reject');
            
            return redirect()->route('documents.show', $document)
                ->with('success', 'Pengajuan dibatalkan karena Anda menolak nominal baru.');
        } catch (\Exception $e) {
            \Log::error('Error in rejectAmount: ' . $e->getMessage());
            return back()->with('error', 'Terjadi kesalahan saat memproses konfirmasi.');
        }
    }

    /**
     * Remove the specified document from storage.
     */
    public function destroy(Document $document)
    {
        $this->authorize('delete', $document);

        if (!$document->canDelete()) {
            return back()->with('error', __('Hanya dokumen berstatus Draft atau Ditolak yang dapat dihapus.'));
        }

        // Delete attachments from storage
        foreach ($document->attachments as $attachment) {
            Storage::disk('public')->delete($attachment->file_path);
        }

        $document->delete();

        return redirect()->route('documents.index')
            ->with('success', 'Dokumen berhasil dihapus.');
    }

    /**
     * Download or view a specific attachment.
     */
    public function downloadAttachment(\App\Models\DocumentAttachment $attachment)
    {
        $this->authorize('view', $attachment->document);

        if (!\Illuminate\Support\Facades\Storage::disk('public')->exists($attachment->file_path)) {
            abort(404, 'File tidak ditemukan.');
        }

        // Return as inline response so browser can view it (PDF, Images) instead of forcing download
        return response()->file(
            \Illuminate\Support\Facades\Storage::disk('public')->path($attachment->file_path),
            [
                'Content-Disposition' => 'inline; filename="' . ($attachment->original_filename ?? $attachment->filename) . '"'
            ]
        );
    }

    /**
     * Remove a specific attachment.
     */
    public function deleteAttachment(Document $document, \App\Models\DocumentAttachment $attachment)
    {
        $this->authorize('update', $document);

        if (!in_array($document->status, ['draft', 'revision'])) {
            return response()->json(['message' => 'Tidak dapat menghapus lampiran pada status dokumen saat ini.'], 403);
        }

        Storage::disk('public')->delete($attachment->file_path);
        $attachment->delete();

        return response()->json(['message' => 'Lampiran berhasil dihapus.']);
    }

    /**
     * Generate and stream PDF for the document.
     */
    public function print(Document $document)
    {
        $this->authorize('view', $document);

        $document->load(['user', 'approvals.approver', 'documentTemplate']);
        
        // Ensure QR Hash exists
        if (!$document->approval_hash) {
            $document->generateHash();
        }

        // Generate QR Code URL with quiet zone margin and high resolution for maximal scannability
        $verificationUrl = route('verify.show', $document->approval_hash);
        $qrCode = base64_encode(QrCode::format('svg')->size(300)->margin(1)->generate($verificationUrl));

        // Determine the view name based on template code
        $rawCode = is_string($document->template) 
            ? $document->template 
            : ($document->template->code ?? $document->documentTemplate->code ?? 'document');
        $templateCode = strtolower(str_replace('-', '_', (string)$rawCode));
        // Use universal pdf.document engine (invoice & purchase-order keep their dedicated views)
        $viewName = 'pdf.document';
        if (in_array($templateCode, ['invoice', 'purchase_order']) && view()->exists('pdf.' . $templateCode)) {
            $viewName = 'pdf.' . $templateCode;
        }

        // Determine orientation and layout dynamically (Zero Hardcoding)
        $template = $document->documentTemplate ?? null;
        if (!$template && is_object($document->template) && $document->template instanceof \App\Models\DocumentTemplate) {
            $template = $document->template;
        } elseif (!$template && !empty($rawCode)) {
            $template = \App\Models\DocumentTemplate::where('code', $rawCode)->first();
        }

        $layoutSetting = $template ? ($template->fields['pdf_layout'] ?? 'auto') : 'auto';
        $orientation = 'portrait';
        if ($layoutSetting === 'tabel_pengadaan') {
            $orientation = 'landscape';
        } elseif ($layoutSetting === 'formulir_kerja') {
            $orientation = 'portrait';
        } else {
            // Auto-detect: if template has wide purchasing table or PO
            if (str_contains($templateCode, 'pembelian') || str_contains($templateCode, 'pengadaan') || !empty($document->metadata['kategori_pembelian']) || $document->purchaseOrder) {
                $orientation = 'landscape';
            }
        }

        // Force Indonesian locale for PDF
        app()->setLocale('id');

        // Render with dynamic page counter in header
        $filename = 'DOC-' . $document->document_number . '.pdf';

        return $this->renderPdfWithPageCounter($viewName, compact('document', 'qrCode', 'orientation', 'template'), $filename, $orientation);
    }

    /**
     * Download PDF for the document as attachment.
     */
    public function download(Document $document)
    {
        $response = $this->print($document);
        $filename = 'DOC-' . $document->document_number . '.pdf';
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');

        return $response;
    }
    
    /**
     * Add a comment to the document
     */
    public function comment(Request $request, Document $document)
    {
        $this->authorize('view', $document);
        
        $validated = $request->validate([
            'comment' => 'required|string|max:1000'
        ]);
        
        $document->comments()->create([
            'user_id' => auth()->id(),
            'comment' => $validated['comment']
        ]);
        
        return redirect()->to(route('documents.show', $document) . '#comments')->with('success', 'Komentar berhasil ditambahkan.');
    }

    /**
     * Sanitize money fields by removing non-numeric characters (except minus sign).
     */
    protected function sanitizeMoneyFields(Request $request, array $fields): void
    {
        foreach ($fields as $field) {
            if ($request->has($field)) {
                $value = $request->input($field);
                if (is_string($value)) {
                    // Remove dots, commas if used as thousands separator
                    $cleanValue = preg_replace('/[^\d-]/', '', $value);
                    $request->merge([$field => $cleanValue]);
                }
            }
        }
    }

    /**
     * Record budget realization / disbursement for approved non-PO budget-committed documents.
     */
    public function disburseBudgetDocument(Document $document)
    {
        abort_unless(
            auth()->user()->canAny(['manage-budget', 'create-invoice']),
            403,
            'Akses terbatas untuk mencatat realisasi anggaran dokumen.'
        );

        $result = DB::transaction(function () use ($document) {
            $lockedDoc = Document::whereKey($document->id)->lockForUpdate()->firstOrFail();

            if ($lockedDoc->approval_type !== 'only' || !$lockedDoc->isBudgetCommittedType()) {
                return ['error' => 'Hanya pengajuan umum bertaut anggaran (budget_commit) yang dapat direalisasikan lewat aksi ini.'];
            }

            if ($lockedDoc->status !== 'approved') {
                return ['error' => 'Hanya dokumen berstatus Disetujui yang dapat dicatat pencairan/realisasinya.'];
            }

            $amount = round((float) ($lockedDoc->approved_budget > 0 ? $lockedDoc->approved_budget : ($lockedDoc->estimated_budget ?? 0)), 2);

            if ($amount > 0 && \Illuminate\Support\Facades\Schema::hasTable('budgets')) {
                $budget = \App\Models\Budget::resolveForDocument($lockedDoc);
                if ($budget) {
                    $lockedBudget = \App\Models\Budget::whereKey($budget->id)->lockForUpdate()->first();
                    if ($lockedBudget) {
                        // Release commitment tracked for this specific document idempotently, then increment actual used
                        $lockedBudget->syncCommitmentForDocument($lockedDoc, 0.0, requireSufficientFunds: false);
                        $lockedBudget->increment('used_amount', $amount);
                    }
                }
            }

            $lockedDoc->update([
                'status' => 'paid',
                'completed_at' => now(),
            ]);

            ApprovalLog::log(
                $lockedDoc,
                'budget_used',
                'Realisasi anggaran / pencairan dana dicatat sebesar Rp ' . number_format($amount, 0, ',', '.')
            );

            return ['amount' => $amount, 'number' => $lockedDoc->document_number];
        });

        if (!empty($result['error'])) {
            return back()->with('error', $result['error']);
        }

        return back()->with('success', __('Pencairan & realisasi anggaran dokumen :doc (Rp :amount) berhasil dicatat.', [
            'doc' => $result['number'],
            'amount' => number_format($result['amount'], 0, ',', '.'),
        ]));
    }

    /**
     * Calculate single row total from a dynamic table row, multiplying Qty x Unit Price if both exist.
     */
    protected function calculateDynamicTableRowTotal(array $tRow): float
    {
        // 1. Check if there is an explicit subtotal/total column
        foreach ($tRow as $colName => $colVal) {
            if (preg_match('/(?:subtotal|total_harga|total_biaya|jumlah_harga)/i', (string)$colName)) {
                $subVal = (float)str_replace(['.', ',', ' '], '', (string)$colVal);
                if ($subVal > 0) return $subVal;
            }
        }

        // 2. Look for price and quantity columns
        $price = 0;
        $hasPrice = false;
        $qty = null;

        foreach ($tRow as $colName => $colVal) {
            $cLow = strtolower(trim((string)$colName));
            if (preg_match('/(?:harga|biaya|nominal|tarif|price|\brp\b|perk)/i', $cLow) && !preg_match('/(?:total|subtotal)/i', $cLow)) {
                $p = (float)str_replace(['.', ',', ' '], '', (string)$colVal);
                if ($p > 0) {
                    $price = $p;
                    $hasPrice = true;
                }
            } elseif (preg_match('/(?:qty|kuantitas|permintaan|volume|banyak)/i', $cLow) || (preg_match('/\bjumlah\b/i', $cLow) && !preg_match('/(?:harga|biaya|nominal|tarif|\brp\b|total)/i', $cLow))) {
                $q = (float)str_replace(['.', ',', ' '], '', (string)$colVal);
                if ($q > 0) {
                    $qty = $q;
                }
            }
        }

        if ($hasPrice) {
            $multiplier = ($qty !== null && $qty > 0) ? $qty : 1;
            return $price * $multiplier;
        }

        // 3. Fallback: check any column with total/biaya/nominal/harga
        foreach ($tRow as $colName => $colVal) {
            if (preg_match('/(?:harga|biaya|nominal|tarif|price|subtotal|total|\brp\b)/i', (string)$colName)) {
                $cNum = (float)str_replace(['.', ',', ' '], '', (string)$colVal);
                if ($cNum > 0) return $cNum;
            }
        }

        return 0;
    }

    /**
     * Calculate sum of all rows in dynamic table.
     */
    protected function calculateDynamicTableSum(array $rows): float
    {
        $sum = 0;
        foreach ($rows as $row) {
            if (is_array($row)) {
                $sum += $this->calculateDynamicTableRowTotal($row);
            }
        }
        return $sum;
    }
}
