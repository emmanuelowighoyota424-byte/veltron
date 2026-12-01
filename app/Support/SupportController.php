<?php
declare(strict_types=1);

namespace Veltron\\Support;

use PDO;
use Throwable;
use Veltron\\Security\\Csrf;

final class SupportController
{
    public function __construct(private readonly PDO $db) {}

    public function handle(string $method): bool
    {
        if (empty($_SESSION['user_id'])) $this->redirect('/login');
        $userId=(int)$_SESSION['user_id'];
        $s=$this->db->prepare('SELECT id FROM user_sessions WHERE id=? AND user_id=? AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP() LIMIT 1');
        $s->execute([hash('sha256',session_id()),$userId]);
        if(!$s->fetchColumn()){$_SESSION=[];session_destroy();$this->redirect('/login');}
        $u=$this->db->prepare("SELECT id FROM users WHERE id=? AND status='active' AND email_verified_at IS NOT NULL LIMIT 1");
        $u->execute([$userId]); if(!$u->fetchColumn())$this->redirect('/login');
        if($method==='POST'){
            if(!Csrf::verify($_POST['_csrf']??null)){http_response_code(419);$this->show($userId,'Your session expired. Refresh and try again.');return true;}
            $action=(string)($_POST['action']??'');
            if($action==='create')return $this->create($userId);
            if($action==='reply')return $this->reply($userId);
            $this->show($userId,'Choose a valid support action.');return true;
        }
        $ticketId=filter_input(INPUT_GET,'ticket',FILTER_VALIDATE_INT);
        $this->show($userId,'',$ticketId?:null);return true;
    }

    private function create(int $userId): bool
    {
        $subject=trim((string)($_POST['subject']??''));$message=trim((string)($_POST['message']??''));
        if($subject===''||strlen($subject)>190||$message===''||strlen($message)>10000){$this->show($userId,'Enter a subject (up to 190 characters) and a message (up to 10,000 characters).');return true;}
        try{
            $this->db->beginTransaction();
            $ref='VLT-'.gmdate('ymd').'-'.strtoupper(bin2hex(random_bytes(4)));
            $q=$this->db->prepare("INSERT INTO support_tickets (user_id,ticket_ref,subject,status,priority) VALUES (?,?,?,'open','normal')");
            $q->execute([$userId,$ref,$subject]);$ticketId=(int)$this->db->lastInsertId();
            $m=$this->db->prepare('INSERT INTO support_messages (ticket_id,sender_user_id,message_text,is_internal) VALUES (?,?,?,0)');
            $m->execute([$ticketId,$userId,$message]);$this->db->commit();$this->redirect('/support?ticket='.$ticketId);
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();error_log('Veltron support ticket creation failed: '.$e->getMessage());http_response_code(503);$this->show($userId,'We could not create your ticket. Please try again.');return true;}
    }

