<?php

namespace Modules\Settings\Controllers;

use App\Core\ActivityLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Validator;
use App\Models\Setting;

class SettingsController extends Controller
{
    /** Whitelisted simple reference tables managed from Settings. */
    private const TAXONOMIES = [
        'sales-channels'       => ['table' => 'sales_channels', 'label' => 'Sales channels', 'has_active' => true],
        'product-categories'   => ['table' => 'product_categories', 'label' => 'Product categories', 'has_active' => true],
        'material-categories'  => ['table' => 'material_categories', 'label' => 'Material categories', 'has_active' => true],
        'units'                => ['table' => 'units', 'label' => 'Measurement units', 'has_active' => false],
        'allocation-categories'=> ['table' => 'allocation_categories', 'label' => 'Allocation categories', 'has_active' => true],
    ];

    public function index(): void
    {
        $pdo = Database::connection();
        $this->view('settings/index', [
            'pageTitle' => 'Settings',
            'settings'  => Setting::all(),
            'userCount' => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'accountCount' => (int) $pdo->query('SELECT COUNT(*) FROM financial_accounts')->fetchColumn(),
            'taxonomies' => self::TAXONOMIES,
            'subnav'    => $this->subnav('business'),
        ]);
    }

    public function businessUpdate(): void
    {
        $validator = (new Validator($_POST))->required('business_name', 'Business name')->max('business_name', 150, 'Business name');
        if ($validator->fails()) {
            Flash::set('danger', implode(' ', $validator->errors()));
            $this->redirect('settings');
        }
        foreach (['business_name', 'business_address', 'business_phone', 'business_email', 'currency_symbol'] as $key) {
            Setting::set($key, trim((string) ($_POST[$key] ?? '')));
        }
        ActivityLog::record('settings_updated', 'settings', null, 'Business information');
        Flash::set('success', 'Business information saved.');
        $this->redirect('settings');
    }

    public function users(): void
    {
        $users = Database::connection()->query('SELECT * FROM users ORDER BY id')->fetchAll();
        $this->view('settings/users', [
            'pageTitle' => 'User accounts',
            'users'     => $users,
            'currentId' => Auth::id(),
            'subnav'    => $this->subnav('users'),
        ]);
    }

    public function userStore(): void
    {
        $validator = (new Validator($_POST))
            ->required('name', 'Name')
            ->required('username', 'Username')
            ->max('username', 60, 'Username')
            ->email('email', 'Email');

        if (mb_strlen((string) ($_POST['password'] ?? '')) < 8) {
            $validator->add('password', 'Password must be at least 8 characters.');
        }
        if ($validator->fails()) {
            Flash::set('danger', implode(' ', $validator->errors()));
            $this->redirect('settings/users');
        }

        try {
            Database::connection()->prepare(
                'INSERT INTO users (name, username, email, password_hash, role) VALUES (?, ?, ?, ?, ?)'
            )->execute([
                $this->input('name'),
                $this->input('username'),
                $this->input('email') ?: null,
                password_hash((string) $this->post('password'), PASSWORD_DEFAULT),
                in_array($this->input('role'), ['owner', 'admin', 'staff'], true) ? $this->input('role') : 'owner',
            ]);
        } catch (\PDOException $e) {
            Flash::set('danger', 'Could not create the account. The username or email may already exist.');
            $this->redirect('settings/users');
        }

        $id = (int) Database::connection()->lastInsertId();
        ActivityLog::record('user_created', 'user', $id, $this->input('username'));
        Flash::set('success', 'User account created.');
        $this->redirect('settings/users');
    }

