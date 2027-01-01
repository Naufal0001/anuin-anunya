<?php

namespace App\Http\Controllers;

use App\SchoolAccess;
use App\SecurityAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PermissionTemplateController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('permission-templates', [
            'types' => SchoolAccess::TYPES,
            'actions' => SchoolAccess::ACTIONS,
            'templates' => SchoolAccess::templates(),
            'defaults' => SchoolAccess::PERMISSION_TEMPLATES,
        ]);
    }

    public function update(Request $request, string $type): RedirectResponse
    {
        abort_unless(isset(SchoolAccess::TYPES[$type]), 404);
        abort_if($type === 'student_council', 403);
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'actions' => ['present', 'array', 'list'],
            'actions.*' => ['string', 'distinct', Rule::in(array_keys(SchoolAccess::ACTIONS))],
        ]);

        DB::table('permission_template_versions')->insert([
            'officer_type' => $type,
            'actions' => json_encode($data['actions'], JSON_THROW_ON_ERROR),
            'actor_id' => $request->user()->id,
        ]);

        SecurityAudit::record('permissions.template_updated', null, $request->user());

        return to_route('permission-templates.index');
    }
}
