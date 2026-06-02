<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Privacy Policy - FanVote</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background-color: #0d0d0f;
            color: #f0f0f2;
            font-family: 'DM Sans', sans-serif;
            min-height: 100vh;
            max-width: 420px;
            margin: 0 auto;
        }

        .page-wrapper {
            padding: 24px 16px 40px;
        }

        /* Page Title */
        .page-title {
            font-weight: 600;
            font-size: 20px;
            color: #f0f0f2;
            text-align: center;
            margin-bottom: 20px;
        }

        /* Privacy Banner */
        .privacy-banner {
            background: rgba(232, 57, 42, 0.1);
            border: 1px solid rgba(232, 57, 42, 0.3);
            border-radius: 14px;
            padding: 16px;
            display: flex;
            align-items: flex-start;
            gap: 14px;
            margin-bottom: 14px;
        }

        .banner-icon {
            flex-shrink: 0;
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: rgba(232, 57, 42, 0.2);
            border: 1px solid rgba(232, 57, 42, 0.3);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .banner-icon svg {
            width: 20px;
            height: 20px;
            fill: none;
            stroke: #e8392a;
            stroke-width: 2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .banner-text {}

        .banner-title {
            font-weight: 600;
            font-size: 14px;
            color: #f0f0f2;
            margin-bottom: 5px;
        }

        .banner-desc {
            font-size: 13px;
            color: #e8392a;
            line-height: 1.55;
            font-weight: 300;
        }

        /* Section Cards */
        .policy-section {
            background: #161618;
            border: 1px solid rgba(255,255,255,0.07);
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 12px;
        }

        .section-title {
            font-weight: 600;
            font-size: 16px;
            color: #f0f0f2;
            margin-bottom: 8px;
        }

        .section-intro {
            font-size: 13px;
            color: #7a7a85;
            font-weight: 300;
            margin-bottom: 14px;
            line-height: 1.55;
        }

        .bullet-list {
            display: flex;
            flex-direction: column;
            gap: 9px;
        }

        .bullet-item {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            font-size: 13px;
            color: #a0a0aa;
            font-weight: 300;
            line-height: 1.5;
        }

        .bullet-dot {
            flex-shrink: 0;
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #7a7a85;
            margin-top: 6px;
        }

        .section-note {
            margin-top: 16px;
            font-size: 13px;
            font-weight: 600;
            color: #f0f0f2;
        }
    </style>
</head>
<body>
<div class="page-wrapper">

    {{-- Page Title --}}
    <div class="page-title">Privacy Policy</div>

    {{-- Privacy Banner --}}
    <div class="privacy-banner">
        <div class="banner-icon">
            <svg viewBox="0 0 24 24">
                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
            </svg>
        </div>
        <div class="banner-text">
            <div class="banner-title">Your Privacy Matters</div>
            <div class="banner-desc">At FanVote, we are committed to protecting your personal information and your right to privacy.</div>
        </div>
    </div>

    {{-- 1. Information We Collect --}}
    <div class="policy-section">
        <div class="section-title">1. Information We Collect</div>
        <div class="section-intro">We collect information that you provide directly to us, including:</div>
        <div class="bullet-list">
            <div class="bullet-item"><span class="bullet-dot"></span><span>Name and contact information (email, phone number)</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>Account credentials (username, password)</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>Favorite teams and voting preferences</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>Payment information for vote purchases</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>Device information and usage data</span></div>
        </div>
    </div>

    {{-- 2. How We Use Your Information --}}
    <div class="policy-section">
        <div class="section-title">2. How We Use Your Information</div>
        <div class="section-intro">We use the information we collect to:</div>
        <div class="bullet-list">
            <div class="bullet-item"><span class="bullet-dot"></span><span>Provide, maintain, and improve our services</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>Process your votes and transactions</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>Send you notifications about matches and voting updates</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>Personalize your experience based on your favorite teams</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>Detect and prevent fraud and abuse</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>Communicate with you about our services</span></div>
        </div>
    </div>

    {{-- 3. Information Sharing --}}
    <div class="policy-section">
        <div class="section-title">3. Information Sharing</div>
        <div class="section-intro">We may share your information with:</div>
        <div class="bullet-list">
            <div class="bullet-item"><span class="bullet-dot"></span><span>Service providers who help us operate our platform</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>Payment processors for secure transactions</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>Analytics providers to improve our services</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>Law enforcement when required by law</span></div>
        </div>
        <div class="section-note">We never sell your personal information to third parties.</div>
    </div>

</div>
</body>
</html>