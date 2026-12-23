<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        if (! $request->user()?->hasPlatformPermission('audit_logs.view')) {
            abort(403, 'Tidak berhak melihat audit log.');
        }

        $query = AuditLog::query()->with(['actor', 'impersonator'])->orderByDesc('created_at');

        if ($request->filled('subject_type')) {
            $query->where('subject_type', $request->string('subject_type'));
        }

        if ($request->filled('action')) {
            $query->where('action', $request->string('action'));
        }

        return AuditLogResource::collection($query->paginate(20));
    }
}
