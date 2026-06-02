<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>About Us - FanVote</title>
    <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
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

        /* Brand Hero */
        .brand-hero {
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 10px 0 24px;
            gap: 10px;
        }

        .brand-logo {
            width: 76px;
            height: 76px;
            border-radius: 50%;
            background: linear-gradient(135deg, #e8392a 0%, #c0281b 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 0 0 6px rgba(232,57,42,0.12), 0 8px 32px rgba(232,57,42,0.3);
        }

        .brand-logo svg {
            width: 36px;
            height: 36px;
            fill: #fff;
        }

        .brand-name {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 38px;
            letter-spacing: 0.08em;
            color: #f0f0f2;
            line-height: 1;
        }

        .brand-tagline {
            font-size: 13px;
            color: #7a7a85;
            letter-spacing: 0.04em;
            margin-top: -4px;
        }

        .brand-version {
            font-size: 11px;
            color: rgba(255,255,255,0.35);
            background: rgba(255,255,255,0.05);
            border: 1px solid rgba(255,255,255,0.07);
            border-radius: 20px;
            padding: 3px 12px;
            letter-spacing: 0.06em;
        }

        /* Mission Card */
        .mission-card {
            background: #161618;
            border: 1px solid rgba(255,255,255,0.07);
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 12px;
        }

        .card-title {
            font-weight: 600;
            font-size: 16px;
            color: #f0f0f2;
            margin-bottom: 10px;
        }

        .card-body {
            font-size: 13.5px;
            line-height: 1.65;
            color: #7a7a85;
            font-weight: 300;
        }

        /* Feature Items */
        .features-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-bottom: 12px;
        }

        .feature-item {
            display: flex;
            align-items: flex-start;
            gap: 14px;
            background: #161618;
            border: 1px solid rgba(255,255,255,0.07);
            border-radius: 14px;
            padding: 14px 16px;
        }

        .feature-icon {
            flex-shrink: 0;
            width: 42px;
            height: 42px;
            border-radius: 11px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .feature-icon svg {
            width: 20px;
            height: 20px;
            fill: none;
            stroke: #fff;
            stroke-width: 2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .icon-green  { background: linear-gradient(135deg, #27a85a, #1d8047); }
        .icon-blue   { background: linear-gradient(135deg, #3b6ef0, #2854c5); }
        .icon-red    { background: linear-gradient(135deg, #e8392a, #c0281b); }
        .icon-purple { background: linear-gradient(135deg, #8b3fe8, #6b2fba); }

        .feature-name {
            font-weight: 600;
            font-size: 14px;
            color: #f0f0f2;
            margin-bottom: 4px;
        }

        .feature-desc {
            font-size: 12.5px;
            color: #7a7a85;
            line-height: 1.5;
            font-weight: 300;
        }

        /* Contact */
        .contact-card {
            background: #161618;
            border: 1px solid rgba(255,255,255,0.07);
            border-radius: 16px;
            padding: 20px;
        }

        .contact-list {
            display: flex;
            flex-direction: column;
            gap: 0;
        }

        .contact-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 0;
        }

        .contact-item + .contact-item {
            border-top: 1px solid rgba(255,255,255,0.06);
        }

        .contact-icon {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            background: rgba(255,255,255,0.05);
            border: 1px solid rgba(255,255,255,0.07);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .contact-icon svg {
            width: 15px;
            height: 15px;
            fill: none;
            stroke: #7a7a85;
            stroke-width: 2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .contact-text {
            font-size: 13px;
            color: #7a7a85;
        }

        .contact-text a {
            color: #5b8df5;
            text-decoration: none;
        }
    </style>
</head>
<body>
<div class="page-wrapper">

    {{-- Brand Hero --}}
    <div class="brand-hero">
        <div class="brand-logo">
            <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <path d="M6 2h12v6a6 6 0 01-12 0V2z"/>
                <path d="M4 4H2a2 2 0 000 4h2"/>
                <path d="M20 4h2a2 2 0 010 4h-2"/>
                <path d="M9 16.17V18H7a2 2 0 000 4h10a2 2 0 000-4h-2v-1.83A6.02 6.02 0 0112 14a6.02 6.02 0 01-3 2.17z"/>
            </svg>
        </div>
        <div class="brand-name">FanVote</div>
        <div class="brand-tagline">Vote for Your Champions</div>
        <div class="brand-version">Version 1.0.0</div>
    </div>

    {{-- Mission --}}
    <div class="mission-card">
        <div class="card-title">Our Mission</div>
        <div class="card-body">
            FanVote is the premier platform for football fans worldwide to voice their opinions and celebrate the beautiful game. We believe that every fan's voice matters, and we're committed to creating a community where passion meets democracy.
        </div>
    </div>

    {{-- Features --}}
    <div class="features-list">

        <div class="feature-item">
            <div class="feature-icon icon-green">
                <svg viewBox="0 0 24 24"><path d="M6 2h12v6a6 6 0 01-12 0V2z"/><path d="M4 4H2a2 2 0 000 4h2M20 4h2a2 2 0 010 4h-2"/><path d="M9 16.17V18H7a2 2 0 000 4h10a2 2 0 000-4h-2v-1.83A6.02 6.02 0 0112 14a6.02 6.02 0 01-3 2.17z"/></svg>
            </div>
            <div>
                <div class="feature-name">Real-Time Voting</div>
                <div class="feature-desc">Vote for the best and worst players during live matches and see results instantly.</div>
            </div>
        </div>

        <div class="feature-item">
            <div class="feature-icon icon-blue">
                <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>
            </div>
            <div>
                <div class="feature-name">Global Community</div>
                <div class="feature-desc">Join millions of football fans from around the world sharing their passion.</div>
            </div>
        </div>

        <div class="feature-item">
            <div class="feature-icon icon-red">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 010 20M12 2a15.3 15.3 0 000 20"/></svg>
            </div>
            <div>
                <div class="feature-name">All Leagues Covered</div>
                <div class="feature-desc">From Premier League to La Liga, we cover all major football leagues and tournaments.</div>
            </div>
        </div>

        <div class="feature-item">
            <div class="feature-icon icon-purple">
                <svg viewBox="0 0 24 24"><path d="M20.84 4.61a5.5 5.5 0 00-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 00-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 000-7.78z"/></svg>
            </div>
            <div>
                <div class="feature-name">Fair &amp; Transparent</div>
                <div class="feature-desc">Every vote counts equally, with transparent statistics and real-time updates.</div>
            </div>
        </div>

    </div>

    {{-- Contact Information --}}
    <div class="contact-card">
        <div class="card-title">Contact Information</div>
        <div class="contact-list">

            <div class="contact-item">
                <div class="contact-icon">
                    <svg viewBox="0 0 24 24"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                </div>
                <div class="contact-text">Email: <a href="mailto:support@fanvote.com">support@fanvote.com</a></div>
            </div>

            <div class="contact-item">
                <div class="contact-icon">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 010 20M12 2a15.3 15.3 0 000 20"/></svg>
                </div>
                <div class="contact-text">Website: <a href="https://www.fanvote.com" target="_blank">www.fanvote.com</a></div>
            </div>

            <div class="contact-item">
                <div class="contact-icon">
                    <svg viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                </div>
                <div class="contact-text">Address: 123 Football Street, Sports City, SC 12345</div>
            </div>

        </div>
    </div>

</div>
</body>
</html>