<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\AuditService;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function __construct(private AuditService $audit)
    {
    }

    public function index(Request $request)
    {
        $logs = AuditLog::with('actor')
            ->when($request->query('action'), fn ($q, $action) => $q->where('action', 'like', '%'.$action.'%'))
            ->when($request->query('role'), fn ($q, $role) => $q->where('actor_role', $role))
            ->when($request->query('from'), fn ($q, $from) => $q->whereDate('created_at', '>=', $from))
            ->when($request->query('to'), fn ($q, $to) => $q->whereDate('created_at', '<=', $to))
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $chain = $this->audit->verifyChain();

        return view('supervisor.audit', compact('logs', 'chain'));
    }

    public function csv(Request $request)
    {
        $logs = AuditLog::with('actor')
            ->when($request->query('from'), fn ($q, $from) => $q->whereDate('created_at', '>=', $from))
            ->when($request->query('to'), fn ($q, $to) => $q->whereDate('created_at', '<=', $to))
            ->orderBy('id')
            ->get();

        $csv = $this->audit->toSignedCsv($logs);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="audit-'.now()->toDateString().'.csv"',
        ]);
    }

    /**
     * Verify the HMAC signature of a signed audit CSV export.
     */
    public function verifyCsv(Request $request)
    {
        $content = null;

        if ($request->hasFile('file')) {
            $content = file_get_contents($request->file('file')->getRealPath());
        } elseif ($request->filled('csv')) {
            $content = (string) $request->input('csv');
        }

        if ($content === null || $content === '') {
            return response()->json(['valid' => false, 'message' => 'No CSV content provided.'], 422);
        }

        $marker = "\n# signature: ";
        $pos = strpos($content, $marker);

        if ($pos === false) {
            return response()->json(['valid' => false, 'message' => 'No signature marker found.']);
        }

        $body = substr($content, 0, $pos);
        $rest = substr($content, $pos + strlen($marker));
        $signature = trim(strtok($rest, "\n"));

        if ($signature === '') {
            return response()->json(['valid' => false, 'message' => 'Empty signature.']);
        }

        $expected = hash_hmac('sha256', $body, (string) config('app.key'));
        $valid = hash_equals($expected, $signature);

        return response()->json([
            'valid' => $valid,
            'message' => $valid ? 'Signature verified.' : 'Signature mismatch: the export may have been tampered with.',
        ]);
    }
}
