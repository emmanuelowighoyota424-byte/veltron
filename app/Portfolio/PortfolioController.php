<?php
declare(strict_types=1);

namespace Veltron\\Portfolio;

use PDO;
use Veltron\\Security\\Csrf;

final class PortfolioController
{
    public function __construct(private readonly PDO $db) {}

    public function handle(string $method): bool
    {
        if (empty($_SESSION['user_id'])) $this->redirect('/login');
        $userId = (int) $_SESSION['user_id'];
        $session = $this->db->prepare('SELECT id FROM user_sessions WHERE id=? AND user_id=? AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP() LIMIT 1');
        $session->execute([hash('sha256', session_id()), $userId]);
        if (!$session->fetchColumn()) { $_SESSION=[]; session_destroy(); $this->redirect('/login'); }
        $user = $this->db->prepare("SELECT id FROM users WHERE id=? AND status='active' AND email_verified_at IS NOT NULL LIMIT 1");
        $user->execute([$userId]);
        if (!$user->fetchColumn()) $this->redirect('/login');

        if ($method === 'POST') {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                http_response_code(419);
                $this->render('<section class="finance-panel"><h1>Session expired</h1><p>Refresh and try again.</p><a href="/portfolio">Return to portfolio</a></section>');
                return true;
            }
            return $this->recordTrade($userId);
        }
        $this->show($userId);
        return true;
    }

    private function recordTrade(int $userId): bool
    {
        $symbol = strtoupper(trim((string)($_POST['symbol'] ?? '')));
        $name = trim((string)($_POST['asset_name'] ?? ''));
        $type = (string)($_POST['transaction_type'] ?? '');
        $quantity = trim((string)($_POST['quantity'] ?? ''));
        $price = trim((string)($_POST['unit_price'] ?? ''));
        $currency = strtoupper(trim((string)($_POST['currency'] ?? 'NGN')));
        $date = (string)($_POST['occurred_at'] ?? '');
        $notes = trim((string)($_POST['notes'] ?? ''));
        $errors = [];
        if (!preg_match('/^[A-Z0-9][A-Z0-9._-]{0,31}$/D', $symbol)) $errors[]='Enter a valid asset symbol (up to 32 characters).';
        if ($name === '' || strlen($name)>120) $errors[]='Enter an asset name of up to 120 characters.';
        if (!in_array($type,['buy','sell'],true)) $errors[]='Choose buy or sell.';
        if (!preg_match('/^(?:0|[1-9][0-9]{0,17})(?:\.[0-9]{1,12})?$/D',$quantity) || (float)$quantity<=0) $errors[]='Enter a positive quantity with up to 12 decimal places.';
        if (!preg_match('/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,3})?$/D',$price) || (float)$price<=0) $errors[]='Enter a positive unit price.';
        if (!preg_match('/^[A-Z]{3}$/D',$currency)) $errors[]='Enter a three-letter currency code.';
        if (!$this->validDate($date)) $errors[]='Choose a valid transaction date (not in the future).';
        if (strlen($notes)>255) $errors[]='Notes must be 255 characters or fewer.';
        if ($errors) { $this->show($userId,implode(' ',$errors),$_POST); return true; }

        $digits=$this->currencyDigits($currency);
        $priceParts=explode('.',$price,2);
        if (strlen($priceParts[1] ?? '')>$digits) { $this->show($userId,'This currency accepts at most '.$digits.' decimal places.',$_POST); return true; }
        $whole=(int)$priceParts[0];
        $minor=($whole*(10**$digits))+(int)str_pad($priceParts[1] ?? '',$digits,'0');
        if ($minor<1 || $minor>9000000000000000000) { $this->show($userId,'Unit price is outside the supported range.',$_POST); return true; }

        try {
            $this->db->beginTransaction();
            $portfolioQ=$this->db->prepare('SELECT id FROM portfolios WHERE user_id=? ORDER BY id LIMIT 1 FOR UPDATE');
            $portfolioQ->execute([$userId]);
            $portfolioId=$portfolioQ->fetchColumn();
            if (!$portfolioId) {
                $create=$this->db->prepare('INSERT INTO portfolios (user_id,name,base_currency) VALUES (?,\'My portfolio\',?)');
                $create->execute([$userId,$currency]);
                $portfolioId=(int)$this->db->lastInsertId();
            }
            $assetQ=$this->db->prepare('SELECT id,asset_name,quantity FROM portfolio_assets WHERE portfolio_id=? AND asset_symbol=? FOR UPDATE');
            $assetQ->execute([(int)$portfolioId,$symbol]);
            $asset=$assetQ->fetch(PDO::FETCH_ASSOC);
            if (!$asset) {
                if ($type==='sell') throw new \\DomainException('You cannot sell an asset that is not in your portfolio.');
                $createAsset=$this->db->prepare('INSERT INTO portfolio_assets (portfolio_id,asset_symbol,asset_name,quantity) VALUES (?,?,?,0)');
                $createAsset->execute([(int)$portfolioId,$symbol,$name]);
                $assetId=(int)$this->db->lastInsertId();
                $current='0';
            } else {
                $assetId=(int)$asset['id'];
                $current=(string)$asset['quantity'];
                if ($asset['asset_name']!==$name) {
                    $rename=$this->db->prepare('UPDATE portfolio_assets SET asset_name=? WHERE id=?');
                    $rename->execute([$name,$assetId]);
                }
            }
            if ($type==='sell' && $this->decimalCompare($quantity,$current)>0) throw new \\DomainException('Sale quantity exceeds your recorded holdings ('.$current.').');
            $tx=$this->db->prepare('INSERT INTO portfolio_transactions (portfolio_asset_id,transaction_type,quantity,unit_price_minor,currency,occurred_at,notes) VALUES (?,?,?,?,?,?,?)');
            $tx->execute([$assetId,$type,$quantity,$minor,$currency,$date.' 12:00:00',$notes!==''?$notes:null]);
            $operator=$type==='buy'?'+':'-';
            $update=$this->db->prepare('UPDATE portfolio_assets SET quantity=quantity '.$operator.' CAST(? AS DECIMAL(30,12)) WHERE id=?');
            $update->execute([$quantity,$assetId]);
            $this->db->commit();
            $this->redirect('/portfolio');
        } catch (\\DomainException $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            $this->show($userId,$e->getMessage(),$_POST);
            return true;
        } catch (\\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Veltron portfolio transaction failed: '.$e->getMessage());
            http_response_code(503);
            $this->show($userId,'We could not save that transaction. Please try again.',$_POST);
            return true;
        }
    }

    private function show(int $userId,string $error='',array $old=[]): void
    {
        $q=$this->db->prepare('SELECT a.id,a.asset_symbol,a.asset_name,a.quantity, p.base_currency FROM portfolio_assets a JOIN portfolios p ON p.id=a.portfolio_id WHERE p.user_id=? ORDER BY a.asset_symbol');
        $q->execute([$userId]);
        $assets=$q->fetchAll(PDO::FETCH_ASSOC);
        $rows='';
        foreach($assets as $asset) {
            $rows.='<tr><td><strong>'.$this->e((string)$asset['asset_symbol']).'</strong></td><td>'.$this->e((string)$asset['asset_name']).'</td><td>'. $this->e(rtrim(rtrim(number_format((float)$asset['quantity'],12,'.',''),'0'),'.')).'</td><td>'.$this->e((string)$asset['base_currency']).'</td></tr>';
        }
        if($rows==='') $rows='<tr><td colspan="4" class="finance-empty">No holdings yet. Record your first buy below.</td></tr>';
        $history=$this->db->prepare('SELECT a.asset_symbol,t.transaction_type,t.quantity,t.unit_price_minor,t.currency,t.occurred_at FROM portfolio_transactions t JOIN portfolio_assets a ON a.id=t.portfolio_asset_id JOIN portfolios p ON p.id=a.portfolio_id WHERE p.user_id=? ORDER BY t.occurred_at DESC,t.id DESC LIMIT 50');
        $history->execute([$userId]);
        $historyRows='';
        foreach($history->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $historyRows.='<tr><td>'.$this->e(date('M j, Y',strtotime((string)$t['occurred_at']))).'</td><td>'.$this->e((string)$t['asset_symbol']).'</td><td>'.$this->e(ucfirst((string)$t['transaction_type'])).'</td><td>'.$this->e(rtrim(rtrim(number_format((float)$t['quantity'],12,'.',''),'0'),'.')).'</td><td>'.$this->e($t['currency'].' '.$this->formatMinor((int)$t['unit_price_minor'],(string)$t['currency'])).'</td></tr>';
        }
        if($historyRows==='') $historyRows='<tr><td colspan="5" class="finance-empty">Your buy and sell records will appear here.</td></tr>';
        $body='<div class="finance-header"><div><span class="section-kicker">VELTRON · INVESTMENT TRACKER</span><h1>Track what you own.</h1><p>Record asset purchases and sales; holdings update from your entries.</p></div><a class="finance-back" href="/dashboard">← Dashboard</a></div>'.
        ($error!==''?'<p class="finance-error">'.$this->e($error).'</p>':'').
        '<section class="finance-panel"><div class="finance-panel-heading"><div><span class="section-kicker">CURRENT HOLDINGS</span><h2>Your recorded assets</h2></div><span class="finance-count">'.count($assets).' assets</span></div><div class="workspace-table-wrap"><table><thead><tr><th>SYMBOL</th><th>ASSET</th><th>QUANTITY</th><th>PORTFOLIO CURRENCY</th></tr></thead><tbody>'.$rows.'</tbody></table></div></section>
        <section class="finance-panel"><div class="finance-panel-heading"><div><span class="section-kicker">NEW TRANSACTION</span><h2>Record a buy or sell</h2></div></div>
        <form method="post" class="finance-form">'.Csrf::field().'
        <label>Asset symbol<input name="symbol" maxlength="32" placeholder="e.g. BTC, AAPL" value="'.$this->e((string)($old['symbol']??'')).'" required></label>
        <label>Asset name<input name="asset_name" maxlength="120" placeholder="Bitcoin, Apple Inc." value="'.$this->e((string)($old['asset_name']??'')).'" required></label>
        <label>Transaction<select name="transaction_type"><option value="buy"'.(($old['transaction_type']??'buy')==='buy'?' selected':'').'>Buy</option><option value="sell"'.(($old['transaction_type']??'')==='sell'?' selected':'').'>Sell</option></select></label>
        <label>Quantity<input name="quantity" inputmode="decimal" placeholder="0.00000000" value="'.$this->e((string)($old['quantity']??'')).'" required></label>
        <label>Unit price<input name="unit_price" inputmode="decimal" placeholder="0.00" value="'.$this->e((string)($old['unit_price']??'')).'" required></label>
        <label>Price currency<input name="currency" maxlength="3" pattern="[A-Za-z]{3}" value="'.$this->e((string)($old['currency']??'NGN')).'" required></label>
        <label>Date<input type="date" name="occurred_at" value="'.$this->e((string)($old['occurred_at']??gmdate('Y-m-d'))).'" required></label>
        <label class="finance-description">Notes (optional)<input name="notes" maxlength="255" value="'.$this->e((string)($old['notes']??'')).'" placeholder="Exchange, broker or other details"></label>
        <button class="button" type="submit">Save transaction ↗</button></form></section>
        <section class="finance-panel"><div class="finance-panel-heading"><div><span class="section-kicker">ACTIVITY</span><h2>Recent transactions</h2></div><span class="finance-count">Last 50 entries</span></div><div class="workspace-table-wrap"><table><thead><tr><th>DATE</th><th>ASSET</th><th>TYPE</th><th>QUANTITY</th><th>UNIT PRICE</th></tr></thead><tbody>'.$historyRows.'</tbody></table></div></section>
        <p class="workspace-footnote">Holdings are calculated from your manually recorded buys and sells. Market value, returns and profit/loss are not shown because no verified live pricing source is connected. This tracker does not represent custody or a brokerage account.</p>';
        $this->render($body);
    }

    private function decimalCompare(string $a,string $b): int
    {
        [$aw,$af]=array_pad(explode('.',$a,2),2,''); [$bw,$bf]=array_pad(explode('.',$b,2),2,'');
        $aw=ltrim($aw,'0')?:'0'; $bw=ltrim($bw,'0')?:'0';
        if(strlen($aw)!==strlen($bw)) return strlen($aw)<=>strlen($bw);
        $cmp=strcmp($aw,$bw); if($cmp!==0) return $cmp<=>0;
        $cmp=strcmp(str_pad($af,12,'0'),str_pad($bf,12,'0')); return $cmp<=>0;
    }
    private function currencyDigits(string $c): int
    {
        if(in_array($c,['BIF','CLP','DJF','GNF','ISK','JPY','KMF','KRW','PYG','RWF','UGX','VND','VUV','XAF','XOF','XPF'],true)) return 0;
        if(in_array($c,['BHD','IQD','JOD','KWD','LYD','OMR','TND'],true)) return 3;
        return 2;
    }
    private function formatMinor(int $minor,string $currency): string
    {
        $d=$this->currencyDigits($currency); return number_format($minor/(10**$d),$d);
    }
    private function validDate(string $date): bool
    {
        $d=\\DateTimeImmutable::createFromFormat('!Y-m-d',$date,new \\DateTimeZone('UTC'));
        return $d!==false && $d->format('Y-m-d')===$date && $date<=gmdate('Y-m-d');
    }
    private function e(string $v): string { return htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
    private function render(string $body): void
    {
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Portfolio · Veltron Digital</title><link rel="stylesheet" href="/assets/css/app.css"></head><body class="workspace-body"><nav class="workspace-nav"><a class="brand" href="/"><span class="brand-mark">V<span>.</span></span><span class="brand-name">VELTRON<span>DIGITAL</span></span></a><a href="/dashboard">Dashboard</a></nav><main class="workspace-main">'.$body.'</main><footer class="workspace-footer">© '.gmdate('Y').' Veltron Digital</footer></body></html>';
    }
    private function redirect(string $path): never { header('Location: '.$path,true,303); exit; }
}
