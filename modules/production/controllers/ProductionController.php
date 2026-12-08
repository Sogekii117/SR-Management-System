<?php

namespace Modules\Production\Controllers;

use App\Core\ActivityLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
use App\Services\MaterialRequirementService;
use App\Services\ProductionIssueService;
use App\Services\ProductionService;

class ProductionController extends Controller
{
    private const STATUSES = ProductionService::STATUSES;

    public function index(): void
    {
        $pdo = Database::connection();
        $status = (string) $this->query('status', '');
        $search = trim((string) $this->query('q', ''));

        $sql = 'SELECT pj.*, oi.product_name, oi.variant_name,
                       o.order_number, o.id AS order_id, o.due_date AS order_due,
                       c.name AS customer_name, u.name AS assigned_name,
                       (pj.expected_date IS NOT NULL AND pj.expected_date < CURDATE()
                        AND pj.status <> \'completed\') AS is_overdue
                FROM production_jobs pj
                JOIN order_items oi ON oi.id = pj.order_item_id
                JOIN orders o ON o.id = oi.order_id
                LEFT JOIN customers c ON c.id = o.customer_id
                LEFT JOIN users u ON u.id = pj.assigned_to';
        $where = [];
        $params = [];
        if (in_array($status, self::STATUSES, true)) {
            $where[] = 'pj.status = ?';
            $params[] = $status;
        }
        if ($search !== '') {
            $where[] = '(pj.job_reference LIKE ? OR o.order_number LIKE ? OR c.name LIKE ? OR oi.product_name LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= " ORDER BY FIELD(pj.status, 'in_progress', 'not_started', 'on_hold', 'completed'),
                          pj.expected_date IS NULL, pj.expected_date ASC, pj.id DESC
                  LIMIT 500";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $counts = array_fill_keys(self::STATUSES, 0);
        foreach ($pdo->query('SELECT status, COUNT(*) AS c FROM production_jobs GROUP BY status')->fetchAll() as $row) {
            $counts[$row['status']] = (int) $row['c'];
        }

        $this->view('production/index', [
            'pageTitle' => 'Production',
            'jobs'      => $stmt->fetchAll(),
            'counts'    => $counts,
            'status'    => $status,
            'search'    => $search,
            'statuses'  => self::STATUSES,
        ]);
    }

    public function show(): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT pj.*, oi.product_name, oi.variant_name, oi.quantity AS item_quantity, oi.final_unit_price,
                    oi.notes AS item_specs, oi.calculated_unit_price, oi.estimated_unit_cost,
                    o.order_number, o.id AS order_id, o.order_date, o.due_date, o.notes AS order_notes,
                    o.total_amount, o.amount_paid, o.status AS order_status,
                    c.name AS customer_name, c.contact_number AS customer_contact,
                    u.name AS assigned_name
             FROM production_jobs pj
             JOIN order_items oi ON oi.id = pj.order_item_id
             JOIN orders o ON o.id = oi.order_id
             LEFT JOIN customers c ON c.id = o.customer_id
             LEFT JOIN users u ON u.id = pj.assigned_to
             WHERE pj.id = ? LIMIT 1'
        );
        $stmt->execute([(int) $this->query('id')]);
        $job = $stmt->fetch();
        if (!$job) {
            Flash::set('danger', 'Production job not found.');
            $this->redirect('production');
        }

        $issueStmt = $pdo->prepare(
            'SELECT pmi.*, COUNT(pmii.id) AS line_count, COALESCE(SUM(pmii.issued_quantity), 0) AS total_qty
             FROM production_material_issues pmi
             LEFT JOIN production_material_issue_items pmii ON pmii.issue_id = pmi.id
             WHERE pmi.production_job_id = ? GROUP BY pmi.id ORDER BY pmi.id DESC'
        );
        $issueStmt->execute([$job['id']]);

        $notesStmt = $pdo->prepare(
            'SELECT pjn.*, u.name AS user_name FROM production_job_notes pjn
             LEFT JOIN users u ON u.id = pjn.created_by
             WHERE pjn.production_job_id = ? ORDER BY pjn.id DESC'
        );
        $notesStmt->execute([$job['id']]);

        $logStmt = $pdo->prepare(
            "SELECT al.*, u.name AS user_name FROM activity_logs al
             LEFT JOIN users u ON u.id = al.user_id
             WHERE al.entity_type = 'production_job' AND al.entity_id = ?
             ORDER BY al.id ASC"
        );
        $logStmt->execute([$job['id']]);
        $history = [[
            'action' => 'production_created',
            'details' => 'Production job created from order item',
            'created_at' => $job['created_at'],
            'user_name' => null,
        ]];
        foreach ($logStmt->fetchAll() as $entry) {
            $history[] = $entry;
        }

        $this->view('production/show', [
            'pageTitle' => 'Job ' . $job['job_reference'],
            'job'       => $job,
            'statuses'  => self::STATUSES,
            'transitions' => ProductionService::TRANSITIONS[$job['status']] ?? [],
            'summary'   => ProductionService::orderSummary((int) $job['order_id']),
            'notes'     => $notesStmt->fetchAll(),
            'history'   => $history,
            'users'     => $pdo->query('SELECT id, name FROM users WHERE is_active = 1 ORDER BY name')->fetchAll(),
            'requirements' => $this->requirementsWithOutstanding((int) $job['order_item_id']),
            'reconciliations' => $this->reconciliationsForJob((int) $job['id']),
            'issues'    => $issueStmt->fetchAll(),
        ]);
    }

