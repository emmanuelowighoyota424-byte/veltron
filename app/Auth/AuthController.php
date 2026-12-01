<?php
declare(strict_types=1);
namespace Veltron\Auth;

use PDO;
use Throwable;
use Veltron\Security\Csrf;

final class AuthController
{
    public function __construct(private PDO $db, private Mailer $mailer) {}

    public function handle(string $path, string $method): bool
    {
        $routes = ['/register','/login','/logout','/verify-email','/forgot-password','/reset-password','/dashboard'];
        if (!in_array($path, $routes, true)) return false;
        if ($path === '/dashboard') {
            if (empty($_SESSION['user_id'])) { $this->redirect('/login'); }
            $sessionCheck = $this->db->prepare('SELECT id FROM user_sessions WHERE id=? AND user_id=? AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP() LIMIT 1');
            $sessionCheck->execute([hash('sha256',session_id()),(int)$_SESSION['user_id']]);
            if (!$sessionCheck->fetchColumn()) { $this->logout(); $this->redirect('/login'); }
            $q = $this->db->prepare('SELECT u.email, u.status, u.email_verified_at, u.created_at, p.display_name FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id WHERE u.id = ? LIMIT 1');
            $q->execute([(int)$_SESSION['user_id']]);
            $user = $q->fetch();
            if (!$user || $user['status'] !== 'active' || empty($user['email_verified_at'])) { $this->logout(); $this->redirect('/login'); }

            $orderCount = 0;
            $recentOrders = [];
            try {
                $count = $this->db->prepare('SELECT COUNT(*) FROM orders WHERE user_id=?');
                $count->execute([(int)$_SESSION['user_id']]);
                $orderCount = (int)$count->fetchColumn();
                $recent = $this->db->prepare('SELECT reference,status,currency,amount_minor,created_at FROM orders WHERE user_id=? ORDER BY created_at DESC LIMIT 5');
                $recent->execute([(int)$_SESSION['user_id']]);
                $recentOrders = $recent->fetchAll();
            } catch (Throwable $exception) {
                // The account workspace remains available while optional modules are migrated.
                error_log('Veltron dashboard order summary unavailable: '.$exception->getMessage());
            }

            $name = trim((string)($user['display_name'] ?? ''));
            if ($name === '') $name = 'there';
            $orderRows = '';
            foreach ($recentOrders as $order) {
                $amount = $this->formatMinorAmount((int)$order['amount_minor'], (string)$order['currency']);
                $orderRows .= '<tr><td>'.$this->e((string)$order['reference']).'</td><td><span class="workspace-status status-'. $this->e((string)$order['status']).'">'.$this->e(ucfirst((string)$order['status'])).'</span></td><td>'.$this->e((string)$order['currency']).' '.$amount.'</td><td>'.$this->e(date('M j, Y', strtotime((string)$order['created_at']))).'</td></tr>';
            }
            if ($orderRows === '') $orderRows = '<tr><td colspan="4" class="workspace-empty">Your orders will appear here when you place one.</td></tr>';

            $adminModule = '';
            try {
                $adminCheck = $this->db->prepare("SELECT 1 FROM user_roles ur JOIN role_permissions rp ON rp.role_id=ur.role_id JOIN permissions p ON p.id=rp.permission_id JOIN users u ON u.id=ur.user_id WHERE ur.user_id=? AND u.status='active' AND u.email_verified_at IS NOT NULL AND p.permission_key='admin.access' LIMIT 1");
                $adminCheck->execute([(int)$_SESSION['user_id']]);
                if ($adminCheck->fetchColumn()) $adminModule = '<a class="workspace-module" href="/admin"><span class="module-symbol module-blue">⚙</span><strong>Operations console</strong><small>Manage permitted account, support and audit workflows.</small><b>Open administration →</b></a>';
            } catch (Throwable $exception) {
                error_log('Veltron dashboard admin permission check unavailable: '.$exception->getMessage());
            }

            $body = '<div class="workspace-shell"><header class="workspace-header"><div><span class="section-kicker">VELTRON WORKSPACE</span><h1>Welcome, '.$this->e($name).'.</h1><p>Here is your account overview.</p></div><form method="post" action="/logout">'.Csrf::field().'<button class="workspace-signout" type="submit">Sign out</button></form></header>
            <section class="workspace-summary"><div><span class="workspace-label">ACCOUNT</span><strong>'.$this->e((string)$user['email']).'</strong><small><i></i> Active and email verified</small></div><div><span class="workspace-label">ORDERS</span><strong>'.number_format($orderCount).'</strong><small>Orders placed through Veltron</small></div><div><span class="workspace-label">MEMBER SINCE</span><strong>'. $this->e(date('M Y', strtotime((string)$user['created_at']))).'</strong><small>Veltron account</small></div></section>
            <section class="workspace-section"><div class="workspace-section-heading"><div><span class="section-kicker">YOUR TOOLS</span><h2>One workspace. More possibilities.</h2></div></div><div class="workspace-modules">
            <a class="workspace-module" href="/services"><span class="module-symbol module-blue">↗</span><strong>Digital services</strong><small>Browse available services and products.</small><b>Explore services →</b></a>
            <a class="workspace-module" href="/finance"><span class="module-symbol module-cyan">◈</span><strong>Personal finance</strong><small>Record income and expenses, then review monthly totals by currency.</small><b>Open finance →</b></a><article class="workspace-module module-disabled"><span class="module-symbol module-green">▦</span><strong>Wallet &amp; transactions</strong><small>Wallet operations will appear after payment and ledger workflows are enabled.</small><em>In development</em></article>
            <a class="workspace-module" href="/portfolio"><span class="module-symbol module-violet">⌁</span><strong>Portfolio tracker</strong><small>Record asset buys and sells, and review your calculated holdings.</small><b>Open portfolio →</b></a>
            <a class="workspace-module" href="/savings"><span class="module-symbol module-green">▦</span><strong>Savings goals</strong><small>Set targets, record contributions and follow your progress.</small><b>Open savings →</b></a>
            <a class="workspace-module" href="/notifications"><span class="module-symbol module-cyan">◉</span><strong>Notifications</strong><small>Review account updates and mark messages as read.</small><b>Open inbox →</b></a>
            <a class="workspace-module" href="/support"><span class="module-symbol module-blue">?</span><strong>Customer support</strong><small>Open a request and keep replies organised in a ticket thread.</small><b>Visit support →</b></a>\n            '.$adminModule.'
            </div></section>
            <section class="workspace-section workspace-orders"><div class="workspace-section-heading"><div><span class="section-kicker">ACTIVITY</span><h2>Recent orders</h2></div><span class="workspace-count">'.$orderCount.' total</span></div><div class="workspace-table-wrap"><table><thead><tr><th>REFERENCE</th><th>STATUS</th><th>AMOUNT</th><th>DATE</th></tr></thead><tbody>'.$orderRows.'</tbody></table></div></section>
            <p class="workspace-footnote">Veltron only displays balances, transactions and market information after their source integrations are configured and verified.</p></div>';
            $this->workspacePage('Your dashboard', $body);
            return true;
        }
        if ($method === 'POST' && !Csrf::verify($_POST['_csrf'] ?? null)) {
            http_response_code(419); $this->page('Session expired', '<div class="auth-card"><h1>Session expired</h1><p>Please refresh the page and try again.</p><a class="text-link" href="'. $this->e($path).'">Try again →</a></div>'); return true;
        }
        if ($path === '/register') return $this->register($method);
        if ($path === '/login') return $this->login($method);
        if ($path === '/logout') { if ($method === 'POST') { $this->logout(); $this->redirect('/login'); } $this->redirect('/dashboard'); }
        if ($path === '/verify-email') return $this->verifyEmail();
        if ($path === '/forgot-password') return $this->forgot($method);
        if ($path === '/reset-password') return $this->reset($method);
        return true;
    }

