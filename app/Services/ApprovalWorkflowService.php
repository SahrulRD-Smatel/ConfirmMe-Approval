<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentApproval;
use App\Models\EmployeeLoan;
use App\Models\LoanFundSetting;
use App\Models\User;
use App\Models\WorkflowChain;
use App\Models\WorkflowSetting;
use App\Notifications\DocumentNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ApprovalWorkflowService
{
    /**
     * Get role hierarchy levels from DB, fallback to hardcoded defaults.
     * Higher number = higher authority.
     */
    protected function getRoleHierarchy(): array
    {
        return WorkflowSetting::getRoleHierarchy();
    }

    /**
     * Get functional roles from DB — roles that should NOT be skipped by auto-skip.
     */
    protected function getFunctionalRoles(): array
    {
        return WorkflowSetting::getFunctionalRoles();
    }
    /**
     * Status mapping for each step (from config)
     */
    protected array $statusMapping;

    /**
     * Email notification service
     */
    protected EmailNotificationService $emailNotificationService;

    public function __construct(?EmailNotificationService $emailNotificationService = null)
    {
        $this->emailNotificationService = $emailNotificationService ?? new EmailNotificationService();
        $this->statusMapping = config('workflow.status_mapping', [
            'supervisor' => 'supervisor_review',
            'manager' => 'manager_review',
            'hrd' => 'hrd_review',
            'direktur' => 'director_review',
            'finance' => 'finance_review',
            'presiden_direktur' => 'presiden_review',
        ]);
    }

    /**
     * Initialize workflow for a document
     */
    public function initializeWorkflow(Document $document): void
    {
        $workflow = $this->getWorkflowForDocument($document);
        $requesterLevel = $this->getRequesterLevel($document->user);

        // Retrieve template's custom signer configurations if configured
        $template = null;
        if ($document->template) {
            $template = \App\Models\DocumentTemplate::withTrashed()->where('code', $document->template)->first();
        }
        $signerConfigs = $template?->fields['workflow_signers'] ?? [];

        $order = 1;
        $assignedApproverIds = []; // Track already-assigned approvers to prevent duplicates
        $hierarchy = $this->getRoleHierarchy();
        $functionalRoles = $this->getFunctionalRoles();

        foreach ($workflow as $index => $role) {


            $cleanRole = str_starts_with($role, 'role:') ? substr($role, 5) : $role;

            // Skip approval steps for higher-level requesters ONLY
            // Rules:
            // 1. Specific user assignments (user:*) and dynamic hierarchy (hierarchy:*) are NEVER skipped
            // 2. Functional roles (finance, hrd, purchasing, manager_hrga), all direktur/presiden roles are NEVER skipped
            // 3. For staff-level requesters ($requesterLevel <= 1), NO steps are ever skipped!
            // 4. For requesters above staff ($requesterLevel > 1), only generic hierarchy steps at or below requester's level are skipped
            if (str_starts_with($role, 'user:') || str_starts_with($role, 'hierarchy:')) {
                // Deliberate user/hierarchy assignment: never skip
            } elseif ($requesterLevel > 1) {
                $lowerFunctional = array_map('strtolower', $functionalRoles);
                $isFunctional = in_array(strtolower($cleanRole), $lowerFunctional, true)
                    || in_array(strtolower($role), $lowerFunctional, true);
                $isExecutiveRole = stripos($cleanRole, 'direktur') !== false
                    || stripos($cleanRole, 'director') !== false
                    || stripos($cleanRole, 'presiden') !== false
                    || stripos($cleanRole, 'president') !== false;
                if (!$isFunctional && !$isExecutiveRole) {
                    $stepLevel = $this->getRoleLevel($cleanRole);
                    if ($stepLevel > 1 && $stepLevel <= $requesterLevel) {
                        continue;
                    }
                }
            }

            // Find an approver with this role (excludes requester + already-assigned approvers)
            $approver = $this->findApproverForRole($role, $document, $assignedApproverIds);

            if ($approver) {
                $stepSigner = $signerConfigs[$index] ?? null;
                $showInPdf = isset($stepSigner['show_in_pdf']) ? (bool)$stepSigner['show_in_pdf'] : true;
                $pdfLabel = !empty($stepSigner['pdf_label']) ? trim($stepSigner['pdf_label']) : null;
                $canEdit = isset($stepSigner['can_edit']) ? (bool)$stepSigner['can_edit'] : false;

                // Check if this approver is also specifically targeted in any other step in the workflow with can_edit = true
                if (!$canEdit) {
                    foreach ($workflow as $wIdx => $wRole) {
                        if ($wRole === 'user:' . $approver->id) {
                            $targetCfg = $signerConfigs[$wIdx] ?? null;
                            if (!empty($targetCfg['can_edit'])) {
                                $canEdit = true;
                                break;
                            }
                        }
                    }
                }

                DocumentApproval::create([
                    'document_id' => $document->id,
                    'approver_id' => $approver->id,
                    'approver_role' => $role,
                    'approval_order' => $order,
                    'status' => 'pending',
                    'show_in_pdf' => $showInPdf,
                    'pdf_label' => $pdfLabel,
                    'can_edit' => $canEdit,
                ]);
                $assignedApproverIds[] = $approver->id;
                $order++;
            } else {
                // If this step could not be assigned because the user was ALREADY assigned in an earlier step:
                // Inherit can_edit = true and custom pdf_label onto the existing approval record for that approver
                $stepSigner = $signerConfigs[$index] ?? null;
                $stepCanEdit = isset($stepSigner['can_edit']) ? (bool)$stepSigner['can_edit'] : false;
                $stepPdfLabel = !empty($stepSigner['pdf_label']) ? trim($stepSigner['pdf_label']) : null;

                if ($stepCanEdit || $stepPdfLabel) {
                    $matchedUser = $this->findApproverForRole($role, $document, []);
                    if ($matchedUser && in_array($matchedUser->id, $assignedApproverIds)) {
                        $existingApproval = DocumentApproval::where('document_id', $document->id)
                            ->where('approver_id', $matchedUser->id)
                            ->first();
                        if ($existingApproval) {
                            $updates = [];
                            if ($stepCanEdit && !$existingApproval->can_edit) {
                                $updates['can_edit'] = true;
                            }
                            if ($stepPdfLabel && empty($existingApproval->pdf_label)) {
                                $updates['pdf_label'] = $stepPdfLabel;
                            }
                            if (!empty($updates)) {
                                $existingApproval->update($updates);
                            }
                        }
                    }
                }
            }
        }

        // Set current approver to first in line
        $firstApproval = $document->approvals()->orderBy('approval_order')->first();
        if ($firstApproval) {
            $document->update([
                'current_approver_id' => $firstApproval->approver_id,
                'status' => $this->resolveStepStatus($firstApproval),
            ]);

            // Send notification to first approver
            try {
                $this->emailNotificationService->sendApprovalNotification($document, 'pending_approval');
            } catch (\Throwable $e) {
                \Log::warning("Could not send email notification: " . $e->getMessage());
            }

            try {
                if ($firstApproval->approver) {
                    $firstApproval->approver->notify(new DocumentNotification('next_step', $document, "Dokumen \"{$document->title}\" menunggu review Anda."));
                }
            } catch (\Throwable $e) {
                \Log::warning("Could not send in-app notification: " . $e->getMessage());
            }
        } else {
            // No approval steps remaining (e.g. manager creates 'approval only' doc)
            // Auto-approve the document
            $this->completeDocument($document);
        }
    }

    /**
     * Process approval action
     */
    public function processApproval(
        Document $document,
        User $approver,
        string $action,
        ?string $comment = null,
        ?float $approvedAmount = null
    ): void {
        // Find current approval step
        $currentApproval = DocumentApproval::where('document_id', $document->id)
            ->where('approver_id', $approver->id)
            ->where('status', 'pending')
            ->first();

        if (!$currentApproval) {
            throw new \Exception('No pending approval found for this user');
        }

        if ($action === 'approved') {
            // Any approver in the dynamic chain can technically adjust the amount now.
            // If the template involves finance, they will adjust it. If it involves a director, they can adjust it.
            $finalAmount = $approvedAmount !== null ? (float) $approvedAmount : null;
            $currentApproval->approve($comment, $finalAmount);

            // Notify requester about partial approval
            try {
                $document->user->notify(new DocumentNotification('approved', $document, "Dokumen \"{$document->title}\" disetujui oleh " . $approver->name . "."));
            } catch (\Exception $e) {
                \Log::warning('Failed to send partial approval DB notification: ' . $e->getMessage());
            }

            // Check if amount was changed — needs requester confirmation
            if ($finalAmount !== null && (float)$finalAmount !== (float)$document->estimated_budget) {
                $this->sendToRequesterConfirmation($document, $approver, $finalAmount);
            } else {
                $this->moveToNextStep($document);
            }
        } elseif ($action === 'revision') {
            // Revision: return document to requester for edits
            $this->processRevision($document, $approver, $comment);
        } else {
            $currentApproval->reject($comment);
            $this->rejectDocument($document, $comment);
        }

        // Invalidate sidebar badge cache for current approver and requester
        Cache::forget("sidebar_badges_{$approver->id}");
        Cache::forget("sidebar_badges_{$document->user_id}");

        // Also invalidate for the next approver (if any) so their count updates
        $document->refresh();
        if ($document->current_approver_id) {
            Cache::forget("sidebar_badges_{$document->current_approver_id}");
        }
    }

    /**
     * Send document back to requester for amount confirmation.
     * Called when an approver (Finance) changes the approved amount.
     * The requester can accept or reject the new amount.
     */
    public function sendToRequesterConfirmation(Document $document, User $approver, float $newAmount): void
    {
        // Save original budget if not yet saved
        if ($document->original_budget === null) {
            $document->original_budget = $document->estimated_budget;
        }

        $document->update([
            'status' => 'pending_requester_confirmation',
            'confirmed_amount' => $newAmount,
            'amount_changed_by' => $approver->id,
            'amount_changed_at' => now(),
            'current_approver_id' => null, // No approver — waiting for requester
        ]);

        // Send notification to requester
        $this->emailNotificationService->sendApprovalNotification($document, 'amount_changed');
        $document->user->notify(new DocumentNotification('amount_changed', $document, "Nominal pengajuan \"{$document->title}\" diubah, mohon konfirmasi."));
        Cache::forget("sidebar_badges_{$document->user_id}");
    }

    /**
     * Process requester's response to the changed amount.
     *
     * @param string $action 'accept' or 'reject'
     */
    public function processRequesterConfirmation(Document $document, string $action): void
    {
        if ($document->status !== 'pending_requester_confirmation') {
            throw new \Exception('Document is not waiting for requester confirmation');
        }

        if ($action === 'accept') {
            // Requester accepts the revised amount — update budget and continue flow
            $document->update([
                'estimated_budget' => $document->confirmed_amount,
                'approved_budget' => $document->confirmed_amount,
                'confirmed_amount' => null,
                'amount_changed_by' => null,
                'amount_changed_at' => null,
            ]);

            // Continue to next approval step
            $this->moveToNextStep($document);
        } else {
            // Requester rejects — cancel/reject the document
            $originalAmount = number_format($document->original_budget ?? $document->estimated_budget, 0, ',', '.');
            $changedAmount = number_format($document->confirmed_amount, 0, ',', '.');

            $this->rejectDocument(
                $document,
                "Nominal ditolak oleh requester. Pengajuan: Rp {$originalAmount}, Disetujui: Rp {$changedAmount}. Requester memilih untuk tidak melanjutkan."
            );
        }

        Cache::forget("sidebar_badges_{$document->user_id}");
    }

    /**
     * Process revision request — return document to requester for edits.
     * The document goes back to 'revision' status.
     * When re-submitted, it returns to the approver who requested the revision.
     */
    public function processRevision(Document $document, User $approver, ?string $comment = null): void
    {
        // Mark current approval as 'revision_requested'
        $currentApproval = DocumentApproval::where('document_id', $document->id)
            ->where('approver_id', $approver->id)
            ->where('status', 'pending')
            ->first();

        if ($currentApproval) {
            $currentApproval->update([
                'status' => 'revision_requested',
                'comment' => $comment,
                'action_at' => now(),
            ]);
        }

        // Save original budget if this is the first revision
        if ($document->revision_count === 0 && $document->original_budget === null) {
            $document->original_budget = $document->estimated_budget;
        }

        $document->update([
            'status' => 'revision',
            'revision_notes' => $comment,
            'revision_count' => $document->revision_count + 1,
            'revision_requested_by' => $approver->id,
            'revision_requested_at' => now(),
            'current_approver_id' => null,
        ]);

        // Send notification to requester
        $this->emailNotificationService->sendApprovalNotification($document, 'revision_requested');
        $document->user->notify(new DocumentNotification('revision_requested', $document, "Dokumen \"{$document->title}\" perlu direvisi."));
    }

    /**
     * Re-submit a document after revision.
     * Mengulang alur persetujuan (approval) dari awal (approver pertama)
     * agar semua pihak mengetahui perubahan yang telah dilakukan tanpa menghapus antrean approver yang sudah ada.
     */
    public function resubmitAfterRevision(Document $document): void
    {
        // 1. Ambil antrean approver yang sudah ada pada dokumen
        $approvals = $document->approvals()->orderBy('approval_order')->get();

        if ($approvals->isNotEmpty()) {
            // Reset status semua langkah approval menjadi pending.
            // Catatan/komentar revisi sengaja TIDAK dihapus agar semua approver mengetahui alasan revisi saat approve ulang.
            $document->approvals()->update([
                'status' => 'pending',
                'action_at' => null,
                'approved_amount' => null,
                'ip_address' => null,
                'user_agent' => null,
            ]);

            // Kembalikan ke approver pertama (urutan paling awal)
            $firstApproval = $approvals->first();
            $document->update([
                'current_approver_id' => $firstApproval->approver_id,
                'status' => $this->resolveStepStatus($firstApproval),
            ]);

            // Kirim notifikasi ke approver pertama
            try {
                $this->emailNotificationService->sendApprovalNotification($document, 'pending_approval');
            } catch (\Throwable $e) {
                \Log::warning("Could not send email notification: " . $e->getMessage());
            }

            try {
                if ($firstApproval->approver) {
                    $firstApproval->approver->notify(new DocumentNotification('next_step', $document, "Dokumen \"{$document->title}\" telah direvisi dan menunggu review Anda kembali."));
                }
            } catch (\Throwable $e) {
                \Log::warning("Could not send in-app notification: " . $e->getMessage());
            }

            // Invalidate cache badge untuk semua approver
            foreach ($approvals as $approval) {
                Cache::forget("sidebar_badges_{$approval->approver_id}");
            }
        } else {
            // Fallback: bentuk ulang jika belum ada antrean sama sekali
            $this->initializeWorkflow($document);
        }

        Cache::forget("sidebar_badges_{$document->user_id}");
    }

    /**
     * Move document to next approval step
     */
    protected function moveToNextStep(Document $document): void
    {
        // Find next pending approval
        $nextApproval = DocumentApproval::where('document_id', $document->id)
            ->where('status', 'pending')
            ->orderBy('approval_order')
            ->first();

        if ($nextApproval) {
            // Move to next step
            $document->update([
                'current_approver_id' => $nextApproval->approver_id,
                'status' => $this->resolveStepStatus($nextApproval),
            ]);

            // Send notification to next approver (TO) + CC previous approvers
            $this->emailNotificationService->sendApprovalNotification($document, 'pending_approval');
            $nextApproval->approver->notify(new DocumentNotification('next_step', $document, "Dokumen \"{$document->title}\" menunggu review Anda."));
        } else {
            // All approvals completed
            $this->completeDocument($document);
        }
    }

    /**
     * Complete document after all approvals
     */
    protected function completeDocument(Document $document): void
    {
        // Determine final status based on document type:
        // - only: APPROVED (complete)
        // - po: APPROVED → User can generate PO
        // - invoice: APPROVED → Ready to Pay
        // - loan: WAITING_DISBURSEMENT → Finance needs to disburse funds
        $status = $document->approval_type === 'loan' ? 'waiting_disbursement' : 'approved';

        // Calculate final approved budget (use minimum if multiple amounts provided)
        $approvedBudget = null;
        if (config('workflow.requires_nominal.' . $document->approval_type, false)) {
            $approvedBudget = $document->approvals()
                ->whereNotNull('approved_amount')
                ->min('approved_amount') ?? $document->estimated_budget;
        } elseif ((float)($document->estimated_budget ?? 0) > 0) {
            $approvedBudget = (float) $document->estimated_budget;
        }

        // For LOAN type: use finance-approved amount if available, otherwise fallback to metadata or dynamic fields
        if ($document->approval_type === 'loan') {
            $financeApprovedAmount = $document->getLatestFinanceApproval()?->approved_amount;

            if ($financeApprovedAmount !== null && (float)$financeApprovedAmount > 0) {
                // Finance has adjusted the loan amount - use their approved amount
                $approvedBudget = (float) $financeApprovedAmount;
            } elseif ($approvedBudget === null || (float)$approvedBudget <= 0) {
                // Dynamic fallback: extract from metadata
                $approvedBudget = $this->extractDynamicLoanAmount($document, is_array($document->metadata) ? $document->metadata : []);
            }
        }

        $document->update([
            'status' => $status,
            'current_approver_id' => null,
            'approved_budget' => $approvedBudget,
            'approved_at' => now(),
        ]);

        // Generate approval hash for QR code
        $document->generateApprovalHash();

        // Commit budget for PO and budget_commit templates
        if ($document->isBudgetCommittedType() && (float) ($approvedBudget ?? 0) > 0) {
            $this->commitBudget($document, (float) $approvedBudget);
        }

        // Create EmployeeLoan record for LOAN type documents
        if ($document->approval_type === 'loan') {
            $this->createEmployeeLoan($document, $approvedBudget);
        }

        // Enqueue outbound integration event (Transactional Outbox -> .NET 11 enterprise API)
        app(IntegrationOutboxService::class)->enqueueDocumentApproved($document);

        // Send notification to requester that document is approved
        $this->emailNotificationService->sendApprovalNotification($document, 'completed');
        $document->user->notify(new DocumentNotification('completed', $document, "Dokumen \"{$document->title}\" telah disetujui sepenuhnya."));

        // Send in-app notification to Pihak Mengetahui (Tembusan / Observers)
        try {
            $notifyUsers = $document->getNotifyUsers();
            foreach ($notifyUsers as $notifyUser) {
                if ($notifyUser->id !== $document->user_id) {
                    $notifyUser->notify(new DocumentNotification(
                        'completed',
                        $document,
                        "Dokumen \"{$document->title}\" telah disetujui sepenuhnya (Mengetahui)."
                    ));
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('Failed to send in-app notifications to notify_roles: ' . $e->getMessage());
        }
    }

    /**
     * Create Employee Loan record after loan document is approved
     */
    protected function createEmployeeLoan(Document $document, ?float $approvedAmount): void
    {
        $metadata = is_array($document->metadata) ? $document->metadata : [];

        // 1. Resolve loan amount dynamically
        $loanAmount = $approvedAmount ?? $document->approved_budget ?? $document->estimated_budget ?? 0;
        if ($loanAmount <= 0) {
            $loanAmount = $this->extractDynamicLoanAmount($document, $metadata);
        }

        // 2. Resolve tenor / installment months dynamically
        $installmentMonths = $this->extractDynamicInstallmentMonths($metadata);

        // 3. Resolve bank details dynamically
        $bankDetails = $this->extractDynamicBankDetails($document, $metadata);

        // Calculate monthly installment (rounded UP to nearest 1000 for easier payments)
        $rawMonthly = $loanAmount / $installmentMonths;
        $monthlyInstallment = ceil($rawMonthly / 1000) * 1000;

        // Calculate last installment to cover the remainder (will be smaller)
        $lastInstallment = $loanAmount - ($monthlyInstallment * ($installmentMonths - 1));

        // If last installment is negative (overpaid from rounding), adjust to 0
        // and reduce monthly accordingly
        if ($lastInstallment <= 0) {
            $monthlyInstallment = floor($loanAmount / $installmentMonths / 1000) * 1000;
            $lastInstallment = $loanAmount - ($monthlyInstallment * ($installmentMonths - 1));
        }

        EmployeeLoan::create([
            'document_id' => $document->id,
            'employee_id' => $document->user_id,
            'loan_amount' => $loanAmount,
            'installment_months' => $installmentMonths,
            'monthly_installment' => $monthlyInstallment,
            'last_installment' => $lastInstallment,
            'outstanding_amount' => $loanAmount,
            'status' => 'pending_disbursement',
            'bank_account_name' => $bankDetails['bank_account_name'],
            'bank_account_number' => $bankDetails['bank_account_number'],
            'bank_name' => $bankDetails['bank_name'],
            'created_by' => $document->user_id,
        ]);

        if ($loanAmount > 0 && Schema::hasTable('loan_fund_settings') && ($fundSetting = LoanFundSetting::current())) {
            $fundSetting->reserveFund((float) $loanAmount);
        }
    }

    /**
     * Dynamically extract loan amount from document metadata
     */
    public function extractDynamicLoanAmount(Document $document, array $metadata): float
    {
        $loanAmount = (float) ($document->approved_budget ?? 0);
        if ($loanAmount > 0) {
            return $loanAmount;
        }

        $loanAmount = (float) ($document->estimated_budget ?? 0);
        if ($loanAmount > 0) {
            return $loanAmount;
        }

        // Pass 1: exact/common loan amount keys
        foreach ($metadata as $key => $val) {
            if (is_scalar($val) && !is_array($val)) {
                $keyLow = strtolower(trim((string)$key));
                if (preg_match('/loan_amount|jumlah_pengajuan_pinjaman|jumlah_pinjaman|nominal_pinjaman|besar_pinjaman|nilai_pinjaman|pengajuan_pinjaman|^pinjaman$/i', $keyLow)) {
                    $parsed = (float) preg_replace('/[^\d]/', '', (string)$val);
                    if ($parsed > 0) {
                        return $parsed;
                    }
                }
            }
        }

        // Pass 2: any monetary field matching pinjaman/nominal/jumlah
        foreach ($metadata as $key => $val) {
            if (is_scalar($val) && !is_array($val)) {
                $keyLow = strtolower(trim((string)$key));
                if (!preg_match('/tenor|bulan|jangka|lama|cicilan|hari|jam|qty|kuantitas/i', $keyLow) &&
                    preg_match('/pinjaman|nominal|jumlah|harga|biaya/i', $keyLow)) {
                    $parsed = (float) preg_replace('/[^\d]/', '', (string)$val);
                    if ($parsed > 0) {
                        return $parsed;
                    }
                }
            }
        }

        return 0;
    }

    /**
     * Dynamically extract installment months from metadata
     */
    public function extractDynamicInstallmentMonths(array $metadata): int
    {
        if (!empty($metadata['installment_months'])) {
            return max(1, (int) $metadata['installment_months']);
        }
        if (!empty($metadata['installment_count'])) {
            return max(1, (int) $metadata['installment_count']);
        }

        foreach ($metadata as $key => $val) {
            if (is_scalar($val)) {
                $keyLow = strtolower(trim((string)$key));
                if (preg_match('/jangka_waktu|tenor|lama_pinjaman|durasi|cicilan|bulan|installment/i', $keyLow)) {
                    if (preg_match('/\d+/', (string)$val, $matches)) {
                        $parsed = (int) $matches[0];
                        if ($parsed > 0) {
                            return $parsed;
                        }
                    }
                }
            }
        }

        return 12; // Standard default
    }

    /**
     * Dynamically extract bank details from metadata or user profile
     */
    public function extractDynamicBankDetails(Document $document, array $metadata): array
    {
        $bankName = $metadata['bank_name'] ?? null;
        $bankNumber = $metadata['bank_account_number'] ?? $metadata['nomor_rekening'] ?? null;
        $bankAccountName = $metadata['bank_account_name'] ?? $metadata['nama_rekening'] ?? null;

        if (!$bankName || !$bankNumber || !$bankAccountName) {
            foreach ($metadata as $k => $v) {
                if (is_scalar($v) && !empty($v)) {
                    $kLow = strtolower((string)$k);
                    if (!$bankName && preg_match('/bank_name|nama_bank|^bank$/i', $kLow)) {
                        $bankName = (string)$v;
                    } elseif (!$bankNumber && preg_match('/bank_account_number|nomor_rekening|no_rek|rekening/i', $kLow)) {
                        $bankNumber = (string)$v;
                    } elseif (!$bankAccountName && preg_match('/bank_account_name|nama_rekening|atas_nama/i', $kLow)) {
                        $bankAccountName = (string)$v;
                    }
                }
            }
        }

        $user = $document->user;
        return [
            'bank_name' => $bankName ?: $user?->bank_name,
            'bank_account_number' => $bankNumber ?: $user?->bank_account_number,
            'bank_account_name' => $bankAccountName ?: ($user?->bank_account_name ?: $user?->name),
        ];
    }

    /**
     * Commit budget when budget-linked request is approved
     */
    protected function commitBudget(Document $document, float $amount): void
    {
        if (!Schema::hasTable('budgets')) {
            return;
        }

        $budget = \App\Models\Budget::resolveForDocument($document);

        if ($budget) {
            $budget->syncCommitmentForDocument($document, $amount, requireSufficientFunds: false);
        }
    }

    /**
     * Reject document
     */
    public function rejectDocument(Document $document, string $reason): void
    {
        // Mark remaining approvals as skipped
        DocumentApproval::where('document_id', $document->id)
            ->where('status', 'pending')
            ->update(['status' => 'skipped']);

        $document->update([
            'status' => 'rejected',
            'current_approver_id' => null,
            'rejection_reason' => $reason,
            'rejected_at' => now(),
        ]);

        // Send notification to requester that document is rejected
        $this->emailNotificationService->sendApprovalNotification($document, 'rejected');
        $document->user->notify(new DocumentNotification('rejected', $document, "Dokumen \"{$document->title}\" ditolak: {$reason}"));
    }

    /**
     * Auto-reject all pending documents using a specific template code.
     * Called when a template's workflow is modified or deleted.
     */
    public function autoRejectPendingDocumentsForTemplate(string $templateCode, string $reason): void
    {
        // Get all pending documents with this template code
        // Pending statuses: supervisor_review, manager_review, etc.
        $pendingDocuments = Document::where('template', $templateCode)
            ->whereNotIn('status', ['approved', 'rejected', 'waiting_disbursement', 'completed', 'cancelled'])
            ->get();

        foreach ($pendingDocuments as $document) {
            $this->rejectDocument($document, $reason);
        }
    }

    /**
     * Get workflow for a specific document
     */
    protected function getWorkflowForDocument(Document $document): array
    {
        if ($document->template) {
            $template = \App\Models\DocumentTemplate::withTrashed()->where('code', $document->template)->first();
            if ($template && !empty($template->workflow)) {
                return $template->workflow;
            }
        }

        // Fallback 1: check template by approval_type
        try {
            $fallbackTemplate = \App\Models\DocumentTemplate::where('approval_type', $document->approval_type)->where('is_active', true)->first();
            if ($fallbackTemplate && !empty($fallbackTemplate->workflow)) {
                return $fallbackTemplate->workflow;
            }
        } catch (\Throwable $e) {
            Log::warning('ApprovalWorkflowService::getWorkflowForDocument fallback lookup failed', [
                'approval_type' => $document->approval_type,
                'error' => $e->getMessage(),
            ]);
        }

        // Fallback 2: default sensible workflows filtered dynamically to roles existing in DB
        $fallbackCandidates = match ($document->approval_type) {
            'po' => ['role:purchasing', 'role:manager_hrga', 'role:direktur_operasional', 'role:direktur_finance'],
            'invoice' => ['role:manager', 'role:finance', 'role:direktur_finance'],
            'loan' => ['role:hrd', 'role:manager_hrga', 'role:finance', 'role:direktur_finance'],
            default => ['role:manager', 'role:direktur'],
        };

        try {
            $existingRoles = \Spatie\Permission\Models\Role::pluck('name')->all();
            $filtered = array_values(array_filter($fallbackCandidates, function (string $entry) use ($existingRoles): bool {
                $clean = preg_replace('/^(role:|hierarchy:)/', '', $entry);
                if (in_array($clean, ['direktur', 'director', 'atasan_langsung'], true)) {
                    return true;
                }
                return in_array($clean, $existingRoles, true);
            }));

            return !empty($filtered) ? $filtered : ['hierarchy:atasan_langsung'];
        } catch (\Throwable) {
            return $fallbackCandidates;
        }
    }

    /**
     * Find approver for a specific role
     * @param array $excludeIds IDs of users already assigned as approvers (to prevent duplicates)
     */
    protected function findApproverForRole(string $role, Document $document, array $excludeIds = []): ?User
    {
        $requesterId = $document->user_id;
        $allExcluded = array_merge([$requesterId], $excludeIds);

        // 1. Handle specific user assignment (e.g. user:15)
        if (str_starts_with($role, 'user:')) {
            $userId = (int) substr($role, 5);
            // Requester cannot approve their own document, and an approver cannot be assigned twice
            if ($userId === (int) $requesterId || in_array($userId, $excludeIds)) {
                return null;
            }
            return User::where('id', $userId)
                ->where('is_active', true)
                ->first();
        }

        // 1.2 Handle dynamic hierarchy assignment (e.g. hierarchy:atasan_langsung, hierarchy:direktur)
        if (str_starts_with($role, 'hierarchy:')) {
            $hierarchyType = substr($role, 10);
            if ($hierarchyType === 'atasan_langsung') {
                return $this->findDirectSupervisor($document, $excludeIds);
            }
            if ($hierarchyType === 'direktur') {
                return $this->findDivisionDirector($document, $excludeIds);
            }
        }

        // Backward compatibility and clean up role string
        if (str_starts_with($role, 'role:')) {
            $role = substr($role, 5);
        }

        // 1.5 Handle 'direktur' meta-role - dynamically map to division-specific director
        if ($role === 'direktur' || $role === 'director') {
            return $this->findDivisionDirector($document, $excludeIds);
        }

        // 2. Try to find someone with the requested role IN THE SAME DEPARTMENT as the requester
        // This is crucial for roles like 'manager' or 'supervisor' to ensure it goes to the right division
        try {
            $allRoleNames = \Spatie\Permission\Models\Role::pluck('name')->toArray();
            $lowerRole = strtolower($role);

            // Match exact or normalized case match
            $matchedRoles = array_values(array_filter($allRoleNames, function ($dbRole) use ($role, $lowerRole) {
                $dbLower = strtolower($dbRole);
                return $dbRole === $role 
                    || $dbLower === $lowerRole 
                    || str_replace(['_', '-'], ' ', $dbLower) === str_replace(['_', '-'], ' ', $lowerRole);
            }));

            if (!empty($matchedRoles)) {
                $targetRoles = $matchedRoles;
            } elseif ($lowerRole === 'supervisor' || $lowerRole === 'spv') {
                $targetRoles = $this->getMatchingRoles(['supervisor', 'spv']);
            } elseif ($lowerRole === 'manager' || $lowerRole === 'mgr') {
                $targetRoles = $this->getMatchingRoles(['manager', 'mgr']);
            } else {
                $keywords = array_filter(explode('_', $lowerRole));
                $fuzzy = $this->getMatchingRoles($keywords);
                $targetRoles = !empty($fuzzy) ? $fuzzy : array_values(array_intersect([$role], $allRoleNames));
            }

            if (empty($targetRoles)) {
                \Log::warning("Role [{$role}] not found in database or no users assigned");
                return null;
            }

            $dept = $document->department ?: $document->user?->department;
            $deptCandidates = array_filter([$dept]);
            $deptModel = null;
            if ($dept) {
                $deptModel = \App\Models\Department::allActive()->first(
                    fn($d) => strcasecmp($d->name, $dept) === 0 || strcasecmp($d->code, $dept) === 0
                );
                if ($deptModel) {
                    $deptCandidates = array_unique(array_filter([$dept, $deptModel->name, $deptModel->code]));
                }
            }

            // A. Try to find someone in the same department
            if (!empty($deptCandidates)) {
                $approverInSameDept = User::role($targetRoles)
                    ->whereIn('department', $deptCandidates)
                    ->where('is_active', true)
                    ->whereNotIn('id', $allExcluded)
                    ->first();

                if ($approverInSameDept) {
                    return $approverInSameDept;
                }

                // If not found by department name, check if any target role name specifically mentions this department
                $deptKeyword = strtolower(trim((string) ($deptModel?->code ?? $dept)));
                $deptRoles = strlen($deptKeyword) >= 2
                    ? array_filter($targetRoles, fn($r) => matches_keyword_boundary((string) $r, $deptKeyword))
                    : [];
                if (!empty($deptRoles)) {
                    $approverByRoleDept = User::role($deptRoles)
                        ->where('is_active', true)
                        ->whereNotIn('id', $allExcluded)
                        ->first();
                    if ($approverByRoleDept) {
                        return $approverByRoleDept;
                    }
                }
            }

            // B. Fallback: Find ANY active user with this role globally
            $approver = User::role($targetRoles)
                ->where('is_active', true)
                ->whereNotIn('id', $allExcluded)
                ->first();

            // C. Do not assign duplicate approver if already in excludeIds
            if (!$approver && !empty($excludeIds)) {
                return null;
            }

            return $approver;
        } catch (\Throwable $e) {
            \Log::warning("Role [{$role}] not found in database or error querying approvers: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Get all role names from database matching any of the given keywords.
     * Cached temporarily to avoid repeated DB queries during workflow processing.
     */
    protected function getMatchingRoles(array|string $keywords): array
    {
        $keywords = array_map('strtolower', (array) $keywords);
        $cacheKey = 'wf_matching_roles_' . implode('_', $keywords);

        return Cache::remember($cacheKey, 60, function () use ($keywords) {
            try {
                $allRoles = \Spatie\Permission\Models\Role::pluck('name')->toArray();
                return array_values(array_filter($allRoles, function ($roleName) use ($keywords) {
                    foreach ($keywords as $kw) {
                        if (matches_keyword_boundary((string) $roleName, (string) $kw)) {
                            return true;
                        }
                    }
                    return false;
                }));
            } catch (\Throwable $e) {
                \Log::warning("Error querying matching roles for keywords [" . implode(',', $keywords) . "]: " . $e->getMessage());
                return (array) $keywords;
            }
        });
    }

    /**
     * Get the hierarchy level for a specific role name.
     */
    public function getRoleLevel(string $roleName): int
    {
        if (str_starts_with($roleName, 'user:')) {
            return 0;
        }

        $hierarchy = $this->getRoleHierarchy();
        $clean = str_replace(['role:', 'hierarchy:'], '', $roleName);

        if (isset($hierarchy[$roleName])) {
            return (int) $hierarchy[$roleName];
        }
        if (isset($hierarchy[$clean])) {
            return (int) $hierarchy[$clean];
        }
        foreach ($hierarchy as $hKey => $hLevel) {
            if (strcasecmp((string) $hKey, $clean) === 0 || strcasecmp(str_replace(['_', '-'], ' ', (string) $hKey), str_replace(['_', '-'], ' ', $clean)) === 0) {
                return (int) $hLevel;
            }
        }

        $lower = strtolower($clean);
        if (str_contains($lower, 'presiden') || str_contains($lower, 'president')) {
            return 5;
        }
        if (str_contains($lower, 'direktur') || str_contains($lower, 'director')) {
            return 4;
        }
        if (str_contains($lower, 'manager') || str_contains($lower, 'mgr')) {
            return 3;
        }
        if (str_contains($lower, 'supervisor') || str_contains($lower, 'spv') || str_contains($lower, 'coordinator') || str_contains($lower, 'koordinator')) {
            return 2;
        }

        return 1;
    }

    /**
     * Get the hierarchy level of the document requester.
     * Returns the highest level among all roles the user has.
     */
    protected function getRequesterLevel(User $user): int
    {
        $maxLevel = 1; // default: staff level
        $userRoles = $user->roles->pluck('name')->toArray();

        foreach ($userRoles as $roleName) {
            $maxLevel = max($maxLevel, $this->getRoleLevel($roleName));
        }

        return $maxLevel;
    }

    /**
     * Find the appropriate division director for a document
     */
    protected function findDivisionDirector(Document $document, array $excludeIds = []): ?User
    {
        $requesterId = $document->user_id;
        $allExcluded = array_merge([$requesterId], $excludeIds);

        // Get division from document's department
        $division = $document->department ?: $document->user?->department;

        // Get the director role from departments table (dynamic)
        $directorRole = \App\Models\Department::directorRoleFor($division);

        if ($directorRole) {
            $roleExists = \Spatie\Permission\Models\Role::where('name', $directorRole)->exists();
            if ($roleExists) {
                if ($division) {
                    $deptCandidates = [$division];
                    $deptModel = \App\Models\Department::allActive()->first(
                        fn($d) => strcasecmp($d->name, $division) === 0 || strcasecmp($d->code, $division) === 0
                    );
                    if ($deptModel) {
                        $deptCandidates = array_values(array_unique(array_filter([$division, $deptModel->name, $deptModel->code])));
                    }

                    $sameDeptDirector = User::role($directorRole)
                        ->whereIn('department', $deptCandidates)
                        ->where('is_active', true)
                        ->whereNotIn('id', $allExcluded)
                        ->first();

                    if ($sameDeptDirector) {
                        return $sameDeptDirector;
                    }
                }

                $director = User::role($directorRole)
                    ->where('is_active', true)
                    ->whereNotIn('id', $allExcluded)
                    ->first();

                if ($director) {
                    return $director;
                }
            }
        }

        // Fallback: try to find any active director dynamically from roles table (excluding president)
        $allDirectorRoles = array_values(array_filter(
            $this->getMatchingRoles(['direktur', 'director']),
            fn($r) => !str_contains(strtolower($r), 'presiden') && !str_contains(strtolower($r), 'president')
        ));

        if (empty($allDirectorRoles)) {
            return null;
        }

        return User::role($allDirectorRoles)
            ->where('is_active', true)
            ->whereNotIn('id', $allExcluded)
            ->first();
    }

    /**
     * Find the direct supervisor for the document's requester dynamically based on hierarchy.
     * Escalation chain:
     * - Staff / lower: Supervisor in dept -> Manager in dept -> Division Director -> Presiden Direktur
     * - Supervisor: Manager in dept -> Division Director -> Presiden Direktur
     * - Manager: Division Director -> Presiden Direktur
     * - Director: Presiden Direktur
     */
    protected function findDirectSupervisor(Document $document, array $excludeIds = []): ?User
    {
        $requester = $document->user;
        if (!$requester) {
            return null;
        }

        $requesterId = $requester->id;
        $allExcluded = array_merge([$requesterId], $excludeIds);
        $dept = $document->department ?: $requester->department;
        $requesterLevel = $this->getRequesterLevel($requester);

        // Department matching candidates (name & code)
        $deptCandidates = array_filter([$dept]);
        $deptModel = null;
        if ($dept) {
            $deptModel = \App\Models\Department::allActive()->first(
                fn($d) => strcasecmp($d->name, $dept) === 0 || strcasecmp($d->code, $dept) === 0
            );
            if ($deptModel) {
                $deptCandidates = array_unique(array_filter([$dept, $deptModel->name, $deptModel->code]));
            }
        }

        $supervisorRoles = $this->getMatchingRoles(['supervisor', 'spv']);
        $managerRoles = $this->getMatchingRoles(['manager', 'mgr']);

        // 1. If requester is Staff or general level (level <= 1)
        if ($requesterLevel <= 1) {
            if (!empty($deptCandidates)) {
                // Priority A1: Supervisor in the same department
                if (!empty($supervisorRoles)) {
                    $supervisor = User::role($supervisorRoles)
                        ->whereIn('department', $deptCandidates)
                        ->where('is_active', true)
                        ->whereNotIn('id', $allExcluded)
                        ->first();
                    if ($supervisor) {
                        return $supervisor;
                    }

                    // Priority A2: Supervisor whose role name contains department identifier
                    $deptKeyword = strtolower(trim((string) ($deptModel?->code ?? $dept)));
                    $deptSupervisorRoles = strlen($deptKeyword) >= 2
                        ? array_filter($supervisorRoles, fn($r) => matches_keyword_boundary((string) $r, $deptKeyword))
                        : [];
                    if (!empty($deptSupervisorRoles)) {
                        $supervisor = User::role($deptSupervisorRoles)
                            ->where('is_active', true)
                            ->whereNotIn('id', $allExcluded)
                            ->first();
                        if ($supervisor) {
                            return $supervisor;
                        }
                    }
                }

                // Priority B1: Manager in the same department
                if (!empty($managerRoles)) {
                    $manager = User::role($managerRoles)
                        ->whereIn('department', $deptCandidates)
                        ->where('is_active', true)
                        ->whereNotIn('id', $allExcluded)
                        ->first();
                    if ($manager) {
                        return $manager;
                    }

                    // Priority B2: Manager whose role name contains department identifier
                    $deptKeyword = strtolower(trim((string) ($deptModel?->code ?? $dept)));
                    $deptManagerRoles = strlen($deptKeyword) >= 2
                        ? array_filter($managerRoles, fn($r) => matches_keyword_boundary((string) $r, $deptKeyword))
                        : [];
                    if (!empty($deptManagerRoles)) {
                        $manager = User::role($deptManagerRoles)
                            ->where('is_active', true)
                            ->whereNotIn('id', $allExcluded)
                            ->first();
                        if ($manager) {
                            return $manager;
                        }
                    }
                }
            }

            // Priority C: Division Director
            $director = $this->findDivisionDirector($document, $excludeIds);
            if ($director) {
                return $director;
            }

            // Priority D: Fallback to any supervisor or manager globally
            $fallbackRoles = array_unique(array_merge($supervisorRoles, $managerRoles));
            if (!empty($fallbackRoles)) {
                $fallback = User::role($fallbackRoles)
                    ->where('is_active', true)
                    ->whereNotIn('id', $allExcluded)
                    ->first();
                if ($fallback) {
                    return $fallback;
                }
            }
        }

        // 2. If requester is Supervisor (level == 2)
        if ($requesterLevel == 2) {
            if (!empty($deptCandidates) && !empty($managerRoles)) {
                // Priority A1: Manager in the same department
                $manager = User::role($managerRoles)
                    ->whereIn('department', $deptCandidates)
                    ->where('is_active', true)
                    ->whereNotIn('id', $allExcluded)
                    ->first();
                if ($manager) {
                    return $manager;
                }

                // Priority A2: Manager whose role name contains department identifier
                $deptKeyword = strtolower(trim((string) ($deptModel?->code ?? $dept)));
                $deptManagerRoles = strlen($deptKeyword) >= 2
                    ? array_filter($managerRoles, fn($r) => matches_keyword_boundary((string) $r, $deptKeyword))
                    : [];
                if (!empty($deptManagerRoles)) {
                    $manager = User::role($deptManagerRoles)
                        ->where('is_active', true)
                        ->whereNotIn('id', $allExcluded)
                        ->first();
                    if ($manager) {
                        return $manager;
                    }
                }
            }

            // Priority B: Division Director
            $director = $this->findDivisionDirector($document, $excludeIds);
            if ($director) {
                return $director;
            }

            // Priority C: Fallback to any manager globally
            if (!empty($managerRoles)) {
                $fallback = User::role($managerRoles)
                    ->where('is_active', true)
                    ->whereNotIn('id', $allExcluded)
                    ->first();
                if ($fallback) {
                    return $fallback;
                }
            }
        }

        $presidentRoles = $this->getMatchingRoles(['presiden', 'president']);

        // 3. If requester is Manager (level == 3)
        if ($requesterLevel == 3) {
            // Direct supervisor of Manager is the Division Director
            $director = $this->findDivisionDirector($document, $excludeIds);
            if ($director) {
                return $director;
            }

            // Fallback to Presiden Direktur (only if role exists in DB)
            if (!empty($presidentRoles)) {
                $presdir = User::role($presidentRoles)
                    ->where('is_active', true)
                    ->whereNotIn('id', $allExcluded)
                    ->first();
                if ($presdir) {
                    return $presdir;
                }
            }
        }

        // 4. If requester is Direktur (level == 4)
        if ($requesterLevel == 4 && !empty($presidentRoles)) {
            // Direct supervisor of Director is Presiden Direktur (only if role exists in DB)
            $presdir = User::role($presidentRoles)
                ->where('is_active', true)
                ->whereNotIn('id', $allExcluded)
                ->first();
            if ($presdir) {
                return $presdir;
            }
        }

        // 5. Ultimate fallback if unranked or top level
        if (!empty($presidentRoles)) {
            $presdir = User::role($presidentRoles)
                ->where('is_active', true)
                ->whereNotIn('id', $allExcluded)
                ->first();
            if ($presdir) {
                return $presdir;
            }
        }

        return $this->findDivisionDirector($document, $excludeIds);
    }

    /**
     * Public helper to find direct supervisor for a document
     */
    public function findDirectSupervisorForDocument(Document $document, array $excludeIds = []): ?User
    {
        return $this->findDirectSupervisor($document, $excludeIds);
    }

    /**
     * Public helper to find division director for a document
     */
    public function findDivisionDirectorForDocument(Document $document, array $excludeIds = []): ?User
    {
        return $this->findDivisionDirector($document, $excludeIds);
    }

    /**
     * Resolve document status string for a given approval step
     */
    protected function resolveStepStatus(DocumentApproval $approval): string
    {
        $roleKey = str_replace(['role:', 'hierarchy:'], '', (string)$approval->approver_role);
        if (isset($this->statusMapping[$roleKey])) {
            return $this->statusMapping[$roleKey];
        }

        // Check if roleKey contains common role identifiers
        $lowerRoleKey = strtolower($roleKey);
        if (str_contains($lowerRoleKey, 'presiden') || str_contains($lowerRoleKey, 'president')) {
            return 'presiden_review';
        }
        if (str_contains($lowerRoleKey, 'direktur') || str_contains($lowerRoleKey, 'director')) {
            return 'director_review';
        }
        if (str_contains($lowerRoleKey, 'manager') || str_contains($lowerRoleKey, 'mgr')) {
            return 'manager_review';
        }
        if (str_contains($lowerRoleKey, 'supervisor') || str_contains($lowerRoleKey, 'spv')) {
            return 'supervisor_review';
        }
        if (str_contains($lowerRoleKey, 'finance') || str_contains($lowerRoleKey, 'keuangan')) {
            return 'finance_review';
        }
        if (str_contains($lowerRoleKey, 'hrd') || str_contains($lowerRoleKey, 'hr')) {
            return 'hrd_review';
        }
        if (str_contains($lowerRoleKey, 'purchasing')) {
            return 'purchasing_review';
        }

        // If it's a dynamic hierarchy or user role (e.g. atasan_langsung, user:12), determine status from approver's actual role
        if ($approval->approver) {
            $approverRoles = $approval->approver->roles->pluck('name')->map(fn($n) => strtolower($n))->toArray();

            foreach ($approverRoles as $roleName) {
                if (str_contains($roleName, 'presiden') || str_contains($roleName, 'president')) {
                    return 'presiden_review';
                }
                if (str_contains($roleName, 'direktur') || str_contains($roleName, 'director')) {
                    return 'director_review';
                }
                if (str_contains($roleName, 'manager') || str_contains($roleName, 'mgr')) {
                    return 'manager_review';
                }
                if (str_contains($roleName, 'supervisor') || str_contains($roleName, 'spv')) {
                    return 'supervisor_review';
                }
                if (str_contains($roleName, 'finance') || str_contains($roleName, 'keuangan')) {
                    return 'finance_review';
                }
                if (str_contains($roleName, 'hrd') || str_contains($roleName, 'hr')) {
                    return 'hrd_review';
                }
                if (str_contains($roleName, 'purchasing')) {
                    return 'purchasing_review';
                }
            }
        }

        return 'pending';
    }


    /**
     * Check if user can approve document
     */
    public function canApprove(Document $document, User $user): bool
    {
        return (int) $document->current_approver_id === (int) $user->id;
    }

    /**
     * Get approval progress percentage
     */
    public function getProgress(Document $document): int
    {
        $total = $document->approvals()->count();
        if ($total === 0) {
            return 0;
        }

        $completed = $document->approvals()
            ->whereIn('status', ['approved', 'rejected', 'skipped'])
            ->count();

        return (int) round(($completed / $total) * 100);
    }

    /**
     * Bulk approve multiple documents
     */
    public function bulkApprove(array $documentIds, User $approver, ?string $comment = null): array
    {
        $results = ['success' => 0, 'failed' => 0, 'errors' => []];

        foreach ($documentIds as $documentId) {
            try {
                $document = Document::find($documentId);
                if ($document && $this->canApprove($document, $approver)) {
                    $this->processApproval($document, $approver, 'approved', $comment);
                    $results['success']++;
                } else {
                    $results['failed']++;
                    $results['errors'][] = "Document #{$documentId}: Cannot approve";
                }
            } catch (\Exception $e) {
                $results['failed']++;
                $results['errors'][] = "Document #{$documentId}: " . $e->getMessage();
            }
        }

        return $results;
    }

    /**
     * Get documents eligible for bulk approval
     */
    public function getBulkEligibleDocuments(User $approver): \Illuminate\Database\Eloquent\Collection
    {
        return Document::where('current_approver_id', $approver->id)
            ->whereIn('status', array_values($this->statusMapping))
            ->get();
    }
}
