<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\CurrentUser;
use EduKSX\Core\Http\ETag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;

abstract class Controller
{
    protected function me(): User
    {
        return CurrentUser::require();
    }

    /** Antwort mit Personendaten: nie zwischenspeichern; mit $model samt ETag für If-Match (API B2). */
    protected function json(mixed $data, int $status = 200, ?Model $model = null): JsonResponse
    {
        $response = new JsonResponse($data, $status, ETag::privateHeaders(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $model !== null ? ETag::withModel($response, $model) : $response;
    }

    protected function noContent(): JsonResponse
    {
        return new JsonResponse(null, 204, ETag::privateHeaders());
    }
}
