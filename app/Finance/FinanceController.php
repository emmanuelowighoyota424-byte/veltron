<?php
declare(strict_types=1);

namespace Veltron\Finance;

use PDO;
use Throwable;
use Veltron\Security\Csrf;

final class FinanceController
{
    private const CATEGORIES = [
        'income' => ['Salary','Business','Freelance','Investment','Gift','Other'],
        'expense' => ['Food','Transport','Housing','Utilities','Shopping','Health','Education','Business','Other'],
    ];

    public function __construct(private readonly PDO $db) {}

    public function handle(string $method): bool
    {
        if (empty($_SESSION['user_id'])) {
            $this->redirect('/login');
        }

        $session = $this->db->prepare('SELECT id FROM user_sessions WHERE id=? AND user_id=? AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP() LIMIT 1');
        $session->execute([hash('sha256', session_id()), (int)$_SESSION['user_id']]);
        if (!$session->fetchColumn()) {
            $_SESSION = [];
            session_destroy();
            $this->redirect('/login');
        }

        $user = $this->db->prepare("SELECT id FROM users WHERE id=? AND status='active' AND email_verified_at IS NOT NULL LIMIT 1");
        $user->execute([(int)$_SESSION['user_id']]);
        if (!$user->fetchColumn()) $this->redirect('/login');

        if ($method === 'POST') {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                http_response_code(419);
                $this->render('Session expired', '<div class="finance-panel"><h1>Session expired</h1><p>Refresh the page and try again.</p><a href="/finance">Return to finance</a></div>');
                return true;
            }
            return $this->createRecord();
        }

