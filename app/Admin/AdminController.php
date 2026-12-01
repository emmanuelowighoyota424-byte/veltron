<?php
declare(strict_types=1);

namespace Veltron\Admin;

use PDO;
use Throwable;
use Veltron\Security\Csrf;

final class AdminController
{
    private int $actorId = 0;
    private array $permissions = [];

    public function __construct(private readonly PDO $db) {}

    public function handle(string $method): bool
    {
        if (empty($_SESSION['user_id'])) $this->redirect('/login');
        $this->actorId = (int) $_SESSION['user_id'];
        $session = $this->db->prepare('SELECT id FROM user_sessions WHERE id=? AND user_id=? AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP() LIMIT 1');
        $session->execute([hash('sha256', session_id()), $this->actorId]);
        if (!$session->fetchColumn()) { $_SESSION=[]; session_destroy(); $this->redirect('/login'); }

        $q = $this->db->prepare("SELECT p.permission_key FROM user_roles ur JOIN role_permissions rp ON rp.role_id=ur.role_id JOIN permissions p ON p.id=rp.permission_id JOIN users u ON u.id=ur.user_id WHERE ur.user_id=? AND u.status='active' AND u.email_verified_at IS NOT NULL");
        $q->execute([$this->actorId]);
        $this->permissions = array_fill_keys($q->fetchAll(PDO::FETCH_COLUMN), true);
        if (!$this->can('admin.access')) { http_response_code(403); $this->render('<section class="finance-panel"><h1>Access denied</h1><p>Your account does not have administration permissions.</p><a href="/dashboard">Return to dashboard</a></section>'); return true; }

        if ($method === 'POST') {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) { http_response_code(419); $this->show('Your session expired. Refresh and try again.'); return true; }
            $action = (string) ($_POST['action'] ?? '');
            if ($action === 'user_status') return $this->changeUserStatus();
            if ($action === 'ticket_reply') return $this->ticketMessage(false);
            if ($action === 'ticket_internal') return $this->ticketMessage(true);
            if ($action === 'ticket_update') return $this->updateTicket();
            if ($action === 'staff_role') return $this->changeStaffRole();
            if ($action === 'service_availability') return $this->changeServiceAvailability();
            $this->show('Choose a valid administration action.');
            return true;
        }
        $this->show();
        return true;
    }

    private function changeUserStatus(): bool
    {
        if (!$this->can('users.status.manage')) return $this->forbidden();
        $id = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
        $status = (string) ($_POST['status'] ?? '');
        if (!$id || $id === $this->actorId || !in_array($status, ['active','suspended'], true)) { $this->show('Invalid account status action.'); return true; }
        try {
            $this->db->beginTransaction();
            $q = $this->db->prepare('SELECT id,status FROM users WHERE id=? FOR UPDATE');
            $q->execute([(int)$id]); $target = $q->fetch(PDO::FETCH_ASSOC);
            $staff = $this->db->prepare("SELECT COUNT(*) FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.name<>'customer'");
            $staff->execute([(int)$id]);
            if (!$target || (int)$staff->fetchColumn() > 0 || !in_array($target['status'], ['active','suspended'], true)) throw new \DomainException('Only active or suspended customer accounts can be changed here.');
            if ($target['status'] === $status) { $this->db->commit(); $this->redirect('/admin?tab=users'); }
            $u = $this->db->prepare('UPDATE users SET status=? WHERE id=?');
            $u->execute([$status,(int)$id]);
            if ($status === 'suspended') {
                $revoke = $this->db->prepare('UPDATE user_sessions SET revoked_at=UTC_TIMESTAMP() WHERE user_id=? AND revoked_at IS NULL');
                $revoke->execute([(int)$id]);
            }
            $this->audit('user.status.'.$status, 'user', (string)$id, ['previous_status'=>$target['status']]);
            $this->db->commit();
            $this->redirect('/admin?tab=users');
        } catch (\DomainException $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            $this->show($e->getMessage(), 'users');
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Veltron admin user status update failed: '.$e->getMessage());
            http_response_code(503); $this->show('Account status could not be updated.'); return true;
        }
    }

    private function ticketMessage(bool $internal): bool
    {
        $permission = $internal ? 'support.internal_note' : 'support.reply';
        if (!$this->can($permission)) return $this->forbidden();
        $ticketId = filter_var($_POST['ticket_id'] ?? null, FILTER_VALIDATE_INT);
        $message = trim((string)($_POST['message'] ?? ''));
        if (!$ticketId || $message === '' || strlen($message) > 10000) { $this->show('Enter a valid ticket message.','support',(int)$ticketId); return true; }
        try {
            $this->db->beginTransaction();
            $q = $this->db->prepare('SELECT id,status FROM support_tickets WHERE id=? FOR UPDATE');
            $q->execute([(int)$ticketId]); $ticket = $q->fetch(PDO::FETCH_ASSOC);
            if (!$ticket || in_array($ticket['status'], ['resolved','closed'], true)) throw new \DomainException('This ticket is closed to new messages.');
            $m = $this->db->prepare('INSERT INTO support_messages (ticket_id,sender_user_id,message_text,is_internal) VALUES (?,?,?,?)');
            $m->execute([(int)$ticketId,$this->actorId,$message,$internal ? 1 : 0]);
            if (!$internal) $this->db->prepare("UPDATE support_tickets SET status='pending' WHERE id=?")->execute([(int)$ticketId]);
            $this->audit($internal ? 'support.internal_note.added' : 'support.reply.sent', 'support_ticket', (string)$ticketId, []);
            $this->db->commit();
            $this->redirect('/admin?tab=support&ticket='.(int)$ticketId);
        } catch (\DomainException $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            $this->show($e->getMessage(),'support',(int)$ticketId); return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Veltron admin support message failed: '.$e->getMessage());
            http_response_code(503); $this->show('The support message could not be saved.','support',(int)$ticketId); return true;
        }
    }

    private function changeStaffRole(): bool
    {
        if (!$this->can('staff.roles.manage')) return $this->forbidden();
        $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
        $roleName = (string)($_POST['role_name'] ?? '');
        $operation = (string)($_POST['operation'] ?? '');
        if (!$userId || $userId === $this->actorId || !in_array($roleName, ['support','admin'], true) || !in_array($operation, ['assign','revoke'], true)) {
            $this->show('Choose a valid staff account, role and action.','staff'); return true;
        }
        try {
            $this->db->beginTransaction();
            $user = $this->db->prepare('SELECT id,status,email_verified_at FROM users WHERE id=? FOR UPDATE');
            $user->execute([(int)$userId]);
            $target = $user->fetch(PDO::FETCH_ASSOC);
            if (!$target) throw new \DomainException('The selected account does not exist.');
            if ($operation === 'assign' && ($target['status'] !== 'active' || !$target['email_verified_at'])) {
                throw new \DomainException('Staff roles can only be assigned to active, email-verified accounts.');
            }
            $super = $this->db->prepare("SELECT COUNT(*) FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.name='super_admin'");
            $super->execute([(int)$userId]);
            if ((int)$super->fetchColumn() > 0) {
                throw new \DomainException('Super-administrator access is protected from this screen.');
            }
            $role = $this->db->prepare('SELECT id FROM roles WHERE name=? LIMIT 1');
            $role->execute([$roleName]);
            $roleId = $role->fetchColumn();
            if (!$roleId) throw new \DomainException('The requested staff role is not configured.');
            if ($operation === 'assign') {
                $change = $this->db->prepare('INSERT IGNORE INTO user_roles (user_id,role_id) VALUES (?,?)');
                $change->execute([(int)$userId,(int)$roleId]);
            } else {
                $change = $this->db->prepare('DELETE FROM user_roles WHERE user_id=? AND role_id=?');
                $change->execute([(int)$userId,(int)$roleId]);
            }
            if ($change->rowCount() > 0) {
                $this->audit('staff.role.'.$operation,'user',(string)$userId,['role'=>$roleName]);
            }
            $this->db->commit();
            $this->redirect('/admin?tab=staff');
        } catch (\DomainException $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            $this->show($e->getMessage(),'staff'); return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Veltron staff role governance failed: '.$e->getMessage());
            http_response_code(503); $this->show('Staff access could not be updated.','staff'); return true;
        }
    }

    private function staffRoles(): string
    {
        $staffQuery = $this->db->query("SELECT u.id,u.email,u.status,r.name AS role_name FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE r.name IN ('support','admin','super_admin') ORDER BY FIELD(r.name,'super_admin','admin','support'),u.email LIMIT 200");
        $rows = '';
        foreach ($staffQuery->fetchAll(PDO::FETCH_ASSOC) as $staff) {
            $action = '';
            if ($staff['role_name'] !== 'super_admin') {
                $action = '<form method="post" class="admin-inline-form">'.Csrf::field().'<input type="hidden" name="action" value="staff_role"><input type="hidden" name="user_id" value="'.(int)$staff['id'].'"><input type="hidden" name="role_name" value="'.$this->e($staff['role_name']).'"><input type="hidden" name="operation" value="revoke"><button class="workspace-signout" type="submit">Revoke role</button></form>';
            } else {
                $action = '<span class="workspace-footnote">Protected</span>';
            }
            $rows .= '<tr><td>'.$this->e($staff['email']).'</td><td>'.$this->e(ucfirst($staff['role_name'])).'</td><td>'.$this->e(ucfirst($staff['status'])).'</td><td>'.$action.'</td></tr>';
        }
        if ($rows === '') $rows = '<tr><td colspan="4" class="workspace-empty">No staff roles have been assigned.</td></tr>';

        $users = $this->db->query("SELECT u.id,u.email FROM users u WHERE u.status='active' AND u.email_verified_at IS NOT NULL AND NOT EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND r.name='super_admin') ORDER BY u.email LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
        $userOptions = '<option value="">Choose verified account</option>';
        foreach ($users as $user) $userOptions .= '<option value="'.(int)$user['id'].'">'.$this->e($user['email']).'</option>';
        return '<section class="finance-panel"><span class="section-kicker">SUPER-ADMIN GOVERNANCE</span><h2>Assign staff access</h2><p class="workspace-footnote">Only active, email-verified accounts can receive support or administrator access. Super-administrator promotion is intentionally unavailable here and remains a trusted out-of-band operation.</p><form method="post" class="admin-ticket-controls">'.Csrf::field().'<input type="hidden" name="action" value="staff_role"><input type="hidden" name="operation" value="assign"><label>Account<select name="user_id" required>'.$userOptions.'</select></label><label>Staff role<select name="role_name" required><option value="support">Support</option><option value="admin">Administrator</option></select></label><button class="button" type="submit">Grant access</button></form></section><section class="finance-panel"><div class="finance-panel-heading"><div><span class="section-kicker">CURRENT STAFF ACCESS</span><h2>Staff role assignments</h2></div></div><div class="workspace-table-wrap"><table><thead><tr><th>ACCOUNT</th><th>ROLE</th><th>STATUS</th><th>ACTION</th></tr></thead><tbody>'.$rows.'</tbody></table></div><p class="workspace-footnote">Role changes are written to the audit log. Permissions are recalculated from the database on each administration request.</p></section>';
    }

    private function changeServiceAvailability(): bool
    {
        if (!$this->can('services.catalog.manage')) return $this->forbidden();
        $serviceId = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT);
        $available = filter_var($_POST['available'] ?? null, FILTER_VALIDATE_INT);
        if (!$serviceId || !in_array($available, [0, 1], true)) {
            $this->show('Choose a valid service availability action.', 'services');
            return true;
        }
        try {
            $this->db->beginTransaction();
            $lock = $this->db->prepare('SELECT id,provider,provider_service_id,enabled_by_plan,available FROM provider_services WHERE id=? FOR UPDATE');
            $lock->execute([(int)$serviceId]);
            $service = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$service) throw new \DomainException('The selected provider service was not found.');
            if ($available === 1 && (int)$service['enabled_by_plan'] !== 1) {
                throw new \DomainException('This service is not enabled by the provider plan and cannot be made available.');
            }
            if ((int)$service['available'] !== $available) {
                $update = $this->db->prepare('UPDATE provider_services SET available=? WHERE id=?');
                $update->execute([$available, (int)$serviceId]);
                $this->audit(
                    $available === 1 ? 'service.availability.enabled' : 'service.availability.disabled',
                    'provider_service',
                    (string)$serviceId,
                    [
                        'provider' => $service['provider'],
                        'provider_service_id' => $service['provider_service_id'],
                        'previous_available' => (int)$service['available'],
                        'available' => $available,
                    ]
                );
            }
            $this->db->commit();
            $this->redirect('/admin?tab=services');
        } catch (\DomainException $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            $this->show($e->getMessage(), 'services');
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Veltron service availability update failed: '.$e->getMessage());
            http_response_code(503);
            $this->show('Service availability could not be updated.', 'services');
            return true;
        }
    }

    private function servicesCatalog(): string
    {
        $q = $this->db->query('SELECT id,provider,provider_service_id,name,category,description,enabled_by_plan,available,synced_at FROM provider_services ORDER BY provider,name LIMIT 200');
        $rows = '';
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $service) {
            $entitled = (int)$service['enabled_by_plan'] === 1;
            $available = (int)$service['available'] === 1;
            $state = $entitled ? 'Enabled by provider plan' : 'Not enabled by provider plan';
            $action = '<span class="workspace-footnote">Read only</span>';
            if ($this->can('services.catalog.manage')) {
                $next = $available ? 0 : 1;
                $disabled = ($next === 1 && !$entitled) ? ' disabled' : '';
                $label = $available ? 'Disable locally' : 'Make available';
                $action = '<form method="post" class="admin-inline-form">'.Csrf::field()
                    .'<input type="hidden" name="action" value="service_availability">'
                    .'<input type="hidden" name="service_id" value="'.(int)$service['id'].'">'
                    .'<input type="hidden" name="available" value="'.$next.'">'
                    .'<button class="workspace-signout" type="submit"'.$disabled.'>'.$label.'</button></form>';
            }
            $description = trim((string)($service['description'] ?? ''));
            $rows .= '<tr><td>'.$this->e($service['name'])
                .'<small class="admin-subline">'.$this->e((string)($service['category'] ?? 'Uncategorised')).'</small></td>'
                .'<td>'.$this->e($service['provider']).'<small class="admin-subline">ID: '.$this->e($service['provider_service_id']).'</small></td>'
                .'<td>'.$this->e($state).'</td>'
                .'<td>'.($available ? 'Available locally' : 'Unavailable locally').'</td>'
                .'<td>'.$this->e($description).'</td>'
                .'<td>'.$this->e(date('M j, Y H:i', strtotime($service['synced_at']))).'</td>'
                .'<td>'.$action.'</td></tr>';
        }
        if ($rows === '') $rows = '<tr><td colspan="7" class="workspace-empty">No provider services have been synchronized yet.</td></tr>';
        return '<section class="finance-panel"><span class="section-kicker">PROVIDER CATALOGUE</span><h2>Service availability</h2>'
            .'<p class="workspace-footnote">Provider plan entitlement and Veltron local availability are separate controls. A service can only be made locally available when the provider plan enables it. This screen does not sync the provider, change provider entitlements, set prices or submit purchases.</p>'
            .'<div class="workspace-table-wrap"><table><thead><tr><th>SERVICE</th><th>PROVIDER</th><th>PLAN ENTITLEMENT</th><th>VELTRON STATUS</th><th>DESCRIPTION</th><th>LAST SYNC</th><th>ACTION</th></tr></thead><tbody>'.$rows.'</tbody></table></div>'
            .'<p class="workspace-footnote">Showing up to 200 locally stored catalogue entries. Raw provider JSON is intentionally not displayed.</p></section>';
    }

    private function updateTicket(): bool
    {
        if (!$this->can('support.status.manage')) return $this->forbidden();
        $id = filter_var($_POST['ticket_id'] ?? null, FILTER_VALIDATE_INT);
        $status = (string)($_POST['status'] ?? '');
        $priority = (string)($_POST['priority'] ?? '');
        if (!$id || !in_array($status,['open','pending','resolved','closed'],true) || !in_array($priority,['low','normal','high','urgent'],true)) {
            $this->show('Choose a valid ticket status and priority.','support',(int)$id); return true;
        }
        try {
            $this->db->beginTransaction();
            $lock = $this->db->prepare('SELECT id,status,priority FROM support_tickets WHERE id=? FOR UPDATE');
            $lock->execute([(int)$id]);
            $ticket = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$ticket) throw new \DomainException('The selected ticket could not be found.');
            if ($ticket['status'] !== $status || $ticket['priority'] !== $priority) {
                $q = $this->db->prepare('UPDATE support_tickets SET status=?,priority=? WHERE id=?');
                $q->execute([$status,$priority,(int)$id]);
                $this->audit('support.ticket.updated','support_ticket',(string)$id,['previous_status'=>$ticket['status'],'status'=>$status,'previous_priority'=>$ticket['priority'],'priority'=>$priority]);
            }
            $this->db->commit();
            $this->redirect('/admin?tab=support&ticket='.(int)$id);
        } catch (\DomainException $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            $this->show($e->getMessage(),'support',(int)$id); return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Veltron admin ticket update failed: '.$e->getMessage());
            http_response_code(503); $this->show('Ticket status could not be updated.','support',(int)$id); return true;
        }
    }

    private function show(string $error = '', string $tab = '', ?int $ticketId = null): void
    {
        $tab = $tab !== '' ? $tab : (string)($_GET['tab'] ?? 'overview');
        if (!in_array($tab,['overview','users','support','audit','operations','staff','services','reconciliation'],true)) $tab='overview';
        $body = '<div class="finance-header"><div><span class="section-kicker">VELTRON · OPERATIONS</span><h1>Administration</h1><p>Role-gated operational tools and staff workflows.</p></div><a class="finance-back" href="/dashboard">← Dashboard</a></div>';
        if ($error !== '') $body .= '<p class="finance-error">'.$this->e($error).'</p>';
        $body .= '<nav class="admin-tabs"><a href="/admin">Overview</a>'.($this->can('users.read')?'<a href="/admin?tab=users">Users</a>':'').($this->can('support.read')?'<a href="/admin?tab=support">Support queue</a>':'').($this->can('audit.read')?'<a href="/admin?tab=audit">Audit log</a>':'').($this->can('operations.read')?'<a href="/admin?tab=operations">Operations</a>':'').($this->can('staff.roles.manage')?'<a href="/admin?tab=staff">Staff access</a>':'').($this->can('services.catalog.manage')?'<a href="/admin?tab=services">Services</a>':'').($this->can('payments.reconciliation.read')?'<a href="/admin?tab=reconciliation">Reconciliation</a>':'').'</nav>';
        if ($tab==='users' && $this->can('users.read')) $body .= $this->users();
        elseif ($tab==='support' && $this->can('support.read')) $body .= $this->support($ticketId ?? (filter_input(INPUT_GET,'ticket',FILTER_VALIDATE_INT) ?: null));
        elseif ($tab==='audit' && $this->can('audit.read')) $body .= $this->auditLog();
        elseif ($tab==='operations' && $this->can('operations.read')) $body .= $this->operations();
        elseif ($tab==='staff' && $this->can('staff.roles.manage')) $body .= $this->staffRoles();
        elseif ($tab==='services' && $this->can('services.catalog.manage')) $body .= $this->servicesCatalog();
        elseif ($tab==='reconciliation' && $this->can('payments.reconciliation.read')) $body .= $this->reconciliation();
        else $body .= $this->overview();
        $this->render($body);
    }

    private function overview(): string
    {
        $stats=[];
        foreach ([
            'Users'=>"SELECT COUNT(*) FROM users",
            'Active accounts'=>"SELECT COUNT(*) FROM users WHERE status='active'",
            'Open support tickets'=>"SELECT COUNT(*) FROM support_tickets WHERE status IN ('open','pending')",
            'Unresolved high priority'=>"SELECT COUNT(*) FROM support_tickets WHERE status IN ('open','pending') AND priority IN ('high','urgent')"
        ] as $label=>$sql) {
            try { $stats[]='<div class="admin-stat"><span>'.$this->e($label).'</span><strong>'.number_format((int)$this->db->query($sql)->fetchColumn()).'</strong></div>'; }
            catch (Throwable $e) { $stats[]='<div class="admin-stat"><span>'.$this->e($label).'</span><strong>—</strong></div>'; }
        }
        return '<section class="admin-stats">'.implode('',$stats).'</section><section class="finance-panel"><h2>Operations workspace</h2><p class="workspace-footnote">Use the tabs above to manage customer accounts, work the support queue and review administrative actions. Access is derived from database role permissions, not browser input.</p>'.($this->can('operations.read')?'<p><a class="text-link" href="/admin?tab=operations">Review orders, ledger activity, webhooks and provider API health →</a></p>':'').($this->can('payments.reconciliation.read')?'<p><a class="text-link" href="/admin?tab=reconciliation">Open reconciliation review queues →</a></p>':'').'</section>';
    }

    private function users(): string
    {
        $search = trim((string)($_GET['q'] ?? ''));
        $sql = "SELECT u.id,u.email,u.status,u.email_verified_at,u.created_at,COALESCE(p.display_name,'') AS display_name FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id";
        $params=[];
        if ($search !== '') { $sql .= ' WHERE u.email LIKE ? OR p.display_name LIKE ?'; $params=['%'.$search.'%','%'.$search.'%']; }
        $sql .= ' ORDER BY u.created_at DESC LIMIT 100';
        $q=$this->db->prepare($sql); $q->execute($params);
        $rows='';
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $u) {
            $action='';
            if($this->can('users.status.manage') && !in_array($u['status'],['pending','closed'],true)) {
                $next=$u['status']==='active'?'suspended':'active';
                $action='<form method="post">'.Csrf::field().'<input type="hidden" name="action" value="user_status"><input type="hidden" name="user_id" value="'.(int)$u['id'].'"><input type="hidden" name="status" value="'.$next.'"><button class="workspace-signout" type="submit">'.($next==='suspended'?'Suspend':'Reactivate').'</button></form>';
            }
            $rows.='<tr><td>'.(int)$u['id'].'</td><td>'.$this->e($u['email']).'<small class="admin-subline">'.$this->e($u['display_name']).'</small></td><td>'.$this->e(ucfirst($u['status'])).'</td><td>'.($u['email_verified_at']?'Verified':'Unverified').'</td><td>'.$this->e(date('M j, Y',strtotime($u['created_at']))).'</td><td>'.$action.'</td></tr>';
        }
        if($rows==='')$rows='<tr><td colspan="6" class="workspace-empty">No matching accounts.</td></tr>';
        return '<section class="finance-panel"><div class="finance-panel-heading"><div><span class="section-kicker">ACCOUNT DIRECTORY</span><h2>Customer accounts</h2></div></div><form method="get" class="admin-search"><input type="hidden" name="tab" value="users"><input name="q" maxlength="120" value="'.$this->e($search).'" placeholder="Search email or display name"><button class="button" type="submit">Search</button></form><div class="workspace-table-wrap"><table><thead><tr><th>ID</th><th>ACCOUNT</th><th>STATUS</th><th>EMAIL</th><th>JOINED</th><th>ACTION</th></tr></thead><tbody>'.$rows.'</tbody></table></div><p class="workspace-footnote">Staff and privileged accounts are protected from customer suspension actions. Suspended users have active sessions revoked.</p></section>';
    }

    private function support(?int $selected): string
    {
        $q=$this->db->query("SELECT t.id,t.ticket_ref,t.subject,t.status,t.priority,t.updated_at,u.email FROM support_tickets t JOIN users u ON u.id=t.user_id ORDER BY FIELD(t.status,'open','pending','resolved','closed'),FIELD(t.priority,'urgent','high','normal','low'),t.updated_at DESC LIMIT 100");
        $rows='';
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $t) $rows.='<tr><td><a href="/admin?tab=support&ticket='.(int)$t['id'].'">'.$this->e($t['ticket_ref']).'</a></td><td>'.$this->e($t['subject']).'<small class="admin-subline">'.$this->e($t['email']).'</small></td><td>'.$this->e(ucfirst($t['status'])).'</td><td>'.$this->e(ucfirst($t['priority'])).'</td><td>'.$this->e(date('M j, H:i',strtotime($t['updated_at']))).'</td></tr>';
        if($rows==='')$rows='<tr><td colspan="5" class="workspace-empty">No support tickets found.</td></tr>';
        $html='<section class="finance-panel"><div class="finance-panel-heading"><div><span class="section-kicker">CUSTOMER CARE</span><h2>Support queue</h2></div></div><div class="workspace-table-wrap"><table><thead><tr><th>REFERENCE</th><th>CUSTOMER / SUBJECT</th><th>STATUS</th><th>PRIORITY</th><th>UPDATED</th></tr></thead><tbody>'.$rows.'</tbody></table></div></section>';
        if(!$selected)return $html;
        $tq=$this->db->prepare('SELECT t.id,t.ticket_ref,t.subject,t.status,t.priority,u.email FROM support_tickets t JOIN users u ON u.id=t.user_id WHERE t.id=?');$tq->execute([$selected]);$ticket=$tq->fetch(PDO::FETCH_ASSOC);
        if(!$ticket)return $html.'<p class="finance-error">Ticket not found.</p>';
        $mq=$this->db->prepare('SELECT m.message_text,m.is_internal,m.created_at,COALESCE(u.email,\'Deleted account\') AS sender FROM support_messages m LEFT JOIN users u ON u.id=m.sender_user_id WHERE m.ticket_id=? ORDER BY m.created_at,m.id');$mq->execute([$selected]);
        $thread='';
        foreach($mq->fetchAll(PDO::FETCH_ASSOC) as $m) $thread.='<article class="support-message'.($m['is_internal']?' notification-unread':'').'"><p>'.$this->e($m['message_text']).'</p><small>'.$this->e($m['sender']).' · '.($m['is_internal']?'INTERNAL NOTE':'CUSTOMER / STAFF REPLY').' · '.$this->e(date('M j, Y H:i',strtotime($m['created_at']))).'</small></article>';
        $forms='';
        if($this->can('support.status.manage')) $forms.='<form method="post" class="admin-ticket-controls">'.Csrf::field().'<input type="hidden" name="action" value="ticket_update"><input type="hidden" name="ticket_id" value="'.$selected.'"><label>Status<select name="status">'.$this->options(['open','pending','resolved','closed'],$ticket['status']).'</select></label><label>Priority<select name="priority">'.$this->options(['low','normal','high','urgent'],$ticket['priority']).'</select></label><button class="button" type="submit">Update ticket</button></form>';
        if($this->can('support.reply') && !in_array($ticket['status'],['resolved','closed'],true)) $forms.='<form method="post" class="finance-form">'.Csrf::field().'<input type="hidden" name="action" value="ticket_reply"><input type="hidden" name="ticket_id" value="'.$selected.'"><label class="finance-description">Reply to '.$this->e($ticket['email']).'<textarea name="message" maxlength="10000" rows="4" required></textarea></label><button class="button" type="submit">Send customer reply</button></form>';
        if($this->can('support.internal_note') && !in_array($ticket['status'],['resolved','closed'],true)) $forms.='<form method="post" class="finance-form">'.Csrf::field().'<input type="hidden" name="action" value="ticket_internal"><input type="hidden" name="ticket_id" value="'.$selected.'"><label class="finance-description">Internal staff note<textarea name="message" maxlength="10000" rows="3" required></textarea></label><button class="workspace-signout" type="submit">Add internal note</button></form>';
        return $html.'<section class="finance-panel"><span class="section-kicker">'.$this->e($ticket['ticket_ref']).' · '.$this->e($ticket['email']).'</span><h2>'.$this->e($ticket['subject']).'</h2>'.$thread.$forms.'</section>';
    }

    /**
     * Read-only operational visibility. Payloads and request data are deliberately
     * omitted because they may contain personal data, credentials or provider secrets.
     */
    private function operations(): string
    {
        $sections = [
            'Recent orders' => [
                'sql' => "SELECT o.id,o.reference,o.provider,o.status,o.currency,o.amount_minor,o.created_at,u.email FROM orders o JOIN users u ON u.id=o.user_id ORDER BY o.created_at DESC,o.id DESC LIMIT 50",
                'headers' => ['REFERENCE','CUSTOMER','PROVIDER','STATUS','AMOUNT (MINOR)','CREATED'],
                'render' => static function(array $r, callable $e): string {
                    return '<tr><td>'.$e($r['reference']).'</td><td>'.$e($r['email']).'</td><td>'.$e($r['provider']).'</td><td>'.$e($r['status']).'</td><td>'.$e($r['currency']).' '.number_format((int)$r['amount_minor']).'</td><td>'.$e(date('M j, Y H:i',strtotime($r['created_at']))).'</td></tr>';
                },
            ],
            'Ledger transactions' => [
                'sql' => "SELECT id,reference,transaction_type,status,created_at,posted_at FROM ledger_transactions ORDER BY created_at DESC,id DESC LIMIT 50",
                'headers' => ['REFERENCE','TYPE','STATUS','CREATED','POSTED'],
                'render' => static function(array $r, callable $e): string {
                    return '<tr><td>'.$e($r['reference']).'</td><td>'.$e($r['transaction_type']).'</td><td>'.$e($r['status']).'</td><td>'.$e(date('M j, Y H:i',strtotime($r['created_at']))).'</td><td>'.($r['posted_at']?$e(date('M j, Y H:i',strtotime($r['posted_at']))):'—').'</td></tr>';
                },
            ],
            'Webhook events' => [
                'sql' => "SELECT provider,event_id,event_type,signature_valid,processed_at,received_at FROM webhook_events ORDER BY received_at DESC,id DESC LIMIT 50",
                'headers' => ['PROVIDER','EVENT ID','EVENT TYPE','SIGNATURE','PROCESSING','RECEIVED'],
                'render' => static function(array $r, callable $e): string {
                    return '<tr><td>'.$e($r['provider']).'</td><td>'.$e($r['event_id']).'</td><td>'.$e($r['event_type']).'</td><td>'.((int)$r['signature_valid']===1?'Valid':'Not verified').'</td><td>'.($r['processed_at']?$e(date('M j, H:i',strtotime($r['processed_at']))):'Pending').'</td><td>'.$e(date('M j, H:i',strtotime($r['received_at']))).'</td></tr>';
                },
            ],
            'Provider API activity' => [
                'sql' => "SELECT provider,operation,http_status,success,duration_ms,error_code,created_at FROM api_logs ORDER BY created_at DESC,id DESC LIMIT 50",
                'headers' => ['PROVIDER','OPERATION','HTTP','RESULT','DURATION','ERROR CODE','CREATED'],
                'render' => static function(array $r, callable $e): string {
                    return '<tr><td>'.$e($r['provider']).'</td><td>'.$e($r['operation']).'</td><td>'.$e((string)($r['http_status']??'—')).'</td><td>'.((int)$r['success']===1?'Success':'Failed').'</td><td>'.$e((string)($r['duration_ms']??'—')).'</td><td>'.$e((string)($r['error_code']??'—')).'</td><td>'.$e(date('M j, H:i',strtotime($r['created_at']))).'</td></tr>';
                },
            ],
        ];

        $html = '<section class="finance-panel"><span class="section-kicker">READ-ONLY MONITORING</span><h2>Financial and provider operations</h2><p class="workspace-footnote">This view reports persisted records only. It does not initiate payments, alter ledger entries, retry provider requests or mark webhooks as processed. Raw webhook payloads and provider responses are intentionally hidden.</p></section>';
        foreach ($sections as $title => $config) {
            try {
                $rows = '';
                $q = $this->db->query($config['sql']);
                foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $record) {
                    $rows .= $config['render']($record, fn($value): string => $this->e((string)$value));
                }
                if ($rows === '') $rows = '<tr><td colspan="'.count($config['headers']).'" class="workspace-empty">No records found.</td></tr>';
                $headers = '';
                foreach ($config['headers'] as $heading) $headers .= '<th>'.$this->e($heading).'</th>';
                $html .= '<section class="finance-panel"><div class="finance-panel-heading"><div><span class="section-kicker">LATEST 50 RECORDS</span><h2>'.$this->e($title).'</h2></div></div><div class="workspace-table-wrap"><table><thead><tr>'.$headers.'</tr></thead><tbody>'.$rows.'</tbody></table></div></section>';
            } catch (Throwable $exception) {
                error_log('Veltron operations read failed for '.$title.': '.$exception->getMessage());
                $html .= '<section class="finance-panel"><h2>'.$this->e($title).'</h2><p class="workspace-empty">This data source is not available. Confirm that the initial schema is applied.</p></section>';
            }
        }
        return $html;
    }

    private function reconciliation(): string
    {
        $checks = [
            'Pending orders older than 15 minutes' => [
                "SELECT reference,provider,status,currency,amount_minor,created_at FROM orders WHERE status='pending' AND created_at < UTC_TIMESTAMP() - INTERVAL 15 MINUTE ORDER BY created_at ASC LIMIT 100",
                ['REFERENCE','PROVIDER','STATUS','AMOUNT','CREATED'],
                static function(array $r, callable $e): string {
                    return '<tr><td>'.$e($r['reference']).'</td><td>'.$e($r['provider']).'</td><td>'.$e($r['status']).'</td><td>'.$e($r['currency']).' '.number_format((int)$r['amount_minor']).'</td><td>'.$e(date('M j, Y H:i',strtotime($r['created_at']))).'</td></tr>';
                },
            ],
            'Processing orders older than 30 minutes' => [
                "SELECT reference,provider,status,currency,amount_minor,updated_at FROM orders WHERE status='processing' AND updated_at < UTC_TIMESTAMP() - INTERVAL 30 MINUTE ORDER BY updated_at ASC LIMIT 100",
                ['REFERENCE','PROVIDER','STATUS','AMOUNT','LAST UPDATED'],
                static function(array $r, callable $e): string {
                    return '<tr><td>'.$e($r['reference']).'</td><td>'.$e($r['provider']).'</td><td>'.$e($r['status']).'</td><td>'.$e($r['currency']).' '.number_format((int)$r['amount_minor']).'</td><td>'.$e(date('M j, Y H:i',strtotime($r['updated_at']))).'</td></tr>';
                },
            ],
            'Unverified or invalid webhook signatures' => [
                "SELECT provider,event_id,event_type,received_at FROM webhook_events WHERE signature_valid=0 ORDER BY received_at ASC LIMIT 100",
                ['PROVIDER','EVENT ID','EVENT TYPE','RECEIVED'],
                static function(array $r, callable $e): string {
                    return '<tr><td>'.$e($r['provider']).'</td><td>'.$e($r['event_id']).'</td><td>'.$e($r['event_type']).'</td><td>'.$e(date('M j, Y H:i',strtotime($r['received_at']))).'</td></tr>';
                },
            ],
            'Verified webhooks not processed after 5 minutes' => [
                "SELECT provider,event_id,event_type,received_at FROM webhook_events WHERE signature_valid=1 AND processed_at IS NULL AND received_at < UTC_TIMESTAMP() - INTERVAL 5 MINUTE ORDER BY received_at ASC LIMIT 100",
                ['PROVIDER','EVENT ID','EVENT TYPE','RECEIVED'],
                static function(array $r, callable $e): string {
                    return '<tr><td>'.$e($r['provider']).'</td><td>'.$e($r['event_id']).'</td><td>'.$e($r['event_type']).'</td><td>'.$e(date('M j, Y H:i',strtotime($r['received_at']))).'</td></tr>';
                },
            ],
            'Pending ledger transactions older than 15 minutes' => [
                "SELECT reference,transaction_type,status,created_at FROM ledger_transactions WHERE status='pending' AND created_at < UTC_TIMESTAMP() - INTERVAL 15 MINUTE ORDER BY created_at ASC LIMIT 100",
                ['REFERENCE','TYPE','STATUS','CREATED'],
                static function(array $r, callable $e): string {
                    return '<tr><td>'.$e($r['reference']).'</td><td>'.$e($r['transaction_type']).'</td><td>'.$e($r['status']).'</td><td>'.$e(date('M j, Y H:i',strtotime($r['created_at']))).'</td></tr>';
                },
            ],
            'Posted ledger transactions with unbalanced currency entries' => [
                "SELECT lt.reference,lt.transaction_type,le.currency,COUNT(le.id) AS entry_count,COALESCE(SUM(CASE WHEN le.side='debit' THEN le.amount_minor ELSE 0 END),0) AS debits,COALESCE(SUM(CASE WHEN le.side='credit' THEN le.amount_minor ELSE 0 END),0) AS credits FROM ledger_transactions lt LEFT JOIN ledger_entries le ON le.transaction_id=lt.id WHERE lt.status='posted' GROUP BY lt.id,lt.reference,lt.transaction_type,le.currency HAVING debits<>credits OR entry_count<2 ORDER BY lt.id DESC LIMIT 100",
                ['REFERENCE','TYPE','CURRENCY','ENTRIES','DEBITS (MINOR)','CREDITS (MINOR)'],
                static function(array $r, callable $e): string {
                    return '<tr><td>'.$e($r['reference']).'</td><td>'.$e($r['transaction_type']).'</td><td>'.$e($r['currency']).'</td><td>'.$e((string)$r['entry_count']).'</td><td>'.$e((string)$r['debits']).'</td><td>'.$e((string)$r['credits']).'</td></tr>';
                },
            ],
        ];

        $html = '<section class="finance-panel"><span class="section-kicker">RECONCILIATION REVIEW · READ ONLY</span><h2>Items requiring investigation</h2><p class="workspace-footnote">These are age- and integrity-based review queues, not proof of a payment mismatch. Order records are not yet linked to ledger transactions by a verified order-to-ledger foreign key, and webhook events are not automatically matched to orders. Confirm each item against the payment provider and source records before taking action. This page cannot retry, refund, post, reverse, edit or mark records as reconciled.</p></section>';
        foreach ($checks as $title => [$sql,$headings,$render]) {
            try {
                $rows = '';
                foreach ($this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $record) {
                    $rows .= $render($record, fn($value): string => $this->e((string)$value));
                }
                if ($rows === '') $rows = '<tr><td colspan="'.count($headings).'" class="workspace-empty">No items currently match this review rule.</td></tr>';
                $ths = '';
                foreach ($headings as $heading) $ths .= '<th>'.$this->e($heading).'</th>';
                $html .= '<section class="finance-panel"><div class="finance-panel-heading"><div><span class="section-kicker">MAXIMUM 100 ITEMS</span><h2>'.$this->e($title).'</h2></div></div><div class="workspace-table-wrap"><table><thead><tr>'.$ths.'</tr></thead><tbody>'.$rows.'</tbody></table></div></section>';
            } catch (Throwable $exception) {
                error_log('Veltron reconciliation review failed for '.$title.': '.$exception->getMessage());
                $html .= '<section class="finance-panel"><h2>'.$this->e($title).'</h2><p class="workspace-empty">This review source is unavailable. Confirm that the initial schema and required migrations are applied.</p></section>';
            }
        }
        return $html;
    }

    private function auditLog(): string
    {
        $q=$this->db->query('SELECT a.action,a.entity_type,a.entity_id,a.created_at,u.email FROM audit_logs a LEFT JOIN users u ON u.id=a.actor_user_id ORDER BY a.created_at DESC,a.id DESC LIMIT 100');
        $rows='';
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $a) $rows.='<tr><td>'.$this->e($a['action']).'</td><td>'.$this->e((string)$a['entity_type']).' #'.$this->e((string)$a['entity_id']).'</td><td>'.$this->e((string)($a['email']??'System')).'</td><td>'.$this->e(date('M j, Y H:i',strtotime($a['created_at']))).'</td></tr>';
        if($rows==='')$rows='<tr><td colspan="4" class="workspace-empty">No audit events recorded.</td></tr>';
        return '<section class="finance-panel"><div class="finance-panel-heading"><div><span class="section-kicker">SECURITY & GOVERNANCE</span><h2>Recent audit events</h2></div></div><div class="workspace-table-wrap"><table><thead><tr><th>ACTION</th><th>ENTITY</th><th>ACTOR</th><th>DATE</th></tr></thead><tbody>'.$rows.'</tbody></table></div></section>';
    }

    private function audit(string $action,string $type,string $id,array $metadata): void
    {
        $q=$this->db->prepare('INSERT INTO audit_logs (actor_user_id,action,entity_type,entity_id,metadata) VALUES (?,?,?,?,?)');
        $q->execute([$this->actorId,$action,$type,$id,json_encode($metadata,JSON_THROW_ON_ERROR)]);
    }
    private function options(array $values,string $selected): string
    {
        $html=''; foreach($values as $v)$html.='<option value="'.$v.'"'.($v===$selected?' selected':'').'>'.ucfirst($v).'</option>'; return $html;
    }
    private function can(string $permission): bool { return isset($this->permissions[$permission]); }
    private function forbidden(): bool { http_response_code(403); $this->show('You do not have permission to perform that action.'); return true; }
    private function e(string $v): string { return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
    private function render(string $body): void
    {
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Administration · Veltron Digital</title><link rel="stylesheet" href="/assets/css/app.css"></head><body class="workspace-body"><nav class="workspace-nav"><a class="brand" href="/"><span class="brand-mark">V<span>.</span></span><span class="brand-name">VELTRON<span>DIGITAL</span></span></a><a href="/dashboard">Dashboard</a></nav><main class="workspace-main">'.$body.'</main><footer class="workspace-footer">© '.gmdate('Y').' Veltron Digital</footer></body></html>';
    }
    private function redirect(string $path): never { header('Location: '.$path,true,303); exit; }
}
