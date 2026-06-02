<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Terms & Conditions - FanVote</title>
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

        /* Banner */
        .terms-banner {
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
            line-height: 1.55;
        }

        .section-intro.has-bullets {
            margin-bottom: 14px;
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
    </style>
</head>
<body>
<div class="page-wrapper">

    {{-- Page Title --}}
    <div class="page-title">Terms &amp; Conditions</div>

    {{-- Banner --}}
    <div class="terms-banner">
        <div class="banner-icon">
            <svg viewBox="0 0 24 24">
                <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/>
                <polyline points="14 2 14 8 20 8"/>
                <line x1="16" y1="13" x2="8" y2="13"/>
                <line x1="16" y1="17" x2="8" y2="17"/>
                <polyline points="10 9 9 9 8 9"/>
            </svg>
        </div>
        <div>
            <div class="banner-title">Terms of Service</div>
            <div class="banner-desc">Please read these terms carefully before using FanVote. By accessing or using our service, you agree to be bound by these terms.</div>
        </div>
    </div>

    {{-- 1. Acceptance of Terms --}}
    <div class="policy-section">
        <div class="section-title">1. Acceptance of Terms</div>
        <div class="section-intro">By creating an account or using FanVote, you agree to these Terms and Conditions. If you do not agree to these terms, please do not use our service.</div>
    </div>

    {{-- 2. Account Registration --}}
    <div class="policy-section">
        <div class="section-title">2. Account Registration</div>
        <div class="section-intro has-bullets">To use FanVote, you must:</div>
        <div class="bullet-list">
            <div class="bullet-item"><span class="bullet-dot"></span><span>Be at least 13 years of age</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>Provide accurate and complete registration information</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>Maintain the security of your account credentials</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>Notify us immediately of any unauthorized access</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>Accept responsibility for all activities under your account</span></div>
        </div>
    </div>

    {{-- 3. Voting System --}}
    <div class="policy-section">
        <div class="section-title">3. Voting System</div>
        <div class="section-intro has-bullets">Our voting system operates under the following rules:</div>
        <div class="bullet-list">
            <div class="bullet-item"><span class="bullet-dot"></span><span>Each vote requires one (1) vote credit from your balance</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>Votes are final and cannot be changed once submitted</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>Vote manipulation or fraud is strictly prohibited</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>We reserve the right to invalidate suspicious voting activity</span></div>
            <div class="bullet-item"><span class="bullet-dot"></span><span>Vote results are displayed in real-time and are publicly visible</span></div>
        </div>
    </div>

</div>
</body>
</html>