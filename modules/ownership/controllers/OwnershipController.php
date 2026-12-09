<?php

namespace Modules\Ownership\Controllers;

use App\Core\ActivityLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Validator;
use App\Services\OwnerFinanceService;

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
        if ($name === '' || mb_strlen($name) > 150) {
            Flash::set('danger', 'Owner name is required (150 characters maximum).');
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

        $validator = (new Validator(array_merge($_POST, ['effective_date' => $date])))
            ->numeric('share_percent', 'Share')
            ->date('effective_date', 'Effective date')
            ->max('notes', 255, 'Notes');
        if ($validator->fails()) {
            Flash::set('danger', implode(' ', $validator->errors()));
            $this->redirect('ownership');
        }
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
        try {
            $result = OwnerFinanceService::recordMovement($kind, $_POST, Auth::id());
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $this->redirect('ownership');
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000' && (int) ($e->errorInfo[1] ?? 0) === 1062) {
                Flash::set('warning', 'This entry was already submitted. Nothing was recorded twice.');
                $this->redirect('ownership');
            }
            throw $e;
        }

        ActivityLog::record('owner_' . $kind, 'owner', (int) ($_POST['owner_id'] ?? 0), money((float) ($_POST['amount'] ?? 0)));
        Flash::set('success', $result['label'] . ' recorded.');
        $this->redirect('ownership');
    }
}
