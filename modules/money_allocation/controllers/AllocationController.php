<?php

namespace Modules\MoneyAllocation\Controllers;

use App\Core\ActivityLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Validator;
use App\Models\Setting;
use App\Services\AllocationService;

class AllocationController extends Controller
{
    public function index(): void
    {
        $pdo = Database::connection();

        $editRule = null;
        $editRuleId = (int) $this->query('edit_rule', 0);
        if ($editRuleId > 0) {
            $stmt = $pdo->prepare('SELECT * FROM allocation_rules WHERE id = ?');
            $stmt->execute([$editRuleId]);
            $editRule = $stmt->fetch() ?: null;
        }

        $this->view('money_allocation/index', [
            'pageTitle'     => 'Money Allocation',
            'overview'      => AllocationService::overview(),
            'funds'         => AllocationService::fundSummaries(),
            'rules'         => AllocationService::rulesWithCategory(),
            'history'       => AllocationService::history(80),
            'categories'    => AllocationService::activeCategories(),
            'accounts'      => $pdo->query('SELECT id, name FROM financial_accounts WHERE is_active = 1 ORDER BY name')->fetchAll(),
            'eligible'      => AllocationService::recentEligibleTransactions(10),
            'editRule'      => $editRule,
            'reservePercent'=> (float) Setting::get('allocation_reserve_percent', '0'),
            'reserveAmount' => (float) Setting::get('allocation_reserve_amount', '0'),
            'subnav'        => money_subnav('allocation'),
        ]);
    }

    public function fund(): void
    {
        $id = (int) $this->query('id', 0);
        $category = AllocationService::category($id);
        if (!$category) {
            Flash::set('danger', 'Fund not found.');
            $this->redirect('allocation');
        }

        $rules = array_values(array_filter(
            AllocationService::rulesWithCategory(),
            fn ($rule) => (int) $rule['allocation_category_id'] === $id
        ));

        $this->view('money_allocation/fund', [
            'pageTitle' => $category['name'] . ' fund',
            'category'  => $category,
            'summary'   => AllocationService::fundSummary($id),
            'rules'     => $rules,
            'ledger'    => AllocationService::fundLedger($id),
            'accounts'  => Database::connection()
                ->query('SELECT id, name FROM financial_accounts WHERE is_active = 1 ORDER BY name')->fetchAll(),
            'funds'     => AllocationService::activeCategories(),
            'subnav'    => money_subnav('allocation'),
        ]);
    }

    public function transaction(): void
    {
        $id = (int) $this->query('id', 0);
        $stmt = Database::connection()->prepare(
            'SELECT ft.*, fa.name AS account_name, u.name AS user_name, vu.name AS voided_by_name
             FROM financial_transactions ft
             JOIN financial_accounts fa ON fa.id = ft.account_id
             LEFT JOIN users u ON u.id = ft.created_by
             LEFT JOIN users vu ON vu.id = ft.voided_by
             WHERE ft.id = ?'
        );
        $stmt->execute([$id]);
        $tx = $stmt->fetch();
        if (!$tx) {
            Flash::set('danger', 'Transaction not found.');
            $this->redirect('allocation');
        }

        $this->view('money_allocation/transaction', [
            'pageTitle' => 'Allocation for transaction #' . $id,
            'tx'        => $tx,
            'records'   => AllocationService::transactionRecords($id),
            'overview'  => AllocationService::overview(),
            'activeRuleCount' => AllocationService::activeRuleCount(),
            'subnav'    => money_subnav('allocation'),
        ]);
    }

    // ---- Allocation rules -------------------------------------------------

    /** Safe retry: run the rules for a receipt that has no automatic records yet. */
    public function process(): void
    {
        $id = (int) $this->post('id');
        try {
            $result = AllocationService::processForTransaction($id, Auth::id());
            if ($result['processed']) {
                ActivityLog::record('allocation_processed', 'financial_transaction', $id, money($result['allocated']));
                Flash::set('success', 'Rules applied: ' . money($result['allocated']) . ' allocated, ' . money($result['remaining']) . ' left unallocated.');
            } else {
                Flash::set('warning', 'Nothing to process. The receipt may be ineligible or already allocated.');
            }
        } catch (\Throwable $e) {
            Flash::set('danger', 'Allocation failed and was rolled back: ' . $e->getMessage());
        }
        $this->redirect('allocation/transaction', ['id' => $id]);
    }

