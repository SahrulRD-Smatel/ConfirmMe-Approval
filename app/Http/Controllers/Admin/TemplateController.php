<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DocumentTemplate;
use Illuminate\Http\Request;
use App\Services\ApprovalWorkflowService;

class TemplateController extends Controller
{
    protected $workflowService;

    public function __construct(ApprovalWorkflowService $workflowService)
    {
        $this->workflowService = $workflowService;
    }

    public function index()
    {
        $templates = DocumentTemplate::with('creator')
            ->latest()
            ->paginate(20);

        return view('admin.templates.index', compact('templates'));
    }

    public function create()
    {
        $roles = \Spatie\Permission\Models\Role::where('name', '!=', 'admin')->get();
        $users = \App\Models\User::with('roles')->where('is_active', true)->get();
        return view('admin.templates.form', compact('roles', 'users'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:document_templates,code',
            'description' => 'nullable|string',
            'approval_type' => 'required|in:only,po,invoice,loan',
            'is_active' => 'boolean',
            'fields' => 'nullable|array',
            'workflow' => 'required|array|min:1',
            'workflow.*' => 'required|string',
        ]);

        $workflow = array_values(array_filter($validated['workflow'] ?? [], fn($w) => !empty($w)));
        if (empty($workflow)) {
            return back()->withErrors(['workflow' => __('Harap tentukan minimal satu approver pada susunan workflow.')])->withInput();
        }

        $fields = $request->input('fields', []);
        if (isset($fields['dynamic_fields']) && is_array($fields['dynamic_fields'])) {
            $fields['dynamic_fields'] = array_values(array_filter($fields['dynamic_fields'], function ($df) {
                return !empty($df['name']) || !empty($df['label']);
            }));
            foreach ($fields['dynamic_fields'] as $k => &$df) {
                $df['required'] = !empty($df['required']) && ($df['required'] === '1' || $df['required'] === 1 || $df['required'] === true || $df['required'] === 'true');
                $df['auto_sum'] = !empty($df['auto_sum']) && ($df['auto_sum'] === '1' || $df['auto_sum'] === 1 || $df['auto_sum'] === true || $df['auto_sum'] === 'true');
                if (($df['type'] ?? '') === 'section') {
                    if (empty($df['name'])) {
                        $df['name'] = 'sec_' . \Illuminate\Support\Str::slug($df['label'] ?? ('section_' . $k), '_');
                    }
                    $df['required'] = false;
                }
            }
            unset($df);
        }
        if (isset($fields['notify_roles']) && is_array($fields['notify_roles'])) {
            $fields['notify_roles'] = array_values(array_filter($fields['notify_roles'], fn($r) => !empty($r)));
        } else {
            $fields['notify_roles'] = [];
        }

        // Process PDF signatory settings (workflow_signers)
        $signersInput = $fields['workflow_signers'] ?? [];
        $cleanSigners = [];
        foreach ($workflow as $idx => $role) {
            $cfg = $signersInput[$idx] ?? [];
            $cleanSigners[] = [
                'show_in_pdf' => isset($cfg['show_in_pdf']) ? (bool)$cfg['show_in_pdf'] : true,
                'pdf_label' => !empty($cfg['pdf_label']) ? trim((string)$cfg['pdf_label']) : null,
                'can_edit' => !empty($cfg['can_edit']) && ($cfg['can_edit'] === '1' || $cfg['can_edit'] === 1 || $cfg['can_edit'] === true || $cfg['can_edit'] === 'true'),
            ];
        }
        $fields['workflow_signers'] = $cleanSigners;
        $syncMode = (string) ($fields['finance_sync_mode'] ?? 'none');
        $fields['finance_sync_mode'] = ($validated['approval_type'] === 'only' && in_array($syncMode, ['budget_commit', 'bpd_ledger'], true))
            ? $syncMode
            : 'none';

        $template = DocumentTemplate::create([
            'name' => $validated['name'],
            'code' => $validated['code'],
            'description' => $validated['description'],
            'approval_type' => $validated['approval_type'],
            'fields' => $fields,
            'workflow' => $workflow,
            'is_active' => $validated['is_active'] ?? true,
            'created_by' => auth()->id(),
        ]);

        AuditLog::log('created', $template, [], $this->snapshot($template));

        return redirect()->route('admin.templates.index')
            ->with('success', __('Template berhasil dibuat!'));
    }

