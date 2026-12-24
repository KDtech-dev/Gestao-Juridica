<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ActivityLogResource;
use App\Services\ActivityLogQueryService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ActivityLogController extends Controller
{
    public function __construct(private readonly ActivityLogQueryService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            'module' => ['sometimes', 'in:users,clients,cases,appointments,publications,access_control,auth,djen,whatsapp'],
            'event' => ['sometimes', 'in:created,updated,deleted,restored,signed_in,signed_out,permissions_updated,permission_granted,permission_revoked,role_changed,invite_accepted,email_confirmed,email_changed,user_deactivated,user_reactivated,sign_in_failed,attachment_viewed,attachment_downloaded,djen_linked,whatsapp_settings_updated,whatsapp_disconnected,password_reset_by_admin'],
            'actor' => ['sometimes', 'string', 'max:255'],
            'search' => ['sometimes', 'string', 'max:255'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        return ActivityLogResource::collection(
            $this->service->list($filters, (int) ($filters['per_page'] ?? 25))
        );
    }
}
