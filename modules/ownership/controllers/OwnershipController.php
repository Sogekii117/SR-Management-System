<?php

namespace Modules\Ownership\Controllers;

use App\Core\ActivityLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Validator;
use App\Services\FinanceService;

class OwnershipController extends Controller
{
    public function index(): void
    {
        $pdo = Database::connection();
        $owners = $pdo->query('SELECT o.*, u.username FROM owners o LEFT JOIN users u ON u.id = o.user_id ORDER BY o.id')->fetchAll();

        // Latest share per owner
        foreach ($owners as &$owner) {
            $stmt = $pdo->prepare(
                'SELECT * FROM ownership_shares WHERE owner_id = ? ORDER BY effective_date DESC, id DESC LIMIT 1'
            );
            $stmt->execute([$owner['id']]);
            $owner['current_share'] = $stmt->fetch() ?: null;

            $owner['contributed'] = (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM capital_contributions WHERE owner_id = " . (int) $owner['id'])->fetchColumn();
            $owner['withdrawn'] = (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM owner_withdrawals WHERE owner_id = " . (int) $owner['id'])->fetchColumn();
            $owner['distributed'] = (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM profit_distributions WHERE owner_id = " . (int) $owner['id'])->fetchColumn();
        }
        unset($owner);

        $shareTotal = array_sum(array_map(fn ($o) => (float) ($o['current_share']['share_percent'] ?? 0), $owners));

        $contributions = $pdo->query(
            'SELECT cc.*, o.name AS owner_name, fa.name AS account_name FROM capital_contributions cc
             JOIN owners o ON o.id = cc.owner_id LEFT JOIN financial_accounts fa ON fa.id = cc.account_id
             ORDER BY cc.id DESC LIMIT 50'
        )->fetchAll();
        $withdrawals = $pdo->query(
            'SELECT w.*, o.name AS owner_name, fa.name AS account_name FROM owner_withdrawals w
             JOIN owners o ON o.id = w.owner_id LEFT JOIN financial_accounts fa ON fa.id = w.account_id
             ORDER BY w.id DESC LIMIT 50'
        )->fetchAll();
        $distributions = $pdo->query(
            'SELECT d.*, o.name AS owner_name, fa.name AS account_name FROM profit_distributions d
             JOIN owners o ON o.id = d.owner_id LEFT JOIN financial_accounts fa ON fa.id = d.account_id
             ORDER BY d.id DESC LIMIT 50'
        )->fetchAll();

        $this->view('ownership/index', [
            'pageTitle'   => 'Business Ownership',
            'owners'      => $owners,
            'shareTotal'  => $shareTotal,
            'contributions' => $contributions,
            'withdrawals' => $withdrawals,
            'distributions' => $distributions,
            'accounts'    => $pdo->query('SELECT id, name FROM financial_accounts WHERE is_active = 1 ORDER BY name')->fetchAll(),
            'subnav'      => money_subnav('ownership'),
        ]);
    }

    public function storeOwner(): void
    {
        $name = $this->input('name');
        if ($name === '') {
            Flash::set('danger', 'Owner name is required.');
            $this->redirect('ownership');
        }
        $pdo = Database::connection();
        $pdo->prepare('INSERT INTO owners (name) VALUES (?)')->execute([$name]);
        $id = (int) $pdo->lastInsertId();
        ActivityLog::record('owner_created', 'owner', $id, $name);
        Flash::set('success', 'Owner added. Set their ownership share below.');
        $this->redirect('ownership');
    }

    public function storeShare(): void
    {
        $ownerId = (int) $this->post('owner_id');
        $percent = (float) ($_POST['share_percent'] ?? 0);
        $date = $this->input('effective_date') ?: today();

        if ($ownerId <= 0 || $percent < 0 || $percent > 100) {
            Flash::set('danger', 'Enter a share between 0 and 100.');
            $this->redirect('ownership');
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT id FROM owners WHERE id = ?');
        $stmt->execute([$ownerId]);
        if (!$stmt->fetch()) {
            Flash::set('danger', 'Owner not found.');
            $this->redirect('ownership');
        }

        $pdo->prepare(
            'INSERT INTO ownership_shares (owner_id, share_percent, effective_date, notes) VALUES (?, ?, ?, ?)'
        )->execute([$ownerId, $percent, $date, $this->input('notes') ?: null]);

        ActivityLog::record('ownership_share', 'owner', $ownerId, $percent . '%');
        Flash::set('success', 'Ownership share recorded.');
        $this->redirect('ownership');
    }

    public function storeContribution(): void
    {
        $this->recordOwnerMoney('contribution');
    }

    public function storeWithdrawal(): void
    {
        $this->recordOwnerMoney('withdrawal');
    }

    public function storeDistribution(): void
    {
        $this->recordOwnerMoney('distribution');
    }

    /**
     * Contributions, withdrawals and profit distributions are distinct records
     * and distinct ledger transaction types, though they share validation.
     */
    private function recordOwnerMoney(string $kind): void
    {
        $ownerId = (int) $this->post('owner_id');
        $amount = (float) ($_POST['amount'] ?? 0);
        $accountId = (int) ($_POST['account_id'] ?? 0);
        $date = $this->input('entry_date') ?: today();
        $notes = $this->input('notes') ?: null;

        if ($ownerId <= 0 || $amount <= 0) {
            Flash::set('danger', 'Choose an owner and enter an amount greater than zero.');
            $this->redirect('ownership');
        }

        $pdo = Database::connection();
        $ownerStmt = $pdo->prepare('SELECT * FROM owners WHERE id = ?');
        $ownerStmt->execute([$ownerId]);
        $owner = $ownerStmt->fetch();
        if (!$owner) {
            Flash::set('danger', 'Owner not found.');
            $this->redirect('ownership');
        }

        $typeMap = [
            'contribution' => ['tx' => 'owner_contribution', 'table' => 'capital_contributions', 'date' => 'contribution_date', 'label' => 'Capital contribution'],
            'withdrawal'   => ['tx' => 'owner_withdrawal', 'table' => 'owner_withdrawals', 'date' => 'withdrawal_date', 'label' => 'Owner withdrawal'],
            'distribution' => ['tx' => 'profit_distribution', 'table' => 'profit_distributions', 'date' => 'distribution_date', 'label' => 'Profit distribution'],
        ];
        $meta = $typeMap[$kind];

        Database::transaction(function () use ($pdo, $meta, $owner, $amount, $accountId, $date, $notes) {
            // Insert the owner record first.
            $columns = ['owner_id', 'amount', $meta['date'], 'account_id', 'notes'];
            $values = [$owner['id'], $amount, $date, $accountId ?: null, $notes];
            if ($meta['table'] === 'profit_distributions') {
                $columns[] = 'period_label';
                $values[] = $this->input('period_label') ?: null;
            }
            $placeholders = implode(', ', array_fill(0, count($columns), '?'));
            $pdo->prepare("INSERT INTO {$meta['table']} (" . implode(', ', $columns) . ") VALUES ({$placeholders})")
                ->execute($values);
            $recordId = (int) $pdo->lastInsertId();

            $txId = null;
            if ($accountId > 0) {
                $txId = FinanceService::record(
                    $accountId, $meta['tx'], $amount, $date, $meta['table'], $recordId,
                    $meta['label'] . ' · ' . $owner['name'], Auth::id()
                );
                $pdo->prepare("UPDATE {$meta['table']} SET financial_transaction_id = ? WHERE id = ?")
                    ->execute([$txId, $recordId]);
            }
        });

        ActivityLog::record('owner_' . $kind, 'owner', (int) $owner['id'], money($amount));
        Flash::set('success', $meta['label'] . ' recorded.');
        $this->redirect('ownership');
    }
}
