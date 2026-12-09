<?php

namespace Modules\Finance\Controllers;

use App\Core\ActivityLog;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Validator;
use App\Models\FinancialAccount;
use App\Services\FinanceService;

class AccountsController extends Controller
{
    private const TYPES = ['cash', 'gcash', 'maya', 'bank', 'other'];

    public function index(): void
    {
        $accounts = Database::connection()->query('SELECT * FROM financial_accounts ORDER BY name')->fetchAll();
        $total = 0.0;
        foreach ($accounts as &$account) {
            $account['balance'] = FinanceService::balance((int) $account['id']);
            $total += $account['balance'];
        }
        unset($account);

        $this->view('finance/accounts', [
            'pageTitle' => 'Accounts',
            'accounts'  => $accounts,
            'total'     => $total,
            'subnav'    => money_subnav('accounts'),
        ]);
    }

    public function create(): void
    {
        $this->view('finance/account-form', [
            'pageTitle' => 'New account', 'account' => null, 'errors' => [], 'types' => self::TYPES,
            'subnav'    => money_subnav('accounts'),
        ]);
    }

    public function store(): void
    {
        $validator = $this->validate($_POST);
        if ($validator->fails()) {
            $this->view('finance/account-form', [
                'pageTitle' => 'New account', 'account' => $_POST, 'errors' => $validator->errors(),
                'types' => self::TYPES, 'subnav' => money_subnav('accounts'),
            ]);
            return;
        }
        $id = (new FinancialAccount())->create([
            'name' => $this->input('name'),
            'type' => $this->input('type', 'cash'),
            'opening_balance' => (float) ($_POST['opening_balance'] ?? 0),
            'is_active' => 1,
        ]);
        ActivityLog::record('account_created', 'financial_account', $id, $this->input('name'));
        Flash::set('success', 'Account added.');
        $this->redirect('accounts');
    }

    public function edit(): void
    {
        $account = (new FinancialAccount())->find((int) $this->query('id'));
        if (!$account) {
            Flash::set('danger', 'Account not found.');
            $this->redirect('accounts');
        }
        $this->view('finance/account-form', [
            'pageTitle' => 'Edit account', 'account' => $account, 'errors' => [], 'types' => self::TYPES,
            'subnav'    => money_subnav('accounts'),
        ]);
    }

    public function update(): void
    {
        $id = (int) $this->post('id');
        $model = new FinancialAccount();
        $account = $model->find($id);
        if (!$account) {
            Flash::set('danger', 'Account not found.');
            $this->redirect('accounts');
        }
        $validator = $this->validate($_POST);
        if ($validator->fails()) {
            $this->view('finance/account-form', [
                'pageTitle' => 'Edit account', 'account' => array_merge($account, $_POST), 'errors' => $validator->errors(),
                'types' => self::TYPES, 'subnav' => money_subnav('accounts'),
            ]);
            return;
        }
        $model->update($id, [
            'name' => $this->input('name'),
            'type' => $this->input('type', 'cash'),
            'opening_balance' => (float) ($_POST['opening_balance'] ?? 0),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ]);
        ActivityLog::record('account_updated', 'financial_account', $id);
        Flash::set('success', 'Account updated.');
        $this->redirect('accounts');
    }

    private function validate(array $data): Validator
    {
        return (new Validator($data))
            ->required('name', 'Account name')
            ->max('name', 100, 'Account name')
            ->in('type', self::TYPES, 'Account type')
            ->numeric('opening_balance', 'Opening balance');
    }
}