    /**
     * Capture key auditable attributes of a document template.
     *
     * @return array<string, mixed>
     */
    private function snapshot(DocumentTemplate $template): array
    {
        $fields = is_array($template->fields) ? $template->fields : [];
        $dynamicFields = array_values(array_map(
            static fn ($df) => trim((string) ($df['label'] ?? $df['name'] ?? '')) . ':' . ($df['type'] ?? 'text') . (!empty($df['required']) ? '*' : ''),
            (array) ($fields['dynamic_fields'] ?? [])
        ));
        $workflowSigners = array_values(array_map(
            static fn ($cfg, $idx) => '#' . ($idx + 1)
                . (!empty($cfg['pdf_label']) ? ':' . $cfg['pdf_label'] : '')
                . (isset($cfg['show_in_pdf']) && !$cfg['show_in_pdf'] ? '[hidden]' : '[pdf]')
                . (!empty($cfg['can_edit']) ? '[edit]' : ''),
            (array) ($fields['workflow_signers'] ?? []),
            array_keys((array) ($fields['workflow_signers'] ?? []))
        ));

        return [
            'name' => $template->name,
            'code' => $template->code,
            'description' => $template->description,
            'approval_type' => $template->approval_type,
            'is_active' => (bool) $template->is_active,
            'workflow' => array_values((array) ($template->workflow ?? [])),
            'fields_count' => count($dynamicFields),
            'dynamic_fields_summary' => $dynamicFields,
            'notify_roles' => array_values((array) ($fields['notify_roles'] ?? [])),
            'workflow_signers_summary' => $workflowSigners,
            'pdf_layout' => $fields['pdf_layout'] ?? 'auto',
            'document_category' => $fields['document_category'] ?? null,
            'finance_sync_mode' => $template->getFinanceSyncMode(),
        ];
    }

    public function show(DocumentTemplate $template)
    {
        return view('admin.templates.show', compact('template'));
    }

    public function edit(DocumentTemplate $template)
    {
        $roles = \Spatie\Permission\Models\Role::where('name', '!=', 'admin')->get();
        $users = \App\Models\User::with('roles')->where('is_active', true)->get();
        return view('admin.templates.form', compact('template', 'roles', 'users'));
    }