        $this->show();
        return true;
    }

    private function createRecord(): bool
    {
        $type = (string)($_POST['record_type'] ?? '');
        $category = trim((string)($_POST['category'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $currency = strtoupper(trim((string)($_POST['currency'] ?? 'NGN')));
        $amountInput = trim((string)($_POST['amount'] ?? ''));
        $date = (string)($_POST['occurred_on'] ?? '');
        $errors = [];

        if (!isset(self::CATEGORIES[$type])) $errors[] = 'Choose income or expense.';
        if (isset(self::CATEGORIES[$type]) && !in_array($category, self::CATEGORIES[$type], true)) $errors[] = 'Choose a valid category.';
        if (!preg_match('/^[A-Z]{3}$/D', $currency)) $errors[] = 'Enter a valid three-letter currency code.';
        if (strlen($description) > 255) $errors[] = 'Description must be 255 characters or fewer.';
        if (!$this->validDate($date)) $errors[] = 'Choose a valid transaction date.';

        $minor = null;
        if (preg_match('/^(?:0|[1-9][0-9]{0,11})(?:\.([0-9]{1,3}))?$/D', $amountInput, $match)) {
            $digits = $this->currencyDigits($currency);
            $fraction = $match[1] ?? '';
            if (strlen($fraction) > $digits) {
                $errors[] = 'This currency accepts at most '.$digits.' decimal places.';
            } else {
                $whole = (int)strtok($amountInput, '.');
                $fraction = str_pad($fraction, $digits, '0');
                $minor = ($whole * (10 ** $digits)) + ($digits > 0 ? (int)$fraction : 0);
                if ($minor < 1 || $minor > 9000000000000000000) $errors[] = 'Enter an amount greater than zero within the supported limit.';
            }
        } else {
            $errors[] = 'Enter a positive amount using digits and an optional decimal point.';
        }

        if ($errors) {
            $this->show(implode(' ', $errors), $_POST);
            return true;
        }

        $insert = $this->db->prepare('INSERT INTO financial_records (user_id,record_type,category,description,amount_minor,currency,occurred_on) VALUES (?,?,?,?,?,?,?)');
        $insert->execute([(int)$_SESSION['user_id'], $type, $category, $description !== '' ? $description : null, $minor, $currency, $date]);
        $this->redirect('/finance');
    }

    private function show(string $error = '', array $old = []): void
    {
        $userId = (int)$_SESSION['user_id'];
        $month = gmdate('Y-m');
        $summary = $this->db->prepare("SELECT currency, record_type, SUM(amount_minor) AS total_minor FROM financial_records WHERE user_id=? AND occurred_on>=? AND occurred_on<? GROUP BY currency,record_type ORDER BY currency,record_type");
        $summary->execute([$userId, $month.'-01', gmdate('Y-m-d', strtotime($month.'-01 +1 month'))]);
        $totals = [];
        foreach ($summary->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $totals[$row['currency']][$row['record_type']] = (int)$row['total_minor'];
        }

        $q = $this->db->prepare('SELECT record_type,category,description,amount_minor,currency,occurred_on FROM financial_records WHERE user_id=? ORDER BY occurred_on DESC,id DESC LIMIT 50');
        $q->execute([$userId]);
        $rows = '';
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $record) {
            $rows .= '<tr><td>'.htmlspecialchars(date('M j, Y', strtotime($record['occurred_on'])), ENT_QUOTES, 'UTF-8').'</td><td>'.htmlspecialchars(ucfirst($record['record_type']), ENT_QUOTES, 'UTF-8').'</td><td>'.htmlspecialchars($record['category'], ENT_QUOTES, 'UTF-8').'</td><td>'.htmlspecialchars((string)($record['description'] ?? '—'), ENT_QUOTES, 'UTF-8').'</td><td>'.htmlspecialchars($record['currency'].' '.$this->formatMinor((int)$record['amount_minor'], $record['currency']), ENT_QUOTES, 'UTF-8').'</td></tr>';
        }
        if ($rows === '') $rows = '<tr><td colspan="5" class="finance-empty">No records yet. Add your first income or expense above.</td></tr>';

        $cards = '';
        if (!$totals) $cards = '<div class="finance-summary-card"><span>THIS MONTH</span><strong>No records yet</strong><small>Totals appear after you add records.</small></div>';
        foreach ($totals as $currency => $values) {
            $income = $values['income'] ?? 0;
            $expense = $values['expense'] ?? 0;
            $cards .= '<div class="finance-summary-card"><span>'.htmlspecialchars($currency, ENT_QUOTES, 'UTF-8').' · THIS MONTH</span><strong>'.htmlspecialchars($this->formatMinor($income, $currency), ENT_QUOTES, 'UTF-8').'</strong><small>Income</small><strong class="finance-expense">'.htmlspecialchars($this->formatMinor($expense, $currency), ENT_QUOTES, 'UTF-8').'</strong><small>Expenses</small></div>';
        }

        $type = (string)($old['record_type'] ?? 'expense');
        $currency = strtoupper((string)($old['currency'] ?? 'NGN'));
        $categories = self::CATEGORIES[$type] ?? self::CATEGORIES['expense'];
        $options = '';
        foreach ($categories as $category) {
            $selected = (string)($old['category'] ?? '') === $category ? ' selected' : '';
            $options .= '<option value="'.htmlspecialchars($category, ENT_QUOTES, 'UTF-8').'"'.$selected.'>'.htmlspecialchars($category, ENT_QUOTES, 'UTF-8').'</option>';
        }
        $body = '<div class="finance-header"><div><span class="section-kicker">VELTRON · PERSONAL FINANCE</span><h1>Know where it goes.</h1><p>Record your income and expenses in one private place.</p></div><a class="finance-back" href="/dashboard">← Dashboard</a></div>
        '.($error !== '' ? '<p class="finance-error">'.htmlspecialchars($error, ENT_QUOTES, 'UTF-8').'</p>' : '').'
        <section class="finance-summary">'.$cards.'</section>
        <section class="finance-panel"><div class="finance-panel-heading"><div><span class="section-kicker">NEW RECORD</span><h2>Add income or expense</h2></div></div>
        <form method="post" class="finance-form">'.Csrf::field().'
        <label>Record type<select name="record_type" id="finance-type"><option value="expense"'.($type==='expense'?' selected':'').'>Expense</option><option value="income"'.($type==='income'?' selected':'').'>Income</option></select></label>
        <label>Category<select name="category" id="finance-category" required>'.$options.'</select></label>
        <label>Amount<input name="amount" inputmode="decimal" placeholder="0.00" value="'.htmlspecialchars((string)($old['amount'] ?? ''), ENT_QUOTES, 'UTF-8').'" required></label>
        <label>Currency<input name="currency" maxlength="3" pattern="[A-Za-z]{3}" value="'.htmlspecialchars($currency, ENT_QUOTES, 'UTF-8').'" required></label>
        <label>Date<input type="date" name="occurred_on" value="'.htmlspecialchars((string)($old['occurred_on'] ?? gmdate('Y-m-d')), ENT_QUOTES, 'UTF-8').'" required></label>
        <label class="finance-description">Description (optional)<input name="description" maxlength="255" value="'.htmlspecialchars((string)($old['description'] ?? ''), ENT_QUOTES, 'UTF-8').'" placeholder="What was this for?"></label>
        <button class="button" type="submit">Save record ↗</button></form></section>
        <section class="finance-panel"><div class="finance-panel-heading"><div><span class="section-kicker">YOUR ACTIVITY</span><h2>Recent records</h2></div><span class="finance-count">Last 50 entries</span></div><div class="workspace-table-wrap"><table><thead><tr><th>DATE</th><th>TYPE</th><th>CATEGORY</th><th>DESCRIPTION</th><th>AMOUNT</th></tr></thead><tbody>'.$rows.'</tbody></table></div></section>
        <p class="workspace-footnote">These are personal records you enter manually. They are not bank statements, verified balances, or ledger-backed wallet transactions.</p>';
        $this->render('Personal finance', $body);
    }

    private function currencyDigits(string $currency): int
    {
        if (in_array($currency, ['BIF','CLP','DJF','GNF','ISK','JPY','KMF','KRW','PYG','RWF','UGX','VND','VUV','XAF','XOF','XPF'], true)) return 0;
        if (in_array($currency, ['BHD','IQD','JOD','KWD','LYD','OMR','TND'], true)) return 3;
        return 2;
    }

    private function formatMinor(int $minor, string $currency): string
    {
        return number_format($minor / (10 ** $this->currencyDigits($currency)), $this->currencyDigits($currency));
    }

    private function validDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC'));
        return $parsed !== false && $parsed->format('Y-m-d') === $date && $date <= gmdate('Y-m-d');
    }

    private function render(string $title, string $body): void
    {
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.htmlspecialchars($title, ENT_QUOTES, 'UTF-8').' · Veltron Digital</title><link rel="stylesheet" href="/assets/css/app.css"></head><body class="workspace-body"><nav class="workspace-nav"><a class="brand" href="/"><span class="brand-mark">V<span>.</span></span><span class="brand-name">VELTRON<span>DIGITAL</span></span></a><a href="/dashboard">Dashboard</a></nav><main class="workspace-main">'.$body.'</main><footer class="workspace-footer">© '.gmdate('Y').' Veltron Digital</footer></body></html>';
    }

    private function redirect(string $path): never
    {
        header('Location: '.$path, true, 303);
        exit;
    }
}