    private function register(string $method): bool
    {
        if ($method === 'POST') {
            if ($this->rateLimited('register', (string)($_POST['email'] ?? ''), 5, 60)) { http_response_code(429); $this->page('Too many attempts','<div class="auth-card"><h1>Please wait.</h1><p>Too many account creation attempts. Try again later.</p></div>'); return true; }
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $name = trim((string)($_POST['display_name'] ?? ''));
            $password = (string)($_POST['password'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190 || strlen($name) > 120 || strlen($password) < 12 || strlen($password) > 4096) {
                $this->page('Create your account', $this->form('register', 'Please enter a valid email, a name under 120 characters and a password of at least 12 characters.', $email, $name)); return true;
            }
            try {
                $this->db->beginTransaction();
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $q = $this->db->prepare("INSERT INTO users (email,password_hash,status) VALUES (?,?, 'pending')");
                $q->execute([$email,$hash]);
                $id = (int)$this->db->lastInsertId();
                $p = $this->db->prepare('INSERT INTO user_profiles (user_id,display_name) VALUES (?,?)');
                $p->execute([$id,$name !== '' ? $name : null]);
                $r = $this->db->prepare("SELECT id FROM roles WHERE name='customer' LIMIT 1"); $r->execute();
                $role = $r->fetchColumn();
                if ($role) { $ur=$this->db->prepare('INSERT INTO user_roles (user_id,role_id) VALUES (?,?)'); $ur->execute([$id,(int)$role]); }
                $token = bin2hex(random_bytes(32));
                $t = $this->db->prepare("INSERT INTO email_action_tokens (user_id,purpose,token_hash,expires_at) VALUES (?,'verify_email',?,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 24 HOUR))");
                $t->execute([$id,hash('sha256',$token)]);
                $this->db->commit();
                $url = $this->baseUrl().'/verify-email?token='.rawurlencode($token);
                $sent = $this->mailer->send($email,'Verify your Veltron account',
                    '<p>Welcome to Veltron Digital.</p><p><a href="'.$this->e($url).'">Verify your email address</a></p><p>This link expires in 24 hours.</p>',
                    "Welcome to Veltron Digital. Verify your email: {$url}\nThis link expires in 24 hours.");
                $msg = $sent ? 'Your account has been created. Check your inbox to verify your email before signing in.' : 'Your account was created, but email delivery is not configured. Ask the administrator to configure mail delivery before attempting verification.';
                $this->page('Check your email','<div class="auth-card"><h1>Almost there.</h1><p>'.$this->e($msg).'</p><a class="text-link" href="/login">Go to sign in →</a></div>');
            } catch (Throwable $e) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                error_log('Veltron registration failed: '.$e->getMessage());
                $this->page('Create your account',$this->form('register','We could not create the account. The email may already be registered.',$email,$name));
            }
            return true;
        }
        $this->page('Create your account',$this->form('register','')); return true;
    }