    private function reply(int $userId): bool
    {
        $ticketId=filter_var($_POST['ticket_id']??null,FILTER_VALIDATE_INT);$message=trim((string)($_POST['message']??''));
        if(!$ticketId||$message===''||strlen($message)>10000){$this->show($userId,'Enter a message of up to 10,000 characters.');return true;}
        try{
            $this->db->beginTransaction();
            $q=$this->db->prepare('SELECT id,status FROM support_tickets WHERE id=? AND user_id=? FOR UPDATE');$q->execute([(int)$ticketId,$userId]);$ticket=$q->fetch(PDO::FETCH_ASSOC);
            if(!$ticket||in_array($ticket['status'],['resolved','closed'],true))throw new \\DomainException('This ticket is unavailable or closed to replies.');
            $m=$this->db->prepare('INSERT INTO support_messages (ticket_id,sender_user_id,message_text,is_internal) VALUES (?,?,?,0)');$m->execute([(int)$ticketId,$userId,$message]);
            $this->db->prepare("UPDATE support_tickets SET status='open' WHERE id=? AND user_id=? AND status='pending'")->execute([(int)$ticketId,$userId]);
            $this->db->commit();$this->redirect('/support?ticket='.(int)$ticketId);
        }catch(\\DomainException $e){if($this->db->inTransaction())$this->db->rollBack();$this->show($userId,$e->getMessage(),(int)$ticketId);return true;}
        catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();error_log('Veltron support reply failed: '.$e->getMessage());http_response_code(503);$this->show($userId,'We could not send your reply. Please try again.',(int)$ticketId);return true;}
    }

    private function show(int $userId,string $error='',?int $selected=null): void
    {
        $q=$this->db->prepare('SELECT id,ticket_ref,subject,status,priority,created_at,updated_at FROM support_tickets WHERE user_id=? ORDER BY updated_at DESC,id DESC LIMIT 100');$q->execute([$userId]);$tickets=$q->fetchAll(PDO::FETCH_ASSOC);
        $items='';foreach($tickets as $t){$active=$selected===(int)$t['id']?' support-ticket-active':'';$items.='<a class="support-ticket-item'.$active.'" href="/support?ticket='.(int)$t['id'].'"><strong>'.$this->e($t['subject']).'</strong><small>'.$this->e($t['ticket_ref']).' · '.$this->e(ucfirst($t['status'])).'</small></a>';}
        if($items==='')$items='<p class="finance-empty">No support tickets yet.</p>';
        $thread='';$replyForm='';
        if($selected!==null){
            $tq=$this->db->prepare('SELECT id,ticket_ref,subject,status FROM support_tickets WHERE id=? AND user_id=? LIMIT 1');$tq->execute([$selected,$userId]);$ticket=$tq->fetch(PDO::FETCH_ASSOC);
            if($ticket){
                $mq=$this->db->prepare('SELECT m.message_text,m.created_at,m.sender_user_id,u.email FROM support_messages m LEFT JOIN users u ON u.id=m.sender_user_id WHERE m.ticket_id=? AND m.is_internal=0 ORDER BY m.created_at,m.id');$mq->execute([$selected]);
                foreach($mq->fetchAll(PDO::FETCH_ASSOC) as $m){$mine=(int)($m['sender_user_id']??0)===$userId;$thread.='<article class="support-message'.($mine?' support-message-mine':'').'"><p>'.$this->e($m['message_text']).'</p><small>'.($mine?'You':$this->e((string)($m['email']??'Support team'))).' · '.$this->e(date('M j, Y H:i',strtotime($m['created_at']))).'</small></article>';}
                if(!in_array($ticket['status'],['resolved','closed'],true))$replyForm='<section class="finance-panel"><h3>Reply to ticket</h3><form method="post" class="finance-form support-reply-form">'.Csrf::field().'<input type="hidden" name="action" value="reply"><input type="hidden" name="ticket_id" value="'.$selected.'"><label class="finance-description">Your message<textarea name="message" maxlength="10000" rows="4" required></textarea></label><button class="button" type="submit">Send reply ↗</button></form></section>';
                else $replyForm='<p class="workspace-footnote">This ticket is '. $this->e($ticket['status']).' and cannot receive further replies.</p>';
            }else $error='That ticket could not be found in your account.';
        }
        $body='<div class="finance-header"><div><span class="section-kicker">VELTRON · CUSTOMER CARE</span><h1>How can we help?</h1><p>Create a support request and keep the conversation in one place.</p></div><a class="finance-back" href="/dashboard">← Dashboard</a></div>'.($error!==''?'<p class="finance-error">'.$this->e($error).'</p>':'').'<div class="support-layout"><section class="finance-panel"><div class="finance-panel-heading"><div><span class="section-kicker">YOUR REQUESTS</span><h2>Support tickets</h2></div><span class="finance-count">'.count($tickets).' shown</span></div>'.$items.'</section><div>'.($selected!==null&&$thread!==''?'<section class="finance-panel"><span class="section-kicker">TICKET CONVERSATION</span><h2>'.$this->e($ticket['subject']).'</h2><p class="workspace-footnote">'.$this->e($ticket['ticket_ref']).' · '.$this->e(ucfirst($ticket['status'])).'</p>'.$thread.'</section>'.$replyForm:'<section class="finance-panel"><div class="finance-panel-heading"><div><span class="section-kicker">NEW REQUEST</span><h2>Open a support ticket</h2></div></div><form method="post" class="finance-form">'.Csrf::field().'<input type="hidden" name="action" value="create"><label class="finance-description">Subject<input name="subject" maxlength="190" required></label><label class="finance-description">How can we help?<textarea name="message" maxlength="10000" rows="6" required></textarea></label><button class="button" type="submit">Create ticket ↗</button></form></section>').'</div></div><p class="workspace-footnote">Replies from the Veltron support team will appear in your ticket thread. Staff administration and email notifications are not yet enabled.</p>';
        $this->render($body);
    }
    private function e(string $v):string{return htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    private function render(string $body):void{echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Support · Veltron Digital</title><link rel="stylesheet" href="/assets/css/app.css"></head><body class="workspace-body"><nav class="workspace-nav"><a class="brand" href="/"><span class="brand-mark">V<span>.</span></span><span class="brand-name">VELTRON<span>DIGITAL</span></span></a><a href="/dashboard">Dashboard</a></nav><main class="workspace-main">'.$body.'</main><footer class="workspace-footer">© '.gmdate('Y').' Veltron Digital</footer></body></html>';}
    private function redirect(string $path):never{header('Location: '.$path,true,303);exit;}
}