    public function ruleStore(): void
    {
        $id = (int) $this->post('id', 0);
        $categoryId = (int) $this->post('allocation_category_id');
        $method = (string) $this->post('method');
        $value = (float) ($_POST['value_amount'] ?? 0);
        $target = trim((string) $this->post('target_balance', ''));
        $max = trim((string) $this->post('max_allocation', ''));
        $priority = max(0, (int) $this->post('priority', 100));
        $isActive = (int) $this->post('is_active', 0) ? 1 : 0;
        $notes = $this->input('notes') ?: null;

        $pdo = Database::connection();
        $cat = $pdo->prepare('SELECT id FROM allocation_categories WHERE id = ?');
        $cat->execute([$categoryId]);
        if (!$cat->fetch()) {
            Flash::set('danger', 'Choose a valid fund for the rule.');
            $this->redirect('allocation');
        }
        if (!in_array($method, AllocationService::METHODS, true)) {
            Flash::set('danger', 'Choose a valid allocation method.');
            $this->redirect('allocation');
        }
        if ($method === 'percentage' && ($value <= 0 || $value > 100)) {
            Flash::set('danger', 'A percentage rule must be between 0 and 100.');
            $this->redirect('allocation');
        }
        if ($method === 'fixed' && $value <= 0) {
            Flash::set('danger', 'A fixed rule needs an amount greater than zero.');
            $this->redirect('allocation');
        }
        if ($method === 'target' && ($target === '' || (float) $target <= 0)) {
            Flash::set('danger', 'A target rule needs a target balance greater than zero.');
            $this->redirect('allocation');
        }
        $targetValue = $method === 'target' ? (float) $target : null;
        $maxValue = $max === '' ? null : max(0.0, (float) $max);
        if ($method !== 'percentage') {
            $value = $method === 'target' ? 0.0 : $value;
        }

        if ($id > 0) {
            $pdo->prepare(
                'UPDATE allocation_rules
                 SET allocation_category_id = ?, method = ?, value_amount = ?, target_balance = ?,
                     max_allocation = ?, priority = ?, is_active = ?, notes = ?
                 WHERE id = ?'
            )->execute([$categoryId, $method, $value, $targetValue, $maxValue, $priority, $isActive, $notes, $id]);
        } else {
            $pdo->prepare(
                'INSERT INTO allocation_rules
                    (allocation_category_id, method, value_amount, target_balance, max_allocation, priority, is_active, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$categoryId, $method, $value, $targetValue, $maxValue, $priority, $isActive, $notes]);
            $id = (int) $pdo->lastInsertId();
        }

        ActivityLog::record('allocation_rule_saved', 'allocation_rule', $id, $method);
        Flash::set('success', 'Allocation rule saved.');
        $this->redirect('allocation');
    }

    public function ruleToggle(): void
    {
        $id = (int) $this->post('id');
        Database::connection()->prepare(
            'UPDATE allocation_rules SET is_active = 1 - is_active WHERE id = ?'
        )->execute([$id]);
        ActivityLog::record('allocation_rule_toggled', 'allocation_rule', $id);
        Flash::set('success', 'Rule updated.');
        $this->redirect('allocation');
    }

    public function ruleDelete(): void
    {
        $id = (int) $this->post('id');
        $pdo = Database::connection();
        $used = $pdo->prepare('SELECT COUNT(*) FROM allocation_records WHERE allocation_rule_id = ?');
        $used->execute([$id]);
        if ((int) $used->fetchColumn() > 0) {
            Flash::set('danger', 'This rule was already used for allocations. Deactivate it instead so history stays traceable.');
            $this->redirect('allocation');
        }
        $pdo->prepare('DELETE FROM allocation_rules WHERE id = ?')->execute([$id]);
        ActivityLog::record('allocation_rule_deleted', 'allocation_rule', $id);
        Flash::set('success', 'Rule deleted.');
        $this->redirect('allocation');
    }

    public function rulePriority(): void
    {
        $id = (int) $this->post('id');
        $direction = $this->post('direction') === 'up' ? 'up' : 'down';

        Database::transaction(function () use ($id, $direction) {
            $pdo = Database::connection();
            $rules = $pdo->query('SELECT id FROM allocation_rules ORDER BY priority ASC, id ASC')->fetchAll(\PDO::FETCH_COLUMN);
            $index = array_search($id, array_map('intval', $rules), true);
            if ($index === false) {
                return;
            }
            $swap = $direction === 'up' ? $index - 1 : $index + 1;
            if ($swap < 0 || $swap >= count($rules)) {
                return;
            }
            [$rules[$index], $rules[$swap]] = [$rules[$swap], $rules[$index]];
            $update = $pdo->prepare('UPDATE allocation_rules SET priority = ? WHERE id = ?');
            foreach ($rules as $position => $ruleId) {
                $update->execute([$position + 1, (int) $ruleId]);
            }
        });

        $this->redirect('allocation');
    }

    // ---- Manual designation ----------------------------------------------