    private function login(string $method): bool
    {
        if ($method === 'POST') {
            if ($this->rateLimited('login', (string)($_POST['email'] ?? ''), 5, 15)) { http_response_code(429); $this->page('Too many attempts','<div class="auth-card"><h1>Please wait.</h1><p>Too many sign-in attempts. Try again in 15 minutes.</p></div>'); return true; }
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $password = (string)($_POST['password'] ?? '');
            $q = $this->db->prepare('SELECT id,email,password_hash,status FROM users WHERE email=? LIMIT 1');
            $q->execute([$email]); $user=$q->fetch();
            if (!$user || !password_verify($password,(string)$user['password_hash'])) {
                $this->page('Sign in',$this->form('login','Email or password is incorrect.',$email)); return true;
            }
            if ($user['status'] !== 'active' || empty($user['email_verified_at'])) {
                $this->page('Sign in',$this->form('login','Please verify your email address before signing in.',$email)); return true;
            }
            if (password_needs_rehash((string)$user['password_hash'],PASSWORD_DEFAULT)) {
                $u=$this->db->prepare('UPDATE users SET password_hash=? WHERE id=?');
                $u->execute([password_hash($password,PASSWORD_DEFAULT),(int)$user['id']]);
            }
            session_regenerate_id(true);
            $_SESSION['user_id']=(int)$user['id'];
            $_SESSION['user_email']=$user['email'];
            $sid=hash('sha256',session_id());
            $ip=@inet_pton($_SERVER['REMOTE_ADDR'] ?? '');
            $s=$this->db->prepare('INSERT INTO user_sessions (id,user_id,ip_address,user_agent,expires_at) VALUES (?,?,?,?,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 12 HOUR))');
            $s->execute([$sid,(int)$user['id'],$ip ?: null,substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''),0,255)]);
            $this->redirect('/dashboard');
        }
        $this->page('Sign in',$this->form('login','')); return true;
    }

    private function verifyEmail(): bool
    {
        $token=(string)($_GET['token'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/D',$token)) { $this->page('Verify email','<div class="auth-card"><h1>Invalid link</h1><p>This verification link is invalid or expired.</p></div>'); return true; }
        $this->db->beginTransaction();
        $q=$this->db->prepare("SELECT id,user_id FROM email_action_tokens WHERE token_hash=? AND purpose='verify_email' AND consumed_at IS NULL AND expires_at>UTC_TIMESTAMP() FOR UPDATE");
        $q->execute([hash('sha256',$token)]); $row=$q->fetch();
        if ($row) {
            $u=$this->db->prepare("UPDATE users SET status='active',email_verified_at=UTC_TIMESTAMP() WHERE id=? AND status='pending'");
            $u->execute([(int)$row['user_id']]);
            $c=$this->db->prepare('UPDATE email_action_tokens SET consumed_at=UTC_TIMESTAMP() WHERE id=?'); $c->execute([(int)$row['id']]);
        }
        $this->db->commit();
        $this->page('Email verification',$row ? '<div class="auth-card"><h1>Email verified.</h1><p>Your Veltron account is now active. You can sign in.</p><a class="button" href="/login">Sign in</a></div>' : '<div class="auth-card"><h1>Link expired.</h1><p>Request a new verification email from support.</p></div>');
        return true;
    }

    private function forgot(string $method): bool
    {
        if ($method === 'POST') {
            if ($this->rateLimited('password_reset', (string)($_POST['email'] ?? ''), 3, 30)) { http_response_code(429); $this->page('Please wait','<div class="auth-card"><h1>Please wait.</h1><p>Too many reset requests. Try again later.</p></div>'); return true; }
            $email=strtolower(trim((string)($_POST['email'] ?? '')));
            if (filter_var($email,FILTER_VALIDATE_EMAIL)) {
                $q=$this->db->prepare("SELECT id FROM users WHERE email=? AND status='active' LIMIT 1"); $q->execute([$email]); $id=$q->fetchColumn();
                if ($id) {
                    // A newly issued reset link invalidates every older unused reset link.
                    $invalidate=$this->db->prepare("UPDATE email_action_tokens SET consumed_at=UTC_TIMESTAMP() WHERE user_id=? AND purpose='reset_password' AND consumed_at IS NULL");
                    $invalidate->execute([(int)$id]);
                    $token=bin2hex(random_bytes(32));
                    $t=$this->db->prepare("INSERT INTO email_action_tokens (user_id,purpose,token_hash,expires_at) VALUES (?,'reset_password',?,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 MINUTE))");
                    $t->execute([(int)$id,hash('sha256',$token)]);
                    $url=$this->baseUrl().'/reset-password?token='.rawurlencode($token);
                    $this->mailer->send($email,'Reset your Veltron password','<p><a href="'.$this->e($url).'">Reset password</a></p><p>Link expires in 30 minutes.</p>',"Reset your password: {$url}\nLink expires in 30 minutes.");
                }
            }
            $this->page('Check your email','<div class="auth-card"><h1>Check your inbox.</h1><p>If an active account matches that address, a password reset link has been sent.</p></div>'); return true;
        }
        $this->page('Forgot password',$this->form('forgot-password','')); return true;
    }

    private function reset(string $method): bool
    {
        $token=(string)($_GET['token'] ?? $_POST['token'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/D',$token)) { $this->page('Reset password','<div class="auth-card"><h1>Invalid reset link</h1><p>Request another password reset.</p><a href="/forgot-password">Reset password</a></div>'); return true; }
        if ($method === 'POST') {
            $password=(string)($_POST['password'] ?? '');
            if (strlen($password)<12 || strlen($password)>4096) { $this->page('Reset password',$this->resetForm($token,'Use at least 12 characters.')); return true; }
            $this->db->beginTransaction();
            $q=$this->db->prepare("SELECT id,user_id FROM email_action_tokens WHERE token_hash=? AND purpose='reset_password' AND consumed_at IS NULL AND expires_at>UTC_TIMESTAMP() FOR UPDATE");
            $q->execute([hash('sha256',$token)]); $row=$q->fetch();
            if ($row) {
                $u=$this->db->prepare('UPDATE users SET password_hash=? WHERE id=?'); $u->execute([password_hash($password,PASSWORD_DEFAULT),(int)$row['user_id']]);
                $c=$this->db->prepare('UPDATE email_action_tokens SET consumed_at=UTC_TIMESTAMP() WHERE id=?'); $c->execute([(int)$row['id']]);
                $s=$this->db->prepare('UPDATE user_sessions SET revoked_at=UTC_TIMESTAMP() WHERE user_id=? AND revoked_at IS NULL'); $s->execute([(int)$row['user_id']]);
            }
            $this->db->commit();
            $this->page('Password updated',$row ? '<div class="auth-card"><h1>Password updated.</h1><p>All previous sessions have been revoked. Sign in with your new password.</p><a class="button" href="/login">Sign in</a></div>' : '<div class="auth-card"><h1>Link expired.</h1><p>Request another reset link.</p></div>'); return true;
        }
        $this->page('Reset password',$this->resetForm($token,'')); return true;
    }


    /**
     * Per-IP-and-identifier throttle. The stored subject is a digest, never a raw email/IP.
     * The row lock makes concurrent attempts count consistently on InnoDB.
     */
    private function rateLimited(string $scope, string $identity, int $limit, int $windowMinutes): bool
    {
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $subject = hash('sha256', strtolower(trim($identity)) . '|' . $ip);
        $this->db->beginTransaction();
        try {
            $insert = $this->db->prepare('INSERT INTO auth_rate_limits (scope,subject_hash,window_started_at,attempts) VALUES (?,?,UTC_TIMESTAMP(),0) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
            $insert->execute([$scope,$subject]);
            $q = $this->db->prepare('SELECT id,window_started_at,attempts,blocked_until FROM auth_rate_limits WHERE scope=? AND subject_hash=? FOR UPDATE');
            $q->execute([$scope,$subject]); $row=$q->fetch();
            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $started = new \DateTimeImmutable((string)$row['window_started_at'], new \DateTimeZone('UTC'));
            $blocked = !empty($row['blocked_until']) ? new \DateTimeImmutable((string)$row['blocked_until'], new \DateTimeZone('UTC')) : null;
            if ($blocked && $blocked > $now) { $this->db->commit(); return true; }
            if (($now->getTimestamp() - $started->getTimestamp()) >= ($windowMinutes * 60)) {
                $u=$this->db->prepare('UPDATE auth_rate_limits SET window_started_at=UTC_TIMESTAMP(),attempts=1,blocked_until=NULL WHERE id=?');
                $u->execute([(int)$row['id']]); $this->db->commit(); return false;
            }
            $attempts=(int)$row['attempts']+1;
            $blockedUntil=$attempts >= $limit ? $windowMinutes : null;
            $u=$this->db->prepare('UPDATE auth_rate_limits SET attempts=?,blocked_until=' . ($blockedUntil === null ? 'NULL' : 'DATE_ADD(UTC_TIMESTAMP(), INTERVAL ' . (int)$blockedUntil . ' MINUTE)') . ' WHERE id=?');
            $u->execute([$attempts,(int)$row['id']]);
            $this->db->commit();
            return $attempts > $limit;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    private function resetForm(string $token,string $error): string
    {
        return '<div class="auth-card"><h1>Choose a new password.</h1>'.$this->error($error).'<form method="post">'.Csrf::field().'<input type="hidden" name="token" value="'.$this->e($token).'"><label>New password</label><input type="password" name="password" minlength="12" maxlength="4096" autocomplete="new-password" required><button class="button" type="submit">Update password</button></form></div>';
    }

    private function form(string $kind,string $error,string $email='',string $name=''): string
    {
        $register=$kind==='register'; $forgot=$kind==='forgot-password'; $title=$register?'Create your account':($forgot?'Reset your password':'Welcome back.');
        $html='<div class="auth-card"><span class="section-kicker">VELTRON DIGITAL</span><h1>'.$title.'</h1>'.$this->error($error).'<form method="post">'.Csrf::field();
        if ($register) $html.='<label>Your name</label><input name="display_name" maxlength="120" autocomplete="name" value="'.$this->e($name).'">';
        $html.='<label>Email address</label><input type="email" name="email" maxlength="190" autocomplete="email" value="'.$this->e($email).'" required>';
        if (!$forgot) $html.='<label>Password</label><input type="password" name="password" '.($register?'minlength="12" maxlength="4096" autocomplete="new-password"':'autocomplete="current-password"').' required>';
        $html.='<button class="button" type="submit">'.($register?'Create account':($forgot?'Send reset link':'Sign in')).' <span>↗</span></button></form><div class="auth-links">';
        if ($register) $html.='Already registered? <a href="/login">Sign in</a>';
        elseif ($forgot) $html.='<a href="/login">Back to sign in</a>';
        else $html.='<a href="/forgot-password">Forgot password?</a> <span>·</span> <a href="/register">Create account</a>';
        return $html.'</div></div>';
    }

    private function logout(): void
    {
        if (!empty($_SESSION['user_id'])) {
            $q=$this->db->prepare('UPDATE user_sessions SET revoked_at=UTC_TIMESTAMP() WHERE id=?');
            $q->execute([hash('sha256',session_id())]);
        }
        $_SESSION=[];
        if (ini_get('session.use_cookies')) { $p=session_get_cookie_params(); setcookie(session_name(),'',time()-42000,$p['path'],$p['domain'] ?? '',(bool)$p['secure'],(bool)$p['httponly']); }
        session_destroy();
    }

    private function formatMinorAmount(int $minor, string $currency): string
    {
        $zeroDecimal = ['BIF','CLP','DJF','GNF','ISK','JPY','KMF','KRW','PYG','RWF','UGX','VND','VUV','XAF','XOF','XPF'];
        $threeDecimal = ['BHD','IQD','JOD','KWD','LYD','OMR','TND'];
        $digits = in_array(strtoupper($currency), $zeroDecimal, true) ? 0 : (in_array(strtoupper($currency), $threeDecimal, true) ? 3 : 2);
        return number_format($minor / (10 ** $digits), $digits);
    }

    private function workspacePage(string $title, string $body): void
    {
        http_response_code(200);
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#101b35"><title>'.$this->e($title).' · Veltron Digital</title><link rel="stylesheet" href="/assets/css/app.css"></head><body class="workspace-body"><nav class="workspace-nav"><a class="brand" href="/"><span class="brand-mark">V<span>.</span></span><span class="brand-name">VELTRON<span>DIGITAL</span></span></a><a href="/">Visit website ↗</a></nav><main class="workspace-main">'.$body.'</main><footer class="workspace-footer">© '.date('Y').' Veltron Digital · Your digital world, one powerful platform.</footer></body></html>';
    }

    private function page(string $title,string $body): void
    {
        http_response_code(200);
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$this->e($title).' · Veltron Digital</title><link rel="stylesheet" href="/assets/css/app.css"></head><body><main class="auth-shell"><a class="brand" href="/"><span class="brand-mark">V<span>.</span></span><span class="brand-name">VELTRON<span>DIGITAL</span></span></a>'.$body.'</main></body></html>';
    }
    private function error(string $message): string { return $message===''?'':'<p class="auth-error">'.$this->e($message).'</p>'; }
    private function e(string $value): string { return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
    private function baseUrl(): string { $url=rtrim(getenv('APP_URL') ?: 'https://example.invalid','/'); return $url; }
    private function redirect(string $to): never { header('Location: '.$to, true, 303); exit; }
}