    public function userToggle(): void
    {
        $id = (int) $this->post('id');
        if ($id === Auth::id()) {
            Flash::set('danger', 'You cannot deactivate your own account.');
            $this->redirect('settings/users');
        }
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $user = $stmt->fetch();
        if ($user) {
            $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$user['is_active'] ? 0 : 1, $id]);
            ActivityLog::record('user_toggled', 'user', $id);
            Flash::set('success', $user['is_active'] ? 'User deactivated.' : 'User activated.');
        }
        $this->redirect('settings/users');
    }

    public function taxonomy(): void
    {
        $type = $this->taxonomyType();
        $meta = self::TAXONOMIES[$type];
        $rows = Database::connection()->query("SELECT * FROM {$meta['table']} ORDER BY name")->fetchAll();

        $this->view('settings/taxonomy', [
            'pageTitle' => $meta['label'],
            'type'      => $type,
            'meta'      => $meta,
            'rows'      => $rows,
            'taxonomies'=> self::TAXONOMIES,
            'subnav'    => $this->subnav('taxonomy'),
        ]);
    }

    public function taxonomyStore(): void
    {
        $type = $this->taxonomyType();
        $meta = self::TAXONOMIES[$type];
        $name = $this->input('name');
        if ($name === '') {
            Flash::set('danger', 'Name is required.');
            $this->redirect('settings/taxonomy', ['type' => $type]);
        }

        try {
            if ($type === 'units') {
                $abbr = $this->input('abbreviation');
                if ($abbr === '') {
                    Flash::set('danger', 'Abbreviation is required for units.');
                    $this->redirect('settings/taxonomy', ['type' => $type]);
                }
                Database::connection()->prepare('INSERT INTO units (name, abbreviation) VALUES (?, ?)')->execute([$name, $abbr]);
            } elseif ($meta['has_active']) {
                Database::connection()->prepare("INSERT INTO {$meta['table']} (name, is_active) VALUES (?, 1)")->execute([$name]);
            } else {
                Database::connection()->prepare("INSERT INTO {$meta['table']} (name) VALUES (?)")->execute([$name]);
            }
        } catch (\PDOException $e) {
            Flash::set('danger', 'That name already exists.');
            $this->redirect('settings/taxonomy', ['type' => $type]);
        }

        ActivityLog::record('taxonomy_created', $type, null, $name);
        Flash::set('success', 'Added.');
        $this->redirect('settings/taxonomy', ['type' => $type]);
    }

    public function taxonomyToggle(): void
    {
        $type = $this->taxonomyType();
        $meta = self::TAXONOMIES[$type];
        if (!$meta['has_active']) {
            $this->redirect('settings/taxonomy', ['type' => $type]);
        }
        $id = (int) $this->post('id');
        $pdo = Database::connection();
        $pdo->prepare("UPDATE {$meta['table']} SET is_active = 1 - is_active WHERE id = ?")->execute([$id]);
        ActivityLog::record('taxonomy_toggled', $type, $id);
        Flash::set('success', 'Updated.');
        $this->redirect('settings/taxonomy', ['type' => $type]);
    }

    public function taxonomyDelete(): void
    {
        $type = $this->taxonomyType();
        $meta = self::TAXONOMIES[$type];
        $id = (int) $this->post('id');
        $pdo = Database::connection();

        if ($meta['has_active']) {
            $stmt = $pdo->prepare("SELECT * FROM {$meta['table']} WHERE id = ?");
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) {
                Flash::set('danger', 'Entry not found.');
                $this->redirect('settings/taxonomy', ['type' => $type]);
            }
            if ($row['is_active']) {
                Flash::set('danger', 'Deactivate this entry before deleting it.');
                $this->redirect('settings/taxonomy', ['type' => $type]);
            }
        }

        try {
            $pdo->prepare("DELETE FROM {$meta['table']} WHERE id = ?")->execute([$id]);
            ActivityLog::record('taxonomy_deleted', $type, $id);
            Flash::set('success', 'Deleted.');
        } catch (\PDOException $e) {
            Flash::set('danger', 'Cannot delete this entry because it is still used elsewhere.');
        }
        $this->redirect('settings/taxonomy', ['type' => $type]);
    }

    public function activity(): void
    {
        $logs = Database::connection()->query(
            'SELECT al.*, u.name AS user_name FROM activity_logs al
             LEFT JOIN users u ON u.id = al.user_id ORDER BY al.id DESC LIMIT 200'
        )->fetchAll();
        $this->view('settings/activity', [
            'pageTitle' => 'Activity log',
            'logs'      => $logs,
            'subnav'    => $this->subnav('activity'),
        ]);
    }

    public function conversions(): void
    {
        $pdo = Database::connection();
        $conversions = $pdo->query(
            'SELECT uc.*, m.name AS material_name, fu.name AS from_name, fu.abbreviation AS from_abbr,
                    tu.name AS to_name, tu.abbreviation AS to_abbr
             FROM unit_conversions uc
             LEFT JOIN materials m ON m.id = uc.material_id
             JOIN units fu ON fu.id = uc.from_unit_id
             JOIN units tu ON tu.id = uc.to_unit_id
             ORDER BY (uc.material_id IS NULL) DESC, m.name, fu.name, tu.name'
        )->fetchAll();
        $units = $pdo->query('SELECT * FROM units ORDER BY name')->fetchAll();
        $materials = $pdo->query(
            'SELECT m.id, m.name, u.abbreviation AS unit_abbr FROM materials m
             LEFT JOIN units u ON u.id = m.unit_id WHERE m.is_active = 1 ORDER BY m.name'
        )->fetchAll();

        $edit = null;
        $editId = (int) $this->query('edit', 0);
        if ($editId > 0) {
            $stmt = $pdo->prepare('SELECT * FROM unit_conversions WHERE id = ?');
            $stmt->execute([$editId]);
            $edit = $stmt->fetch() ?: null;
        }

        // Prefill the form when linked from a recipe that is missing a conversion.
        $prefill = [
            'material_id'  => (int) $this->query('material_id', 0),
            'from_unit_id' => (int) $this->query('from_unit_id', 0),
            'to_unit_id'   => (int) $this->query('to_unit_id', 0),
        ];

        $this->view('settings/conversions', [
            'pageTitle'  => 'Unit conversions',
            'conversions'=> $conversions,
            'units'      => $units,
            'materials'  => $materials,
            'edit'       => $edit,
            'prefill'    => $prefill,
            'subnav'     => $this->subnav('conversions'),
        ]);
    }

    public function conversionStore(): void
    {
        $id = (int) $this->post('id', 0);
        $materialId = (int) $this->post('material_id');
        $from = (int) $this->post('from_unit_id');
        $to = (int) $this->post('to_unit_id');
        $factor = (float) ($_POST['factor'] ?? 0);
        $notes = $this->input('notes') ?: null;

        if ($materialId <= 0 || $from <= 0 || $to <= 0 || $from === $to || $factor <= 0) {
            Flash::set('danger', 'Choose a material, two different units and a factor greater than zero.');
            $this->redirect('settings/conversions');
        }

        $pdo = Database::connection();
        $materialStmt = $pdo->prepare('SELECT id FROM materials WHERE id = ?');
        $materialStmt->execute([$materialId]);
        if (!$materialStmt->fetch()) {
            Flash::set('danger', 'Material not found.');
            $this->redirect('settings/conversions');
        }

        // Reject a duplicate or conflicting conversion for the same material and unit pair.
        $conflict = $pdo->prepare(
            'SELECT id FROM unit_conversions
             WHERE material_id = ? AND id <> ?
               AND ((from_unit_id = ? AND to_unit_id = ?) OR (from_unit_id = ? AND to_unit_id = ?))
             LIMIT 1'
        );
        $conflict->execute([$materialId, $id, $from, $to, $to, $from]);
        if ($conflict->fetch()) {
            Flash::set('danger', 'A conversion for this material and unit pair already exists. Edit or remove it instead.');
            $this->redirect('settings/conversions');
        }

        if ($id > 0) {
            $pdo->prepare(
                'UPDATE unit_conversions SET material_id = ?, from_unit_id = ?, to_unit_id = ?, factor = ?, notes = ?, is_active = 1 WHERE id = ?'
            )->execute([$materialId, $from, $to, $factor, $notes, $id]);
        } else {
            $pdo->prepare(
                'INSERT INTO unit_conversions (material_id, from_unit_id, to_unit_id, factor, notes, is_active) VALUES (?, ?, ?, ?, ?, 1)'
            )->execute([$materialId, $from, $to, $factor, $notes]);
        }

        ActivityLog::record('unit_conversion_saved', 'unit_conversion', $id ?: null, $materialId . ': ' . $from . ' -> ' . $to . ' x' . $factor);
        Flash::set('success', 'Unit conversion saved.');
        $this->redirect('settings/conversions');
    }

    public function conversionDelete(): void
    {
        $id = (int) $this->post('id');
        Database::connection()->prepare('DELETE FROM unit_conversions WHERE id = ?')->execute([$id]);
        ActivityLog::record('unit_conversion_deleted', 'unit_conversion', $id);
        Flash::set('success', 'Conversion removed.');
        $this->redirect('settings/conversions');
    }

    private function taxonomyType(): string
    {
        $type = (string) $this->query('type', 'sales-channels');
        return isset(self::TAXONOMIES[$type]) ? $type : 'sales-channels';
    }

    private function subnav(string $active): array
    {
        return [
            ['label' => 'Business info', 'route' => 'settings', 'active' => $active === 'business'],
            ['label' => 'Users', 'route' => 'settings/users', 'active' => $active === 'users'],
            ['label' => 'Categories & units', 'route' => 'settings/taxonomy', 'active' => $active === 'taxonomy'],
            ['label' => 'Unit conversions', 'route' => 'settings/conversions', 'active' => $active === 'conversions'],
            ['label' => 'Accounts', 'route' => 'accounts', 'active' => false],
            ['label' => 'Activity log', 'route' => 'settings/activity', 'active' => $active === 'activity'],
        ];
    }
}
