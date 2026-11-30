<?php
declare(strict_types=1);

namespace Veltron\Savings;

use PDO;
use Throwable;
use Veltron\Security\Csrf;

final class SavingsController
{
    public function __construct(private readonly PDO $db) {}

    public function handle(string $method): bool
    {
        if (empty($_SESSION['user_id'])) $this->redirect('/login');
        $userId=(int)$_SESSION['user_id'];
        $session=$this->db->prepare('SELECT id FROM user_sessions WHERE id=? AND user_id=? AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP() LIMIT 1');
        $session->execute([hash('sha256',session_id()),$userId]);
        if (!$session->fetchColumn()) { $_SESSION=[]; session_destroy(); $this->redirect('/login'); }
        $user=$this->db->prepare("SELECT id FROM users WHERE id=? AND status='active' AND email_verified_at IS NOT NULL LIMIT 1");
        $user->execute([$userId]);
        if (!$user->fetchColumn()) $this->redirect('/login');

        if ($method==='POST') {
            if (!Csrf::verify($_POST['_csrf']??null)) {
                http_response_code(419);
                $this->render('<section class="finance-panel"><h1>Session expired</h1><p>Refresh and try again.</p><a href="/savings">Return to savings</a></section>');
                return true;
            }
            $action=(string)($_POST['action']??'');
            if ($action==='create_goal') return $this->createGoal($userId);
            if ($action==='contribute') return $this->contribute($userId);
            if ($action==='toggle_status') return $this->toggleStatus($userId);
            $this->show($userId,'Choose a valid action.');
            return true;
        }
        $this->show($userId);
        return true;
    }

    private function createGoal(int $userId): bool
    {
        $name=trim((string)($_POST['name']??''));
        $amount=trim((string)($_POST['target_amount']??''));
        $currency=strtoupper(trim((string)($_POST['currency']??'NGN')));
        $date=(string)($_POST['target_date']??'');
        $errors=[];
        if ($name==='' || strlen($name)>120) $errors[]='Enter a goal name of up to 120 characters.';
        if (!preg_match('/^[A-Z]{3}$/D',$currency)) $errors[]='Enter a three-letter currency code.';
        $minor=$this->toMinor($amount,$currency);
        if ($minor===null || $minor<1) $errors[]='Enter a positive target amount using the currency decimal places.';
        if ($date!=='' && !$this->validDate($date,true)) $errors[]='Choose a valid target date.';
        if ($errors) { $this->show($userId,implode(' ',$errors)); return true; }
        $q=$this->db->prepare('INSERT INTO savings_goals (user_id,name,target_amount_minor,currency,target_date) VALUES (?,?,?,?,?)');
        $q->execute([$userId,$name,$minor,$currency,$date!==''?$date:null]);
        $this->redirect('/savings');
    }

    private function contribute(int $userId): bool
    {
        $goalId=filter_var($_POST['goal_id']??null,FILTER_VALIDATE_INT);
        $amount=trim((string)($_POST['amount']??''));
        $notes=trim((string)($_POST['notes']??''));
        if (!$goalId || strlen($notes)>255) { $this->show($userId,'Choose a valid goal and keep notes under 256 characters.'); return true; }
        try {
            $this->db->beginTransaction();
            $goalQ=$this->db->prepare("SELECT id,currency,status FROM savings_goals WHERE id=? AND user_id=? FOR UPDATE");
            $goalQ->execute([(int)$goalId,$userId]);
            $goal=$goalQ->fetch(PDO::FETCH_ASSOC);
            if (!$goal || $goal['status']!=='active') throw new \DomainException('Only an active goal belonging to your account can receive a progress entry.');
            $minor=$this->toMinor($amount,(string)$goal['currency']);
            if ($minor===null || $minor<1) throw new \DomainException('Enter a positive amount using the goal currency decimal places.');
            $insert=$this->db->prepare("INSERT INTO savings_contributions (goal_id,schedule_id,ledger_transaction_id,source,idempotency_key,amount_minor,currency,notes,status,contributed_at) VALUES (?,NULL,NULL,'manual',?,?,?,?,'posted',UTC_TIMESTAMP())");
            $insert->execute([(int)$goalId,bin2hex(random_bytes(16)),$minor,$goal['currency'],$notes!==''?$notes:null]);
            $this->db->commit();
            $this->redirect('/savings');
        } catch (\DomainException $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            $this->show($userId,$e->getMessage());
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Veltron manual savings entry failed: '.$e->getMessage());
            http_response_code(503);
            $this->show($userId,'We could not save that progress entry. Please try again.');
            return true;
        }
    }

