<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: -apple-system, BlinkMacSystemFont, sans-serif; background: #f5f5f5; padding: 40px 16px; }
    .card { background: #fff; border-radius: 12px; max-width: 520px; margin: 0 auto; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,.1); }
    .header { background: #075E54; padding: 28px 32px; color: #fff; }
    .header h1 { font-size: 20px; margin: 0; }
    .header p { font-size: 13px; opacity: .75; margin: 6px 0 0; }
    .body { padding: 28px 32px; }
    .body p { color: #374151; font-size: 14px; line-height: 1.6; margin: 0 0 16px; }
    .filename { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px; padding: 10px 14px; font-family: monospace; font-size: 13px; color: #1f2937; margin-bottom: 20px; }
    .btn { display: inline-block; background: #075E54; color: #fff !important; text-decoration: none; padding: 12px 28px; border-radius: 8px; font-size: 14px; font-weight: 600; }
    .note { font-size: 12px; color: #9ca3af; margin-top: 20px; }
    .footer { padding: 16px 32px; border-top: 1px solid #f3f4f6; font-size: 11px; color: #9ca3af; }
</style>
</head>
<body>
<div class="card">
    <div class="header">
        <h1>📥 Export Ready</h1>
        <p>Your chat export has been generated successfully</p>
    </div>
    <div class="body">
        <p>Hi {{ $user->name ?? $user->email }},</p>
        <p>Your chat export is ready to download:</p>
        <div class="filename">{{ $filename }}</div>
        <a href="{{ $downloadUrl }}" class="btn">Download Export</a>
        <p class="note">⏳ This link expires in 24 hours. After that, you can generate a new export from the CRM.</p>
    </div>
    <div class="footer">You received this because you requested a chat export. — CRM System</div>
</div>
</body>
</html>
