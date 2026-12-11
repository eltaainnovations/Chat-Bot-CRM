<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AttachmentUploadController extends Controller
{
    public function store(Request $request)
    {
        if (!$request->hasFile('file')) {
            return response()->json(['error' => 'No file received'], 422);
        }

        $chunk    = $request->file('file');
        $dzUuid   = $request->input('dzuuid', Str::uuid());
        $dzChunk  = (int) $request->input('dzchunkindex', 0);
        $dzTotal  = (int) $request->input('dztotalchunkcount', 1);
        $origName = $request->input('dzfilename', $chunk->getClientOriginalName());
        $mime     = $request->input('dzmimetype'); // may be null — resolved properly after reassembly below

        // Use a consistent base path — never use storeAs('local') because
        // the 'local' disk root is storage/app/private/, but the path resolution
        // below uses storage_path('app/...') = storage/app/.
        // Mixing the two causes "Missing chunk N" 500 errors for every file type.
        $tmpDir     = storage_path('app/livewire-tmp/chunks/' . $dzUuid);
        $chunkFile  = $tmpDir . '/' . $dzChunk;

        if (!is_dir($tmpDir)) {
            mkdir($tmpDir, 0755, true);
        }

        // Move the uploaded chunk directly to our managed path
        $chunk->move($tmpDir, (string) $dzChunk);

        // Not all chunks received yet
        if ($dzChunk + 1 < $dzTotal) {
            return response()->json(['status' => 'chunked', 'chunk' => $dzChunk]);
        }

        // All chunks received — reassemble into livewire-tmp/
        $ext       = pathinfo($origName, PATHINFO_EXTENSION) ?: 'bin';
        $finalName = Str::uuid() . '.' . $ext;

        $livewireTmpDir = storage_path('app/livewire-tmp');
        if (!is_dir($livewireTmpDir)) {
            mkdir($livewireTmpDir, 0755, true);
        }

        $finalFullPath = $livewireTmpDir . '/' . $finalName;
        $finalPath     = 'livewire-tmp/' . $finalName;   // relative path returned to frontend

        $out = fopen($finalFullPath, 'wb');
        if ($out === false) {
            return response()->json(['error' => 'Could not create output file. Check storage permissions.'], 500);
        }

        for ($i = 0; $i < $dzTotal; $i++) {
            $chunkPath = $tmpDir . '/' . $i;
            if (!file_exists($chunkPath)) {
                fclose($out);
                return response()->json(['error' => "Missing chunk {$i}. Upload may have been interrupted."], 500);
            }
            $in = fopen($chunkPath, 'rb');
            stream_copy_to_stream($in, $out);
            fclose($in);
            unlink($chunkPath);
        }
        fclose($out);

        // ── Resolve MIME from the fully reassembled file ────────────────
        // Never trust a single chunk's content-sniffed MIME — a partial byte
        // range (especially past the first chunk) won't contain the file's
        // magic header and will misdetect or return null. Browsers also don't
        // map some formats (e.g. .rar) to any MIME type at all, so the
        // dzmimetype field sent from the frontend is often empty/null too.
        if (empty($mime)) {
            $mime = mime_content_type($finalFullPath) ?: null;
        }

        if (empty($mime)) {
            $extMimeMap = [
                'rar'  => 'application/x-rar-compressed',
                '7z'   => 'application/x-7z-compressed',
                'zip'  => 'application/zip',
                'pdf'  => 'application/pdf',
                'doc'  => 'application/msword',
                'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'xls'  => 'application/vnd.ms-excel',
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'ppt'  => 'application/vnd.ms-powerpoint',
                'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                'txt'  => 'text/plain',
            ];
            $mime = $extMimeMap[strtolower($ext)] ?? 'application/octet-stream';
        }

        // Clean up chunk directory
        foreach (glob($tmpDir . '/*') as $leftover) {
            @unlink($leftover);
        }
        @rmdir($tmpDir);

        return response()->json([
            'path' => $finalPath,
            'name' => $origName,
            'mime' => $mime,
            'size' => filesize($finalFullPath),
        ]);
    }
}