    public function manualStore(): void
    {
        $categoryId = (int) $this->post('allocation_category_id');
        $amount = (float) ($_POST['amount'] ?? 0);
        $date = $this->input('allocation_date') ?: today();
        $notes = $this->input('notes') ?: null;
        $token = trim((string) $this->post('submission_token', '')) ?: null;

        if (!$this->validDate($date)) {
            Flash::set('danger', 'Enter a valid allocation date.');
            $this->redirect('allocation');
        }

        try {
            $id = AllocationService::manualAllocate($categoryId, $amount, $date, Auth::id(), $notes, $token);
            ActivityLog::record('allocation_manual', 'allocation', $id, money($amount));
            Flash::set('success', 'Manual allocation recorded. Account balances were not changed.');
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
        } catch (\PDOException $e) {
            if (!$this->duplicateSubmission($e)) {
                throw $e;
            }
            Flash::set('warning', 'This allocation was already submitted. Nothing was recorded twice.');
        }
        $this->redirect('allocation');
    }

    public function reassignStore(): void
    {
        $from = (int) $this->post('from_category_id');
        $to = (int) $this->post('to_category_id');
        $amount = (float) ($_POST['amount'] ?? 0);
        $date = $this->input('allocation_date') ?: today();
        $notes = $this->input('notes') ?: null;
        $token = trim((string) $this->post('submission_token', '')) ?: null;

        if (!$this->validDate($date)) {
            Flash::set('danger', 'Enter a valid allocation date.');
            $this->redirect('allocation');
        }

        try {
            AllocationService::reassign($from, $to, $amount, $date, Auth::id(), $notes, $token);
            ActivityLog::record('allocation_reassigned', 'allocation', null, money($amount));
            Flash::set('success', 'Funds reassigned. Account balances were not changed.');
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
        } catch (\PDOException $e) {
            if (!$this->duplicateSubmission($e)) {
                throw $e;
            }
            Flash::set('warning', 'This reassignment was already submitted. Nothing was recorded twice.');
        }
        $this->redirect('allocation');
    }

    public function spendStore(): void
    {
        $categoryId = (int) $this->post('allocation_category_id');
        $amount = (float) ($_POST['amount'] ?? 0);
        $accountId = (int) $this->post('account_id');
        $date = $this->input('allocation_date') ?: today();
        $description = $this->input('notes') ?: null;
        $token = trim((string) $this->post('submission_token', '')) ?: null;

        if ($accountId <= 0) {
            Flash::set('danger', 'Choose the account the money was spent from.');
            $this->redirect('allocation');
        }
        $accountCheck = Database::connection()->prepare('SELECT id FROM financial_accounts WHERE id = ? AND is_active = 1');
        $accountCheck->execute([$accountId]);
        if (!$accountCheck->fetch()) {
            Flash::set('danger', 'Choose an active account the money was spent from.');
            $this->redirect('allocation');
        }
        if (!$this->validDate($date)) {
            Flash::set('danger', 'Enter a valid spending date.');
            $this->redirect('allocation');
        }

        try {
            $txId = AllocationService::spend($categoryId, $amount, $accountId, $date, $description, Auth::id(), $token);
            ActivityLog::record('allocation_spend', 'allocation', $txId, money($amount));
            Flash::set('success', 'Fund spending recorded as an expense and the fund balance was reduced.');
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
        } catch (\PDOException $e) {
            if (!$this->duplicateSubmission($e)) {
                throw $e;
            }
            Flash::set('warning', 'This spending was already submitted. Nothing was recorded twice.');
        }
        $this->redirect('allocation');
    }

    public function reserveStore(): void
    {
        $percent = (float) ($_POST['reserve_percent'] ?? 0);
        $amount = (float) ($_POST['reserve_amount'] ?? 0);
        if ($percent < 0 || $percent > 100 || $amount < 0) {
            Flash::set('danger', 'The reserve must be between 0 and 100% and the fixed reserve cannot be negative.');
            $this->redirect('allocation');
        }
        Setting::set('allocation_reserve_percent', (string) $percent);
        Setting::set('allocation_reserve_amount', (string) $amount);
        ActivityLog::record('allocation_reserve_updated', 'settings', null, $percent . '% + ' . money($amount));
        Flash::set('success', 'Allocation reserve updated. It applies to future incoming money.');
        $this->redirect('allocation');
    }

    // ---- Legacy manual allocation routes ---------------------------------

    public function create(): void
    {
        $this->redirect('allocation');
    }

    public function store(): void
    {
        $this->manualStore();
    }

    private function validDate(string $date): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) !== 1) {
            return false;
        }
        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    private function duplicateSubmission(\PDOException $e): bool
    {
        return $e->getCode() === '23000' && (int) ($e->errorInfo[1] ?? 0) === 1062;
    }
}