    /** @return array<int, array> requirement rows plus outstanding issued quantity */
    private function requirementsWithOutstanding(int $orderItemId): array
    {
        $pdo = Database::connection();
        $requirements = MaterialRequirementService::forOrderItem($orderItemId);
        $stmt = $pdo->prepare(
            "SELECT r.id,
                    COALESCE(i.issued_total, 0) AS issued_total,
                    COALESCE(rc.reconciled_total, 0) AS reconciled_total
             FROM order_item_material_requirements r
             LEFT JOIN (SELECT requirement_id, SUM(issued_quantity) AS issued_total
                        FROM production_material_issue_items GROUP BY requirement_id) i ON i.requirement_id = r.id
             LEFT JOIN (SELECT requirement_id, SUM(consumed_quantity + returned_quantity + wastage_quantity) AS reconciled_total
                        FROM production_material_reconciliations
                        WHERE status = 'applied' GROUP BY requirement_id) rc ON rc.requirement_id = r.id
             WHERE r.order_item_id = ?"
        );
        $stmt->execute([$orderItemId]);
        $outstanding = [];
        foreach ($stmt->fetchAll() as $row) {
            $outstanding[(int) $row['id']] = max(0.0, round((float) $row['issued_total'] - (float) $row['reconciled_total'], 3));
        }
        foreach ($requirements as &$requirement) {
            $requirement['outstanding_issued'] = $outstanding[(int) $requirement['id']] ?? 0.0;
        }
        unset($requirement);
        return $requirements;
    }

