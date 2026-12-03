<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\EltAppRights;
use Illuminate\Http\Request;

/** GET /api/v1/app-rights, /api/v1/guard/app-rights, /api/v1/admin/app-rights - what this login may use (the app hides the rest). */
class AppRightsController extends Controller
{
    public function show(Request $request)
    {
        $token = $request->attributes->get('appToken');
        $kind = $token ? $token->kindName() : 'member';
        $societyId = (int) $request->attributes->get('appSocietyId');

        return response()->json([
            'rights' => EltAppRights::forApp($societyId, $kind),
            'labels' => EltAppRights::FEATURES,
        ]);
    }
}
