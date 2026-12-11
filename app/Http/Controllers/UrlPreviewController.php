<?php

namespace App\Http\Controllers;

use App\Helpers\UrlPreviewHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UrlPreviewController extends Controller
{
    public function preview(Request $request): JsonResponse
    {
        $url = $request->query('url');
        if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) {
            return response()->json(['error' => 'Invalid URL'], 400);
        }

        $preview = UrlPreviewHelper::getPreview($url);

        return response()->json(['preview' => $preview]);
    }
}
