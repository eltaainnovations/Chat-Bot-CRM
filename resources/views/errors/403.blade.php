<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 - Access Denied</title>
    <!-- Favicon -->
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}?v=2">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}?v=2">
    <link rel="icon" type="image/png" href="{{ asset('images/fav.png') }}?v=2">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}?v=2">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}?v=2">
    <!-- Use Tailwind CDN to guarantee styles on the error page -->
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Outfit', sans-serif;
            background-color: #f8fafc;
            background-image: 
                radial-gradient(circle at 0% 0%, rgba(99, 102, 241, 0.15), transparent 40%),
                radial-gradient(circle at 100% 100%, rgba(236, 72, 153, 0.12), transparent 40%);
            background-attachment: fixed;
            margin: 0;
            overflow: hidden;
        }

        .ambient-orb {
            position: absolute;
            border-radius: 50%;
            filter: blur(80px);
            z-index: 0;
            animation: float 15s ease-in-out infinite alternate;
        }

        .orb-1 {
            width: 500px;
            height: 500px;
            background: linear-gradient(135deg, #a78bfa 0%, #3b82f6 100%);
            opacity: 0.15;
            top: -150px;
            left: -100px;
        }

        .orb-2 {
            width: 400px;
            height: 400px;
            background: linear-gradient(135deg, #f472b6 0%, #38bdf8 100%);
            opacity: 0.15;
            bottom: -100px;
            right: -50px;
            animation-delay: -5s;
        }

        @keyframes float {
            0% { transform: translate(0, 0) scale(1); }
            50% { transform: translate(30px, 40px) scale(1.05); }
            100% { transform: translate(-20px, 20px) scale(0.95); }
        }

        .glass-panel {
            background: rgba(255, 255, 255, 0.65);
            backdrop-filter: blur(24px);
            -webkit-backdrop-filter: blur(24px);
            border: 1px solid rgba(255, 255, 255, 0.8);
            box-shadow: 
                0 20px 40px -10px rgba(0, 0, 0, 0.05),
                0 0 0 1px rgba(255, 255, 255, 0.5) inset;
        }

        .lock-container {
            position: relative;
            display: inline-flex;
            padding: 24px;
            border-radius: 28px;
            background: linear-gradient(145deg, #ffffff, #f3f4f6);
            box-shadow: 
                20px 20px 40px #e5e7eb,
                -20px -20px 40px #ffffff;
        }

        .btn-premium {
            background: linear-gradient(135deg, #111827 0%, #374151 100%);
            box-shadow: 0 4px 15px rgba(17, 24, 39, 0.2);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .btn-premium:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(17, 24, 39, 0.3);
        }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center relative text-slate-800">

    <!-- Ambient Background -->
    <div class="ambient-orb orb-1"></div>
    <div class="ambient-orb orb-2"></div>

    <div class="relative z-10 w-full max-w-[520px] px-6 py-12">
        <div class="glass-panel rounded-[2.5rem] p-12 text-center relative overflow-hidden">
            
            <div class="relative z-20">
                <!-- Lock Icon -->
                <div class="mb-10">
                    <div class="lock-container">
                        <svg class="w-12 h-12 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                        </svg>
                    </div>
                </div>

                <!-- Text Content -->
                <h1 class="text-[56px] font-black tracking-tight text-slate-900 leading-none mb-4">403</h1>
                <h2 class="text-2xl font-bold text-slate-700 mb-5 tracking-tight">Access Restricted</h2>
                
                <p class="text-slate-500 text-[15px] mb-10 leading-relaxed max-w-sm mx-auto font-medium">
                    You don't have the required permissions to view this page. If you believe this is an error, please contact your workspace administrator.
                </p>

                <!-- Button -->
                <a href="{{ route('dashboard') }}" 
                   class="btn-premium inline-flex items-center justify-center gap-2.5 px-8 py-4 text-[15px] font-semibold text-white rounded-2xl w-full sm:w-auto">
                    <svg class="w-4 h-4 transition-transform group-hover:-translate-x-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                    </svg>
                    Return to Dashboard
                </a>
            </div>
        </div>
        
        <div class="mt-10 text-center">
            <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-white/40 border border-white/60 shadow-sm backdrop-blur-md">
                <div class="w-1.5 h-1.5 rounded-full bg-red-500 animate-pulse"></div>
                <span class="text-[11px] font-bold text-slate-500 tracking-widest uppercase">Secure Area</span>
            </div>
        </div>
    </div>

</body>
</html>
