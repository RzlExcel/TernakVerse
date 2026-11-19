<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>503 Maintenance &bull; TernakVerse</title>

    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">

    <!-- Google Fonts: Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <script>
        (function() {
            try {
                const storedTheme = localStorage.getItem('ternakverse_theme');
                if (storedTheme === 'dark') {
                    document.documentElement.classList.remove('light');
                    document.documentElement.classList.add('dark');
                } else if (storedTheme === 'light') {
                    document.documentElement.classList.remove('dark');
                    document.documentElement.classList.add('light');
                } else if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                    document.documentElement.classList.remove('light');
                    document.documentElement.classList.add('dark');
                }
            } catch (e) {}
        })();

        function toggleTheme() {
            const html = document.documentElement;
            const isDark = html.classList.contains('dark');
            if (isDark) {
                html.classList.remove('dark');
                html.classList.add('light');
                localStorage.setItem('ternakverse_theme', 'light');
            } else {
                html.classList.remove('light');
                html.classList.add('dark');
                localStorage.setItem('ternakverse_theme', 'dark');
            }
        }
    </script>

    <style>
        :root {
            --bg-page: #FFFFFF;
            --text-brand: #0F172A;
            --text-brand-sub: #64748B;
            --text-muted: #64748B;
            --text-heading: #0B5D3D;
            --text-body: #526071;
            --btn-bg: #0B5D3D;
            --btn-bg-hover: #084E33;
            --btn-text: #FFFFFF;
            --wave-1: #EDF9F3;
            --wave-2: #E2F4EC;
            --wave-3: #F0FDF4;
            --gear-silhouette: #D7EFE4;
            --gear-color: #1D7351;
            --screen-bg: #FFFFFF;
            --screen-border: #2C3644;
            --screen-notch: #64748B;
            --base-keyboard: #394556;
            --base-edge: #242C38;
            --trackpad-notch: #1E2530;
            --progress-bg: #E5F2EC;
            --progress-stripe-1: #1D7351;
            --progress-stripe-2: #2E8E68;
            --ground-shadow: #E8F6EF;
            --cone-body: #1D7351;
            --cone-base: #0E5038;
            --cone-stripe: #FFFFFF;
            --spark-color: #0B5D3D;
            --tech-shirt: #1D7351;
            --tech-visor: #14573D;
            --tech-skin: #F7C898;
            --tech-hair: #1E293B;
            --tech-pants: #242C38;
            --tech-shoes: #111827;
            --tech-wrench: #94A3B8;
            --tech-wrench-head: #CBD5E1;
            --tech-wrench-border: #64748B;
            --theme-toggle-bg: #F8FAFC;
            --theme-toggle-border: #E2E8F0;
            --theme-toggle-color: #64748B;
            --theme-toggle-hover: #0F172A;
        }

        html.dark {
            --bg-page: #090D16;
            --text-brand: #F8FAFC;
            --text-brand-sub: #94A3B8;
            --text-muted: #94A3B8;
            --text-heading: #00D084;
            --text-body: #CBD5E1;
            --btn-bg: #00D084;
            --btn-bg-hover: #10B981;
            --btn-text: #062117;
            --wave-1: rgba(0, 208, 132, 0.04);
            --wave-2: rgba(0, 208, 132, 0.02);
            --wave-3: rgba(0, 208, 132, 0.03);
            --gear-silhouette: rgba(0, 208, 132, 0.07);
            --gear-color: #00D084;
            --screen-bg: #111827;
            --screen-border: #1E293B;
            --screen-notch: #475569;
            --base-keyboard: #1F2937;
            --base-edge: #111827;
            --trackpad-notch: #0F172A;
            --progress-bg: #1E293B;
            --progress-stripe-1: #00D084;
            --progress-stripe-2: #10B981;
            --ground-shadow: rgba(0, 208, 132, 0.12);
            --cone-body: #059669;
            --cone-base: #044E35;
            --cone-stripe: #F1F5F9;
            --spark-color: #00D084;
            --tech-shirt: #059669;
            --tech-visor: #047857;
            --tech-skin: #FBBF24;
            --tech-hair: #0F172A;
            --tech-pants: #1E293B;
            --tech-shoes: #0A0F1D;
            --tech-wrench: #94A3B8;
            --tech-wrench-head: #CBD5E1;
            --tech-wrench-border: #475569;
            --theme-toggle-bg: #0F172A;
            --theme-toggle-border: #1E293B;
            --theme-toggle-color: #94A3B8;
            --theme-toggle-hover: #F8FAFC;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            background-color: var(--bg-page);
            color: var(--text-body);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            overflow-x: hidden;
            position: relative;
            transition: background-color 0.25s ease, color 0.25s ease;
        }

        /* Ambient Wave Backdrop */
        .bg-waves-layer {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: 0;
            overflow: hidden;
        }

        .bg-waves-svg {
            position: absolute;
            bottom: 0;
            left: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        /* Main Container */
        .page-container {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 1320px;
            margin: 0 auto;
            padding: 36px 36px;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }

        /* Top Header */
        .top-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            width: 100%;
        }

        .brand-wrapper {
            display: flex;
            align-items: center;
            gap: 14px;
            text-decoration: none;
        }

        .brand-logo-icon {
            width: 42px;
            height: 42px;
            flex-shrink: 0;
        }

        .brand-text-group {
            display: flex;
            flex-direction: column;
            line-height: 1.15;
        }

        .brand-name {
            font-size: 19px;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--text-brand);
        }

        .brand-tagline {
            font-size: 12px;
            font-weight: 500;
            color: var(--text-brand-sub);
            margin-top: 2px;
        }

        .theme-toggle-btn {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: var(--theme-toggle-bg);
            border: 1px solid var(--theme-toggle-border);
            color: var(--theme-toggle-color);
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .theme-toggle-btn:hover {
            color: var(--theme-toggle-hover);
            transform: translateY(-1px);
        }

        .theme-toggle-btn:focus-visible {
            outline: 2px solid var(--btn-bg);
            outline-offset: 2px;
        }

        .sun-icon {
            display: none;
            width: 20px;
            height: 20px;
        }

        .moon-icon {
            display: block;
            width: 20px;
            height: 20px;
        }

        html.dark .sun-icon {
            display: block;
        }

        html.dark .moon-icon {
            display: none;
        }

        /* Content Grid */
        .main-stage {
            flex: 1;
            display: grid;
            grid-template-columns: 1fr;
            gap: 40px;
            align-items: center;
            padding: 30px 0 50px 0;
        }

        @media (min-width: 1024px) {
            .main-stage {
                grid-template-columns: 0.95fr 1.05fr;
                gap: 56px;
                padding: 40px 0 70px 0;
            }
        }

        /* Left Column */
        .content-col {
            display: flex;
            flex-direction: column;
            justify-content: center;
            max-width: 520px;
        }

        .error-badge {
            font-size: 21px;
            font-weight: 600;
            color: var(--text-muted);
            margin-bottom: 8px;
            letter-spacing: -0.01em;
        }

        .hero-title {
            font-size: clamp(46px, 5.8vw, 68px);
            font-weight: 800;
            line-height: 1.06;
            letter-spacing: -0.03em;
            color: var(--text-heading);
            margin-bottom: 22px;
        }

        .hero-description {
            font-size: 17px;
            line-height: 1.65;
            color: var(--text-body);
            margin-bottom: 34px;
        }

        .scheduled-hint {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: var(--text-muted);
            margin-top: -16px;
            margin-bottom: 28px;
        }

        .scheduled-hint svg {
            width: 16px;
            height: 16px;
            color: var(--btn-bg);
        }

        .cta-container {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 22px;
        }

        .btn-primary-reload {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            background-color: var(--btn-bg);
            color: var(--btn-text);
            font-size: 16px;
            font-weight: 600;
            padding: 13px 34px;
            border-radius: 9999px;
            border: none;
            cursor: pointer;
            box-shadow: 0 4px 14px rgba(11, 93, 61, 0.2);
            transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
            min-height: 48px;
            text-decoration: none;
        }

        .btn-primary-reload:hover {
            background-color: var(--btn-bg-hover);
            transform: translateY(-2px);
            box-shadow: 0 6px 18px rgba(11, 93, 61, 0.3);
        }

        .btn-primary-reload:active {
            transform: translateY(0);
        }

        .btn-primary-reload:focus-visible {
            outline: 2px solid var(--btn-bg);
            outline-offset: 3px;
        }

        .btn-icon {
            width: 20px;
            height: 20px;
        }

        /* Right Illustration Column */
        .illustration-col {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
        }

        .illustration-wrap {
            width: 100%;
            max-width: 680px;
            height: auto;
            display: block;
        }

        /* Illustration Internal Animations */
        @keyframes spinClockwise {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        @keyframes spinCounterClockwise {
            from { transform: rotate(0deg); }
            to { transform: rotate(-360deg); }
        }

        .anim-screen-gear {
            transform-origin: 500px 268px;
            animation: spinClockwise 18s linear infinite;
        }

        .anim-bg-gear-left {
            transform-origin: 360px 240px;
            animation: spinClockwise 60s linear infinite;
        }

        .anim-bg-gear-right {
            transform-origin: 620px 160px;
            animation: spinCounterClockwise 45s linear infinite;
        }

        @media (prefers-reduced-motion: reduce) {
            .anim-screen-gear,
            .anim-bg-gear-left,
            .anim-bg-gear-right {
                animation: none;
            }
        }

        @media (max-width: 768px) {
            .page-container {
                padding: 24px 20px 40px 20px;
            }
            .main-stage {
                gap: 36px;
                padding: 20px 0 40px 0;
            }
            .hero-title {
                margin-bottom: 16px;
            }
            .hero-description {
                margin-bottom: 28px;
            }
        }
    </style>
</head>
<body>
    @php
        $governanceService = app(\App\Services\SystemGovernanceService::class);
        $displayMessage = !empty($message) ? $message : $governanceService->get('maintenance.message', "Sistem sedang dalam pemeliharaan.\nSilakan coba lagi nanti.");
        $scheduledEnd = $scheduledEnd ?? $governanceService->get('maintenance.scheduled_end', null);

        $formattedScheduledEnd = null;
        if ($scheduledEnd) {
            try {
                $parsedDate = \Carbon\Carbon::parse($scheduledEnd);
                $formattedScheduledEnd = $parsedDate->translatedFormat('l, d F Y') . ' &bull; ' . $parsedDate->format('H:i') . ' WIB';
            } catch (\Throwable $e) {
                $formattedScheduledEnd = (string) $scheduledEnd;
            }
        }
    @endphp

    <!-- Background Subtle Waves matching the reference image -->
    <div class="bg-waves-layer" aria-hidden="true">
        <svg class="bg-waves-svg" viewBox="0 0 1440 900" fill="none" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M0 640 C360 620 480 840 760 800 C980 765 1200 880 1440 840 L1440 900 L0 900 Z" fill="var(--wave-1)"/>
            <path d="M0 720 C280 700 420 860 680 840 C940 810 1180 890 1440 870 L1440 900 L0 900 Z" fill="var(--wave-2)"/>
            <path d="M850 0 C1050 60 1260 20 1440 100 L1440 0 Z" fill="var(--wave-3)"/>
        </svg>
    </div>

    <div class="page-container">
        <!-- Top Header: Logo + Brand Title + Subtle Theme Toggle -->
        <header class="top-header">
            <a href="/" class="brand-wrapper" title="TernakVerse Banyumas">
                <svg viewBox="120 250 840 580" fill="none" class="brand-logo-icon" xmlns="http://www.w3.org/2000/svg">
                    <g>
                        <path d="M407.28264 701.74147 L513.1688 541.12188 C548.40407 487.67322 608.13792 455.50602 672.15576 455.50602 L831.52907 455.50602 L618.85927 766.02893 C577.76529 826.03097 488.98208 825.30705 448.87199 764.64289 Z" fill="#00D084"/>
                        <path d="M135.12667 269.41081 L379.02425 658.59432 L512.0984 455.50602 L450.16697 358.9961 C414.34195 303.16871 352.56838 269.41081 286.23492 269.41081 Z" fill="#10B981" opacity="0.85"/>
                        <path d="M686.7368 344.62336 C686.7368 303.08462 720.41061 269.41081 761.94936 269.41081 L869.66078 269.41081 C911.19952 269.41081 944.87333 303.08462 944.87333 344.62336 C944.87333 370.76823 931.53325 393.79736 911.28838 407.27545 L887.487 447.30287 C883.47812 430.00739 873.8685 422.66092 864.42965 419.83592 L841.10685 419.83592 L761.94936 419.83592 C720.41061 419.83592 686.7368 386.16211 686.7368 344.62336 Z" fill="#059669"/>
                        <circle cx="750.24844" cy="340.0893" r="11.94826" fill="#FFFFFF" />
                        <circle cx="815.80507" cy="340.0893" r="11.94826" fill="#FFFFFF" />
                        <circle cx="881.17103" cy="340.0893" r="11.94826" fill="#FFFFFF" />
                    </g>
                </svg>
                <div class="brand-text-group">
                    <span class="brand-name">TERNAKVERSE</span>
                    <span class="brand-tagline">WebGIS Ekosistem Digital Peternakan</span>
                </div>
            </a>

            <button type="button" class="theme-toggle-btn" onclick="toggleTheme()" aria-label="Ganti Tema Tampilan" title="Ganti Tema">
                <svg class="sun-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/>
                </svg>
                <svg class="moon-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/>
                </svg>
            </button>
        </header>

        <!-- Main Stage: Two Columns matching the reference image layout -->
        <main class="main-stage">
            <!-- Left Column: Typography, Message, and Action Buttons -->
            <section class="content-col">
                <div class="error-badge">Error 503</div>
                <h1 class="hero-title">Maintenance</h1>
                <p class="hero-description">{!! nl2br(e($displayMessage)) !!}</p>

                @if($formattedScheduledEnd)
                <div class="scheduled-hint">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span>Estimasi beroperasi kembali: {!! $formattedScheduledEnd !!}</span>
                </div>
                @endif

                <div class="cta-container">
                    <button type="button" class="btn-primary-reload" onclick="window.location.reload()">
                        <svg class="btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 11a8.1 8.1 0 0 0-15.5-2m-.5-4v5h5"/>
                            <path d="M4 13a8.1 8.1 0 0 0 15.5 2m.5 4v-5h-5"/>
                        </svg>
                        <span>Coba Lagi</span>
                    </button>
                </div>
            </section>

            <!-- Right Column: Precision SVG Illustration -->
            <section class="illustration-col" aria-label="Ilustrasi Pemeliharaan Sistem">
                <div class="illustration-wrap">
                    <svg viewBox="0 0 760 600" fill="none" xmlns="http://www.w3.org/2000/svg" style="width: 100%; height: auto; display: block;">
                        <defs>
                            <!-- Progress Bar Diagonal Stripe Pattern -->
                            <pattern id="stripePattern" width="16" height="16" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
                                <rect width="8" height="16" fill="var(--progress-stripe-1)"/>
                                <rect x="8" width="8" height="16" fill="var(--progress-stripe-2)"/>
                            </pattern>
                            <clipPath id="progressBarClip">
                                <rect x="415" y="324" width="112" height="18" rx="9"/>
                            </clipPath>
                        </defs>

                        <!-- Ground Shadow Ellipse -->
                        <ellipse cx="490" cy="508" rx="260" ry="28" fill="var(--ground-shadow)"/>

                        <!-- Background Gear 1 (Left - Large Pale Mint Cogwheel) -->
                        <g class="anim-bg-gear-left" opacity="0.9">
                            <rect x="336" y="105" width="48" height="270" rx="10" fill="var(--gear-silhouette)"/>
                            <rect x="336" y="105" width="48" height="270" rx="10" fill="var(--gear-silhouette)" transform="rotate(45 360 240)"/>
                            <rect x="336" y="105" width="48" height="270" rx="10" fill="var(--gear-silhouette)" transform="rotate(90 360 240)"/>
                            <rect x="336" y="105" width="48" height="270" rx="10" fill="var(--gear-silhouette)" transform="rotate(135 360 240)"/>
                            <circle cx="360" cy="240" r="110" fill="var(--gear-silhouette)"/>
                            <circle cx="360" cy="240" r="48" fill="var(--bg-page)"/>
                        </g>

                        <!-- Background Gear 2 (Right - Medium Pale Mint Cogwheel) -->
                        <g class="anim-bg-gear-right" opacity="0.85">
                            <rect x="608" y="100" width="24" height="120" rx="5" fill="var(--gear-silhouette)"/>
                            <rect x="608" y="100" width="24" height="120" rx="5" fill="var(--gear-silhouette)" transform="rotate(45 620 160)"/>
                            <rect x="608" y="100" width="24" height="120" rx="5" fill="var(--gear-silhouette)" transform="rotate(90 620 160)"/>
                            <rect x="608" y="100" width="24" height="120" rx="5" fill="var(--gear-silhouette)" transform="rotate(135 620 160)"/>
                            <circle cx="620" cy="160" r="50" fill="var(--gear-silhouette)"/>
                            <circle cx="620" cy="160" r="22" fill="var(--bg-page)"/>
                        </g>

                        <!-- Laptop -->
                        <!-- Screen Outer Frame -->
                        <rect x="360" y="190" width="280" height="195" rx="12" fill="var(--screen-border)"/>
                        <!-- Screen Top Camera -->
                        <circle cx="500" cy="198" r="2.5" fill="var(--screen-notch)"/>
                        <!-- Inner Screen Display Surface -->
                        <rect x="372" y="204" width="256" height="166" rx="4" fill="var(--screen-bg)"/>

                        <!-- Screen Centered Green Gear -->
                        <g class="anim-screen-gear">
                            <rect x="492" y="228" width="16" height="80" rx="3.5" fill="var(--gear-color)"/>
                            <rect x="492" y="228" width="16" height="80" rx="3.5" fill="var(--gear-color)" transform="rotate(45 500 268)"/>
                            <rect x="492" y="228" width="16" height="80" rx="3.5" fill="var(--gear-color)" transform="rotate(90 500 268)"/>
                            <rect x="492" y="228" width="16" height="80" rx="3.5" fill="var(--gear-color)" transform="rotate(135 500 268)"/>
                            <circle cx="500" cy="268" r="32" fill="var(--gear-color)"/>
                            <circle cx="500" cy="268" r="14" fill="var(--screen-bg)"/>
                        </g>

                        <!-- Screen Progress Bar Underneath Gear -->
                        <!-- Progress Bar Track -->
                        <rect x="415" y="324" width="170" height="18" rx="9" fill="var(--progress-bg)"/>
                        <!-- Progress Bar Filled Diagonal Stripes -->
                        <rect x="415" y="324" width="112" height="18" rx="9" fill="url(#stripePattern)" clip-path="url(#progressBarClip)"/>

                        <!-- Laptop Keyboard Base (Trapezoid & Edge) -->
                        <path d="M335 385 L665 385 L675 405 L325 405 Z" fill="var(--base-keyboard)"/>
                        <rect x="325" y="405" width="350" height="8" rx="3" fill="var(--base-edge)"/>
                        <rect x="475" y="405" width="50" height="4" rx="2" fill="var(--trackpad-notch)"/>

                        <!-- Sparkles / Accent Marks (Top Right of Laptop) -->
                        <line x1="662" y1="202" x2="656" y2="185" stroke="var(--spark-color)" stroke-width="3.5" stroke-linecap="round"/>
                        <line x1="673" y1="210" x2="688" y2="200" stroke="var(--spark-color)" stroke-width="3.5" stroke-linecap="round"/>

                        <!-- Maintenance Technician (Standing in front left) -->
                        <!-- Legs & Trousers -->
                        <path d="M334 380 L372 380 L370 415 L336 415 Z" fill="var(--tech-pants)"/>
                        <rect x="337" y="412" width="16" height="84" rx="4" fill="var(--tech-pants)"/>
                        <rect x="355" y="412" width="16" height="84" rx="4" fill="var(--tech-pants)"/>
                        <!-- Shoes -->
                        <rect x="333" y="494" width="22" height="12" rx="4" fill="var(--tech-shoes)"/>
                        <rect x="353" y="494" width="22" height="12" rx="4" fill="var(--tech-shoes)"/>

                        <!-- Left Arm (Resting at side) -->
                        <path d="M330 314 L324 350 L333 352 L340 318 Z" fill="var(--tech-shirt)"/>
                        <path d="M324 350 L323 365 C323 370 330 370 331 365 L333 352 Z" fill="var(--tech-skin)"/>

                        <!-- Torso (Green T-Shirt) -->
                        <path d="M328 312 C334 308 372 308 378 312 L372 382 C370 384 336 384 334 382 Z" fill="var(--tech-shirt)"/>

                        <!-- Miniature White Veta Logo on Back of T-Shirt -->
                        <g transform="translate(344, 324) scale(0.024)">
                            <path d="M407.28264 701.74147 L513.1688 541.12188 C548.40407 487.67322 608.13792 455.50602 672.15576 455.50602 L831.52907 455.50602 L618.85927 766.02893 C577.76529 826.03097 488.98208 825.30705 448.87199 764.64289 Z" fill="#FFFFFF"/>
                            <path d="M135.12667 269.41081 L379.02425 658.59432 L512.0984 455.50602 L450.16697 358.9961 C414.34195 303.16871 352.56838 269.41081 286.23492 269.41081 Z" fill="#FFFFFF" opacity="0.95"/>
                            <path d="M686.7368 344.62336 C686.7368 303.08462 720.41061 269.41081 761.94936 269.41081 L869.66078 269.41081 C911.19952 269.41081 944.87333 303.08462 944.87333 344.62336 C944.87333 370.76823 931.53325 393.79736 911.28838 407.27545 L887.487 447.30287 C883.47812 430.00739 873.8685 422.66092 864.42965 419.83592 L841.10685 419.83592 L761.94936 419.83592 C720.41061 419.83592 686.7368 386.16211 686.7368 344.62336 Z" fill="#FFFFFF"/>
                            <circle cx="750.24844" cy="340.0893" r="11.94826" fill="var(--tech-shirt)" />
                            <circle cx="815.80507" cy="340.0893" r="11.94826" fill="var(--tech-shirt)" />
                            <circle cx="881.17103" cy="340.0893" r="11.94826" fill="var(--tech-shirt)" />
                        </g>

                        <!-- Right Arm Raised Holding Wrench -->
                        <path d="M374 314 L392 342 L383 346 L368 320 Z" fill="var(--tech-shirt)"/>
                        <path d="M385 344 L404 336 L407 344 L388 350 Z" fill="var(--tech-skin)"/>
                        <circle cx="405" cy="340" r="7" fill="var(--tech-skin)"/>

                        <!-- Silver Wrench -->
                        <g transform="translate(405, 340) rotate(-32)">
                            <rect x="-4" y="-45" width="8" height="58" rx="2" fill="var(--tech-wrench)" stroke="var(--tech-wrench-border)" stroke-width="1"/>
                            <path d="M-9 -45 C-11 -52 -5 -59 2 -59 C9 -59 13 -52 11 -45 L7 -45 C7 -48 4 -52 1 -52 C-2 -52 -5 -48 -5 -45 Z" fill="var(--tech-wrench-head)" stroke="var(--tech-wrench-border)" stroke-width="1.2"/>
                            <circle cx="0" cy="15" r="6" fill="var(--tech-wrench-head)" stroke="var(--tech-wrench-border)" stroke-width="1"/>
                            <circle cx="0" cy="15" r="3" fill="var(--tech-pants)"/>
                        </g>

                        <!-- Neck & Hair -->
                        <rect x="345" y="300" width="14" height="15" rx="3" fill="var(--tech-skin)"/>
                        <path d="M336 292 C334 302 342 305 352 305 C356 305 362 302 364 294 Z" fill="var(--tech-hair)"/>

                        <!-- Cap -->
                        <path d="M335 292 C335 272 368 272 368 292 Z" fill="var(--tech-shirt)"/>
                        <path d="M360 290 L378 290 C378 292 372 296 360 296 Z" fill="var(--tech-visor)"/>

                        <!-- Traffic / Safety Cone (Right of laptop) -->
                        <rect x="628" y="500" width="64" height="10" rx="3" fill="var(--cone-base)"/>
                        <rect x="656" y="416" width="8" height="6" rx="2" fill="var(--cone-body)"/>
                        <path d="M656 420 L664 420 L684 500 L636 500 Z" fill="var(--cone-body)"/>
                        <path d="M641 476 L679 476 L682 491 L638 491 Z" fill="var(--cone-stripe)"/>
                        <path d="M646 448 L674 448 L677 463 L643 463 Z" fill="var(--cone-stripe)"/>
                    </svg>
                </div>
            </section>
        </main>
    </div>
</body>
</html>