    public function update(Request $request, DocumentTemplate $template)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:document_templates,code,' . $template->id,
            'description' => 'nullable|string',
            'approval_type' => 'required|in:only,po,invoice,loan',
            'is_active' => 'boolean',
            'fields' => 'nullable|array',
            'workflow' => 'required|array|min:1',
            'workflow.*' => 'required|string',
        ]);

        $workflow = array_values(array_filter($validated['workflow'] ?? [], fn($w) => !empty($w)));
        if (empty($workflow)) {
            return back()->withErrors(['workflow' => __('Harap tentukan minimal satu approver pada susunan workflow.')])->withInput();
        }

        $fields = $request->input('fields', []);
        if (isset($fields['dynamic_fields']) && is_array($fields['dynamic_fields'])) {
            $fields['dynamic_fields'] = array_values(array_filter($fields['dynamic_fields'], function ($df) {
                return !empty($df['name']) || !empty($df['label']);
            }));
            foreach ($fields['dynamic_fields'] as $k => &$df) {
                $df['required'] = !empty($df['required']) && ($df['required'] === '1' || $df['required'] === 1 || $df['required'] === true || $df['required'] === 'true');
                $df['auto_sum'] = !empty($df['auto_sum']) && ($df['auto_sum'] === '1' || $df['auto_sum'] === 1 || $df['auto_sum'] === true || $df['auto_sum'] === 'true');
                if (($df['type'] ?? '') === 'section') {
                    if (empty($df['name'])) {
                        $df['name'] = 'sec_' . \Illuminate\Support\Str::slug($df['label'] ?? ('section_' . $k), '_');
                    }
                    $df['required'] = false;
                }
            }
            unset($df);
        }
        if (isset($fields['notify_roles']) && is_array($fields['notify_roles'])) {
            $fields['notify_roles'] = array_values(array_filter($fields['notify_roles'], fn($r) => !empty($r)));
        } else {
            $fields['notify_roles'] = [];
        }

        // Process PDF signatory settings (workflow_signers)
        $signersInput = $fields['workflow_signers'] ?? [];
        $cleanSigners = [];
        foreach ($workflow as $idx => $role) {
            $cfg = $signersInput[$idx] ?? [];
            $cleanSigners[] = [
                'show_in_pdf' => isset($cfg['show_in_pdf']) ? (bool)$cfg['show_in_pdf'] : true,
                'pdf_label' => !empty($cfg['pdf_label']) ? trim((string)$cfg['pdf_label']) : null,
                'can_edit' => !empty($cfg['can_edit']) && ($cfg['can_edit'] === '1' || $cfg['can_edit'] === 1 || $cfg['can_edit'] === true || $cfg['can_edit'] === 'true'),
            ];
        }
        $fields['workflow_signers'] = $cleanSigners;
        $syncMode = (string) ($fields['finance_sync_mode'] ?? 'none');
        $fields['finance_sync_mode'] = ($validated['approval_type'] === 'only' && in_array($syncMode, ['budget_commit', 'bpd_ledger'], true))
            ? $syncMode
            : 'none';

        // Check if workflow changed or became inactive
        $before = $this->snapshot($template);
        $oldWorkflow = array_values((array) ($template->workflow ?? []));
        $workflowChanged = $oldWorkflow !== $workflow;
        $becameInactive = $template->is_active && !($validated['is_active'] ?? true);

        $template->update([
            'name' => $validated['name'],
            'code' => $validated['code'],
            'description' => $validated['description'],
            'approval_type' => $validated['approval_type'],
            'fields' => $fields,
            'workflow' => $workflow,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        $template->refresh();
        $after = $this->snapshot($template);

        if ($workflowChanged || $becameInactive) {
            $reason = $workflowChanged ? "Sistem: Susunan approver pada template telah diubah oleh Admin." : "Sistem: Template dokumen ini telah dinonaktifkan oleh Admin.";
            $this->workflowService->autoRejectPendingDocumentsForTemplate($template->code, $reason);
        }

        AuditLog::logChanges(
            'updated',
            $template,
            $before,
            $after,
            ['_target' => "{$template->name} ({$template->code})"],
            ($workflowChanged || $becameInactive) ? ['workflow_impact' => 'auto_rejected_pending'] : []
        );

        return redirect()->route('admin.templates.index')
            ->with('success', __('Template berhasil diperbarui!'));
    }

    public function duplicate(DocumentTemplate $template)
    {
        $newTemplate = $template->replicate();
        $newTemplate->name = $template->name . ' (Salinan)';
        
        $baseCode = $template->code . '_COPY';
        $code = $baseCode;
        $counter = 1;
        while (DocumentTemplate::where('code', $code)->exists()) {
            $code = $baseCode . '_' . $counter++;
        }
        $newTemplate->code = $code;
        $newTemplate->created_by = auth()->id();
        $newTemplate->save();

        AuditLog::log('duplicated', $newTemplate, [], [
            '_target' => "{$newTemplate->name} ({$newTemplate->code})",
            'source_template' => "{$template->name} ({$template->code})",
            'name' => $newTemplate->name,
            'code' => $newTemplate->code,
            'approval_type' => $newTemplate->approval_type,
        ]);

        return redirect()->route('admin.templates.edit', $newTemplate)
            ->with('success', __('Template berhasil diduplikasi! Silakan sesuaikan konfigurasinya.'));
    }

    public function destroy(DocumentTemplate $template)
    {
        $code = $template->code;
        $oldValues = $this->snapshot($template);

        AuditLog::log('deleted', $template, $oldValues, [
            '_target' => "{$template->name} ({$code})",
            'workflow_impact' => 'auto_rejected_pending',
        ]);

        $template->delete();
        
        $this->workflowService->autoRejectPendingDocumentsForTemplate($code, "Sistem: Template dokumen ini telah dihapus oleh Admin.");

        return redirect()->route('admin.templates.index')
            ->with('success', 'Template berhasil dihapus dan dokumen terkait yang masih pending telah di-reject otomatis!');
    }
}