    private function toggleStatus(int $userId): bool
    {
        $goalId=filter_var($_POST['goal_id']??null,FILTER_VALIDATE_INT);
        if (!$goalId) { $this->show($userId,'Choose a valid goal.'); return true; }
        $q=$this->db->prepare("UPDATE savings_goals SET status=IF(status='active','paused','active') WHERE id=? AND user_id=? AND status IN ('active','paused')");
        $q->execute([(int)$goalId,$userId]);
        $this->redirect('/savings');
    }

    private function show(int $userId,string $error=''): void
    {
        $q=$this->db->prepare("SELECT g.id,g.name,g.target_amount_minor,g.currency,g.target_date,g.status,COALESCE(SUM(CASE WHEN c.status='posted' THEN c.amount_minor ELSE 0 END),0) AS saved_minor,COUNT(CASE WHEN c.status='posted' THEN 1 END) AS contribution_count FROM savings_goals g LEFT JOIN savings_contributions c ON c.goal_id=g.id WHERE g.user_id=? GROUP BY g.id,g.name,g.target_amount_minor,g.currency,g.target_date,g.status ORDER BY FIELD(g.status,'active','paused','completed','archived'),g.created_at DESC");
        $q->execute([$userId]);
        $goals=$q->fetchAll(PDO::FETCH_ASSOC);
        $cards='';
        $selectOptions='';
        foreach($goals as $g) {
            $target=(int)$g['target_amount_minor']; $saved=(int)$g['saved_minor'];
            $pct=$target>0?min(100,($saved/$target)*100):0;
            $status=ucfirst((string)$g['status']);
            $cards.='<article class="savings-goal-card"><div class="savings-goal-top"><div><span class="section-kicker">'.$this->e($g['currency'].' · '.$status).'</span><h3>'.$this->e($g['name']).'</h3></div><strong>'.$this->e(number_format($pct,1)).'%</strong></div><div class="savings-progress"><span style="width:'.number_format($pct,2,'.','').'%"></span></div><div class="savings-goal-totals"><strong>'.$this->e($g['currency'].' '.$this->formatMinor($saved,$g['currency'])).'</strong><span>of '.$this->e($g['currency'].' '.$this->formatMinor($target,$g['currency'])).'</span></div><small>'.$this->e((string)$g['contribution_count']).' manual entries'.(!empty($g['target_date'])?' · Target '. $this->e(date('M j, Y',strtotime((string)$g['target_date']))):'').'</small>'.(in_array($g['status'],['active','paused'],true)?'<form method="post" class="savings-inline-form">'.Csrf::field().'<input type="hidden" name="action" value="toggle_status"><input type="hidden" name="goal_id" value="'.(int)$g['id'].'"><button class="workspace-signout" type="submit">'.($g['status']==='active'?'Pause goal':'Resume goal').'</button></form>':'').'</article>';
            if($g['status']==='active') $selectOptions.='<option value="'.(int)$g['id'].'">'.$this->e($g['name'].' ('.$g['currency'].')').'</option>';
        }
        if($cards==='') $cards='<div class="finance-empty">No savings goals yet. Create your first goal below.</div>';
        $recent=$this->db->prepare("SELECT g.name,c.amount_minor,c.currency,c.notes,c.contributed_at FROM savings_contributions c JOIN savings_goals g ON g.id=c.goal_id WHERE g.user_id=? AND c.status='posted' ORDER BY c.contributed_at DESC,c.id DESC LIMIT 20");
        $recent->execute([$userId]); $rows='';
        foreach($recent->fetchAll(PDO::FETCH_ASSOC) as $c) $rows.='<tr><td>'.$this->e(date('M j, Y',strtotime((string)$c['contributed_at']))).'</td><td>'.$this->e($c['name']).'</td><td>'.$this->e($c['currency'].' '.$this->formatMinor((int)$c['amount_minor'],(string)$c['currency'])).'</td><td>'.$this->e((string)($c['notes']??'—')).'</td></tr>';
        if($rows==='') $rows='<tr><td colspan="4" class="finance-empty">No progress entries recorded yet.</td></tr>';
        $contributionForm=$selectOptions!==''?'<section class="finance-panel"><div class="finance-panel-heading"><div><span class="section-kicker">ADD PROGRESS</span><h2>Record a contribution</h2></div></div><form method="post" class="finance-form">'.Csrf::field().'<input type="hidden" name="action" value="contribute"><label>Goal<select name="goal_id" required>'.$selectOptions.'</select></label><label>Amount<input name="amount" inputmode="decimal" placeholder="0.00" required></label><label class="finance-description">Notes (optional)<input name="notes" maxlength="255" placeholder="Personal note"></label><button class="button" type="submit">Record progress ↗</button></form></section>':'';
        $body='<div class="finance-header"><div><span class="section-kicker">VELTRON · SAVINGS GOALS</span><h1>Make progress visible.</h1><p>Set targets and keep a record of the amounts you say you have saved.</p></div><a class="finance-back" href="/dashboard">← Dashboard</a></div>'.($error!==''?'<p class="finance-error">'.$this->e($error).'</p>':'').'<section class="savings-goal-grid">'.$cards.'</section><section class="finance-panel"><div class="finance-panel-heading"><div><span class="section-kicker">NEW GOAL</span><h2>Create a savings goal</h2></div></div><form method="post" class="finance-form">'.Csrf::field().'<input type="hidden" name="action" value="create_goal"><label>Goal name<input name="name" maxlength="120" placeholder="Emergency fund" required></label><label>Target amount<input name="target_amount" inputmode="decimal" placeholder="100000.00" required></label><label>Currency<input name="currency" maxlength="3" pattern="[A-Za-z]{3}" value="NGN" required></label><label>Target date (optional)<input type="date" name="target_date" min="'.gmdate('Y-m-d').'"></label><button class="button" type="submit">Create goal ↗</button></form></section>'.$contributionForm.'<section class="finance-panel"><div class="finance-panel-heading"><div><span class="section-kicker">RECENT ACTIVITY</span><h2>Recorded contributions</h2></div><span class="finance-count">Last 20 entries</span></div><div class="workspace-table-wrap"><table><thead><tr><th>DATE</th><th>GOAL</th><th>AMOUNT</th><th>NOTES</th></tr></thead><tbody>'.$rows.'</tbody></table></div></section><p class="workspace-footnote">Savings progress is manually self-reported. Recording a contribution does not transfer, debit, deposit, reserve or custody money, and does not create a wallet or ledger transaction. Automatic/recurring savings are not enabled.</p>';
        $this->render($body);
    }

