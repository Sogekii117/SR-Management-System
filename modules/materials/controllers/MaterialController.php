<?php

namespace Modules\Materials\Controllers;

use App\Core\ActivityLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Validator;
use App\Models\Material;
use App\Services\ProductionIssueService;
use App\Services\StockService;

class MaterialController extends Controller
{
    private const ADJUST_TYPES = ['adjustment', 'return', 'damage'];

    public function index(): void
    {
        $pdo = Database::connection();
        $search = trim((string) $this->query('q', ''));
        $flag = (string) $this->query('flag', '');

        $sql = 'SELECT m.*, c.name AS category_name, u.abbreviation AS unit_abbr, u.name AS unit_name
                FROM materials m
                LEFT JOIN material_categories c ON c.id = m.category_id
                LEFT JOIN units u ON u.id = m.unit_id';
        if ($search !== '') {
            $stmt = $pdo->prepare($sql . ' WHERE m.name LIKE ? ORDER BY m.name');
            $stmt->execute(['%' . $search . '%']);
            $materials = $stmt->fetchAll();
        } else {
            $materials = $pdo->query($sql . ' ORDER BY m.name')->fetchAll();
        }

        foreach ($materials as &$material) {
            $summary = StockService::summary((int) $material['id']);
            $material = array_merge($material, $summary);
            $material['on_hand'] = $summary['physical'];
        }
        unset($material);

        if (in_array($flag, ['low', 'out', 'short'], true)) {
            $materials = array_values(array_filter($materials, static function (array $material) use ($flag): bool {
                return match ($flag) {
                    'low' => $material['is_low'],
                    'out' => $material['is_out'],
                    'short' => $material['is_short'],
                };
            }));
        }

        $this->view('materials/index', [
            'pageTitle' => 'Materials',
            'materials' => $materials,
            'search'    => $search,
            'flag'      => $flag,
            'subnav'    => $this->subnav('materials'),
        ]);
    }

    public function create(): void
    {
        $this->view('materials/form', [
            'pageTitle' => 'New material',
            'material'  => null,
            'errors'    => [],
            'categories'=> $this->categories(),
            'units'     => $this->units(),
            'subnav'    => $this->subnav('materials'),
        ]);
    }

    public function store(): void
    {
        $validator = $this->validate($_POST);
        if ($validator->fails()) {
            $this->view('materials/form', [
                'pageTitle' => 'New material', 'material' => $_POST, 'errors' => $validator->errors(),
                'categories' => $this->categories(), 'units' => $this->units(), 'subnav' => $this->subnav('materials'),
            ]);
            return;
        }

        $initialStock = max(0, (float) ($_POST['initial_stock'] ?? 0));
        $cost = (float) ($_POST['cost_per_unit'] ?? 0);

        $id = Database::transaction(function () use ($initialStock, $cost) {
            $id = (new Material())->create([
                'category_id'   => $this->post('category_id') ?: null,
                'unit_id'       => $this->post('unit_id') ?: null,
                'name'          => $this->input('name'),
                'min_stock'     => (float) $this->post('min_stock', 0),
                'cost_per_unit' => $cost,
                'is_active'     => 1,
            ]);
            if ($initialStock > 0) {
                StockService::record($id, 'initial', 'in', $initialStock, $cost, 'material', $id, 'Initial stock', Auth::id());
            }
            return $id;
        });

        ActivityLog::record('material_created', 'material', $id, $this->input('name'));
        Flash::set('success', 'Material added with its opening stock movement.');
        $this->redirect('materials');
    }

    public function edit(): void
    {
        $material = (new Material())->find((int) $this->query('id'));
        if (!$material) {
            Flash::set('danger', 'Material not found.');
            $this->redirect('materials');
        }
        $this->view('materials/form', [
            'pageTitle' => 'Edit material',
            'material'  => $material,
            'errors'    => [],
            'categories'=> $this->categories(),
            'units'     => $this->units(),
            'subnav'    => $this->subnav('materials'),
        ]);
    }

