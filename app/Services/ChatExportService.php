<?php

namespace App\Services;

use App\Models\Conversation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * ChatExportService
 *
 * Generates exports of CRM chat conversations in PDF, Excel, CSV, and TXT formats.
 *
 * Dependencies:
 *   composer require barryvdh/laravel-dompdf
 *   composer require phpoffice/phpspreadsheet
 *
 * Each stream* method returns a Symfony StreamedResponse (or Response for PDF),
 * suitable for returning directly from a controller action.
 */
class ChatExportService
{
    /* ─────────────────────────────────────────────────────────────
     |  PDF Export
     |──────────────────────────────────────────────────────────── */

    public function streamPdf(Collection $conversations, string $filename): \Illuminate\Http\Response
    {
        $data = $this->buildStructuredData($conversations, true);

        $pdf = Pdf::loadView('exports.chat-pdf', ['conversations' => $data])
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'defaultFont'          => 'DejaVu Sans',
                'isRemoteEnabled'      => false,
                'isHtml5ParserEnabled' => true,
                'isPhpEnabled'         => true,
                'dpi'                  => 96,
                'chroot'               => public_path(),
            ]);

        return $pdf->download($filename);
    }

    /* ─────────────────────────────────────────────────────────────
     |  Excel Export (.xlsx)
     |──────────────────────────────────────────────────────────── */

    public function streamExcel(Collection $conversations, string $filename): StreamedResponse
    {
        $data = $this->buildStructuredData($conversations);

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setTitle('Chat Export')
            ->setCreator('CRM System');

        // ── Sheet 1: Summary ──────────────────────────────────────────
        $summarySheet = $spreadsheet->getActiveSheet();
        $summarySheet->setTitle('Summary');

        $this->styleHeader($summarySheet, 'A1', 'E1', ['Contact Name', 'Phone', 'Total Messages', 'Date Started', 'Status']);

        $row = 2;
        foreach ($data as $conv) {
            $contact = $conv['contact'];
            $summarySheet->setCellValue("A{$row}", $contact['name'] ?? 'Unknown');
            $summarySheet->setCellValueExplicit(
                "B{$row}",
                (string) ($contact['phone'] ?? ''),
                \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
            );
            $summarySheet->setCellValue("C{$row}", count($conv['messages']));
            $summarySheet->setCellValue("D{$row}", $conv['started_at']);
            $summarySheet->setCellValue("E{$row}", $conv['status']);
            $row++;
        }

        // Auto-size columns
        foreach (range('A', 'E') as $col) {
            $summarySheet->getColumnDimension($col)->setAutoSize(true);
        }

        // ── Sheet per conversation (up to 20) ─────────────────────────
        foreach ($data as $idx => $conv) {
            $baseName = trim(preg_replace('/[^a-zA-Z0-9 ]/', '', (string) ($conv['contact']['name'] ?? '')));
            $sheetName = substr($baseName !== '' ? $baseName : "Conversation {$idx}", 0, 26);

            // Ensure unique sheet names (Excel max length = 31 chars)
            if ($spreadsheet->sheetNameExists($sheetName) || strtolower($sheetName) === 'summary') {
                $suffix    = '_' . ($idx + 1);
                $sheetName = substr($sheetName, 0, 31 - strlen($suffix)) . $suffix;
            }

            $sheet = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet($spreadsheet, $sheetName);
            $spreadsheet->addSheet($sheet);

            // Contact info header block
            $sheet->setCellValue('A1', 'Contact:');
            $sheet->setCellValue('B1', $conv['contact']['name'] ?? 'Unknown');
            $sheet->setCellValue('A2', 'Phone:');
            $sheet->setCellValueExplicit(
                'B2',
                (string) ($conv['contact']['phone'] ?? ''),
                \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
            );
            $sheet->setCellValue('A3', 'Status:');
            $sheet->setCellValue('B3', $conv['status']);
            $sheet->setCellValue('A4', 'Export Date:');
            $sheet->setCellValue('B4', now()->format('Y-m-d H:i:s'));

            $sheet->getStyle('A1:A4')->getFont()->setBold(true);

            // Messages table header
            $this->styleHeader($sheet, 'A6', 'F6', [
                'Time', 'Direction', 'Sender', 'Message', 'Type', 'Media',
            ]);

            $msgRow = 7;
            foreach ($conv['messages'] as $msg) {
                $sheet->fromArray([
                    $msg['timestamp'],
                    $msg['direction'],
                    $msg['sender'],
                    $msg['body'],
                    $msg['type'],
                    $msg['media_reference'] ?? '',
                ], null, "A{$msgRow}");

                // Alternate row colour
                if ($msgRow % 2 === 0) {
                    $sheet->getStyle("A{$msgRow}:F{$msgRow}")
                        ->getFill()
                        ->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setRGB('F8F9FA');
                }

                $msgRow++;
            }

            $lastMsgRow = max(7, $msgRow - 1);

            // Column widths & message text wrapping
            $sheet->getColumnDimension('A')->setWidth(20);
            $sheet->getColumnDimension('B')->setWidth(12);
            $sheet->getColumnDimension('C')->setWidth(20);
            $sheet->getColumnDimension('D')->setWidth(60);
            $sheet->getColumnDimension('E')->setWidth(12);
            $sheet->getColumnDimension('F')->setWidth(40);
            $sheet->getStyle("D7:D{$lastMsgRow}")->getAlignment()->setWrapText(true);
            $sheet->getStyle("A7:F{$lastMsgRow}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
        }

        $spreadsheet->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control'       => 'max-age=0',
        ]);
    }

    /* ─────────────────────────────────────────────────────────────
     |  CSV Export
     |──────────────────────────────────────────────────────────── */

    public function streamCsv(Collection $conversations, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($conversations) {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM for Excel compatibility
            fwrite($handle, "\xEF\xBB\xBF");

            // Header row
            fputcsv($handle, [
                'Conversation ID',
                'Contact Name',
                'Phone',
                'Status',
                'Direction',
                'Sender',
                'Message',
                'Type',
                'Media Reference',
                'Is Internal Note',
                'Timestamp',
            ]);

            $data = $this->buildStructuredData($conversations);

            foreach ($data as $conv) {
                foreach ($conv['messages'] as $msg) {
                    fputcsv($handle, [
                        $conv['id'],
                        $conv['contact']['name'] ?? 'Unknown',
                        $conv['contact']['phone'] ?? '',
                        $conv['status'],
                        $msg['direction'],
                        $msg['sender'],
                        $msg['body'],
                        $msg['type'],
                        $msg['media_reference'] ?? '',
                        $msg['is_internal'] ? 'Yes' : 'No',
                        $msg['timestamp'],
                    ]);
                }
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /* ─────────────────────────────────────────────────────────────
     |  TXT Export
     |──────────────────────────────────────────────────────────── */

    public function streamTxt(Collection $conversations, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($conversations) {
            $data = $this->buildStructuredData($conversations);

            $divider = str_repeat('─', 72);

            foreach ($data as $conv) {
                echo "╔" . str_repeat("═", 70) . "╗\n";
                echo "║  CONVERSATION #" . str_pad($conv['id'], 54) . "║\n";
                echo "╚" . str_repeat("═", 70) . "╝\n\n";

                echo "Contact : " . ($conv['contact']['name']  ?? 'Unknown') . "\n";
                echo "Phone   : " . ($conv['contact']['phone'] ?? 'N/A')     . "\n";
                echo "Status  : " . $conv['status']                          . "\n";
                echo "Started : " . $conv['started_at']                      . "\n";
                echo "Messages: " . count($conv['messages'])                 . "\n";
                echo "\n{$divider}\n\n";

                foreach ($conv['messages'] as $msg) {
                    $prefix = $msg['direction'] === 'inbound' ? '← ' : '→ ';
                    $note   = $msg['is_internal'] ? ' [Internal Note]' : '';
                    $media  = $msg['media_reference'] ? "\n   📎 Media: " . $msg['media_reference'] : '';

                    echo "[{$msg['timestamp']}] {$prefix}{$msg['sender']}{$note}\n";
                    echo "   " . wordwrap($msg['body'], 68, "\n   ", true) . $media . "\n\n";
                }

                echo "\n\n";
            }
        }, $filename, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    /* ─────────────────────────────────────────────────────────────
     |  Build a normalised data structure from Eloquent models
     |──────────────────────────────────────────────────────────── */

    public function buildStructuredData(Collection $conversations, bool $includePdfMedia = false): array
    {
        $embeddedImageCount = 0;
        $maxEmbeddedImages  = 150;

        return $conversations->map(function (Conversation $conv) use ($includePdfMedia, &$embeddedImageCount, $maxEmbeddedImages) {
            $contact     = $conv->contact;
            $displayName = $conv->is_group
                ? ($conv->group_name ?: ($contact?->name ?? 'Group Chat'))
                : ($contact?->name ?: ($contact?->phone ?? 'Unknown'));

            $messages = $conv->messages->map(function ($msg) use ($conv, $includePdfMedia, &$embeddedImageCount, $maxEmbeddedImages) {
                $meta = is_array($msg->meta_json) ? $msg->meta_json : [];

                // Determine direction (account for messages sent directly from the WhatsApp phone)
                $isOutgoing = method_exists($msg, 'isOutgoing')
                    ? $msg->isOutgoing()
                    : (!is_null($msg->sender_id) || !empty($meta['from_phone']));
                $direction = $isOutgoing ? 'outbound' : 'inbound';

                // Sender label
                $sender = match (true) {
                    !$isOutgoing && $conv->is_group
                                                => $msg->group_sender_name ?? $msg->group_sender_phone ?? ($conv->group_name ?? 'Group Member'),
                    !$isOutgoing                => $conv->contact->name ?? $conv->contact->phone ?? 'Customer',
                    $msg->sender !== null        => $msg->sender->name ?? $msg->sender->email ?? 'Agent',
                    !empty($meta['from_phone']) => 'You (WhatsApp Phone)',
                    default                      => 'System',
                };

                // Media reference
                $mediaRef = null;
                if ($msg->media_url || $msg->media_id || !empty($meta['gowa_media_path'])) {
                    $mediaRef = $msg->getPublicMediaUrl();
                    if (!$mediaRef && $msg->media_id) {
                        $mediaRef = "WhatsApp Media ID: {$msg->media_id}";
                    }
                }

                $rawType = strtolower((string) ($msg->type ?? 'text'));

                // Resolve type label
                $typeLabel = match ($rawType) {
                    'image'               => 'Image',
                    'sticker'             => 'Sticker',
                    'video'               => 'Video',
                    'audio', 'voice', 'ptt' => 'Audio',
                    'document'            => 'Document',
                    'location'            => 'Location',
                    'poll'                => 'Poll',
                    'contact', 'contacts', 'vcard' => 'Contact',
                    'template'            => 'Template',
                    default               => 'Text',
                };

                $pdfMedia = null;
                if ($includePdfMedia) {
                    $pdfMedia = $this->buildPdfMediaPayload(
                        $msg,
                        $rawType,
                        $meta,
                        $mediaRef,
                        $embeddedImageCount,
                        $maxEmbeddedImages
                    );
                }

                // Location / Poll metadata for rich PDF cards
                $location = null;
                if ($rawType === 'location' && (isset($meta['latitude']) || isset($meta['longitude']))) {
                    $location = [
                        'name'      => $meta['name'] ?? null,
                        'address'   => $meta['address'] ?? null,
                        'latitude'  => $meta['latitude'] ?? null,
                        'longitude' => $meta['longitude'] ?? null,
                    ];
                }

                $poll = null;
                if ($rawType === 'poll' && !empty($meta['question'])) {
                    $poll = [
                        'question' => $meta['question'],
                        'options'  => is_array($meta['options'] ?? null) ? $meta['options'] : [],
                    ];
                }

                return [
                    'id'              => $msg->id,
                    'direction'       => $direction,
                    'sender'          => $sender,
                    'body'            => trim((string) ($msg->body ?? '')),
                    'type'            => $typeLabel,
                    'raw_type'        => $rawType,
                    'is_internal'     => (bool) $msg->is_internal,
                    'is_deleted'      => !empty($meta['deleted']) || !empty($meta['revoked']),
                    'media_reference' => $mediaRef,
                    'media'           => $pdfMedia,
                    'location'        => $location,
                    'poll'            => $poll,
                    'status'          => strtolower((string) ($msg->status ?? '')),
                    'timestamp'       => $msg->created_at?->format('Y-m-d H:i:s') ?? '',
                    'date_key'        => $msg->created_at?->format('Y-m-d') ?? '',
                    'date_label'      => $msg->created_at?->format('F j, Y') ?? '',
                    'time_label'      => $msg->created_at?->format('g:i A') ?? '',
                ];
            })->values()->toArray();

            $tags = $contact?->tags ?? [];
            if (is_string($tags)) {
                $decoded = json_decode($tags, true);
                $tags = is_array($decoded) ? $decoded : array_filter(array_map('trim', explode(',', $tags)));
            }

            return [
                'id'         => $conv->id,
                'is_group'   => (bool) $conv->is_group,
                'status'     => $conv->status,
                'started_at' => $conv->created_at?->format('M j, Y') ?? '',
                'contact'    => [
                    'id'       => $contact?->id,
                    'name'     => $displayName,
                    'initials' => $this->extractInitials($displayName),
                    'phone'    => $contact?->phone ?? '',
                    'tags'     => is_array($tags) ? $tags : [],
                ],
                'messages'   => $messages,
            ];
        })->toArray();
    }

    /* ─────────────────────────────────────────────────────────────
     |  PDF Media Resolution & Image Embedding Helpers
     |──────────────────────────────────────────────────────────── */

    private function buildPdfMediaPayload(
        $msg,
        string $rawType,
        array $meta,
        ?string $mediaRef,
        int &$embeddedImageCount,
        int $maxEmbeddedImages
    ): ?array {
        $hasMediaType = in_array($rawType, ['image', 'sticker', 'video', 'audio', 'voice', 'ptt', 'document'], true);
        if (!$hasMediaType && !$msg->media_url && !$msg->media_id && empty($meta['gowa_media_path'])) {
            return null;
        }

        $absPath  = $this->resolveLocalMediaPath($msg->media_url);
        $fileSize = ($absPath && is_file($absPath)) ? @filesize($absPath) : null;
        $realMime = ($absPath && is_file($absPath))
            ? (@mime_content_type($absPath) ?: ($meta['mime_type'] ?? null))
            : ($meta['mime_type'] ?? null);

        // Determine display category
        $category = match (true) {
            $rawType === 'sticker'                                           => 'sticker',
            $rawType === 'image' || ($realMime && str_starts_with($realMime, 'image/')) => 'image',
            $rawType === 'video' || ($realMime && str_starts_with($realMime, 'video/')) => 'video',
            in_array($rawType, ['audio', 'voice', 'ptt'], true)
                || ($realMime && str_starts_with($realMime, 'audio/'))       => 'audio',
            default                                                          => 'document',
        };

        $ext = $this->resolveMediaExtension($msg->media_url, $meta, $realMime, $category);

        // Clean human-friendly filename
        $rawName = $meta['filename'] ?? $meta['original_name'] ?? $meta['file_name'] ?? null;
        if (!$rawName && $msg->media_url && !str_starts_with($msg->media_url, 'http')) {
            $base = basename($msg->media_url);
            if (!str_starts_with($base, 'gowa_') && !str_ends_with(strtolower($base), '.bin')) {
                $rawName = $base;
            }
        }
        if (!$rawName) {
            $prefix = match ($category) {
                'image'   => 'Image',
                'sticker' => 'Sticker',
                'video'   => 'Video',
                'audio'   => 'Voice_Audio',
                default   => 'Document',
            };
            $rawName = $prefix . '_' . $msg->id . ($ext ? '.' . strtolower($ext) : '');
        }

        $dataUri = null;
        if (($category === 'image' || $category === 'sticker') && $absPath && is_file($absPath)) {
            if ($embeddedImageCount < $maxEmbeddedImages) {
                $maxDim  = $category === 'sticker' ? 160 : 480;
                $dataUri = $this->encodeImageForPdf($absPath, (string) $realMime, $maxDim, $maxDim);
                if ($dataUri) {
                    $embeddedImageCount++;
                }
            }
        } elseif ($category === 'video') {
            $thumbPath = Storage::disk('public')->path('whatsapp-media/thumbnails/' . $msg->id . '.jpg');
            if (is_file($thumbPath) && $embeddedImageCount < $maxEmbeddedImages) {
                $dataUri = $this->encodeImageForPdf($thumbPath, 'image/jpeg', 440, 320);
                if ($dataUri) {
                    $embeddedImageCount++;
                }
            }
        }

        return [
            'category'   => $category,
            'data_uri'   => $dataUri,
            'filename'   => $rawName,
            'ext'        => strtoupper($ext ?: 'FILE'),
            'size_label' => $fileSize ? $this->formatBytes((int) $fileSize) : null,
            'mime'       => $realMime,
            'url'        => ($mediaRef && str_starts_with($mediaRef, 'http')) ? $mediaRef : null,
        ];
    }

    private function resolveLocalMediaPath(?string $mediaUrl): ?string
    {
        if (!$mediaUrl || str_starts_with($mediaUrl, 'http')) {
            return null;
        }

        $rel = ltrim($mediaUrl, '/');
        if (str_starts_with($rel, 'storage/')) {
            $rel = substr($rel, 8);
        }

        $publicDiskPath = Storage::disk('public')->path($rel);
        if (is_file($publicDiskPath)) {
            return $publicDiskPath;
        }

        $directPublicPath = public_path(ltrim($mediaUrl, '/'));
        if (is_file($directPublicPath)) {
            return $directPublicPath;
        }

        $localDiskPath = Storage::path($rel);
        if (is_file($localDiskPath)) {
            return $localDiskPath;
        }

        return null;
    }

    private function encodeImageForPdf(string $absPath, string $mime, int $maxWidth = 480, int $maxHeight = 480): ?string
    {
        if (!is_file($absPath) || !is_readable($absPath)) {
            return null;
        }

        $size = @filesize($absPath);
        if (!$size || $size > 15 * 1024 * 1024) {
            return null;
        }

        // Detect actual image type via getimagesize (works even for .bin files!)
        $imgInfo = @getimagesize($absPath);
        if ($imgInfo === false) {
            return null;
        }

        $srcW    = $imgInfo[0] ?? 0;
        $srcH    = $imgInfo[1] ?? 0;
        $imgType = $imgInfo[2] ?? 0;

        if ($srcW <= 0 || $srcH <= 0) {
            return null;
        }

        $src = match ($imgType) {
            IMAGETYPE_JPEG => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($absPath) : false,
            IMAGETYPE_PNG  => function_exists('imagecreatefrompng')  ? @imagecreatefrompng($absPath)  : false,
            IMAGETYPE_GIF  => function_exists('imagecreatefromgif')  ? @imagecreatefromgif($absPath)  : false,
            IMAGETYPE_BMP  => function_exists('imagecreatefrombmp')  ? @imagecreatefrombmp($absPath)  : false,
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absPath) : false,
            default        => false,
        };

        if (!$src) {
            return null;
        }

        // Auto-rotate JPEG based on EXIF orientation if present
        if ($imgType === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($absPath);
            $orientation = (int) ($exif['Orientation'] ?? 1);
            $rotated = match ($orientation) {
                3 => @imagerotate($src, 180, 0),
                6 => @imagerotate($src, -90, 0),
                8 => @imagerotate($src, 90, 0),
                default => false,
            };
            if ($rotated) {
                imagedestroy($src);
                $src  = $rotated;
                $srcW = imagesx($src);
                $srcH = imagesy($src);
            }
        }

        // Proportionally downscale large images so PDF stays fast and compact
        $ratio = min($maxWidth / $srcW, $maxHeight / $srcH, 1.0);
        $dstW  = max(1, (int) round($srcW * $ratio));
        $dstH  = max(1, (int) round($srcH * $ratio));

        $dst = imagecreatetruecolor($dstW, $dstH);
        if (!$dst) {
            imagedestroy($src);
            return null;
        }

        // Preserve transparency for PNG/GIF/WebP or composite on clean white for JPEG
        $outputAsPng = in_array($imgType, [IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true) && $dstW <= 260 && $dstH <= 260;

        if ($outputAsPng) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 255, 255, 255, 127);
            imagefilledrectangle($dst, 0, 0, $dstW, $dstH, $transparent);
        } else {
            $white = imagecolorallocate($dst, 255, 255, 255);
            imagefilledrectangle($dst, 0, 0, $dstW, $dstH, $white);
        }

        imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
        imagedestroy($src);

        ob_start();
        if ($outputAsPng) {
            imagepng($dst, null, 6);
            $outMime = 'image/png';
        } else {
            imagejpeg($dst, null, 80);
            $outMime = 'image/jpeg';
        }
        $bytes = ob_get_clean();
        imagedestroy($dst);

        if (!$bytes) {
            return null;
        }

        return 'data:' . $outMime . ';base64,' . base64_encode($bytes);
    }

    private function resolveMediaExtension(?string $mediaUrl, array $meta, ?string $mime, string $category): string
    {
        $filename = $meta['filename'] ?? $meta['original_name'] ?? null;
        if ($filename) {
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            if ($ext && $ext !== 'bin') {
                return $ext;
            }
        }

        if ($mediaUrl && !str_starts_with($mediaUrl, 'http')) {
            $ext = strtolower(pathinfo($mediaUrl, PATHINFO_EXTENSION));
            if ($ext && $ext !== 'bin') {
                return $ext;
            }
        }

        if ($mime) {
            $mapped = match (strtolower(explode(';', $mime)[0])) {
                'image/jpeg', 'image/jpg' => 'jpg',
                'image/png'               => 'png',
                'image/gif'               => 'gif',
                'image/webp'              => 'webp',
                'video/mp4'               => 'mp4',
                'video/quicktime'         => 'mov',
                'audio/ogg', 'audio/opus' => 'ogg',
                'audio/mpeg'              => 'mp3',
                'audio/wav'               => 'wav',
                'application/pdf'         => 'pdf',
                'application/msword'      => 'doc',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
                'application/vnd.ms-excel' => 'xls',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
                'text/csv'                => 'csv',
                'text/plain'              => 'txt',
                'application/zip'         => 'zip',
                default                   => '',
            };
            if ($mapped) {
                return $mapped;
            }
        }

        return match ($category) {
            'image'   => 'jpg',
            'sticker' => 'webp',
            'video'   => 'mp4',
            'audio'   => 'ogg',
            default   => 'file',
        };
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return round($bytes / 1048576, 2) . ' MB';
    }

    private function extractInitials(string $name): string
    {
        $clean = trim(preg_replace('/[^a-zA-Z0-9\s]/', '', $name));
        if ($clean === '') {
            return 'WA';
        }
        $parts = preg_split('/\s+/', $clean);
        if (count($parts) >= 2) {
            return strtoupper(substr($parts[0], 0, 1) . substr($parts[1], 0, 1));
        }
        return strtoupper(substr($parts[0], 0, 2));
    }

    /* ─────────────────────────────────────────────────────────────
     |  Spreadsheet helper: style a header row
     |──────────────────────────────────────────────────────────── */

    private function styleHeader(
        \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet,
        string $startCell,
        string $endCell,
        array $headers
    ): void {
        $colLetters = preg_replace('/[^A-Z]/i', '', $startCell);
        $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($colLetters);
        $row = (int) preg_replace('/[^0-9]/', '', $startCell);

        foreach ($headers as $header) {
            $cellCoord = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col) . $row;
            $sheet->setCellValue($cellCoord, $header);
            $col++;
        }

        $sheet->getStyle("{$startCell}:{$endCell}")
            ->applyFromArray([
                'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '075E54']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT],
                'borders'   => [
                    'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '064e46']],
                ],
            ]);
    }
}