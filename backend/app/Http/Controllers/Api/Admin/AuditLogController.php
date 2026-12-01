<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        return AuditLog::query()
            ->with('user:id,name,username')
            ->when($request->filled('module'), fn ($query) => $query->where('module', $request->string('module')))
            ->latest('created_at')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100));
    }
}
