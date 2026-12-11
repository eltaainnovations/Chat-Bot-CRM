<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Welcome to the Team</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background-color: #f3f4f6;
            margin: 0;
            padding: 0;
            -webkit-font-smoothing: antialiased;
        }
        .wrapper {
            width: 100%;
            background-color: #f3f4f6;
            background-image: linear-gradient(135deg, #e0e7ff 0%, #d1fae5 100%);
            padding: 40px 20px;
        }
        .container {
            max-width: 600px;
            margin: 0 auto;
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.5);
            border-radius: 24px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.08);
            overflow: hidden;
        }
        .header {
            background: linear-gradient(135deg, #00A884 0%, #059669 100%);
            padding: 32px;
            text-align: center;
        }
        .header h1 {
            color: #ffffff;
            font-size: 24px;
            margin: 0;
            font-weight: 600;
        }
        .content {
            padding: 40px 32px;
            color: #374151;
            line-height: 1.6;
        }
        .content h2 {
            color: #111827;
            font-size: 20px;
            margin-top: 0;
        }
        .credentials {
            background: rgba(255, 255, 255, 0.9);
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: 24px;
            margin: 24px 0;
        }
        .credentials p {
            margin: 8px 0;
            font-size: 15px;
        }
        .credentials strong {
            color: #4b5563;
            display: inline-block;
            width: 80px;
        }
        .code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            background: #f3f4f6;
            padding: 4px 8px;
            border-radius: 6px;
            color: #111827;
            font-size: 14px;
        }
        .button-container {
            text-align: center;
            margin: 32px 0 16px;
        }
        .button {
            display: inline-block;
            background: linear-gradient(135deg, #00A884 0%, #059669 100%);
            color: #ffffff;
            text-decoration: none;
            padding: 14px 32px;
            border-radius: 100px;
            font-weight: 600;
            font-size: 16px;
            box-shadow: 0 4px 12px rgba(0, 168, 132, 0.3);
            transition: all 0.3s ease;
        }
        .footer {
            text-align: center;
            padding: 24px 32px;
            background: rgba(249, 250, 251, 0.5);
            border-top: 1px solid rgba(229, 231, 235, 0.5);
            color: #6b7280;
            font-size: 13px;
        }
    </style>
</head>
<body>
    <div class="wrapper">
        <div class="container">
            <div class="header">
                <h1>Welcome to the Team! 👋</h1>
            </div>
            <div class="content">
                <h2>Hi {{ $user->name }},</h2>
                <p>Your superadmin has just added you to the workspace. You can now log in and access your team's WhatsApp CRM.</p>
                
                <div class="credentials">
                    <p><strong>Email:</strong> <span class="code">{{ $user->email }}</span></p>
                    <p><strong>Password:</strong> <span class="code">{{ $password }}</span></p>
                </div>

                <p>Please log in using the button below. We strongly recommend changing your password after your first login.</p>

                <div class="button-container">
                    <a href="{{ $loginUrl }}" class="button">Log In to CRM</a>
                </div>
            </div>
            <div class="footer">
                <p>This is an automated message. Please do not reply directly to this email.</p>
                <p>&copy; {{ date('Y') }} WhatsApp CRM. All rights reserved.</p>
            </div>
        </div>
    </div>
</body>
</html>