    private function toMinor(string $input,string $currency): ?int
    {
        if(!preg_match('/^(?:0|[1-9][0-9]{0,11})(?:\.([0-9]{1,3}))?$/D',$input,$m)) return null;
        $d=$this->currencyDigits($currency); $fraction=$m[1]??'';
        if(strlen($fraction)>$d) return null;
        $whole=(int)strtok($input,'.');
        $minor=$whole*(10**$d)+($d>0?(int)str_pad($fraction,$d,'0'):0);
        return $minor>0 && $minor<=9000000000000000000?$minor:null;
    }
    private function currencyDigits(string $c): int
    {
        if(in_array($c,['BIF','CLP','DJF','GNF','ISK','JPY','KMF','KRW','PYG','RWF','UGX','VND','VUV','XAF','XOF','XPF'],true)) return 0;
        if(in_array($c,['BHD','IQD','JOD','KWD','LYD','OMR','TND'],true)) return 3;
        return 2;
    }
    private function formatMinor(int $v,string $c): string { $d=$this->currencyDigits($c); return number_format($v/(10**$d),$d); }
    private function validDate(string $date,bool $allowFuture): bool
    {
        $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$date,new \DateTimeZone('UTC'));
        return $d!==false && $d->format('Y-m-d')===$date && ($allowFuture ? $date>=gmdate('Y-m-d') : $date<=gmdate('Y-m-d'));
    }
    private function e(string $v): string { return htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
    private function render(string $body): void
    {
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Savings goals · Veltron Digital</title><link rel="stylesheet" href="/assets/css/app.css"></head><body class="workspace-body"><nav class="workspace-nav"><a class="brand" href="/"><span class="brand-mark">V<span>.</span></span><span class="brand-name">VELTRON<span>DIGITAL</span></span></a><a href="/dashboard">Dashboard</a></nav><main class="workspace-main">'.$body.'</main><footer class="workspace-footer">© '.gmdate('Y').' Veltron Digital</footer></body></html>';
    }
    private function redirect(string $path): never { header('Location: '.$path,true,303); exit; }
}