    private function reconciliationsForJob(int $jobId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT pr.*, m.name AS material_name, u.name AS user_name
             FROM production_material_reconciliations pr
             JOIN order_item_material_requirements r ON r.id = pr.requirement_id
             JOIN materials m ON m.id = r.material_id
             LEFT JOIN users u ON u.id = pr.created_by
             WHERE pr.production_job_id = ? ORDER BY pr.id DESC'
        );
        $stmt->execute([$jobId]);
        return $stmt->fetchAll();
    }

    public function updateStatus(): void
    {
        $id = (int) $this->post('id');
        $status = (string) $this->post('status', '');
        try {
            $result = ProductionService::changeStatus($id, $status, [
                'start_date' => $this->input('start_date'),
                'expected_date' => $this->input('expected_date'),
                'completion_date' => $this->input('completion_date'),
                'assigned_to' => (int) ($_POST['assigned_to'] ?? 0) ?: null,
            ]);
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $this->redirect('production/view', ['id' => $id]);
        }

        $message = 'Production status: ' . production_status_label($result['from']) . ' → ' . production_status_label($result['to']) . '.';
        if ($result['summary']['is_complete']) {
            $message .= ' All production jobs for this order are complete (the order itself still needs its own status/release action).';
        }
        Flash::set('success', $message);
        $this->redirect('production/view', ['id' => $id]);
    }

    public function addNote(): void
    {
        $id = (int) $this->post('id');
        try {
            ProductionService::addNote($id, $this->input('note'), Auth::id());
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $this->redirect('production/view', ['id' => $id]);
        }
        Flash::set('success', 'Production note added.');
        $this->redirect('production/view', ['id' => $id]);
    }

    public function updateInstructions(): void
    {
        $id = (int) $this->post('id');
        try {
            ProductionService::updateInstructions($id, $this->input('instructions'));
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $this->redirect('production/view', ['id' => $id]);
        }
        Flash::set('success', 'Production instructions updated.');
        $this->redirect('production/view', ['id' => $id]);
    }

    public function issue(): void
    {
        $id = (int) $this->post('id');
        $quantities = isset($_POST['issue']) && is_array($_POST['issue']) ? $_POST['issue'] : null;
        try {
            $result = ProductionIssueService::issue($id, Auth::id(), $quantities, $this->input('submission_token'));
        } catch (\InvalidArgumentException $e) {
            Flash::set('danger', $e->getMessage());
            $this->redirect('production/view', ['id' => $id]);
        }

        if ($result['shortages']) {
            $parts = array_map(
                fn ($s) => $s['material'] . ' short by ' . qty($s['shortage']) . (isset($s['note']) ? ' (' . $s['note'] . ')' : ''),
                $result['shortages']
            );
            Flash::set('warning', 'Materials were not issued. ' . implode(', ', $parts) . '.');
        } elseif (empty($result['issued'])) {
            Flash::set('info', 'Nothing left to issue for this job.');
        } else {
            $parts = array_map(fn ($i) => $i['material'] . ' ' . qty($i['quantity']), $result['issued']);
            ActivityLog::record('production_issue', 'production_job', $id, implode(', ', $parts));
            Flash::set('success', 'Materials issued: ' . implode(', ', $parts) . '.');
        }
        $this->redirect('production/view', ['id' => $id]);
    }

    public function reconcile(): void
    {
        $id = (int) $this->post('id');
        $consumed = is_array($_POST['consumed'] ?? null) ? $_POST['consumed'] : [];
        $returned = is_array($_POST['returned'] ?? null) ? $_POST['returned'] : [];
        $wasted = is_array($_POST['wasted'] ?? null) ? $_POST['wasted'] : [];
        $notes = is_array($_POST['reconcile_notes'] ?? null) ? $_POST['reconcile_notes'] : [];

        $rows = [];
        foreach ($consumed as $requirementId => $value) {
            $rows[(int) $requirementId] = [
                'consumed' => $value,
                'returned' => $returned[$requirementId] ?? 0,
                'wasted' => $wasted[$requirementId] ?? 0,
                'notes' => $notes[$requirementId] ?? null,
            ];
        }

        $result = ProductionIssueService::reconcile($id, $rows, Auth::id());
        if ($result['errors']) {
            Flash::set('danger', implode(' ', $result['errors']));
        } else {
            ActivityLog::record('production_reconcile', 'production_job', $id, $result['reconciled'] . ' material(s)');
            Flash::set('success', 'Reconciled ' . $result['reconciled'] . ' material(s). Returned quantities went back to stock; consumed and wasted were not deducted twice.');
        }
        $this->redirect('production/view', ['id' => $id]);
    }
}