    public function update(): void
    {
        $id = (int) $this->post('id');
        $model = new Material();
        $material = $model->find($id);
        if (!$material) {
            Flash::set('danger', 'Material not found.');
            $this->redirect('materials');
        }
        $validator = $this->validate($_POST);
        if ($validator->fails()) {
            $this->view('materials/form', [
                'pageTitle' => 'Edit material', 'material' => array_merge($material, $_POST), 'errors' => $validator->errors(),
                'categories' => $this->categories(), 'units' => $this->units(), 'subnav' => $this->subnav('materials'),
            ]);
            return;
        }
        $model->update($id, [
            'category_id'   => $this->post('category_id') ?: null,
            'unit_id'       => $this->post('unit_id') ?: null,
            'name'          => $this->input('name'),
            'min_stock'     => (float) $this->post('min_stock', 0),
            'cost_per_unit' => (float) $this->post('cost_per_unit', 0),
        ]);
        ActivityLog::record('material_updated', 'material', $id);
        Flash::set('success', 'Material updated. Stock is only changed through the ledger.');
        $this->redirect('materials');
    }

    public function toggle(): void
    {
        $id = (int) $this->post('id');
        $model = new Material();
        $material = $model->find($id);
        if ($material) {
            $model->update($id, ['is_active' => $material['is_active'] ? 0 : 1]);
            ActivityLog::record('material_toggled', 'material', $id);
            Flash::set('success', $material['is_active'] ? 'Material deactivated.' : 'Material activated.');
        }
        $this->redirect('materials');
    }

    public function delete(): void
    {
        $id = (int) $this->post('id');
        $model = new Material();
        $material = $model->find($id);
        if (!$material) {
            Flash::set('danger', 'Material not found.');
            $this->redirect('materials');
        }
        if ($material['is_active']) {
            Flash::set('danger', 'Deactivate the material before deleting it.');
            $this->redirect('materials');
        }
        try {
            $model->delete($id);
            ActivityLog::record('material_deleted', 'material', $id, $material['name']);
            Flash::set('success', 'Material deleted.');
        } catch (\PDOException $e) {
            Flash::set('danger', 'Cannot delete this material because it is used by stock movements, recipes, purchases or orders. Deactivate it instead.');
        }
        $this->redirect('materials');
    }

    public function ledger(): void
    {
        $pdo = Database::connection();
        $material = (new Material())->find((int) $this->query('id'));
        if (!$material) {
            Flash::set('danger', 'Material not found.');
            $this->redirect('materials');
        }
        $stmt = $pdo->prepare(
            'SELECT msm.*, u.name AS user_name FROM material_stock_movements msm
             LEFT JOIN users u ON u.id = msm.created_by
             WHERE msm.material_id = ? ORDER BY msm.id'
        );
        $stmt->execute([$material['id']]);
        $movements = $stmt->fetchAll();

        $running = 0.0;
        foreach ($movements as &$movement) {
            $movement['previous'] = $running;
            $running += $movement['direction'] === 'in' ? (float) $movement['quantity'] : -(float) $movement['quantity'];
            $movement['running'] = $running;
        }
        unset($movement);

        $conversionStmt = $pdo->prepare(
            'SELECT uc.*, fu.abbreviation AS from_abbr, tu.abbreviation AS to_abbr
             FROM unit_conversions uc
             JOIN units fu ON fu.id = uc.from_unit_id
             JOIN units tu ON tu.id = uc.to_unit_id
             WHERE uc.material_id = ? ORDER BY fu.name, tu.name'
        );
        $conversionStmt->execute([$material['id']]);

        $reservationStmt = $pdo->prepare(
            'SELECT sr.*, o.order_number, pj.job_reference, u.name AS user_name
             FROM stock_reservations sr
             LEFT JOIN orders o ON o.id = sr.order_id
             LEFT JOIN production_jobs pj ON pj.id = sr.production_job_id
             LEFT JOIN users u ON u.id = sr.created_by
             WHERE sr.material_id = ? ORDER BY sr.id DESC LIMIT 100'
        );
        $reservationStmt->execute([$material['id']]);

        $reconciliationStmt = $pdo->prepare(
            'SELECT pr.*, pj.job_reference, u.name AS user_name, ru.name AS reversed_by_name
             FROM production_material_reconciliations pr
             JOIN production_jobs pj ON pj.id = pr.production_job_id
             JOIN order_item_material_requirements r ON r.id = pr.requirement_id
             LEFT JOIN users u ON u.id = pr.created_by
             LEFT JOIN users ru ON ru.id = pr.reversed_by
             WHERE r.material_id = ? ORDER BY pr.id DESC LIMIT 100'
        );
        $reconciliationStmt->execute([$material['id']]);

        $this->view('materials/ledger', [
            'pageTitle' => 'Stock ledger · ' . $material['name'],
            'material'  => $material,
            'summary'   => StockService::summary((int) $material['id']),
            'movements' => $movements,
            'reservations' => $reservationStmt->fetchAll(),
            'reconciliations' => $reconciliationStmt->fetchAll(),
            'conversions' => $conversionStmt->fetchAll(),
            'adjustTypes' => self::ADJUST_TYPES,
            'subnav'    => $this->subnav('materials'),
        ]);
    }

