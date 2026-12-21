<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\Ui;

use App\Http\Controllers\Controller;
use App\Models\OAuthClient;
use App\Models\OAuthGrant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class OAuthGrantController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $grants = OAuthGrant::query()
            ->where('user_id', $request->user()?->getAuthIdentifier())
            ->whereNull('revoked_at')
            ->orderByDesc('last_used_at')
            ->get();
        $names = OAuthClient::query()->whereIn('id', $grants->pluck('client_id'))->pluck('name', 'id');

        $data = [];
        foreach ($grants as $grant) {
            $data[] = [
                'id' => $grant->id,
                'client_name' => $names[$grant->client_id] ?? null,
                'scopes' => $grant->scopes,
                'last_used_at' => $grant->last_used_at?->toIso8601String(),
                'refresh_expires_at' => $grant->refresh_expires_at?->toIso8601String(),
            ];
        }

        return response()->json(['data' => $data]);
    }

    public function destroy(Request $request, string $grant): Response
    {
        OAuthGrant::query()
            ->where('user_id', $request->user()?->getAuthIdentifier())
            ->whereKey($grant)
            ->first()
            ?->revoke();

        return response()->noContent();
    }
}
