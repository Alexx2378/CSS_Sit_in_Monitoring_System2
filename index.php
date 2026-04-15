<?php
declare(strict_types=1);
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>CCS Sit-in | Next Gen Monitoring</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&family=Space+Grotesk:wght@500;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">

  <style>
    :root {
      --glass-bg: rgba(255, 255, 255, 0.7);
      --glass-border: rgba(255, 255, 255, 0.3);
      --purple-gradient: linear-gradient(135deg, #2B124C 0%, #522B5B 100%);
      --gold-gradient: linear-gradient(135deg, #DBB109 0%, #FFD700 100%);
    }

    html, body {
      margin: 0;
      padding: 0;
      height: 100%;
      overflow: hidden;
      font-family: 'Plus Jakarta Sans', sans-serif;
      background-color: var(--bg);
    }

    /* Page Container with Snap Scrolling */
    .page-container {
      height: 100vh;
      width: 100%;
      overflow-y: auto;
      scroll-snap-type: y mandatory;
      scroll-behavior: smooth;
    }

    section {
      height: 100vh;
      width: 100%;
      scroll-snap-align: start;
      display: flex;
      align-items: center;
      justify-content: center;
      position: relative;
      overflow: hidden;
    }

    /* Navbar Modernized */
    .landing-navbar {
      position: fixed;
      top: 0;
      width: 100%;
      z-index: 1000;
      background: var(--glass-bg);
      backdrop-filter: blur(20px);
      -webkit-backdrop-filter: blur(20px);
      border-bottom: 1px solid var(--glass-border);
      padding: 1.2rem 0;
      transition: all 0.3s ease;
    }

    .nav-content {
      max-width: 1200px;
      margin: 0 auto;
      padding: 0 2rem;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .nav-brand-text {
      font-family: 'Space Grotesk', sans-serif;
      font-weight: 700;
      font-size: 1.5rem;
      color: var(--purple) !important;
      letter-spacing: -0.02em;
    }

    .nav-links-landing {
      display: flex;
      gap: 2.5rem;
      align-items: center;
      list-style: none;
    }

    .nav-links-landing a {
      text-decoration: none;
      color: var(--text-dark) !important;
      font-weight: 600;
      font-size: 0.95rem;
      transition: all 0.3s;
      position: relative;
    }

    .nav-links-landing a:after {
      content: "";
      position: absolute;
      bottom: -5px;
      left: 0;
      width: 0%;
      height: 2px;
      background: var(--gold);
      transition: 0.3s;
    }

    .nav-links-landing a:hover:after { width: 100%; }

    .btn-nav {
      background: var(--purple);
      color: #fff !important;
      padding: 10px 24px;
      border-radius: 50px;
      box-shadow: 0 4px 15px rgba(43, 18, 76, 0.2);
    }

    .btn-nav:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(43, 18, 76, 0.3); }

    /* Home Hero Page */
    .hero-wrapper {
      max-width: 1200px;
      margin: 0 auto;
      padding: 0 2rem;
      display: grid;
      grid-template-columns: 1.2fr 0.8fr;
      gap: 40px;
      align-items: center;
      z-index: 2;
    }

    .badge-pill {
      background: rgba(219, 177, 9, 0.1);
      color: #DBB109;
      padding: 6px 16px;
      border-radius: 50px;
      font-size: 0.8rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.1em;
      margin-bottom: 2rem;
      display: inline-block;
      border: 1px solid rgba(219, 177, 9, 0.2);
    }

    .hero-title {
      font-size: 4rem;
      font-family: 'Space Grotesk', sans-serif;
      font-weight: 800;
      color: var(--purple);
      line-height: 1.05;
      margin-bottom: 1.5rem;
    }

    .hero-title span { background: var(--gold-gradient); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }

    .hero-p {
      font-size: 1.15rem;
      color: var(--text-muted);
      line-height: 1.6;
      max-width: 540px;
      margin-bottom: 2.5rem;
    }

    .cta-group { display: flex; gap: 1rem; }

    .btn-main {
      padding: 18px 36px;
      border-radius: 14px;
      font-weight: 700;
      text-decoration: none;
      font-size: 1rem;
      transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    }

    .btn-purple { background: var(--purple-gradient); color: #fff; box-shadow: 0 10px 30px rgba(43, 18, 76, 0.2); }
    .btn-purple:hover { transform: translateY(-5px); box-shadow: 0 15px 40px rgba(43, 18, 76, 0.3); }

    .btn-out { border: 2px solid var(--purple); color: var(--purple); }
    .btn-out:hover { background: var(--purple); color: #fff; }

    /* About Section */
    .section-content {
      max-width: 1000px;
      text-align: center;
      padding: 0 2rem;
    }

    .section-title {
      font-size: 3rem;
      font-family: 'Space Grotesk', sans-serif;
      color: var(--purple);
      margin-bottom: 1rem;
    }

    .feature-grid {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 30px;
      margin-top: 4rem;
    }

    .feature-card {
      background: #fff;
      padding: 40px;
      border-radius: 24px;
      box-shadow: 0 10px 40px rgba(0,0,0,0.03);
      border: 1px solid var(--border);
      transition: all 0.3s;
    }

    .feature-card:hover { transform: translateY(-10px); border-color: var(--purple-light); }

    .feature-card i {
      font-size: 2.5rem;
      margin-bottom: 1.5rem;
      display: block;
      color: var(--gold);
    }

    .feature-card h3 { color: var(--purple); margin-bottom: 1rem; }
    .feature-card p { color: var(--text-muted); font-size: 0.95rem; }

    /* Decorative Elements */
    .blob {
      position: absolute;
      width: 500px;
      height: 500px;
      background: var(--purple-light);
      filter: blur(100px);
      border-radius: 50%;
      opacity: 0.1;
      z-index: 1;
    }

    .blob-1 { top: -200px; right: -200px; background: var(--gold); }
    .blob-2 { bottom: -200px; left: -200px; }

    @media (max-width: 968px) {
      .hero-wrapper { grid-template-columns: 1fr; text-align: center; }
      .hero-title { font-size: 3rem; }
      .cta-group { justify-content: center; }
      .feature-grid { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>

  <header class="landing-navbar">
    <div class="nav-content">
      <div class="nav-brand-text">CCS SIT-IN</div>
      <ul class="nav-links-landing">
        <li><a href="#home">Home</a></li>
        <li><a href="#about">About</a></li>
        <li><a href="#community">Community</a></li>
        <li><a href="login.php" style="color:var(--purple); font-weight:800;">Sign In</a></li>
        <li><a href="register.php" class="btn-nav">Get Started</a></li>
      </ul>
    </div>
  </header>

  <div class="page-container">
    <div class="blob blob-1"></div>
    <div class="blob blob-2"></div>

    <!-- HOME SECTION -->
    <section id="home">
      <div class="hero-wrapper">
        <div class="hero-info">
          <span class="badge-pill">Now Integrated with 2025 Standards</span>
          <h1 class="hero-title">Smarter Sit-ins, <span>Better Results.</span></h1>
          <p class="hero-p">The definitive monitoring system for CCS students. Track your time, manage your sessions, and master your laboratory hours with ultimate precision.</p>
          <div class="cta-group">
            <a href="register.php" class="btn-main btn-purple">Register Now <i class="fas fa-arrow-right"></i></a>
            <a href="#about" class="btn-main btn-out">View Features</a>
          </div>
        </div>
        <div class="hero-gfx">
           <!-- Placeholder for an image or SVG animation -->
           <img src="images/ccslogo.png" style="width:100%; max-width:400px; opacity:0.8; filter: drop-shadow(0 20px 40px rgba(43,18,76,0.1));" alt="CCS Logo">
        </div>
      </div>
    </section>

    <!-- ABOUT SECTION -->
    <section id="about">
      <div class="section-content">
        <header>
          <span class="badge-pill" style="margin-bottom: 1rem;">Why CCS Sit-in?</span>
          <h2 class="section-title">Designed for Excellence</h2>
          <p style="color:var(--text-muted); font-size:1.1rem;">A fully automated ecosystem to simplify lab administration.</p>
        </header>

        <div class="feature-grid">
          <div class="feature-card">
            <i class="fas fa-bolt"></i>
            <h3>Instant Check-in</h3>
            <p>Admin side search and one-tap sit-in verification for students.</p>
          </div>
          <div class="feature-card">
            <i class="fas fa-chart-line"></i>
            <h3>Live Stats</h3>
            <p>Monitor your remaining sessions and sit-in history in real-time.</p>
          </div>
          <div class="feature-card">
            <i class="fas fa-shield-halved"></i>
            <h3>Secure Records</h3>
            <p>Encrypted data handling ensuring your academic records stay private.</p>
          </div>
        </div>
      </div>
    </section>

    <!-- COMMUNITY SECTION -->
    <section id="community">
      <div class="section-content">
         <header>
          <span class="badge-pill" style="margin-bottom: 1rem;">Leaderboard & Community</span>
          <h2 class="section-title">Rise to the Top</h2>
          <p style="color:var(--text-muted); font-size:1.1rem;">Compete with peers and earn your spot on the CCS Hall of Fame.</p>
        </header>
        
        <div style="margin-top:4rem; background: var(--purple-gradient); padding: 60px; border-radius: 32px; color:#fff; text-align:left; display:flex; justify-content:space-between; align-items:center;">
          <div>
            <h2 style="font-size:2.5rem; margin-bottom:1rem; font-family:'Space Grotesk';">Ready to transform your lab experience?</h2>
            <p style="color:rgba(255,255,255,0.8); font-size:1.2rem;">Join 1000+ students already using the system.</p>
          </div>
          <a href="register.php" class="btn-main" style="background:#fff; color:var(--purple);">Create Account</a>
        </div>
      </div>
    </section>
  </div>

</body>
</html>