    public function adjust(): void
    {
        $id = (int) $this->post('material_id');
        $material = (new Material())->find($id);
        if (!$material) {
            Flash::set('danger', 'Material not found.');
            $this->redirect('materials');
        }

        $physicalInput = trim((string) $this->post('physical_count', ''));
        if ($physicalInput !== '' && !is_numeric($physicalInput)) {
            Flash::set('danger', 'Enter a valid physical count.');
            $this->redirect('materials/ledger', ['id' => $id]);
        }

        try {
            $result = StockService::adjust(
                $id,
                $physicalInput === '' ? null : (float) $physicalInput,
                (string) $this->post('movement_type', 'adjustment'),
                (string) $this->post('direction', 'in'),
                (float) ($_POST['quantity'] ?? 0),
                $this->input('notes') ?: null,
                Auth::id(),
                self::ADJUST_TYPES
            );
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $this->redirect('materials/ledger', ['id' => $id]);
        }

        ActivityLog::record('stock_' . $result['type'], 'material', $id, qty($result['quantity']) . ' ' . $result['direction']);
        Flash::set('success', 'Stock movement recorded.');
        $this->redirect('materials/ledger', ['id' => $id]);
    }

    public function reverseReconciliation(): void
    {
        $id = (int) $this->post('id');
        $reason = $this->input('reason');
        $materialStmt = Database::connection()->prepare(
            'SELECT r.material_id FROM production_material_reconciliations pr
             JOIN order_item_material_requirements r ON r.id = pr.requirement_id
             WHERE pr.id = ?'
        );
        $materialStmt->execute([$id]);
        $materialId = (int) $materialStmt->fetchColumn();

        try {
            ProductionIssueService::reverseReconciliation($id, $reason, Auth::id());
            Flash::set('success', 'Reconciliation reversed with a traceable stock correction.');
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
        }
        $materialId > 0 ? $this->redirect('materials/ledger', ['id' => $materialId]) : $this->redirect('materials');
    }

    private function validate(array $data): Validator
    {
        return (new Validator($data))
            ->required('name', 'Material name')
            ->max('name', 150, 'Material name')
            ->numeric('min_stock', 'Minimum stock')
            ->numeric('cost_per_unit', 'Cost per unit')
            ->minValue('min_stock', 0, 'Minimum stock')
            ->minValue('cost_per_unit', 0, 'Cost per unit');
    }

    private function categories(): array
    {
        return Database::connection()->query('SELECT * FROM material_categories WHERE is_active = 1 ORDER BY name')->fetchAll();
    }

    private function units(): array
    {
        return Database::connection()->query('SELECT * FROM units ORDER BY name')->fetchAll();
    }

    private function subnav(string $active): array
    {
        return [
            ['label' => 'Materials', 'route' => 'materials', 'active' => $active === 'materials'],
            ['label' => 'Purchase orders', 'route' => 'purchasing', 'active' => $active === 'purchasing'],
            ['label' => 'Suppliers', 'route' => 'suppliers', 'active' => $active === 'suppliers'],
            ['label' => 'Purchase history', 'route' => 'purchasing/history', 'active' => false],
            ['label' => 'Replenishment', 'route' => 'purchasing/replenishment', 'active' => false],
        ];
    }
}
