<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class IncreaseUploadLimits
{
    public function handle(Request $request, Closure $next): Response
    {
        ini_set("upload_max_filesize", "100M");
        ini_set("post_max_size",       "110M");
        ini_set("max_execution_time",  "300");
        ini_set("max_input_time",      "300");
        ini_set("memory_limit",        "256M");

        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            if (str_contains($e->getMessage(), "UTF-8") || str_contains($e->getMessage(), "Malformed")) {
                \Illuminate\Support\Facades\Log::warning("Malformed UTF-8 caught in middleware.", [
                    "url"   => $request->fullUrl(),
                    "error" => $e->getMessage(),
                ]);
                if ($request->hasHeader("X-Livewire")) {
                    return response()->json([
                        "effects" => ["redirect" => $request->header("Referer", "/")],
                    ]);
                }
                return redirect()->back()->withErrors(["error" => "A character encoding issue was detected."]);
            }
            throw $e;
        }

        if ($response instanceof JsonResponse) {
            $response->setEncodingOptions(
                $response->getEncodingOptions() | JSON_INVALID_UTF8_SUBSTITUTE
            );
        }

        return $response;
    }
}
