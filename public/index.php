<?php
declare(strict_types=1);

/**
 * Veltron Digital — public entry point.
 * Keep the document root pointed at /public. Never place secrets or storage here.
 */
require_once dirname(__DIR__) . '/app/Support/Env.php';
\Veltron\Support\Env::load(dirname(__DIR__) . '/.env');

$env = getenv('APP_ENV') ?: 'production';
$debug = filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOL);

ini_set('display_errors', $debug && $env !== 'production' ? '1' : '0');
ini_set('log_errors', '1');

$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    session_name('veltron_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; style-src 'self' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data:; script-src 'self'; connect-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rtrim($path, '/') ?: '/';

// Authentication routes use the database-backed controller. Public marketing pages
// remain available if database credentials have not yet been configured.
if (in_array($path, ['/register','/login','/logout','/verify-email','/forgot-password','/reset-password','/dashboard'], true)) {
    try {
        require_once dirname(__DIR__) . '/app/Database/Connection.php';
        require_once dirname(__DIR__) . '/app/Security/Csrf.php';
        require_once dirname(__DIR__) . '/app/Auth/Mailer.php';
        require_once dirname(__DIR__) . '/app/Auth/AuthController.php';
        $auth = new \Veltron\Auth\AuthController(
            \Veltron\Database\Connection::fromEnvironment(),
            new \Veltron\Auth\Mailer()
        );
        if ($auth->handle($path, $_SERVER['REQUEST_METHOD'] ?? 'GET')) exit;
    } catch (Throwable $exception) {
        error_log('Veltron authentication unavailable: ' . $exception->getMessage());
        http_response_code(503);
        echo 'Account services are temporarily unavailable. Please try again later.';
        exit;
    }
}

if ($path === '/admin') {
    try {
        require_once dirname(__DIR__) . '/app/Database/Connection.php';
        require_once dirname(__DIR__) . '/app/Security/Csrf.php';
        require_once dirname(__DIR__) . '/app/Admin/AdminController.php';
        $admin = new \Veltron\Admin\AdminController(\Veltron\Database\Connection::fromEnvironment());
        $admin->handle($_SERVER['REQUEST_METHOD'] ?? 'GET');
    } catch (Throwable $exception) {
        error_log('Veltron administration module unavailable: ' . $exception->getMessage());
        http_response_code(503);
        echo 'Administration is temporarily unavailable.';
    }
    exit;
}

if ($path === '/notifications') {
    try {
        require_once dirname(__DIR__) . '/app/Database/Connection.php';
        require_once dirname(__DIR__) . '/app/Security/Csrf.php';
        require_once dirname(__DIR__) . '/app/Notifications/NotificationsController.php';
        $notifications = new \Veltron\Notifications\NotificationsController(\Veltron\Database\Connection::fromEnvironment());
        $notifications->handle($_SERVER['REQUEST_METHOD'] ?? 'GET');
    } catch (Throwable $exception) {
        error_log('Veltron notifications module unavailable: ' . $exception->getMessage());
        http_response_code(503);
        echo 'Notifications are temporarily unavailable.';
    }
    exit;
}

if ($path === '/support') {
    try {
        require_once dirname(__DIR__) . '/app/Database/Connection.php';
        require_once dirname(__DIR__) . '/app/Security/Csrf.php';
        require_once dirname(__DIR__) . '/app/Support/SupportController.php';
        $support = new \Veltron\Support\SupportController(\Veltron\Database\Connection::fromEnvironment());
        $support->handle($_SERVER['REQUEST_METHOD'] ?? 'GET');
    } catch (Throwable $exception) {
        error_log('Veltron support module unavailable: ' . $exception->getMessage());
        http_response_code(503);
        echo 'Customer support is temporarily unavailable.';
    }
    exit;
}

if ($path === '/savings') {
    try {
        require_once dirname(__DIR__) . '/app/Database/Connection.php';
        require_once dirname(__DIR__) . '/app/Security/Csrf.php';
        require_once dirname(__DIR__) . '/app/Savings/SavingsController.php';
        $savings = new \Veltron\Savings\SavingsController(\Veltron\Database\Connection::fromEnvironment());
        $savings->handle($_SERVER['REQUEST_METHOD'] ?? 'GET');
    } catch (Throwable $exception) {
        error_log('Veltron savings module unavailable: ' . $exception->getMessage());
        http_response_code(503);
        echo 'Savings goals are temporarily unavailable.';
    }
    exit;
}

if ($path === '/portfolio') {
    try {
        require_once dirname(__DIR__) . '/app/Database/Connection.php';
        require_once dirname(__DIR__) . '/app/Security/Csrf.php';
        require_once dirname(__DIR__) . '/app/Portfolio/PortfolioController.php';
        $portfolio = new \Veltron\Portfolio\PortfolioController(\Veltron\Database\Connection::fromEnvironment());
        $portfolio->handle($_SERVER['REQUEST_METHOD'] ?? 'GET');
    } catch (Throwable $exception) {
        error_log('Veltron portfolio module unavailable: ' . $exception->getMessage());
        http_response_code(503);
        echo 'Portfolio records are temporarily unavailable.';
    }
    exit;
}

if ($path === '/finance') {
    try {
        require_once dirname(__DIR__) . '/app/Database/Connection.php';
        require_once dirname(__DIR__) . '/app/Security/Csrf.php';
        require_once dirname(__DIR__) . '/app/Finance/FinanceController.php';
        $finance = new \Veltron\Finance\FinanceController(\Veltron\Database\Connection::fromEnvironment());
        $finance->handle($_SERVER['REQUEST_METHOD'] ?? 'GET');
    } catch (Throwable $exception) {
        error_log('Veltron finance module unavailable: ' . $exception->getMessage());
        http_response_code(503);
        echo 'Finance records are temporarily unavailable.';
    }
    exit;
}

$pages = [
    '/' => ['title' => 'Your digital world, unified', 'active' => 'home'],
    '/about' => ['title' => 'About Veltron Digital', 'active' => 'about'],
    '/services' => ['title' => 'Digital services', 'active' => 'services'],
    '/pricing' => ['title' => 'Plans built around your goals', 'active' => 'pricing'],
    '/contact' => ['title' => 'Talk to our team', 'active' => 'contact'],
    '/help' => ['title' => 'How can we help?', 'active' => 'help'],
    '/terms' => ['title' => 'Terms of service', 'active' => 'terms'],
    '/privacy' => ['title' => 'Privacy policy', 'active' => 'privacy'],
];

if (!isset($pages[$path])) {
    http_response_code(404);
    $page = ['title' => 'Page not found', 'active' => ''];
} else {
    $page = $pages[$path];
}

function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$nav = [
    'about' => ['About', '/about'],
    'services' => ['Services', '/services'],
    'pricing' => ['Plans', '/pricing'],
    'help' => ['Help', '/help'],
    'contact' => ['Contact', '/contact'],
];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Veltron Digital brings digital services, money management and business tools together in one secure platform.">
  <meta name="theme-color" content="#101b35">
  <title><?= e($page['title']) ?> · Veltron Digital</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/app.css">
  <script defer src="/assets/js/app.js"></script>
</head>
<body>
<header class="site-header">
  <div class="container nav-wrap">
    <a class="brand" href="/" aria-label="Veltron Digital home">
      <span class="brand-mark">V<span>.</span></span>
      <span class="brand-name">VELTRON<span>DIGITAL</span></span>
    </a>
    <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="primary-nav" aria-label="Open navigation"><span></span><span></span><span></span></button>
    <nav class="nav-links" id="primary-nav" aria-label="Main navigation">
      <?php foreach ($nav as $key => [$label, $href]): ?>
        <a href="<?= e($href) ?>"<?= $page['active'] === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
      <a class="nav-login" href="/login">Log in</a>
      <a class="button button-small" href="/register">Get started <span aria-hidden="true">↗</span></a>
    </nav>
  </div>
</header>

<main>
<?php if ($path === '/' || http_response_code() === 404): ?>
  <section class="hero">
    <div class="hero-glow glow-one"></div><div class="hero-glow glow-two"></div>
    <div class="container hero-grid">
      <div class="hero-copy">
        <div class="eyebrow"><span class="pulse"></span> ONE PLATFORM. MORE POSSIBILITIES.</div>
        <h1>Your digital world.<br><span>One powerful</span><br>platform.</h1>
        <p class="hero-lead">Bring everyday digital services, smarter money management and the tools to grow your business into one beautifully connected experience.</p>
        <div class="hero-actions">
          <a class="button" href="/register">Explore Veltron <span aria-hidden="true">↗</span></a>
          <a class="button button-ghost" href="/services">Discover the platform</a>
        </div>
        <div class="trust-row"><div class="avatar-stack"><i>V</i><i>D</i><i>+</i></div><span>Built for your next move</span><span class="trust-divider"></span><span class="secure-label">⌑ Security-minded by design</span></div>
      </div>
      <div class="hero-visual" aria-label="Illustration of the Veltron digital platform">
        <div class="orbit orbit-a"></div><div class="orbit orbit-b"></div>
        <div class="dashboard-card">
          <div class="dash-top"><div><span class="mini-label">YOUR VELTRON SPACE</span><strong>Everything, in sync.</strong></div><span class="live-dot">●</span></div>
          <div class="balance-panel"><span>Financial overview</span><strong>Stay in control.</strong><div class="balance-line"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></div><small>One clear view of your activity</small></div>
          <div class="quick-grid"><div class="quick-tile"><b class="tile-icon blue">↗</b><span>Digital services</span><strong>Discover</strong></div><div class="quick-tile"><b class="tile-icon cyan">◈</b><span>Money tools</span><strong>Organise</strong></div><div class="quick-tile"><b class="tile-icon violet">⌁</b><span>Market insights</span><strong>Explore</strong></div><div class="quick-tile"><b class="tile-icon green">▦</b><span>Business hub</span><strong>Grow</strong></div></div>
          <div class="dash-footer"><span><i></i> Your workspace, your way</span><span>VELTRON / 01</span></div>
        </div>
        <div class="float-chip chip-top"><span>✦</span> Connected by design</div>
        <div class="float-chip chip-bottom"><span>◉</span> One smarter workspace</div>
      </div>
    </div>
    <div class="container hero-bottom"><span>DESIGNED FOR THE WAY YOU MOVE</span><div><i></i> Digital services <i></i> Financial clarity <i></i> Business tools</div></div>
  </section>
  <section class="section intro-section"><div class="container intro-grid"><div><span class="section-kicker">THE VELTRON DIFFERENCE</span><h2>Less switching.<br><span>More doing.</span></h2></div><div><p class="section-lead">Your digital life shouldn't feel like a dozen disconnected tabs. Veltron is being built around one simple idea: bring useful services and practical tools together, so you can spend less time managing platforms and more time moving forward.</p><a class="text-link" href="/about">Get to know Veltron <span>→</span></a></div></div></section>
  <section class="section feature-section"><div class="container"><div class="section-heading"><div><span class="section-kicker">A CONNECTED ECOSYSTEM</span><h2>Everything you need.<br><span>Thoughtfully connected.</span></h2></div><p>Start with what matters today. Expand into more powerful tools as your needs grow.</p></div>
    <div class="feature-grid">
      <article class="feature-card feature-large"><div class="feature-icon icon-blue">↗</div><span class="card-index">01 / SERVICES</span><h3>Digital services,<br>made simpler.</h3><p>Discover available digital products and services from one organised marketplace, with clear details and order tracking.</p><a href="/services" class="text-link">Explore services →</a><div class="abstract-lines"><i></i><i></i><i></i><i></i></div></article>
      <article class="feature-card"><div class="feature-icon icon-cyan">◈</div><span class="card-index">02 / FINANCES</span><h3>A clearer view<br>of your money.</h3><p>Bring spending records, financial summaries and personal goals into focus.</p><span class="feature-note">Financial tools</span></article>
      <article class="feature-card"><div class="feature-icon icon-violet">⌁</div><span class="card-index">03 / INSIGHTS</span><h3>See the bigger<br>picture.</h3><p>Explore market information and keep track of assets you choose to record.</p><span class="feature-note">Market insights</span></article>
      <article class="feature-card"><div class="feature-icon icon-green">▦</div><span class="card-index">04 / BUSINESS</span><h3>Tools for your<br>next chapter.</h3><p>Make room for business reporting, useful analytics and connected workflows.</p><span class="feature-note">Business workspace</span></article>
    </div>
  </div></section>
  <section class="section dark-section"><div class="container dark-grid"><div><span class="section-kicker">BUILT WITH CARE</span><h2>Trust is not a feature.<br><span>It's the foundation.</span></h2><p class="section-lead">From account protection to careful transaction design, Veltron is being architected with privacy, transparency and financial integrity at its core.</p><a class="button button-light" href="/about">Our approach <span>↗</span></a></div><div class="principles"><div><b>01</b><span><strong>Privacy first</strong><small>Your account data deserves thoughtful protection.</small></span><i>↗</i></div><div><b>02</b><span><strong>Clear by design</strong><small>Understand activity, status and next steps.</small></span><i>↗</i></div><div><b>03</b><span><strong>Built to evolve</strong><small>A modular foundation for services yet to come.</small></span><i>↗</i></div></div></div></section>
  <section class="section cta-section"><div class="container cta-card"><div><span class="section-kicker">YOUR NEXT MOVE STARTS HERE</span><h2>Make your digital world<br><span>work better together.</span></h2><p>Get ready for a more connected way to manage your digital life.</p></div><a class="button" href="/register">Get started <span>↗</span></a><div class="cta-orb"></div></div></section>
<?php else: ?>
  <section class="inner-hero"><div class="container"><span class="section-kicker">VELTRON DIGITAL</span><h1><?= e($page['title']) ?></h1><p>One connected platform for digital services, financial clarity and business tools.</p></div></section>
  <section class="section"><div class="container content-panel"><p>This section is part of the Veltron Digital foundation. Detailed functionality will be enabled as its supporting backend, provider access and security controls are implemented.</p><a class="text-link" href="/">Back to home →</a></div></section>
<?php endif; ?>
</main>
<footer class="site-footer"><div class="container footer-main"><div><a class="brand brand-footer" href="/"><span class="brand-mark">V<span>.</span></span><span class="brand-name">VELTRON<span>DIGITAL</span></span></a><p>Your Digital World. One Powerful Platform.</p></div><div class="footer-links"><div><strong>Explore</strong><a href="/about">About</a><a href="/services">Services</a><a href="/pricing">Plans</a></div><div><strong>Support</strong><a href="/help">Help centre</a><a href="/contact">Contact</a></div><div><strong>Legal</strong><a href="/terms">Terms</a><a href="/privacy">Privacy</a></div></div></div><div class="container footer-bottom"><span>© <?= date('Y') ?> Veltron Digital. All rights reserved.</span><span>YOUR DIGITAL WORLD. ONE POWERFUL PLATFORM.</span></div></footer>
</body>
</html>
