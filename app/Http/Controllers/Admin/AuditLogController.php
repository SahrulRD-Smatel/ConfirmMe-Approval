<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;

class AuditLogController extends Controller
{
    private const MAX_EXPORT_ROWS = 200;

    /**
     * Build the filtered audit log query shared between web listing and PDF export.
     */
    private function buildFilteredQuery(Request $request): Builder
    {
        $driver = DB::connection()->getDriverName();
        $castType = in_array($driver, ['mysql', 'mariadb'], true) ? 'CHAR' : 'TEXT';

        return AuditLog::with('user')
            ->when($request->filled('search'), function (Builder $q) use ($request, $castType) {
                $raw = trim((string) $request->search);
                $term = '%' . $raw . '%';
                $lowerTerm = '%' . mb_strtolower($raw, 'UTF-8') . '%';
                $matchedEvents = AuditLog::matchingEventsForSearch($raw);

                $q->where(function (Builder $sub) use ($term, $lowerTerm, $castType, $matchedEvents) {
                    $sub->where('event', 'like', $term)
                        ->orWhere('ip_address', 'like', $term)
                        ->orWhere('auditable_type', 'like', $term)
                        ->orWhereRaw("CAST(auditable_id AS {$castType}) LIKE ?", [$term])
                        ->orWhereRaw("LOWER(CAST(old_values AS {$castType})) LIKE ?", [$lowerTerm])
                        ->orWhereRaw("LOWER(CAST(new_values AS {$castType})) LIKE ?", [$lowerTerm])
                        ->orWhereHas('user', function (Builder $uq) use ($term) {
                            $uq->where('name', 'like', $term)
                                ->orWhere('email', 'like', $term);
                        });

                    if (!empty($matchedEvents)) {
                        $sub->orWhereIn('event', $matchedEvents);
                    }
                });
            })
            ->when($request->filled('event'), function (Builder $q) use ($request) {
                $q->where('event', $request->event);
            })
            ->when($request->filled('user_id'), function (Builder $q) use ($request) {
                $q->where('user_id', $request->user_id);
            })
            ->when($request->filled('from_date'), function (Builder $q) use ($request) {
                $q->whereDate('created_at', '>=', $request->from_date);
            })
            ->when($request->filled('to_date'), function (Builder $q) use ($request) {
                $q->whereDate('created_at', '<=', $request->to_date);
            })
            ->latest('created_at')
            ->latest('id');
    }

    /**
     * Display a listing of audit logs.
     */
    public function index(Request $request)
    {
        $logs = $this->buildFilteredQuery($request)
            ->paginate(50)
            ->withQueryString();

        AuditLog::preloadAuditables($logs->getCollection());

        $events = AuditLog::select('event')
            ->distinct()
            ->orderBy('event')
            ->pluck('event');

        return view('admin.audit-logs.index', compact('logs', 'events'));
    }

    /**
     * Display the specified audit log.
     */
    public function show(AuditLog $auditLog)
    {
        $auditLog->load('user');

        return view('admin.audit-logs.show', compact('auditLog'));
    }

    /**
     * Export audit logs
     */
    public function export(Request $request)
    {
        $query = $this->buildFilteredQuery($request);
        $totalCount = (clone $query)->count();
        $logs = $query->limit(self::MAX_EXPORT_ROWS)->get();
        AuditLog::preloadAuditables($logs);

        $isTruncated = $totalCount > self::MAX_EXPORT_ROWS;
        $printedBy = auth()->user()?->name ?? 'System';

        // Force Indonesian locale for PDF
        app()->setLocale('id');

        $pdf = Pdf::loadView('admin.audit-logs.export', compact('logs', 'printedBy', 'totalCount', 'isTruncated'));

        return $pdf->download('audit-log-' . now()->format('Y-m-d') . '.pdf');
    }
}
